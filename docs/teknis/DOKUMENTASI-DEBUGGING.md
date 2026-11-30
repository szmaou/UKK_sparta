# Dokumentasi Debugging SPARTA

Catatan bug yang ditemukan saat audit/pengujian, akar masalah, perbaikan, dan verifikasi ulang.

| ID | Gejala / Reproduksi | Akar masalah | Perbaikan | Verifikasi |
|---|---|---|---|---|
| DBG-001 | Login gagal/sukses dapat dibedakan timing untuk username yang tidak ada. | `Auth::attempt()` tidak menjalankan `password_verify` saat user tidak ditemukan. | Tambah `Auth::DUMMY_HASH`; selalu verifikasi bcrypt terhadap hash user atau dummy. | `tests/http_auth_test.php` tetap hijau; perilaku kredensial salah seragam. |
| DBG-002 | Brute-force login tidak dibatasi. | Tidak ada tabel/counter percobaan gagal. | Tambah `login_attempts`, `App\Models\LoginThrottle` (5 gagal/15 menit, per username hash), controller balas 429 + `Retry-After`; reset saat sukses. | `tests/http_auth_test.php` (+lockout checks), Docker manual 5×401→429. |
| DBG-003 | Route tidak ditemukan mengembalikan HTML mentah. | `ErrorController::notFound()` echo HTML statis. | Tambah `app/Views/errors/404.php`, render via `View` dengan status 404 dan CTA sesuai status login. | Cek HTTP anon/auth ke path tidak ada; `tests/security_test.php` cek file 404. |
| DBG-004 | Build Docker memakai PHP tanpa pin patch php2shell. | `Dockerfile` install `php85*` tanpa versi tetap. | Pin `ARG PHP_APK_VERSION=8.5.12-r0` (Alpine 3.24, patch CVE php2shell) untuk semua paket `php85*`. | `docker build` sukses; `docker exec ... php -r 'echo PHP_VERSION;'` = 8.5.12. |
| DBG-005 | User logout setelah container app dibuat ulang. | Session PHP default di `/tmp` container. | `session.save_path=/var/lib/php/sessions`, volume compose `sessions`, chown di entrypoint/image. | Login admin, `docker compose up -d --force-recreate app`, request pakai cookie lama tetap 200. |
| DBG-006 | Upload foto bisa menerima payload bukan gambar valid / file besar / nama berbahaya. | Perlu validasi isi file, bukan hanya ekstensi/mime form. | `Alat::savePhoto()` cek `is_uploaded_file`, ukuran ≤2MB, deteksi MIME nyata, simpan nama acak 32-hex; hapus file lama saat replace/delete; traversal ditolak. | `tests/http_master_data_test.php` (+16 checks): php-as-png 422, truncated 422, >2MB 422, replace/delete cleanup, traversal aman. |
| DBG-007 | Foto lama tidak terhapus saat replace/delete di tes karena stat cache. | Assertion test memakai `is_file` setelah proses server lain mengubah file. | Tambah `clearstatcache()` pada test sebelum assert file. | `tests/http_master_data_test.php` hijau. |
| DBG-008 | Migration lockout belum ada di DB existing/Docker lama. | Tabel `login_attempts` baru ditambah di schema/migration 003. | Jalankan `003_add_login_attempts.sql` ke DB lokal dan Docker; schema.sql diperbarui. | `tests/database/schema_test.php` mengharapkan `login_attempts`; Docker login tidak 500. |

## Bug / risiko tersisa

| ID | Status | Catatan |
|---|---|---|
| RSK-001 | Diterima | Lockout per akun dapat dipakai DoS 15 menit jika username diketahui; mitigasi: window pendek, pesan generik. |
| RSK-002 | Terbuka | `docs/arsip/Dokumentasi.docx` perlu disinkronkan manual saat fitur berubah. |
| RSK-003 | Terbuka | Kredensial demo hanya untuk lokal/UKK; jangan dipakai produksi. |
