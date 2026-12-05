<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PropertySurveyRequest;
use App\Models\ServiceMilestone;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderStatusHistory;

class ServiceOrderPaymentSettlement
{
    public function settle(Payment $payment): Order
    {
        $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);

        if ($order->order_type === 'property_booking_fee') {
            $survey = PropertySurveyRequest::query()
                ->whereKey($order->property_survey_request_id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(
                $survey->status === 'booking_payment_pending'
                    && (int) $survey->booking_order_id === (int) $order->id,
                409,
                'Status booking fee properti sudah berubah.'
            );

            $sellerOrder = $order->sellerOrders()->lockForUpdate()->firstOrFail();
            $oldStatus = $sellerOrder->status;
            $sellerOrder->update(['status' => 'booking_fee_paid']);
            if ($oldStatus !== 'booking_fee_paid') {
                $sellerOrder->statusHistories()->create([
                    'old_status' => $oldStatus,
                    'new_status' => 'booking_fee_paid',
                    'note' => 'Booking fee properti diterima platform dan tidak dapat dikembalikan.',
                ]);
            }

            $survey->update(['status' => 'booked']);
            $order->update([
                'payment_status' => 'paid',
                'status' => 'processing',
            ]);

            return $order;
        }

        if ($payment->service_milestone_id) {
            $milestone = ServiceMilestone::query()
                ->lockForUpdate()
                ->findOrFail($payment->service_milestone_id);

            if ($milestone->milestone_type !== 'final') {
                abort(409, 'Tahapan pembayaran layanan tidak valid.');
            }

            $milestone->update([
                'payment_status' => 'paid',
                'paid_at' => now(),
            ]);

            $serviceOrder = ServiceOrder::query()
                ->lockForUpdate()
                ->findOrFail($milestone->service_order_id);
            $oldStatus = $serviceOrder->status;
            $serviceOrder->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);
            $serviceOrder->deliverables()
                ->where('status', 'uploaded')
                ->update(['status' => 'released', 'released_at' => now()]);

            if ($oldStatus !== 'completed') {
                ServiceOrderStatusHistory::query()->create([
                    'service_order_id' => $serviceOrder->id,
                    'old_status' => $oldStatus,
                    'new_status' => 'completed',
                    'note' => 'Pelunasan diterima; file hasil layanan tersedia untuk diunduh.',
                ]);
            }

            $sellerOrder = $serviceOrder->orderItem()->firstOrFail()->sellerOrder;
            if (
                $sellerOrder->items()->where('listing_type', 'product')->doesntExist()
                && $sellerOrder->serviceOrders()
                    ->where('status', '!=', 'completed')
                    ->doesntExist()
            ) {
                $oldSellerStatus = $sellerOrder->status;
                $sellerOrder->update(['status' => 'completed']);
                if ($oldSellerStatus !== 'completed') {
                    $sellerOrder->statusHistories()->create([
                        'old_status' => $oldSellerStatus,
                        'new_status' => 'completed',
                        'note' => 'Layanan selesai dan pelunasan telah diterima.',
                    ]);
                }
            }
        } else {
            $serviceOrders = ServiceOrder::query()
                ->whereHas('orderItem.sellerOrder', fn ($query) => $query->where('order_id', $order->id))
                ->with('milestones')
                ->lockForUpdate()
                ->get();

            foreach ($serviceOrders as $serviceOrder) {
                $dpMilestone = $serviceOrder->milestones->firstWhere('milestone_type', 'dp');
                if ($dpMilestone && $dpMilestone->payment_status !== 'paid') {
                    $dpMilestone->update([
                        'payment_status' => 'paid',
                        'paid_at' => now(),
                    ]);
                    $oldStatus = $serviceOrder->status;
                    $serviceOrder->update([
                        'status' => 'in_progress',
                        'accepted_at' => now(),
                    ]);
                    ServiceOrderStatusHistory::query()->create([
                        'service_order_id' => $serviceOrder->id,
                        'old_status' => $oldStatus,
                        'new_status' => 'in_progress',
                        'note' => 'DP diterima; seller dapat mulai mengerjakan layanan.',
                    ]);
                }
            }
        }

        $hasUnpaidFinalMilestone = ServiceMilestone::query()
            ->where('milestone_type', 'final')
            ->where('payment_status', '!=', 'paid')
            ->whereHas('serviceOrder.orderItem.sellerOrder', fn ($query) => $query->where('order_id', $order->id))
            ->exists();
        $nextPaymentStatus = $hasUnpaidFinalMilestone ? 'partially_paid' : 'paid';
        $nextOrderStatus = $order->status === 'pending' ? 'processing' : $order->status;
        if (
            $nextPaymentStatus === 'paid'
            && $order->sellerOrders()->exists()
            && $order->sellerOrders()->where('status', '!=', 'completed')->doesntExist()
        ) {
            $nextOrderStatus = 'completed';
        }
        $order->update([
            'payment_status' => $nextPaymentStatus,
            'status' => $nextOrderStatus,
        ]);

        return $order;
    }
}
