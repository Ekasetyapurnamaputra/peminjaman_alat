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

/**
 * Mengembalikan URL foto alat:
 * 1) Cek file lokal di assets/img/alat/{kode_alat}.{jpg,jpeg,png,webp,svg}
 * 2) Jika tidak ada file lokal, gunakan foto alat nyata dari internet (Wikimedia Commons)
 */
function alatPhotoUrl(string $kodeAlat, string $namaAlat, string $namaKategori = ''): string
{
    $safeKode = preg_replace('/[^a-zA-Z0-9_-]/', '', $kodeAlat);
    $imgDir = __DIR__ . '/../assets/img/alat';
    if ($safeKode !== '' && is_dir($imgDir)) {
        foreach (['jpg', 'jpeg', 'png', 'webp', 'svg'] as $ext) {
            $path = $imgDir . '/' . $safeKode . '.' . $ext;
            if (is_file($path)) {
                return url('assets/img/alat/' . $safeKode . '.' . $ext) . '?v=' . filemtime($path);
            }
        }
    }

    $lower = strtolower($namaAlat . ' ' . $namaKategori);

    if (str_contains($lower, 'laptop') || str_contains($lower, 'komputer')) {
        return 'https://thumb.wikimedia.org/wikipedia/commons/thumb/6/68/Laptop_collage.jpg/330px-Laptop_collage.jpg';
    }
    if (str_contains($lower, 'mouse')) {
        return 'https://thumb.wikimedia.org/wikipedia/commons/thumb/2/22/3-Tasten-Maus_Microsoft.jpg/330px-3-Tasten-Maus_Microsoft.jpg';
    }
    if (str_contains($lower, 'keyboard')) {
        return 'https://thumb.wikimedia.org/wikipedia/commons/thumb/e/e6/Typing_example.ogv/330px-Typing_example.ogv.jpg';
    }
    if (str_contains($lower, 'router')) {
        return 'https://thumb.wikimedia.org/wikipedia/commons/thumb/9/91/D-Link_DI-524.jpg/330px-D-Link_DI-524.jpg';
    }
    if (str_contains($lower, 'switch') || str_contains($lower, 'jaringan')) {
        return 'https://thumb.wikimedia.org/wikipedia/commons/thumb/7/72/Ethernet_switch_Atlantis_A02-F5P_5_ports_frontend.jpg/500px-Ethernet_switch_Atlantis_A02-F5P_5_ports_frontend.jpg';
    }
    if (str_contains($lower, 'crimping')) {
        return 'https://thumb.wikimedia.org/wikipedia/commons/thumb/6/6f/Crimp_Tool_For_Bootlace_Ferrules.jpg/330px-Crimp_Tool_For_Bootlace_Ferrules.jpg';
    }
    if (str_contains($lower, 'multimeter')) {
        return 'https://thumb.wikimedia.org/wikipedia/commons/thumb/d/db/YX360TRF%28Sanwa%29.JPG/330px-YX360TRF%28Sanwa%29.JPG';
    }
    if (str_contains($lower, 'solder') || str_contains($lower, 'elektronik')) {
        return 'https://thumb.wikimedia.org/wikipedia/commons/thumb/4/4a/Soldering_gun.jpg/330px-Soldering_gun.jpg';
    }
    if (str_contains($lower, 'proyektor') || str_contains($lower, 'presentasi')) {
        return 'https://thumb.wikimedia.org/wikipedia/commons/thumb/d/d3/Projektor_PGD2870W_firmy_Sharp.jpg/330px-Projektor_PGD2870W_firmy_Sharp.jpg';
    }
    if (str_contains($lower, 'kamera') || str_contains($lower, 'dslr')) {
        return 'https://thumb.wikimedia.org/wikipedia/commons/thumb/2/28/Canon_EOS_5D_Mark_II_with_50mm_1.4_edit1.jpg/330px-Canon_EOS_5D_Mark_II_with_50mm_1.4_edit1.jpg';
    }

    return 'https://thumb.wikimedia.org/wikipedia/commons/thumb/6/68/Laptop_collage.jpg/330px-Laptop_collage.jpg';
}

/**
 * Menyimpan file upload foto alat ke assets/img/alat/{kode_alat}.{ext}.
 * Mengembalikan pesan error string jika gagal, atau null jika berhasil / tidak ada file.
 */
function saveAlatPhotoUpload(array $file, string $kodeAlat): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return 'Gagal mengunggah gambar (kode error: ' . (int)$file['error'] . ').';
    }
    if ((int)($file['size'] ?? 0) > 2 * 1024 * 1024) {
        return 'Ukuran gambar maksimal 2 MB.';
    }

    $tmpName = (string)($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        return 'File upload tidak valid.';
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpName);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime])) {
        return 'Format gambar harus JPG, PNG, atau WEBP.';
    }

    $safeKode = preg_replace('/[^a-zA-Z0-9_-]/', '', $kodeAlat);
    if ($safeKode === '') {
        return 'Kode alat tidak valid untuk nama file gambar.';
    }

    $imgDir = __DIR__ . '/../assets/img/alat';
    if (!is_dir($imgDir) && !mkdir($imgDir, 0755, true) && !is_dir($imgDir)) {
        return 'Gagal membuat folder penyimpanan gambar.';
    }

    // Hapus foto lama dengan ekstensi berbeda agar tidak bentrok
    foreach (['jpg', 'jpeg', 'png', 'webp', 'svg'] as $ext) {
        $old = $imgDir . '/' . $safeKode . '.' . $ext;
        if (is_file($old)) {
            @unlink($old);
        }
    }

    $dest = $imgDir . '/' . $safeKode . '.' . $allowed[$mime];
    if (!move_uploaded_file($tmpName, $dest)) {
        return 'Gagal menyimpan file gambar ke server.';
    }

    return null;
}
