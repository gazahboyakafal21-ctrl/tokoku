<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Category;
use App\Models\Order;
use App\Models\PlatformSetting;
use App\Models\PropertySurveyRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PropertySurveyTest extends TestCase
{
    use RefreshDatabase;

    private function propertyFixture(): array
    {
        $seller = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
        $seller->profile()->create([
            'phone' => '+628123456789',
            'phone_verified_at' => now(),
        ]);
        $shop = $seller->shop()->create([
            'name' => 'Toko Properti Test',
            'slug' => 'toko-properti-test',
            'status' => 'active',
            'province' => 'BANTEN',
            'city' => 'KOTA SERANG',
            'district' => 'SERANG',
            'subdistrict' => 'CIPARE',
            'postal_code' => '42111',
            'address_line' => 'Jl. Properti No. 1',
        ]);
        $buyer = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
        $category = Category::query()->firstOrCreate(
            ['slug' => 'assets'],
            [
                'name' => 'Aset',
                'type' => 'product',
                'is_active' => true,
                'sort_order' => 1,
            ]
        );
        $listingResponse = $this->actingAs($seller, 'sanctum')
            ->postJson('/api/seller/listings', [
                'title' => 'Rumah Test Serang',
                'description' => 'Properti untuk pengujian.',
                'category_id' => $category->id,
                'type' => 'product',
                'price' => 1000000,
                'status' => 'active',
                'condition' => 'good',
                'stock' => 1,
                'property_type' => 'house',
                'land_area_sqm' => 120,
                'building_area_sqm' => 90,
                'bedrooms' => 3,
                'bathrooms' => 2,
                'location' => 'Serang, Banten',
            ])
            ->assertCreated();

        return [$seller, $buyer, $shop, $listingResponse->json('listing')];
    }

    private function configureManualTransfer(): void
    {
        PlatformSetting::query()->create([
            'setting_key' => 'manual_transfer_account',
            'setting_value' => [
                'bank_name' => 'BCA',
                'account_number' => '1234567890',
                'account_holder' => 'SiTOKO',
            ],
        ]);
    }

    private function completeSurvey(User $seller, User $buyer, array $listing): PropertySurveyRequest
    {
        $requestedAt = now()->addHour();
        $surveyResponse = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/property-surveys', [
                'listing_id' => $listing['id'],
                'requested_at' => $requestedAt->toIso8601String(),
                'buyer_note' => 'Mohon hubungi sebelum datang.',
            ])
            ->assertCreated()
            ->assertJsonPath('survey.status', 'requested');

        $surveyId = $surveyResponse->json('survey.id');
        $proposedAt = now()->addHours(2);
        $this->actingAs($seller, 'sanctum')
            ->putJson("/api/seller/property-surveys/{$surveyId}", [
                'action' => 'propose_schedule',
                'proposed_at' => $proposedAt->toIso8601String(),
            ])
            ->assertOk()
            ->assertJsonPath('survey.status', 'reschedule_proposed');

        $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/property-surveys/{$surveyId}/confirm-schedule")
            ->assertOk()
            ->assertJsonPath('survey.status', 'scheduled');

        $this->travelTo($proposedAt->copy()->addMinute());
        $this->actingAs($seller, 'sanctum')
            ->putJson("/api/seller/property-surveys/{$surveyId}", [
                'action' => 'complete_survey',
                'booking_fee_amount' => 50000,
            ])
            ->assertOk()
            ->assertJsonPath('survey.status', 'survey_completed')
            ->assertJsonPath('survey.booking_fee_amount', '50000.00');

        return PropertySurveyRequest::query()->findOrFail($surveyId);
    }

    public function test_buyer_and_seller_can_schedule_survey_and_set_booking_fee(): void
    {
        [$seller, $buyer, , $listing] = $this->propertyFixture();
        $survey = $this->completeSurvey($seller, $buyer, $listing);

        $this->assertSame('survey_completed', $survey->status);
        $this->assertEquals(50000, $survey->booking_fee_amount);
        $this->assertDatabaseHas('property_survey_requests', [
            'id' => $survey->id,
            'buyer_note' => 'Mohon hubungi sebelum datang.',
        ]);
    }

    public function test_booking_fee_checkout_uses_platform_payment_and_requires_non_cod(): void
    {
        [$seller, $buyer, , $listing] = $this->propertyFixture();
        $this->configureManualTransfer();
        $survey = $this->completeSurvey($seller, $buyer, $listing);

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'listing_id' => $listing['id'],
                'quantity' => 1,
                'payment_method' => 'cod',
                'checkout_type' => 'property_booking_fee',
                'property_survey_request_id' => $survey->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payment_method');

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'listing_id' => $listing['id'],
                'quantity' => 1,
                'payment_method' => 'manual_transfer',
                'checkout_type' => 'property_booking_fee',
                'property_survey_request_id' => $survey->id,
            ])
            ->assertCreated()
            ->assertJsonPath('order.subtotal', '50000.00')
            ->assertJsonPath('order.grand_total', '50000.00')
            ->assertJsonPath('order.service_fee_total', '0.00');

        $survey->refresh();
        $this->assertSame('booking_payment_pending', $survey->status);
        $this->assertNotNull($survey->booking_order_id);
        $this->assertDatabaseHas('product_details', [
            'listing_id' => $listing['id'],
            'stock' => 1,
        ]);
    }

    public function test_checkout_cannot_bypass_property_survey_and_booking_flow(): void
    {
        [, $buyer, , $listing] = $this->propertyFixture();
        $address = Address::query()->create([
            'user_id' => $buyer->id,
            'label' => 'Rumah',
            'recipient_name' => 'Pembeli Test',
            'phone' => '+628123456789',
            'province' => 'BANTEN',
            'city' => 'KOTA SERANG',
            'district' => 'SERANG',
            'subdistrict' => 'CIPARE',
            'postal_code' => '42111',
            'address_line' => 'Jl. Test No. 1',
            'is_default' => true,
        ]);

        $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'address_id' => $address->id,
                'listing_id' => $listing['id'],
                'quantity' => 1,
                'payment_method' => 'manual_transfer',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('checkout_type');
    }

    public function test_booking_fee_is_deducted_from_final_online_property_checkout(): void
    {
        [$seller, $buyer, , $listing] = $this->propertyFixture();
        $this->configureManualTransfer();
        $survey = $this->completeSurvey($seller, $buyer, $listing);

        $bookingResponse = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'listing_id' => $listing['id'],
                'quantity' => 1,
                'payment_method' => 'manual_transfer',
                'checkout_type' => 'property_booking_fee',
                'property_survey_request_id' => $survey->id,
            ])
            ->assertCreated();
        $bookingOrder = Order::query()->findOrFail($bookingResponse->json('order.id'));
        $bookingOrder->update([
            'payment_status' => 'paid',
            'status' => 'processing',
        ]);
        $survey->update(['status' => 'booked']);

        $purchaseResponse = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/orders/checkout', [
                'listing_id' => $listing['id'],
                'quantity' => 1,
                'payment_method' => 'manual_transfer',
                'checkout_type' => 'property_purchase',
                'property_survey_request_id' => $survey->id,
            ])
            ->assertCreated()
            ->assertJsonPath('order.subtotal', '950000.00')
            ->assertJsonPath('order.service_fee_total', '47500.00')
            ->assertJsonPath('order.grand_total', '997500.00');

        $this->assertSame('final_payment_pending', $survey->fresh()->status);
        $this->assertDatabaseHas('product_details', [
            'listing_id' => $listing['id'],
            'stock' => 0,
        ]);
        $this->assertNotSame($bookingOrder->id, $purchaseResponse->json('order.id'));
    }

    public function test_external_property_payment_requires_seller_confirmation_without_crediting_platform_wallet(): void
    {
        [$seller, $buyer, $shop, $listing] = $this->propertyFixture();
        $bookingOrder = Order::query()->create([
            'user_id' => $buyer->id,
            'order_number' => 'ORD-BOOKING-'.strtoupper(bin2hex(random_bytes(5))),
            'subtotal' => 50000,
            'grand_total' => 50000,
            'payment_status' => 'paid',
            'status' => 'processing',
            'order_type' => 'property_booking_fee',
        ]);
        $survey = PropertySurveyRequest::query()->create([
            'listing_id' => $listing['id'],
            'buyer_user_id' => $buyer->id,
            'seller_user_id' => $seller->id,
            'requested_at' => now()->subDay(),
            'scheduled_at' => now()->subDay(),
            'status' => 'booked',
            'booking_fee_amount' => 50000,
            'booking_order_id' => $bookingOrder->id,
        ]);

        $this->actingAs($buyer, 'sanctum')
            ->postJson("/api/property-surveys/{$survey->id}/report-external-payment", [
                'payment_reference' => 'TRX-12345',
            ])
            ->assertCreated()
            ->assertJsonPath('survey.status', 'external_payment_reported');

        $this->actingAs($seller, 'sanctum')
            ->postJson("/api/seller/property-surveys/{$survey->id}/confirm-external-payment")
            ->assertOk()
            ->assertJsonPath('survey.status', 'sold');

        $externalOrder = Order::query()
            ->where('order_type', 'property_external_payment')
            ->firstOrFail();
        $this->assertSame('paid', $externalOrder->payment_status);
        $this->assertSame('completed', $externalOrder->sellerOrders()->firstOrFail()->status);
        $this->assertFalse($shop->wallet()->exists());
    }

    public function test_seller_must_set_booking_fee_below_listing_price(): void
    {
        [$seller, $buyer, , $listing] = $this->propertyFixture();
        $requestedAt = now()->addMinute();
        $surveyId = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/property-surveys', [
                'listing_id' => $listing['id'],
                'requested_at' => $requestedAt->toIso8601String(),
            ])
            ->assertCreated()
            ->json('survey.id');

        $this->actingAs($seller, 'sanctum')
            ->putJson("/api/seller/property-surveys/{$surveyId}", [
                'action' => 'confirm_schedule',
            ])
            ->assertOk();
        $this->travelTo($requestedAt->copy()->addMinute());

        $this->actingAs($seller, 'sanctum')
            ->putJson("/api/seller/property-surveys/{$surveyId}", [
                'action' => 'complete_survey',
                'booking_fee_amount' => 1000000,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Booking fee harus lebih rendah dari harga listing.');
    }
}
