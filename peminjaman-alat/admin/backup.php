<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authUser = requireRole(['admin']);
$pdo = getDB();

$tablesOrder = ['kategori', 'users', 'alat', 'peminjaman', 'pengembalian', 'log_aktivitas'];

// Handle POST Download Backup
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfOrRedirect('admin/backup.php');
    $format = (string)($_POST['format'] ?? 'sql');

    try {
        // Catat di log_aktivitas
        $logStmt = $pdo->prepare('INSERT INTO log_aktivitas (id_user, aktivitas, keterangan) VALUES (?, ?, ?)');
        $logStmt->execute([
            (int)$authUser['id_user'],
            'BACKUP DATABASE',
            'Admin mengunduh backup database format ' . strtoupper($format),
        ]);

        if ($format === 'json') {
            $dump = [
                'database' => DB_NAME,
                'exported_at' => date('c'),
                'exported_by' => $authUser['username'],
                'tables' => [],
            ];
            foreach ($tablesOrder as $tbl) {
                $dump['tables'][$tbl] = $pdo->query("SELECT * FROM `{$tbl}`")->fetchAll();
            }

            $filename = 'backup-' . DB_NAME . '-' . date('Ymd-His') . '.json';
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            echo json_encode($dump, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Format SQL
        $out = "-- Backup Database: " . DB_NAME . "\n";
        $out .= "-- Waktu Export: " . date('Y-m-d H:i:s') . "\n";
        $out .= "-- Diekspor oleh: " . $authUser['username'] . "\n\n";
        $out .= "SET FOREIGN_KEY_CHECKS = 0;\n";
        $out .= "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n";
        $out .= "START TRANSACTION;\n\n";

        foreach ($tablesOrder as $tbl) {
            $createRow = $pdo->query("SHOW CREATE TABLE `{$tbl}`")->fetch();
            $createSql = $createRow['Create Table'] ?? '';
            if ($createSql !== '') {
                $out .= "-- --------------------------------------------------------\n";
                $out .= "-- Struktur tabel `{$tbl}`\n";
                $out .= "-- --------------------------------------------------------\n";
                $out .= "DROP TABLE IF EXISTS `{$tbl}`;\n";
                $out .= $createSql . ";\n\n";
            }

            $rows = $pdo->query("SELECT * FROM `{$tbl}`")->fetchAll();
            if (!empty($rows)) {
                $cols = array_keys($rows[0]);
                $colList = implode('`, `', $cols);
                $out .= "-- Data tabel `{$tbl}` (" . count($rows) . " baris)\n";
                foreach ($rows as $row) {
                    $vals = [];
                    foreach ($cols as $c) {
                        $val = $row[$c];
                        $vals[] = $val === null ? 'NULL' : $pdo->quote((string)$val);
                    }
                    $out .= "INSERT INTO `{$tbl}` (`{$colList}`) VALUES (" . implode(', ', $vals) . ");\n";
                }
                $out .= "\n";
            }
        }

        $out .= "COMMIT;\n";
        $out .= "SET FOREIGN_KEY_CHECKS = 1;\n";

        $filename = 'backup-' . DB_NAME . '-' . date('Ymd-His') . '.sql';
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo $out;
        exit;
    } catch (PDOException $e) {
        setFlash('danger', formatDbException($e));
        redirect('admin/backup.php');
    }
}

// Ringkasan jumlah baris tiap tabel
$tableStats = [];
$totalRows = 0;
foreach ($tablesOrder as $tbl) {
    $cnt = (int)$pdo->query("SELECT COUNT(*) FROM `{$tbl}`")->fetchColumn();
    $tableStats[] = ['name' => $tbl, 'rows' => $cnt];
    $totalRows += $cnt;
}

// Riwayat backup terakhir dari log_aktivitas
$backupLogs = $pdo->query("
    SELECT l.waktu, l.keterangan, u.nama_lengkap, u.username
    FROM log_aktivitas l
    LEFT JOIN users u ON u.id_user = l.id_user
    WHERE l.aktivitas = 'BACKUP DATABASE'
    ORDER BY l.waktu DESC, l.id_log DESC
    LIMIT 10
")->fetchAll();

$pageTitle = 'Backup Database';
$activeMenu = 'backup';
require __DIR__ . '/../includes/header.php';
?>

<div class="mb-3">
  <h2 class="h5 fw-bold mb-0">Backup Data &amp; Database</h2>
  <small class="text-body-secondary">Unduh cadangan lengkap database <code><?= e(DB_NAME) ?></code> dalam format SQL atau JSON</small>
</div>

<div class="row g-3 mb-4">
  <div class="col-md-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body d-flex flex-column">
        <div class="d-flex align-items-center gap-3 mb-3">
          <div class="stat-icon bg-primary-subtle text-primary"><i class="bi bi-filetype-sql"></i></div>
          <div>
            <h3 class="h6 fw-bold mb-0">Backup SQL (.sql)</h3>
            <small class="text-body-secondary">Struktur tabel + seluruh data, siap di-import ulang ke phpMyAdmin/MariaDB</small>
          </div>
        </div>
        <form method="post" action="<?= e(url('admin/backup.php')) ?>" class="mt-auto" data-ajax-form="true">
          <?= csrfField() ?>
          <input type="hidden" name="format" value="sql">
          <button type="submit" class="btn btn-primary btn-sm w-100">
            <i class="bi bi-download me-1"></i> Unduh Backup SQL
          </button>
        </form>
      </div>
    </div>
  </div>

  <div class="col-md-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body d-flex flex-column">
        <div class="d-flex align-items-center gap-3 mb-3">
          <div class="stat-icon bg-success-subtle text-success"><i class="bi bi-filetype-json"></i></div>
          <div>
            <h3 class="h6 fw-bold mb-0">Backup JSON (.json)</h3>
            <small class="text-body-secondary">Arsip seluruh isi tabel dalam format JSON terstruktur</small>
          </div>
        </div>
        <form method="post" action="<?= e(url('admin/backup.php')) ?>" class="mt-auto" data-ajax-form="true">
          <?= csrfField() ?>
          <input type="hidden" name="format" value="json">
          <button type="submit" class="btn btn-outline-success btn-sm w-100">
            <i class="bi bi-download me-1"></i> Unduh Backup JSON
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
        <span class="fw-semibold small"><i class="bi bi-table me-1 text-primary"></i> Ringkasan Tabel</span>
        <span class="badge text-bg-secondary"><?= $totalRows ?> total baris</span>
      </div>
      <div class="card-body p-0">
        <table class="table table-sm table-hover mb-0">
          <thead class="table-light small">
            <tr>
              <th class="ps-3">Nama Tabel</th>
              <th class="text-end pe-3">Jumlah Baris</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($tableStats as $ts): ?>
              <tr>
                <td class="ps-3 font-monospace small"><?= e($ts['name']) ?></td>
                <td class="text-end pe-3 fw-semibold small"><?= (int)$ts['rows'] ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-transparent fw-semibold small">
        <i class="bi bi-clock-history me-1 text-info"></i> Riwayat Backup Terakhir
      </div>
      <div class="list-group list-group-flush">
        <?php if (empty($backupLogs)): ?>
          <div class="p-4 text-center text-body-secondary small">Belum ada riwayat backup.</div>
        <?php else: ?>
          <?php foreach ($backupLogs as $bl): ?>
            <div class="list-group-item small">
              <div class="d-flex justify-content-between">
                <span class="fw-semibold"><?= e($bl['keterangan']) ?></span>
                <span class="text-body-secondary"><?= e(formatWaktu($bl['waktu'])) ?></span>
              </div>
              <div class="text-body-secondary">Oleh: <?= e($bl['nama_lengkap'] ?? 'Admin') ?> (@<?= e($bl['username'] ?? '') ?>)</div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
