<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authUser = requireRole(['admin']);
$pdo = getDB();

$q = trim((string)($_GET['q'] ?? ''));
$fStart = (string)($_GET['start_date'] ?? '');
$fEnd = (string)($_GET['end_date'] ?? '');

$conds = [];
$params = [];
if ($q !== '') {
    $conds[] = '(l.aktivitas LIKE ? OR l.keterangan LIKE ? OR u.nama_lengkap LIKE ? OR u.username LIKE ?)';
    $like = "%{$q}%";
    array_push($params, $like, $like, $like, $like);
}
if ($fStart !== '') {
    $conds[] = 'DATE(l.waktu) >= ?';
    $params[] = $fStart;
}
if ($fEnd !== '') {
    $conds[] = 'DATE(l.waktu) <= ?';
    $params[] = $fEnd;
}
$where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM log_aktivitas l LEFT JOIN users u ON u.id_user = l.id_user {$where}");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();

$meta = parsePagination($total, 15);
$stmt = $pdo->prepare(
    "SELECT l.id_log, l.aktivitas, l.keterangan, l.waktu, u.nama_lengkap, u.username
     FROM log_aktivitas l
     LEFT JOIN users u ON u.id_user = l.id_user
     {$where}
     ORDER BY l.waktu DESC, l.id_log DESC
     LIMIT ? OFFSET ?"
);
$stmt->execute(array_merge($params, [$meta['per_page'], $meta['offset']]));
$rows = $stmt->fetchAll();

$pageTitle = 'Log Aktivitas';
$activeMenu = 'log';
require __DIR__ . '/../includes/header.php';
?>

<div class="mb-3">
  <h2 class="h5 fw-bold mb-0">Log Aktivitas Sistem</h2>
  <small class="text-body-secondary">Catatan audit otomatis dari trigger database (baca saja)</small>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-body">
    <form method="get" class="row g-2 mb-3">
      <div class="col-md-4">
        <div class="input-group input-group-sm">
          <span class="input-group-text"><i class="bi bi-search"></i></span>
          <input type="search" name="q" value="<?= e($q) ?>" class="form-control"
                 placeholder="Cari aktivitas, keterangan, pengguna..." aria-label="Cari log">
        </div>
      </div>
      <div class="col-6 col-md-3">
        <input type="date" name="start_date" value="<?= e($fStart) ?>" class="form-control form-control-sm" aria-label="Tanggal mulai">
      </div>
      <div class="col-6 col-md-3">
        <input type="date" name="end_date" value="<?= e($fEnd) ?>" class="form-control form-control-sm" aria-label="Tanggal akhir">
      </div>
      <div class="col-md-2 d-grid">
        <button type="submit" class="btn btn-outline-secondary btn-sm">Filter</button>
      </div>
    </form>

    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 table-mobile-cards">
        <thead class="table-light small">
          <tr>
            <th>Waktu</th>
            <th>Aktivitas</th>
            <th>Pengguna</th>
            <th>Keterangan</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($rows)): ?>
            <tr><td colspan="4" class="text-center text-body-secondary py-4 small">Tidak ada log aktivitas.</td></tr>
          <?php else: ?>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td data-label="Waktu" class="small text-nowrap"><?= e(formatWaktu($r['waktu'])) ?></td>
                <td data-label="Aktivitas"><span class="badge text-bg-primary"><?= e($r['aktivitas']) ?></span></td>
                <td data-label="Pengguna" class="small">
                  <?= $r['nama_lengkap'] ? e($r['nama_lengkap']) . ' (@' . e($r['username']) . ')' : '<span class="text-body-secondary">Sistem</span>' ?>
                </td>
                <td data-label="Keterangan" class="small"><?= e($r['keterangan']) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?= renderPagination($meta, ['q' => $q, 'start_date' => $fStart, 'end_date' => $fEnd]) ?>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
