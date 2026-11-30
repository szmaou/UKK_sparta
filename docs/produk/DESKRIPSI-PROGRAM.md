# Deskripsi Program SPARTA

## Identitas

- **Nama**: SPARTA — Sistem Peminjaman Alat Praktik
- **Jenis**: aplikasi web internal sekolah/lab untuk pengelolaan peminjaman alat.
- **Stack**: PHP 8.5 (tanpa Composer, autoload `App\` → `app/`), MariaDB/InnoDB, Tailwind CSS + daisyUI (build ke `public/assets/css/app.css`), Docker (nginx + PHP-FPM + MariaDB).

## Tujuan

Mencatat inventaris alat, menerima pengajuan peminjaman dari Peminjam, memproses persetujuan dan verifikasi pengembalian oleh Petugas, serta memberi Admin kontrol master data, transaksi, audit, pengaturan, dan laporan.

## Aktor dan hak akses

| Peran | Akses utama |
|---|---|
| Admin | Dashboard, CRUD pengguna/kategori/alat, koreksi/hapus administratif peminjaman-pengembalian, log aktivitas, pengaturan tarif denda. |
| Petugas | Dashboard, antrean persetujuan peminjaman (setujui/tolak), monitoring/verifikasi pengembalian, laporan periode + cetak. |
| Peminjam | Dashboard, katalog alat aktif, ajukan peminjaman, riwayat peminjaman, ajukan/verifikasi status pengembalian sendiri. |

RBAC dan CSRF diberlakukan terpusat di `app/Core/App.php`; route privat kecuali `public: true`.

## Alur utama

1. **Login**: autentikasi session; percobaan gagal dibatasi 5 kali/15 menit per username hash (`login_attempts`), lockout mengembalikan 429 + `Retry-After`.
2. **Peminjaman**: Peminjam pilih alat aktif → ajukan jumlah/tanggal → status `pending`. Petugas setujui (stok berkurang dalam transaksi row lock) atau tolak (stok tidak berubah).
3. **Pengembalian**: Peminjam ajukan pengembalian untuk pinjaman `approved` → `return_requested`. Petugas verifikasi kondisi (`baik/rusak_ringan/rusak_berat/hilang`); hanya `baik` mengembalikan stok. Denda dihitung dari selisih hari kalender terlambat × jumlah × `pengaturan.tarif_denda`.
4. **Administrasi**: Admin koreksi data sesuai batasan status; mutasi dicatat ke `activity_logs`; status peminjaman juga diaudit trigger DB.

## Fitur penting

- Foto alat: upload JPG/PNG/WebP, validasi MIME asli, maks 2 MB, nama acak 32-hex, disimpan di `public/uploads/alat/`.
- Tarif denda dapat diubah Admin; nilai `pengembalian.denda` historis tidak dihitung ulang.
- Laporan periode Petugas dengan filter dan tampilan cetak.
- Halaman error 403/404/500 sebagai view.
- Docker: volume `db_data`, `uploads`, `sessions`; sesi PHP persisten di `/var/lib/php/sessions`.

## Batasan yang diketahui

- Throttle login berbasis akun (bukan IP) karena php-fpm melihat proxy lokal; akun valid dapat dikunci sementara 15 menit oleh pihak yang mengetahui username.
- CI GitHub saat ini menjalankan PHP 8.5.x dengan patch keamanan terbaru yang tersedia.
- Dokumentasi Word/PDF pendamping perlu dijaga sinkron saat fitur berubah.
