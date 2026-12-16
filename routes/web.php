<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PengendaliAutentikasi;
use App\Http\Controllers\PengendaliBerkasPublik;

// Pelanggan Controllers
use App\Http\Controllers\Pelanggan\PengendaliEtalase;
use App\Http\Controllers\Pelanggan\PengendaliPembayaran;
use App\Http\Controllers\Pelanggan\PengendaliKeranjangPembelian;
use App\Http\Controllers\Pelanggan\PengendaliPesananPelanggan;
use App\Http\Controllers\Pelanggan\PengendaliReturPelanggan;
use App\Http\Controllers\Pelanggan\PengendaliPengaturanPelanggan;
use App\Http\Controllers\Pelanggan\PengendaliAlamatPelanggan;
// Admin Controllers
use App\Http\Controllers\Admin\PengendaliDasborAdmin;
use App\Http\Controllers\Admin\PengendaliInformasiToko;
use App\Http\Controllers\Admin\PengendaliPengaturanAdmin;
use App\Http\Controllers\Admin\PengendaliSpanduk;
use App\Http\Controllers\Admin\PengendaliBuktiBayar;
use App\Http\Controllers\Admin\PengendaliKasir;
use App\Http\Controllers\Admin\PengendaliPesanKontak;
use App\Http\Controllers\Admin\PengendaliPelanggan;
use App\Http\Controllers\Admin\PengendaliDiskon;
use App\Http\Controllers\Admin\PengendaliEkspor;
use App\Http\Controllers\Admin\PengendaliProdukKadaluarsa;
use App\Http\Controllers\Admin\PengendaliKategori;
use App\Http\Controllers\Admin\PengendaliLaporan;
use App\Http\Controllers\Admin\PengendaliPesanan;
use App\Http\Controllers\Admin\PengendaliKasirPenjualan;
use App\Http\Controllers\Admin\PengendaliProduk;
use App\Http\Controllers\Admin\PengendaliRetur;

// Halaman Publik Pelanggan
Route::get('/', [PengendaliEtalase::class, 'home'])->name('home');
Route::get('/shop', [PengendaliEtalase::class, 'shop'])->name('shop');
Route::get('/custom-products', [PengendaliEtalase::class, 'customProducts'])->name('custom-products');
Route::get('/about', [PengendaliEtalase::class, 'about'])->name('about');
Route::get('/contact', [PengendaliEtalase::class, 'contact'])->name('contact');
Route::post('/contact/send', [PengendaliEtalase::class, 'sendContactMessage'])
    ->middleware('throttle:contact-form')
    ->name('contact.send');
Route::get('/faq', [PengendaliEtalase::class, 'faq'])->name('faq');
Route::get('/privacy-policy', [PengendaliEtalase::class, 'privacyPolicy'])->name('privacy-policy');
Route::get('/storage/{path}', [PengendaliBerkasPublik::class, 'show'])
    ->where('path', '.*')
    ->name('storage.public');
Route::get('/product/{id}', [PengendaliEtalase::class, 'detail'])->name('product.detail');
Route::get('/search-suggestions', [PengendaliEtalase::class, 'searchSuggestions'])
    ->middleware('throttle:public-api')
    ->name('search.suggestions');
Route::get('/cart', [PengendaliKeranjangPembelian::class, 'userChart'])->name('userChart');
Route::post('/cart/sync', [PengendaliKeranjangPembelian::class, 'syncCart'])
    ->middleware('throttle:public-api')
    ->name('cart.sync');
Route::get('/biteship/areas', [PengendaliKeranjangPembelian::class, 'biteshipAreas'])
    ->middleware('throttle:public-api')
    ->name('biteship.areas');
Route::post('/biteship/rates', [PengendaliKeranjangPembelian::class, 'biteshipRates'])
    ->middleware('throttle:public-api')
    ->name('biteship.rates');

Route::middleware(['auth', 'role:pelanggan', 'preventBackHistory'])->group(function () {
    Route::get('/checkout', [PengendaliKeranjangPembelian::class, 'checkout'])->name('checkout');
    Route::post('/checkout', [PengendaliKeranjangPembelian::class, 'processCheckout'])->name('checkout.post');
    Route::get('/order-success', [PengendaliKeranjangPembelian::class, 'orderSuccess'])->name('order.success');
    Route::get('/dashboard', [PengendaliPesananPelanggan::class, 'dashboard'])->name('dashboard');
    Route::get('/order-history', [PengendaliPesananPelanggan::class, 'orderHistory'])->name('order.history');
    Route::get('/order-history/{id}', [PengendaliPesananPelanggan::class, 'orderDetail'])->name('order.detail');
    Route::post('/order-history/{id}/cancel', [PengendaliPesananPelanggan::class, 'cancelOrder'])->name('order.cancel');
    Route::post('/order-history/{id}/upload-proof', [PengendaliPesananPelanggan::class, 'uploadPaymentProof'])->name('order.upload.proof');
    Route::get('/order-history/{id}/pay', [PengendaliPembayaran::class, 'getSnapTokenForOrder'])->name('order.pay');
    Route::get('/order-history/{id}/check-payment', [PengendaliPembayaran::class, 'checkPaymentStatus'])->name('order.checkPayment');
    Route::get('/order-history/{id}/return', [PengendaliReturPelanggan::class, 'returnOrder'])->name('order.return');
    Route::post('/order-history/{id}/return', [PengendaliReturPelanggan::class, 'submitReturn'])->name('order.return.submit');
    Route::get('/return-detail/{id}', [PengendaliReturPelanggan::class, 'returnDetail'])->name('return.detail');
    Route::get('/settings', [PengendaliPengaturanPelanggan::class, 'settings'])->name('settings');
    Route::post('/settings/account', [PengendaliPengaturanPelanggan::class, 'updateAccount'])->name('settings.account');
    Route::post('/settings/password', [PengendaliPengaturanPelanggan::class, 'updatePassword'])->name('settings.password');
    Route::post('/settings/address', [PengendaliPengaturanPelanggan::class, 'updateAddress'])->name('settings.address');
    Route::post('/settings/avatar', [PengendaliPengaturanPelanggan::class, 'updateAvatar'])->name('settings.avatar');
    // Pelanggan Multi-Address Management Routes
    Route::get('/customer/addresses', [PengendaliAlamatPelanggan::class, 'index'])->name('customer.addresses.index');
    Route::post('/customer/addresses', [PengendaliAlamatPelanggan::class, 'store'])->name('customer.addresses.store');
    Route::put('/customer/addresses/{id}', [PengendaliAlamatPelanggan::class, 'update'])->name('customer.addresses.update');
    Route::delete('/customer/addresses/{id}', [PengendaliAlamatPelanggan::class, 'destroy'])->name('customer.addresses.destroy');
    Route::post('/customer/addresses/{id}/set-default', [PengendaliAlamatPelanggan::class, 'setDefault'])->name('customer.addresses.setDefault');
});
// Midtrans Public Callback Hook
Route::post('/midtrans-callback', [PengendaliPembayaran::class, 'midtransCallback'])->name('midtrans.callback');
// Biteship Public Webhook Callback Hook
Route::post('/biteship-callback', [PengendaliKeranjangPembelian::class, 'biteshipCallback'])->name('biteship.callback');

// Auth Routes
Route::get('/login', [PengendaliAutentikasi::class, 'showLoginForm'])->name('login');
Route::post('/login', [PengendaliAutentikasi::class, 'login'])
    ->middleware('throttle:auth-login')
    ->name('login.post');
Route::post('/logout', [PengendaliAutentikasi::class, 'logout'])->name('logout');

// Google Authentication Routes
Route::get('/auth/google', [PengendaliAutentikasi::class, 'redirectToGoogle'])->name('login.google');
Route::get('/auth/google/callback', [PengendaliAutentikasi::class, 'handleGoogleCallback'])->name('login.google.callback');
Route::get('/auth/google/verify', [PengendaliAutentikasi::class, 'showGoogleVerifyForm'])->name('login.google.verify');
Route::post('/auth/google/verify', [PengendaliAutentikasi::class, 'verifyGoogleOtp'])
    ->middleware('throttle:otp-verify')
    ->name('login.google.verify.post');
Route::post('/auth/google/verify/resend', [PengendaliAutentikasi::class, 'resendGoogleOtp'])
    ->middleware('throttle:otp-resend')
    ->name('login.google.verify.resend');
// Registration OTP Email Verification Routes
Route::get('/register/verify', [PengendaliAutentikasi::class, 'showRegisterVerifyForm'])->name('register.verify');
Route::post('/register/verify', [PengendaliAutentikasi::class, 'verifyRegisterOtp'])
    ->middleware('throttle:otp-verify')
    ->name('register.verify.post');
Route::post('/register/verify/resend', [PengendaliAutentikasi::class, 'resendRegisterOtp'])
    ->middleware('throttle:otp-resend')
    ->name('register.verify.resend');

Route::get('/register', [PengendaliAutentikasi::class, 'register'])->name('register');
Route::post('/register', [PengendaliAutentikasi::class, 'registerPost'])
    ->middleware('throttle:auth-register')
    ->name('register.post');

Route::middleware(['auth', 'role:admin,kasir', 'preventBackHistory'])->group(function () {
    Route::get('/admin/dashboard', [PengendaliDasborAdmin::class, 'index'])->name('admin.dashboard');

    // Operational Sales, Orders, Returns & POS (Admin & Active Kasir)
    Route::get('admin/orders/export', [PengendaliEkspor::class, 'exportOrders'])->name('export.orders');
    Route::get('admin/returs/export', [PengendaliRetur::class, 'exportReturns'])->name('export.returs');

    Route::post('admin/returs/bulk-delete', [PengendaliRetur::class, 'bulkDelete'])->name('returs.bulk-delete');
    Route::patch('admin/returs/{retur}/status', [PengendaliRetur::class, 'updateStatus'])->name('returs.update-status');
    Route::resource('admin/returs', PengendaliRetur::class)->names('returs')->except(['create', 'edit', 'show']);

    Route::resource('admin/orders', PengendaliPesanan::class)->names('orders')->except(['create', 'edit', 'show', 'destroy']);
    Route::get('admin/all-sales', [PengendaliLaporan::class, 'allSales'])->name('all-sales.index');
    Route::get('admin/orders/{id}/invoice', [PengendaliPesanan::class, 'printInvoice'])->name('orders.invoice');
    Route::post('admin/orders/{id}/quick-confirm', [PengendaliPesanan::class, 'quickConfirm'])->name('orders.quickConfirm');
    Route::post('admin/orders/{id}/confirm-proof', [PengendaliBuktiBayar::class, 'confirmProof'])->name('orders.confirm-proof');
    Route::post('admin/orders/{id}/reject-proof', [PengendaliBuktiBayar::class, 'rejectProof'])->name('orders.reject-proof');
    Route::post('admin/orders/{id}/confirmProof', [PengendaliBuktiBayar::class, 'confirmProof'])->name('orders.confirmProof');
    Route::post('admin/orders/{id}/rejectProof', [PengendaliBuktiBayar::class, 'rejectProof'])->name('orders.rejectProof');

    // Operational Showcase Products (Create & Edit Showcase for Admin & Kasir; Delete & Custom Products guarded below)
    Route::resource('admin/products', PengendaliProduk::class)->names('products')->except(['show', 'destroy']);

    // Operational Showcase Expiry Check (Read-Only for Kasir; Write/Delete guarded below)
    Route::get('admin/expired-products', [PengendaliProdukKadaluarsa::class, 'index'])->name('products.expired.index');

    // Pelanggan Contact Messages CS Access (Read & Update Status for Admin & Kasir; Delete guarded below)
    Route::get('admin/messages', [PengendaliPesanKontak::class, 'index'])->name('messages.index');
    Route::get('admin/messages/{message}', [PengendaliPesanKontak::class, 'show'])->name('messages.show');
    Route::patch('admin/messages/{id}/status', [PengendaliPesanKontak::class, 'updateStatus'])->name('messages.update-status');

    Route::get('admin/settings', [PengendaliPengaturanAdmin::class, 'index'])->name('settings.index');
    Route::post('admin/settings/profile', [PengendaliPengaturanAdmin::class, 'updateProfile'])->name('settings.profile.update');
    Route::post('admin/settings/password', [PengendaliPengaturanAdmin::class, 'updatePassword'])->name('settings.password.update');

    Route::get('admin/pos', [PengendaliKasirPenjualan::class, 'index'])->name('pos.index');
    Route::get('admin/pos/checkout', [PengendaliKasirPenjualan::class, 'checkoutPage'])->name('pos.checkout.page');
    Route::post('admin/pos/checkout', [PengendaliKasirPenjualan::class, 'checkout'])->name('pos.checkout');
    Route::post('admin/pos/products/{id}/add-stock', [PengendaliKasirPenjualan::class, 'addStock'])->name('pos.add-stock');

    // Strictly Admin-Only Management Routes
    Route::middleware('blockKasir')->group(function () {
        Route::get('admin/all-sales/report', [PengendaliLaporan::class, 'salesReport'])->name('all-sales.report');
        Route::get('admin/all-sales/export', [PengendaliEkspor::class, 'exportAllSales'])->name('export.all-sales');

        Route::get('admin/custom-products', [PengendaliProduk::class, 'customIndex'])->name('products.custom');
        Route::get('admin/products/export', [PengendaliProduk::class, 'exportProducts'])->name('export.products');
        Route::post('admin/products/bulk-delete', [PengendaliProduk::class, 'bulkDelete'])->name('products.bulk-delete');
        Route::delete('admin/products/{product}', [PengendaliProduk::class, 'destroy'])->name('products.destroy');

        Route::put('admin/expired-products/{id}', [PengendaliProdukKadaluarsa::class, 'update'])->name('products.expired.update');
        Route::delete('admin/expired-products/{id}', [PengendaliProdukKadaluarsa::class, 'destroy'])->name('products.expired.destroy');
        Route::post('admin/expired-products/bulk-delete', [PengendaliProdukKadaluarsa::class, 'bulkDelete'])->name('products.expired.bulk-delete');

        Route::post('admin/discounts/bulk-delete', [PengendaliDiskon::class, 'bulkDelete'])->name('discounts.bulk-delete');
        Route::post('admin/discounts/{discount}/toggle', [PengendaliDiskon::class, 'toggleStatus'])->name('discounts.toggle');
        Route::resource('admin/discounts', PengendaliDiskon::class)->names('discounts')->except(['create', 'edit', 'show']);

        Route::post('admin/categories/bulk-delete', [PengendaliKategori::class, 'bulkDelete'])->name('categories.bulk-delete');
        Route::resource('admin/categories', PengendaliKategori::class)->names('categories');

        Route::post('admin/cassiers/bulk-delete', [PengendaliKasir::class, 'bulkDelete'])->name('cassiers.bulk-delete');
        Route::resource('admin/cassiers', PengendaliKasir::class)->names('cassiers')->except(['create', 'edit', 'show']);

        Route::get('admin/customers/export', [PengendaliPelanggan::class, 'exportCustomers'])->name('export.customers');
        Route::post('admin/customers/bulk-delete', [PengendaliPelanggan::class, 'bulkDelete'])->name('customers.bulk-delete');
        Route::resource('admin/customers', PengendaliPelanggan::class)->names('customers')->except(['create', 'edit', 'show']);

        Route::post('admin/messages/bulk-delete', [PengendaliPesanKontak::class, 'bulkDelete'])->name('messages.bulk-delete');
        Route::delete('admin/messages/{message}', [PengendaliPesanKontak::class, 'destroy'])->name('messages.destroy');

        Route::post('admin/banners/bulk-delete', [PengendaliSpanduk::class, 'bulkDelete'])->name('banners.bulk-delete');
        Route::post('admin/banners/{banner}/toggle', [PengendaliSpanduk::class, 'toggleStatus'])->name('banners.toggle');
        Route::resource('admin/banners', PengendaliSpanduk::class)->names('banners')->except(['create', 'edit', 'show']);

        Route::get('admin/store-info/features', [PengendaliInformasiToko::class, 'features'])->name('admin.store-info.features');
        Route::post('admin/store-info/features', [PengendaliInformasiToko::class, 'updateFeatures'])->name('admin.store-info.features.update');
        Route::get('admin/store-info/about-story', [PengendaliInformasiToko::class, 'aboutStory'])->name('admin.store-info.about-story');
        Route::post('admin/store-info/about-story', [PengendaliInformasiToko::class, 'updateAboutStory'])->name('admin.store-info.about-story.update');
        Route::get('admin/store-info/about-team', [PengendaliInformasiToko::class, 'aboutTeam'])->name('admin.store-info.about-team');
        Route::post('admin/store-info/about-team', [PengendaliInformasiToko::class, 'updateAboutTeam'])->name('admin.store-info.about-team.update');

        Route::post('admin/settings/store', [PengendaliPengaturanAdmin::class, 'updateStoreInfo'])->name('settings.store.update');

        Route::post('admin/orders/bulk-delete', [PengendaliPesanan::class, 'bulkDelete'])->name('orders.bulk-delete');
        Route::delete('admin/orders/{order}', [PengendaliPesanan::class, 'destroy'])->name('orders.destroy');
    });
});
