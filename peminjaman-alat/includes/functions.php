<?php
declare(strict_types=1);

/**
 * Fungsi bersama untuk keamanan, CSRF, flash message, format, dan penanganan error DB.
 */

function appBaseUrl(): string
{
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
    // Deteksi base path sampai folder peminjaman-alat
    $pos = strpos($scriptName, '/peminjaman-alat/');
    if ($pos !== false) {
        return substr($scriptName, 0, $pos + strlen('/peminjaman-alat'));
    }
    return rtrim(dirname($scriptName), '/\\');
}

function url(string $path = ''): string
{
    $base = appBaseUrl();
    $clean = ltrim($path, '/');
    return $clean === '' ? ($base === '' ? '/' : $base . '/') : $base . '/' . $clean;
}

function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $path): never
{
    $target = str_starts_with($path, 'http') || str_starts_with($path, '/') ? $path : url($path);
    header('Location: ' . $target);
    exit;
}

function ensureSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.use_strict_mode', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function csrfToken(): string
{
    ensureSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

function verifyCsrf(?string $token = null): bool
{
    ensureSession();
    $submitted = $token ?? ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($submitted) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $submitted);
}

function requireCsrfOrRedirect(string $redirectTo): void
{
    if (!verifyCsrf()) {
        setFlash('danger', 'Token keamanan (CSRF) tidak valid. Silakan coba lagi.');
        redirect($redirectTo);
    }
}

function setFlash(string $type, string $message): void
{
    ensureSession();
    $_SESSION['flash'][] = [
        'type' => $type, // success, danger, warning, info
        'message' => $message,
    ];
}

function getFlashes(): array
{
    ensureSession();
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

function formatRupiah(float|int|string|null $angka): string
{
    $val = (float)($angka ?? 0);
    return 'Rp' . number_format($val, 0, ',', '.');
}

function formatTanggal(?string $tanggal): string
{
    if (empty($tanggal)) {
        return '-';
    }
    $ts = strtotime($tanggal);
    if ($ts === false) {
        return e($tanggal);
    }
    $bulan = [
        1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
    ];
    return date('d', $ts) . ' ' . $bulan[(int)date('n', $ts)] . ' ' . date('Y', $ts);
}

function formatWaktu(?string $waktu): string
{
    if (empty($waktu)) {
        return '-';
    }
    $ts = strtotime($waktu);
    if ($ts === false) {
        return e($waktu);
    }
    return formatTanggal($waktu) . ', ' . date('H:i', $ts);
}

function statusBadgeClass(string $status): string
{
    return match ($status) {
        'disetujui', 'aktif', 'baik' => 'text-bg-success',
        'menunggu', 'rusak ringan' => 'text-bg-warning',
        'ditolak', 'nonaktif', 'rusak berat', 'terlambat' => 'text-bg-danger',
        'dikembalikan' => 'text-bg-info',
        default => 'text-bg-secondary',
    };
}

/**
 * Verifikasi password (mendukung password_hash/bcrypt dan legacy SHA2-256).
 * Mengembalikan ['valid' => bool, 'needs_upgrade' => bool].
 */
function verifyUserPassword(string $plain, string $storedHash): array
{
    if (str_starts_with($storedHash, '$2y$') || str_starts_with($storedHash, '$2a$') || str_starts_with($storedHash, '$2b$')) {
        return [
            'valid' => password_verify($plain, $storedHash),
            'needs_upgrade' => password_needs_rehash($storedHash, PASSWORD_DEFAULT),
        ];
    }

    if (preg_match('/^[a-f0-9]{64}$/i', $storedHash)) {
        $sha = hash('sha256', $plain);
        $valid = hash_equals(strtolower($storedHash), $sha);
        return [
            'valid' => $valid,
            'needs_upgrade' => $valid,
        ];
    }

    return ['valid' => false, 'needs_upgrade' => false];
}

/**
 * Menerjemahkan PDOException menjadi pesan ramah bahasa Indonesia.
 * Menangkap SQLSTATE 45000 (SIGNAL dari trigger/procedure) dan pesan aslinya.
 */
function formatDbException(PDOException $e, string $context = 'data'): string
{
    $sqlState = (string)($e->errorInfo[0] ?? $e->getCode());
    $driverCode = (int)($e->errorInfo[1] ?? 0);
    $driverMsg = (string)($e->errorInfo[2] ?? $e->getMessage());

    // SQLSTATE 45000 / errno 1644 dari SIGNAL
    if ($sqlState === '45000' || $driverCode === 1644) {
        return $driverMsg !== '' ? $driverMsg : 'Aturan bisnis database tidak terpenuhi.';
    }

    // Foreign key RESTRICT (1451)
    if ($driverCode === 1451) {
        return match ($context) {
            'kategori' => 'Kategori tidak dapat dihapus karena masih digunakan oleh data alat.',
            'alat' => 'Alat tidak dapat dihapus karena masih memiliki riwayat peminjaman.',
            'user' => 'Pengguna tidak dapat dihapus karena masih memiliki riwayat peminjaman atau pengembalian.',
            default => 'Data tidak dapat dihapus karena masih terhubung dengan data lain.',
        };
    }

    // Duplicate entry (1062)
    if ($driverCode === 1062) {
        return 'Data duplikat: nilai unik (kode/username/nama) sudah terdaftar.';
    }

    return 'Terjadi kesalahan database: ' . $driverMsg;
}

/**
 * Mengecek hasil SELECT pesan dari stored procedure (mis. 'GAGAL: ...').
 */
function extractProcedureError(?array $row): ?string
{
    if (!$row || !isset($row['pesan'])) {
        return null;
    }
    $pesan = (string)$row['pesan'];
    if (str_starts_with($pesan, 'GAGAL:')) {
        return $pesan;
    }
    return null;
}

function parsePagination(int $total, int $perPage = 10): array
{
    $page = max(1, (int)($_GET['page'] ?? 1));
    $totalPages = max(1, (int)ceil($total / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;
    return [
        'page' => $page,
        'per_page' => $perPage,
        'total' => $total,
        'total_pages' => $totalPages,
        'offset' => $offset,
    ];
}

function renderPagination(array $meta, array $queryParams = []): string
{
    if ($meta['total_pages'] <= 1) {
        return '';
    }
    $current = $meta['page'];
    $totalPages = $meta['total_pages'];

    $buildUrl = static function (int $p) use ($queryParams): string {
        $params = array_merge($queryParams, ['page' => $p]);
        return '?' . http_build_query($params);
    };

    $html = '<nav aria-label="Navigasi halaman" class="mt-3 d-flex flex-wrap justify-content-between align-items-center gap-2">';
    $html .= '<small class="text-body-secondary">Halaman ' . $current . ' dari ' . $totalPages . ' (' . $meta['total'] . ' data)</small>';
    $html .= '<ul class="pagination pagination-sm mb-0">';

    $prevDisabled = $current <= 1 ? ' disabled' : '';
    $html .= '<li class="page-item' . $prevDisabled . '"><a class="page-link" href="' . e($buildUrl(max(1, $current - 1))) . '">&laquo;</a></li>';

    $start = max(1, $current - 2);
    $end = min($totalPages, $current + 2);
    for ($i = $start; $i <= $end; $i++) {
        $active = $i === $current ? ' active' : '';
        $html .= '<li class="page-item' . $active . '"><a class="page-link" href="' . e($buildUrl($i)) . '">' . $i . '</a></li>';
    }

    $nextDisabled = $current >= $totalPages ? ' disabled' : '';
    $html .= '<li class="page-item' . $nextDisabled . '"><a class="page-link" href="' . e($buildUrl(min($totalPages, $current + 1))) . '">&raquo;</a></li>';
    $html .= '</ul></nav>';
    return $html;
}

function jsonResponse(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}
