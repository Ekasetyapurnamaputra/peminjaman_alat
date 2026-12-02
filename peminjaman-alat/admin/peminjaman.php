<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authUser = requireRole(['admin']);
$pdo = getDB();

$q = trim((string)($_GET['q'] ?? ''));
$fStatus = (string)($_GET['status'] ?? '');
$fStart = (string)($_GET['start_date'] ?? '');
$fEnd = (string)($_GET['end_date'] ?? '');

$conds = [];
$params = [];

if ($q !== '') {
    $conds[] = '(u.nama_lengkap LIKE ? OR u.username LIKE ? OR a.nama_alat LIKE ? OR a.kode_alat LIKE ?)';
    $like = "%{$q}%";
    array_push($params, $like, $like, $like, $like);
}
if ($fStatus === 'terlambat') {
    $conds[] = "p.status = 'disetujui' AND p.tgl_kembali_rencana < CURDATE()";
} elseif (in_array($fStatus, ['menunggu', 'disetujui', 'ditolak', 'dikembalikan'], true)) {
    $conds[] = 'p.status = ?';
    $params[] = $fStatus;
}
if ($fStart !== '') {
    $conds[] = 'p.tgl_pinjam >= ?';
    $params[] = $fStart;
}
if ($fEnd !== '') {
    $conds[] = 'p.tgl_pinjam <= ?';
    $params[] = $fEnd;
}

$where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';

$countStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM peminjaman p
     JOIN users u ON u.id_user = p.id_user
     JOIN alat a ON a.id_alat = p.id_alat
     {$where}"
);
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();

$meta = parsePagination($total, 10);
$stmt = $pdo->prepare(
    "SELECT p.id_peminjaman, p.jumlah, p.tgl_pengajuan, p.tgl_pinjam, p.tgl_kembali_rencana,
            p.status, p.catatan, u.nama_lengkap AS nama_peminjam, u.username,
            a.kode_alat, a.nama_alat,
            CASE WHEN p.status = 'disetujui' AND p.tgl_kembali_rencana < CURDATE() THEN 1 ELSE 0 END AS is_terlambat
     FROM peminjaman p
     JOIN users u ON u.id_user = p.id_user
     JOIN alat a ON a.id_alat = p.id_alat
     {$where}
     ORDER BY p.tgl_pengajuan DESC, p.id_peminjaman DESC
     LIMIT ? OFFSET ?"
);
$stmt->execute(array_merge($params, [$meta['per_page'], $meta['offset']]));
$rows = $stmt->fetchAll();

$pageTitle = 'Kelola Peminjaman';
$activeMenu = 'peminjaman';
require __DIR__ . '/../includes/header.php';
?>

<div class="mb-3">
  <h2 class="h5 fw-bold mb-0">Daftar Peminjaman &amp; Pengembalian</h2>
  <small class="text-body-secondary">Setujui, tolak, atau proses pengembalian melalui stored procedure database</small>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-body">
    <form method="get" class="row g-2 mb-3">
      <div class="col-md-3">
        <div class="input-group input-group-sm">
          <span class="input-group-text"><i class="bi bi-search"></i></span>
          <input type="search" class="form-control" id="searchPinjam" name="q" value="<?= e($q) ?>"
                 placeholder="Cari peminjam atau alat..." aria-label="Cari peminjaman">
        </div>
      </div>
      <div class="col-6 col-md-3">
        <select name="status" id="filterStatusPinjam" class="form-select form-select-sm" aria-label="Filter status">
          <option value="">Semua Status</option>
          <option value="menunggu" <?= $fStatus === 'menunggu' ? 'selected' : '' ?>>Menunggu</option>
          <option value="disetujui" <?= $fStatus === 'disetujui' ? 'selected' : '' ?>>Disetujui</option>
          <option value="terlambat" <?= $fStatus === 'terlambat' ? 'selected' : '' ?>>Terlambat</option>
          <option value="dikembalikan" <?= $fStatus === 'dikembalikan' ? 'selected' : '' ?>>Dikembalikan</option>
          <option value="ditolak" <?= $fStatus === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <input type="date" name="start_date" id="filterStartPinjam" value="<?= e($fStart) ?>"
               class="form-control form-control-sm" aria-label="Dari tanggal pinjam">
      </div>
      <div class="col-6 col-md-2">
        <input type="date" name="end_date" id="filterEndPinjam" value="<?= e($fEnd) ?>"
               class="form-control form-control-sm" aria-label="Sampai tanggal pinjam">
      </div>
      <div class="col-6 col-md-2 d-grid">
        <button type="submit" class="btn btn-outline-secondary btn-sm">Filter</button>
      </div>
    </form>

    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 table-mobile-cards">
        <thead class="table-light small">
          <tr>
            <th>ID</th>
            <th>Peminjam</th>
            <th>Alat</th>
            <th>Jadwal</th>
            <th>Status</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody id="pinjamTbody">
          <?php if (empty($rows)): ?>
            <tr><td colspan="6" class="text-center text-body-secondary py-4 small">Tidak ada data peminjaman yang sesuai.</td></tr>
          <?php else: ?>
            <?php foreach ($rows as $r): ?>
              <?php $isLate = (int)$r['is_terlambat'] === 1; ?>
              <tr id="pinjam-row-<?= (int)$r['id_peminjaman'] ?>" class="<?= $isLate ? 'row-terlambat' : '' ?>">
                <td data-label="ID" class="font-monospace small">#<?= (int)$r['id_peminjaman'] ?></td>
                <td data-label="Peminjam">
                  <div class="fw-semibold small"><?= e($r['nama_peminjam']) ?></div>
                  <small class="text-body-secondary">@<?= e($r['username']) ?></small>
                </td>
                <td data-label="Alat">
                  <div class="small"><?= e($r['nama_alat']) ?></div>
                  <small class="text-body-secondary"><?= e($r['kode_alat']) ?> • <?= (int)$r['jumlah'] ?> unit</small>
                </td>
                <td data-label="Jadwal" class="small">
                  <div><?= e(formatTanggal($r['tgl_pinjam'])) ?></div>
                  <small class="text-body-secondary">s/d <?= e(formatTanggal($r['tgl_kembali_rencana'])) ?></small>
                </td>
                <td data-label="Status">
                  <span class="badge <?= e(statusBadgeClass($r['status'])) ?> text-capitalize status-badge"><?= e($r['status']) ?></span>
                  <?php if ($isLate): ?>
                    <span class="badge text-bg-danger ms-1">Terlambat</span>
                  <?php endif; ?>
                </td>
                <td data-label="Aksi" class="text-end text-nowrap">
                  <a href="<?= e(url('admin/struk_peminjaman.php?id=' . (int)$r['id_peminjaman'])) ?>"
                     target="_blank" class="btn btn-outline-info btn-sm" title="Cetak Struk Nota"
                     aria-label="Cetak struk peminjaman #<?= (int)$r['id_peminjaman'] ?>">
                    <i class="bi bi-receipt"></i>
                  </a>
                  <a href="<?= e(url('admin/cetak_label.php?id_peminjaman=' . (int)$r['id_peminjaman'])) ?>"
                     target="_blank" class="btn btn-outline-secondary btn-sm" title="Cetak Label Alat"
                     aria-label="Cetak label peminjaman #<?= (int)$r['id_peminjaman'] ?>">
                    <i class="bi bi-printer"></i>
                  </a>
                  <a href="<?= e(url('admin/peminjaman_detail.php?id=' . (int)$r['id_peminjaman'])) ?>"
                     class="btn btn-outline-secondary btn-sm" title="Detail" aria-label="Detail #<?= (int)$r['id_peminjaman'] ?>">
                    <i class="bi bi-eye"></i>
                  </a>
                  <?php if ($r['status'] === 'menunggu'): ?>
                    <button type="button" class="btn btn-success btn-sm btn-approve" data-id="<?= (int)$r['id_peminjaman'] ?>">
                      <i class="bi bi-check-lg"></i> Setujui
                    </button>
                    <button type="button" class="btn btn-danger btn-sm btn-reject"
                            data-id="<?= (int)$r['id_peminjaman'] ?>"
                            data-nama="<?= e($r['nama_peminjam']) ?>"
                            data-alat="<?= e($r['nama_alat']) ?>">
                      <i class="bi bi-x-lg"></i> Tolak
                    </button>
                  <?php elseif ($r['status'] === 'disetujui'): ?>
                    <button type="button" class="btn btn-primary btn-sm btn-return"
                            data-id="<?= (int)$r['id_peminjaman'] ?>"
                            data-nama="<?= e($r['nama_peminjam']) ?>"
                            data-alat="<?= e($r['nama_alat']) ?>"
                            data-jumlah="<?= (int)$r['jumlah'] ?>"
                            data-rencana="<?= e($r['tgl_kembali_rencana']) ?>">
                      <i class="bi bi-arrow-return-left"></i> Kembalikan
                    </button>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?= renderPagination($meta, ['q' => $q, 'status' => $fStatus, 'start_date' => $fStart, 'end_date' => $fEnd]) ?>
  </div>
</div>

<!-- Modal Tolak -->
<div class="modal fade" id="rejectModal" tabindex="-1" aria-labelledby="rejectModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" id="rejectForm" data-ajax-form="true">
      <div class="modal-header">
        <h2 class="modal-title h6 fw-bold" id="rejectModalLabel">Tolak Peminjaman</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <p class="small text-body-secondary mb-2" id="rejectInfo"></p>
        <input type="hidden" id="rejectId">
        <div class="mb-2">
          <label for="rejectCatatan" class="form-label small fw-semibold">Catatan Penolakan <span class="text-danger">*</span></label>
          <textarea class="form-control" id="rejectCatatan" rows="3" required minlength="3"
                    placeholder="Tuliskan alasan penolakan..."></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-danger btn-sm" id="rejectSubmitBtn">Tolak Peminjaman</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Pengembalian -->
<div class="modal fade" id="returnModal" tabindex="-1" aria-labelledby="returnModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" id="returnForm" data-ajax-form="true">
      <div class="modal-header">
        <h2 class="modal-title h6 fw-bold" id="returnModalLabel">Proses Pengembalian Alat</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-light border small mb-3" id="returnInfo"></div>
        <input type="hidden" id="returnId">
        <input type="hidden" id="returnRencana">
        <input type="hidden" id="returnJumlah">

        <div class="mb-3">
          <label for="returnTgl" class="form-label small fw-semibold">Tanggal Kembali <span class="text-danger">*</span></label>
          <input type="date" class="form-control" id="returnTgl" value="<?= e(date('Y-m-d')) ?>" required>
        </div>

        <div class="mb-3">
          <label for="returnKondisi" class="form-label small fw-semibold">Kondisi Saat Kembali <span class="text-danger">*</span></label>
          <select class="form-select" id="returnKondisi" required>
            <option value="baik">Baik</option>
            <option value="rusak ringan">Rusak Ringan</option>
            <option value="rusak berat">Rusak Berat</option>
          </select>
        </div>

        <div class="alert alert-warning mb-0 small">
          <div class="fw-semibold">Pratinjau Denda (Rp2.000 / hari / unit)</div>
          <div class="d-flex justify-content-between align-items-center mt-1">
            <span id="previewHari">Keterlambatan: 0 hari</span>
            <strong class="fs-6" id="previewDenda">Rp0</strong>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary btn-sm" id="returnSubmitBtn">Konfirmasi Pengembalian</button>
      </div>
    </form>
  </div>
</div>

<?php
$apiAksiUrl = json_encode(url('api/peminjaman_aksi.php'));
$searchApiUrl = json_encode(url('api/search.php'));
$detailBaseUrl = json_encode(url('admin/peminjaman_detail.php?id='));

$pageScripts = <<<HTML
<script>
(function () {
  var apiAksi = {$apiAksiUrl};
  var apiSearch = {$searchApiUrl};
  var detailBase = {$detailBaseUrl};

  var rejectModal = new bootstrap.Modal(document.getElementById('rejectModal'));
  var returnModal = new bootstrap.Modal(document.getElementById('returnModal'));

  function updatePreviewDenda() {
    var rencana = document.getElementById('returnRencana').value;
    var tgl = document.getElementById('returnTgl').value;
    var jumlah = parseInt(document.getElementById('returnJumlah').value || '1', 10);
    if (!rencana || !tgl) return;

    var d1 = new Date(rencana + 'T00:00:00');
    var d2 = new Date(tgl + 'T00:00:00');
    var diffDays = Math.max(0, Math.floor((d2 - d1) / (1000 * 60 * 60 * 24)));
    var denda = diffDays * jumlah * 2000;

    document.getElementById('previewHari').textContent = 'Keterlambatan: ' + diffDays + ' hari';
    document.getElementById('previewDenda').textContent = AppHelper.formatRupiah(denda);
  }
  document.getElementById('returnTgl').addEventListener('change', updatePreviewDenda);

  function bindPinjamActions() {
    document.querySelectorAll('.btn-approve').forEach(function (btn) {
      btn.addEventListener('click', async function () {
        var id = btn.dataset.id;
        btn.disabled = true;
        try {
          var res = await AppHelper.postJson(apiAksi, { aksi: 'setujui', id_peminjaman: id });
          AppHelper.showToast(res.message, 'success');
          setTimeout(function () { window.location.reload(); }, 600);
        } catch (err) {
          AppHelper.showToast(err.message, 'danger');
          btn.disabled = false;
        }
      });
    });

    document.querySelectorAll('.btn-reject').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.getElementById('rejectId').value = btn.dataset.id;
        document.getElementById('rejectInfo').textContent =
          'Menolak pengajuan ' + btn.dataset.alat + ' oleh ' + btn.dataset.nama + '.';
        document.getElementById('rejectCatatan').value = '';
        rejectModal.show();
      });
    });

    document.querySelectorAll('.btn-return').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.getElementById('returnId').value = btn.dataset.id;
        document.getElementById('returnRencana').value = btn.dataset.rencana;
        document.getElementById('returnJumlah').value = btn.dataset.jumlah;
        document.getElementById('returnInfo').innerHTML =
          '<strong>' + AppHelper.escapeHtml(btn.dataset.alat) + '</strong> (' + btn.dataset.jumlah + ' unit)<br>' +
          '<span class="text-body-secondary">Peminjam: ' + AppHelper.escapeHtml(btn.dataset.nama) +
          ' • Rencana kembali: ' + AppHelper.escapeHtml(btn.dataset.rencana) + '</span>';
        updatePreviewDenda();
        returnModal.show();
      });
    });
  }
  bindPinjamActions();

  document.getElementById('rejectForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    var btn = document.getElementById('rejectSubmitBtn');
    btn.disabled = true;
    try {
      var res = await AppHelper.postJson(apiAksi, {
        aksi: 'tolak',
        id_peminjaman: document.getElementById('rejectId').value,
        catatan: document.getElementById('rejectCatatan').value.trim()
      });
      AppHelper.showToast(res.message, 'success');
      rejectModal.hide();
      setTimeout(function () { window.location.reload(); }, 600);
    } catch (err) {
      AppHelper.showToast(err.message, 'danger');
    } finally {
      btn.disabled = false;
    }
  });

  document.getElementById('returnForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    var btn = document.getElementById('returnSubmitBtn');
    btn.disabled = true;
    try {
      var res = await AppHelper.postJson(apiAksi, {
        aksi: 'kembalikan',
        id_peminjaman: document.getElementById('returnId').value,
        tgl_kembali: document.getElementById('returnTgl').value,
        kondisi: document.getElementById('returnKondisi').value
      });
      AppHelper.showToast(res.message, 'success');
      returnModal.hide();
      setTimeout(function () { window.location.reload(); }, 900);
    } catch (err) {
      AppHelper.showToast(err.message, 'danger');
    } finally {
      btn.disabled = false;
    }
  });

  // Instant search
  var searchInput = document.getElementById('searchPinjam');
  var tbody = document.getElementById('pinjamTbody');

  function badgeStatus(s) {
    if (s === 'disetujui') return 'text-bg-success';
    if (s === 'menunggu') return 'text-bg-warning';
    if (s === 'ditolak') return 'text-bg-danger';
    if (s === 'dikembalikan') return 'text-bg-info';
    return 'text-bg-secondary';
  }

  searchInput.addEventListener('input', AppHelper.debounce(async function () {
    try {
      var qs = new URLSearchParams({
        type: 'peminjaman',
        q: searchInput.value.trim(),
        status: document.getElementById('filterStatusPinjam').value,
        start_date: document.getElementById('filterStartPinjam').value,
        end_date: document.getElementById('filterEndPinjam').value
      });
      var res = await fetch(apiSearch + '?' + qs.toString());
      var json = await res.json();
      if (!json.success) return;
      if (json.data.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6" class="text-center text-body-secondary py-4 small">Tidak ada data peminjaman yang sesuai.</td></tr>';
        return;
      }
      tbody.innerHTML = json.data.map(function (r) {
        var late = Number(r.is_terlambat) === 1;
        var lateBadge = late ? '<span class="badge text-bg-danger ms-1">Terlambat</span>' : '';
        var actions = '<a href="cetak_label.php?id_peminjaman=' + r.id_peminjaman + '" target="_blank" class="btn btn-outline-secondary btn-sm me-1" title="Cetak Label Alat"><i class="bi bi-printer"></i></a>' +
          '<a href="' + detailBase + r.id_peminjaman + '" class="btn btn-outline-secondary btn-sm me-1"><i class="bi bi-eye"></i></a>';
        if (r.status === 'menunggu') {
          actions += '<button type="button" class="btn btn-success btn-sm btn-approve me-1" data-id="' + r.id_peminjaman + '"><i class="bi bi-check-lg"></i> Setujui</button>';
          actions += '<button type="button" class="btn btn-danger btn-sm btn-reject" data-id="' + r.id_peminjaman + '" data-nama="' + AppHelper.escapeHtml(r.nama_peminjam) + '" data-alat="' + AppHelper.escapeHtml(r.nama_alat) + '"><i class="bi bi-x-lg"></i> Tolak</button>';
        } else if (r.status === 'disetujui') {
          actions += '<button type="button" class="btn btn-primary btn-sm btn-return" data-id="' + r.id_peminjaman + '" data-nama="' + AppHelper.escapeHtml(r.nama_peminjam) + '" data-alat="' + AppHelper.escapeHtml(r.nama_alat) + '" data-jumlah="' + r.jumlah + '" data-rencana="' + AppHelper.escapeHtml(r.tgl_kembali_rencana) + '"><i class="bi bi-arrow-return-left"></i> Kembalikan</button>';
        }
        return '<tr class="' + (late ? 'row-terlambat' : '') + '">' +
          '<td data-label="ID" class="font-monospace small">#' + r.id_peminjaman + '</td>' +
          '<td data-label="Peminjam"><div class="fw-semibold small">' + AppHelper.escapeHtml(r.nama_peminjam) + '</div><small class="text-body-secondary">@' + AppHelper.escapeHtml(r.username) + '</small></td>' +
          '<td data-label="Alat"><div class="small">' + AppHelper.escapeHtml(r.nama_alat) + '</div><small class="text-body-secondary">' + AppHelper.escapeHtml(r.kode_alat) + ' • ' + r.jumlah + ' unit</small></td>' +
          '<td data-label="Jadwal" class="small"><div>' + AppHelper.escapeHtml(r.tgl_pinjam) + '</div><small class="text-body-secondary">s/d ' + AppHelper.escapeHtml(r.tgl_kembali_rencana) + '</small></td>' +
          '<td data-label="Status"><span class="badge ' + badgeStatus(r.status) + ' text-capitalize">' + AppHelper.escapeHtml(r.status) + '</span>' + lateBadge + '</td>' +
          '<td data-label="Aksi" class="text-end text-nowrap">' + actions + '</td></tr>';
      }).join('');
      bindPinjamActions();
    } catch (err) {
      AppHelper.showToast('Gagal mencari peminjaman.', 'danger');
    }
  }, 300));
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
?>
