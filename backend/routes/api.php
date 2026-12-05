<?php

use App\Http\Controllers\Api\AddressController;
use App\Http\Controllers\Api\Admin\AdminInsightController;
use App\Http\Controllers\Api\Admin\AdminPayoutController;
use App\Http\Controllers\Api\Admin\ModerationController;
use App\Http\Controllers\Api\Admin\PaymentGatewayController;
use App\Http\Controllers\Api\Admin\ShippingController as AdminShippingController;
use App\Http\Controllers\Api\Admin\ShopApprovalController;
use App\Http\Controllers\Api\Admin\SuspensionAppealController as AdminSuspensionAppealController;
use App\Http\Controllers\Api\Admin\VoucherController as AdminVoucherController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BuyerSellerMessageController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\CustomerSupportController;
use App\Http\Controllers\Api\LegacyAccountVerificationController;
use App\Http\Controllers\Api\ManualTransferController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PasswordChangeController;
use App\Http\Controllers\Api\PasswordRecoveryController;
use App\Http\Controllers\Api\PhoneRecoveryController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\PropertySurveyController;
use App\Http\Controllers\Api\RegionController;
use App\Http\Controllers\Api\RegistrationController;
use App\Http\Controllers\Api\SellerDashboardController;
use App\Http\Controllers\Api\SellerListingController;
use App\Http\Controllers\Api\SellerVoucherController;
use App\Http\Controllers\Api\ServiceOrderController;
use App\Http\Controllers\Api\ShippingQuoteController;
use App\Http\Controllers\Api\ShopController;
use App\Http\Controllers\Api\ShopReviewController;
use App\Http\Controllers\Api\SuspensionAppealController;
use App\Http\Controllers\Api\VoucherController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [RegistrationController::class, 'register'])->middleware('throttle:5,1');
Route::post('/registration/verify-email', [RegistrationController::class, 'verifyEmail'])->middleware('throttle:10,1');
Route::post('/registration/resend-email', [RegistrationController::class, 'resendEmail'])->middleware('throttle:5,1');
Route::post('/account/verify-email/request', [LegacyAccountVerificationController::class, 'requestEmail'])->middleware('throttle:5,1');
Route::post('/account/verify-email/confirm', [LegacyAccountVerificationController::class, 'confirmEmail'])->middleware('throttle:10,1');
Route::post('/phone-recovery/email/request', [PhoneRecoveryController::class, 'requestEmail'])->middleware('throttle:5,1');
Route::post('/phone-recovery/email/confirm', [PhoneRecoveryController::class, 'confirmEmail'])->middleware('throttle:10,1');
Route::post('/phone-recovery/request', [PhoneRecoveryController::class, 'request'])->middleware('throttle:5,1');
Route::post('/password-recovery/request', [PasswordRecoveryController::class, 'requestEmail'])->middleware('throttle:5,1');
Route::post('/password-recovery/verify', [PasswordRecoveryController::class, 'verifyEmail'])->middleware('throttle:10,1');
Route::post('/password-recovery/reset', [PasswordRecoveryController::class, 'resetPassword'])->middleware('throttle:5,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::post('/login/verify-otp', [AuthController::class, 'verifyLoginOtp'])->middleware('throttle:10,1');
Route::post('/suspension-appeals/account', [SuspensionAppealController::class, 'submitSuspendedAccount'])
    ->middleware('throttle:5,1');
Route::post('/payments/midtrans/notification', [OrderController::class, 'midtransNotification'])
    ->middleware('throttle:60,1');
Route::get('/catalog/categories', [CatalogController::class, 'categories']);
Route::get('/catalog/shops', [CatalogController::class, 'shops']);
Route::get('/catalog/listings', [CatalogController::class, 'index']);
Route::get('/catalog/listings/{slug}', [CatalogController::class, 'show']);
Route::get('/regions/provinces', [RegionController::class, 'provinces']);
Route::get('/regions/regencies/{provinceId}', [RegionController::class, 'regencies']);
Route::get('/regions/districts/{regencyId}', [RegionController::class, 'districts']);
Route::get('/regions/villages/{districtId}', [RegionController::class, 'villages']);

Route::middleware(['auth:sanctum', 'account.active'])->group(function () {
    Route::get('/payment/manual-transfer/instructions', [ManualTransferController::class, 'instructions']);
    Route::post('/orders/{orderId}/manual-transfer-proof', [ManualTransferController::class, 'uploadProof'])
        ->middleware('throttle:5,1');
    Route::post('/service-orders/{serviceOrderId}/final-payment', [ServiceOrderController::class, 'createFinalPayment'])
        ->middleware('throttle:5,1');
    Route::get('/service-deliverables/{deliverableId}/download', [ServiceOrderController::class, 'downloadDeliverable']);
    Route::get('/service-deliverables/{deliverableId}/preview', [ServiceOrderController::class, 'previewDeliverable']);
    Route::prefix('admin')->middleware('admin')->group(function () {
        Route::get('/insights', [AdminInsightController::class, 'index']);
        Route::get('/payouts', [AdminPayoutController::class, 'index']);
        Route::post('/payouts', [AdminPayoutController::class, 'store'])->middleware('throttle:10,1');
        Route::post('/payouts/{withdrawalId}/approve', [AdminPayoutController::class, 'approve'])->middleware('throttle:10,1');
        Route::post('/payouts/{withdrawalId}/reject', [AdminPayoutController::class, 'reject'])->middleware('throttle:10,1');
        Route::post('/payouts/{withdrawalId}/refresh', [AdminPayoutController::class, 'refresh'])->middleware('throttle:10,1');
        Route::get('/payment-gateways', [PaymentGatewayController::class, 'index']);
        Route::get('/payment-gateways/audits', [PaymentGatewayController::class, 'audits']);
        Route::post('/payment-gateways', [PaymentGatewayController::class, 'store']);
        Route::put('/payment-gateways/{gatewayId}', [PaymentGatewayController::class, 'update']);
        Route::get('/shipping/carriers', [AdminShippingController::class, 'carriers']);
        Route::post('/shipping/carriers', [AdminShippingController::class, 'storeCarrier']);
        Route::put('/shipping/carriers/{carrierId}', [AdminShippingController::class, 'updateCarrier'])->whereNumber('carrierId');
        Route::get('/shipping/services', [AdminShippingController::class, 'services']);
        Route::post('/shipping/services', [AdminShippingController::class, 'storeService']);
        Route::put('/shipping/services/{serviceId}', [AdminShippingController::class, 'updateService'])->whereNumber('serviceId');
        Route::get('/shipping/zones', [AdminShippingController::class, 'zones']);
        Route::post('/shipping/zones', [AdminShippingController::class, 'storeZone']);
        Route::put('/shipping/zones/{zoneId}', [AdminShippingController::class, 'updateZone'])->whereNumber('zoneId');
        Route::post('/shipping/zones/{zoneId}/postcodes', [AdminShippingController::class, 'addPostcode'])->whereNumber('zoneId');
        Route::delete('/shipping/zones/{zoneId}/postcodes/{postcodeId}', [AdminShippingController::class, 'deletePostcode'])->whereNumber('zoneId')->whereNumber('postcodeId');
        Route::get('/shipping/rates', [AdminShippingController::class, 'rates']);
        Route::post('/shipping/rates', [AdminShippingController::class, 'storeRate']);
        Route::put('/shipping/rates/{rateId}', [AdminShippingController::class, 'updateRate'])->whereNumber('rateId');

        Route::get('/vouchers', [AdminVoucherController::class, 'index']);
        Route::post('/vouchers', [AdminVoucherController::class, 'store'])->middleware('throttle:10,1');
        Route::put('/vouchers/{voucherId}', [AdminVoucherController::class, 'update'])
            ->whereNumber('voucherId');
        Route::delete('/vouchers/{voucherId}', [AdminVoucherController::class, 'destroy'])
            ->whereNumber('voucherId');

        Route::get('/manual-transfers/account', [ManualTransferController::class, 'adminAccount']);
        Route::put('/manual-transfers/account', [ManualTransferController::class, 'updateAccount']);
        Route::get('/manual-transfers/proofs', [ManualTransferController::class, 'pendingProofs']);
        Route::get('/manual-transfers/proofs/{proofId}/file', [ManualTransferController::class, 'proofFile']);
        Route::post('/manual-transfers/proofs/{proofId}/approve', [ManualTransferController::class, 'approve']);
        Route::post('/manual-transfers/proofs/{proofId}/reject', [ManualTransferController::class, 'reject']);

        Route::get('/shops', [ShopApprovalController::class, 'index']);
        Route::post('/shops/{shopId}/approve', [ShopApprovalController::class, 'approve']);
        Route::post('/shops/{shopId}/reject', [ShopApprovalController::class, 'reject']);
        Route::get('/moderation/users', [ModerationController::class, 'users']);
        Route::get('/moderation/shops', [ModerationController::class, 'shops']);
        Route::get('/moderation/reason-templates', [ModerationController::class, 'reasonTemplates']);
        Route::get('/moderation/appeals', [AdminSuspensionAppealController::class, 'index']);
        Route::post('/moderation/users/{userId}/suspend', [ModerationController::class, 'suspendUser']);
        Route::post('/moderation/users/{userId}/restore', [ModerationController::class, 'restoreUser']);
        Route::post('/moderation/shops/{shopId}/suspend', [ModerationController::class, 'suspendShop']);
        Route::post('/moderation/shops/{shopId}/restore', [ModerationController::class, 'restoreShop']);
    });

    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);
    Route::get('/messages/conversations', [BuyerSellerMessageController::class, 'index']);
    Route::post('/messages/conversations', [BuyerSellerMessageController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/messages/conversations/{conversationId}/messages', [BuyerSellerMessageController::class, 'messages'])
        ->whereNumber('conversationId')
        ->middleware('throttle:120,1');
    Route::get('/messages/conversations/{conversationId}/messages/{messageId}/image', [BuyerSellerMessageController::class, 'image'])
        ->whereNumber('conversationId')
        ->whereNumber('messageId')
        ->name('messages.image')
        ->middleware('throttle:60,1');
    Route::post('/messages/conversations/{conversationId}/messages', [BuyerSellerMessageController::class, 'send'])
        ->whereNumber('conversationId')
        ->middleware('throttle:30,1');
    Route::get('/support/conversations', [CustomerSupportController::class, 'index']);
    Route::post('/support/conversations', [CustomerSupportController::class, 'store'])->middleware('throttle:5,1');
    Route::get('/support/conversations/{conversationId}/messages', [CustomerSupportController::class, 'messages'])
        ->whereNumber('conversationId')
        ->middleware('throttle:120,1');
    Route::post('/support/conversations/{conversationId}/messages', [CustomerSupportController::class, 'send'])
        ->whereNumber('conversationId')
        ->middleware('throttle:30,1');
    Route::get('/seller/shop', [ShopController::class, 'show']);
    Route::post('/seller/shop/heartbeat', [SellerDashboardController::class, 'heartbeat'])->middleware('throttle:30,1');
    Route::get('/seller/insights', [SellerDashboardController::class, 'insights']);
    Route::get('/seller/payouts', [SellerDashboardController::class, 'payouts']);
    Route::post('/seller/payouts', [SellerDashboardController::class, 'requestPayout'])->middleware('throttle:5,1');
    Route::post('/seller/shop', [ShopController::class, 'store'])->middleware('throttle:5,1');
    Route::post('/seller/shop/suspension-appeals', [SuspensionAppealController::class, 'submitSuspendedShop'])
        ->middleware('throttle:3,1');
    Route::get('/seller/listings/categories', [SellerListingController::class, 'categories']);
    Route::get('/seller/listings', [SellerListingController::class, 'index']);
    Route::get('/seller/vouchers', [SellerVoucherController::class, 'index']);
    Route::get('/seller/orders', [OrderController::class, 'sellerOrders']);
    Route::get('/seller/property-surveys', [PropertySurveyController::class, 'indexForSeller']);
    Route::put('/seller/property-surveys/{surveyId}', [PropertySurveyController::class, 'updateForSeller']);
    Route::post('/seller/property-surveys/{surveyId}/confirm-external-payment', [PropertySurveyController::class, 'confirmExternalPayment']);
    Route::get('/property-surveys/mine', [PropertySurveyController::class, 'mine']);
    Route::post('/property-surveys', [PropertySurveyController::class, 'store']);
    Route::post('/property-surveys/{surveyId}/confirm-schedule', [PropertySurveyController::class, 'confirmSchedule']);
    Route::post('/property-surveys/{surveyId}/report-external-payment', [PropertySurveyController::class, 'reportExternalPayment']);
    Route::post('/seller/service-orders/{serviceOrderId}/deliverables', [ServiceOrderController::class, 'uploadDeliverable'])
        ->middleware('throttle:10,1');
    Route::middleware('seller.shop.active')->group(function () {
        Route::put('/seller/shop/details', [ShopController::class, 'updateDetails']);
        Route::put('/seller/shop/public-contact', [ShopController::class, 'updatePublicContact']);
        Route::put('/seller/shop/payout-account', [ShopController::class, 'updatePayoutAccount']);
        Route::post('/seller/listings', [SellerListingController::class, 'store'])->middleware('throttle:10,1');
        Route::put('/seller/listings/{listingId}', [SellerListingController::class, 'update']);
        Route::delete('/seller/listings/{listingId}', [SellerListingController::class, 'destroy']);
        Route::delete('/seller/orders/{sellerOrderId}', [OrderController::class, 'hideSellerOrder']);
        Route::put('/seller/orders/{sellerOrderId}/status', [OrderController::class, 'updateSellerStatus']);
        Route::post('/seller/vouchers', [SellerVoucherController::class, 'store'])->middleware('throttle:10,1');
        Route::put('/seller/vouchers/{voucherId}', [SellerVoucherController::class, 'update'])
            ->whereNumber('voucherId');
    });

    Route::get('/cart', [CartController::class, 'index']);
    Route::post('/cart/items', [CartController::class, 'store']);
    Route::put('/cart/items/{itemId}', [CartController::class, 'update']);
    Route::delete('/cart/items/{itemId}', [CartController::class, 'destroy']);
    Route::delete('/cart', [CartController::class, 'clear']);

    Route::get('/addresses', [AddressController::class, 'index']);
    Route::post('/addresses', [AddressController::class, 'store']);
    Route::put('/addresses/{addressId}', [AddressController::class, 'update']);
    Route::delete('/addresses/{addressId}', [AddressController::class, 'destroy']);
    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{orderId}', [OrderController::class, 'show']);
    Route::get('/vouchers/available', [VoucherController::class, 'available']);
    Route::get('/vouchers/my', [VoucherController::class, 'index']);
    Route::post('/vouchers/claim', [VoucherController::class, 'claim'])->middleware('throttle:10,1');
    Route::post('/shipping/quotes', [ShippingQuoteController::class, 'quote'])->middleware('throttle:20,1');
    Route::post('/orders/checkout', [OrderController::class, 'checkout']);
    Route::post('/orders/{orderId}/cancel', [OrderController::class, 'cancel']);
    Route::post('/orders/{orderId}/seller-orders/{sellerOrderId}/confirm-receipt', [OrderController::class, 'confirmBuyerReceipt'])
        ->whereNumber('orderId')
        ->whereNumber('sellerOrderId');
    Route::get('/catalog/shops/{shopId}/review-eligibility', [ShopReviewController::class, 'eligibility']);
    Route::post('/catalog/shops/{shopId}/reviews', [ShopReviewController::class, 'store'])->middleware('throttle:10,1');

    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::put('/profile/phone', [ProfileController::class, 'updatePhone']);
    Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar']);
    Route::delete('/profile/avatar', [ProfileController::class, 'deleteAvatar']);
    Route::post('/profile/password/change/request', [PasswordChangeController::class, 'requestOtp'])->middleware('throttle:3,1');
    Route::post('/profile/password/change/verify', [PasswordChangeController::class, 'verifyOtp'])->middleware('throttle:10,1');
    Route::post('/profile/password/change/confirm', [PasswordChangeController::class, 'confirmChange'])->middleware('throttle:5,1');
});
