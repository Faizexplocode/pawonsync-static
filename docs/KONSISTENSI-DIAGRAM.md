# Konsistensi Diagram dan Kode PawonSync

Dokumen ini menjawab revisi dosen bahwa kode belum konsisten dengan robustness diagram, sequence diagram, dan domain model (revisi 3.3). Lihat [sequence diagram revisi](SEQUENCE-REVISI.md) untuk alur yang diperbarui. Nomor baris adalah penunjuk, sedangkan nama metode menjadi acuan.

## Aturan penamaan yang dipakai

Diagram kelompok memakai nama yang berbeda-beda untuk hal yang sama, misalnya `Order`, `Pesanan`, dan `MenuMakanan`. Supaya kode punya satu acuan, kami memakai tiga aturan:

| Unsur | Acuan | Alasan |
| --- | --- | --- |
| Entity (model, tabel) | **Domain model** | Domain model adalah sumber kelas. Satu konsep hanya punya satu kelas, jadi nama lain dari diagram tidak membuat kelas baru. |
| Control (controller, service, method) | **Sequence diagram** | Dosen mencocokkan panah demi panah, jadi nama method harus sama dengan pesan di diagram. |
| Boundary (halaman) | **Robustness diagram**, ditulis di docblock controller | Nama boundary di diagram tidak seragam (`detail_pesanan19`, `HalamanFormMenu`), jadi file blade tidak diganti namanya. |

Di setiap docblock, nama dari domain model ditulis lebih dulu. Nama lifeline di diagram ditaruh dalam kurung siku. Contoh: `Pesanan [Order]`, `PackagingChecklist [PackagingBatch]`.

### Tabel padanan nama entity

| Nama di sequence diagram | Kelas di kode (domain model) | Dipakai di |
| --- | --- | --- |
| Order | `Pesanan` | SUC-4 s.d. SUC-7 |
| OrderItem | `ItemPesanan` | SUC-5, SUC-7 |
| Delivery | `Pengiriman` | SUC-6, SUC-7 |
| PackagingBatch | `PackagingChecklist` (ringkasan box dan status selesai) | SUC-5. SUC-6 membaca status `Pesanan` |
| PackagingChecklist (lifeline daftar centang lama) | `ItemChecklist` (centang per item) | SUC-5 |
| ProductionMilestone | `MilestoneDapur` | SUC-4 |
| Kitchen | `KalenderKapasitas` milik `User` berperan seller | SUC-7 |
| Courier | `Kurir` (User dengan role kurir) | SUC-6 |
| MenuMakanan | `MenuKatering` | SUC-2, SUC-3 |
| ResepItem | `KomponenResep` | SUC-2, SUC-3 |
| StatistikPenjualan | dihitung dari `Pesanan` dan `Ulasan`, bukan tabel | SUC-1 |
| NotificationService | `Notifikasi` | SUC-4, SUC-6 |
| FileStorage | `SupabaseStorage` (helper) | SUC-4, BUC-6, KUC-4 |

Diagram revisi SUC-2 sampai SUC-7 memakai nama kelas di kolom kedua.

## Pemetaan per use case

Format kolom: pesan di diagram → `File:baris`. Controller ada di `app/Http/Controllers/`, service di `app/Support/`, route di `routes/web.php`.

### Buyer

**BUC-0 Login** (sumber `Tambahan Sequence/login_HD.png`)
- `LoginController`: `displayLoginScreen` :25, `submitLogin` :39, `verifikasiKredensial` :70, `logout` :56

**BUC-1 Melihat katalog** (sumber `Tambahan Sequence/katalog_HD.png`)
- B2 dan B3 masuk ke `KatalogMenuController`. Filter kategori memakai nama kategori sebagai kata pencarian menu. Urutan Terbaru memakai ID menurun (parameter lama `populer`).
- `Buyer/KatalogMenuController`: `cariDanFilterMenu` :22, `tampilkanFilter` :50, `ambilDetailMenu` :60

**BUC-2 Membuat pesanan** (sumber `Tambahan Sequence/checkout_HD.png`)

| Pesan | Kode |
| --- | --- |
| ambilDataMenu | `Buyer/MenuController.php:19` |
| validasiInputPesanan | `Buyer/InputPesananController.php:20` |
| cekKapasitasHarian / periksaKapasitas | `Buyer/KapasitasController.php:20` / `:36` |
| buatPesanan / simpanPesanan | `Buyer/BuatPesananController.php:22` / `:40` |
| muatPembayaran | `Buyer/PembayaranController.php:24` |
| prosesPembayaranAwal | `Buyer/PembayaranController.php:41` |
| simpanPembayaran / perbaruiStatusPesanan | `Buyer/PembayaranController.php:95` / `:108` |
| kirimNotifikasiPesanan | `Buyer/PembayaranController.php:66` |
| tampilkanKonfirmasi | `Buyer/PembayaranController.php:75` |

**BUC-3 Memantau progres dapur**

| Pesan | Kode |
| --- | --- |
| GET /buyer/orders/{order}/progress → showKitchenProgress | `Buyer/BuyerOrderProgressController.php:23` |
| GET …/progress/photos → showProgressPhotos | `:36` |
| alt 404 (bukan pesanan buyer) | `ambilDataOrder` `:49` |
| loop selama belum selesai | skrip muat ulang tiap 60 detik di `resources/views/buyer/pesanan-detail.blade.php` |

**BUC-4 Melacak kurir**

| Pesan | Kode |
| --- | --- |
| GET …/tracking → showCourierTracking | `Buyer/BuyerDeliveryTrackingController.php:25` |
| GET …/tracking/location → getCourierLocationEta | `:55` (JSON: status, latitude, longitude, eta_menit) |
| loop tiap 1 menit | prop `pantauUrl` di `resources/views/components/peta-rute.blade.php` (`setInterval 60000`) |

**BUC-5 Konfirmasi pesanan tiba**

| Pesan | Kode |
| --- | --- |
| GET …/delivery → showDeliveryProof | `Buyer/BuyerDeliveryConfirmationController.php:27` |
| alt 404 belum delivered | `ambilDataOrder` `:66` |
| POST …/confirm → confirmOrderArrival | `:44`, lalu diarahkan ke "Beri Ulasan" |
| alt komplain → hubungi seller | tautan "Ajukan komplain ke seller" di `buyer/tiba.blade.php` |

**BUC-6 Memberi ulasan**

| Pesan | Kode |
| --- | --- |
| GET …/review → showReviewForm | `Buyer/BuyerOrderReviewController.php:27` |
| POST …/review → storeOrderReview | `:52` |
| simpan rating, ulasan, foto, dan pengaturan nama | kolom `rating`, `komentar`, `pilihan`, `foto_url`, `tampilkan_nama` di tabel `ulasan` |
| alt rating belum lengkap | validasi `rating required` |

### Seller

**SUC-0 Login dan dashboard**
- `LoginController::submitLogin` :39 → `verifikasiKredensial` :70
- Diagram revisi memakai `muatDashboardAnalytics` pada SUC-0 dan SUC-1. Route dashboard memanggil metode ini setelah login.

**SUC-1 Dashboard analytics** (`Seller/DashboardController.php`)
- `muatDashboardAnalytics` :26, `verifikasiSesiSeller` :50, `ambilRingkasanPesanan` :64, `ambilStatistikPenjualan` :84, `ambilAntrianHariIni` :134
- `Seller/OrderStreamController`: `ambilOrderStream` :28, `ambilDaftarOrderStream` :46, `ambilDetailPesanan` :71, `konfirmasiPesanan` :88, `tolakPesanan` :107

**SUC-2 Kelola katalog menu** (`Seller/MenuController.php`)
- GET /seller/katalog-menu → `kelolaKatalogMenu` :26
- POST /seller/katalog/simpan → `simpanMenuLengkap` :61 → `validasiInputData` :108 → `simpanMenu` :139 → `simpanDummyPlate` :177 → `simpanResep` :194
- Entity: `MenuKatering [MenuMakanan]`, `PaketMenu`, `DummyPlate`, `KomponenResep [ResepItem]`, `BahanBaku`

**SUC-3 Kalkulasi bahan** (`Seller/KalkulasiController.php`)
- `muatHalamanKalkulasi` :30
- `prosesKalkulasiBahan(tanggalPesanan)` :38 → `ambilTotalPorsiPesanan` :127 → `ambilStandarResep` :167 → `cekStokBahanTersedia` :178
- alt "Tidak ada pesanan untuk tanggal tersebut" di :38
- Robustness "Simpan Hasil": `simpanHasilKalkulasi` :60 menyimpan `KalkulasiBahan` dan `DetailKalkulasi`

**SUC-4 Update milestone produksi**
- `Seller/ProductionController`: `getProductionProgress` :26, `updateMilestone` :41
- `ProductionService`: `validateProductionTransition` :67, `createMilestone` :100, `updateProductionStatus` :111, `notifyBuyer` :127

**SUC-5 Packaging checklist**
- `Seller/PackagingController`: `showChecklist` :25, `savePackaging` :43
- `PackagingService`: `getPackagingData` :27, `updatePackaging` :54, `getRequiredQuantities` :73, `validatePackaging` :83, `saveChecklist` :111, `updateBoxCount` :124, `markAsReady` :135

**SUC-6 Menugaskan kurir**
- `Seller/DeliveryController`: `showAssignment` :25, `assignCourier` :43
- `DeliveryService`: `getAssignmentData` :28, `isReady` :60 (alt PackagingNotReady), `validateCourier` :84 (alt CourierUnavailable: kurir tidak ada **atau sedang bertugas di tanggal yang sama**), `createAssignment` :114, `notifyCourier` :126

**SUC-7 Kalender kapasitas**
- `Seller/ScheduleController`: `getCalendar(month, year)` :23, `getDailySchedule(date)` :43
- `ScheduleService`: `getKitchenSchedule` :23, `getDailyDetails` :61, `calculateDailyProductionLoad` :108, `calculateRemainingCapacity` :119

### Kurir

**KUC-0 Login** memakai alur BUC-0. Akun harus berperan kurir dan `User::homeRoute()` mengarahkan ke `kurir.beranda`.

**KUC-1 Daftar dan detail tugas** (`Kurir/TugasPengirimanController.php`)
- `muatDashboardKurir` :24, `daftarTugas` :45, `detailTugas($id)` :72
- Detail menampilkan pengiriman, pesanan, **item pesanan, dan packaging checklist**, sesuai pesan balasan di diagram

**KUC-2 Departure gate** (`Kurir/DepartureGateController.php`)
- `bukaHalamanDepartureGate` :25, `mulaiPengirimanDariGate` :44
- Langkah di dalamnya: `validasiKesiapan` :72, `mulaiPengiriman` :93, `kirimNotifikasiKeberangkatan` :108, `aktifkanLiveTracking` :121

**KUC-3 Live location dan ETA** (`Kurir/LiveLocationController.php`)
- `tampilkanLiveLocation` :26, `kirimLokasi` :40 → `rekamLokasi` :68 → `hitungEta` :82
- ETA dikurangi waktu sejak lokasi terakhir, lalu disimpan ke `Pengiriman.eta_menit`. Buyer membaca angka ini di BUC-4.

**KUC-4 Bukti serah terima** (`Kurir/BuktiSerahTerimaController.php`)
- `tampilkanFormUpload` :29, `unggahBukti` :43 → `validasiFoto` :74 → `simpanBukti` :87 → `kirimNotifikasiPesananTiba` :103

## Domain model → tabel

Domain model revisi 3.3 memetakan 25 kelas konsep ke kode.
- `User`, `Buyer`, `Seller`, dan `Kurir` disimpan di satu tabel `users` (model `User`), dibedakan dengan kolom `role`.
- 21 kelas lainnya masing-masing punya model Eloquent di `app/Models` dan tabel sendiri.

Kelas yang ditambahkan saat revisi: `BahanBaku`, `KomponenResep`, `KalkulasiBahan`, `DetailKalkulasi`, dan `ItemChecklist`.

Revisi 3.3 menambahkan `OpsiTambahan` dan `ItemOpsiTambahan` pada diagram domain. `MenuKatering` punya banyak opsi. `ItemOpsiTambahan` menghubungkan satu item pesanan dan satu opsi, dengan kunci gabungan `item_pesanan_id` dan `opsi_tambahan_id`. Statistik penjualan adalah hasil perhitungan dari pesanan dan ulasan.

Relasi opsi tambahan pada domain model revisi:

```mermaid
classDiagram
    MenuKatering "1" --> "0..*" OpsiTambahan
    ItemPesanan "1" --> "0..*" ItemOpsiTambahan
    OpsiTambahan "1" --> "0..*" ItemOpsiTambahan
    class OpsiTambahan {
        id
        menu_id
        nama
        harga
    }
    class ItemOpsiTambahan {
        item_pesanan_id
        opsi_tambahan_id
    }
```

## Daftar perubahan revisi

| Revisi | Use case |
| --- | --- |
| Controller dan method diganti namanya sesuai pesan di sequence diagram | semua |
| URL mengikuti diagram (`/buyer/orders/{order}/progress`, `/seller/katalog-menu`, `/seller/kalkulasi/hitung`, dan lainnya) | BUC-3 s.d. 6, SUC-2, SUC-3 |
| Tabel resep, bahan baku, kalkulasi, dan item checklist ditambahkan | SUC-2, SUC-3, SUC-5 |
| Halaman progres dimuat ulang otomatis selama pesanan belum selesai | BUC-3 |
| Posisi kurir dan ETA di halaman buyer diperbarui tiap 1 menit | BUC-4 |
| Setelah konfirmasi tiba, buyer diarahkan ke "Beri Ulasan" | BUC-5 |
| Ulasan menyimpan pilihan, foto, dan pengaturan nama | BUC-6 |
| ETA disimpan ulang setiap kali kurir mengirim lokasi | KUC-3 |
| Detail tugas menampilkan item pesanan dan status packaging | KUC-1 |
| Kurir yang bertugas di tanggal yang sama ditolak (CourierUnavailable) | SUC-6 |
| Kalkulasi dipecah menjadi `ambilStandarResep` dan `cekStokBahanTersedia` | SUC-3 |
| Data demo resep dan stok bahan (`ResepSeeder`) | SUC-2, SUC-3 |
| Docblock entity memakai nama domain model, dengan nama lifeline dalam kurung siku | semua |

## Acuan penyerahan diagram

Pakai [sequence diagram revisi](SEQUENCE-REVISI.md) untuk BUC-0, BUC-1, BUC-2, SUC-0, SUC-2 sampai SUC-7, KUC-0, dan KUC-1. Pada arsip lama, `KUC0.jpg` berisi daftar dan detail tugas, yang dipetakan ke KUC-1. Pakai [domain model v3.3](domain-model-v3.3.json) untuk melihat relasi opsi tambahan.

## Setup setelah menarik perubahan ini

```bash
php artisan migrate                       # 2 migration baru: tabel resep/kalkulasi/checklist dan kolom ulasan
php artisan db:seed --class=DemoSeeder    # pesanan demo (juga menjalankan ResepSeeder)
```

Jangan jalankan `migrate:fresh` atau `migrate --seed` ke database bersama di Supabase.
