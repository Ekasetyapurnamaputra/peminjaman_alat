<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authUser = requireRole(['admin']);
$pdo = getDB();

// Ringkasan
$alatSum = $pdo->query('SELECT COUNT(*) AS total_alat, COALESCE(SUM(stok), 0) AS total_stok FROM alat')->fetch();
$pinjamSum = $pdo->query("
    SELECT
      SUM(CASE WHEN status = 'menunggu' THEN 1 ELSE 0 END) AS menunggu,
      SUM(CASE WHEN status = 'disetujui' THEN 1 ELSE 0 END) AS sedang_dipinjam,
      SUM(CASE WHEN status = 'disetujui' AND tgl_kembali_rencana < CURDATE() THEN 1 ELSE 0 END) AS terlambat
    FROM peminjaman
")->fetch();
$dendaSum = $pdo->query('SELECT COALESCE(SUM(denda), 0) AS total_denda FROM pengembalian')->fetch();

// Tren 30 hari
$trendRows = $pdo->query("
    SELECT DATE_FORMAT(tgl_pengajuan, '%Y-%m-%d') AS tgl, COUNT(*) AS total
    FROM peminjaman
    WHERE tgl_pengajuan >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
    GROUP BY DATE_FORMAT(tgl_pengajuan, '%Y-%m-%d')
")->fetchAll();
$trendMap = [];
foreach ($trendRows as $tr) {
    $trendMap[$tr['tgl']] = (int)$tr['total'];
}
$chartLabels = [];
$chartValues = [];
for ($i = 29; $i >= 0; $i--) {
    $ts = strtotime("-{$i} days");
    $key = date('Y-m-d', $ts);
    $chartLabels[] = date('d/m', $ts);
    $chartValues[] = $trendMap[$key] ?? 0;
}

// 5 Alat terpopuler
$popRows = $pdo->query("
    SELECT a.nama_alat, COALESCE(SUM(p.jumlah), 0) AS total_unit
    FROM peminjaman p
    JOIN alat a ON a.id_alat = p.id_alat
    GROUP BY a.id_alat, a.nama_alat
    ORDER BY total_unit DESC
    LIMIT 5
")->fetchAll();
$popLabels = array_column($popRows, 'nama_alat');
$popValues = array_map('intval', array_column($popRows, 'total_unit'));

// Pengajuan menunggu
$pendingList = $pdo->query("
    SELECT p.id_peminjaman, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana,
           u.nama_lengkap AS nama_peminjam, u.username,
           a.nama_alat, a.stok AS stok_tersedia
    FROM peminjaman p
    JOIN users u ON u.id_user = p.id_user
    JOIN alat a ON a.id_alat = p.id_alat
    WHERE p.status = 'menunggu'
    ORDER BY p.tgl_pengajuan ASC
    LIMIT 10
")->fetchAll();

// Aktivitas terbaru
$recentLogs = $pdo->query("
    SELECT l.aktivitas, l.keterangan, l.waktu, u.nama_lengkap, u.username
    FROM log_aktivitas l
    LEFT JOIN users u ON u.id_user = l.id_user
    ORDER BY l.waktu DESC, l.id_log DESC
    LIMIT 8
")->fetchAll();

$pageTitle = 'Dashboard Admin';
$activeMenu = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>

<div class="row g-3 mb-4">
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center justify-content-between gap-2">
        <div>
          <div class="text-body-secondary small">Total Alat</div>
          <div class="fs-4 fw-bold"><?= (int)($alatSum['total_alat'] ?? 0) ?></div>
        </div>
        <div class="stat-icon bg-primary-subtle text-primary"><i class="bi bi-tools"></i></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center justify-content-between gap-2">
        <div>
          <div class="text-body-secondary small">Stok Tersedia</div>
          <div class="fs-4 fw-bold"><?= (int)($alatSum['total_stok'] ?? 0) ?></div>
        </div>
        <div class="stat-icon bg-success-subtle text-success"><i class="bi bi-box-seam"></i></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center justify-content-between gap-2">
        <div>
          <div class="text-body-secondary small">Menunggu</div>
          <div class="fs-4 fw-bold" id="statMenunggu"><?= (int)($pinjamSum['menunggu'] ?? 0) ?></div>
        </div>
        <div class="stat-icon bg-warning-subtle text-warning"><i class="bi bi-hourglass-split"></i></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center justify-content-between gap-2">
        <div>
          <div class="text-body-secondary small">Dipinjam</div>
          <div class="fs-4 fw-bold" id="statDipinjam"><?= (int)($pinjamSum['sedang_dipinjam'] ?? 0) ?></div>
        </div>
        <div class="stat-icon bg-info-subtle text-info"><i class="bi bi-clipboard-check"></i></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center justify-content-between gap-2">
        <div>
          <div class="text-body-secondary small">Terlambat</div>
          <div class="fs-4 fw-bold text-danger"><?= (int)($pinjamSum['terlambat'] ?? 0) ?></div>
        </div>
        <div class="stat-icon bg-danger-subtle text-danger"><i class="bi bi-exclamation-triangle"></i></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center justify-content-between gap-2">
        <div class="min-w-0">
          <div class="text-body-secondary small">Total Denda</div>
          <div class="fs-6 fw-bold text-truncate"><?= e(formatRupiah($dendaSum['total_denda'] ?? 0)) ?></div>
        </div>
        <div class="stat-icon bg-secondary-subtle text-secondary"><i class="bi bi-cash-coin"></i></div>
      </div>
    </div>
  </div>
</div>

<!-- Charts -->
<div class="row g-3 mb-4">
  <div class="col-lg-7">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-transparent fw-semibold small">
        <i class="bi bi-graph-up me-1 text-primary"></i> Tren Peminjaman 30 Hari Terakhir
      </div>
      <div class="card-body">
        <canvas id="trendChart" height="120"></canvas>
      </div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-transparent fw-semibold small">
        <i class="bi bi-bar-chart me-1 text-info"></i> 5 Alat Terpopuler (Unit Dipinjam)
      </div>
      <div class="card-body">
        <?php if (empty($popLabels)): ?>
          <p class="text-body-secondary small text-center my-5">Belum ada data peminjaman.</p>
        <?php else: ?>
          <canvas id="popularChart" height="150"></canvas>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Pending & Recent Activity -->
<div class="row g-3">
  <div class="col-lg-7">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
        <span class="fw-semibold small"><i class="bi bi-clock-history me-1 text-warning"></i> Pengajuan Menunggu Persetujuan</span>
        <a href="<?= e(url('admin/peminjaman.php?status=menunggu')) ?>" class="btn btn-sm btn-link text-decoration-none p-0">Lihat Semua</a>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 table-mobile-cards" id="pendingTable">
            <thead class="table-light">
              <tr class="small">
                <th>Peminjam</th>
                <th>Alat</th>
                <th>Jadwal</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($pendingList)): ?>
                <tr id="emptyPendingRow">
                  <td colspan="4" class="text-center text-body-secondary py-4 small">Tidak ada pengajuan yang menunggu.</td>
                </tr>
              <?php else: ?>
                <?php foreach ($pendingList as $item): ?>
                  <tr id="pending-row-<?= (int)$item['id_peminjaman'] ?>">
                    <td data-label="Peminjam">
                      <div class="fw-semibold small"><?= e($item['nama_peminjam']) ?></div>
                      <small class="text-body-secondary">@<?= e($item['username']) ?></small>
                    </td>
                    <td data-label="Alat">
                      <div class="small"><?= e($item['nama_alat']) ?></div>
                      <small class="text-body-secondary"><?= (int)$item['jumlah'] ?> unit (stok: <?= (int)$item['stok_tersedia'] ?>)</small>
                    </td>
                    <td data-label="Jadwal" class="small">
                      <?= e(formatTanggal($item['tgl_pinjam'])) ?> - <?= e(formatTanggal($item['tgl_kembali_rencana'])) ?>
                    </td>
                    <td data-label="Aksi" class="text-end text-nowrap">
                      <button type="button" class="btn btn-success btn-sm btn-quick-approve"
                              data-id="<?= (int)$item['id_peminjaman'] ?>">
                        <i class="bi bi-check-lg"></i> Setujui
                      </button>
                      <button type="button" class="btn btn-danger btn-sm btn-quick-reject"
                              data-id="<?= (int)$item['id_peminjaman'] ?>"
                              data-nama="<?= e($item['nama_peminjam']) ?>"
                              data-alat="<?= e($item['nama_alat']) ?>">
                        <i class="bi bi-x-lg"></i> Tolak
                      </button>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
        <span class="fw-semibold small"><i class="bi bi-activity me-1 text-primary"></i> Aktivitas Terbaru</span>
        <a href="<?= e(url('admin/log_aktivitas.php')) ?>" class="btn btn-sm btn-link text-decoration-none p-0">Lihat Log</a>
      </div>
      <div class="list-group list-group-flush">
        <?php if (empty($recentLogs)): ?>
          <div class="p-4 text-center text-body-secondary small">Belum ada catatan aktivitas.</div>
        <?php else: ?>
          <?php foreach ($recentLogs as $log): ?>
            <div class="list-group-item">
              <div class="d-flex justify-content-between align-items-center gap-2">
                <span class="badge text-bg-primary"><?= e($log['aktivitas']) ?></span>
                <small class="text-body-secondary"><?= e(formatWaktu($log['waktu'])) ?></small>
              </div>
              <div class="small mt-1"><?= e($log['keterangan']) ?></div>
              <?php if (!empty($log['nama_lengkap'])): ?>
                <small class="text-body-secondary">Oleh: <?= e($log['nama_lengkap']) ?></small>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Modal Tolak Cepat -->
<div class="modal fade" id="quickRejectModal" tabindex="-1" aria-labelledby="quickRejectLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" id="quickRejectForm" data-ajax-form="true">
      <div class="modal-header">
        <h2 class="modal-title h6 fw-bold" id="quickRejectLabel">Tolak Pengajuan Peminjaman</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <p class="small text-body-secondary mb-2" id="quickRejectInfo"></p>
        <input type="hidden" id="quickRejectId">
        <div class="mb-2">
          <label for="quickRejectNote" class="form-label small fw-semibold">Catatan Penolakan <span class="text-danger">*</span></label>
          <textarea class="form-control" id="quickRejectNote" rows="3" required minlength="3"
                    placeholder="Tuliskan alasan penolakan..."></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-danger btn-sm" id="quickRejectSubmit">Tolak Pengajuan</button>
      </div>
    </form>
  </div>
</div>

<?php
$trendLabelsJson = json_encode($chartLabels, JSON_UNESCAPED_UNICODE);
$trendValuesJson = json_encode($chartValues);
$popLabelsJson = json_encode($popLabels, JSON_UNESCAPED_UNICODE);
$popValuesJson = json_encode($popValues);
$apiAksiUrl = json_encode(url('api/peminjaman_aksi.php'));

$pageScripts = <<<HTML
<script>
(function () {
  var trendCtx = document.getElementById('trendChart');
  if (trendCtx && window.Chart) {
    new Chart(trendCtx, {
      type: 'line',
      data: {
        labels: {$trendLabelsJson},
        datasets: [{
          label: 'Pengajuan Peminjaman',
          data: {$trendValuesJson},
          borderColor: '#0d6efd',
          backgroundColor: 'rgba(13, 110, 253, 0.15)',
          fill: true,
          tension: 0.3
        }]
      },
      options: {
        responsive: true,
        plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
      }
    });
  }

  var popCtx = document.getElementById('popularChart');
  if (popCtx && window.Chart) {
    new Chart(popCtx, {
      type: 'bar',
      data: {
        labels: {$popLabelsJson},
        datasets: [{
          label: 'Unit Dipinjam',
          data: {$popValuesJson},
          backgroundColor: '#0dcaf0',
          borderRadius: 6
        }]
      },
      options: {
        indexAxis: 'y',
        responsive: true,
        plugins: { legend: { display: false } },
        scales: { x: { beginAtZero: true, ticks: { precision: 0 } } }
      }
    });
  }

  var apiUrl = {$apiAksiUrl};
  function removePendingRow(id) {
    var row = document.getElementById('pending-row-' + id);
    if (row) row.remove();
    var mEl = document.getElementById('statMenunggu');
    if (mEl) mEl.textContent = Math.max(0, parseInt(mEl.textContent || '0', 10) - 1);
  }

  document.querySelectorAll('.btn-quick-approve').forEach(function (btn) {
    btn.addEventListener('click', async function () {
      var id = btn.dataset.id;
      btn.disabled = true;
      try {
        var res = await AppHelper.postJson(apiUrl, { aksi: 'setujui', id_peminjaman: id });
        AppHelper.showToast(res.message, 'success');
        removePendingRow(id);
        var dEl = document.getElementById('statDipinjam');
        if (dEl) dEl.textContent = parseInt(dEl.textContent || '0', 10) + 1;
      } catch (err) {
        AppHelper.showToast(err.message, 'danger');
        btn.disabled = false;
      }
    });
  });

  var rejectModalEl = document.getElementById('quickRejectModal');
  var rejectModal = rejectModalEl ? new bootstrap.Modal(rejectModalEl) : null;
  document.querySelectorAll('.btn-quick-reject').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('quickRejectId').value = btn.dataset.id;
      document.getElementById('quickRejectInfo').textContent =
        'Menolak pengajuan ' + btn.dataset.alat + ' oleh ' + btn.dataset.nama + '.';
      document.getElementById('quickRejectNote').value = '';
      rejectModal.show();
    });
  });

  var rejectForm = document.getElementById('quickRejectForm');
  if (rejectForm) {
    rejectForm.addEventListener('submit', async function (e) {
      e.preventDefault();
      var submitBtn = document.getElementById('quickRejectSubmit');
      var id = document.getElementById('quickRejectId').value;
      var catatan = document.getElementById('quickRejectNote').value.trim();
      submitBtn.disabled = true;
      try {
        var res = await AppHelper.postJson(apiUrl, { aksi: 'tolak', id_peminjaman: id, catatan: catatan });
        AppHelper.showToast(res.message, 'success');
        rejectModal.hide();
        removePendingRow(id);
      } catch (err) {
        AppHelper.showToast(err.message, 'danger');
      } finally {
        submitBtn.disabled = false;
      }
    });
  }
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
?>
