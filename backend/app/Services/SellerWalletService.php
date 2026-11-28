<?php

namespace App\Services;

use App\Models\PlatformCommission;
use App\Models\SellerOrder;
use App\Models\SellerWallet;
use Illuminate\Support\Facades\DB;

class SellerWalletService
{
    public function creditCompletedOrder(SellerOrder $sellerOrder): void
    {
        if ($sellerOrder->status !== 'completed' || $sellerOrder->order?->payment_status !== 'paid') {
            return;
        }

        $idempotencyKey = 'seller-order:'.$sellerOrder->id.':settlement';
        if (DB::table('seller_ledger_entries')->where('idempotency_key', $idempotencyKey)->exists()) {
            return;
        }

        $commission = $sellerOrder->commission;
        $commissionAmount = (float) ($commission?->commission_amount ?? 0);
        $amount = round(max(0, (float) $sellerOrder->total_amount - $commissionAmount), 2);

        if ($amount <= 0) {
            return;
        }

        SellerWallet::query()->firstOrCreate(
            ['shop_id' => $sellerOrder->shop_id],
            ['currency' => 'IDR']
        );

        $wallet = SellerWallet::query()
            ->where('shop_id', $sellerOrder->shop_id)
            ->lockForUpdate()
            ->firstOrFail();
        $balance = round((float) $wallet->available_balance + $amount, 2);
        $wallet->update(['available_balance' => $balance]);

        $wallet->ledgerEntries()->create([
            'seller_order_id' => $sellerOrder->id,
            'entry_type' => 'seller_order_settlement',
            'balance_bucket' => 'available',
            'direction' => 'credit',
            'amount' => $amount,
            'balance_after' => $balance,
            'source_type' => 'seller_order',
            'source_id' => (string) $sellerOrder->id,
            'idempotency_key' => $idempotencyKey,
            'description' => 'Saldo pesanan selesai dan telah dibayar.',
        ]);

        if ($commission instanceof PlatformCommission) {
            $commission->update(['status' => 'settled']);
        }
    }

    public function debitForWithdrawal(SellerWallet $wallet, float $amount, string $idempotencyKey, string $description): void
    {
        $balance = round((float) $wallet->available_balance - $amount, 2);
        $wallet->update(['available_balance' => $balance]);
        $wallet->ledgerEntries()->create([
            'entry_type' => 'seller_payout',
            'balance_bucket' => 'available',
            'direction' => 'debit',
            'amount' => $amount,
            'balance_after' => $balance,
            'source_type' => 'withdrawal_request',
            'source_id' => $idempotencyKey,
            'idempotency_key' => $idempotencyKey,
            'description' => $description,
        ]);
    }

    public function releaseWithdrawal(SellerWallet $wallet, float $amount, string $idempotencyKey): void
    {
        $releaseKey = $idempotencyKey.':release';
        if (DB::table('seller_ledger_entries')->where('idempotency_key', $releaseKey)->exists()) {
            return;
        }

        $balance = round((float) $wallet->available_balance + $amount, 2);
        $wallet->update(['available_balance' => $balance]);
        $wallet->ledgerEntries()->create([
            'entry_type' => 'seller_payout_release',
            'balance_bucket' => 'available',
            'direction' => 'credit',
            'amount' => $amount,
            'balance_after' => $balance,
            'source_type' => 'withdrawal_request',
            'source_id' => $idempotencyKey,
            'idempotency_key' => $releaseKey,
            'description' => 'Saldo pencairan dikembalikan setelah payout gagal atau ditolak.',
        ]);
    }
}
