# Potongan Kode Sumber Utama

Kutipan kode sumber SPARTA untuk lampiran laporan: autentikasi, transaksi
peminjaman/pengembalian, dan kalkulasi denda. Semua potongan disalin apa adanya
dari repositori (path dan nomor baris dicantumkan) tanpa perubahan.

## 1. Autentikasi

### 1.1 Verifikasi kredensial dan sesi — `app/Services/Auth.php`

```php
<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Session;
use App\Models\User;

/**
 * Session-backed identity. The stored session holds only the user ID; the role
 * and active flag are re-read from the database on every request so a disabled
 * account loses access immediately.
 */
final class Auth
{
    /**
     * Verified against when no active account matches, so a failed login costs
     * the same bcrypt work whether or not the username exists (timing oracle).
     */
    private const DUMMY_HASH = '$2y$12$QQ2/OAb6SxhGF7815cadzOot8OlB97mVzKFN5l.AS/YqDhd1G1N4i';

    private ?array $user = null;
    private bool $resolved = false;

    public function __construct(
        private Session $session,
        private User $users
    ) {
    }

    /** @return array<string, mixed>|null */
    public function user(): ?array
    {
        if ($this->resolved) {
            return $this->user;
        }

        $this->resolved = true;
        $id = $this->session->get('user_id');
        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            return null;
        }

        $user = $this->users->findActiveById((int) $id);
        if ($user === null) {
            // Account removed or deactivated since login: drop the session.
            $this->session->destroy();

            return null;
        }

        $this->user = $user;

        return $user;
    }

    /** Verify credentials against the active-account row. */
    public function attempt(string $username, string $password): ?array
    {
        $user = $this->users->findActiveByUsername($username);
        $hash = $user === null ? self::DUMMY_HASH : (string) $user['password_hash'];
        if (!password_verify($password, $hash) || $user === null) {
            return null;
        }

        return $user;
    }

    /** @param array<string, mixed> $user */
    public function login(array $user): void
    {
        $this->session->regenerate();
        $this->session->set('user_id', (int) $user['id']);
        $this->user = $user;
        $this->resolved = true;
    }

    public function logout(): void
    {
        $this->session->destroy();
        $this->user = null;
        $this->resolved = true;
    }
}
```

### 1.2 Proses login: pembatasan percobaan dan pesan seragam — `app/Controllers/AuthController.php:40-89`

```php
    public function login(): void
    {
        if ($this->auth->user() !== null) {
            redirect(dashboard_path((string) $this->auth->user()['role']));
        }

        $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

        if ($username === '' || $password === '' || strlen($username) > 50 || strlen($password) > 200) {
            $this->showLogin('Username dan kata sandi wajib diisi.', 422, $username);

            return;
        }

        // Locked accounts skip verification entirely, so a correct password
        // during the lockout reveals nothing and does not shorten the wait.
        $locked = $this->throttle->lockedFor($username);
        if ($locked > 0) {
            header('Retry-After: ' . $locked);
            $this->showLogin(
                'Terlalu banyak percobaan masuk. Coba lagi dalam ' . max(1, (int) ceil($locked / 60)) . ' menit.',
                429,
                $username
            );

            return;
        }

        $user = $this->auth->attempt($username, $password);
        if ($user === null) {
            // Generic message: do not reveal whether the account exists or is inactive.
            $this->throttle->recordFailure($username);
            $this->showLogin('Username atau kata sandi tidak sesuai.', 401, $username);

            return;
        }

        $this->throttle->clear($username);
        $this->auth->login($user);
        $this->logs->record(
            (int) $user['id'],
            'login',
            'user',
            (int) $user['id'],
            'Login berhasil'
        );

        redirect(dashboard_path((string) $user['role']));
    }
```

### 1.3 Penjaga terpusat: hak akses per peran dan CSRF — `app/Core/App.php:50-68`

```php
        $user = $this->auth->user();

        if ($route['auth'] && $user === null) {
            redirect('/login');
        }

        if ($route['roles'] !== null && ($user === null || !in_array((string) $user['role'], $route['roles'], true))) {
            http_response_code(403);
            $this->errors->forbidden();

            return;
        }

        if ($method === 'POST' && !$this->session->verifyCsrf($_POST['_token'] ?? null)) {
            http_response_code(403);
            $this->errors->forbidden();

            return;
        }
```

### 1.4 Token CSRF dan regenerasi sesi — `app/Core/Session.php:65-71`, `:84-89`

Regenerasi sesi saat login:

```php
    public function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        unset($_SESSION[self::CSRF_KEY]);
    }
```

Verifikasi token CSRF pada setiap permintaan POST:

```php
    public function verifyCsrf(mixed $token): bool
    {
        $expected = $_SESSION[self::CSRF_KEY] ?? null;

        return is_string($token) && is_string($expected) && $expected !== '' && hash_equals($expected, $token);
    }
```

## 2. Transaksi Peminjaman dan Pengembalian

### 2.1 Pembuatan pengajuan peminjaman — `app/Models/Peminjaman.php:29-60`

```php
    public function create(int $userId, array $values, int $actorId): array
    {
        // Random suffix avoids COUNT+1 races; the unique index guards collisions.
        $kode = 'PJM-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(6)));
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO peminjaman
                    (kode, user_id, alat_id, jumlah, tanggal_pinjam, tanggal_jatuh_tempo, status, catatan)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $kode,
                $userId,
                $values['alat_id'],
                $values['jumlah'],
                $values['tanggal_pinjam'],
                $values['tanggal_jatuh_tempo'],
                'pending',
                $values['tujuan'] === '' ? null : $values['tujuan'],
            ]);
            $id = (int) $this->db->lastInsertId();
            $this->logs->record($actorId, 'create', 'peminjaman', $id, 'Buat pengajuan peminjaman: ' . $kode);
            $this->db->commit();
            return ['id' => $id, 'kode' => $kode];
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }
```

### 2.2 Persetujuan dengan penguncian stok — `app/Models/Peminjaman.php:100-188`

```php
    public function decide(int $id, string $decision, int $actorId, ?string $note = null): string
    {
        $lookup = $this->db->prepare('SELECT alat_id FROM peminjaman WHERE id = ? LIMIT 1');
        $lookup->execute([$id]);
        $alatId = $lookup->fetchColumn();
        if ($alatId === false) {
            return 'missing';
        }

        $this->db->beginTransaction();
        try {
            $tool = $this->db->prepare(
                'SELECT id, is_active, stok_tersedia FROM alat WHERE id = ? FOR UPDATE'
            );
            $tool->execute([(int) $alatId]);
            $alat = $tool->fetch();
            if (!is_array($alat)) {
                $this->db->rollBack();
                return 'missing';
            }

            $loan = $this->db->prepare(
                'SELECT id, status, jumlah FROM peminjaman WHERE id = ? FOR UPDATE'
            );
            $loan->execute([$id]);
            $row = $loan->fetch();
            if (!is_array($row)) {
                $this->db->rollBack();
                return 'missing';
            }
            if ((string) $row['status'] !== 'pending') {
                $this->db->rollBack();
                return 'not_pending';
            }

            // The trigger reads this user variable for its activity_logs row.
            $this->db->prepare('SET @sparta_actor_id = ?')->execute([$actorId]);

            if ($decision === 'approved') {
                if ((int) $alat['is_active'] !== 1) {
                    $this->db->rollBack();
                    return 'inactive';
                }
                $jumlah = (int) $row['jumlah'];
                if ((int) $alat['stok_tersedia'] < $jumlah) {
                    $this->db->rollBack();
                    return 'insufficient';
                }
                $decrement = $this->db->prepare(
                    'UPDATE alat SET stok_tersedia = stok_tersedia - ?
                     WHERE id = ? AND stok_tersedia >= ?'
                );
                $decrement->execute([$jumlah, (int) $alat['id'], $jumlah]);
                if ($decrement->rowCount() !== 1) {
                    $this->db->rollBack();
                    return 'insufficient';
                }
                $update = $this->db->prepare(
                    'UPDATE peminjaman SET status = \'approved\', approved_by = ?, approved_at = NOW()
                     WHERE id = ? AND status = \'pending\''
                );
                $update->execute([$actorId, $id]);
            } else {
                $update = $this->db->prepare(
                    'UPDATE peminjaman SET status = \'rejected\'
                     WHERE id = ? AND status = \'pending\''
                );
                $update->execute([$id]);
                // Never overwrite the borrower's purpose; keep the decision
                // note as an append-only audit row instead.
                if ($note !== null && $note !== '') {
                    $this->logs->record($actorId, 'reject_note', 'peminjaman', $id, $note);
                }
            }
            if ($update->rowCount() !== 1) {
                $this->db->rollBack();
                return 'not_pending';
            }
            $this->db->commit();
            return $decision === 'approved' ? 'approved' : 'rejected';
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        } finally {
            $this->db->exec('SET @sparta_actor_id = NULL');
        }
    }
```

### 2.3 Pengajuan pengembalian oleh peminjam — `app/Models/Pengembalian.php:109-171`

```php
    public function requestReturn(int $loanId, int $userId, int $actorId): string
    {
        $lookup = $this->db->prepare('SELECT id FROM peminjaman WHERE id = ? LIMIT 1');
        $lookup->execute([$loanId]);
        if ($lookup->fetchColumn() === false) {
            return 'missing';
        }

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'SELECT id, user_id, jumlah, status FROM peminjaman WHERE id = ? FOR UPDATE'
            );
            $stmt->execute([$loanId]);
            $loan = $stmt->fetch();
            if (!is_array($loan)) {
                $this->db->rollBack();
                return 'missing';
            }
            if ((int) $loan['user_id'] !== $userId) {
                $this->db->rollBack();
                return 'forbidden';
            }
            if ((string) $loan['status'] !== 'approved') {
                $this->db->rollBack();
                return 'not_approved';
            }

            try {
                $insert = $this->db->prepare(
                    'INSERT INTO pengembalian (peminjaman_id, tanggal_pengajuan, jumlah, kondisi)
                     VALUES (?, NOW(), ?, \'baik\')'
                );
                $insert->execute([$loanId, (int) $loan['jumlah']]);
            } catch (PDOException $exception) {
                if ($exception->getCode() === '23000') {
                    $this->db->rollBack();
                    return 'duplicate';
                }
                throw $exception;
            }

            $this->db->prepare('SET @sparta_actor_id = ?')->execute([$actorId]);
            $update = $this->db->prepare(
                "UPDATE peminjaman SET status = 'return_requested'
                 WHERE id = ? AND status = 'approved'"
            );
            $update->execute([$loanId]);
            if ($update->rowCount() !== 1) {
                $this->db->rollBack();
                return 'not_approved';
            }
            $this->db->commit();
            return 'created';
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        } finally {
            $this->db->exec('SET @sparta_actor_id = NULL');
        }
    }
```

### 2.4 Verifikasi penerimaan dan pemulihan stok — `app/Models/Pengembalian.php:180-305`

```php
    public function verify(int $loanId, int $actorId, string $acceptedDate, string $kondisi): string
    {
        $lookup = $this->db->prepare('SELECT alat_id FROM peminjaman WHERE id = ? LIMIT 1');
        $lookup->execute([$loanId]);
        $alatId = $lookup->fetchColumn();
        if ($alatId === false) {
            return 'missing';
        }

        $this->db->beginTransaction();
        try {
            $tool = $this->db->prepare(
                'SELECT id, stok_total, stok_tersedia FROM alat WHERE id = ? FOR UPDATE'
            );
            $tool->execute([(int) $alatId]);
            $alat = $tool->fetch();
            if (!is_array($alat)) {
                $this->db->rollBack();
                return 'missing';
            }

            $loanStmt = $this->db->prepare(
                'SELECT id, jumlah, status, tanggal_pinjam, tanggal_jatuh_tempo
                 FROM peminjaman WHERE id = ? FOR UPDATE'
            );
            $loanStmt->execute([$loanId]);
            $loan = $loanStmt->fetch();
            if (!is_array($loan)) {
                $this->db->rollBack();
                return 'missing';
            }

            $returnStmt = $this->db->prepare(
                'SELECT id, tanggal_pengajuan, tanggal_diterima
                 FROM pengembalian WHERE peminjaman_id = ? FOR UPDATE'
            );
            $returnStmt->execute([$loanId]);
            $return = $returnStmt->fetch();
            if (!is_array($return)) {
                $this->db->rollBack();
                return 'no_record';
            }
            if ((string) $loan['status'] !== 'return_requested') {
                $this->db->rollBack();
                return 'not_requested';
            }
            if ($return['tanggal_diterima'] !== null) {
                $this->db->rollBack();
                return 'conflict';
            }

            $pinjam = substr((string) $loan['tanggal_pinjam'], 0, 10);
            $pengajuan = substr((string) $return['tanggal_pengajuan'], 0, 10);
            if (!self::isDate($acceptedDate)
                || $acceptedDate < $pinjam
                || $acceptedDate < $pengajuan
                || $acceptedDate > date('Y-m-d')) {
                $this->db->rollBack();
                return 'invalid_date';
            }

            $jumlah = (int) $loan['jumlah'];
            $due = (string) $loan['tanggal_jatuh_tempo'];
            $hariTerlambat = self::lateDays($due, $acceptedDate);
            $dendaStmt = $this->db->prepare('SELECT fn_hitung_denda(?, ?, ?, ?)');
            $dendaStmt->execute([$due, $acceptedDate, $jumlah, $this->pengaturan->tarifDenda()]);
            $denda = $dendaStmt->fetchColumn();
            if ($denda === false) {
                $denda = 0;
            }

            $this->db->prepare('SET @sparta_actor_id = ?')->execute([$actorId]);
            $receive = $this->db->prepare(
                'UPDATE pengembalian
                 SET tanggal_diterima = ?, jumlah = ?, kondisi = ?, hari_terlambat = ?,
                     denda = ?, verified_by = ?
                 WHERE id = ? AND tanggal_diterima IS NULL'
            );
            $receive->execute([
                $acceptedDate . ' 00:00:00',
                $jumlah,
                $kondisi,
                $hariTerlambat,
                $denda,
                $actorId,
                (int) $return['id'],
            ]);
            if ($receive->rowCount() !== 1) {
                $this->db->rollBack();
                return 'conflict';
            }

            $increment = $this->db->prepare(
                'UPDATE alat SET stok_tersedia = stok_tersedia + ?
                 WHERE id = ? AND stok_tersedia + ? <= stok_total'
            );
            $restore = self::restoredStock($kondisi, $jumlah);
            if ($restore > 0) {
                $increment->execute([$restore, (int) $alat['id'], $restore]);
                if ($increment->rowCount() !== 1) {
                    $this->db->rollBack();
                    return 'stock_conflict';
                }
            }

            $update = $this->db->prepare(
                "UPDATE peminjaman SET status = 'returned'
                 WHERE id = ? AND status = 'return_requested'"
            );
            $update->execute([$loanId]);
            if ($update->rowCount() !== 1) {
                $this->db->rollBack();
                return 'not_requested';
            }

            $this->db->commit();
            return 'verified';
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        } finally {
            $this->db->exec('SET @sparta_actor_id = NULL');
        }
    }
```

## 3. Kalkulasi Denda

### 3.1 Fungsi SQL penghitung denda — `database/routines.sql:6-18`

```sql
-- Denda = hari terlambat x jumlah x tarif. Tarif 0 means no fine.
CREATE OR REPLACE FUNCTION fn_hitung_denda(
    p_tanggal_jatuh_tempo DATE,
    p_tanggal_kembali DATE,
    p_jumlah INT,
    p_tarif DECIMAL(12, 2)
) RETURNS DECIMAL(12, 2)
    DETERMINISTIC
BEGIN
    RETURN GREATEST(0, DATEDIFF(p_tanggal_kembali, p_tanggal_jatuh_tempo))
        * GREATEST(0, p_jumlah)
        * GREATEST(0, p_tarif);
END //
```

### 3.2 Hari terlambat dan pemulihan stok — `app/Models/Pengembalian.php:569-582`

```php
    private static function lateDays(string $due, string $accepted): int
    {
        $diff = (new DateTimeImmutable($due))->diff(new DateTimeImmutable($accepted));
        return $diff->invert === 1 ? 0 : $diff->days;
    }

    /**
     * Only an undamaged return re-enters available stock. Damaged or lost items
     * stay out of circulation until the physical asset is resolved by an Admin.
     */
    private static function restoredStock(string $kondisi, int $jumlah): int
    {
        return $kondisi === 'baik' ? max(0, $jumlah) : 0;
```

### 3.3 Sumber tarif denda — `app/Models/Pengaturan.php:28-38`

```php
    /** Rupiah per late day per unit. Missing/invalid value falls back to 0. */
    public function tarifDenda(): int
    {
        $stmt = $this->db->prepare('SELECT nilai FROM pengaturan WHERE kunci = ? LIMIT 1');
        $stmt->execute([self::TARIF_DENDA]);
        $value = $stmt->fetchColumn();

        return is_string($value) && preg_match('/^\d{1,7}$/', $value) === 1 ? (int) $value : 0;
    }
```

### 3.4 Rumus

```
denda = max(0, tanggal_diterima - tanggal_jatuh_tempo)   (hari kalender)
      x jumlah unit
      x tarif denda (Rp/hari/unit, tabel pengaturan)
```

`pengembalian.denda` disimpan saat verifikasi dan tidak dihitung ulang ketika
tarif berubah; baris lama tetap menjadi catatan historis.
