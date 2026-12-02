<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authUser = requireRole(['peminjam']);
$pdo = getDB();
$userId = (int)$authUser['id_user'];

// Handle POST pengajuan peminjaman via sp_ajukan_peminjaman
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfOrRedirect('peminjam/katalog.php');

    $idAlat = (int)($_POST['id_alat'] ?? 0);
    $jumlah = (int)($_POST['jumlah'] ?? 0);
    $tglPinjam = (string)($_POST['tgl_pinjam'] ?? '');
    $tglKembali = (string)($_POST['tgl_kembali_rencana'] ?? '');

    if ($idAlat <= 0 || $jumlah <= 0) {
        setFlash('danger', 'Alat dan jumlah pinjam harus valid.');
        redirect('peminjam/katalog.php');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglPinjam) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglKembali)) {
        setFlash('danger', 'Format tanggal tidak valid.');
        redirect('peminjam/katalog.php');
    }
    if ($tglKembali < $tglPinjam) {
        setFlash('danger', 'Tanggal rencana kembali tidak boleh sebelum tanggal pinjam.');
        redirect('peminjam/katalog.php');
    }

    try {
        $stmt = $pdo->prepare('CALL sp_ajukan_peminjaman(?, ?, ?, ?, ?)');
        $stmt->execute([$userId, $idAlat, $jumlah, $tglPinjam, $tglKembali]);
        $row = $stmt->fetch();
        $stmt->closeCursor();

        setFlash('success', 'Pengajuan peminjaman #' . ($row['id_peminjaman_baru'] ?? '') . ' berhasil dikirim dan menunggu persetujuan.');
        redirect('peminjam/riwayat.php');
    } catch (PDOException $e) {
        setFlash('danger', formatDbException($e, 'peminjaman'));
        redirect('peminjam/katalog.php');
    }
}

$kategoriList = $pdo->query('SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori ASC')->fetchAll();

$q = trim((string)($_GET['q'] ?? ''));
$fKat = (int)($_GET['id_kategori'] ?? 0);

$conds = [];
$params = [];
if ($q !== '') {
    $conds[] = '(v.kode_alat LIKE ? OR v.barcode LIKE ? OR v.nama_alat LIKE ? OR v.nama_kategori LIKE ?)';
    $like = "%{$q}%";
    array_push($params, $like, $like, $like, $like);
}
if ($fKat > 0) {
    $conds[] = 'a.id_kategori = ?';
    $params[] = $fKat;
}
$where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM v_inventaris_alat v JOIN alat a ON a.id_alat = v.id_alat {$where}");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();

$meta = parsePagination($total, 12);
$stmt = $pdo->prepare(
    "SELECT v.id_alat, v.kode_alat, v.nama_alat, v.nama_kategori, v.kondisi, v.stok_tersedia
     FROM v_inventaris_alat v
     JOIN alat a ON a.id_alat = v.id_alat
     {$where}
     ORDER BY v.stok_tersedia DESC, v.nama_alat ASC
     LIMIT ? OFFSET ?"
);
$stmt->execute(array_merge($params, [$meta['per_page'], $meta['offset']]));
$rows = $stmt->fetchAll();

$pageTitle = 'Katalog Alat';
$activeMenu = 'katalog';
require __DIR__ . '/../includes/header.php';
?>

<div class="mb-3">
  <h2 class="h5 fw-bold mb-0">Katalog Alat Laboratorium RPL</h2>
  <small class="text-body-secondary">Pilih alat yang tersedia untuk mengajukan peminjaman (maksimal 3 peminjaman aktif)</small>
</div>

<div class="card border-0 shadow-sm mb-3">
  <div class="card-body">
    <form method="get" class="row g-2">
      <div class="col-md-6">
        <div class="input-group input-group-sm">
          <span class="input-group-text"><i class="bi bi-search"></i></span>
          <input type="search" class="form-control" id="searchKatalog" name="q" value="<?= e($q) ?>"
                 placeholder="Cari nama atau kode alat..." aria-label="Cari katalog alat">
        </div>
      </div>
      <div class="col-8 col-md-4">
        <select name="id_kategori" id="filterKatKatalog" class="form-select form-select-sm" aria-label="Filter kategori">
          <option value="">Semua Kategori</option>
          <?php foreach ($kategoriList as $k): ?>
            <option value="<?= (int)$k['id_kategori'] ?>" <?= $fKat === (int)$k['id_kategori'] ? 'selected' : '' ?>>
              <?= e($k['nama_kategori']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-4 col-md-2 d-grid">
        <button type="submit" class="btn btn-outline-secondary btn-sm">Filter</button>
      </div>
    </form>
  </div>
</div>

<div class="row g-3" id="katalogGrid">
  <?php if (empty($rows)): ?>
    <div class="col-12">
      <div class="card border-0 shadow-sm">
        <div class="card-body text-center text-body-secondary py-5 small">Tidak ada alat yang ditemukan.</div>
      </div>
    </div>
  <?php else: ?>
    <?php foreach ($rows as $r): ?>
      <?php
        $stok = (int)$r['stok_tersedia'];
        $foto = alatPhotoUrl((string)$r['kode_alat'], (string)$r['nama_alat'], (string)$r['nama_kategori']);
      ?>
      <div class="col-sm-6 col-lg-4 col-xl-3">
        <div class="card border-0 shadow-sm h-100 overflow-hidden">
          <img src="<?= e($foto) ?>" alt="Foto <?= e($r['nama_alat']) ?>" class="card-img-top"
               style="aspect-ratio: 16/9; object-fit: cover;">
          <div class="card-body d-flex flex-column">
            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
              <span class="badge text-bg-secondary"><?= e($r['nama_kategori']) ?></span>
              <span class="badge <?= e(statusBadgeClass($r['kondisi'])) ?> text-capitalize"><?= e($r['kondisi']) ?></span>
            </div>
            <h3 class="h6 fw-bold mb-1"><?= e($r['nama_alat']) ?></h3>
            <div class="small font-monospace text-body-secondary mb-3"><?= e($r['kode_alat']) ?></div>
            <div class="mt-auto d-flex justify-content-between align-items-center pt-2 border-top">
              <span class="small">
                Stok: <strong class="<?= $stok > 0 ? 'text-success' : 'text-danger' ?>"><?= $stok ?></strong>
              </span>
              <button type="button" class="btn btn-primary btn-sm btn-ajukan"
                      <?= $stok <= 0 ? 'disabled' : '' ?>
                      data-id="<?= (int)$r['id_alat'] ?>"
                      data-nama="<?= e($r['nama_alat']) ?>"
                      data-stok="<?= $stok ?>">
                <i class="bi bi-send me-1"></i> Pinjam
              </button>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<?= renderPagination($meta, ['q' => $q, 'id_kategori' => $fKat ?: '']) ?>

<!-- Modal Ajukan Peminjaman -->
<div class="modal fade" id="ajukanModal" tabindex="-1" aria-labelledby="ajukanModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= e(url('peminjam/katalog.php')) ?>" class="modal-content">
      <?= csrfField() ?>
      <input type="hidden" name="id_alat" id="ajukanIdAlat">
      <div class="modal-header">
        <h2 class="modal-title h6 fw-bold" id="ajukanModalLabel">Ajukan Peminjaman Alat</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-light border small mb-3">
          Alat: <strong id="ajukanNamaAlat"></strong><br>
          <span class="text-body-secondary">Stok tersedia: <span id="ajukanStokMax"></span> unit</span>
        </div>
        <div class="mb-3">
          <label for="ajukanJumlah" class="form-label small fw-semibold">Jumlah Pinjam <span class="text-danger">*</span></label>
          <input type="number" class="form-control" id="ajukanJumlah" name="jumlah" min="1" value="1" required>
        </div>
        <div class="row g-2">
          <div class="col-6">
            <label for="ajukanTglPinjam" class="form-label small fw-semibold">Tanggal Pinjam <span class="text-danger">*</span></label>
            <input type="date" class="form-control" id="ajukanTglPinjam" name="tgl_pinjam"
                   value="<?= e(date('Y-m-d')) ?>" required>
          </div>
          <div class="col-6">
            <label for="ajukanTglKembali" class="form-label small fw-semibold">Rencana Kembali <span class="text-danger">*</span></label>
            <input type="date" class="form-control" id="ajukanTglKembali" name="tgl_kembali_rencana"
                   value="<?= e(date('Y-m-d', strtotime('+2 days'))) ?>" required>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary btn-sm">Kirim Pengajuan</button>
      </div>
    </form>
  </div>
</div>

<?php
$searchApiUrl = json_encode(url('api/search.php'));
$pageScripts = <<<HTML
<script>
(function () {
  var ajukanModal = new bootstrap.Modal(document.getElementById('ajukanModal'));

  function bindAjukan() {
    document.querySelectorAll('.btn-ajukan').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.getElementById('ajukanIdAlat').value = btn.dataset.id;
        document.getElementById('ajukanNamaAlat').textContent = btn.dataset.nama;
        document.getElementById('ajukanStokMax').textContent = btn.dataset.stok;
        var jml = document.getElementById('ajukanJumlah');
        jml.max = btn.dataset.stok;
        jml.value = '1';
        ajukanModal.show();
      });
    });
  }
  bindAjukan();

  var searchInput = document.getElementById('searchKatalog');
  var filterKat = document.getElementById('filterKatKatalog');
  var grid = document.getElementById('katalogGrid');
  var apiUrl = {$searchApiUrl};

  function badgeKondisi(k) {
    if (k === 'baik') return 'text-bg-success';
    if (k === 'rusak ringan') return 'text-bg-warning';
    return 'text-bg-danger';
  }

  searchInput.addEventListener('input', AppHelper.debounce(async function () {
    try {
      var qs = new URLSearchParams({
        type: 'alat',
        q: searchInput.value.trim(),
        id_kategori: filterKat.value
      });
      var res = await fetch(apiUrl + '?' + qs.toString());
      var json = await res.json();
      if (!json.success) return;
      if (json.data.length === 0) {
        grid.innerHTML = '<div class="col-12"><div class="card border-0 shadow-sm"><div class="card-body text-center text-body-secondary py-5 small">Tidak ada alat yang ditemukan.</div></div></div>';
        return;
      }
      grid.innerHTML = json.data.map(function (r) {
        var stok = Number(r.stok_tersedia);
        var dis = stok <= 0 ? 'disabled' : '';
        var stokCls = stok > 0 ? 'text-success' : 'text-danger';
        return '<div class="col-sm-6 col-lg-4 col-xl-3">' +
          '<div class="card border-0 shadow-sm h-100 overflow-hidden">' +
          '<img src="' + AppHelper.escapeHtml(r.foto_url || '') + '" alt="Foto ' + AppHelper.escapeHtml(r.nama_alat) + '" class="card-img-top" style="aspect-ratio: 16/9; object-fit: cover;">' +
          '<div class="card-body d-flex flex-column">' +
          '<div class="d-flex justify-content-between align-items-start gap-2 mb-2">' +
            '<span class="badge text-bg-secondary">' + AppHelper.escapeHtml(r.nama_kategori) + '</span>' +
            '<span class="badge ' + badgeKondisi(r.kondisi) + ' text-capitalize">' + AppHelper.escapeHtml(r.kondisi) + '</span>' +
          '</div>' +
          '<h3 class="h6 fw-bold mb-1">' + AppHelper.escapeHtml(r.nama_alat) + '</h3>' +
          '<div class="small font-monospace text-body-secondary mb-3">' + AppHelper.escapeHtml(r.kode_alat) + '</div>' +
          '<div class="mt-auto d-flex justify-content-between align-items-center pt-2 border-top">' +
            '<span class="small">Stok: <strong class="' + stokCls + '">' + stok + '</strong></span>' +
            '<button type="button" class="btn btn-primary btn-sm btn-ajukan" ' + dis + ' data-id="' + r.id_alat + '" data-nama="' + AppHelper.escapeHtml(r.nama_alat) + '" data-stok="' + stok + '"><i class="bi bi-send me-1"></i> Pinjam</button>' +
          '</div></div></div></div>';
      }).join('');
      bindAjukan();
    } catch (err) {
      AppHelper.showToast('Gagal mencari alat.', 'danger');
    }
  }, 300));
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
?>
