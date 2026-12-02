<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authUser = requireRole(['peminjam']);
$pdo = getDB();
$userId = (int)$authUser['id_user'];

$fStatus = (string)($_GET['status'] ?? '');
$conds = ['p.id_user = ?'];
$params = [$userId];

if ($fStatus === 'terlambat') {
    $conds[] = "p.status = 'disetujui' AND p.tgl_kembali_rencana < CURDATE()";
} elseif (in_array($fStatus, ['menunggu', 'disetujui', 'ditolak', 'dikembalikan'], true)) {
    $conds[] = 'p.status = ?';
    $params[] = $fStatus;
}
$where = 'WHERE ' . implode(' AND ', $conds);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM peminjaman p {$where}");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();

$meta = parsePagination($total, 10);
$stmt = $pdo->prepare("
    SELECT p.id_peminjaman, p.jumlah, p.tgl_pengajuan, p.tgl_pinjam, p.tgl_kembali_rencana,
           p.status, p.catatan, a.kode_alat, a.nama_alat,
           pg.tgl_kembali AS tgl_kembali_aktual, pg.kondisi_kembali,
           COALESCE(pg.hari_terlambat, 0) AS hari_terlambat,
           COALESCE(pg.denda, 0) AS denda,
           CASE WHEN p.status = 'disetujui' AND p.tgl_kembali_rencana < CURDATE() THEN 1 ELSE 0 END AS is_terlambat
    FROM peminjaman p
    JOIN alat a ON a.id_alat = p.id_alat
    LEFT JOIN pengembalian pg ON pg.id_peminjaman = p.id_peminjaman
    {$where}
    ORDER BY p.tgl_pengajuan DESC, p.id_peminjaman DESC
    LIMIT ? OFFSET ?
");
$stmt->execute(array_merge($params, [$meta['per_page'], $meta['offset']]));
$rows = $stmt->fetchAll();

$pageTitle = 'Riwayat Peminjaman';
$activeMenu = 'riwayat';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h2 class="h5 fw-bold mb-0">Riwayat Peminjaman Anda</h2>
    <small class="text-body-secondary">Daftar pengajuan, status persetujuan, dan denda keterlambatan</small>
  </div>
  <a href="<?= e(url('peminjam/katalog.php')) ?>" class="btn btn-primary btn-sm">
    <i class="bi bi-plus-lg me-1"></i> Ajukan Baru
  </a>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-body">
    <form method="get" class="row g-2 mb-3">
      <div class="col-8 col-md-4">
        <select name="status" class="form-select form-select-sm" aria-label="Filter status">
          <option value="">Semua Status</option>
          <option value="menunggu" <?= $fStatus === 'menunggu' ? 'selected' : '' ?>>Menunggu</option>
          <option value="disetujui" <?= $fStatus === 'disetujui' ? 'selected' : '' ?>>Disetujui</option>
          <option value="terlambat" <?= $fStatus === 'terlambat' ? 'selected' : '' ?>>Terlambat</option>
          <option value="dikembalikan" <?= $fStatus === 'dikembalikan' ? 'selected' : '' ?>>Dikembalikan</option>
          <option value="ditolak" <?= $fStatus === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
        </select>
      </div>
      <div class="col-4 col-md-2 d-grid">
        <button type="submit" class="btn btn-outline-secondary btn-sm">Filter</button>
      </div>
    </form>

    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 table-mobile-cards">
        <thead class="table-light small">
          <tr>
            <th>ID</th>
            <th>Alat</th>
            <th>Jadwal Pinjam</th>
            <th>Status</th>
            <th>Pengembalian / Denda</th>
            <th>Catatan</th>
            <th class="text-end">Nota</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($rows)): ?>
            <tr><td colspan="7" class="text-center text-body-secondary py-4 small">Belum ada riwayat peminjaman.</td></tr>
          <?php else: ?>
            <?php foreach ($rows as $r): ?>
              <?php $late = (int)$r['is_terlambat'] === 1; ?>
              <tr class="<?= $late ? 'row-terlambat' : '' ?>">
                <td data-label="ID" class="font-monospace small">#<?= (int)$r['id_peminjaman'] ?></td>
                <td data-label="Alat">
                  <div class="fw-semibold small"><?= e($r['nama_alat']) ?></div>
                  <small class="text-body-secondary"><?= e($r['kode_alat']) ?> • <?= (int)$r['jumlah'] ?> unit</small>
                </td>
                <td data-label="Jadwal" class="small">
                  <div><?= e(formatTanggal($r['tgl_pinjam'])) ?></div>
                  <small class="text-body-secondary">s/d <?= e(formatTanggal($r['tgl_kembali_rencana'])) ?></small>
                </td>
                <td data-label="Status">
                  <span class="badge <?= e(statusBadgeClass($r['status'])) ?> text-capitalize"><?= e($r['status']) ?></span>
                  <?php if ($late): ?>
                    <span class="badge text-bg-danger ms-1">Terlambat</span>
                  <?php endif; ?>
                </td>
                <td data-label="Pengembalian" class="small">
                  <?php if ($r['tgl_kembali_aktual']): ?>
                    <div>Kembali: <?= e(formatTanggal($r['tgl_kembali_aktual'])) ?></div>
                    <?php if ((float)$r['denda'] > 0): ?>
                      <span class="text-danger fw-semibold">Denda: <?= e(formatRupiah($r['denda'])) ?> (<?= (int)$r['hari_terlambat'] ?> hari)</span>
                    <?php else: ?>
                      <span class="text-success">Tepat waktu</span>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="text-body-secondary">-</span>
                  <?php endif; ?>
                </td>
                <td data-label="Catatan" class="small"><?= $r['catatan'] ? e($r['catatan']) : '-' ?></td>
                <td data-label="Nota" class="text-end">
                  <a href="<?= e(url('admin/struk_peminjaman.php?id=' . (int)$r['id_peminjaman'])) ?>"
                     target="_blank" class="btn btn-outline-info btn-sm" title="Cetak Struk Nota">
                    <i class="bi bi-receipt"></i>
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?= renderPagination($meta, ['status' => $fStatus]) ?>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
