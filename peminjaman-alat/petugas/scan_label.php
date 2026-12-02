<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authUser = requireRole(['petugas']);
$pdo = getDB();

// Handle POST pengajuan peminjaman dari hasil scan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfOrRedirect('petugas/scan_label.php');

    $idUser = (int)($_POST['id_user'] ?? 0);
    $idAlat = (int)($_POST['id_alat'] ?? 0);
    $jumlah = (int)($_POST['jumlah'] ?? 0);
    $tglPinjam = (string)($_POST['tgl_pinjam'] ?? '');
    $tglKembali = (string)($_POST['tgl_kembali_rencana'] ?? '');

    if ($idUser <= 0 || $idAlat <= 0 || $jumlah <= 0) {
        setFlash('danger', 'Akun peminjam, alat, dan jumlah wajib valid.');
        redirect('petugas/scan_label.php');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglPinjam) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglKembali)) {
        setFlash('danger', 'Format tanggal pinjam/kembali tidak valid.');
        redirect('petugas/scan_label.php');
    }
    if ($tglKembali < $tglPinjam) {
        setFlash('danger', 'Tanggal dikembalikan tidak boleh sebelum tanggal pinjam.');
        redirect('petugas/scan_label.php');
    }

    try {
        $stmt = $pdo->prepare('CALL sp_ajukan_peminjaman(?, ?, ?, ?, ?)');
        $stmt->execute([$idUser, $idAlat, $jumlah, $tglPinjam, $tglKembali]);
        $row = $stmt->fetch();
        $stmt->closeCursor();

        $newId = (int)($row['id_peminjaman_baru'] ?? 0);
        if ($newId > 0) {
            $approveStmt = $pdo->prepare('CALL sp_setujui_peminjaman(?, ?)');
            $approveStmt->execute([$newId, (int)$authUser['id_user']]);
            $approveRow = $approveStmt->fetch() ?: null;
            $approveStmt->closeCursor();

            $approveErr = extractProcedureError($approveRow);
            if ($approveErr !== null) {
                $delStmt = $pdo->prepare('DELETE FROM peminjaman WHERE id_peminjaman = ?');
                $delStmt->execute([$newId]);
                setFlash('danger', $approveErr);
                redirect('petugas/scan_label.php');
            }
        }

        setFlash('success', 'Peminjaman #' . $newId . ' berhasil dicatat dan langsung disetujui.');
        redirect('admin/struk_peminjaman.php?id=' . $newId);
    } catch (PDOException $e) {
        setFlash('danger', formatDbException($e, 'peminjaman'));
        redirect('petugas/scan_label.php');
    }
}

// Daftar akun peminjam aktif beserta jumlah pinjaman aktif (maksimal 3)
$peminjamList = $pdo->query("
    SELECT id_user, nama_lengkap, username, fn_pinjam_aktif(id_user) AS pinjam_aktif
    FROM users
    WHERE role = 'peminjam' AND status = 'aktif'
    ORDER BY nama_lengkap ASC
")->fetchAll();

$pageTitle = 'Scan Label Alat';
$activeMenu = 'scan';
require __DIR__ . '/../includes/header.php';
?>

<div class="mb-3">
  <h2 class="h5 fw-bold mb-0">Scan Label Alat</h2>
  <small class="text-body-secondary">Tembak label barcode alat untuk langsung mengajukan peminjaman atau membuka menu alat</small>
</div>

<div class="row g-3 justify-content-center">
  <div class="col-lg-5">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body p-4 text-center">
        <div class="stat-icon bg-primary-subtle text-primary mx-auto mb-3" style="width: 56px; height: 56px; font-size: 1.6rem;">
          <i class="bi bi-upc-scan"></i>
        </div>
        <h3 class="h6 fw-bold mb-1">Pindai Label Barcode</h3>
        <p class="small text-body-secondary mb-3">
          Mendukung kode induk (<code>ALT-001</code>) maupun kode unit (<code>ALT-001-U001</code>).
        </p>

        <div class="mb-3 text-start">
          <label for="scanMode" class="form-label small fw-semibold">Aksi Setelah Scan</label>
          <select id="scanMode" class="form-select form-select-sm">
            <option value="pinjam" selected>Otomatis Buka Form Pengajuan Peminjaman</option>
            <option value="alat">Otomatis Alihkan ke Menu Inventaris Alat</option>
          </select>
        </div>

        <form id="scanLabelForm" data-ajax-form="true" class="text-start">
          <label for="scanLabelInput" class="form-label small fw-semibold">Kode / Barcode Label</label>
          <div class="input-group mb-2">
            <span class="input-group-text"><i class="bi bi-upc-scan"></i></span>
            <input type="text" class="form-control font-monospace" id="scanLabelInput"
                   placeholder="Tembak barcode gun di sini..." autocomplete="off" autofocus required>
            <button type="submit" class="btn btn-primary" id="scanSubmitBtn">Scan</button>
          </div>
          <div class="d-flex justify-content-between align-items-center">
            <small id="scanStatus" class="text-body-secondary">Kursor aktif — langsung tembak barcode gun.</small>
            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="btnRefocusScan">
              Fokuskan ulang
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Panel Form Pengajuan Peminjaman Otomatis -->
  <div class="col-lg-7">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
        <span class="fw-semibold small"><i class="bi bi-clipboard-plus me-1 text-primary"></i> Form Pengajuan Peminjaman</span>
        <a href="#" id="linkMenuAlat" class="btn btn-outline-secondary btn-sm d-none">
          <i class="bi bi-box-arrow-up-right me-1"></i> Lihat di Menu Alat
        </a>
      </div>
      <div class="card-body">
        <div id="emptyScanState" class="text-center text-body-secondary py-5 small">
          <i class="bi bi-qr-code-scan fs-2 d-block mb-2 opacity-50"></i>
          Belum ada alat yang dipindai. Silakan tembak barcode pada label alat di sebelah kiri.
        </div>

        <form method="post" action="<?= e(url('petugas/scan_label.php')) ?>" id="autoPinjamForm" class="d-none">
          <?= csrfField() ?>
          <input type="hidden" name="id_alat" id="pinjamIdAlat" value="">

          <div class="d-flex align-items-center gap-3 p-2.5 rounded border bg-body-tertiary mb-3">
            <img id="scannedAlatFoto" src="" alt="Foto alat" class="rounded border"
                 style="width: 84px; height: 52px; object-fit: cover;">
            <div class="min-w-0 flex-grow-1">
              <div class="fw-bold small text-truncate" id="scannedAlatNama"></div>
              <div class="small text-body-secondary">
                Kode: <span class="font-monospace" id="scannedAlatKode"></span> •
                Stok tersedia: <strong class="text-success" id="scannedAlatStok"></strong>
              </div>
            </div>
          </div>

          <div class="row g-2 mb-3">
            <div class="col-md-8">
              <label for="pinjamIdUser" class="form-label small fw-semibold">Pilih Akun Peminjam (Atas Nama) <span class="text-danger">*</span></label>
              <select class="form-select" id="pinjamIdUser" name="id_user" required>
                <option value="" data-aktif="0">-- Pilih Peminjam --</option>
                <?php foreach ($peminjamList as $pm): ?>
                  <?php $aktif = (int)$pm['pinjam_aktif']; ?>
                  <option value="<?= (int)$pm['id_user'] ?>" data-aktif="<?= $aktif ?>">
                    <?= e($pm['nama_lengkap']) ?> (@<?= e($pm['username']) ?>) — [<?= $aktif ?>/3<?= $aktif >= 3 ? ' PENUH' : ' aktif' ?>]
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-4">
              <label for="pinjamJumlah" class="form-label small fw-semibold">Jumlah <span class="text-danger">*</span></label>
              <input type="number" class="form-control" id="pinjamJumlah" name="jumlah" min="1" value="1" required>
            </div>
          </div>

          <div id="quotaWarning" class="alert alert-danger small py-2 d-none mb-3" role="alert">
            <i class="bi bi-exclamation-octagon me-1"></i>
            Peminjam ini sudah memiliki <strong>3 transaksi peminjaman aktif</strong> (batas maksimal 3). Kembalikan alat sebelumnya terlebih dahulu.
          </div>

          <div class="row g-2 mb-3">
            <div class="col-6">
              <label for="pinjamTglPinjam" class="form-label small fw-semibold">Waktu Pinjam <span class="text-danger">*</span></label>
              <input type="date" class="form-control" id="pinjamTglPinjam" name="tgl_pinjam"
                     value="<?= e(date('Y-m-d')) ?>" required>
            </div>
            <div class="col-6">
              <label for="pinjamTglKembali" class="form-label small fw-semibold">Dikembalikan Kapan <span class="text-danger">*</span></label>
              <input type="date" class="form-control" id="pinjamTglKembali" name="tgl_kembali_rencana"
                     value="<?= e(date('Y-m-d', strtotime('+2 days'))) ?>" required>
            </div>
          </div>

          <div class="d-flex justify-content-end gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnResetScan">Scan Ulang</button>
            <button type="submit" class="btn btn-success btn-sm" id="btnAjukanScan">
              <i class="bi bi-check-circle me-1"></i> Pinjamkan &amp; Langsung Setujui
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<?php
  $searchApiUrl = json_encode(url('api/search.php'));
$alatPageUrl = json_encode(url('petugas/alat.php'));
$pinjamPageUrl = json_encode(url('petugas/peminjaman.php'));
$pageScripts = <<<HTML
<script>
(function () {
  var input = document.getElementById('scanLabelInput');
  var modeSelect = document.getElementById('scanMode');
  var statusEl = document.getElementById('scanStatus');
  var submitBtn = document.getElementById('scanSubmitBtn');
  var emptyState = document.getElementById('emptyScanState');
  var pinjamForm = document.getElementById('autoPinjamForm');
  var linkMenuAlat = document.getElementById('linkMenuAlat');
  var userSelect = document.getElementById('pinjamIdUser');
  var quotaWarning = document.getElementById('quotaWarning');
  var btnAjukanScan = document.getElementById('btnAjukanScan');
  var currentStokTersedia = 0;
  var apiUrl = {$searchApiUrl};
  var alatUrl = {$alatPageUrl};
  var pinjamUrl = {$pinjamPageUrl};

  function checkBorrowerQuota() {
    var opt = userSelect.options[userSelect.selectedIndex];
    var aktif = opt ? parseInt(opt.getAttribute('data-aktif') || '0', 10) : 0;
    if (aktif >= 3) {
      quotaWarning.classList.remove('d-none');
      btnAjukanScan.disabled = true;
      AppHelper.showToast('Peminjam sudah mencapai batas maksimal 3 transaksi aktif!', 'danger');
    } else {
      quotaWarning.classList.add('d-none');
      btnAjukanScan.disabled = currentStokTersedia <= 0;
    }
  }
  userSelect.addEventListener('change', checkBorrowerQuota);

  function refocus() {
    input.focus();
    input.select();
  }
  document.getElementById('btnRefocusScan').addEventListener('click', refocus);
  document.getElementById('btnResetScan').addEventListener('click', function () {
    pinjamForm.classList.add('d-none');
    emptyState.classList.remove('d-none');
    linkMenuAlat.classList.add('d-none');
    input.value = '';
    statusEl.textContent = 'Kursor aktif — langsung tembak barcode gun.';
    statusEl.className = 'text-body-secondary';
    refocus();
  });

  function extractBaseCode(raw) {
    return raw
      .replace(/-P\d+-U\d+$/i, '')
      .replace(/-U\d+$/i, '');
  }

  async function handleScan() {
    var raw = input.value.trim();
    if (!raw) return;

    // Jika yang discan adalah barcode struk nota (PJM-123), langsung buka data peminjaman
    var notaMatch = raw.match(/^PJM-(\d+)$/i);
    if (notaMatch) {
      statusEl.textContent = 'Struk nota #' + notaMatch[1] + ' terbaca. Membuka data peminjaman...';
      statusEl.className = 'text-success fw-semibold small';
      AppHelper.showToast('Nota ' + raw.toUpperCase() + ' terbaca. Membuka peminjaman...', 'success');
      setTimeout(function () {
        window.location.href = pinjamUrl + '?q=' + encodeURIComponent(raw.toUpperCase());
      }, 250);
      return;
    }

    submitBtn.disabled = true;
    statusEl.textContent = 'Mencari alat "' + raw + '"...';
    statusEl.className = 'text-primary small';

    try {
      var res = await fetch(apiUrl + '?type=alat&q=' + encodeURIComponent(raw));
      var json = await res.json();
      var items = (json && json.data) ? json.data : [];

      if (items.length === 0) {
        var baseCode = extractBaseCode(raw);
        if (baseCode !== raw) {
          res = await fetch(apiUrl + '?type=alat&q=' + encodeURIComponent(baseCode));
          json = await res.json();
          items = (json && json.data) ? json.data : [];
        }
      }

      if (items.length > 0) {
        var alat = items[0];
        if (modeSelect.value === 'alat') {
          statusEl.textContent = 'Alat ditemukan (' + alat.nama_alat + '). Mengalihkan ke menu alat...';
          statusEl.className = 'text-success fw-semibold small';
          AppHelper.showToast('Alat ditemukan: ' + alat.nama_alat + '. Mengalihkan...', 'success');
          setTimeout(function () {
            window.location.href = alatUrl + '?q=' + encodeURIComponent(alat.kode_alat);
          }, 300);
          return;
        }

        // Mode Pengajuan Peminjaman Otomatis
        document.getElementById('pinjamIdAlat').value = alat.id_alat;
        document.getElementById('scannedAlatFoto').src = alat.foto_url || '';
        document.getElementById('scannedAlatNama').textContent = alat.nama_alat;
        document.getElementById('scannedAlatKode').textContent = alat.kode_alat;
        document.getElementById('scannedAlatStok').textContent = alat.stok_tersedia + ' unit';

        var jmlInput = document.getElementById('pinjamJumlah');
        currentStokTersedia = Number(alat.stok_tersedia);
        jmlInput.max = Math.max(1, currentStokTersedia);
        jmlInput.value = '1';
        checkBorrowerQuota();

        linkMenuAlat.href = alatUrl + '?q=' + encodeURIComponent(alat.kode_alat);
        linkMenuAlat.classList.remove('d-none');

        emptyState.classList.add('d-none');
        pinjamForm.classList.remove('d-none');

        statusEl.textContent = 'Alat terbaca: ' + alat.nama_alat + '. Silakan pilih akun peminjam.';
        statusEl.className = 'text-success fw-semibold small';
        AppHelper.showToast('Alat terbaca: ' + alat.nama_alat, 'success');
        document.getElementById('pinjamIdUser').focus();
        return;
      }

      statusEl.textContent = 'Kode "' + raw + '" tidak ditemukan di database alat.';
      statusEl.className = 'text-danger fw-semibold small';
      AppHelper.showToast('Kode "' + raw + '" tidak ditemukan.', 'warning');
      refocus();
    } catch (err) {
      statusEl.textContent = 'Gagal memeriksa kode alat.';
      statusEl.className = 'text-danger small';
      AppHelper.showToast('Terjadi kesalahan saat mencari alat.', 'danger');
    } finally {
      submitBtn.disabled = false;
    }
  }

  document.getElementById('scanLabelForm').addEventListener('submit', function (e) {
    e.preventDefault();
    handleScan();
  });

  input.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      handleScan();
    }
  });
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
?>
