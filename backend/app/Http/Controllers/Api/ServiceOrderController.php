<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PlatformSetting;
use App\Models\ServiceDeliverable;
use App\Models\ServiceMilestone;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderStatusHistory;
use App\Services\MidtransService;
use App\Services\ServiceDeliverablePreviewGenerationException;
use App\Services\ServiceDeliverablePreviewGenerator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\FilesystemException;
use PhpZip\Exception\ZipException;
use PhpZip\ZipFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ServiceOrderController extends Controller
{
    public function uploadDeliverable(
        Request $request,
        ServiceDeliverablePreviewGenerator $previewGenerator,
        int $serviceOrderId
    ): JsonResponse {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,zip,txt,rtf,odt,ods,odp,csv,jpg,jpeg,png,webp', 'max:51200'],
        ], [
            'file.max' => 'Ukuran file hasil maksimal 50 MB.',
        ]);
        $shop = $request->user()->shop;
        abort_unless($shop?->isAvailable(), 403, 'Toko tidak aktif atau sedang ditangguhkan.');

        $serviceOrder = ServiceOrder::query()
            ->whereKey($serviceOrderId)
            ->where('seller_user_id', $request->user()->id)
            ->whereHas('orderItem.sellerOrder', fn ($query) => $query->where('shop_id', $shop->id))
            ->firstOrFail();
        $file = $validated['file'];
        $path = $file->store('service-deliverables/'.$serviceOrder->id, 'local');
        $extension = strtolower($file->getClientOriginalExtension());
        $previewPath = null;
        if (
            in_array($file->getMimeType(), ['application/pdf', 'image/jpeg', 'image/png'], true)
            || $extension === 'docx'
        ) {
            $previewPath = 'service-deliverables/'.$serviceOrder->id.'/previews/'.Str::uuid().'.pdf';
            $temporaryPreview = tempnam(sys_get_temp_dir(), 'sitoko-preview-');

            if ($temporaryPreview === false) {
                Storage::disk('local')->delete($path);

                return response()->json([
                    'message' => 'Server tidak dapat menyiapkan pratinjau. Silakan coba kembali.',
                ], 503);
            }

            try {
                $previewGenerator->generate(
                    Storage::disk('local')->path($path),
                    $file->getMimeType(),
                    $temporaryPreview,
                    $extension,
                );
                $previewStream = fopen($temporaryPreview, 'rb');
                if ($previewStream === false) {
                    throw new ServiceDeliverablePreviewGenerationException(
                        'Server gagal menyimpan file pratinjau. Silakan coba kembali.',
                    );
                }
                if (! Storage::disk('local')->put($previewPath, $previewStream)) {
                    throw new ServiceDeliverablePreviewGenerationException(
                        'Server gagal menyimpan file pratinjau. Silakan coba kembali.',
                    );
                }
                fclose($previewStream);
            } catch (ServiceDeliverablePreviewGenerationException $exception) {
                report($exception->getPrevious() ?? $exception);
                Storage::disk('local')->delete($path);
                Storage::disk('local')->delete($previewPath);

                return response()->json(['message' => $exception->getMessage()], 422);
            } catch (FilesystemException $exception) {
                report($exception);
                Storage::disk('local')->delete($path);
                Storage::disk('local')->delete($previewPath);

                return response()->json([
                    'message' => 'Server gagal menyimpan file pratinjau. Silakan coba kembali.',
                ], 503);
            } finally {
                if (is_resource($previewStream ?? null)) {
                    fclose($previewStream);
                }
                if (is_file($temporaryPreview)) {
                    unlink($temporaryPreview);
                }
            }
        }

        try {
            $deliverable = DB::transaction(function () use ($request, $serviceOrder, $file, $path, $previewPath) {
                $lockedServiceOrder = ServiceOrder::query()
                    ->lockForUpdate()
                    ->findOrFail($serviceOrder->id);
                $dpPaid = $lockedServiceOrder->milestones()
                    ->where('milestone_type', 'dp')
                    ->where('payment_status', 'paid')
                    ->exists();
                $finalPaid = $lockedServiceOrder->milestones()
                    ->where('milestone_type', 'final')
                    ->where('payment_status', 'paid')
                    ->exists();

                if (! $dpPaid || $finalPaid || ! in_array($lockedServiceOrder->status, ['in_progress', 'delivered'], true)) {
                    abort(409, 'Hasil layanan hanya dapat diunggah setelah DP diterima dan sebelum pelunasan.');
                }

                $oldStatus = $lockedServiceOrder->status;
                $version = (int) $lockedServiceOrder->deliverables()->max('version') + 1;
                $deliverable = $lockedServiceOrder->deliverables()->create([
                    'uploaded_by' => $request->user()->id,
                    'storage_disk' => 'local',
                    'file_path' => $path,
                    'original_filename' => mb_substr(basename($file->getClientOriginalName()), 0, 255),
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'file_size' => $file->getSize(),
                    'checksum_sha256' => hash_file('sha256', $file->getRealPath()),
                    'version' => $version,
                    'preview_path' => $previewPath,
                    'preview_generated_at' => $previewPath ? now() : null,
                    'status' => 'uploaded',
                    'uploaded_at' => now(),
                ]);
                $lockedServiceOrder->update([
                    'status' => 'delivered',
                    'delivered_at' => now(),
                ]);

                if ($oldStatus !== 'delivered') {
                    ServiceOrderStatusHistory::query()->create([
                        'service_order_id' => $lockedServiceOrder->id,
                        'actor_user_id' => $request->user()->id,
                        'old_status' => $oldStatus,
                        'new_status' => 'delivered',
                        'note' => 'Seller mengunggah hasil layanan; menunggu pelunasan customer.',
                    ]);
                }

                return $deliverable;
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            if ($previewPath) {
                Storage::disk('local')->delete($previewPath);
            }
            throw $exception;
        }

        return response()->json([
            'message' => 'File hasil berhasil diunggah. Pratinjau PDF, DOCX, JPG, dan PNG ber-watermark; ZIP menampilkan daftar isi. File asli tersedia setelah pelunasan.',
            'deliverable' => $deliverable,
        ], 201);
    }

    public function createFinalPayment(
        Request $request,
        MidtransService $midtrans,
        int $serviceOrderId
    ): JsonResponse {
        $serviceOrder = ServiceOrder::query()
            ->whereKey($serviceOrderId)
            ->where('buyer_user_id', $request->user()->id)
            ->with(['orderItem.sellerOrder.order.user', 'milestones', 'deliverables'])
            ->firstOrFail();
        $finalMilestone = $serviceOrder->milestones->firstWhere('milestone_type', 'final');
        $dpMilestone = $serviceOrder->milestones->firstWhere('milestone_type', 'dp');

        if (
            ! $finalMilestone
            || ! $dpMilestone
            || $dpMilestone->payment_status !== 'paid'
            || $finalMilestone->payment_status === 'paid'
            || $serviceOrder->status !== 'delivered'
            || ! $serviceOrder->deliverables->contains(fn ($item) => $item->status === 'uploaded')
        ) {
            return response()->json([
                'message' => 'Pelunasan tersedia setelah DP diterima dan seller mengunggah hasil layanan.',
            ], 409);
        }

        $order = $serviceOrder->orderItem->sellerOrder->order;
        $initialPayment = $order->payments()
            ->whereNull('service_milestone_id')
            ->where('status', 'paid')
            ->oldest('id')
            ->first();

        if (! $initialPayment || ! in_array($initialPayment->provider, ['manual_transfer', 'midtrans'], true)) {
            return response()->json(['message' => 'Metode pembayaran awal tidak dapat digunakan untuk pelunasan.'], 409);
        }

        $unknownPayment = $order->payments()
            ->where('service_milestone_id', $finalMilestone->id)
            ->where('status', 'provider_unknown')
            ->exists();
        if ($unknownPayment) {
            return response()->json([
                'message' => 'Status pembayaran Midtrans belum dapat dipastikan. Hubungi admin sebelum mencoba lagi.',
            ], 409);
        }

        $pendingPayment = $order->payments()
            ->where('status', 'pending')
            ->first();
        if ($pendingPayment && $pendingPayment->expired_at?->isPast()) {
            $pendingPayment->update(['status' => 'failed']);
            $pendingPayment = null;
        }
        if ($pendingPayment) {
            if ((int) $pendingPayment->service_milestone_id === (int) $finalMilestone->id) {
                return $this->finalPaymentResponse($pendingPayment);
            }

            return response()->json([
                'message' => 'Selesaikan pembayaran yang sedang menunggu terlebih dahulu.',
            ], 409);
        }

        if ($initialPayment->provider === 'manual_transfer') {
            $account = PlatformSetting::query()
                ->where('setting_key', 'manual_transfer_account')
                ->value('setting_value');
            if (
                ! is_array($account)
                || empty($account['bank_name'])
                || empty($account['account_number'])
                || empty($account['account_holder'])
            ) {
                return response()->json(['message' => 'Rekening transfer manual belum dikonfigurasi.'], 503);
            }
        }

        $payment = DB::transaction(function () use ($order, $initialPayment, $finalMilestone) {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
            $existingPending = $lockedOrder->payments()
                ->where('status', 'pending')
                ->lockForUpdate()
                ->first();
            if ($existingPending && $existingPending->expired_at?->isFuture()) {
                abort(409, 'Selesaikan pembayaran yang sedang menunggu terlebih dahulu.');
            }
            $existingPending?->update(['status' => 'failed']);

            $lockedMilestone = ServiceMilestone::query()
                ->lockForUpdate()
                ->findOrFail($finalMilestone->id);
            if ($lockedMilestone->payment_status === 'paid') {
                abort(409, 'Pelunasan layanan ini sudah diterima.');
            }

            $paymentNumber = 'PAY-'.Str::upper(Str::random(16));

            return Payment::query()->create([
                'order_id' => $lockedOrder->id,
                'payment_number' => $paymentNumber,
                'provider' => $initialPayment->provider,
                'provider_reference' => $initialPayment->provider === 'midtrans' ? $paymentNumber : null,
                'amount' => $lockedMilestone->amount,
                'currency' => 'IDR',
                'payment_method' => $initialPayment->payment_method,
                'status' => 'pending',
                'expired_at' => now()->addDay(),
                'provider_response' => [],
                'service_milestone_id' => $lockedMilestone->id,
            ]);
        });

        if ($payment->provider === 'midtrans') {
            try {
                $gateway = $midtrans->gateway();
                $credentials = $gateway->credentials ?? [];
                if (! is_string($credentials['client_key'] ?? null) || trim($credentials['client_key']) === '') {
                    throw new \RuntimeException('Client Key Midtrans belum dikonfigurasi untuk pembayaran di halaman SiTOKO.');
                }
                $response = $midtrans->createSnapTransaction($credentials, $gateway->environment, [
                    'transaction_details' => [
                        'order_id' => $payment->payment_number,
                        'gross_amount' => (int) round((float) $payment->amount),
                    ],
                    'customer_details' => [
                        'first_name' => $request->user()->name ?: 'Pembeli',
                        'email' => $request->user()->email,
                    ],
                ]);
            } catch (ConnectionException) {
                $payment->update(['status' => 'provider_unknown']);

                return response()->json([
                    'message' => 'Status pembuatan pembayaran belum dapat dipastikan. Perbarui halaman sebelum mencoba lagi.',
                ], 502);
            } catch (\RuntimeException $exception) {
                $payment->update(['status' => 'failed']);

                return response()->json(['message' => $exception->getMessage()], 503);
            }

            $snapToken = $response->json('token');
            if (! $response->successful() || ! is_string($snapToken) || trim($snapToken) === '') {
                $payment->update(['status' => 'provider_unknown']);

                return response()->json(['message' => 'Token pembayaran Midtrans belum dapat dipastikan. Hubungi admin sebelum mencoba lagi.'], 502);
            }

            $payment->update([
                'provider_reference' => $payment->payment_number,
                'provider_response' => [
                    'snap_token' => $snapToken,
                    'client_key' => $credentials['client_key'],
                    'environment' => $gateway->environment,
                ],
            ]);
        }

        return $this->finalPaymentResponse($payment->fresh());
    }

    private function finalPaymentResponse(Payment $payment): JsonResponse
    {
        $response = [
            'message' => 'Tagihan pelunasan layanan siap dibayar.',
            'payment' => $payment,
            'payment_page_url' => '/payment/'.$payment->order_id,
        ];

        if ($payment->provider === 'midtrans') {
            $providerResponse = $payment->provider_response ?? [];
            $response['payment_token'] = $providerResponse['snap_token'] ?? null;
            $response['payment_client_key'] = $providerResponse['client_key'] ?? null;
            $response['payment_environment'] = $providerResponse['environment'] ?? 'sandbox';
        }

        return response()->json($response);
    }

    public function downloadDeliverable(Request $request, int $deliverableId): StreamedResponse
    {
        $deliverable = ServiceDeliverable::query()
            ->whereKey($deliverableId)
            ->whereHas('serviceOrder', function ($query) use ($request) {
                $query->where('buyer_user_id', $request->user()->id)
                    ->where('status', 'completed')
                    ->whereHas('milestones', fn ($milestone) => $milestone
                        ->where('milestone_type', 'final')
                        ->where('payment_status', 'paid'));
            })
            ->where('status', 'released')
            ->firstOrFail();
        $disk = Storage::disk($deliverable->storage_disk);
        abort_unless($disk->exists($deliverable->file_path), 404, 'File hasil tidak ditemukan.');

        return $disk->download(
            $deliverable->file_path,
            $deliverable->original_filename,
            ['Content-Type' => $deliverable->mime_type]
        );
    }

    public function previewDeliverable(
        Request $request,
        ServiceDeliverablePreviewGenerator $previewGenerator,
        int $deliverableId
    ) {
        $deliverable = ServiceDeliverable::query()
            ->whereKey($deliverableId)
            ->whereHas('serviceOrder', function ($query) use ($request) {
                $query->where('buyer_user_id', $request->user()->id)
                    ->where('status', 'delivered')
                    ->whereHas('milestones', fn ($milestone) => $milestone
                        ->where('milestone_type', 'dp')
                        ->where('payment_status', 'paid'))
                    ->whereHas('milestones', fn ($milestone) => $milestone
                        ->where('milestone_type', 'final')
                        ->where('payment_status', '!=', 'paid'));
            })
            ->where('status', 'uploaded')
            ->firstOrFail();

        $disk = Storage::disk($deliverable->storage_disk);
        $extension = strtolower(pathinfo($deliverable->original_filename, PATHINFO_EXTENSION));

        if ($extension === 'zip') {
            abort_unless($disk->exists($deliverable->file_path), 404, 'File arsip tidak ditemukan.');

            try {
                $archive = new ZipFile;
                $archive->openFile($disk->path($deliverable->file_path));
                $entries = $archive->getListFiles();
            } catch (ZipException $exception) {
                report($exception);

                return response()->json([
                    'message' => 'Struktur arsip ZIP tidak dapat dibaca.',
                ], 422);
            }

            return response()->json([
                'type' => 'archive',
                'entries' => array_slice($entries, 0, 500),
                'entry_count' => count($entries),
                'truncated' => count($entries) > 500,
            ]);
        }

        abort_unless(
            in_array($deliverable->mime_type, ['application/pdf', 'image/jpeg', 'image/png'], true)
                || $extension === 'docx',
            415,
            'Pratinjau tersedia untuk PDF, DOCX, JPG, JPEG, PNG, dan daftar isi ZIP. Simpan dokumen Word lama sebagai DOCX.',
        );

        if (! $deliverable->preview_path || ! $disk->exists($deliverable->preview_path)) {
            abort_unless($disk->exists($deliverable->file_path), 404, 'File hasil tidak ditemukan.');
            $temporaryPreview = tempnam(sys_get_temp_dir(), 'sitoko-preview-');
            abort_if($temporaryPreview === false, 503, 'Server tidak dapat menyiapkan pratinjau.');

            try {
                $previewGenerator->generate(
                    $disk->path($deliverable->file_path),
                    $deliverable->mime_type,
                    $temporaryPreview,
                    $extension,
                );
                $previewPath = 'service-deliverables/'.$deliverable->service_order_id.'/previews/'.Str::uuid().'.pdf';
                $previewStream = fopen($temporaryPreview, 'rb');
                abort_if($previewStream === false, 503, 'Server gagal menyiapkan pratinjau.');
                $stored = $disk->put($previewPath, $previewStream);
                fclose($previewStream);
                abort_unless($stored, 503, 'Server gagal menyimpan pratinjau.');
                $deliverable->update([
                    'preview_path' => $previewPath,
                    'preview_generated_at' => now(),
                ]);
            } catch (ServiceDeliverablePreviewGenerationException $exception) {
                report($exception->getPrevious() ?? $exception);
                abort(422, $exception->getMessage());
            } catch (FilesystemException $exception) {
                report($exception);
                abort(503, 'Server gagal menyimpan pratinjau.');
            } finally {
                if (is_resource($previewStream ?? null)) {
                    fclose($previewStream);
                }
                if (is_file($temporaryPreview)) {
                    unlink($temporaryPreview);
                }
            }
        }

        return $disk->response(
            $deliverable->preview_path,
            pathinfo($deliverable->original_filename, PATHINFO_FILENAME).'-preview.pdf',
            [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
                'X-Frame-Options' => 'SAMEORIGIN',
            ],
            'inline',
        );
    }
}
