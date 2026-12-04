<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentGatewayConfig;
use App\Models\PaymentTransferProof;
use App\Models\PlatformSetting;
use App\Services\CheckoutVoucherResolver;
use App\Services\SellerWalletService;
use App\Services\ServiceOrderPaymentSettlement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class ManualTransferController extends Controller
{
    private function accountData(): array
    {
        $setting = PlatformSetting::query()
            ->where('setting_key', 'manual_transfer_account')
            ->first();

        $account = $setting?->setting_value;

        return is_array($account) ? $account : [];
    }

    public function instructions(): JsonResponse
    {
        $account = $this->accountData();
        $configured = ! empty($account['bank_name'])
            && ! empty($account['account_number'])
            && ! empty($account['account_holder']);
        $methods = ['cod'];
        if ($configured) {
            $methods[] = 'manual_transfer';
        }

        $midtrans = PaymentGatewayConfig::query()
            ->where('provider', 'midtrans')
            ->where('is_active', true)
            ->first();
        $midtransCredentials = $midtrans?->credentials ?? [];
        $midtransClientKey = $midtransCredentials['client_key'] ?? null;
        if (is_string($midtransClientKey) && trim($midtransClientKey) !== '') {
            $methods[] = 'midtrans';
        }

        return response()->json([
            'configured' => $configured,
            'account' => $configured ? [
                'bank_name' => $account['bank_name'],
                'account_number' => $account['account_number'],
                'account_holder' => $account['account_holder'],
            ] : null,
            'available_payment_methods' => $methods,
            'payment_method' => 'manual_transfer',
        ]);
    }

    public function uploadProof(Request $request, int $orderId): JsonResponse
    {
        $validated = $request->validate([
            'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ]);

        $order = Order::query()
            ->whereKey($orderId)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $payment = Payment::query()
            ->where('order_id', $order->id)
            ->where('provider', 'manual_transfer')
            ->latest('id')
            ->first();

        if (
            ! $payment
            || $payment->provider !== 'manual_transfer'
            || $payment->status !== 'pending'
            || $order->status === 'cancelled'
            || (! $payment->service_milestone_id && $order->payment_status !== 'pending')
            || ($payment->expired_at && $payment->expired_at->isPast())
        ) {
            return response()->json([
                'message' => 'Pembayaran ini tidak lagi menerima bukti transfer.',
            ], 409);
        }

        $file = $request->file('proof');
        $path = $file->store('payment-proofs/'.$payment->id, 'local');

        try {
            $proof = DB::transaction(function () use ($request, $order, $payment, $file, $path) {
                $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
                $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

                if (
                    $lockedOrder->status === 'cancelled'
                    || $lockedPayment->status !== 'pending'
                    || (! $lockedPayment->service_milestone_id && $lockedOrder->payment_status !== 'pending')
                    || ($lockedPayment->expired_at && $lockedPayment->expired_at->isPast())
                ) {
                    abort(409, 'Status pembayaran sudah berubah. Bukti tidak dapat diunggah.');
                }

                $pendingProofExists = PaymentTransferProof::query()
                    ->where('payment_id', $lockedPayment->id)
                    ->where('status', 'pending')
                    ->exists();

                if ($pendingProofExists) {
                    abort(409, 'Bukti transfer sebelumnya masih menunggu pemeriksaan admin.');
                }

                return PaymentTransferProof::query()->create([
                    'payment_id' => $lockedPayment->id,
                    'uploaded_by' => $request->user()->id,
                    'file_path' => $path,
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'file_size' => $file->getSize(),
                    'status' => 'pending',
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return response()->json([
            'message' => 'Bukti transfer berhasil dikirim dan menunggu verifikasi admin.',
            'proof' => [
                'id' => $proof->id,
                'status' => $proof->status,
                'created_at' => $proof->created_at,
            ],
        ], 201);
    }

    public function adminAccount(): JsonResponse
    {
        $account = $this->accountData();

        return response()->json([
            'configured' => ! empty($account['bank_name'])
                && ! empty($account['account_number'])
                && ! empty($account['account_holder']),
            'account' => $account,
        ]);
    }

    public function updateAccount(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bank_name' => ['required', 'string', 'max:80'],
            'account_number' => ['required', 'string', 'regex:/^[0-9]{8,30}$/'],
            'account_holder' => ['required', 'string', 'max:100'],
        ]);

        $account = [
            'bank_name' => trim($validated['bank_name']),
            'account_number' => trim($validated['account_number']),
            'account_holder' => trim($validated['account_holder']),
        ];

        PlatformSetting::query()->updateOrCreate(
            ['setting_key' => 'manual_transfer_account'],
            [
                'setting_value' => $account,
                'description' => 'Rekening resmi SiTOKO untuk pembayaran transfer manual.',
                'updated_by' => $request->user()->id,
            ]
        );

        return response()->json([
            'message' => 'Rekening penerima transfer manual berhasil disimpan.',
            'account' => $account,
        ]);
    }

    public function pendingProofs(): JsonResponse
    {
        $proofs = PaymentTransferProof::query()
            ->where('status', 'pending')
            ->with([
                'uploader:id,name,email',
                'payment.order.user:id,name,email',
            ])
            ->latest('id')
            ->paginate(20);

        return response()->json($proofs);
    }

    public function proofFile(int $proofId): Response
    {
        $proof = PaymentTransferProof::query()->findOrFail($proofId);

        abort_unless(Storage::disk('local')->exists($proof->file_path), 404);

        return response()->file(
            Storage::disk('local')->path($proof->file_path),
            [
                'Content-Type' => $proof->mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }

    public function approve(
        Request $request,
        CheckoutVoucherResolver $voucherResolver,
        ServiceOrderPaymentSettlement $paymentSettlement,
        SellerWalletService $wallets,
        int $proofId
    ): JsonResponse {
        DB::transaction(function () use ($request, $proofId, $voucherResolver, $paymentSettlement, $wallets) {
            $proof = PaymentTransferProof::query()
                ->lockForUpdate()
                ->findOrFail($proofId);

            $payment = Payment::query()
                ->lockForUpdate()
                ->findOrFail($proof->payment_id);

            $order = Order::query()
                ->lockForUpdate()
                ->findOrFail($payment->order_id);

            if (
                $proof->status !== 'pending'
                || $payment->provider !== 'manual_transfer'
                || $payment->status !== 'pending'
                || ($payment->expired_at && $payment->expired_at->isPast())
                || $order->status === 'cancelled'
            ) {
                abort(409, 'Pembayaran tidak lagi dapat disetujui.');
            }

            $proof->update([
                'status' => 'approved',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
            ]);

            $payment->update([
                'status' => 'paid',
                'paid_at' => now(),
                'provider_reference' => 'MANUAL-'.$proof->id,
            ]);

            $order = $paymentSettlement->settle($payment);
            if (! $payment->service_milestone_id) {
                $voucherResolver->markUsedForOrder((int) $order->id);
            }
            $order->load('sellerOrders.commission', 'sellerOrders.order');
            foreach ($order->sellerOrders as $sellerOrder) {
                $wallets->creditCompletedOrder($sellerOrder);
            }
        });

        return response()->json([
            'message' => 'Bukti transfer disetujui. Pembayaran telah dikonfirmasi.',
        ]);
    }

    public function reject(Request $request, int $proofId): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        DB::transaction(function () use ($request, $proofId, $validated) {
            $proof = PaymentTransferProof::query()
                ->lockForUpdate()
                ->findOrFail($proofId);

            $payment = Payment::query()
                ->lockForUpdate()
                ->findOrFail($proof->payment_id);

            if (
                $proof->status !== 'pending'
                || $payment->provider !== 'manual_transfer'
                || $payment->status !== 'pending'
            ) {
                abort(409, 'Bukti transfer tidak lagi dapat ditolak.');
            }

            $proof->update([
                'status' => 'rejected',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => trim($validated['reason']),
            ]);
        });

        return response()->json([
            'message' => 'Bukti transfer ditolak. Pembeli dapat mengunggah bukti baru.',
        ]);
    }
}
