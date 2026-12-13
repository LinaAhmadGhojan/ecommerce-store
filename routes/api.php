<?php

use App\Http\Controllers\Api\AddressController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\VendorController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\V1\Admin\AuthController as V1AdminAuthController;
use App\Http\Controllers\Api\V1\Admin\BasketController as V1AdminBasketController;
use App\Http\Controllers\Api\V1\Admin\AuditController as V1AdminAuditController;
use App\Http\Controllers\Api\V1\Admin\AlertController as V1AdminAlertController;
use App\Http\Controllers\Api\V1\Admin\MarketerController as V1AdminMarketerController;
use App\Http\Controllers\Api\V1\Admin\FundController as V1AdminFundController;
use App\Http\Controllers\Api\V1\Admin\SortingController as V1AdminSortingController;
use App\Http\Controllers\Api\V1\Admin\CatalogController as V1AdminCatalogController;
use App\Http\Controllers\Api\V1\Admin\SettingsController as V1AdminSettingsController;
use App\Http\Controllers\Api\V1\Admin\CustomerPaymentController as V1AdminCustomerPaymentController;
use App\Http\Controllers\Api\V1\Admin\DeliveryBoardController as V1AdminDeliveryBoardController;
use App\Http\Controllers\Api\V1\Admin\OrderController as V1AdminOrderController;
use App\Http\Controllers\Api\V1\Admin\OverviewController as V1AdminOverviewController;
use App\Http\Controllers\Api\V1\AttributeController as V1AttributeController;
use App\Http\Controllers\Api\V1\BrandController as V1BrandController;
use App\Http\Controllers\Api\V1\CatalogController as V1CatalogController;
use App\Http\Controllers\Api\V1\CouponController as V1CouponController;
use App\Http\Controllers\Api\V1\StorefrontConfigController as V1StorefrontConfigController;
use App\Http\Controllers\Api\V1\CurrencyController as V1CurrencyController;
use App\Http\Controllers\Api\V1\ExpressController as V1ExpressController;
use App\Http\Controllers\Api\V1\ExpressErrandController as V1ExpressErrandController;
use App\Http\Controllers\Api\V1\ExpressSocialController as V1ExpressSocialController;
use App\Http\Controllers\Api\V1\ExternalCatalogController as V1ExternalCatalogController;
use App\Http\Controllers\Api\V1\ExternalPlatformController as V1ExternalPlatformController;
use App\Http\Controllers\Api\V1\ExternalProductController as V1ExternalProductController;
use App\Http\Controllers\Api\V1\ImageSearchController as V1ImageSearchController;
use App\Http\Controllers\Api\V1\HomeController as V1HomeController;
use App\Http\Controllers\Api\V1\ProductReviewController as V1ProductReviewController;
use App\Http\Controllers\Api\V1\ReturnExchangeController as V1ReturnExchangeController;
use App\Http\Controllers\Api\V1\ProductQuestionController as V1ProductQuestionController;
use App\Http\Controllers\Api\V1\StoreFollowController as V1StoreFollowController;
use App\Http\Controllers\Api\V1\WishlistController as V1WishlistController;
use App\Http\Controllers\Api\V1\DeviceTokenController as V1DeviceTokenController;
use App\Http\Controllers\Api\V1\MyOrdersController as V1MyOrdersController;
use App\Http\Controllers\Api\V1\NotificationController as V1NotificationController;
use App\Http\Controllers\Api\V1\PurchaseRequestController as V1PurchaseRequestController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:auth');
Route::post('/auth/register/verify', [AuthController::class, 'verifyRegistration'])->middleware('throttle:otp');
Route::post('/auth/register/resend-otp', [AuthController::class, 'resendRegistrationOtp'])->middleware('throttle:otp');
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:auth');
Route::get('/auth/providers', [AuthController::class, 'providers']);
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:otp');
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:otp');
Route::post('/auth/otp/send', [AuthController::class, 'sendOtp'])->middleware('throttle:otp');
Route::post('/auth/otp/verify', [AuthController::class, 'verifyOtp'])->middleware('throttle:otp');
Route::post('/auth/social', [AuthController::class, 'social'])->middleware('throttle:auth');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/profile', [AuthController::class, 'profile']);
    Route::put('/auth/profile', [AuthController::class, 'updateProfile']);
    Route::post('/auth/change-password', [AuthController::class, 'changePassword']);
    Route::post('/auth/avatar', [AuthController::class, 'uploadAvatar']);
    Route::put('/auth/preferences', [AuthController::class, 'updatePreferences']);
    Route::post('/auth/otp/send-auth', [AuthController::class, 'sendOtp'])->middleware('throttle:otp');
    Route::post('/auth/otp/verify-auth', [AuthController::class, 'verifyOtp'])->middleware('throttle:otp');

    Route::get('/cart', [CartController::class, 'show']);
    Route::post('/cart/items', [CartController::class, 'add']);
    Route::patch('/cart/items/{id}', [CartController::class, 'update']);
    Route::post('/cart/items/{id}/save-for-later', [CartController::class, 'saveForLater']);
    Route::post('/cart/items/{id}/move-to-cart', [CartController::class, 'moveToCart']);
    Route::delete('/cart/items/{id}', [CartController::class, 'remove']);

    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{order}', [OrderController::class, 'show']);
    Route::get('/orders/{order}/tracking', [OrderController::class, 'tracking']);
    Route::get('/orders/{order}/invoice', [OrderController::class, 'invoice']);
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel']);
    Route::post('/orders/{order}/reorder', [OrderController::class, 'reorder']);
    Route::post('/orders/{order}/verify-otp', [OrderController::class, 'verifyOtp'])->middleware('throttle:otp');
    Route::post('/orders/{order}/receipt', [OrderController::class, 'uploadReceipt']);
    Route::post('/orders', [OrderController::class, 'store']);

    Route::get('/addresses', [AddressController::class, 'index']);
    Route::post('/addresses', [AddressController::class, 'store']);
    Route::put('/addresses/{address}', [AddressController::class, 'update']);
    Route::post('/addresses/{address}/default', [AddressController::class, 'setDefault']);
    Route::delete('/addresses/{address}', [AddressController::class, 'destroy']);
});

Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/{product}', [ProductController::class, 'show']);
Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/categories/{category}', [CategoryController::class, 'show']);
Route::get('/vendors/{vendor}', [VendorController::class, 'show']);
// إدارة المستخدمين: كانت مفتوحة للجميع بلا دخول — صارت لمستخدمي اللوحة بصلاحية الزبائن فقط
Route::middleware(['auth:sanctum', 'panel', 'can:customers.manage'])->group(function () {
    Route::get('/users', [UserController::class, 'index']);
    Route::post('/users', [UserController::class, 'store']);
    Route::put('/users/{user}', [UserController::class, 'update']);
});

/*
|--------------------------------------------------------------------------
| API v1 routes
|--------------------------------------------------------------------------
|
| New endpoints (catalog additions + the External Shopping "buy anything"
| module) are added here under /api/v1 without touching the legacy flat
| routes above, so existing clients keep working unchanged.
|
*/

// بوت تلغرام على السيرفر (الترويسة السرية تُفحص في المتحكم)
Route::post('/telegram/webhook', \App\Http\Controllers\TelegramWebhookController::class)->middleware('throttle:120,1')->name('telegram.webhook');

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('/home', V1HomeController::class);
    Route::get('/catalog', [V1CatalogController::class, 'index']);
    Route::get('/catalog/facets', [V1CatalogController::class, 'facets']);
    Route::get('/catalog/suggestions', [V1CatalogController::class, 'suggestions']);
    Route::get('/catalog/trending-searches', [V1CatalogController::class, 'trendingSearches']);
    Route::get('/catalog/compare', [V1CatalogController::class, 'compare']);
    Route::post('/catalog/compare', [V1CatalogController::class, 'compare']);
    Route::get('/catalog/collections', [V1CatalogController::class, 'collections']);
    Route::get('/catalog/collections/{collection}', [V1CatalogController::class, 'collectionShow']);
    Route::get('/express', [V1ExpressController::class, 'index']);
    Route::get('/express/facets', [V1ExpressController::class, 'facets']);
    Route::get('/express/stores/{store}', [V1ExpressController::class, 'showStore'])->whereNumber('store');
    Route::get('/express/stores/{store}/follow-status', [V1ExpressSocialController::class, 'followStatus'])->whereNumber('store');
    Route::get('/express/items/{item}', [V1ExpressController::class, 'showItem'])->whereNumber('item');
    Route::get('/express/items/{item}/reviews', [V1ExpressSocialController::class, 'reviews'])->whereNumber('item');
    Route::get('/express/items/{item}/questions', [V1ExpressSocialController::class, 'questions'])->whereNumber('item');
    Route::get('/express/items/{item}/similar', [V1ExpressSocialController::class, 'similar'])->whereNumber('item');
    Route::get('/express/items/{item}/favorite-status', [V1ExpressSocialController::class, 'favoriteStatus'])->whereNumber('item');
    Route::get('/express/errands/pricing-config', [V1ExpressErrandController::class, 'pricingConfig']);
    Route::post('/express/errands/quote', [V1ExpressErrandController::class, 'quote']);
    Route::post('/express/errands', [V1ExpressErrandController::class, 'store']);
    Route::get('/coupons/preview', [V1CouponController::class, 'preview']);
    Route::get('/shipping-methods', [V1CouponController::class, 'shippingMethods']);
    Route::get('/config', V1StorefrontConfigController::class);
    Route::get('/products/{product}/similar', [V1CatalogController::class, 'similar']);
    Route::post('/products/{product}/view', [V1CatalogController::class, 'recordView']);
    Route::get('/products/{product}/reviews', [V1ProductReviewController::class, 'index']);
    Route::get('/currency', [V1CurrencyController::class, 'show']);
    Route::get('/brands', [V1BrandController::class, 'index']);
    Route::get('/brands/{brand}', [V1BrandController::class, 'show']);
    Route::get('/attributes', [V1AttributeController::class, 'index']);
    Route::get('/external-platforms', [V1ExternalPlatformController::class, 'index']);

    Route::get('/browse/{platform}/categories', [V1ExternalCatalogController::class, 'categories']);
    Route::get('/browse/{platform}/products', [V1ExternalCatalogController::class, 'products']);
    Route::get('/browse/{platform}/products/{product}', [V1ExternalCatalogController::class, 'product']);

    Route::post('/external-products/preview', [V1ExternalProductController::class, 'preview']);
    Route::post('/products/search-by-image', V1ImageSearchController::class);

    Route::get('/stores/{vendor}', [V1StoreFollowController::class, 'show']);
    Route::get('/stores/{vendor}/follow-status', [V1StoreFollowController::class, 'status']);
    Route::get('/products/{product}/questions', [V1ProductQuestionController::class, 'index']);

    Route::get('/push/status', [V1DeviceTokenController::class, 'status']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/my-orders', [V1MyOrdersController::class, 'index']);
        Route::post('/device-tokens', [V1DeviceTokenController::class, 'store']);
        Route::delete('/device-tokens', [V1DeviceTokenController::class, 'destroy']);

        Route::get('/wishlist/lists', [V1WishlistController::class, 'lists']);
        Route::post('/wishlist/lists', [V1WishlistController::class, 'createList']);
        Route::put('/wishlist/lists/{list}', [V1WishlistController::class, 'renameList']);
        Route::delete('/wishlist/lists/{list}', [V1WishlistController::class, 'deleteList']);
        Route::post('/wishlist/move', [V1WishlistController::class, 'move']);
        Route::get('/wishlist', [V1WishlistController::class, 'index']);
        Route::get('/wishlist/ids', [V1WishlistController::class, 'ids']);
        Route::post('/wishlist', [V1WishlistController::class, 'store']);
        Route::delete('/wishlist/{productId}', [V1WishlistController::class, 'destroy']);

        Route::get('/store-follows', [V1StoreFollowController::class, 'index']);
        Route::get('/store-follows/feed', [V1StoreFollowController::class, 'feed']);
        Route::post('/stores/{vendor}/follow', [V1StoreFollowController::class, 'follow']);
        Route::delete('/stores/{vendor}/follow', [V1StoreFollowController::class, 'unfollow']);

        Route::post('/express/stores/{store}/follow', [V1ExpressSocialController::class, 'follow'])->whereNumber('store');
        Route::delete('/express/stores/{store}/follow', [V1ExpressSocialController::class, 'unfollow'])->whereNumber('store');
        Route::post('/express/items/{item}/reviews', [V1ExpressSocialController::class, 'storeReview'])->whereNumber('item');
        Route::post('/express/items/{item}/questions', [V1ExpressSocialController::class, 'storeQuestion'])->whereNumber('item');
        Route::post('/express/items/{item}/favorite', [V1ExpressSocialController::class, 'favorite'])->whereNumber('item');
        Route::delete('/express/items/{item}/favorite', [V1ExpressSocialController::class, 'unfavorite'])->whereNumber('item');
        Route::get('/express/errands/mine', [V1ExpressErrandController::class, 'mine']);

        Route::post('/products/{product}/questions', [V1ProductQuestionController::class, 'store']);

        Route::get('/orders/{order}/reviewable-items', [V1ProductReviewController::class, 'reviewableItems']);
        Route::post('/reviews', [V1ProductReviewController::class, 'store']);
        Route::get('/orders/{order}/return-exchange-items', [V1ReturnExchangeController::class, 'eligible']);
        Route::get('/orders/{order}/return-exchange-requests', [V1ReturnExchangeController::class, 'forOrder']);
        Route::post('/return-exchange-requests', [V1ReturnExchangeController::class, 'store']);
        Route::get('/return-exchange-requests', [V1ReturnExchangeController::class, 'mine']);
        Route::get('/return-exchange-requests/{returnExchangeRequest}', [V1ReturnExchangeController::class, 'show']);
        Route::get('/notifications', [V1NotificationController::class, 'index']);
        Route::post('/notifications/read-all', [V1NotificationController::class, 'markAllRead']);
        Route::post('/notifications/{id}/read', [V1NotificationController::class, 'markRead']);
        Route::get('/purchase-requests', [V1PurchaseRequestController::class, 'index']);
        Route::get('/purchase-requests/{purchaseRequest}', [V1PurchaseRequestController::class, 'show']);
        Route::post('/purchase-requests', [V1PurchaseRequestController::class, 'store']);
        Route::post('/purchase-requests/{purchaseRequest}/approve', [V1PurchaseRequestController::class, 'approve']);
        Route::post('/purchase-requests/{purchaseRequest}/reject', [V1PurchaseRequestController::class, 'reject']);
        Route::post('/purchase-requests/{purchaseRequest}/payment', [V1PurchaseRequestController::class, 'submitPayment']);
    });

    /*
    | لوحة الإدارة الجديدة (wasla-admin) — /api/v1/admin/*
    | الدخول بتوكن خاص باللوحة، وكل مسار بعده يحتاج صلاحية من config/panel.php
    */
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::post('/login', [V1AdminAuthController::class, 'login'])
            ->middleware(['throttle:5,1', 'panel.audit'])->name('login');

        // panel.audit: كل تغيير يُسجَّل في سجل النشاط (من، ماذا، متى)
        Route::middleware(['auth:sanctum', 'panel', 'panel.audit'])->group(function () {
            Route::get('/me', [V1AdminAuthController::class, 'me'])->name('me');
            Route::post('/logout', [V1AdminAuthController::class, 'logout'])->name('logout');
            Route::get('/overview', V1AdminOverviewController::class)
                ->middleware('can:dashboard.view')->name('overview');

            // جرس اللوحة (D8) — كل موظفة ترى إشعارات أقسامها فقط
            Route::get('/alerts', [V1AdminAlertController::class, 'index'])->name('alerts.index');
            Route::post('/alerts/read', [V1AdminAlertController::class, 'read'])->name('alerts.read');

            // متجر وصلة: المنتجات والتصنيفات والماركات والمتاجر
            Route::middleware('can:catalog.manage')->prefix('catalog')->name('catalog.')->group(function () {
                Route::get('/products', [V1AdminCatalogController::class, 'index'])->name('products.index');
                Route::get('/options', [V1AdminCatalogController::class, 'options'])->name('options');
                Route::post('/products', [V1AdminCatalogController::class, 'store'])->name('products.store');
                Route::get('/products/{product}', [V1AdminCatalogController::class, 'show'])->whereNumber('product')->name('products.show');
                Route::patch('/products/{product}', [V1AdminCatalogController::class, 'update'])->whereNumber('product')->name('products.update');
                Route::delete('/products/{product}', [V1AdminCatalogController::class, 'destroy'])->whereNumber('product')->name('products.destroy');
                Route::post('/products/{product}/colors', [V1AdminCatalogController::class, 'saveColor'])->whereNumber('product')->name('colors.save');
                Route::delete('/products/{product}/colors/{key}', [V1AdminCatalogController::class, 'deleteColor'])->whereNumber('product')->name('colors.delete');
                Route::patch('/variants/{variant}/stock', [V1AdminCatalogController::class, 'stock'])->whereNumber('variant')->name('variants.stock');
                Route::get('/taxonomy', [V1AdminCatalogController::class, 'taxonomy'])->name('taxonomy');
                Route::post('/categories', [V1AdminCatalogController::class, 'saveCategory'])->name('categories.store');
                Route::patch('/categories/{category}', [V1AdminCatalogController::class, 'saveCategory'])->whereNumber('category')->name('categories.update');
                Route::post('/brands', [V1AdminCatalogController::class, 'saveBrand'])->name('brands.store');
                Route::patch('/brands/{brand}', [V1AdminCatalogController::class, 'saveBrand'])->whereNumber('brand')->name('brands.update');
                Route::patch('/vendors/{vendor}', [V1AdminCatalogController::class, 'saveVendor'])->whereNumber('vendor')->name('vendors.update');
            });

            // صندوق وصلة وأرشفة السلال (للمديرة)
            Route::middleware('can:fund.manage')->name('fund.')->group(function () {
                Route::get('/fund', [V1AdminFundController::class, 'index'])->name('index');
                Route::post('/fund/entries', [V1AdminFundController::class, 'store'])->name('entries.store');
                Route::get('/baskets/{basket}/archive', [V1AdminFundController::class, 'archivePreview'])->whereNumber('basket')->name('archive.preview');
                Route::post('/baskets/{basket}/archive', [V1AdminFundController::class, 'archive'])->whereNumber('basket')->name('archive');
                Route::post('/baskets/{basket}/fund-share', [V1AdminFundController::class, 'share'])->whereNumber('basket')->name('share');
            });

            // المسوّقات والعمولات
            Route::middleware('can:marketers.manage')->prefix('marketers')->name('marketers.')->group(function () {
                Route::get('/', [V1AdminMarketerController::class, 'index'])->name('index');
                Route::post('/', [V1AdminMarketerController::class, 'store'])->name('store');
                Route::get('/{marketer}', [V1AdminMarketerController::class, 'show'])->whereNumber('marketer')->name('show');
                Route::patch('/{marketer}', [V1AdminMarketerController::class, 'update'])->whereNumber('marketer')->name('update');
                Route::post('/{marketer}/payouts', [V1AdminMarketerController::class, 'payout'])->whereNumber('marketer')->name('payout');
                Route::post('/{marketer}/adjustments', [V1AdminMarketerController::class, 'adjust'])->whereNumber('marketer')->name('adjust');
            });
            Route::middleware('can:customers.manage')->group(function () {
                Route::get('/marketer-options', [V1AdminMarketerController::class, 'options'])->name('marketers.options');
                Route::put('/customers/{id}/marketer', [V1AdminMarketerController::class, 'linkCustomer'])->whereNumber('id')->name('customers.marketer');
            });

            // الإعدادات والموظفون (D7)
            Route::middleware('can:settings.manage')->prefix('settings')->name('settings.')->group(function () {
                Route::get('/', [V1AdminSettingsController::class, 'show'])->name('show');
                Route::put('/rate', [V1AdminSettingsController::class, 'updateRate'])->name('rate');
                Route::put('/general', [V1AdminSettingsController::class, 'updateGeneral'])->name('general');
                Route::put('/stages/{stage}', [V1AdminSettingsController::class, 'updateStage'])->name('stages');
            });
            Route::get('/audit', [V1AdminAuditController::class, 'index'])->middleware('can:staff.manage')->name('audit');
            Route::middleware('can:staff.manage')->prefix('staff')->name('staff.')->group(function () {
                Route::get('/', [V1AdminSettingsController::class, 'staff'])->name('index');
                Route::post('/', [V1AdminSettingsController::class, 'createStaff'])->name('store');
                Route::patch('/{id}', [V1AdminSettingsController::class, 'updateStaff'])->whereNumber('id')->name('update');
                Route::post('/{id}/password', [V1AdminSettingsController::class, 'resetStaffPassword'])->whereNumber('id')->name('password');
            });

            // الزبائن والمدفوعات (D6)
            Route::middleware('can:customers.manage')->prefix('customers')->name('customers.')->group(function () {
                Route::get('/', [V1AdminCustomerPaymentController::class, 'customers'])->name('index');
                Route::get('/{id}', [V1AdminCustomerPaymentController::class, 'customer'])->whereNumber('id')->name('show');
                Route::patch('/{id}', [V1AdminCustomerPaymentController::class, 'updateCustomer'])->whereNumber('id')->name('update');
            });
            Route::middleware('can:payments.manage')->prefix('payments')->name('payments.')->group(function () {
                Route::get('/', [V1AdminCustomerPaymentController::class, 'payments'])->name('index');
                Route::get('/daily', [V1AdminCustomerPaymentController::class, 'daily'])->name('daily');
                Route::post('/{kind}/{id}/confirm', [V1AdminCustomerPaymentController::class, 'confirm'])->whereIn('kind', ['link', 'store'])->whereNumber('id')->name('confirm');
                Route::post('/{kind}/{id}/reject', [V1AdminCustomerPaymentController::class, 'reject'])->whereIn('kind', ['link', 'store'])->whereNumber('id')->name('reject');
            });

            // لوحة التوصيل (D5)
            Route::get('/delivery', V1AdminDeliveryBoardController::class)->middleware('can:delivery.manage')->name('delivery');

            // الطلبات (D5) — الصلاحية حسب النوع تُفحص داخل المتحكم (orders.manage / express.manage)
            Route::prefix('orders')->name('orders.')->group(function () {
                Route::get('/', [V1AdminOrderController::class, 'index'])->name('index');
                Route::get('/drivers', [V1AdminOrderController::class, 'drivers'])->name('drivers');
                Route::get('/{type}/{id}', [V1AdminOrderController::class, 'show'])->whereIn('type', ['store', 'links', 'express'])->whereNumber('id')->name('show');
                Route::post('/store/{id}/status', [V1AdminOrderController::class, 'updateStoreStatus'])->whereNumber('id')->name('store.status');
                Route::post('/store/{id}/driver', [V1AdminOrderController::class, 'assignDriver'])->whereNumber('id')->name('store.driver');
                Route::post('/express/{id}/status', [V1AdminOrderController::class, 'updateExpressStatus'])->whereNumber('id')->name('express.status');
            });

            // السلال (D4)
            Route::middleware('can:baskets.manage')->prefix('baskets')->name('baskets.')->group(function () {
                Route::get('/', [V1AdminBasketController::class, 'index'])->name('index');
                Route::post('/', [V1AdminBasketController::class, 'store'])->name('store');
                Route::get('/customers/search', [V1AdminBasketController::class, 'searchCustomers'])->name('customers.search');
                Route::get('/{basket}', [V1AdminBasketController::class, 'show'])->whereNumber('basket')->name('show');
                Route::patch('/{basket}', [V1AdminBasketController::class, 'update'])->whereNumber('basket')->name('update');
                Route::post('/{basket}/customers', [V1AdminBasketController::class, 'addCustomer'])->name('customers.add');
                Route::delete('/{basket}/customers/{purchaseRequest}', [V1AdminBasketController::class, 'removeCustomer'])->name('customers.remove');
                Route::patch('/{basket}/customers/{purchaseRequest}', [V1AdminBasketController::class, 'updateCustomer'])->name('customers.update');
                Route::post('/{basket}/customers/{purchaseRequest}/items', [V1AdminBasketController::class, 'addItem'])->name('items.add');
                Route::post('/{basket}/customers/{purchaseRequest}/payments', [V1AdminBasketController::class, 'recordPayment'])->name('payments.add');
                Route::post('/{basket}/items/{item}', [V1AdminBasketController::class, 'updateItem'])->name('items.update'); // POST لأن الطلب قد يحمل صورة
                Route::delete('/{basket}/items/{item}', [V1AdminBasketController::class, 'removeItem'])->name('items.remove');
                Route::post('/{basket}/close', [V1AdminBasketController::class, 'close'])->name('close');
                Route::post('/{basket}/stages', [V1AdminBasketController::class, 'advanceStage'])->name('stages');
                Route::post('/{basket}/eta', [V1AdminBasketController::class, 'setEta'])->name('eta');
                // الفرز بالصور والطرود (WH-02/03)
                Route::get('/{basket}/sorting', [V1AdminSortingController::class, 'show'])->whereNumber('basket')->name('sorting.show');
                Route::post('/{basket}/sorting/start', [V1AdminSortingController::class, 'start'])->whereNumber('basket')->name('sorting.start');
                Route::post('/{basket}/items/{item}/sort', [V1AdminSortingController::class, 'mark'])->whereNumber('basket')->name('sorting.mark');
                Route::post('/{basket}/customers/{purchaseRequest}/pack', [V1AdminSortingController::class, 'pack'])->whereNumber('basket')->name('sorting.pack');
                Route::delete('/{basket}/customers/{purchaseRequest}/pack', [V1AdminSortingController::class, 'unpack'])->whereNumber('basket')->name('sorting.unpack');
                Route::get('/{basket}/export/sheet', [V1AdminBasketController::class, 'exportSheet'])->whereNumber('basket')->name('export.sheet');
                Route::get('/{basket}/export/labels', [V1AdminBasketController::class, 'exportLabels'])->whereNumber('basket')->name('export.labels');
                Route::get('/{basket}/export/receipts', [V1AdminBasketController::class, 'exportReceipts'])->whereNumber('basket')->name('export.receipts');
                Route::get('/{basket}/export/parcels', [V1AdminBasketController::class, 'exportParcels'])->whereNumber('basket')->name('export.parcels');
            });
        });
    });
});
