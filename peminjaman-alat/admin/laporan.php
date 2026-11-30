<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authUser = requireRole(['admin']);
$pdo = getDB();

$fStatus = (string)($_GET['status'] ?? '');
$fStart = (string)($_GET['start_date'] ?? '');
$fEnd = (string)($_GET['end_date'] ?? '');
$isCsv = isset($_GET['export']) && $_GET['export'] === 'csv';

// Cek apakah view v_laporan_peminjaman tersedia di database
$hasViewStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'v_laporan_peminjaman'"
);
$hasViewStmt->execute([DB_NAME]);
$hasLaporanView = (int)$hasViewStmt->fetchColumn() > 0;

$conds = [];
$params = [];
if (in_array($fStatus, ['menunggu', 'disetujui', 'ditolak', 'dikembalikan'], true)) {
    $conds[] = 'status = ?';
    $params[] = $fStatus;
}
if ($fStart !== '') {
    $conds[] = 'tgl_pinjam >= ?';
    $params[] = $fStart;
}
if ($fEnd !== '') {
    $conds[] = 'tgl_pinjam <= ?';
    $params[] = $fEnd;
}
$where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';

$baseSql = $hasLaporanView
    ? 'SELECT * FROM v_laporan_peminjaman'
    : "SELECT p.id_peminjaman, p.tgl_pengajuan, p.tgl_pinjam, p.tgl_kembali_rencana,
              p.jumlah, p.status, u.nama_lengkap AS nama_peminjam, u.username,
              a.kode_alat, a.nama_alat, k.nama_kategori,
              pg.tgl_kembali AS tgl_kembali_aktual,
              COALESCE(pg.hari_terlambat, 0) AS hari_terlambat,
              COALESCE(pg.denda, 0) AS denda
       FROM peminjaman p
       JOIN users u ON u.id_user = p.id_user
       JOIN alat a ON a.id_alat = p.id_alat
       JOIN kategori k ON k.id_kategori = a.id_kategori
       LEFT JOIN pengembalian pg ON pg.id_peminjaman = p.id_peminjaman";

if ($isCsv) {
    $stmt = $pdo->prepare("SELECT * FROM ({$baseSql}) AS lap {$where} ORDER BY tgl_pinjam DESC, id_peminjaman DESC");
    $stmt->execute($params);
    $csvRows = $stmt->fetchAll();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan-peminjaman-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['ID', 'Peminjam', 'Kode Alat', 'Nama Alat', 'Kategori', 'Jumlah', 'Tgl Pinjam', 'Rencana Kembali', 'Tgl Kembali Aktual', 'Status', 'Hari Terlambat', 'Denda']);
    foreach ($csvRows as $r) {
        fputcsv($out, [
            $r['id_peminjaman'],
            $r['nama_peminjam'],
            $r['kode_alat'],
            $r['nama_alat'],
            $r['nama_kategori'],
            $r['jumlah'],
            $r['tgl_pinjam'],
            $r['tgl_kembali_rencana'],
            $r['tgl_kembali_aktual'] ?? '-',
            $r['status'],
            $r['hari_terlambat'] ?? 0,
            $r['denda'] ?? 0,
        ]);
    }
    fclose($out);
    exit;
}

$sumStmt = $pdo->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(denda), 0) AS total_denda FROM ({$baseSql}) AS lap {$where}");
$sumStmt->execute($params);
$summary = $sumStmt->fetch();

$meta = parsePagination((int)$summary['total'], 15);
$stmt = $pdo->prepare(
    "SELECT * FROM ({$baseSql}) AS lap {$where} ORDER BY tgl_pinjam DESC, id_peminjaman DESC LIMIT ? OFFSET ?"
);
$stmt->execute(array_merge($params, [$meta['per_page'], $meta['offset']]));
$rows = $stmt->fetchAll();

$pageTitle = 'Laporan Peminjaman';
$activeMenu = 'laporan';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h2 class="h5 fw-bold mb-0">Laporan Peminjaman &amp; Denda</h2>
    <small class="text-body-secondary">Rekapitulasi transaksi dan total denda laboratorium RPL</small>
  </div>
  <div class="d-flex gap-2 no-print">
    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()">
      <i class="bi bi-printer me-1"></i> Cetak
    </button>
    <a href="?<?= e(http_build_query(['status' => $fStatus, 'start_date' => $fStart, 'end_date' => $fEnd, 'export' => 'csv'])) ?>"
       class="btn btn-primary btn-sm">
      <i class="bi bi-download me-1"></i> Ekspor CSV
    </a>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-sm-6">
    <div class="card border-0 shadow-sm">
      <div class="card-body">
        <div class="text-body-secondary small">Total Transaksi (Periode Terfilter)</div>
        <div class="fs-4 fw-bold"><?= (int)($summary['total'] ?? 0) ?></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6">
    <div class="card border-0 shadow-sm">
      <div class="card-body">
        <div class="text-body-secondary small">Total Denda (Periode Terfilter)</div>
        <div class="fs-4 fw-bold text-danger"><?= e(formatRupiah($summary['total_denda'] ?? 0)) ?></div>
      </div>
    </div>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-body">
    <form method="get" class="row g-2 mb-3 no-print">
      <div class="col-md-3">
        <select name="status" class="form-select form-select-sm" aria-label="Filter status">
          <option value="">Semua Status</option>
          <option value="menunggu" <?= $fStatus === 'menunggu' ? 'selected' : '' ?>>Menunggu</option>
          <option value="disetujui" <?= $fStatus === 'disetujui' ? 'selected' : '' ?>>Disetujui</option>
          <option value="dikembalikan" <?= $fStatus === 'dikembalikan' ? 'selected' : '' ?>>Dikembalikan</option>
          <option value="ditolak" <?= $fStatus === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
        </select>
      </div>
      <div class="col-6 col-md-3">
        <input type="date" name="start_date" value="<?= e($fStart) ?>" class="form-control form-control-sm" aria-label="Periode mulai">
      </div>
      <div class="col-6 col-md-3">
        <input type="date" name="end_date" value="<?= e($fEnd) ?>" class="form-control form-control-sm" aria-label="Periode akhir">
      </div>
      <div class="col-md-3 d-grid">
        <button type="submit" class="btn btn-outline-secondary btn-sm">Terapkan Filter</button>
      </div>
    </form>

    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 table-mobile-cards">
        <thead class="table-light small">
          <tr>
            <th>ID</th>
            <th>Peminjam</th>
            <th>Alat</th>
            <th>Tgl Pinjam</th>
            <th>Tgl Kembali</th>
            <th>Status</th>
            <th class="text-end">Denda</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($rows)): ?>
            <tr><td colspan="7" class="text-center text-body-secondary py-4 small">Tidak ada data laporan pada periode ini.</td></tr>
          <?php else: ?>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td data-label="ID" class="font-monospace small">#<?= (int)$r['id_peminjaman'] ?></td>
                <td data-label="Peminjam" class="small fw-semibold"><?= e($r['nama_peminjam']) ?></td>
                <td data-label="Alat" class="small"><?= e($r['nama_alat']) ?> (<?= (int)$r['jumlah'] ?>x)</td>
                <td data-label="Tgl Pinjam" class="small"><?= e(formatTanggal($r['tgl_pinjam'])) ?></td>
                <td data-label="Tgl Kembali" class="small">
                  <?= e(formatTanggal($r['tgl_kembali_aktual'] ?? $r['tgl_kembali_rencana'])) ?>
                </td>
                <td data-label="Status">
                  <span class="badge <?= e(statusBadgeClass($r['status'])) ?> text-capitalize"><?= e($r['status']) ?></span>
                </td>
                <td data-label="Denda" class="text-end fw-semibold <?= (float)$r['denda'] > 0 ? 'text-danger' : '' ?>">
                  <?= e(formatRupiah($r['denda'])) ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?= renderPagination($meta, ['status' => $fStatus, 'start_date' => $fStart, 'end_date' => $fEnd]) ?>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
