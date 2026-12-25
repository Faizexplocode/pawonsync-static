# Sequence diagram PawonSync — revisi PPPL

Gunakan diagram ini bersama [pemetaan kode dan domain model](KONSISTENSI-DIAGRAM.md). Nama metode pada panah mengikuti kode. Panah yang berupa kalimat menjelaskan operasi Laravel, pembacaan relasi, atau hasil yang ditampilkan.

## BUC-0, SUC-0, KUC-0 — Login

A2 Login Buyer pada `login_HD.png` menjadi pola bersama. Peran menentukan halaman tujuan setelah autentikasi. Di arsip lama, `SeqDiagram/KUC0.jpg` dan `SeqDiagram/KUC01.jpg` sama-sama menggambarkan KUC-1. Bagian login ini adalah KUC-0. Bagian daftar tugas di bawah adalah KUC-1.

```mermaid
sequenceDiagram
    actor A as Pengguna
    participant R as Router Laravel
    participant L as LoginController
    participant U as User
    participant B as DashboardBuyerController
    participant S as DashboardController
    participant K as TugasPengirimanController
    A->>R: GET /login/{role}
    R->>L: displayLoginScreen()
    L-->>A: Form login untuk peran yang dipilih
    A->>R: POST /login/{role} dengan email dan password
    R->>L: submitLogin()
    L->>L: validasi input dan verifikasiKredensial()
    L->>U: Auth::attempt mencari akun berdasarkan email dan memeriksa password
    U-->>L: Hasil autentikasi
    alt Kredensial salah atau peran tidak cocok
        L-->>A: Kembali ke form dengan pesan kesalahan
    else Kredensial dan peran cocok
        L->>L: Regenerasi sesi
        L-->>A: Redirect ke tujuan tersimpan atau User::homeRoute()
        alt BUC-0 Buyer
            A->>R: GET /buyer
            R->>B: muatDashboardBuyer()
            B->>U: pesananAktif() mengambil satu pesanan aktif
            B-->>A: B1 Beranda buyer
        else SUC-0 Seller
            A->>R: GET /seller/dashboard
            R->>S: muatDashboardAnalytics()
            S-->>A: Dashboard seller
        else KUC-0 Kurir
            A->>R: GET /kurir
            R->>K: muatDashboardKurir()
            K-->>A: Beranda kurir
        end
    end
```

## BUC-1 — Eksplorasi dan pemilihan menu

```mermaid
sequenceDiagram
    actor B as Buyer
    participant R as Router Laravel
    participant K as KatalogMenuController
    participant M as MenuKatering
    participant U as User (seller)
    participant D as DummyPlate
    B->>R: GET /buyer/katalog
    R->>K: cariDanFilterMenu()
    K->>M: Ambil daftar menu
    K-->>B: B2 Katalog
    opt Buyer membuka filter atau mengubah urutan
        B->>R: GET /buyer/filter
        R->>K: tampilkanFilter()
        K-->>B: B3 Filter dan pengurutan
        B->>R: GET /buyer/katalog dengan q dan urut
        R->>K: cariDanFilterMenu()
        K->>M: Cocokkan q dengan nama menu dan terapkan urutan
        K-->>B: B2 Katalog berisi hasil pencarian
    end
    B->>R: GET /buyer/menu/{menu}
    R->>M: Cari menu dari parameter route
    R->>K: ambilDetailMenu()
    K->>M: Muat paketMenu dan opsiTambahan
    K->>U: Muat seller pemilik menu
    K->>D: Muat standar porsi
    K-->>B: B4 Detail Menu
```

## BUC-2 — Membuat pesanan katering

```mermaid
sequenceDiagram
    actor B as Buyer
    participant R as Router Laravel
    participant M as Buyer/MenuController
    participant I as InputPesananController
    participant K as KapasitasController
    participant C as BuatPesananController
    participant P as PembayaranController
    participant KK as KalenderKapasitas
    participant O as Pesanan
    participant Y as Pembayaran
    participant N as Notifikasi
    B->>R: GET /buyer/checkout
    R->>M: ambilDataMenu()
    M-->>B: B6 Checkout berisi rincian keranjang
    B->>R: POST /buyer/checkout dengan tanggal acara, waktu dan alamat
    R->>I: validasiInputPesanan()
    I->>I: Periksa keranjang, hitung porsi dan total dari item
    I->>K: cekKapasitasHarian(seller, tanggal acara, jumlah porsi)
    K->>KK: Ambil dan kunci kapasitas seller per tanggal
    K->>K: periksaKapasitas()
    alt Input tidak valid atau kapasitas kurang
        I-->>B: Tampilkan pesan validasi di checkout
    else Input dan kapasitas valid
        I->>C: buatPesanan()
        C->>O: simpanPesanan() beserta ItemPesanan dan ItemOpsiTambahan
        C->>KK: Tambah kapasitas terpakai dalam transaksi yang sama
        C->>N: Simpan notifikasi pesanan baru
        I-->>B: Redirect ke pembayaran
        B->>R: GET /buyer/pembayaran/{pesanan}
        R->>P: muatPembayaran()
        P-->>B: B7 Pembayaran
        B->>R: POST /buyer/pembayaran/{pesanan} dengan metode
        R->>P: prosesPembayaranAwal()
        P->>Y: simpanPembayaran()
        P->>O: perbaruiStatusPesanan() menjadi dibayar
        P->>N: kirimNotifikasiPesanan()
        P-->>B: Redirect ke konfirmasi
        B->>R: GET /buyer/konfirmasi/{pesanan}
        R->>P: tampilkanKonfirmasi()
        P-->>B: B8 Konfirmasi pembayaran
    end
```

B8 menunjukkan pembayaran telah dicatat dan pesanan menunggu konfirmasi seller. Pada demo, metode pembayaran dicatat sebagai berhasil oleh aplikasi. Pembayaran eksternal dan pelunasan COD saat tiba belum diintegrasikan.

## SUC-2 — Kelola katalog menu dan standar porsi

```mermaid
sequenceDiagram
    actor A as Seller
    participant H as Halaman Katalog dan Form Menu
    participant C as Seller/MenuController
    participant M as MenuKatering
    participant D as DummyPlate
    participant B as BahanBaku
    participant R as KomponenResep
    A->>H: Buka katalog menu
    H->>C: kelolaKatalogMenu()
    C->>M: ambilDaftarMenu()
    C-->>H: Katalog seller
    H->>C: tampilkanFormMenu()
    C-->>H: Form menu
    A->>H: Isi menu, standar porsi dan resep
    H->>C: simpanMenuLengkap()
    C->>C: validasiInputData()
    alt Data tidak valid
        C-->>H: Tampilkan pesan validasi
    else Data valid
        C->>M: simpanMenu()
        C->>D: simpanDummyPlate()
        C->>B: Cari atau buat bahan untuk resep
        C->>R: simpanResep()
        C-->>H: Redirect ke katalog dengan pesan sukses
    end
```

## SUC-3 — Kalkulasi kebutuhan bahan

```mermaid
sequenceDiagram
    actor A as Seller
    participant H as Halaman Kalkulasi Bahan
    participant C as KalkulasiController
    participant P as Pesanan
    participant R as KomponenResep
    participant B as BahanBaku
    participant K as KalkulasiBahan
    participant D as DetailKalkulasi
    A->>H: Buka kalkulasi bahan
    H->>C: muatHalamanKalkulasi()
    C-->>H: Form kalkulasi
    A->>H: Pilih tanggal acara
    H->>C: prosesKalkulasiBahan()
    C->>P: ambilTotalPorsiPesanan()
    alt Tidak ada pesanan yang memenuhi syarat
        C-->>H: Tampilkan pesan bahwa tidak ada pesanan
    else Ada pesanan
        C->>R: ambilStandarResep()
        C->>B: cekStokBahanTersedia()
        C-->>H: Tampilkan kebutuhan, stok dan kekurangan
        opt Seller memilih simpan hasil
            H->>C: simpanHasilKalkulasi()
            C->>K: Simpan ringkasan kalkulasi
            C->>D: Simpan rincian kebutuhan bahan
            C-->>H: Tampilkan hasil tersimpan
        end
    end
```

## SUC-4 — Perbarui progres produksi

```mermaid
sequenceDiagram
    actor A as Seller
    participant H as Halaman Progres Produksi
    participant C as ProductionController
    participant S as ProductionService
    participant P as Pesanan
    participant M as MilestoneDapur
    participant F as SupabaseStorage
    participant N as Notifikasi
    A->>H: Buka progres produksi
    H->>C: getProductionProgress()
    C->>S: getProgress()
    S->>M: getMilestones()
    C-->>H: Status dan foto progres
    A->>H: Pilih tahap dan foto opsional
    H->>C: updateMilestone()
    C->>S: updateMilestone()
    S->>S: validateProductionTransition()
    alt Tahap tidak valid
        S-->>C: Kesalahan validasi
        C-->>H: Tampilkan pesan kesalahan
    else Tahap valid
        opt Ada foto
            S->>F: upload()
        end
        S->>M: createMilestone()
        S->>P: updateProductionStatus()
        S->>N: notifyBuyer()
        C-->>H: Tampilkan progres terbaru
    end
```

## SUC-5 — Periksa checklist pengemasan

```mermaid
sequenceDiagram
    actor A as Seller
    participant H as Halaman Packaging
    participant C as PackagingController
    participant S as PackagingService
    participant P as Pesanan
    participant O as ItemPesanan
    participant B as PackagingChecklist
    participant I as ItemChecklist
    A->>H: Buka pengemasan
    H->>C: showChecklist()
    C->>S: getPackagingData()
    S->>O: Baca item dan jumlah porsi
    S->>B: Baca atau siapkan checklist pengemasan
    S->>I: Baca centang per item
    C-->>H: Tampilkan checklist dan jumlah box
    A->>H: Isi item, jumlah box dan pilihan selesai
    H->>C: savePackaging()
    C->>S: updatePackaging()
    opt Seller menandai packing selesai
        S->>S: validatePackaging()
        S->>S: getRequiredQuantities()
        S->>O: Jumlahkan qty item pesanan
    end
    alt Syarat penyelesaian gagal
        C-->>H: Tampilkan pesan kesalahan
    else Data diterima
        S->>B: updateBoxCount()
        S->>I: saveChecklist()
        opt Packing selesai
            S->>P: markAsReady()
        end
        C-->>H: Tampilkan hasil
    end
```

## SUC-6 — Tugaskan kurir

```mermaid
sequenceDiagram
    actor A as Seller
    participant H as Halaman Penugasan Kurir
    participant C as DeliveryController
    participant S as DeliveryService
    participant P as Pesanan
    participant U as User (kurir)
    participant D as Pengiriman
    participant N as Notifikasi
    A->>H: Buka penugasan
    H->>C: showAssignment()
    C->>S: getAssignmentData()
    S->>P: Baca status kesiapan pesanan
    S->>U: getAvailableCouriers()
    C-->>H: Tampilkan form penugasan
    A->>H: Pilih kurir dan konfirmasi
    H->>C: assignCourier()
    C->>S: assignCourier()
    S->>S: isReady()
    S->>P: Periksa status siap_kirim
    alt Pengemasan belum siap
        C-->>H: Selesaikan pengemasan dahulu
    else Pengemasan siap
        S->>U: validateCourier()
        alt Kurir tidak tersedia
            C-->>H: Pilih kurir lain
        else Kurir tersedia
            S->>D: createAssignment()
            S->>N: notifyCourier()
            C-->>H: Penugasan berhasil
        end
    end
```

SUC-6 membaca status `Pesanan`. Pada SUC-5, `PackagingService::markAsReady()` menetapkan status `siap_kirim` setelah pemeriksaan pengemasan.

## SUC-7 — Kalender kapasitas

```mermaid
sequenceDiagram
    actor A as Seller
    participant H as Halaman Kalender
    participant C as ScheduleController
    participant S as ScheduleService
    participant K as KalenderKapasitas
    participant P as Pesanan
    participant D as Pengiriman
    A->>H: Buka kalender dapur
    H->>C: getCalendar()
    C->>S: getKitchenSchedule()
    S->>K: findBySeller() untuk bulan yang dipilih
    S->>P: getOrdersByDateRange()
    S->>D: Muat pengiriman dari relasi pesanan
    S->>S: calculateDailyProductionLoad()
    S->>S: calculateRemainingCapacity()
    C-->>H: Tampilkan kalender
    A->>H: Pilih tanggal
    H->>C: getCalendar() dengan tanggal
    C->>C: getDailySchedule()
    C->>S: getDailyDetails()
    S->>K: Baca kapasitas yang tercatat pada tanggal itu
    S->>P: Baca pesanan pada tanggal itu
    S->>D: Muat pengiriman dari relasi pesanan
    C-->>H: Tampilkan jadwal dan data kapasitas harian
    opt Daftar pesanan kosong
        H-->>A: Tampilkan keadaan kosong
    end
```

Beban produksi memakai `Pesanan.jumlah_porsi`. Kapasitas harian memakai `KalenderKapasitas.kapasitas_maks` dan `terpakai`.

## KUC-1 — Lihat daftar dan detail tugas

```mermaid
sequenceDiagram
    actor K as Kurir
    participant R as Router Laravel
    participant C as TugasPengirimanController
    participant D as Pengiriman
    participant P as Pesanan
    participant I as ItemPesanan
    participant B as PackagingChecklist
    K->>R: GET /kurir/tugas
    R->>C: daftarTugas()
    C->>D: Ambil pengiriman kurir yang sedang login
    C-->>K: Tampilkan daftar tugas
    K->>R: GET /kurir/tugas/{pengiriman}
    R->>C: detailTugas()
    alt Tugas milik kurir lain
        C-->>K: 403
    else Tugas milik kurir
        C->>P: Muat pesanan pengiriman
        C->>I: Muat item pesanan
        C->>B: Muat status pengemasan
        C-->>K: Tampilkan detail tugas
    end
```
