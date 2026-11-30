<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentTransferProof;
use App\Models\User;
use App\Models\VoucherClaim;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
