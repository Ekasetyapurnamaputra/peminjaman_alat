<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authUser = requireRole(['petugas']);
$pdo = getDB();

$alatSum = $pdo->query('SELECT COUNT(*) AS total_alat, COALESCE(SUM(stok), 0) AS total_stok FROM alat')->fetch();
$pinjamSum = $pdo->query("
    SELECT
      SUM(CASE WHEN status = 'menunggu' THEN 1 ELSE 0 END) AS menunggu,
      SUM(CASE WHEN status = 'disetujui' THEN 1 ELSE 0 END) AS sedang_dipinjam,
      SUM(CASE WHEN status = 'disetujui' AND tgl_kembali_rencana < CURDATE() THEN 1 ELSE 0 END) AS terlambat
    FROM peminjaman
")->fetch();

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

$activeList = $pdo->query("
    SELECT p.id_peminjaman, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana,
           u.nama_lengkap AS nama_peminjam, u.username,
           a.nama_alat, a.kode_alat,
           CASE WHEN p.tgl_kembali_rencana < CURDATE() THEN 1 ELSE 0 END AS is_terlambat
    FROM peminjaman p
    JOIN users u ON u.id_user = p.id_user
    JOIN alat a ON a.id_alat = p.id_alat
    WHERE p.status = 'disetujui'
    ORDER BY is_terlambat DESC, p.tgl_kembali_rencana ASC
    LIMIT 10
")->fetchAll();

$alatPreview = $pdo->query("
    SELECT id_alat, kode_alat, nama_alat, nama_kategori, kondisi, stok_tersedia, sedang_dipinjam, total_aset
    FROM v_inventaris_alat
    ORDER BY id_alat DESC
    LIMIT 4
")->fetchAll();

$pageTitle = 'Dashboard Petugas';
$activeMenu = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center justify-content-between gap-2">
        <div>
          <div class="text-body-secondary small">Menunggu Persetujuan</div>
          <div class="fs-4 fw-bold" id="statMenunggu"><?= (int)($pinjamSum['menunggu'] ?? 0) ?></div>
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
          <div class="fs-4 fw-bold" id="statDipinjam"><?= (int)($pinjamSum['sedang_dipinjam'] ?? 0) ?></div>
        </div>
        <div class="stat-icon bg-info-subtle text-info"><i class="bi bi-clipboard-check"></i></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center justify-content-between gap-2">
        <div>
          <div class="text-body-secondary small">Terlambat Kembali</div>
          <div class="fs-4 fw-bold text-danger"><?= (int)($pinjamSum['terlambat'] ?? 0) ?></div>
        </div>
        <div class="stat-icon bg-danger-subtle text-danger"><i class="bi bi-exclamation-triangle"></i></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body d-flex align-items-center justify-content-between gap-2">
        <div>
          <div class="text-body-secondary small">Stok Alat Tersedia</div>
          <div class="fs-4 fw-bold text-success"><?= (int)($alatSum['total_stok'] ?? 0) ?></div>
        </div>
        <div class="stat-icon bg-success-subtle text-success"><i class="bi bi-box-seam"></i></div>
      </div>
    </div>
  </div>
</div>

<div class="row g-3">
  <!-- Pengajuan Menunggu -->
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
        <span class="fw-semibold small"><i class="bi bi-clock-history me-1 text-warning"></i> Pengajuan Menunggu</span>
        <a href="<?= e(url('petugas/peminjaman.php?status=menunggu')) ?>" class="btn btn-sm btn-link text-decoration-none p-0">Lihat Semua</a>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 table-mobile-cards">
            <thead class="table-light small">
              <tr>
                <th>Peminjam</th>
                <th>Alat</th>
                <th>Jadwal</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($pendingList)): ?>
                <tr><td colspan="4" class="text-center text-body-secondary py-4 small">Tidak ada pengajuan menunggu.</td></tr>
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
                      <button type="button" class="btn btn-success btn-sm btn-quick-approve" data-id="<?= (int)$item['id_peminjaman'] ?>">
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

  <!-- Sedang Dipinjam / Siap Dikembalikan -->
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
        <span class="fw-semibold small"><i class="bi bi-arrow-return-left me-1 text-primary"></i> Sedang Dipinjam</span>
        <a href="<?= e(url('petugas/peminjaman.php?status=disetujui')) ?>" class="btn btn-sm btn-link text-decoration-none p-0">Lihat Semua</a>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 table-mobile-cards">
            <thead class="table-light small">
              <tr>
                <th>Peminjam</th>
                <th>Alat</th>
                <th>Batas Kembali</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($activeList)): ?>
                <tr><td colspan="4" class="text-center text-body-secondary py-4 small">Tidak ada alat yang sedang dipinjam.</td></tr>
              <?php else: ?>
                <?php foreach ($activeList as $item): ?>
                  <?php $late = (int)$item['is_terlambat'] === 1; ?>
                  <tr class="<?= $late ? 'row-terlambat' : '' ?>">
                    <td data-label="Peminjam">
                      <div class="fw-semibold small"><?= e($item['nama_peminjam']) ?></div>
                      <small class="text-body-secondary">@<?= e($item['username']) ?></small>
                    </td>
                    <td data-label="Alat">
                      <div class="small"><?= e($item['nama_alat']) ?></div>
                      <small class="text-body-secondary"><?= e($item['kode_alat']) ?> • <?= (int)$item['jumlah'] ?> unit</small>
                    </td>
                    <td data-label="Batas Kembali" class="small">
                      <?= e(formatTanggal($item['tgl_kembali_rencana'])) ?>
                      <?php if ($late): ?>
                        <span class="badge text-bg-danger ms-1">Terlambat</span>
                      <?php endif; ?>
                    </td>
                    <td data-label="Aksi" class="text-end text-nowrap">
                      <button type="button" class="btn btn-primary btn-sm btn-quick-return"
                              data-id="<?= (int)$item['id_peminjaman'] ?>"
                              data-nama="<?= e($item['nama_peminjam']) ?>"
                              data-alat="<?= e($item['nama_alat']) ?>"
                              data-jumlah="<?= (int)$item['jumlah'] ?>"
                              data-rencana="<?= e($item['tgl_kembali_rencana']) ?>">
                        <i class="bi bi-arrow-return-left"></i> Kembalikan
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
</div>

<!-- Katalog Inventaris Alat -->
<div class="card border-0 shadow-sm mt-4">
  <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
    <span class="fw-semibold small"><i class="bi bi-tools me-1 text-primary"></i> Katalog Inventaris Alat</span>
    <a href="<?= e(url('petugas/alat.php')) ?>" class="btn btn-sm btn-link text-decoration-none p-0">Lihat Semua Alat</a>
  </div>
  <div class="card-body">
    <?php if (empty($alatPreview)): ?>
      <p class="text-center text-body-secondary small my-3">Belum ada data alat.</p>
    <?php else: ?>
      <div class="row g-3">
        <?php foreach ($alatPreview as $al): ?>
          <?php $foto = alatPhotoUrl((string)$al['kode_alat'], (string)$al['nama_alat'], (string)$al['nama_kategori']); ?>
          <div class="col-sm-6 col-lg-3">
            <div class="card border h-100 overflow-hidden">
              <img src="<?= e($foto) ?>" alt="Foto <?= e($al['nama_alat']) ?>" class="card-img-top"
                   style="aspect-ratio: 16/9; object-fit: cover;">
              <div class="card-body p-3 d-flex flex-column">
                <div class="d-flex justify-content-between align-items-center mb-1">
                  <span class="badge text-bg-secondary"><?= e($al['nama_kategori']) ?></span>
                  <span class="badge <?= e(statusBadgeClass($al['kondisi'])) ?> text-capitalize"><?= e($al['kondisi']) ?></span>
                </div>
                <div class="fw-bold small mb-1"><?= e($al['nama_alat']) ?></div>
                <div class="font-monospace text-body-secondary mb-2" style="font-size: 0.75rem;"><?= e($al['kode_alat']) ?></div>
                <div class="mt-auto d-flex justify-content-between align-items-center pt-2 border-top small">
                  <span>Tersedia: <strong class="<?= (int)$al['stok_tersedia'] <= 2 ? 'text-danger' : 'text-success' ?>"><?= (int)$al['stok_tersedia'] ?></strong></span>
                  <a href="<?= e(url('admin/cetak_label.php?id_alat=' . (int)$al['id_alat'])) ?>" target="_blank" class="btn btn-outline-secondary btn-sm py-0 px-2">
                    <i class="bi bi-printer"></i>
                  </a>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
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

<!-- Modal Pengembalian Cepat -->
<div class="modal fade" id="quickReturnModal" tabindex="-1" aria-labelledby="quickReturnLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" id="quickReturnForm" data-ajax-form="true">
      <div class="modal-header">
        <h2 class="modal-title h6 fw-bold" id="quickReturnLabel">Proses Pengembalian Alat</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-light border small mb-3" id="quickReturnInfo"></div>
        <input type="hidden" id="quickReturnId">
        <input type="hidden" id="quickReturnRencana">
        <input type="hidden" id="quickReturnJumlah">
        <div class="mb-3">
          <label for="quickReturnTgl" class="form-label small fw-semibold">Tanggal Kembali <span class="text-danger">*</span></label>
          <input type="date" class="form-control" id="quickReturnTgl" value="<?= e(date('Y-m-d')) ?>" required>
        </div>
        <div class="mb-3">
          <label for="quickReturnKondisi" class="form-label small fw-semibold">Kondisi Alat <span class="text-danger">*</span></label>
          <select class="form-select" id="quickReturnKondisi" required>
            <option value="baik">Baik</option>
            <option value="rusak ringan">Rusak Ringan</option>
            <option value="rusak berat">Rusak Berat</option>
          </select>
        </div>
        <div class="alert alert-warning mb-0 small">
          <div class="fw-semibold">Pratinjau Denda (Rp2.000 / hari / unit)</div>
          <div class="d-flex justify-content-between align-items-center mt-1">
            <span id="quickPreviewHari">Keterlambatan: 0 hari</span>
            <strong class="fs-6" id="quickPreviewDenda">Rp0</strong>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary btn-sm" id="quickReturnSubmit">Konfirmasi Pengembalian</button>
      </div>
    </form>
  </div>
</div>

<?php
$apiAksiUrl = json_encode(url('api/peminjaman_aksi.php'));
$pageScripts = <<<HTML
<script>
(function () {
  var apiUrl = {$apiAksiUrl};
  var rejectModal = new bootstrap.Modal(document.getElementById('quickRejectModal'));
  var returnModal = new bootstrap.Modal(document.getElementById('quickReturnModal'));

  function updatePreview() {
    var rencana = document.getElementById('quickReturnRencana').value;
    var tgl = document.getElementById('quickReturnTgl').value;
    var jumlah = parseInt(document.getElementById('quickReturnJumlah').value || '1', 10);
    if (!rencana || !tgl) return;
    var d1 = new Date(rencana + 'T00:00:00');
    var d2 = new Date(tgl + 'T00:00:00');
    var diff = Math.max(0, Math.floor((d2 - d1) / (1000 * 60 * 60 * 24)));
    document.getElementById('quickPreviewHari').textContent = 'Keterlambatan: ' + diff + ' hari';
    document.getElementById('quickPreviewDenda').textContent = AppHelper.formatRupiah(diff * jumlah * 2000);
  }
  document.getElementById('quickReturnTgl').addEventListener('change', updatePreview);

  document.querySelectorAll('.btn-quick-approve').forEach(function (btn) {
    btn.addEventListener('click', async function () {
      btn.disabled = true;
      try {
        var res = await AppHelper.postJson(apiUrl, { aksi: 'setujui', id_peminjaman: btn.dataset.id });
        AppHelper.showToast(res.message, 'success');
        setTimeout(function () { window.location.reload(); }, 600);
      } catch (err) {
        AppHelper.showToast(err.message, 'danger');
        btn.disabled = false;
      }
    });
  });

  document.querySelectorAll('.btn-quick-reject').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('quickRejectId').value = btn.dataset.id;
      document.getElementById('quickRejectInfo').textContent =
        'Menolak pengajuan ' + btn.dataset.alat + ' oleh ' + btn.dataset.nama + '.';
      document.getElementById('quickRejectNote').value = '';
      rejectModal.show();
    });
  });

  document.querySelectorAll('.btn-quick-return').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('quickReturnId').value = btn.dataset.id;
      document.getElementById('quickReturnRencana').value = btn.dataset.rencana;
      document.getElementById('quickReturnJumlah').value = btn.dataset.jumlah;
      document.getElementById('quickReturnInfo').innerHTML =
        '<strong>' + AppHelper.escapeHtml(btn.dataset.alat) + '</strong> (' + btn.dataset.jumlah + ' unit)<br>' +
        '<span class="text-body-secondary">Peminjam: ' + AppHelper.escapeHtml(btn.dataset.nama) +
        ' • Rencana kembali: ' + AppHelper.escapeHtml(btn.dataset.rencana) + '</span>';
      updatePreview();
      returnModal.show();
    });
  });

  document.getElementById('quickRejectForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    var btn = document.getElementById('quickRejectSubmit');
    btn.disabled = true;
    try {
      var res = await AppHelper.postJson(apiUrl, {
        aksi: 'tolak',
        id_peminjaman: document.getElementById('quickRejectId').value,
        catatan: document.getElementById('quickRejectNote').value.trim()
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

  document.getElementById('quickReturnForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    var btn = document.getElementById('quickReturnSubmit');
    btn.disabled = true;
    try {
      var res = await AppHelper.postJson(apiUrl, {
        aksi: 'kembalikan',
        id_peminjaman: document.getElementById('quickReturnId').value,
        tgl_kembali: document.getElementById('quickReturnTgl').value,
        kondisi: document.getElementById('quickReturnKondisi').value
      });
      AppHelper.showToast(res.message, 'success');
      returnModal.hide();
      setTimeout(function () { window.location.reload(); }, 800);
    } catch (err) {
      AppHelper.showToast(err.message, 'danger');
    } finally {
      btn.disabled = false;
    }
  });
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
?>
