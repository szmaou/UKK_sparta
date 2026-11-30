# Laporan Evaluasi Singkat SPARTA

Tanggal evaluasi: 2026-11-28 (pembaruan dokumen).

## Fitur yang berjalan

| Area | Status | Bukti |
|---|---|---|
| Auth, session aman, RBAC, CSRF | Berjalan | `tests/security_test.php`, `tests/http_auth_test.php`; role salah 403, anon redirect login. |
| Lockout login | Berjalan | 5 gagal 401, ke-6 429 + `Retry-After`; username tak dikenal diperlakukan sama. |
| CRUD pengguna/kategori/alat | Berjalan | `tests/http_master_data_test.php`, `tests/http_users_test.php`. |
| Upload foto alat | Berjalan | Validasi MIME nyata/ukuran; payload PHP-as-PNG ditolak 422; replace/delete bersih. |
| Peminjaman, persetujuan, stok transaksi | Berjalan | `tests/http_loans_test.php`; approve kurangi stok, reject tidak. |
| Pengembalian, verifikasi kondisi, denda tarif | Berjalan | `tests/http_returns_test.php`; denda pakai `pengaturan.tarif_denda`, historis tidak dihitung ulang. |
| Backoffice admin/petugas, laporan, audit | Berjalan | `tests/http_backoffice_test.php`, `tests/database/schema_test.php`. |
| Docker deploy | Berjalan | nginx+php-fpm+mariadb; volume db/uploads/sessions; PHP 8.5.12-r0 pin. |
| CI GitHub Actions | Berjalan | Workflow hijau pada push main (MariaDB service, 9 suite). |

## Bug yang belum diperbaiki / risiko

| Item | Dampak | Rencana |
|---|---|---|
| Lockout berbasis username dapat disalahgunakan untuk lock akun valid | Ketersediaan akun 15 menit | Pertahankan window pendek; evaluasi captcha/rate-limit IP di reverse proxy jika produksi. |
| Dokumen Word (`Analisis kebutuhan.docx`, `Dokumentasi.docx`) bisa tertinggal dari kode | Ketidaksesuaian bukti UKK | Sinkronkan saat fitur berubah; gunakan `docs/teknis/modules/*.md` sebagai sumber teknis. |
| Tidak ada matrix PHP 8.2 di CI | Kompatibilitas 8.2 tidak diuji otomatis | Ditangani terpisah jika diperlukan; runtime produksi/CI saat ini dipin ke PHP 8.5.x patched. |

## Rencana pengembangan berikutnya

1. Tambah notifikasi jatuh tempo/terlambat (email/WhatsApp/internal).
2. Ekspor laporan ke PDF/Excel.
3. Hardening upload tambahan (scan AV opsional, path storage di luar webroot publik jika arsitektur berubah).
4. Tambah rate-limit berbasis IP di layer nginx untuk endpoint publik.
5. Uji aksesibilitas dan responsivitas lebih luas pada perangkat mobile.
