# Rencana Kontribusi & Backlog Perbaikan PawonSync

Dokumen kerja **Kelompok 9 — PPPL Kelas B**.
Diperbarui: **1 Desember 2026** · Basis commit: `c15b288` (`main`, working tree bersih).

Dokumen ini dipakai untuk dua hal:

1. **Tugas hari ini** — setiap anggota mengerjakan **minimal 1 use case** dan meninggalkan commit di jam **16:00–18:30**.
2. **Backlog perbaikan** — daftar temuan dari audit kode, dipetakan ke use case dan PIC, supaya sisa pekerjaan bisa dibagi adil setelah hari ini.

---

## 1. Status yang sudah diverifikasi

| Item | Status | Bukti |
| --- | --- | --- |
| Test suite | **Lulus** — 29 test, 181 assertion | `php artisan test --compact` |
| Database Supabase | Sudah migrate + seed | 8 user, 6 menu, 4 pesanan, 3 pengiriman |
| RLS | Aktif di semua tabel `public` | migrasi `2026_11_24_082921_...` |
| Supabase Storage | **Belum siap** | upload balas `Bucket not found`; `SUPABASE_SERVICE_ROLE_KEY` masih `sb_publishable_...` |
| Working tree | Bersih | `git status --short` kosong |

> Catatan storage: `SUPABASE_SERVICE_ROLE_KEY` harus **service_role secret** (Project Settings → API → `service_role`), bukan publishable/anon key. Bucket `pawonsync` harus dibuat dan diset **public** agar `<img src>` bisa memuat foto.

---

## 2. Peta use case (acuan pembagian)

| Anggota | Fokus | Use Case |
| --- | --- | --- |
| **Faiz** | Buyer — Order | BUC-0 Login, BUC-1 Eksplorasi Menu, BUC-2 Membuat Pesanan, BUC-7 Notifikasi |
| **Iqbal** | Buyer — Monitoring | BUC-3 Progress Dapur, BUC-4 Live Tracking, BUC-5 Konfirmasi Tiba, BUC-6 Rating & Ulasan |
| **Dzakan** | Seller — Production | SUC-0 Login, SUC-1 Dashboard Analytics, SUC-2 Katalog & Dummy Plate, SUC-3 Kalkulasi Bahan Baku |
| **Akbar** | Seller — Fulfillment | SUC-4 Milestone Dapur, SUC-5 Packaging Checklist, SUC-6 Assign Kurir, SUC-7 Kalender & Jadwal |
| **Fabian** | Kurir — Delivery | KUC-0 Login, KUC-1 Detail Tugas, KUC-2 Departure Gate, KUC-3 Live Tracking, KUC-4 Bukti Serah Terima |

Pemilik file awal (controller, model, view, migrasi) tetap mengacu ke [`pembagian/PEMBAGIAN.md`](../pembagian/PEMBAGIAN.md).

**Aturan main saat perbaikan:** PIC = pemilik use case. Kalau perbaikan menyentuh controller milik orang lain, PIC use case yang mengedit, dan pemilik file asli wajib jadi reviewer. Dalam satu sprint, **satu file hanya diedit satu orang** supaya tidak konflik.

---

## 3. Target hari ini (16:00–18:30)

Karena kuliah hari ini tugas mandiri, setiap anggota cukup mengambil **1 use case** dulu. Semua target di bawah ini **file-nya tidak saling tumpang tindih**, jadi aman dikerjakan bersamaan.

| Anggota | Use case hari ini | Temuan yang diperbaiki | File utama | Tes baru |
| --- | --- | --- | --- | --- |
| **Faiz** | BUC-2 Membuat Pesanan | A3 minimal porsi, A5 race kapasitas | `BuyerController.php` | `tests/Feature/CheckoutGuardTest.php` |
| **Iqbal** | BUC-3 Progress Dapur | A6 step konfirmasi palsu | `app/Support/PawonSync.php` | `tests/Feature/ProgressPesananTest.php` |
| **Dzakan** | SUC-2 Katalog & Dummy Plate | E1 pratinjau 403, D5 error upload 500 | `seller/katalog.blade.php`, `SupabaseStorage.php` | `tests/Feature/KatalogSellerTest.php` |
| **Akbar** | SUC-4 Milestone Dapur | B4 milestone bisa dilompati | `SellerController.php` | `tests/Feature/MilestoneDapurTest.php` |
| **Fabian** | KUC-4 Bukti Serah Terima | C2 bukti sebelum berangkat | `KurirController.php` | `tests/Feature/BuktiSerahTerimaTest.php` |

Kalau selesai lebih awal, ambil item P1 berikutnya dari backlog di bagian 5. Jangan mengedit file yang sedang dipegang anggota lain pada hari yang sama.

### Faiz — BUC-2 Membuat Pesanan

1. `updateKeranjang`: ganti validasi `qty` dari `min:1` menjadi minimal `config('katalog.min_porsi', 30)`, dengan pesan error yang menyebut angkanya.
2. `simpanCheckout`: sebelum membuat pesanan, pastikan **setiap item** `qty >= min_porsi` (bukan hanya saat tambah keranjang).
3. `simpanCheckout`: pindahkan cek kapasitas ke dalam `DB::transaction`, ambil baris `kalender_kapasitas` dengan `lockForUpdate()` (di Postgres ini mengunci baris; di SQLite hanya no-op), baru `increment('terpakai')`.
4. Kalau baris kapasitas belum ada, buat di dalam transaksi yang sama supaya tidak dobel saat request bersamaan.
5. Tes: qty 1 lewat `PATCH /buyer/keranjang` ditolak; checkout dengan qty di bawah minimum ditolak; checkout normal tetap lulus.

Commit: `fix(buyer): tegakkan minimal porsi dan kunci kapasitas checkout`

### Iqbal — BUC-3 Progress Dapur

1. `PawonSync::tahapan`: step **“Pesanan dikonfirmasi”** hanya `true` kalau ada milestone `dikonfirmasi` **atau** status sudah `dikonfirmasi` ke atas — jangan pakai `progress >= 1`, karena `Dibayar` juga `progress = 1`.
2. Rapikan step lain dengan sumber yang sama (milestone/status), bukan angka progress mentah.
3. Tes: pesanan `dibayar` → step konfirmasi masih `false`; pesanan `dikonfirmasi` → `true`; pesanan `diproses` → step masak `true`.

Commit: `fix(progress): step konfirmasi ikut milestone, bukan progress`

### Dzakan — SUC-2 Katalog & Dummy Plate

1. Ganti tombol **Pratinjau** di `resources/views/seller/katalog.blade.php` yang sekarang menuju `route('buyer.menu', ...)` (seller akan kena 403). Pilihan paling aman tanpa route baru: arahkan ke form menu seller (`route('seller.menu', $menu['id'])`) dan ubah labelnya jadi **“Lihat / Ubah”**.
2. `SupabaseStorage::upload`: kalau Supabase membalas gagal, lempar pesan yang ramah (bukan stack trace 500). Kalau URL/key kosong, fallback lokal tetap jalan.
3. Tes: seller membuka halaman katalog tidak 403 saat klik pratinjau; upload tanpa konfigurasi Supabase tetap menghasilkan path lokal.

Commit: `fix(seller): pratinjau menu tidak 403 dan error upload lebih jelas`

### Akbar — SUC-4 Milestone Dapur

1. `simpanMilestone`: tolak milestone yang melompati tahap. Urutan yang sah mengikuti `StatusMilestone`: `dikonfirmasi → belanja → memasak → packing → siap_kirim`.
2. Hanya izinkan milestone **berikutnya yang belum selesai** (atau update idempoten untuk milestone yang sudah selesai). Form sekarang menampilkan semua radio tanpa disable, jadi `packing` bisa dipilih padahal `belanja` belum.
3. Jangan simpan milestone/notifikasi kalau urutannya tidak sah. Sekarang `updateOrCreate` dan notifikasi tetap jalan walau status tidak berpindah.
4. Tes: dari `dikonfirmasi` langsung kirim `siap_kirim` → ditolak dan tidak ada baris milestone baru; urutan normal tetap lulus.

Commit: `fix(seller): tolak milestone yang melompati tahap`

### Fabian — KUC-4 Bukti Serah Terima

1. `simpanBukti`: hanya boleh kalau `pengiriman.status === berangkat`. Status `ditugaskan` ditolak.
2. Setelah bukti tersimpan, baru ubah status jadi `tiba` (sudah ada, pertahankan).
3. Tes: bukti saat `ditugaskan` → 422/ditolak dan tidak ada `bukti_serah_terima`; saat `berangkat` → tersimpan dan status jadi `tiba`.

Commit: `fix(kurir): bukti serah terima hanya setelah berangkat`

### Alur git yang disarankan

```bash
git switch -c fix/<kode-uc>-<nama>
# kerjakan perubahan + tes
vendor/bin/pint --dirty
php artisan test --compact
git add <file-yang-diubah> <file-tes-baru>
git commit -m "<pesan commit di atas>"
git push -u origin fix/<kode-uc>-<nama>
```

Lalu buka PR dan **merge ke `main` sebelum 18:30**, karena kontribusi GitHub dihitung dari branch default. Kalau tidak memakai PR, merge lokal:

```bash
git switch main
git pull --rebase
git merge --no-ff fix/<kode-uc>-<nama>
git push origin main
```

Jangan mengubah tanggal commit secara manual. Cukup commit di jam yang diminta.

---

## 4. Definition of Done (berlaku untuk semua item)

- Bug tidak bisa direproduksi lagi.
- Ada tes yang **gagal sebelum** perbaikan dan **lulus setelah** perbaikan.
- `php artisan test --compact` hijau.
- `vendor/bin/pint --dirty` bersih.
- Tidak ada error 500 / query error baru.
- Screenshot atau video singkat sebelum/sesudah ditempel di PR.
- Reviewer: minimal 1 anggota lain (silang antar-track).

---

## 5. Backlog perbaikan lengkap

Prioritas: **P0** blocker demo · **P1** bug logika/data · **P2** keamanan & kualitas · **P3** UX, performa, dokumentasi.

### 5.1 Buyer — Order (Faiz)

| ID | Prioritas | Masalah | Lokasi | Perbaikan | Tes |
| --- | --- | --- | --- | --- | --- |
| A3 | P1 | Qty bisa diturunkan jadi 1 porsi setelah masuk keranjang | `BuyerController::updateKeranjang`, `simpanCheckout` | Tegakkan `min_porsi` per item di update dan checkout | Qty < 30 ditolak |
| A4 | P1 | COD langsung dianggap `berhasil` dan pesanan `dibayar` | `BuyerController::bayar` | COD: pembayaran `menunggu`, lunas saat buyer konfirmasi tiba; butuh kesepakatan tim | Status COD tidak `berhasil` di awal |
| A5 | P1 | Cek kapasitas di luar transaksi, tanpa lock | `BuyerController::simpanCheckout` | `lockForUpdate()` + cek & increment dalam satu transaksi | Dua checkout bersamaan tidak overbook |
| D2 | P2 | Timezone aplikasi `UTC` | `config/app.php`, `.env.example` | `APP_TIMEZONE=Asia/Jakarta` | Tanggal “hari ini” benar |
| D3 | P2 | Login tanpa rate limit | `AuthController::store` | `RateLimiter` 5 percobaan/menit per email+IP | Percobaan ke-6 ditolak |
| D4a | P2 | Ganti password tanpa password lama | `BuyerController::updateProfil` | Tambah `current_password` bila password diisi | Password lama salah ditolak |
| D8 | P2 | Locale `en`, pesan validasi Inggris | `config/app.php`, `.env`, `lang/id/` | `APP_LOCALE=id` + file validasi Indonesia | Pesan validasi Indonesia |
| E2 | P3 | Notifikasi seller & kurir dibuat tapi tidak ada halaman | `routes/web.php`, controller seller/kurir | Route + halaman + badge belum dibaca; koordinasi dengan Akbar & Fabian | Seller/kurir bisa membaca notifikasi |
| E3 | P3 | Pencarian hanya nama menu; “Terpopuler” urut id; kategori cuma teks | `BuyerController::katalog/filter` | Cari nama menu **dan** dapur, sort by jumlah terjual, mapping kategori di `config/katalog.php` | Hasil filter sesuai label |
| — | P3 | Pagination katalog/pesanan | `BuyerController` | `paginate()` + kontrol halaman | Halaman 2 bisa dibuka |
| — | P3 | `min_porsi` saat ini **per item**, padahal copy bilang “per transaksi” | `config/katalog.php`, view filter | Putuskan aturan produk, lalu samakan kode + copy | Sesuai keputusan tim |

### 5.2 Buyer — Monitoring (Iqbal)

| ID | Prioritas | Masalah | Lokasi | Perbaikan | Tes |
| --- | --- | --- | --- | --- | --- |
| A1 | P1 | Konfirmasi tiba bisa kapan saja asal bukan `selesai` | `BuyerController::konfirmasiTiba` | Wajib status `dikirim` **dan** `pengiriman.status = tiba` + bukti ada | Konfirmasi sebelum tiba ditolak |
| A2 | P1 | Ulasan bisa POST walau status belum `selesai` | `BuyerController::simpanUlasan` | Guard status `selesai` di POST, bukan hanya di GET | Ulasan dini ditolak |
| A6 | P1 | Step “dikonfirmasi” sudah tercentang saat baru `dibayar` | `PawonSync::tahapan` | Sumber step = milestone/status, bukan `progress >= 1` | Lihat target hari ini |
| B3 | P1 | Rata-rata rating bias karena join `item_pesanan` menduplikasi baris | `PawonSync::ratingMenu` | `avg` dari subquery distinct pesanan, atau `whereExists` | Rating dengan 2 item sama tetap benar |
| E8 | P3 | Tombol “Lacak” muncul walau kurir belum berangkat | `buyer/pesanan-detail.blade.php` | Tampilkan hanya jika pengiriman ada dan status minimal `berangkat` | Tombol tidak muncul saat `ditugaskan` |
| E13 | P3 | Bottom-nav kurir query DB tiap render | `components/bottom-nav.blade.php` | Kirim data dari controller / cache singkat | Tidak ada query tambahan |
| E15 | P3 | `menuRingkas` memanggil rating per menu (N+1) | `PawonSync::menuRingkas` | Eager-load agregat rating sekali query | Jumlah query tetap saat menu bertambah |
| — | P3 | Halaman notifikasi buyer sudah ada, tapi belum ada tes | `buyer/notifikasi.blade.php` | Tambah tes tandai dibaca | Test hijau |

### 5.3 Seller — Production (Dzakan)

| ID | Prioritas | Masalah | Lokasi | Perbaikan | Tes |
| --- | --- | --- | --- | --- | --- |
| B1 | P1 | Hapus menu / edit paket gagal atau menghapus riwayat | `SellerController::hapusMenu`, `simpanMenu` | Cek referensi `item_pesanan` sebelum hapus; update paket/opsi yang ada, jangan `delete()` semua | Hapus menu berriwayat ditolak dengan pesan |
| B2 | P1 | “Terjual” menghitung baris, bukan qty | `SellerController` dashboard & katalog | `withSum('itemPesanan', 'qty')` | 190 porsi tampil 190 |
| D1 | P0 | Upload storage gagal | `.env`, bucket Supabase, `config/filesystems.php` | Buat bucket `pawonsync` public + service_role key; tes upload menu | Foto menu tampil |
| D5 | P2 | Error storage jadi 500 | `SupabaseStorage` | Tangkap error, pesan ramah, jangan tinggalkan file yatim | Upload gagal tidak 500 |
| D6 | P2 | Foto lama tidak dihapus saat ganti/hapus menu | `SupabaseStorage`, `SellerController` | Helper `delete()` + panggil saat replace/hapus | Object lama hilang |
| D7 | P2 | Bucket public membuat bukti serah terima bisa diakses siapa pun | Supabase Storage | Catatan produksi: private bucket + signed URL | — |
| E1 | P1 | Tombol pratinjau seller menuju route buyer → 403 | `seller/katalog.blade.php` | Arahkan ke form menu seller atau route pratinjau khusus | Seller bisa membuka pratinjau |
| E4 | P3 | Daftar menu/pesanan seller tanpa pagination | `SellerController` | `paginate()` | Halaman berikutnya jalan |
| E11 | P3 | HPP kalkulasi hardcoded 32% | `SellerController::kalkulasi` | Ambil dari data/konfigurasi atau beri catatan asumsi | Angka berubah sesuai input |
| E12 | P3 | Promosi & retur masih placeholder | `seller/promosi.blade.php`, `seller/retur.blade.php` | Isi halaman informasi; **jangan** tambah tabel baru (ERD) | Halaman tidak kosong |
| — | P3 | Kapasitas default 200 dipilih diam-diam saat checkout | `BuyerController::simpanCheckout`, `config/katalog.php` | Angka default dari config + seller bisa mengatur | Default terbaca dari config |

### 5.4 Seller — Fulfillment (Akbar)

| ID | Prioritas | Masalah | Lokasi | Perbaikan | Tes |
| --- | --- | --- | --- | --- | --- |
| B4 | P1 | Milestone bisa dilompati | `SellerController::simpanMilestone` | Validasi urutan milestone; jangan simpan kalau transisi tidak sah | Lihat target hari ini |
| B5 | P1 | Packaging hanya menaikkan status dari `diproses` | `SellerController::simpanPackaging` | Izinkan dari `dikonfirmasi`/`diproses` dengan aturan jelas | Packing dari `dikonfirmasi` → `siap_kirim` |
| B6 | P1 | Assign ulang kurir me-reset pengiriman | `SellerController::tugaskanKurir` | Kalau pengiriman sudah ada, update `kurir_id`/`eta` saja; jangan reset status & waktu | Status perjalanan tidak kembali |
| B7 | P1 | Seller bisa menolak pesanan yang sudah `dikirim` | `SellerController::tolakPesanan` | Batasi sampai `siap_kirim`; batalkan pengiriman terkait | Tolak saat `dikirim` ditolak |
| D4b | P2 | Ganti password seller tanpa password lama | `SellerController::updatePengaturan` | `current_password` | Sama seperti buyer |
| E7 | P3 | “Porsi bulan ini” menghitung pesanan batal | `SellerController::dashboard` | `whereNotIn('status', [Dibatalkan])` | Angka tidak termasuk batal |
| E9 | P3 | Kartu kurir menampilkan email sebagai “kendaraan” | `SellerController::kurir` | Ganti label jadi “Kontak” / email | Label benar |
| E10 | P3 | Komisi keuangan hardcoded 5% | `SellerController::keuangan` | Pindah ke `config/katalog.php` | Angka dari config |
| E14 | P3 | Omzet 7 hari query satu per satu | `SellerController::dashboard` | Satu query `groupBy(date)` | 7 query jadi 1 |
| — | P3 | Seller belum bisa mengatur `kapasitas_maks` | `SellerController::kalender`, `seller/kalender.blade.php` | Form atur kapasitas per tanggal | Kapasitas tersimpan |
| — | P3 | Kalender menghitung pesanan batal sebagai beban | `SellerController::kalender` | Kecualikan `dibatalkan` dari total porsi | Total benar |

### 5.5 Kurir — Delivery (Fabian)

| ID | Prioritas | Masalah | Lokasi | Perbaikan | Tes |
| --- | --- | --- | --- | --- | --- |
| C1 | P1 | GPS bisa dikirim sebelum berangkat | `KurirController::kirimLokasi` | Wajib status `berangkat`; throttle minimal 10 detik | Lokasi saat `ditugaskan` ditolak |
| C2 | P1 | Bukti bisa diunggah sebelum berangkat | `KurirController::simpanBukti` | Wajib status `berangkat` | Lihat target hari ini |
| C3 | P1 | Alamat venue masuk `bindPopup()` sebagai HTML | `components/peta-rute.blade.php` | Escape / pakai text node; jangan `innerHTML` | Alamat berisi `<script>` aman |
| — | P2 | Peta bergantung CDN unpkg + Nominatim/OSRM publik | `peta-rute.blade.php` | Self-host Leaflet lewat npm/Vite, siapkan fallback | Peta tetap jalan tanpa CDN |
| — | P2 | Tugas kurir tidak dibatalkan saat pesanan batal | `SellerController::tolakPesanan` | Set pengiriman batal / hapus tugas | Kurir tidak melihat tugas batal |

### 5.6 Platform, QA, dokumentasi (lintas tim)

| ID | Prioritas | Masalah | PIC | Perbaikan |
| --- | --- | --- | --- | --- |
| E5 | P3 | 403/404 masih tampilan default Laravel | Fabian | `resources/views/errors/403.blade.php`, `404.blade.php` |
| E6 | P3 | `welcome.blade.php` tidak dipakai | Fabian | Hapus file |
| E16 | P2 | Belum ada CI | Fabian | GitHub Actions: `composer install`, `npm ci`, `npm run build`, `php artisan test`, `pint --test` |
| E17 | P3 | README belum bahas troubleshooting Supabase/timezone/storage | Fabian | Tambah bagian troubleshooting + batasan |
| — | P2 | Semua tes pakai SQLite; FK/cascade beda dengan Postgres | Iqbal + Akbar | Tambah 1 job CI opsional ke Postgres service container |

---

## 6. Rekap beban per anggota

| Anggota | Fokus | Item utama | Catatan beban |
| --- | --- | --- | --- |
| **Faiz** | Buyer — Order | A3, A4, A5, D2, D3, D4a, D8, E2, E3, pagination buyer | Banyak item kecil; prioritaskan guard checkout |
| **Iqbal** | Buyer — Monitoring | A1, A2, A6, B3, E8, E13, E15 | Fokus query & progress; semua di `PawonSync`/view monitoring |
| **Dzakan** | Seller — Production | B1, B2, D1, D5, D6, D7, E1, E4, E11, E12, default kapasitas | D1 wajib selesai sebelum demo upload |
| **Akbar** | Seller — Fulfillment | B4, B5, B6, B7, D4b, E7, E9, E10, E14, kapasitas, kalender | Paling banyak logika transisi; kerjakan satu per satu |
| **Fabian** | Kurir — Delivery | C1, C2, C3, E5, E6, E16, E17, peta fallback | Sekaligus jaga CI & dokumentasi |

Semua anggota punya minimal **1 item P1** dan **1 item P2/P3**, jadi tidak ada yang hanya dapat pekerjaan kosmetik.

---

## 7. Rencana sprint

| Sprint | Fokus | Item |
| --- | --- | --- |
| **Sprint 0 — hari ini** | Commit 1 UC per orang | A3, A5, A6, E1, D5, B4, C2 |
| **Sprint 1 — blocker demo** | Storage & guard kritis | D1, A1, A2, B1, B5, B7, C1 |
| **Sprint 2 — alur inti** | Transisi status & data | A4, B2, B3, B6, C3, D3, D4, E2 |
| **Sprint 3 — polish & QA** | UX, performa, CI, dokumen | D2, D6–D8, E3–E17, tes negatif, README |

Quick win (< 1 jam per item): D2 timezone, E1 pratinjau, B2 `withSum`, E6 hapus `welcome.blade.php`, D3 rate limit login.

---

## 8. Batasan ERD yang harus disepakati

Supaya tidak ada yang asal menambah kolom/tabel:

- **Promosi & retur** tidak punya tabel → jangan buat tabel baru; jadikan halaman informasi atau sembunyikan dari navigasi.
- **Kategori menu** tidak punya kolom → pakai mapping keyword di `config/katalog.php`.
- **Bukti serah terima** hanya punya `foto_url` dan `waktu` → nama penerima, jumlah box, dan catatan saat ini hanya masuk teks notifikasi. Kalau mau disimpan, ajukan perubahan ERD dulu.
- **Harga item pesanan** tidak disimpan per item → total dihitung dari harga menu saat checkout. Kalau seller mengubah harga, harga pesanan lama ikut berubah. Ini keterbatasan ERD, bukan bug.
- **Kapasitas dapur** hanya `kapasitas_maks` + `terpakai` per tanggal → tidak ada tabel jam/plot. Overbooking per jam tidak bisa dicegah tanpa perubahan ERD.

---

## 9. Verifikasi sebelum push

```bash
php artisan test --compact
vendor/bin/pint --dirty
npm run build
```

Cek juga:

```bash
php artisan config:clear
php artisan view:clear
```

Kalau mengubah `.env` atau config, clear cache dulu supaya hasilnya benar.

---

## 10. Checklist log commit hari ini

Isi setelah masing-masing selesai. Tempel link PR/commit di grup.

| Anggota | UC | Branch | Commit | Jam commit | Status |
| --- | --- | --- | --- | --- | --- |
| Faiz | BUC-2 Membuat Pesanan | | | | ☐ |
| Iqbal | BUC-3 Progress Dapur | | | | ☐ |
| Dzakan | SUC-2 Katalog & Dummy Plate | | | | ☐ |
| Akbar | SUC-4 Milestone Dapur | | | | ☐ |
| Fabian | KUC-4 Bukti Serah Terima | | | | ☐ |

Cek jam commit:

```bash
git log -1 --format='%h %ci %s'
```

---

## 11. Ringkasan temuan lingkungan (bukan bug kode)

- `SUPABASE_SERVICE_ROLE_KEY` di `.env` masih key `sb_publishable_...` → upload tidak akan pernah berhasil.
- Bucket `pawonsync` belum ada → error `Bucket not found` saat upload.
- Pada database bersama gunakan `php artisan migrate` lalu `php artisan db:seed --class=DemoSeeder` untuk persiapan demo.
- Host pooler: port `5432`, user `postgres.<project-ref>`, `DB_SSLMODE=require`.
