<?php

use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminBannerController;
use App\Http\Controllers\Admin\AdminCategoryController;
use App\Http\Controllers\Admin\AdminCustomerController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminFlashSaleController;
use App\Http\Controllers\Admin\AdminImageController;
use App\Http\Controllers\Admin\AdminOrderController;
use App\Http\Controllers\Admin\AdminPageController;
use App\Http\Controllers\Admin\AdminProductController;
use App\Http\Controllers\Admin\AdminProductOrderController;
use App\Http\Controllers\Admin\AdminReportController;
use App\Http\Controllers\Admin\AdminSettingController;
use App\Http\Controllers\Admin\AdminTutorialController;
use App\Http\Controllers\Admin\AdminVoucherController;
use App\Http\Controllers\Admin\AdminVariantController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\FlashSaleController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MeController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\ShippingController;
use App\Http\Controllers\WishlistController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    /*
    |------------------------------------------------------------------------
    | Publik (storefront)
    |------------------------------------------------------------------------
    */
    Route::get('/home', [HomeController::class, 'index']);
    Route::get('/brand', [HomeController::class, 'brand']);
    Route::get('/flash-sale', [FlashSaleController::class, 'index']);
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::get('/categories/{slug}/products', [CategoryController::class, 'products']);
    Route::get('/search', [SearchController::class, 'index']);
    // List semua produk (dipaginasi) — sebelum /products/{slug} agar eksplisit.
    Route::get('/products', [ProductController::class, 'index']);
    Route::get('/products/{slug}', [ProductController::class, 'show']);
    Route::get('/products/{slug}/related', [ProductController::class, 'related']);
    Route::get('/pages/{slug}', [PageController::class, 'show']);

    // Auth
    Route::post('/auth/otp/request', [AuthController::class, 'requestOtp'])->middleware('throttle:otp');
    Route::post('/auth/otp/verify', [AuthController::class, 'verifyOtp'])->middleware('throttle:auth');
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:auth');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:auth');
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

    // Keranjang (tamu via X-Cart-Token, login via Bearer)
    Route::get('/cart', [CartController::class, 'show']);
    Route::post('/cart/items', [CartController::class, 'addItem']);
    Route::patch('/cart/items/{id}', [CartController::class, 'updateItem']);
    Route::delete('/cart/items/{id}', [CartController::class, 'removeItem']);
    Route::delete('/cart/voucher', [CartController::class, 'clearVoucher']);
    Route::post('/cart/merge', [CartController::class, 'merge'])->middleware('auth:sanctum');

    // Voucher & pengiriman
    Route::post('/vouchers/validate', [ShippingController::class, 'validateVoucher']);
    Route::post('/shipping/rates', [ShippingController::class, 'rates']);
    Route::post('/shipping/areas', [ShippingController::class, 'areas'])
        ->middleware('throttle:30,1');
    Route::post('/shipping/wilayah', [ShippingController::class, 'wilayah'])
        ->middleware('throttle:60,1');
    Route::post('/shipping/kodepos', [ShippingController::class, 'kodepos'])
        ->middleware('throttle:30,1');

    // Checkout — tamu (X-Cart-Token) maupun login (Bearer), stok di-reserve 60 menit
    Route::post('/checkout', [CheckoutController::class, 'store'])
        ->middleware('throttle:checkout');

    // Pembayaran
    Route::get('/orders/{orderNumber}', [PaymentController::class, 'show']);
    // Gambar QRIS toko: file terkunci di server (di luar folder aplikasi),
    // diverifikasi sidik jarinya setiap disajikan.
    Route::get('/payment/qris', [PaymentController::class, 'qris'])->middleware('throttle:60,1');
    Route::post('/orders/{orderNumber}/simulate-payment', [PaymentController::class, 'simulate']);
    Route::post('/orders/{orderNumber}/payment-proof', [PaymentController::class, 'uploadProof'])
        ->middleware('throttle:10,1');
    // Secret path: Biteship tidak mengirim signature — URL ber-token
    // (sha256 BITE_API_TOKEN) jadi lapisan verifikasi pertama.
    Route::post('/webhooks/biteship/{secret}', [ShippingController::class, 'biteshipWebhook'])
        ->middleware('throttle:webhook');
    // Secret path: Mayar tidak mengirim signature (kontrak mereka tak punya
    // header verifikasi) — URL ber-token jadi lapisan verifikasi pertama.
    Route::post('/webhooks/payment/mayar/{secret}', [PaymentController::class, 'webhookMayar'])
        ->middleware('throttle:webhook');
    Route::post('/webhooks/payment/{gateway}', [PaymentController::class, 'webhook'])
        ->middleware('throttle:webhook');

    /*
    |------------------------------------------------------------------------
    | Akun (Bearer)
    |------------------------------------------------------------------------
    */
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [MeController::class, 'show']);
        Route::patch('/me', [MeController::class, 'update']);

        Route::get('/me/addresses', [MeController::class, 'addresses']);
        Route::post('/me/addresses', [MeController::class, 'storeAddress']);
        Route::patch('/me/addresses/{id}', [MeController::class, 'updateAddress']);
        Route::delete('/me/addresses/{id}', [MeController::class, 'destroyAddress']);

        Route::get('/me/orders', [MeController::class, 'orders']);
        Route::get('/me/orders/{orderNumber}', [MeController::class, 'orderDetail']);
        Route::get('/me/orders/{orderNumber}/tracking', [MeController::class, 'tracking']);

        Route::get('/me/wishlist', [WishlistController::class, 'index']);
        Route::post('/me/wishlist', [WishlistController::class, 'store']);
        Route::delete('/me/wishlist/{productId}', [WishlistController::class, 'destroy']);
        Route::delete('/me/wishlist', [WishlistController::class, 'destroyByBody']);
    });

    /*
    |------------------------------------------------------------------------
    | Admin (Bearer + RBAC)
    |------------------------------------------------------------------------
    */
    Route::post('/admin/login', [AdminAuthController::class, 'login'])->middleware('throttle:auth');

    Route::prefix('admin')->middleware(['auth:sanctum', 'role:super_admin,admin,gudang,cs'])->group(function () {

        Route::get('/dashboard/summary', [AdminDashboardController::class, 'summary'])
            ->middleware('role:super_admin,admin');

        // Produk
        Route::get('/products', [AdminProductController::class, 'index']);
        Route::get('/products/export', [AdminProductController::class, 'exportCsv']);
        Route::post('/products/import', [AdminProductController::class, 'importCsv'])
            ->middleware('role:super_admin,admin');
        // Urutan section "Semua Produk" di beranda.
        Route::get('/products/home-order', [AdminProductOrderController::class, 'index']);
        Route::put('/products/home-order', [AdminProductOrderController::class, 'update'])
            ->middleware('role:super_admin,admin');
        Route::post('/products', [AdminProductController::class, 'store'])
            ->middleware('role:super_admin,admin');
        Route::get('/products/{key}', [AdminProductController::class, 'show']);
        Route::put('/products/{id}', [AdminProductController::class, 'update'])
            ->middleware('role:super_admin,admin');
        Route::delete('/products/{id}', [AdminProductController::class, 'destroy'])
            ->middleware('role:super_admin,admin');
        Route::post('/products/{id}/duplicate', [AdminProductController::class, 'duplicate'])
            ->middleware('role:super_admin,admin');
        Route::post('/products/{id}/images', [AdminProductController::class, 'uploadImage'])
            ->middleware('role:super_admin,admin');

        Route::patch('/images/{id}', [AdminImageController::class, 'update'])
            ->middleware('role:super_admin,admin');
        Route::delete('/images/{id}', [AdminImageController::class, 'destroy'])
            ->middleware('role:super_admin,admin');

        // Varian & stok
        Route::get('/variants', [AdminVariantController::class, 'index']);
        Route::patch('/variants/{id}/stock', [AdminVariantController::class, 'updateStock'])
            ->middleware('role:super_admin,admin,gudang');

        // Kategori
        Route::get('/categories', [AdminCategoryController::class, 'index']);
        Route::post('/categories', [AdminCategoryController::class, 'store'])
            ->middleware('role:super_admin,admin');
        Route::put('/categories/{id}', [AdminCategoryController::class, 'update'])
            ->middleware('role:super_admin,admin');
        Route::delete('/categories/{id}', [AdminCategoryController::class, 'destroy'])
            ->middleware('role:super_admin,admin');
        Route::post('/categories/{id}/icon-image', [AdminCategoryController::class, 'iconImage'])
            ->middleware('role:super_admin,admin');
        Route::delete('/categories/{id}/icon-image', [AdminCategoryController::class, 'destroyIconImage'])
            ->middleware('role:super_admin,admin');

        // Pesanan
        Route::get('/orders', [AdminOrderController::class, 'index']);
        Route::get('/orders/counts', [AdminOrderController::class, 'counts']);
        Route::get('/orders/{id}', [AdminOrderController::class, 'show']);
        // Satu-satunya aksi manual: proses pesanan dibayar + booking resi
        // Biteship otomatis; sisanya (dikirim, selesai) dituntun webhook.
        Route::post('/orders/{id}/process', [AdminOrderController::class, 'process'])
            ->middleware('role:super_admin,admin,gudang');
        // Pembayaran manual: lihat bukti & verifikasi (terima / tolak).
        Route::get('/orders/{id}/payment-proof', [AdminOrderController::class, 'paymentProof']);
        Route::post('/orders/{id}/payment/verify', [AdminOrderController::class, 'verifyPayment'])
            ->middleware('role:super_admin,admin');

        // Voucher
        Route::get('/vouchers', [AdminVoucherController::class, 'index']);
        Route::post('/vouchers', [AdminVoucherController::class, 'store'])
            ->middleware('role:super_admin,admin');
        Route::get('/vouchers/{id}/usage', [AdminVoucherController::class, 'usage']);
        Route::put('/vouchers/{id}', [AdminVoucherController::class, 'update'])
            ->middleware('role:super_admin,admin');
        Route::delete('/vouchers/{id}', [AdminVoucherController::class, 'destroy'])
            ->middleware('role:super_admin,admin');

        // Banner
        Route::get('/banners', [AdminBannerController::class, 'index']);
        Route::post('/banners', [AdminBannerController::class, 'store'])
            ->middleware('role:super_admin,admin');
        Route::put('/banners/{id}', [AdminBannerController::class, 'update'])
            ->middleware('role:super_admin,admin');
        Route::delete('/banners/{id}', [AdminBannerController::class, 'destroy'])
            ->middleware('role:super_admin,admin');

        // Flash sale — `variants` harus sebelum `{id}` agar tidak tertangkap.
        Route::get('/flash-sales/variants', [AdminFlashSaleController::class, 'variants']);
        Route::get('/flash-sales', [AdminFlashSaleController::class, 'index']);
        Route::post('/flash-sales', [AdminFlashSaleController::class, 'store'])
            ->middleware('role:super_admin,admin');
        Route::get('/flash-sales/{id}', [AdminFlashSaleController::class, 'show']);
        Route::put('/flash-sales/{id}', [AdminFlashSaleController::class, 'update'])
            ->middleware('role:super_admin,admin');
        Route::delete('/flash-sales/{id}', [AdminFlashSaleController::class, 'destroy'])
            ->middleware('role:super_admin,admin');
        Route::post('/flash-sales/{id}/items', [AdminFlashSaleController::class, 'storeItem'])
            ->middleware('role:super_admin,admin');
        Route::put('/flash-sales/{id}/items/{itemId}', [AdminFlashSaleController::class, 'updateItem'])
            ->middleware('role:super_admin,admin');
        Route::delete('/flash-sales/{id}/items/{itemId}', [AdminFlashSaleController::class, 'destroyItem'])
            ->middleware('role:super_admin,admin');

        // Halaman statis
        Route::get('/pages', [AdminPageController::class, 'index']);
        Route::post('/pages', [AdminPageController::class, 'store'])
            ->middleware('role:super_admin,admin');
        Route::get('/pages/{id}', [AdminPageController::class, 'show']);
        Route::put('/pages/{id}', [AdminPageController::class, 'update'])
            ->middleware('role:super_admin,admin');
        Route::delete('/pages/{id}', [AdminPageController::class, 'destroy'])
            ->middleware('role:super_admin,admin');

        // Pelanggan
        Route::get('/customers', [AdminCustomerController::class, 'index']);
        Route::get('/customers/{id}', [AdminCustomerController::class, 'show']);

        // Laporan
        Route::get('/reports/sales', [AdminReportController::class, 'sales'])
            ->middleware('role:super_admin,admin');

        // Tutorial video internal admin
        Route::get('/tutorials', [AdminTutorialController::class, 'index']);
        Route::post('/tutorials', [AdminTutorialController::class, 'store'])
            ->middleware('role:super_admin,admin');
        Route::patch('/tutorials/{id}', [AdminTutorialController::class, 'update'])
            ->middleware('role:super_admin,admin');
        Route::delete('/tutorials/{id}', [AdminTutorialController::class, 'destroy'])
            ->middleware('role:super_admin,admin');

        // Pengaturan
        Route::get('/settings', [AdminSettingController::class, 'show']);
        Route::patch('/settings', [AdminSettingController::class, 'update'])
            ->middleware('role:super_admin,admin');
        Route::post('/settings/brand', [AdminSettingController::class, 'uploadBrand'])
            ->middleware('role:super_admin,admin');
        Route::get('/biteship/couriers', [AdminSettingController::class, 'biteshipCouriers'])
            ->middleware('role:super_admin,admin');
    });
});
