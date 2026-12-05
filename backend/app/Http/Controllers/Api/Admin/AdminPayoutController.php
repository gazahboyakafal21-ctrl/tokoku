<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentGatewayConfig;
use App\Models\SellerOrder;
use App\Models\SellerPayoutAccount;
use App\Models\SellerWallet;
use App\Models\Shop;
use App\Models\WithdrawalRequest;
use App\Models\WithdrawalStatusHistory;
use App\Services\MidtransService;
use App\Services\SellerWalletService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminPayoutController extends Controller
{
    public function index(): JsonResponse
    {
        $shops = Shop::query()
            ->with(['user:id,name,email', 'payoutAccount', 'wallet'])
            ->whereHas('wallet', fn ($wallet) => $wallet->where('available_balance', '>', 0))
            ->latest()
            ->get()
            ->map(fn (Shop $shop) => [
                'id' => $shop->id,
                'name' => $shop->name,
                'seller_name' => $shop->user?->name,
                'available_balance' => (float) ($shop->wallet?->available_balance ?? 0),
                'payout_account' => $shop->payoutAccount
                    ? $this->maskedAccount($shop->payoutAccount->bank_code, $shop->payoutAccount->account_holder, $shop->payoutAccount->account_number)
                    : null,
            ]);

        $withdrawals = WithdrawalRequest::query()
            ->with(['wallet.shop.user:id,name'])
            ->latest()
            ->paginate(30);

        $completedOrders = SellerOrder::query()
            ->where('status', 'completed')
            ->with([
                'shop:id,name,slug',
                'shop.wallet:id,shop_id,available_balance',
                'order:id,order_number,user_id,payment_status,order_type',
                'order.user:id,name,email',
                'items:id,seller_order_id,listing_title,listing_type,quantity,subtotal',
            ])
            ->latest('updated_at')
            ->limit(30)
            ->get()
            ->map(fn (SellerOrder $sellerOrder) => [
                'id' => $sellerOrder->id,
                'seller_order_number' => $sellerOrder->seller_order_number,
                'order_number' => $sellerOrder->order?->order_number,
                'shop_id' => $sellerOrder->shop_id,
                'shop_name' => $sellerOrder->shop?->name ?? $sellerOrder->shop_name,
                'buyer_name' => $sellerOrder->order?->user?->name ?? 'Pembeli',
                'payment_status' => $sellerOrder->order?->payment_status,
                'total_amount' => (float) $sellerOrder->total_amount,
                'available_balance' => (float) ($sellerOrder->shop?->wallet?->available_balance ?? 0),
                'buyer_received_at' => $sellerOrder->buyer_received_at?->toISOString(),
                'seller_accepted_at' => $sellerOrder->seller_accepted_at?->toISOString(),
                'completed_at' => ($sellerOrder->seller_accepted_at ?? $sellerOrder->updated_at)?->toISOString(),
                'items' => $sellerOrder->items->map(fn ($item) => [
                    'listing_title' => $item->listing_title,
                    'listing_type' => $item->listing_type,
                    'quantity' => $item->quantity,
                ])->values(),
            ]);

        return response()->json([
            'shops' => $shops,
            'withdrawals' => $withdrawals->through(fn (WithdrawalRequest $withdrawal) => $this->withdrawalData($withdrawal)),
            'completed_orders' => $completedOrders,
            'payout_configured' => $this->payoutCredentialsAvailable(),
            'manual_payout_enabled' => true,
        ]);
    }

    public function store(Request $request, MidtransService $midtrans, SellerWalletService $wallets): JsonResponse
    {
        $validated = $request->validate([
            'shop_id' => ['required', 'integer', 'exists:shops,id'],
            'amount' => ['required', 'numeric', 'integer', 'min:1000', 'max:1000000000'],
            'payout_method' => ['sometimes', 'in:midtrans_iris,manual_transfer'],
        ]);
        $payoutMethod = $validated['payout_method'] ?? 'midtrans_iris';

        if ($payoutMethod === 'midtrans_iris') {
            try {
                $gateway = $midtrans->gateway();
                if (empty($gateway->credentials['iris_creator_key'])) {
                    return response()->json(['message' => 'Kredensial Midtrans Iris Creator belum dikonfigurasi.'], 503);
                }
            } catch (\RuntimeException $exception) {
                return response()->json(['message' => $exception->getMessage()], 503);
            }
        }

        $withdrawal = DB::transaction(function () use ($request, $validated, $wallets, $payoutMethod) {
            $shop = Shop::query()->whereKey($validated['shop_id'])->lockForUpdate()->firstOrFail();
            $account = SellerPayoutAccount::query()
                ->where('shop_id', $shop->id)
                ->lockForUpdate()
                ->first();
            if (! $account) {
                abort(422, 'Toko belum memiliki rekening pencairan.');
            }

            $wallet = SellerWallet::query()
                ->where('shop_id', $shop->id)
                ->lockForUpdate()
                ->firstOrFail();
            $amount = (float) $validated['amount'];
            if ($amount > (float) $wallet->available_balance) {
                abort(422, 'Saldo tersedia tidak mencukupi untuk pencairan ini.');
            }

            $withdrawal = WithdrawalRequest::query()->create([
                'wallet_id' => $wallet->id,
                'withdrawal_number' => 'WD-'.Str::upper(Str::random(16)),
                'amount' => $amount,
                'currency' => 'IDR',
                'payout_provider' => $payoutMethod,
                'destination_type' => 'bank_account',
                'destination_details_encrypted' => [
                    'bank_code' => $account->bank_code,
                    'account_holder' => $account->account_holder,
                    'account_number' => $account->account_number,
                ],
                'status' => $payoutMethod === 'manual_transfer' ? 'pending' : 'submitting',
                'notes' => $payoutMethod === 'manual_transfer'
                    ? 'Payout manual menunggu konfirmasi transfer admin.'
                    : 'Pencairan melalui Midtrans Iris.',
            ]);

            if ($payoutMethod === 'midtrans_iris') {
                $wallets->debitForWithdrawal(
                    $wallet,
                    $amount,
                    'withdrawal:'.$withdrawal->id.':debit',
                    'Saldo dicadangkan untuk pencairan '.$withdrawal->withdrawal_number.'.'
                );
            }

            $initialStatus = $payoutMethod === 'manual_transfer' ? 'pending' : 'submitting';
            $this->recordStatus(
                $request,
                $withdrawal,
                null,
                $initialStatus,
                $payoutMethod === 'manual_transfer'
                    ? 'Payout manual dibuat dan menunggu konfirmasi transfer admin.'
                    : 'Saldo dicadangkan.'
            );

            return $withdrawal->load('wallet.shop.user');
        });

        if ($payoutMethod === 'manual_transfer') {
            return response()->json([
                'message' => 'Payout manual dibuat. Transfer dana ke rekening seller, lalu konfirmasikan dengan referensi transfer.',
                'withdrawal' => $this->withdrawalData($withdrawal),
            ], 201);
        }

        $destination = $withdrawal->destination_details_encrypted;
        $sellerEmail = $withdrawal->wallet->shop->user?->email ?? '';

        try {
            $response = $midtrans->createIrisPayout([
                'payouts' => [[
                    'beneficiary_name' => $destination['account_holder'],
                    'beneficiary_account' => $destination['account_number'],
                    'beneficiary_bank' => $destination['bank_code'],
                    'beneficiary_email' => $sellerEmail,
                    'amount' => (string) ((int) $withdrawal->amount),
                    'notes' => 'SiTOKO - Serba Ada '.$withdrawal->withdrawal_number,
                ]],
            ]);
        } catch (ConnectionException) {
            $this->changeStatus($request, $withdrawal, 'provider_unknown', 'Koneksi terputus; status payout perlu diperiksa di Midtrans.');

            return response()->json([
                'message' => 'Midtrans belum mengonfirmasi status payout. Saldo tetap dicadangkan; periksa status di Midtrans sebelum mengulang.',
            ], 502);
        }

        $providerReference = $response->json('payouts.0.reference_no');
        if ($response->successful() && is_string($providerReference) && $providerReference !== '') {
            $this->changeStatus($request, $withdrawal, 'awaiting_approval', 'Payout dibuat di Midtrans dan menunggu persetujuan OTP.');
            $withdrawal->update(['provider_reference' => $providerReference]);

            return response()->json([
                'message' => 'Payout dibuat dan menunggu OTP persetujuan Midtrans.',
                'withdrawal' => $this->withdrawalData($withdrawal->fresh(['wallet.shop.user'])),
            ], 201);
        }

        if ($response->status() >= 500 || $response->successful()) {
            $this->changeStatus($request, $withdrawal, 'provider_unknown', 'Respons Midtrans belum dapat dipastikan; saldo tetap dicadangkan.');

            return response()->json([
                'message' => 'Midtrans belum mengonfirmasi status payout. Saldo tetap dicadangkan; periksa status di Midtrans sebelum mengulang.',
            ], 502);
        }

        $this->releaseAndFail($request, $withdrawal, $wallets, 'Midtrans menolak pembuatan payout.');

        return response()->json([
            'message' => 'Midtrans menolak payout. Saldo sudah dikembalikan ke wallet seller.',
        ], 422);
    }

    public function approve(
        Request $request,
        int $withdrawalId,
        MidtransService $midtrans,
        SellerWalletService $wallets
    ): JsonResponse {
        $withdrawal = WithdrawalRequest::query()->findOrFail($withdrawalId);
        if ($withdrawal->status === 'pending'
            && $request->input('payout_method') === 'manual_transfer') {
            return $this->approveManualPayout($request, $withdrawal, $wallets);
        }
        if ($withdrawal->status === 'pending') {
            return $this->approvePendingRequest($request, $withdrawal, $midtrans, $wallets);
        }

        $validated = $request->validate([
            'otp' => ['required', 'string', 'regex:/^[0-9]{4,10}$/'],
        ]);
        $withdrawal = $this->claimForProviderAction(
            $request,
            $withdrawalId,
            'awaiting_approval',
            'approving',
            'Persetujuan OTP sedang dikirim ke Midtrans.'
        );
        if (! $withdrawal || ! $withdrawal->provider_reference) {
            return response()->json(['message' => 'Payout ini tidak menunggu persetujuan.'], 409);
        }

        try {
            $response = $midtrans->approveIrisPayout($withdrawal->provider_reference, $validated['otp']);
        } catch (ConnectionException) {
            $this->changeStatus($request, $withdrawal, 'provider_unknown', 'Status persetujuan OTP belum dapat dipastikan.');

            return response()->json(['message' => 'Status persetujuan belum dapat dipastikan. Periksa payout di Midtrans.'], 502);
        }

        if (! $response->successful()) {
            if ($response->status() >= 500) {
                $this->changeStatus($request, $withdrawal, 'provider_unknown', 'Status persetujuan OTP belum dapat dipastikan.');

                return response()->json(['message' => 'Status persetujuan belum dapat dipastikan. Periksa payout di Midtrans.'], 502);
            }

            $this->changeStatus($request, $withdrawal, 'awaiting_approval', 'Midtrans menolak OTP; payout masih menunggu persetujuan.');

            return response()->json(['message' => 'Midtrans menolak OTP atau persetujuan payout.'], 422);
        }

        $this->changeStatus($request, $withdrawal, 'processing', 'Payout disetujui di Midtrans; menunggu status transfer.');

        return response()->json([
            'message' => 'Payout disetujui dan sedang diproses Midtrans.',
            'withdrawal' => $this->withdrawalData($withdrawal->fresh(['wallet.shop.user'])),
        ]);
    }

    private function approveManualPayout(
        Request $request,
        WithdrawalRequest $withdrawal,
        SellerWalletService $wallets
    ): JsonResponse {
        $validated = $request->validate([
            'payout_method' => ['required', 'in:manual_transfer'],
            'transfer_reference' => ['required', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = DB::transaction(function () use ($request, $withdrawal, $wallets, $validated) {
            $locked = WithdrawalRequest::query()->lockForUpdate()->findOrFail($withdrawal->id);
            if ($locked->status !== 'pending') {
                abort(409, 'Permintaan payout ini sudah diproses.');
            }

            $wallet = SellerWallet::query()->lockForUpdate()->findOrFail($locked->wallet_id);
            $amount = (float) $locked->amount;
            if ($amount > (float) $wallet->available_balance) {
                abort(422, 'Saldo tersedia tidak mencukupi untuk pencairan ini.');
            }

            $wallets->debitForWithdrawal(
                $wallet,
                $amount,
                'withdrawal:'.$locked->id.':debit',
                'Saldo dicairkan melalui transfer manual '.$locked->withdrawal_number.'.'
            );
            $note = trim((string) ($validated['note'] ?? ''));
            $locked->update([
                'payout_provider' => 'manual_transfer',
                'provider_reference' => trim($validated['transfer_reference']),
                'status' => 'paid',
                'processed_at' => now(),
                'notes' => $note !== '' ? $note : 'Transfer manual dikonfirmasi admin.',
            ]);
            $this->recordStatus(
                $request,
                $locked,
                'pending',
                'paid',
                'Admin mengonfirmasi transfer manual. Referensi: '.trim($validated['transfer_reference'])
            );

            return $locked->fresh(['wallet.shop.user']);
        });

        return response()->json([
            'message' => 'Transfer manual dikonfirmasi dan saldo seller telah dicairkan.',
            'withdrawal' => $this->withdrawalData($updated),
        ]);
    }

    public function refresh(Request $request, int $withdrawalId, MidtransService $midtrans, SellerWalletService $wallets): JsonResponse
    {
        $withdrawal = WithdrawalRequest::query()->findOrFail($withdrawalId);
        if (in_array($withdrawal->status, ['approving', 'rejecting'], true)) {
            return response()->json(['message' => 'Tindakan payout sedang diproses. Coba periksa kembali sebentar lagi.'], 409);
        }
        if (! $withdrawal->provider_reference) {
            return response()->json(['message' => 'Payout belum memiliki referensi Midtrans untuk diperiksa.'], 409);
        }

        try {
            $response = $midtrans->getIrisPayout($withdrawal->provider_reference);
        } catch (ConnectionException) {
            return response()->json(['message' => 'Status payout Midtrans belum dapat dimuat.'], 502);
        }

        if (! $response->successful()) {
            return response()->json(['message' => 'Midtrans gagal mengembalikan status payout.'], 502);
        }

        $providerStatus = strtolower((string) $response->json('status'));
        if (in_array($providerStatus, ['completed', 'success', 'settled', 'paid'], true)) {
            $this->changeStatus($request, $withdrawal, 'paid', 'Midtrans mengonfirmasi payout berhasil.', now());
        } elseif (in_array($providerStatus, ['failed', 'rejected', 'cancelled', 'canceled'], true)) {
            $this->releaseAndFail($request, $withdrawal, $wallets, 'Midtrans mengonfirmasi payout gagal.');
        } elseif (in_array($providerStatus, ['queued', 'pending'], true)) {
            $this->changeStatus($request, $withdrawal, 'awaiting_approval', 'Payout masih menunggu persetujuan Midtrans.');
        } elseif (in_array($providerStatus, ['processing', 'processed'], true)) {
            $this->changeStatus($request, $withdrawal, 'processing', 'Payout sedang diproses Midtrans.');
        } else {
            $this->changeStatus(
                $request,
                $withdrawal,
                $withdrawal->status,
                'Status Midtrans belum dikenali: '.($providerStatus ?: 'belum tersedia').'.'
            );
        }

        return response()->json([
            'message' => 'Status payout diperbarui.',
            'withdrawal' => $this->withdrawalData($withdrawal->fresh(['wallet.shop.user'])),
        ]);
    }

    public function reject(Request $request, int $withdrawalId, MidtransService $midtrans, SellerWalletService $wallets): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $existing = WithdrawalRequest::query()->findOrFail($withdrawalId);
        if ($existing->status === 'pending') {
            DB::transaction(function () use ($request, $existing, $validated) {
                $withdrawal = WithdrawalRequest::query()->lockForUpdate()->findOrFail($existing->id);
                if ($withdrawal->status !== 'pending') {
                    abort(409, 'Permintaan pencairan sudah diproses.');
                }
                $this->recordStatus($request, $withdrawal, 'pending', 'rejected', 'Ditolak admin: '.$validated['reason']);
                $withdrawal->update([
                    'status' => 'rejected',
                    'processed_at' => now(),
                    'notes' => 'Ditolak admin: '.$validated['reason'],
                ]);
            });

            return response()->json([
                'message' => 'Permintaan pencairan ditolak admin.',
                'withdrawal' => $this->withdrawalData($existing->fresh(['wallet.shop.user'])),
            ]);
        }
        $withdrawal = $this->claimForProviderAction(
            $request,
            $withdrawalId,
            'awaiting_approval',
            'rejecting',
            'Penolakan payout sedang dikirim ke Midtrans.'
        );
        if (! $withdrawal || ! $withdrawal->provider_reference) {
            return response()->json(['message' => 'Payout ini tidak menunggu persetujuan.'], 409);
        }

        try {
            $response = $midtrans->rejectIrisPayout($withdrawal->provider_reference, $validated['reason']);
        } catch (ConnectionException) {
            $this->changeStatus($request, $withdrawal, 'provider_unknown', 'Status penolakan belum dapat dipastikan.');

            return response()->json(['message' => 'Status penolakan belum dapat dipastikan. Periksa payout di Midtrans.'], 502);
        }

        if (! $response->successful()) {
            if ($response->status() < 500) {
                $this->changeStatus($request, $withdrawal, 'awaiting_approval', 'Midtrans menolak permintaan penolakan; payout masih menunggu persetujuan.');

                return response()->json(['message' => 'Midtrans gagal menolak payout.'], 422);
            }

            $this->changeStatus($request, $withdrawal, 'provider_unknown', 'Status penolakan belum dapat dipastikan.');

            return response()->json(['message' => 'Midtrans gagal menolak payout.'], 502);
        }

        $this->releaseAndFail($request, $withdrawal, $wallets, 'Payout ditolak admin: '.$validated['reason'], 'rejected');

        return response()->json(['message' => 'Payout ditolak dan saldo seller dikembalikan.']);
    }

    private function approvePendingRequest(
        Request $request,
        WithdrawalRequest $withdrawal,
        MidtransService $midtrans,
        SellerWalletService $wallets
    ): JsonResponse {
        if ($withdrawal->payout_provider === 'manual_transfer') {
            return response()->json([
                'message' => 'Payout ini menggunakan transfer manual. Konfirmasikan setelah transfer dilakukan.',
            ], 409);
        }

        try {
            $gateway = $midtrans->gateway();
            if (empty($gateway->credentials['iris_creator_key'])) {
                return response()->json(['message' => 'Kredensial Midtrans Iris Creator belum dikonfigurasi.'], 503);
            }
        } catch (\RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }

        $withdrawal = DB::transaction(function () use ($request, $withdrawal, $wallets) {
            $locked = WithdrawalRequest::query()->lockForUpdate()->findOrFail($withdrawal->id);
            if ($locked->status !== 'pending') {
                abort(409, 'Permintaan pencairan sudah diproses.');
            }

            $wallet = SellerWallet::query()->lockForUpdate()->findOrFail($locked->wallet_id);
            $amount = (float) $locked->amount;
            if ($amount > (float) $wallet->available_balance) {
                abort(422, 'Saldo tersedia tidak mencukupi untuk pencairan ini.');
            }

            $this->recordStatus($request, $locked, 'pending', 'submitting', 'Admin menyetujui permintaan dan saldo dicadangkan.');
            $locked->update(['status' => 'submitting']);
            $wallets->debitForWithdrawal(
                $wallet,
                $amount,
                'withdrawal:'.$locked->id.':debit',
                'Saldo dicadangkan untuk pencairan '.$locked->withdrawal_number.'.'
            );

            return $locked->load('wallet.shop.user');
        });

        $destination = $withdrawal->destination_details_encrypted;
        $sellerEmail = $withdrawal->wallet->shop->user?->email ?? '';

        try {
            $response = $midtrans->createIrisPayout([
                'payouts' => [[
                    'beneficiary_name' => $destination['account_holder'],
                    'beneficiary_account' => $destination['account_number'],
                    'beneficiary_bank' => $destination['bank_code'],
                    'beneficiary_email' => $sellerEmail,
                    'amount' => (string) ((int) $withdrawal->amount),
                    'notes' => 'SiTOKO - Serba Ada '.$withdrawal->withdrawal_number,
                ]],
            ]);
        } catch (ConnectionException) {
            $this->changeStatus($request, $withdrawal, 'provider_unknown', 'Koneksi terputus; status payout perlu diperiksa di Midtrans.');

            return response()->json([
                'message' => 'Midtrans belum mengonfirmasi status payout. Saldo tetap dicadangkan.',
            ], 502);
        }

        $providerReference = $response->json('payouts.0.reference_no');
        if ($response->successful() && is_string($providerReference) && $providerReference !== '') {
            $withdrawal->update(['provider_reference' => $providerReference]);
            $this->changeStatus($request, $withdrawal, 'awaiting_approval', 'Payout dibuat di Midtrans dan menunggu persetujuan OTP.');

            return response()->json([
                'message' => 'Permintaan disetujui. Payout dibuat dan menunggu OTP persetujuan Midtrans.',
                'withdrawal' => $this->withdrawalData($withdrawal->fresh(['wallet.shop.user'])),
            ]);
        }

        if ($response->status() >= 500 || $response->successful()) {
            $this->changeStatus($request, $withdrawal, 'provider_unknown', 'Respons Midtrans belum dapat dipastikan; saldo tetap dicadangkan.');

            return response()->json([
                'message' => 'Midtrans belum mengonfirmasi status payout. Saldo tetap dicadangkan.',
            ], 502);
        }

        $this->releaseAndFail($request, $withdrawal, $wallets, 'Midtrans menolak pembuatan payout.');

        return response()->json([
            'message' => 'Midtrans menolak payout. Saldo dikembalikan ke wallet seller.',
        ], 422);
    }

    private function claimForProviderAction(
        Request $request,
        int $withdrawalId,
        string $expectedStatus,
        string $claimedStatus,
        string $note
    ): ?WithdrawalRequest {
        return DB::transaction(function () use ($request, $withdrawalId, $expectedStatus, $claimedStatus, $note) {
            $withdrawal = WithdrawalRequest::query()->lockForUpdate()->findOrFail($withdrawalId);
            if ($withdrawal->status !== $expectedStatus || ! $withdrawal->provider_reference) {
                return null;
            }

            $this->recordStatus($request, $withdrawal, $expectedStatus, $claimedStatus, $note);
            $withdrawal->update(['status' => $claimedStatus]);

            return $withdrawal;
        });
    }

    private function payoutCredentialsAvailable(): bool
    {
        $gateway = PaymentGatewayConfig::query()
            ->where('provider', 'midtrans')
            ->where('is_active', true)
            ->first();

        $creatorKey = $gateway?->credentials['iris_creator_key'] ?? null;
        $approverKey = $gateway?->credentials['iris_approver_key'] ?? null;

        return is_string($creatorKey) && trim($creatorKey) !== ''
            && is_string($approverKey) && trim($approverKey) !== '';
    }

    private function releaseAndFail(
        Request $request,
        WithdrawalRequest $withdrawal,
        SellerWalletService $wallets,
        string $note,
        string $status = 'failed'
    ): void {
        DB::transaction(function () use ($request, $withdrawal, $wallets, $note, $status) {
            $locked = WithdrawalRequest::query()->lockForUpdate()->findOrFail($withdrawal->id);
            if (in_array($locked->status, ['failed', 'rejected', 'paid'], true)) {
                return;
            }

            $wallet = SellerWallet::query()->lockForUpdate()->findOrFail($locked->wallet_id);
            $wallets->releaseWithdrawal(
                $wallet,
                (float) $locked->amount,
                'withdrawal:'.$locked->id.':debit'
            );
            $this->recordStatus($request, $locked, $locked->status, $status, $note);
            $locked->update(['status' => $status]);
        });
    }

    private function changeStatus(
        Request $request,
        WithdrawalRequest $withdrawal,
        string $status,
        string $note,
        $processedAt = null
    ): void {
        DB::transaction(function () use ($request, $withdrawal, $status, $note, $processedAt) {
            $locked = WithdrawalRequest::query()->lockForUpdate()->findOrFail($withdrawal->id);
            if ($locked->status === $status || in_array($locked->status, ['paid', 'failed', 'rejected'], true)) {
                return;
            }

            $this->recordStatus($request, $locked, $locked->status, $status, $note);
            $locked->update([
                'status' => $status,
                'processed_at' => $processedAt,
            ]);
        });
    }

    private function recordStatus(
        Request $request,
        WithdrawalRequest $withdrawal,
        ?string $oldStatus,
        string $newStatus,
        string $note
    ): void {
        WithdrawalStatusHistory::query()->create([
            'withdrawal_request_id' => $withdrawal->id,
            'actor_user_id' => $request->user()->id,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'note' => $note,
        ]);
    }

    private function withdrawalData(WithdrawalRequest $withdrawal): array
    {
        $destination = $withdrawal->destination_details_encrypted ?? [];

        return [
            'id' => $withdrawal->id,
            'withdrawal_number' => $withdrawal->withdrawal_number,
            'amount' => (float) $withdrawal->amount,
            'payout_provider' => $withdrawal->payout_provider,
            'status' => $withdrawal->status,
            'provider_reference' => $withdrawal->provider_reference,
            'processed_at' => $withdrawal->processed_at,
            'created_at' => $withdrawal->created_at,
            'shop' => [
                'id' => $withdrawal->wallet?->shop?->id,
                'name' => $withdrawal->wallet?->shop?->name,
                'seller_name' => $withdrawal->wallet?->shop?->user?->name,
            ],
            'payout_account' => $destination
                ? $this->maskedAccount(
                    $destination['bank_code'] ?? '',
                    $destination['account_holder'] ?? '',
                    $destination['account_number'] ?? ''
                )
                : null,
        ];
    }

    private function maskedAccount(string $bankCode, string $holder, string $number): array
    {
        return [
            'bank_code' => $bankCode,
            'account_holder' => $holder,
            'masked_account_number' => str_repeat('*', max(0, strlen($number) - 4)).substr($number, -4),
        ];
    }
}
