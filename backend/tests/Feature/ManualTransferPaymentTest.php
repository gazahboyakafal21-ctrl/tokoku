<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentGatewayConfig;
use App\Models\PaymentTransferProof;
use App\Models\PlatformSetting;
use App\Models\SellerOrder;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherClaim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpZip\ZipFile;
use setasign\Fpdi\Tfpdf\Fpdi;
use Tests\TestCase;

class ManualTransferPaymentTest extends TestCase
{
    use RefreshDatabase;

    private function member(): User
    {
        $user = User::factory()->create();
        $user->forceFill([
            'role' => 'member',
            'status' => 'active',
        ])->save();

        return $user;
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill([
            'role' => 'admin',
            'status' => 'active',
        ])->save();

        return $user;
    }

    private function pendingTransfer(User $buyer, array $orderOverrides = []): array
    {
        $order = Order::query()->create(array_merge([
            'user_id' => $buyer->id,
            'order_number' => 'ORD-'.Str::upper(Str::random(16)),
            'subtotal' => 150000,
            'grand_total' => 150000,
            'payment_status' => 'pending',
            'status' => 'pending',
        ], $orderOverrides));

        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'payment_number' => 'PAY-'.Str::upper(Str::random(16)),
            'provider' => 'manual_transfer',
            'provider_reference' => $order->order_number,
            'amount' => 150000,
            'currency' => 'IDR',
            'payment_method' => 'bank_transfer',
            'status' => 'pending',
            'expired_at' => now()->addDay(),
            'provider_response' => [],
        ]);

        return [$order, $payment];
    }

    private function reserveVoucherForOrder(User $buyer, Order $order): VoucherClaim
    {
        $voucher = Voucher::query()->create([
            'code' => 'MANUAL'.Str::upper(Str::random(10)),
            'name' => 'Voucher Test 50%',
            'discount_type' => 'shipping_percent',
            'discount_value' => 50,
            'max_discount_amount' => 5000,
            'max_claims' => 100,
            'new_user_only' => true,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            'is_active' => true,
        ]);

        return VoucherClaim::query()->create([
            'voucher_id' => $voucher->id,
            'user_id' => $buyer->id,
            'claimed_at' => now(),
            'used_order_id' => $order->id,
            'shipping_amount' => 20000,
            'discount_amount' => 5000,
        ]);
    }

    private function upload(User $buyer, Order $order)
    {
        return $this->actingAs($buyer, 'sanctum')
            ->post("/api/orders/{$order->id}/manual-transfer-proof", [
                'proof' => UploadedFile::fake()->create(
                    'transfer.pdf',
                    128,
                    'application/pdf'
                ),
            ]);
    }

    private function pdfFile(string $filename): UploadedFile
    {
        $pdf = new Fpdi;
        $pdf->AddPage();
        $pdf->SetFont('Helvetica', '', 12);
        $pdf->Text(10, 20, 'Original test deliverable');

        return UploadedFile::fake()->createWithContent($filename, $pdf->Output('S'));
    }

    private function pngFile(string $filename): UploadedFile
    {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data))
            .$type.$data.pack('N', crc32($type.$data));
        $image = "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNC5', 1, 1, 8, 2, 0, 0, 0))
            .$chunk('IDAT', gzcompress("\x00\xff\x00\x00"))
            .$chunk('IEND', '');

        return UploadedFile::fake()->createWithContent($filename, $image);
    }

    private function archiveFile(string $filename, array $entries): UploadedFile
    {
        $archive = new ZipFile;
        foreach ($entries as $entryName => $contents) {
            $archive->addFromString($entryName, $contents);
        }

        $path = tempnam(sys_get_temp_dir(), 'sitoko-test-zip-');
        $archive->saveAsFile($path);
        $contents = file_get_contents($path);
        unlink($path);
        $this->assertNotFalse($contents);

        return UploadedFile::fake()->createWithContent($filename, $contents);
    }

    private function pendingServiceTransfer(
        User $buyer,
        User $seller,
        string $provider = 'manual_transfer'
    ): array {
        $shop = $seller->shop()->create([
            'name' => 'Toko Layanan',
            'slug' => 'toko-layanan-'.$seller->id,
            'description' => 'Toko untuk layanan test',
            'status' => 'active',
            'province' => 'JAWA BARAT',
            'city' => 'KOTA SERANG',
            'district' => 'SERANG',
            'subdistrict' => 'CIPARE',
            'postal_code' => '42111',
            'address_line' => 'Jl. Test',
        ]);
        $order = Order::query()->create([
            'user_id' => $buyer->id,
            'order_number' => 'ORD-'.Str::upper(Str::random(16)),
            'subtotal' => 100000,
            'grand_total' => 100000,
            'payment_status' => 'pending',
            'status' => 'pending',
        ]);
        $sellerOrder = SellerOrder::query()->create([
            'order_id' => $order->id,
            'shop_id' => $shop->id,
            'seller_user_id' => $seller->id,
            'seller_order_number' => 'SO-'.Str::upper(Str::random(16)),
            'shop_name' => $shop->name,
            'subtotal' => 100000,
            'total_amount' => 100000,
            'status' => 'pending',
        ]);
        $item = OrderItem::query()->create([
            'seller_order_id' => $sellerOrder->id,
            'listing_type' => 'service',
            'listing_title' => 'Desain logo',
            'quantity' => 1,
            'unit_price' => 100000,
            'subtotal' => 100000,
        ]);
        $serviceOrder = ServiceOrder::query()->create([
            'order_item_id' => $item->id,
            'seller_user_id' => $seller->id,
            'buyer_user_id' => $buyer->id,
            'agreed_price' => 100000,
            'dp_percentage' => 50,
            'dp_amount' => 50000,
            'remaining_amount' => 50000,
            'free_revision_limit' => 0,
            'agreed_scope' => 'Desain logo sesuai brief.',
            'status' => 'awaiting_dp',
        ]);
        $dp = $serviceOrder->milestones()->create([
            'milestone_type' => 'dp',
            'amount' => 50000,
            'payment_status' => 'pending',
        ]);
        $final = $serviceOrder->milestones()->create([
            'milestone_type' => 'final',
            'amount' => 50000,
            'payment_status' => 'pending',
        ]);
        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'payment_number' => 'PAY-'.Str::upper(Str::random(16)),
            'provider' => $provider,
            'provider_reference' => $order->order_number,
            'amount' => 50000,
            'currency' => 'IDR',
            'payment_method' => $provider === 'midtrans' ? 'snap' : 'bank_transfer',
            'status' => 'pending',
            'expired_at' => now()->addDay(),
            'provider_response' => [],
        ]);

        return [$order, $sellerOrder, $serviceOrder, $dp, $final, $payment];
    }

    public function test_admin_can_configure_manual_transfer_account_and_buyer_can_read_instructions(): void
    {
        $admin = $this->admin();
        $buyer = $this->member();

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/manual-transfers/account', [
                'bank_name' => 'Bank Test',
                'account_number' => '1234567890',
                'account_holder' => 'SiTOKO Indonesia',
            ])
            ->assertOk()
            ->assertJsonPath('account.bank_name', 'Bank Test');

        $this->actingAs($buyer, 'sanctum')
            ->getJson('/api/payment/manual-transfer/instructions')
            ->assertOk()
            ->assertJsonPath('configured', true)
            ->assertJsonPath('account.bank_name', 'Bank Test')
            ->assertJsonPath('account.account_number', '1234567890')
            ->assertJsonPath('account.account_holder', 'SiTOKO Indonesia')
            ->assertJsonPath('payment_method', 'manual_transfer');
    }

    public function test_upload_keeps_payment_pending_and_proof_file_is_admin_only(): void
    {
        Storage::fake('local');

        $buyer = $this->member();
        $otherBuyer = $this->member();
        $admin = $this->admin();
        [$order, $payment] = $this->pendingTransfer($buyer);

        $response = $this->upload($buyer, $order)
            ->assertCreated()
            ->assertJsonPath('proof.status', 'pending');

        $proof = PaymentTransferProof::query()->findOrFail(
            $response->json('proof.id')
        );

        $this->assertTrue(Storage::disk('local')->exists($proof->file_path));
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame('pending', $order->fresh()->payment_status);

        // Pembeli lain tidak dapat mengunggah bukti untuk pesanan ini.
        $this->actingAs($otherBuyer, 'sanctum')
            ->post("/api/orders/{$order->id}/manual-transfer-proof", [
                'proof' => UploadedFile::fake()->create(
                    'other.pdf',
                    100,
                    'application/pdf'
                ),
            ])
            ->assertNotFound();

        // Endpoint file bukti berada di area admin.
        $this->actingAs($buyer, 'sanctum')
            ->get("/api/admin/manual-transfers/proofs/{$proof->id}/file")
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->get("/api/admin/manual-transfers/proofs/{$proof->id}/file")
            ->assertOk();
    }

    public function test_second_pending_proof_is_rejected_and_temporary_file_is_removed(): void
    {
        Storage::fake('local');

        $buyer = $this->member();
        [$order, $payment] = $this->pendingTransfer($buyer);

        $this->upload($buyer, $order)->assertCreated();

        $this->actingAs($buyer, 'sanctum')
            ->post("/api/orders/{$order->id}/manual-transfer-proof", [
                'proof' => UploadedFile::fake()->create(
                    'duplicate.pdf',
                    100,
                    'application/pdf'
                ),
            ])
            ->assertStatus(409);

        $this->assertDatabaseCount('payment_transfer_proofs', 1);
        $this->assertCount(
            1,
            Storage::disk('local')->allFiles('payment-proofs/'.$payment->id)
        );
    }

    public function test_admin_approval_marks_payment_and_order_paid_once(): void
    {
        Storage::fake('local');

        $buyer = $this->member();
        $admin = $this->admin();
        [$order, $payment] = $this->pendingTransfer($buyer);

        $response = $this->upload($buyer, $order)->assertCreated();
        $proofId = $response->json('proof.id');
        $voucherClaim = $this->reserveVoucherForOrder($buyer, $order);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/manual-transfers/proofs/{$proofId}/approve")
            ->assertOk();

        $this->assertDatabaseHas('payment_transfer_proofs', [
            'id' => $proofId,
            'status' => 'approved',
            'reviewed_by' => $admin->id,
        ]);

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('MANUAL-'.$proofId, $payment->fresh()->provider_reference);
        $this->assertNotNull($payment->fresh()->paid_at);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertNotNull($voucherClaim->fresh()->used_at);
        $this->assertSame($order->id, $voucherClaim->fresh()->used_order_id);

        // Persetujuan kedua tidak boleh memproses pembayaran lagi.
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/manual-transfers/proofs/{$proofId}/approve")
            ->assertStatus(409);
    }

    public function test_service_dp_stays_partial_until_uploaded_deliverable_is_fully_paid(): void
    {
        Storage::fake('local');
        $buyer = $this->member();
        $seller = $this->member();
        $admin = $this->admin();
        [$order, $sellerOrder, $serviceOrder, $dp, $final] = $this->pendingServiceTransfer($buyer, $seller);

        $initialProofId = $this->upload($buyer, $order)->assertCreated()->json('proof.id');
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/manual-transfers/proofs/{$initialProofId}/approve")
            ->assertOk();

        $this->assertSame('partially_paid', $order->fresh()->payment_status);
        $this->assertSame('paid', $dp->fresh()->payment_status);
        $this->assertSame('pending', $final->fresh()->payment_status);
        $this->assertSame('in_progress', $serviceOrder->fresh()->status);
        $paidAmount = (int) $order->payments()->where('status', 'paid')->sum('amount');
        $this->assertSame(50000, $paidAmount);
        $this->assertSame(50000, (int) $order->grand_total - $paidAmount);

        $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/service-orders/{$serviceOrder->id}/final-payment")
            ->assertStatus(409);

        $this->actingAs($seller, 'sanctum')
            ->putJson("/api/seller/orders/{$sellerOrder->id}/status", ['status' => 'processing'])
            ->assertOk()
            ->assertJsonPath('order.status', 'processing');

        $this->actingAs($seller, 'sanctum')
            ->getJson('/api/seller/orders')
            ->assertOk()
            ->assertJsonPath('data.0.items.0.service_order.status', 'in_progress')
            ->assertJsonPath('data.0.items.0.service_order.milestones.0.payment_status', 'paid');

        $this->assertSame('partially_paid', $order->fresh()->payment_status);

        $deliverableResponse = $this->actingAs($seller, 'sanctum')
            ->post('/api/seller/service-orders/'.$serviceOrder->id.'/deliverables', [
                'file' => $this->pdfFile('hasil-desain.pdf'),
            ])
            ->assertCreated()
            ->assertJsonPath('deliverable.status', 'uploaded');
        $deliverableId = $deliverableResponse->json('deliverable.id');
        $deliverable = $serviceOrder->deliverables()->findOrFail($deliverableId);
        $this->assertNotSame($deliverable->file_path, $deliverable->preview_path);
        Storage::disk('local')->assertExists($deliverable->preview_path);

        $this->actingAs($buyer, 'sanctum')
            ->get("/api/service-deliverables/{$deliverableId}/download")
            ->assertNotFound();
        $this->actingAs($buyer, 'sanctum')
            ->get("/api/service-deliverables/{$deliverableId}/preview")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        Storage::disk('local')->delete($deliverable->preview_path);
        $deliverable->update(['preview_path' => null]);
        $this->actingAs($buyer, 'sanctum')
            ->get("/api/service-deliverables/{$deliverableId}/preview")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertNotNull($deliverable->fresh()->preview_path);

        $imageUpload = $this->actingAs($seller, 'sanctum')
            ->post('/api/seller/service-orders/'.$serviceOrder->id.'/deliverables', [
                'file' => $this->pngFile('hasil-pratinjau.png'),
            ])
            ->assertCreated();
        $imageDeliverableId = $imageUpload->json('deliverable.id');
        $this->actingAs($buyer, 'sanctum')
            ->get("/api/service-deliverables/{$imageDeliverableId}/preview")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $docxUpload = $this->actingAs($seller, 'sanctum')
            ->post('/api/seller/service-orders/'.$serviceOrder->id.'/deliverables', [
                'file' => $this->archiveFile('hasil-word.docx', [
                    '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"></Types>',
                    'word/document.xml' => '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Konten pratinjau Word</w:t></w:r></w:p></w:body></w:document>',
                ]),
            ])
            ->assertCreated();
        $docxDeliverableId = $docxUpload->json('deliverable.id');
        $this->actingAs($buyer, 'sanctum')
            ->get("/api/service-deliverables/{$docxDeliverableId}/preview")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $zipUpload = $this->actingAs($seller, 'sanctum')
            ->post('/api/seller/service-orders/'.$serviceOrder->id.'/deliverables', [
                'file' => $this->archiveFile('paket.zip', [
                    'dokumen/hasil.pdf' => 'dummy content',
                    'catatan.txt' => 'tidak diekstrak',
                ]),
            ])
            ->assertCreated();
        $zipDeliverableId = $zipUpload->json('deliverable.id');
        $this->actingAs($buyer, 'sanctum')
            ->getJson("/api/service-deliverables/{$zipDeliverableId}/preview")
            ->assertOk()
            ->assertJsonPath('type', 'archive')
            ->assertJsonPath('entry_count', 2)
            ->assertJsonFragment(['dokumen/hasil.pdf'])
            ->assertJsonFragment(['catatan.txt']);

        $largeUpload = $this->actingAs($seller, 'sanctum')
            ->post('/api/seller/service-orders/'.$serviceOrder->id.'/deliverables', [
                'file' => UploadedFile::fake()->create('hasil-besar.txt', 11 * 1024, 'text/plain'),
            ])
            ->assertCreated();
        $this->assertSame(11 * 1024 * 1024, $largeUpload->json('deliverable.file_size'));

        PlatformSetting::query()->create([
            'setting_key' => 'manual_transfer_account',
            'setting_value' => [
                'bank_name' => 'Bank Test',
                'account_number' => '1234567890',
                'account_holder' => 'SiTOKO',
            ],
        ]);
        $finalPaymentResponse = $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/service-orders/{$serviceOrder->id}/final-payment")
            ->assertOk()
            ->assertJsonPath('payment.amount', '50000.00');
        $finalPaymentId = $finalPaymentResponse->json('payment.id');

        $finalProofId = $this->upload($buyer, $order)
            ->assertCreated()
            ->json('proof.id');
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/manual-transfers/proofs/{$finalProofId}/approve")
            ->assertOk();

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame(100000, (int) $order->payments()->where('status', 'paid')->sum('amount'));
        $this->assertSame('paid', $final->fresh()->payment_status);
        $this->assertSame('completed', $serviceOrder->fresh()->status);
        $this->assertSame('completed', $sellerOrder->fresh()->status);
        $this->assertSame('released', $serviceOrder->deliverables()->findOrFail($deliverableId)->status);
        $this->assertSame('paid', Payment::query()->findOrFail($finalPaymentId)->status);

        $this->actingAs($buyer, 'sanctum')
            ->get("/api/service-deliverables/{$deliverableId}/download")
            ->assertOk();
    }

    public function test_midtrans_final_payment_is_a_separate_milestone_before_file_release(): void
    {
        Storage::fake('local');
        PaymentGatewayConfig::query()->create([
            'provider' => 'midtrans',
            'display_name' => 'Midtrans',
            'environment' => 'sandbox',
            'is_active' => true,
            'credentials' => [
                'server_key' => 'sandbox-service-key',
                'client_key' => 'sandbox-service-client-key',
            ],
            'payment_methods' => ['snap'],
        ]);
        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'final-service-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/final-service-token',
            ], 201),
        ]);

        $buyer = $this->member();
        $seller = $this->member();
        [$order, , $serviceOrder, $dp, $final] = $this->pendingServiceTransfer($buyer, $seller, 'midtrans');
        $initialPayment = $order->payments()->firstOrFail();
        $initialPayload = [
            'order_id' => $order->order_number,
            'transaction_id' => 'MIDTRANS-DP-TRANSACTION',
            'transaction_status' => 'settlement',
            'status_code' => '200',
            'gross_amount' => '50000.00',
            'payment_type' => 'bank_transfer',
        ];
        $initialPayload['signature_key'] = hash(
            'sha512',
            $initialPayload['order_id'].$initialPayload['status_code'].$initialPayload['gross_amount'].'sandbox-service-key'
        );

        $this->postJson('/api/payments/midtrans/notification', $initialPayload)->assertOk();
        $this->assertSame('partially_paid', $order->fresh()->payment_status);
        $this->assertSame('paid', $dp->fresh()->payment_status);

        $this->actingAs($seller, 'sanctum')
            ->post('/api/seller/service-orders/'.$serviceOrder->id.'/deliverables', [
                'file' => $this->pdfFile('hasil-final.pdf'),
            ])
            ->assertCreated();

        $finalResponse = $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/service-orders/{$serviceOrder->id}/final-payment")
            ->assertOk()
            ->assertJsonPath('payment_token', 'final-service-token')
            ->assertJsonPath('payment_client_key', 'sandbox-service-client-key')
            ->assertJsonMissingPath('payment_url');
        $finalPaymentNumber = $finalResponse->json('payment.payment_number');
        $finalPayload = [
            'order_id' => $finalPaymentNumber,
            'transaction_id' => 'MIDTRANS-FINAL-TRANSACTION',
            'transaction_status' => 'settlement',
            'status_code' => '200',
            'gross_amount' => '50000.00',
            'payment_type' => 'bank_transfer',
        ];
        $finalPayload['signature_key'] = hash(
            'sha512',
            $finalPayload['order_id'].$finalPayload['status_code'].$finalPayload['gross_amount'].'sandbox-service-key'
        );

        $this->postJson('/api/payments/midtrans/notification', $finalPayload)->assertOk();

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('paid', $final->fresh()->payment_status);
        $this->assertSame('paid', $initialPayment->fresh()->status);
        $this->assertSame('completed', $serviceOrder->fresh()->status);
        $this->assertSame('released', $serviceOrder->deliverables()->firstOrFail()->status);
    }

    public function test_admin_rejection_keeps_payment_pending_and_buyer_can_resubmit(): void
    {
        Storage::fake('local');

        $buyer = $this->member();
        $admin = $this->admin();
        [$order, $payment] = $this->pendingTransfer($buyer);

        $firstResponse = $this->upload($buyer, $order)->assertCreated();
        $firstProofId = $firstResponse->json('proof.id');

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/manual-transfers/proofs/{$firstProofId}/reject", [
                'reason' => 'Nominal transfer belum sesuai.',
            ])
            ->assertOk();

        $this->assertDatabaseHas('payment_transfer_proofs', [
            'id' => $firstProofId,
            'status' => 'rejected',
            'reviewed_by' => $admin->id,
            'rejection_reason' => 'Nominal transfer belum sesuai.',
        ]);

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame('pending', $order->fresh()->payment_status);

        // Setelah bukti lama ditolak, pembeli boleh mengunggah bukti baru.
        $secondResponse = $this->upload($buyer, $order)->assertCreated();

        $this->assertNotSame($firstProofId, $secondResponse->json('proof.id'));
        $this->assertSame('pending', $secondResponse->json('proof.status'));
        $this->assertDatabaseCount('payment_transfer_proofs', 2);
    }

    public function test_admin_cannot_approve_proof_for_cancelled_order(): void
    {
        Storage::fake('local');

        $buyer = $this->member();
        $admin = $this->admin();
        [$order, $payment] = $this->pendingTransfer($buyer, [
            'status' => 'cancelled',
        ]);

        $path = 'payment-proofs/'.$payment->id.'/existing.pdf';
        Storage::disk('local')->put($path, 'test proof');

        $proof = PaymentTransferProof::query()->create([
            'payment_id' => $payment->id,
            'uploaded_by' => $buyer->id,
            'file_path' => $path,
            'mime_type' => 'application/pdf',
            'file_size' => 11,
            'status' => 'pending',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/manual-transfers/proofs/{$proof->id}/approve")
            ->assertStatus(409);

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame('pending', $order->fresh()->payment_status);
        $this->assertSame('pending', $proof->fresh()->status);
    }

    public function test_admin_cannot_approve_expired_payment(): void
    {
        Storage::fake('local');

        $buyer = $this->member();
        $admin = $this->admin();
        [$order, $payment] = $this->pendingTransfer($buyer);

        $payment->update(['expired_at' => now()->subMinute()]);

        $path = 'payment-proofs/'.$payment->id.'/expired.pdf';
        Storage::disk('local')->put($path, 'test proof');

        $proof = PaymentTransferProof::query()->create([
            'payment_id' => $payment->id,
            'uploaded_by' => $buyer->id,
            'file_path' => $path,
            'mime_type' => 'application/pdf',
            'file_size' => 10,
            'status' => 'pending',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/manual-transfers/proofs/{$proof->id}/approve")
            ->assertStatus(409);

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame('pending', $order->fresh()->payment_status);
        $this->assertSame('pending', $proof->fresh()->status);
    }

    public function test_member_cannot_access_admin_manual_transfer_queue(): void
    {
        $member = $this->member();

        $this->actingAs($member, 'sanctum')
            ->getJson('/api/admin/manual-transfers/proofs')
            ->assertForbidden();
    }
}
