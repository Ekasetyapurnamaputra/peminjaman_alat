<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

/**
 * Mengambil data user yang sedang login (validasi ulang status aktif di DB).
 */
function currentUser(): ?array
{
    ensureSession();
    $userId = $_SESSION['user_id'] ?? null;
    if (!$userId) {
        return null;
    }

    try {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            'SELECT id_user, nama_lengkap, username, role, no_telp, status FROM users WHERE id_user = ? LIMIT 1'
        );
        $stmt->execute([(int)$userId]);
        $user = $stmt->fetch();

        if (!$user || $user['status'] !== 'aktif') {
            unset($_SESSION['user_id'], $_SESSION['user_role'], $_SESSION['user_name']);
            return null;
        }
        return $user;
    } catch (PDOException) {
        return null;
    }
}

/**
 * Middleware untuk halaman HTML yang membutuhkan login + role tertentu.
 */
function requireRole(array $allowedRoles): array
{
    $user = currentUser();
    if (!$user) {
        setFlash('warning', 'Silakan login terlebih dahulu.');
        redirect('login.php');
    }

    if (!in_array($user['role'], $allowedRoles, true)) {
        http_response_code(403);
        $nama = e($user['nama_lengkap']);
        $role = e($user['role']);
        $logoutUrl = e(url('logout.php'));
        echo <<<HTML
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Halaman Belum Tersedia</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center justify-content-center min-vh-100 p-3">
  <div class="card shadow-sm border-0" style="max-width: 460px; width: 100%;">
    <div class="card-body p-4 text-center">
      <h1 class="h5 fw-bold mb-2">Halaman Belum Tersedia</h1>
      <p class="text-muted small mb-3">
        Halo <strong>{$nama}</strong>, portal untuk peran <strong>{$role}</strong> belum tersedia pada tahap ini.
        Saat ini hanya portal <strong>Administrator</strong> yang aktif.
      </p>
      <a href="{$logoutUrl}" class="btn btn-outline-danger btn-sm">Keluar</a>
    </div>
  </div>
</body>
</html>
HTML;
        exit;
    }

    return $user;
}

/**
 * Middleware untuk endpoint API JSON.
 */
function requireApiRole(array $allowedRoles): array
{
    $user = currentUser();
    if (!$user) {
        jsonResponse(['success' => false, 'message' => 'Sesi berakhir. Silakan login ulang.'], 401);
    }
    if (!in_array($user['role'], $allowedRoles, true)) {
        jsonResponse(['success' => false, 'message' => 'Anda tidak memiliki izin akses.'], 403);
    }
    return $user;
}
