<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authUser = requireRole(['peminjam']);
$pdo = getDB();
$userId = (int)$authUser['id_user'];

$stmtQuota = $pdo->prepare('SELECT fn_pinjam_aktif(?) AS aktif');
$stmtQuota->execute([$userId]);
$pinjamAktif = (int)$stmtQuota->fetchColumn();

$stmtSum = $pdo->prepare("
    SELECT
      SUM(CASE WHEN status = 'menunggu' THEN 1 ELSE 0 END) AS menunggu,
      SUM(CASE WHEN status = 'disetujui' THEN 1 ELSE 0 END) AS sedang_dipinjam,
      SUM(CASE WHEN status = 'disetujui' AND tgl_kembali_rencana < CURDATE() THEN 1 ELSE 0 END) AS terlambat,
      COALESCE(SUM(CASE WHEN status = 'disetujui' THEN fn_hitung_denda(tgl_kembali_rencana, CURDATE(), jumlah) ELSE 0 END), 0) AS estimasi_denda
    FROM peminjaman
    WHERE id_user = ?
");
$stmtSum->execute([$userId]);
$sum = $stmtSum->fetch();

$stmtRecent = $pdo->prepare("
    SELECT p.id_peminjaman, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana, p.status, p.catatan,
           a.kode_alat, a.nama_alat,
           CASE WHEN p.status = 'disetujui' AND p.tgl_kembali_rencana < CURDATE() THEN 1 ELSE 0 END AS is_terlambat
    FROM peminjaman p
    JOIN alat a ON a.id_alat = p.id_alat
    WHERE p.id_user = ?
    ORDER BY p.tgl_pengajuan DESC, p.id_peminjaman DESC
    LIMIT 8
");
$stmtRecent->execute([$userId]);
$recentList = $stmtRecent->fetchAll();

$katalogPreview = $pdo->query("
    SELECT id_alat, kode_alat, nama_alat, nama_kategori, kondisi, stok_tersedia
    FROM v_inventaris_alat
    WHERE stok_tersedia > 0
    ORDER BY stok_tersedia DESC, id_alat DESC
    LIMIT 4
")->fetchAll();

$pageTitle = 'Dashboard Peminjam';
$activeMenu = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h2 class="h5 fw-bold mb-0">Halo, <?= e($authUser['nama_lengkap']) ?></h2>
    <small class="text-body-secondary">Pantau status peminjaman alat laboratorium RPL Anda</small>
  </div>
  <a href="<?= e(url('peminjam/katalog.php')) ?>" class="btn btn-primary btn-sm">
    <i class="bi bi-plus-lg me-1"></i> Ajukan Peminjaman
  </a>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center justify-content-between gap-2">
        <div>
          <div class="text-body-secondary small">Kuota Aktif</div>
          <div class="fs-4 fw-bold"><?= $pinjamAktif ?> <span class="fs-6 fw-normal text-body-secondary">/ 3</span></div>
        </div>
        <div class="stat-icon bg-primary-subtle text-primary"><i class="bi bi-layers"></i></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center justify-content-between gap-2">
        <div>
          <div class="text-body-secondary small">Menunggu</div>
          <div class="fs-4 fw-bold"><?= (int)($sum['menunggu'] ?? 0) ?></div>
        </div>
        <div class="stat-icon bg-warning-subtle text-warning"><i class="bi bi-hourglass-split"></i></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center justify-content-between gap-2">
        <div>
          <div class="text-body-secondary small">Sedang Dipinjam</div>
          <div class="fs-4 fw-bold"><?= (int)($sum['sedang_dipinjam'] ?? 0) ?></div>
        </div>
        <div class="stat-icon bg-info-subtle text-info"><i class="bi bi-clipboard-check"></i></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center justify-content-between gap-2">
        <div class="min-w-0">
          <div class="text-body-secondary small">Terlambat / Denda</div>
          <div class="fs-6 fw-bold text-danger text-truncate">
            <?= (int)($sum['terlambat'] ?? 0) ?> (<?= e(formatRupiah($sum['estimasi_denda'] ?? 0)) ?>)
          </div>
        </div>
        <div class="stat-icon bg-danger-subtle text-danger"><i class="bi bi-exclamation-triangle"></i></div>
      </div>
    </div>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
    <span class="fw-semibold small"><i class="bi bi-clock-history me-1 text-primary"></i> Peminjaman Terbaru Anda</span>
    <a href="<?= e(url('peminjam/riwayat.php')) ?>" class="btn btn-sm btn-link text-decoration-none p-0">Lihat Semua</a>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 table-mobile-cards">
        <thead class="table-light small">
          <tr>
            <th>ID</th>
            <th>Alat</th>
            <th>Jumlah</th>
            <th>Jadwal</th>
            <th>Status</th>
            <th>Catatan</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($recentList)): ?>
            <tr><td colspan="6" class="text-center text-body-secondary py-4 small">Anda belum memiliki riwayat peminjaman.</td></tr>
          <?php else: ?>
            <?php foreach ($recentList as $r): ?>
              <?php $late = (int)$r['is_terlambat'] === 1; ?>
              <tr class="<?= $late ? 'row-terlambat' : '' ?>">
                <td data-label="ID" class="font-monospace small">#<?= (int)$r['id_peminjaman'] ?></td>
                <td data-label="Alat">
                  <div class="fw-semibold small"><?= e($r['nama_alat']) ?></div>
                  <small class="text-body-secondary"><?= e($r['kode_alat']) ?></small>
                </td>
                <td data-label="Jumlah" class="small"><?= (int)$r['jumlah'] ?> unit</td>
                <td data-label="Jadwal" class="small">
                  <?= e(formatTanggal($r['tgl_pinjam'])) ?> - <?= e(formatTanggal($r['tgl_kembali_rencana'])) ?>
                </td>
                <td data-label="Status">
                  <span class="badge <?= e(statusBadgeClass($r['status'])) ?> text-capitalize"><?= e($r['status']) ?></span>
                  <?php if ($late): ?>
                    <span class="badge text-bg-danger ms-1">Terlambat</span>
                  <?php endif; ?>
                </td>
                <td data-label="Catatan" class="small"><?= $r['catatan'] ? e($r['catatan']) : '-' ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Katalog Alat Tersedia -->
<div class="card border-0 shadow-sm mt-4">
  <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
    <span class="fw-semibold small"><i class="bi bi-grid me-1 text-primary"></i> Alat Tersedia untuk Dipinjam</span>
    <a href="<?= e(url('peminjam/katalog.php')) ?>" class="btn btn-sm btn-link text-decoration-none p-0">Buka Katalog</a>
  </div>
  <div class="card-body">
    <?php if (empty($katalogPreview)): ?>
      <p class="text-center text-body-secondary small my-3">Saat ini belum ada alat yang tersedia.</p>
    <?php else: ?>
      <div class="row g-3">
        <?php foreach ($katalogPreview as $item): ?>
          <?php $foto = alatPhotoUrl((string)$item['kode_alat'], (string)$item['nama_alat'], (string)$item['nama_kategori']); ?>
          <div class="col-sm-6 col-lg-3">
            <div class="card border h-100 overflow-hidden">
              <img src="<?= e($foto) ?>" alt="Foto <?= e($item['nama_alat']) ?>" class="card-img-top"
                   style="aspect-ratio: 16/9; object-fit: cover;">
              <div class="card-body p-3 d-flex flex-column">
                <div class="d-flex justify-content-between align-items-center mb-1">
                  <span class="badge text-bg-secondary"><?= e($item['nama_kategori']) ?></span>
                  <small class="text-success fw-semibold">Stok: <?= (int)$item['stok_tersedia'] ?></small>
                </div>
                <div class="fw-bold small mb-1"><?= e($item['nama_alat']) ?></div>
                <div class="font-monospace text-body-secondary mb-2" style="font-size: 0.75rem;"><?= e($item['kode_alat']) ?></div>
                <a href="<?= e(url('peminjam/katalog.php?q=' . urlencode((string)$item['kode_alat']))) ?>"
                   class="btn btn-outline-primary btn-sm mt-auto w-100">
                  <i class="bi bi-send me-1"></i> Pinjam
                </a>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
