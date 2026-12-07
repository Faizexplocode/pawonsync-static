# Panduan Demo Kelompok 9

Lima orang, satu use case masing-masing, 5 menit per orang di slot 16.30–17.00. Sisa 5 menit untuk cadangan.

Pola tiap orang: 1 menit jelaskan diagram, 3 menit telusuri kode panah demi panah, 1 menit jalankan aplikasinya termasuk satu kasus gagal.

## Urutan presentasi

```mermaid
flowchart LR
    A["1. Faiz<br/>BUC-2 Buat pesanan<br/>(buyer)"] --> B["2. Dzakan<br/>SUC-1 Dashboard<br/>(seller)"]
    B --> C["3. Akbar<br/>SUC-5 Packaging<br/>(seller)"]
    C --> D["4. Fabian<br/>KUC-2 Departure Gate<br/>(kurir)"]
    D --> E["5. Iqbal<br/>BUC-5 Konfirmasi tiba<br/>(buyer)"]
```

| Urutan | Nama | Use case | Halaman CDR | Login sebagai |
| --- | --- | --- | --- | --- |
| 1 | Faiz | BUC-2 Membuat Pesanan Katering Baru | 19 | buyer |
| 2 | Dzakan | SUC-1 Melihat Dashboard Analytics | 31 | seller |
| 3 | Akbar | SUC-5 Memeriksa Packaging Checklist | 39 | seller |
| 4 | Fabian | KUC-2 Melakukan Departure Gate | 49 | kurir |
| 5 | Iqbal | BUC-5 Mengonfirmasi Pesanan Tiba | 25 | buyer |

## Setup laptop

```bash
git clone https://github.com/Faizexplocode/pawonsync-static.git
cd pawonsync-static
git checkout feat/controller-sesuai-sequence
composer install
npm install
cp .env.example .env
php artisan key:generate
npm run build
php artisan serve
```

Minta isi koneksi database untuk `.env` ke Faiz lewat chat pribadi. Repo ini publik, jadi jangan pernah commit `.env`.

**Jangan jalankan `php artisan migrate --seed` atau `migrate:fresh` ke database bersama.** Perintah itu menimpa data pesanan yang sudah ada.

## Data demo

Sebelum tiap latihan dan sebelum demo, satu orang menjalankan perintah ini. Ia hanya menambah pesanan baru, tidak menghapus apa pun.

```bash
php artisan db:seed --class=DemoSeeder
```

| Pesanan yang muncul | Dipakai untuk | Kondisi awal |
| --- | --- | --- |
| Demo Packaging | SUC-5 | Diproses, 30 dari 50 box |
| Demo Departure | KUC-2 | Siap kirim, kurir sudah ditugaskan |
| Demo Tiba | BUC-5 | Kurir sudah tiba, menunggu konfirmasi |

Akun: `buyer@pawonsync.test`, `seller@pawonsync.test`, `kurir@pawonsync.test`, semua dengan password `password`. Satu browser hanya bisa satu akun, jadi logout dulu atau pakai jendela private untuk ganti peran.

## Alur per orang

Nomor di kolom kiri mengikuti nomor panah di sequence diagram. Semua controller ada di `app/Http/Controllers/`, dan route ada di `routes/web.php`.

### 1. Faiz: BUC-2 Membuat Pesanan

Folder `Buyer/`. Route baris 37–41.

| Panah di diagram | File:baris |
| --- | --- |
| 1.1.1 ambilDataMenu | `MenuController.php:19` |
| 2.1.1 validasiInputPesanan | `InputPesananController.php:20` |
| 2.1.1.1 cekKapasitasHarian | `KapasitasController.php:20` |
| 2.1.1.1.1 periksaKapasitas | `KapasitasController.php:36` |
| 2.2.1 buatPesanan | `BuatPesananController.php:22` |
| 2.2.1.1 simpanPesanan | `BuatPesananController.php:40` |
| 2.3 halaman pembayaran (B7) | `PembayaranController.php:24` |
| 3.1.1 prosesPembayaran | `PembayaranController.php:41` |
| 3.1.1.1 simpanPembayaran | `PembayaranController.php:87` |
| 3.1.1.2 perbaruiStatusPesanan | `PembayaranController.php:100` |
| 3.2 konfirmasi pesanan (B8) | `PembayaranController.php:67` |

- **Jalankan:** Katalog, pilih menu, isi 50 porsi, keranjang, checkout, bayar, halaman konfirmasi.
- **Kasus gagal:** checkout dengan 250 porsi. Muncul pesan kapasitas dapur tidak cukup.
- **Kalau ditanya:** panah 1.1.1.1 di diagram menuju buatPesananController, padahal maksudnya mengambil data menu. Di kode, data menu diambil dari isi keranjang.

### 2. Dzakan: SUC-1 Dashboard Analytics

Folder `Seller/`. Route baris 65–66.

| Panah di diagram | File:baris |
| --- | --- |
| 1.1.1 muatDashboardAnalytics | `DashboardController.php:26` |
| 1.1.1.1 verifikasiSesiSeller | `DashboardController.php:50` |
| 1.1.1.2 ambilRingkasanPesanan | `DashboardController.php:64` |
| 1.1.1.3 ambilStatistikPenjualan | `DashboardController.php:84` |
| 1.1.1.4 ambilAntrianHariIni | `DashboardController.php:134` |
| 1.1.1.5 renderDashboard | `DashboardController.php:35` |
| 2.1.1 ambilOrderStream | `OrderStreamController.php:21` |
| 2.1.1.1 ambilDaftarOrderStream | `OrderStreamController.php:39` |

- **Jalankan:** login seller, tunjukkan angka dan grafik, klik "Lihat semua", pindah tab Diproses dan Siap.
- **Kalau ditanya:** StatistikPenjualan bukan tabel, angkanya dihitung dari pesanan dan ulasan. "Antrian hari ini" menampilkan 4 pesanan aktif terdekat, bukan hanya yang bertanggal hari ini.

### 3. Akbar: SUC-5 Packaging Checklist

File `Seller/PackagingController.php`. Route baris 69 dan 76–77.

| Panah di diagram | File:baris |
| --- | --- |
| 1.1 getDetailPesanan | `PackagingController.php:26` |
| 2.1.1 getPackagingData | `PackagingController.php:46` |
| 4.1 simpanChecklist | `PackagingController.php:64` |
| 4.1.1 getTotalItem | `PackagingController.php:106` |
| 4.2 save | `PackagingController.php:84` |
| 4.3 validasi gagal | `PackagingController.php:114` |

- **Jalankan:** Pesanan, tab Diproses, Demo Packaging, tombol Packaging.
- **Kasus gagal:** centang "Packing selesai" saat masih 30 box, lalu simpan. Muncul "Box belum lengkap".
- **Kasus berhasil:** tekan "Semua 50 kotak sudah dikemas", centang, simpan. Pesanan jadi siap kirim.
- **Kalau ditanya:** menyimpan tanpa centang tetap diterima sebagai progres. Diagram tidak menggambarkan kasus ini.

### 4. Fabian: KUC-2 Departure Gate

File `Kurir/DepartureGateController.php`. Route baris 102–103.

| Panah di diagram | File:baris |
| --- | --- |
| 1 buka halaman | `DepartureGateController.php:25` |
| 2.1 permintaan mulai pengiriman | `DepartureGateController.php:44` |
| 2.1.1 validasiKesiapan | `DepartureGateController.php:72` |
| 2.1.2 mulaiPengiriman | `DepartureGateController.php:93` |
| 2.1.3 kirimNotifikasiKeberangkatan | `DepartureGateController.php:108` |
| 2.1.4 aktifkanLiveTracking | `DepartureGateController.php:121` |

- **Jalankan:** login kurir, tab Tugas, Demo Departure, tombol Berangkat, izinkan lokasi, lalu tekan "Berangkat sekarang".
- **Kasus gagal:** tunjukkan di kode baris 72. Checklist belum lengkap atau pengiriman sudah tiba akan ditolak.
- **Kalau ditanya:** diagram menggambar route memanggil empat method. Di Laravel satu route memanggil satu method, jadi baris 44 memanggil keempatnya berurutan. Lokasi awal hanya tersimpan kalau browser memberi izin GPS. Dua centang di layar (instruksi dibaca, kendaraan aman) masih tampilan tetap.

### 5. Iqbal: BUC-5 Konfirmasi Pesanan Tiba

File `Buyer/KonfirmasiPengirimanController.php`. Route baris 49–50.

| Panah di diagram | File:baris |
| --- | --- |
| 3 TampilkanBuktiPengiriman | `KonfirmasiPengirimanController.php:24` |
| 4–7 cek order, 404 kalau belum delivered | `KonfirmasiPengirimanController.php:64` |
| 18 KonfirmasiKedatanganPesanan | `KonfirmasiPengirimanController.php:41` |

- **Jalankan:** login buyer, Pesanan, Demo Tiba, "Konfirmasi Penerimaan", lalu "Konfirmasi Diterima".
- **Kasus gagal:** buka pesanan Demo Departure, tambahkan `/pengiriman` di ujung URL. Hasilnya 404 karena kurir belum tiba, baik sebelum maupun sesudah giliran Fabian.
- **Kalau ditanya:** BuktiPengiriman dan FotoBuktiPengiriman disimpan di satu tabel. Jumlah box diambil dari pesanan. Foto di data demo adalah gambar contoh, bukan foto serah terima asli. Daftar "Periksa kondisi pesanan" masih tampilan tetap.

## Pertanyaan yang mungkin muncul

**Kenapa controller memanggil controller lain (BUC-2)?** Supaya sama dengan sequence diagram. Di proyek Laravel pada umumnya, bagian itu ditaruh di service class.

**Kenapa nama method pakai bahasa campur?** Nama method mengikuti pesan yang tertulis di diagram masing-masing.

**Kenapa controller lain masih gabungan (BuyerController, SellerController, KurirController)?** Yang sudah dipisah sesuai diagram baru lima use case demo. Sisanya belum.

**Di mana keamanannya?** Route dikunci per peran dengan middleware `role`. Controller yang membuka data milik seseorang juga mengecek kepemilikannya, dan menolak dengan 403.

**Bagaimana membuktikan kodenya jalan?** Jalankan `php artisan test`. Test memakai database sementara, jadi data asli tidak tersentuh.
