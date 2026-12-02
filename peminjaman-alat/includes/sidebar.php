<?php
declare(strict_types=1);
$activeMenu = $activeMenu ?? '';
$role = $authUser['role'] ?? 'admin';

if ($role === 'petugas') {
    $panelLabel = 'Panel Petugas';
    $menuItems = [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'href' => 'petugas/dashboard.php'],
        ['key' => 'peminjaman', 'label' => 'Peminjaman', 'icon' => 'bi-clipboard-check', 'href' => 'petugas/peminjaman.php'],
        ['key' => 'alat', 'label' => 'Inventaris Alat', 'icon' => 'bi-tools', 'href' => 'petugas/alat.php'],
        ['key' => 'scan', 'label' => 'Scan Label Alat', 'icon' => 'bi-upc-scan', 'href' => 'petugas/scan_label.php'],
        ['key' => 'laporan', 'label' => 'Laporan', 'icon' => 'bi-file-earmark-bar-graph', 'href' => 'petugas/laporan.php'],
    ];
} elseif ($role === 'peminjam') {
    $panelLabel = 'Portal Peminjam';
    $menuItems = [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'href' => 'peminjam/dashboard.php'],
        ['key' => 'katalog', 'label' => 'Katalog Alat', 'icon' => 'bi-grid', 'href' => 'peminjam/katalog.php'],
        ['key' => 'riwayat', 'label' => 'Riwayat Pinjam', 'icon' => 'bi-clock-history', 'href' => 'peminjam/riwayat.php'],
    ];
} else {
    $panelLabel = 'Panel Administrator';
    $menuItems = [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'href' => 'admin/dashboard.php'],
        ['key' => 'peminjaman', 'label' => 'Peminjaman', 'icon' => 'bi-clipboard-check', 'href' => 'admin/peminjaman.php'],
        ['key' => 'alat', 'label' => 'Data Alat', 'icon' => 'bi-tools', 'href' => 'admin/alat.php'],
        ['key' => 'kategori', 'label' => 'Kategori', 'icon' => 'bi-tags', 'href' => 'admin/kategori.php'],
        ['key' => 'pengguna', 'label' => 'Pengguna', 'icon' => 'bi-people', 'href' => 'admin/pengguna.php'],
        ['key' => 'laporan', 'label' => 'Laporan', 'icon' => 'bi-file-earmark-bar-graph', 'href' => 'admin/laporan.php'],
        ['key' => 'log', 'label' => 'Log Aktivitas', 'icon' => 'bi-activity', 'href' => 'admin/log_aktivitas.php'],
        ['key' => 'backup', 'label' => 'Backup Data', 'icon' => 'bi-cloud-download', 'href' => 'admin/backup.php'],
    ];
}
?>
<aside class="offcanvas-lg offcanvas-start app-sidebar border-end no-print" tabindex="-1" id="adminSidebar" aria-labelledby="adminSidebarLabel">
  <div class="offcanvas-header border-bottom">
    <div class="d-flex align-items-center gap-2">
      <span class="brand-badge"><i class="bi bi-cpu"></i></span>
      <div>
        <h2 class="offcanvas-title h6 mb-0 fw-bold" id="adminSidebarLabel">Lab RPL</h2>
        <small class="text-body-secondary">Peminjaman Alat</small>
      </div>
    </div>
    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#adminSidebar" aria-label="Tutup menu"></button>
  </div>

  <div class="offcanvas-body d-flex flex-column p-3">
    <div class="d-none d-lg-flex align-items-center gap-2 pb-3 mb-3 border-bottom">
      <span class="brand-badge"><i class="bi bi-cpu"></i></span>
      <div class="min-w-0">
        <div class="fw-bold small text-truncate">Lab RPL Sekolah</div>
        <div class="text-body-secondary" style="font-size: 0.75rem;"><?= e($panelLabel) ?></div>
      </div>
    </div>

    <nav class="nav nav-pills flex-column gap-1 flex-grow-1" aria-label="Menu Admin">
      <?php foreach ($menuItems as $item): ?>
        <?php $isActive = $activeMenu === $item['key']; ?>
        <a href="<?= e(url($item['href'])) ?>"
           class="nav-link d-flex align-items-center gap-2 <?= $isActive ? 'active' : 'link-body-emphasis' ?>">
          <i class="bi <?= e($item['icon']) ?>"></i>
          <span><?= e($item['label']) ?></span>
        </a>
      <?php endforeach; ?>
    </nav>

    <div class="pt-3 mt-3 border-top">
      <a href="<?= e(url('logout.php')) ?>" class="btn btn-outline-danger btn-sm w-100 d-flex align-items-center justify-content-center gap-2">
        <i class="bi bi-box-arrow-right"></i>
        <span>Keluar</span>
      </a>
    </div>
  </div>
</aside>
