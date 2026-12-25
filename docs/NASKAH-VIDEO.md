# Naskah Video Revisi PawonSync (Kelompok 9)

Target durasi 8–10 menit. Rekam layar penuh 1080p dengan dua jendela: VS Code di kiri dan browser di kanan. Pakai mikrofon headset, jangan mikrofon laptop.

## Persiapan sebelum merekam

1. `git checkout feat/controller-sesuai-sequence && git pull`
2. `php artisan migrate`, lalu `php artisan db:seed --class=DemoSeeder` supaya data demo segar
3. `npm run build && php artisan serve`
4. Buka tiga jendela browser: biasa untuk buyer, private untuk seller, dan profil lain untuk kurir. Password semua akun `password`.
5. Di VS Code, buka `docs/KONSISTENSI-DIAGRAM.md` dan `docs/SEQUENCE-REVISI.md` untuk diagram yang akan ditunjuk.
6. Perbesar font VS Code (Cmd + beberapa kali) supaya kode terbaca di video.

## Struktur video

| Menit | Bagian | Yang tampil di layar |
| --- | --- | --- |
| 0:00–0:40 | Pembuka | Judul, anggota, revisi yang dijawab |
| 0:40–2:00 | Aturan penamaan | `docs/KONSISTENSI-DIAGRAM.md`, tabel padanan |
| 2:00–8:00 | Demo per use case | Diagram, kode, lalu aplikasi |
| 8:00–9:00 | Bukti test | Terminal `php artisan test` |
| 9:00–9:30 | Penutup | Catatan perbaikan diagram |

## Naskah

### 1. Pembuka (0:00–0:40)

> "Assalamu'alaikum. Kami Kelompok 9 dengan aplikasi PawonSync, platform katering untuk buyer, seller, dan kurir. Di video ini kami menunjukkan revisi dari dosen, yaitu menyamakan source code dengan robustness diagram, sequence diagram, dan domain model."

### 2. Aturan penamaan (0:40–2:00)

Buka tabel "Aturan penamaan yang dipakai".

> "Diagram kami awalnya memakai nama yang berbeda untuk hal yang sama, misalnya Order dan Pesanan. Jadi kami menetapkan satu aturan. Nama entity mengikuti domain model, karena domain model adalah sumber kelas. Nama controller dan method mengikuti sequence diagram, supaya setiap panah bisa dicocokkan langsung ke kode. Nama di diagram yang berbeda kami tulis di docblock dalam kurung siku, misalnya Pesanan [Order]."

Buka `app/Support/DeliveryService.php` baris 16 dan tunjukkan docblock entity-nya.

### 3. Demo per use case (2:00–8:00)

Pola tiap use case, kira-kira 1 menit:
1. Tampilkan sequence diagram, tunjuk 2–3 panah utama.
2. Buka file:baris dari `docs/KONSISTENSI-DIAGRAM.md`.
3. Jalankan di browser, termasuk satu kasus alt (gagal).

| Urutan | Use case | Panah yang ditunjuk | Aksi di aplikasi | Kasus alt |
| --- | --- | --- | --- | --- |
| 1 | BUC-2 Buat pesanan | validasiInputPesanan → cekKapasitasHarian → buatPesanan | Katalog → pilih menu → 50 porsi → bayar | 250 porsi: "kapasitas tidak cukup" |
| 2 | SUC-2 Kelola menu | simpanMenuLengkap → simpanDummyPlate → simpanResep | Seller → Katalog Menu → tambah menu + 2 baris resep | Nama kosong: error validasi |
| 3 | SUC-3 Kalkulasi bahan | prosesKalkulasiBahan → ambilTotalPorsiPesanan → ambilStandarResep → cekStokBahanTersedia | Kalkulasi → pilih tanggal besok → Hitung → Simpan | Tanggal tanpa pesanan: "Tidak ada pesanan…" |
| 4 | SUC-4 Milestone | updateMilestone → validateProductionTransition → notifyBuyer | Pesanan → Milestone → Memasak + foto | Lompat tahap: ditolak |
| 5 | SUC-5 Packaging | savePackaging → validatePackaging → saveChecklist → markAsReady | Demo Packaging → centang item → simpan | 30/50 box: "Box belum lengkap" |
| 6 | SUC-6 Tugaskan kurir | assignCourier → isReady → validateCourier → notifyCourier | Pilih kurir tersedia → Tugaskan | Kurir berlabel "Sibuk": CourierUnavailable |
| 7 | KUC-1 / KUC-2 | detailTugas → validasiKesiapan → mulaiPengiriman | Kurir → Tugas → detail (item pesanan) → Berangkat | – |
| 8 | KUC-3 / BUC-4 | rekamLokasi → hitungEta / getCourierLocationEta (loop 1 menit) | Kurir live; buyer Lacak: ETA ikut berubah | – |
| 9 | KUC-4 / BUC-5 | simpanBukti → kirimNotifikasiPesananTiba / confirmOrderArrival | Kurir unggah foto; buyer Konfirmasi Diterima | URL `/delivery` saat belum tiba: 404 |
| 10 | BUC-6 Ulasan | storeOrderReview (rating, ulasan, foto, nama) | Bintang 5, pilihan, foto, sembunyikan nama | Kirim tanpa rating: error |

Kalimat contoh untuk tiap use case:

> "Di sequence diagram SUC-3, KalkulasiController memanggil ambilTotalPorsiPesanan, lalu ambilStandarResep, lalu cekStokBahanTersedia. Di kode, ketiganya ada di KalkulasiController baris 127, 167, dan 178, dengan urutan yang sama. Diagram revisi memakai KomponenResep sebagai nama entitas resep."

Kalau waktu terbatas, pilih lima use case saja (satu per anggota) sesuai `docs/PANDUAN-DEMO.md`. Use case lainnya cukup ditunjukkan lewat tabel pemetaan.

### 4. Bukti test (8:00–9:00)

Jalankan `php artisan test --compact` di terminal.

> "Ada 57 test otomatis dan semuanya lulus. Test KonsistensiDiagramTest dan RevisiDiagramTest khusus memeriksa alur yang mengikuti diagram, misalnya kurir yang sedang bertugas ditolak, dan ulasan menyimpan foto serta pengaturan nama."

### 5. Penutup (9:00–9:30)

> "Diagram revisi memakai nama yang sama dengan kode dan domain model untuk alur yang kami tunjukkan. Login buyer, seller, dan kurir memakai satu alur, sedangkan KUC-1 menjelaskan daftar dan detail tugas. Domain model revisi juga memuat relasi opsi tambahan. Terima kasih."

## Tips merekam

- Rekam per bagian lalu gabungkan. Kalau salah, cukup ulang bagian itu.
- Sebelum merekam, matikan notifikasi Mac (Focus → Do Not Disturb).
- Jangan menampilkan `.env` atau isi koneksi Supabase di layar.
- Kalau peta OSRM lambat, jelaskan saja angka ETA-nya. Rute tidak wajib tampil.
- Ekspor dalam MP4 H.264. Video 10 menit di 1080p biasanya sekitar 200–400 MB.
