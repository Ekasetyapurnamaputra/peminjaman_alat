<?php
declare(strict_types=1);
/**
 * Expected variables:
 * - $pageTitle (string)
 * - $activeMenu (string)
 * - $authUser (array)
 */
$pageTitle = $pageTitle ?? 'Panel Admin';
$flashes = getFlashes();
$csrf = csrfToken();
?>
<!doctype html>
<html lang="id" data-bs-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e($csrf) ?>">
  <title><?= e($pageTitle) ?> - Peminjaman Alat Lab RPL</title>
  <script>
    (function () {
      var saved = localStorage.getItem('peminjaman_theme');
      if (saved === 'dark' || (!saved && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
        document.documentElement.setAttribute('data-bs-theme', 'dark');
      }
    })();
  </script>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body>
<div class="app-wrapper d-flex min-vh-100">
  <?php require __DIR__ . '/sidebar.php'; ?>
  <div class="app-main flex-grow-1 d-flex flex-column min-w-0">
    <header class="app-topbar navbar border-bottom px-3 px-lg-4 sticky-top no-print">
      <div class="d-flex align-items-center gap-2 min-w-0">
        <button class="btn btn-outline-secondary btn-sm d-lg-none" type="button"
                data-bs-toggle="offcanvas" data-bs-target="#adminSidebar"
                aria-controls="adminSidebar" aria-label="Buka menu navigasi">
          <i class="bi bi-list fs-5"></i>
        </button>
        <h1 class="h6 mb-0 fw-bold text-truncate"><?= e($pageTitle) ?></h1>
      </div>
      <div class="d-flex align-items-center gap-2">
        <button type="button" id="themeToggleBtn" class="btn btn-outline-secondary btn-sm"
                aria-label="Ubah mode gelap atau terang" title="Mode Gelap/Terang">
          <i class="bi bi-moon-stars" id="themeIcon"></i>
        </button>
        <div class="dropdown">
          <button class="btn btn-outline-secondary btn-sm dropdown-toggle d-flex align-items-center gap-2"
                  type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="bi bi-person-circle"></i>
            <span class="d-none d-sm-inline"><?= e($authUser['nama_lengkap'] ?? 'Admin') ?></span>
          </button>
          <ul class="dropdown-menu dropdown-menu-end shadow-sm">
            <li>
              <span class="dropdown-item-text small text-body-secondary">
                @<?= e($authUser['username'] ?? '') ?> (<?= e($authUser['role'] ?? 'admin') ?>)
              </span>
            </li>
            <li><hr class="dropdown-divider"></li>
            <li>
              <a class="dropdown-item text-danger" href="<?= e(url('logout.php')) ?>">
                <i class="bi bi-box-arrow-right me-2"></i>Keluar
              </a>
            </li>
          </ul>
        </div>
      </div>
    </header>

    <main class="flex-grow-1 p-3 p-lg-4">
      <?php foreach ($flashes as $fl): ?>
        <div class="alert alert-<?= e($fl['type']) ?> alert-dismissible fade show no-print" role="alert">
          <?= e($fl['message']) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
      <?php endforeach; ?>
