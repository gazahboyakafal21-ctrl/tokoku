<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\Order;
use App\Models\PlatformCommission;
use App\Models\PropertySurveyRequest;
use App\Models\SellerOrder;
use App\Models\SellerOrderStatusHistory;
use App\Models\Shop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PropertySurveyController extends Controller
{
    private const ACTIVE_RESERVATION_STATUSES = [
        'booking_payment_pending',
        'booked',
        'final_payment_pending',
        'external_payment_reported',
    ];

    public function mine(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'listing_id' => ['required', 'integer', 'exists:listings,id'],
        ]);

        $surveys = PropertySurveyRequest::query()
            ->where('buyer_user_id', $request->user()->id)
            ->where('listing_id', $validated['listing_id'])
            ->with([
                'bookingOrder.payments',
                'finalOrder.payments',
            ])
            ->latest()
            ->get();

        return response()->json(['surveys' => $surveys]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'listing_id' => ['required', 'integer', 'exists:listings,id'],
            'requested_at' => ['required', 'date', 'after:now'],
            'buyer_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $survey = DB::transaction(function () use ($request, $validated) {
            $listing = Listing::query()
                ->with(['shop', 'category', 'productDetail'])
                ->lockForUpdate()
                ->findOrFail($validated['listing_id']);

            abort_unless(
                $listing->type === 'product'
                    && $listing->category?->slug === 'assets'
                    && $listing->status === 'active'
                    && $listing->shop?->isAvailable()
                    && (int) $listing->shop->user_id !== (int) $request->user()->id
                    && ($listing->productDetail?->stock ?? 0) > 0,
                422,
                'Survey hanya tersedia untuk listing rumah atau tanah yang aktif.'
            );

            $reserved = PropertySurveyRequest::query()
                ->where('listing_id', $listing->id)
                ->whereIn('status', self::ACTIVE_RESERVATION_STATUSES)
                ->exists();
            abort_if($reserved, 409, 'Listing ini sedang dibooking pembeli lain.');

            $activeBuyerRequest = PropertySurveyRequest::query()
                ->where('listing_id', $listing->id)
                ->where('buyer_user_id', $request->user()->id)
                ->whereIn('status', ['requested', 'reschedule_proposed', 'scheduled', 'survey_completed'])
                ->exists();
            abort_if($activeBuyerRequest, 409, 'Kamu sudah memiliki permintaan survey aktif untuk listing ini.');

            return PropertySurveyRequest::query()->create([
                'listing_id' => $listing->id,
                'buyer_user_id' => $request->user()->id,
                'seller_user_id' => $listing->shop->user_id,
                'requested_at' => $validated['requested_at'],
                'status' => 'requested',
                'buyer_note' => $validated['buyer_note'] ?? null,
            ]);
        });

        return response()->json([
            'message' => 'Permintaan survey berhasil dikirim ke seller.',
            'survey' => $survey->load('listing:id,title,slug'),
        ], 201);
    }

    public function confirmSchedule(Request $request, int $surveyId): JsonResponse
    {
        $survey = DB::transaction(function () use ($request, $surveyId) {
            $survey = PropertySurveyRequest::query()
                ->whereKey($surveyId)
                ->where('buyer_user_id', $request->user()->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($survey->status === 'reschedule_proposed', 409, 'Tidak ada jadwal alternatif yang menunggu konfirmasi.');
            abort_if($survey->proposed_at?->isPast(), 422, 'Jadwal yang diajukan seller sudah lewat.');

            $survey->update([
                'status' => 'scheduled',
                'scheduled_at' => $survey->proposed_at,
                'confirmed_at' => now(),
            ]);

            return $survey;
        });

        return response()->json([
            'message' => 'Jadwal survey berhasil dikonfirmasi.',
            'survey' => $survey,
        ]);
    }

    public function reportExternalPayment(Request $request, int $surveyId): JsonResponse
    {
        $validated = $request->validate([
            'payment_reference' => ['required', 'string', 'min:4', 'max:150'],
        ]);

        $survey = DB::transaction(function () use ($request, $surveyId, $validated) {
            $survey = PropertySurveyRequest::query()
                ->whereKey($surveyId)
                ->where('buyer_user_id', $request->user()->id)
                ->with(['listing.shop', 'bookingOrder.payments'])
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $survey->status === 'booked'
                    && $survey->bookingOrder?->payment_status === 'paid'
                    && ! $survey->final_order_id,
                409,
                'Properti belum siap dilaporkan sebagai sudah dibayar di luar SiTOKO.'
            );

            $listing = $survey->listing;
            $amount = $this->remainingAmount($listing->price, $survey->booking_fee_amount);
            abort_if($amount < 1, 422, 'Tidak ada sisa harga yang perlu dibayar seller.');

            $shop = Shop::query()->lockForUpdate()->findOrFail($listing->shop_id);
            abort_unless($shop->isAvailable(), 403, 'Toko tidak aktif atau sedang ditangguhkan.');

            $detail = $listing->productDetail()->lockForUpdate()->first();
            abort_unless($listing->status === 'active' && $detail && $detail->stock > 0, 409, 'Properti tidak lagi tersedia.');

            $order = $request->user()->orders()->create([
                'order_number' => 'ORD-'.strtoupper(Str::random(10)),
                'subtotal' => $amount,
                'service_fee_total' => 0,
                'shipping_total' => 0,
                'discount_total' => 0,
                'grand_total' => $amount,
                'payment_status' => 'pending',
                'status' => 'pending',
                'order_type' => 'property_external_payment',
                'property_survey_request_id' => $survey->id,
            ]);

            $sellerOrder = SellerOrder::query()->create([
                'order_id' => $order->id,
                'shop_id' => $shop->id,
                'seller_user_id' => $shop->user_id,
                'seller_order_number' => 'SO-'.strtoupper(Str::random(10)),
                'shop_name' => $shop->name,
                'subtotal' => $amount,
                'total_amount' => $amount,
                'status' => 'pending',
            ]);

            SellerOrderStatusHistory::query()->create([
                'seller_order_id' => $sellerOrder->id,
                'old_status' => null,
                'new_status' => 'pending',
                'note' => 'Pembeli melaporkan pembayaran sisa properti di luar SiTOKO.',
            ]);

            $sellerOrder->items()->create([
                'listing_id' => $listing->id,
                'listing_type' => 'product',
                'listing_title' => $listing->title,
                'quantity' => 1,
                'unit_price' => $amount,
                'subtotal' => $amount,
                'attributes' => ['property_payment' => 'external'],
            ]);
            PlatformCommission::query()->create([
                'seller_order_id' => $sellerOrder->id,
                'commission_rate' => 0,
                'commission_base' => $amount,
                'commission_amount' => 0,
                'status' => 'pending',
                'calculated_at' => now(),
            ]);

            $detail->decrement('stock');
            $survey->update([
                'status' => 'external_payment_reported',
                'final_order_id' => $order->id,
                'external_payment_reference' => $validated['payment_reference'],
                'external_payment_reported_at' => now(),
            ]);

            return $survey->fresh();
        });

        return response()->json([
            'message' => 'Laporan pembayaran dikirim. Transaksi menunggu konfirmasi seller.',
            'survey' => $survey,
        ], 201);
    }

    public function indexForSeller(Request $request): JsonResponse
    {
        $shop = $request->user()->shop;
        abort_unless($shop?->isAvailable(), 403, 'Pengelolaan survey hanya tersedia untuk toko aktif.');

        $surveys = PropertySurveyRequest::query()
            ->where('seller_user_id', $request->user()->id)
            ->with([
                'listing:id,title,slug,price,shop_id',
                'buyer:id,name',
                'bookingOrder.payments',
                'finalOrder.payments',
            ])
            ->latest()
            ->paginate(20);

        return response()->json($surveys);
    }

    public function updateForSeller(Request $request, int $surveyId): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:confirm_schedule,propose_schedule,complete_survey,reject,release_reservation'],
            'proposed_at' => ['required_if:action,propose_schedule', 'nullable', 'date', 'after:now'],
            'booking_fee_amount' => ['required_if:action,complete_survey', 'nullable', 'numeric', 'integer', 'min:1'],
            'seller_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $survey = DB::transaction(function () use ($request, $surveyId, $validated) {
            $shop = $request->user()->shop;
            abort_unless($shop?->isAvailable(), 403, 'Toko tidak aktif atau sedang ditangguhkan.');

            $survey = PropertySurveyRequest::query()
                ->whereKey($surveyId)
                ->where('seller_user_id', $request->user()->id)
                ->with('listing')
                ->lockForUpdate()
                ->firstOrFail();

            $changes = ['seller_note' => $validated['seller_note'] ?? $survey->seller_note];

            switch ($validated['action']) {
                case 'confirm_schedule':
                    abort_unless($survey->status === 'requested', 409, 'Permintaan ini tidak menunggu konfirmasi jadwal.');
                    abort_if($survey->requested_at?->isPast(), 422, 'Jadwal yang diminta sudah lewat; ajukan jadwal alternatif.');
                    $changes += [
                        'status' => 'scheduled',
                        'scheduled_at' => $survey->requested_at,
                        'confirmed_at' => now(),
                    ];
                    break;
                case 'propose_schedule':
                    abort_unless($survey->status === 'requested', 409, 'Jadwal alternatif hanya dapat diajukan untuk permintaan baru.');
                    $changes += [
                        'status' => 'reschedule_proposed',
                        'proposed_at' => $validated['proposed_at'],
                    ];
                    break;
                case 'complete_survey':
                    abort_unless(
                        $survey->status === 'scheduled'
                            && $survey->scheduled_at?->lessThanOrEqualTo(now()),
                        409,
                        'Survey hanya dapat diselesaikan setelah jadwal yang dikonfirmasi.'
                    );
                    abort_if(
                        (float) $validated['booking_fee_amount'] >= (float) $survey->listing->price,
                        422,
                        'Booking fee harus lebih rendah dari harga listing.'
                    );
                    $changes += [
                        'status' => 'survey_completed',
                        'booking_fee_amount' => $validated['booking_fee_amount'],
                    ];
                    break;
                case 'reject':
                    abort_unless(
                        in_array($survey->status, ['requested', 'reschedule_proposed'], true),
                        409,
                        'Survey ini tidak dapat ditolak pada status sekarang.'
                    );
                    $changes['status'] = 'rejected';
                    break;
                case 'release_reservation':
                    abort_unless($survey->status === 'booked', 409, 'Reservasi hanya dapat dilepas sebelum proses pelunasan dimulai.');
                    $changes += [
                        'status' => 'released',
                        'released_at' => now(),
                    ];
                    break;
            }

            $survey->update($changes);

            return $survey->fresh(['listing:id,title,slug,price', 'buyer:id,name']);
        });

        return response()->json([
            'message' => 'Permintaan survey berhasil diperbarui.',
            'survey' => $survey,
        ]);
    }

    public function confirmExternalPayment(Request $request, int $surveyId): JsonResponse
    {
        $survey = DB::transaction(function () use ($request, $surveyId) {
            abort_unless($request->user()->shop?->isAvailable(), 403, 'Toko tidak aktif atau sedang ditangguhkan.');

            $survey = PropertySurveyRequest::query()
                ->whereKey($surveyId)
                ->where('seller_user_id', $request->user()->id)
                ->with(['finalOrder.sellerOrders', 'finalOrder.payments'])
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $survey->status === 'external_payment_reported'
                    && $survey->finalOrder?->order_type === 'property_external_payment',
                409,
                'Tidak ada pembayaran luar SiTOKO yang menunggu konfirmasi.'
            );

            $order = Order::query()->lockForUpdate()->findOrFail($survey->final_order_id);
            abort_unless($order->payment_status === 'pending' && $order->status === 'pending', 409, 'Status transaksi sudah berubah.');

            $order->payments()->create([
                'payment_number' => 'PAY-'.strtoupper(Str::random(10)),
                'provider' => 'external',
                'provider_reference' => 'EXTERNAL-'.$order->order_number,
                'amount' => $order->grand_total,
                'currency' => 'IDR',
                'payment_method' => 'seller_confirmed',
                'status' => 'paid',
                'paid_at' => now(),
                'provider_response' => [],
            ]);
            $order->update([
                'payment_status' => 'paid',
                'status' => 'completed',
            ]);

            $sellerOrder = $order->sellerOrders()->lockForUpdate()->firstOrFail();
            $sellerOrder->update(['status' => 'completed']);
            $sellerOrder->statusHistories()->create([
                'old_status' => 'pending',
                'new_status' => 'completed',
                'note' => 'Seller mengonfirmasi pembayaran sisa properti di luar SiTOKO.',
            ]);

            $survey->update([
                'status' => 'sold',
                'external_payment_confirmed_at' => now(),
                'sold_at' => now(),
            ]);

            return $survey->fresh();
        });

        return response()->json([
            'message' => 'Pembayaran luar SiTOKO dikonfirmasi dan transaksi selesai.',
            'survey' => $survey,
        ]);
    }

    private function remainingAmount(float|string $listingPrice, float|string|null $bookingFee): int
    {
        return (int) round((float) $listingPrice - (float) $bookingFee, 0, PHP_ROUND_HALF_UP);
    }
}
