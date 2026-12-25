<?php

use App\Http\Controllers\Buyer\BuyerDeliveryConfirmationController;
use App\Http\Controllers\Buyer\BuyerDeliveryTrackingController;
use App\Http\Controllers\Buyer\BuyerOrderProgressController;
use App\Http\Controllers\Buyer\BuyerOrderReviewController;
use App\Http\Controllers\Buyer\DashboardBuyerController;
use App\Http\Controllers\Buyer\InputPesananController;
use App\Http\Controllers\Buyer\KatalogMenuController;
use App\Http\Controllers\Buyer\MenuController as BuyerMenuController;
use App\Http\Controllers\Buyer\PembayaranController;
use App\Http\Controllers\BuyerController;
use App\Http\Controllers\Kurir\BuktiSerahTerimaController;
use App\Http\Controllers\Kurir\DepartureGateController;
use App\Http\Controllers\Kurir\LiveLocationController;
use App\Http\Controllers\Kurir\TugasPengirimanController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\Seller\DashboardController;
use App\Http\Controllers\Seller\DeliveryController;
use App\Http\Controllers\Seller\KalkulasiController;
use App\Http\Controllers\Seller\MenuController as SellerMenuController;
use App\Http\Controllers\Seller\OrderStreamController;
use App\Http\Controllers\Seller\PackagingController;
use App\Http\Controllers\Seller\ProductionController;
use App\Http\Controllers\Seller\ScheduleController;
use App\Http\Controllers\SellerController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('auth.splash'))->name('splash');

Route::get('/screens', fn () => view('screens'))->name('screens');

// BUC-0, SUC-0, KUC-0: Melakukan Login
Route::get('/login/{role}', [LoginController::class, 'displayLoginScreen'])->name('login');
Route::post('/login/{role}', [LoginController::class, 'submitLogin'])->name('login.store');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

Route::middleware('role:buyer')->prefix('buyer')->name('buyer.')->group(function () {
    // BUC-0: Muat Dashboard Buyer
    Route::get('/', [DashboardBuyerController::class, 'muatDashboardBuyer'])->name('beranda');

    // BUC-1: Eksplorasi & Memilih Menu Katering
    Route::get('/katalog', [KatalogMenuController::class, 'cariDanFilterMenu'])->name('katalog');
    Route::get('/filter', [KatalogMenuController::class, 'tampilkanFilter'])->name('filter');
    Route::get('/menu/{menu}', [KatalogMenuController::class, 'ambilDetailMenu'])->name('menu');
    Route::post('/keranjang', [BuyerController::class, 'pilihPaketDanOpsiTambahan'])->name('keranjang.tambah');
    Route::get('/keranjang', [BuyerController::class, 'keranjang'])->name('keranjang');
    Route::patch('/keranjang', [BuyerController::class, 'updateKeranjang'])->name('keranjang.update');
    Route::delete('/keranjang', [BuyerController::class, 'hapusKeranjang'])->name('keranjang.hapus');

    // BUC-2: Membuat Pesanan Katering Baru
    Route::get('/checkout', [BuyerMenuController::class, 'ambilDataMenu'])->name('checkout');
    Route::post('/checkout', [InputPesananController::class, 'validasiInputPesanan'])->name('checkout.store');
    Route::get('/pembayaran/{pesanan}', [PembayaranController::class, 'muatPembayaran'])->name('pembayaran');
    Route::post('/pembayaran/{pesanan}', [PembayaranController::class, 'prosesPembayaranAwal'])->name('pembayaran.bayar');
    Route::get('/konfirmasi/{pesanan}', [PembayaranController::class, 'tampilkanKonfirmasi'])->name('konfirmasi');

    Route::get('/pesanan', [BuyerController::class, 'pesanan'])->name('pesanan');

    // BUC-3: Memantau Progress Dapur Real Time
    Route::get('/orders/{order}/progress', [BuyerOrderProgressController::class, 'showKitchenProgress'])->name('pesanan.detail');
    Route::get('/orders/{order}/progress/photos', [BuyerOrderProgressController::class, 'showProgressPhotos'])->name('pesanan.foto');

    // BUC-4: Memantau Live Tracking & Departure Gate Kurir
    Route::get('/orders/{order}/tracking', [BuyerDeliveryTrackingController::class, 'showCourierTracking'])->name('tracking');
    Route::get('/orders/{order}/tracking/location', [BuyerDeliveryTrackingController::class, 'getCourierLocationEta'])->name('tracking.lokasi');

    // BUC-5: Mengonfirmasi Pesanan Tiba di Venue
    Route::get('/orders/{order}/delivery', [BuyerDeliveryConfirmationController::class, 'showDeliveryProof'])->name('tiba');
    Route::post('/orders/{order}/confirm', [BuyerDeliveryConfirmationController::class, 'confirmOrderArrival'])->name('tiba.konfirmasi');

    // BUC-6: Memberi Rating & Ulasan Performa
    Route::get('/orders/{order}/review', [BuyerOrderReviewController::class, 'showReviewForm'])->name('ulasan');
    Route::post('/orders/{order}/review', [BuyerOrderReviewController::class, 'storeOrderReview'])->name('ulasan.store');

    Route::get('/notifikasi', [BuyerController::class, 'notifikasi'])->name('notifikasi');
    Route::post('/notifikasi/dibaca', [BuyerController::class, 'tandaiNotifikasi'])->name('notifikasi.dibaca');

    Route::get('/profil', [BuyerController::class, 'profil'])->name('profil');
    Route::patch('/profil', [BuyerController::class, 'updateProfil'])->name('profil.update');
});

Route::middleware('role:seller')->prefix('seller')->name('seller.')->group(function () {
    // SUC-0 dan SUC-1: Dashboard Analytics & Order Stream
    Route::redirect('/', '/seller/dashboard');
    Route::get('/dashboard', [DashboardController::class, 'muatDashboardAnalytics'])->name('dashboard');
    Route::get('/order-stream', [OrderStreamController::class, 'ambilOrderStream'])->name('pesanan');
    Route::get('/pesanan/{pesanan}', [OrderStreamController::class, 'ambilDetailPesanan'])->name('pesanan.detail');
    Route::post('/pesanan/{pesanan}/konfirmasi', [OrderStreamController::class, 'konfirmasiPesanan'])->name('pesanan.konfirmasi');
    Route::post('/pesanan/{pesanan}/tolak', [OrderStreamController::class, 'tolakPesanan'])->name('pesanan.tolak');

    // SUC-2: Mengelola Katalog Menu & Dummy Plate
    Route::get('/katalog-menu', [SellerMenuController::class, 'kelolaKatalogMenu'])->name('katalog');
    Route::get('/katalog/menu/{menu?}', [SellerMenuController::class, 'tampilkanFormMenu'])->name('menu');
    Route::post('/katalog/simpan/{menu?}', [SellerMenuController::class, 'simpanMenuLengkap'])->name('menu.store');
    Route::delete('/katalog/menu/{menu}', [SellerMenuController::class, 'hapusMenu'])->name('menu.hapus');

    // SUC-3: Kalkulasi Kebutuhan Bahan Baku
    Route::get('/kalkulasi-bahan', [KalkulasiController::class, 'muatHalamanKalkulasi'])->name('kalkulasi');
    Route::post('/kalkulasi/hitung', [KalkulasiController::class, 'prosesKalkulasiBahan'])->name('kalkulasi.hitung');
    Route::post('/kalkulasi/simpan', [KalkulasiController::class, 'simpanHasilKalkulasi'])->name('kalkulasi.simpan');

    // SUC-4: Memperbarui Milestone Dapur
    Route::get('/pesanan/{pesanan}/milestone', [ProductionController::class, 'getProductionProgress'])->name('milestone');
    Route::post('/pesanan/{pesanan}/milestone', [ProductionController::class, 'updateMilestone'])->name('milestone.store');

    // SUC-5: Memeriksa Packaging Checklist
    Route::get('/pesanan/{pesanan}/packaging', [PackagingController::class, 'showChecklist'])->name('packaging');
    Route::post('/pesanan/{pesanan}/packaging', [PackagingController::class, 'savePackaging'])->name('packaging.store');

    // SUC-6: Menugaskan Kurir
    Route::get('/pesanan/{pesanan}/kurir', [DeliveryController::class, 'showAssignment'])->name('kurir');
    Route::post('/pesanan/{pesanan}/kurir', [DeliveryController::class, 'assignCourier'])->name('kurir.tugaskan');

    // SUC-7: Kalender & Jadwal Dapur
    Route::get('/kalender', [ScheduleController::class, 'getCalendar'])->name('kalender');

    Route::get('/keuangan', [SellerController::class, 'keuangan'])->name('keuangan');
    Route::get('/promosi', [SellerController::class, 'promosi'])->name('promosi');
    Route::get('/pengaturan', [SellerController::class, 'pengaturan'])->name('pengaturan');
    Route::patch('/pengaturan', [SellerController::class, 'updatePengaturan'])->name('pengaturan.update');
    Route::get('/retur', [SellerController::class, 'retur'])->name('retur');
});

Route::middleware('role:kurir')->prefix('kurir')->name('kurir.')->group(function () {
    // KUC-0: Muat Dashboard Kurir
    Route::get('/', [TugasPengirimanController::class, 'muatDashboardKurir'])->name('beranda');

    // KUC-1: Melihat Daftar & Detail Tugas Pengiriman
    Route::get('/tugas', [TugasPengirimanController::class, 'daftarTugas'])->name('tugas');
    Route::get('/tugas/{pengiriman}', [TugasPengirimanController::class, 'detailTugas'])->name('tugas.detail');

    // KUC-2: Mengaktifkan Departure Gate
    Route::get('/departure/{pengiriman}', [DepartureGateController::class, 'bukaHalamanDepartureGate'])->name('departure');
    Route::post('/departure/{pengiriman}', [DepartureGateController::class, 'mulaiPengirimanDariGate'])->name('departure.mulai');

    // KUC-3: Memperbarui Lokasi & Status Perjalanan
    Route::get('/live/{pengiriman}', [LiveLocationController::class, 'tampilkanLiveLocation'])->name('live');
    Route::post('/live/{pengiriman}', [LiveLocationController::class, 'kirimLokasi'])->name('live.lokasi');

    // KUC-4: Mengunggah Bukti Serah Terima
    Route::get('/bukti/{pengiriman}', [BuktiSerahTerimaController::class, 'tampilkanFormUpload'])->name('bukti');
    Route::post('/bukti/{pengiriman}', [BuktiSerahTerimaController::class, 'unggahBukti'])->name('bukti.store');
});
