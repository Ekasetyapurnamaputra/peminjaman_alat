<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authUser = requireRole(['petugas']);
$pdo = getDB();

// Handle POST Update (PRG)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfOrRedirect('petugas/alat.php');
    $aksi = (string)($_POST['aksi'] ?? '');

    if ($aksi === 'update') {
        $id = (int)($_POST['id_alat'] ?? 0);
        $idKategori = (int)($_POST['id_kategori'] ?? 0);
        $kode = trim((string)($_POST['kode_alat'] ?? ''));
        $barcode = trim((string)($_POST['barcode'] ?? ''));
        $nama = trim((string)($_POST['nama_alat'] ?? ''));
        $stok = (int)($_POST['stok'] ?? 0);
        $kondisi = (string)($_POST['kondisi'] ?? 'baik');
        $ket = trim((string)($_POST['keterangan'] ?? ''));

        if ($id <= 0 || $idKategori <= 0 || mb_strlen($kode) < 2 || mb_strlen($nama) < 2 || $stok < 0) {
            setFlash('danger', 'Pastikan kategori, kode, nama alat valid dan stok tidak negatif.');
            redirect('petugas/alat.php');
        }
        if (!in_array($kondisi, ['baik', 'rusak ringan', 'rusak berat'], true)) {
            $kondisi = 'baik';
        }

        try {
            $stmt = $pdo->prepare(
                'UPDATE alat SET id_kategori = ?, kode_alat = ?, barcode = ?, nama_alat = ?, stok = ?, kondisi = ?, keterangan = ?
                 WHERE id_alat = ?'
            );
            $stmt->execute([$idKategori, $kode, $barcode !== '' ? $barcode : $kode, $nama, $stok, $kondisi, $ket !== '' ? $ket : null, $id]);
            if (isset($_FILES['foto'])) {
                $uploadErr = saveAlatPhotoUpload($_FILES['foto'], $kode);
                if ($uploadErr !== null) {
                    setFlash('warning', 'Data alat diperbarui, namun gambar gagal diunggah: ' . $uploadErr);
                    redirect('petugas/alat.php');
                }
            }
            setFlash('success', 'Data alat berhasil diperbarui.');
        } catch (PDOException $e) {
            setFlash('danger', formatDbException($e, 'alat'));
        }
    }

    redirect('petugas/alat.php');
}

$kategoriList = $pdo->query('SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori ASC')->fetchAll();

$q = trim((string)($_GET['q'] ?? ''));
$fKat = (int)($_GET['id_kategori'] ?? 0);
$fKondisi = (string)($_GET['kondisi'] ?? '');

$conds = [];
$params = [];
if ($q !== '') {
    $baseQ = preg_replace('/(?:-P\d+)?-U\d+$/i', '', $q);
    $conds[] = '(v.kode_alat LIKE ? OR v.barcode LIKE ? OR v.nama_alat LIKE ? OR v.nama_kategori LIKE ?)';
    $like = '%' . ($baseQ !== '' ? $baseQ : $q) . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($fKat > 0) {
    $conds[] = 'a.id_kategori = ?';
    $params[] = $fKat;
}
if (in_array($fKondisi, ['baik', 'rusak ringan', 'rusak berat'], true)) {
    $conds[] = 'v.kondisi = ?';
    $params[] = $fKondisi;
}
$where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM v_inventaris_alat v JOIN alat a ON a.id_alat = v.id_alat {$where}");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();

$meta = parsePagination($total, 10);
$stmt = $pdo->prepare(
    "SELECT v.id_alat, v.kode_alat, v.barcode, v.nama_alat, v.nama_kategori, v.kondisi,
            v.stok_tersedia, v.sedang_dipinjam, v.total_aset, a.id_kategori, a.keterangan
     FROM v_inventaris_alat v
     JOIN alat a ON a.id_alat = v.id_alat
     {$where}
     ORDER BY v.kode_alat ASC
     LIMIT ? OFFSET ?"
);
$stmt->execute(array_merge($params, [$meta['per_page'], $meta['offset']]));
$rows = $stmt->fetchAll();

$pageTitle = 'Inventaris Alat';
$activeMenu = 'alat';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h2 class="h5 fw-bold mb-0">Inventaris Alat Laboratorium</h2>
    <small class="text-body-secondary">Pantau ketersediaan stok dan cetak label barcode alat</small>
  </div>
  <a href="<?= e(url('admin/cetak_label.php?semua=1')) ?>" target="_blank" class="btn btn-outline-secondary btn-sm">
    <i class="bi bi-printer me-1"></i> Cetak Semua Label
  </a>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-body">
    <form method="get" class="row g-2 mb-3">
      <div class="col-md-4">
        <div class="input-group input-group-sm">
          <span class="input-group-text"><i class="bi bi-search"></i></span>
          <input type="search" class="form-control" id="searchAlat" name="q" value="<?= e($q) ?>"
                 placeholder="Cari kode, barcode, nama alat..." aria-label="Cari alat">
        </div>
      </div>
      <div class="col-6 col-md-3">
        <select name="id_kategori" id="filterKatAlat" class="form-select form-select-sm" aria-label="Filter kategori">
          <option value="">Semua Kategori</option>
          <?php foreach ($kategoriList as $k): ?>
            <option value="<?= (int)$k['id_kategori'] ?>" <?= $fKat === (int)$k['id_kategori'] ? 'selected' : '' ?>>
              <?= e($k['nama_kategori']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-3">
        <select name="kondisi" id="filterKondisiAlat" class="form-select form-select-sm" aria-label="Filter kondisi">
          <option value="">Semua Kondisi</option>
          <option value="baik" <?= $fKondisi === 'baik' ? 'selected' : '' ?>>Baik</option>
          <option value="rusak ringan" <?= $fKondisi === 'rusak ringan' ? 'selected' : '' ?>>Rusak Ringan</option>
          <option value="rusak berat" <?= $fKondisi === 'rusak berat' ? 'selected' : '' ?>>Rusak Berat</option>
        </select>
      </div>
      <div class="col-md-2 d-grid">
        <button type="submit" class="btn btn-outline-secondary btn-sm">Terapkan</button>
      </div>
    </form>

    <div class="row g-3" id="alatGrid">
      <?php if (empty($rows)): ?>
        <div class="col-12">
          <div class="text-center text-body-secondary py-5 small">Belum ada data alat.</div>
        </div>
      <?php else: ?>
        <?php foreach ($rows as $r): ?>
          <?php
            $stok = (int)$r['stok_tersedia'];
            $foto = alatPhotoUrl((string)$r['kode_alat'], (string)$r['nama_alat'], (string)$r['nama_kategori']);
          ?>
          <div class="col-sm-6 col-lg-4 col-xl-3">
            <div class="card border h-100 overflow-hidden">
              <img src="<?= e($foto) ?>" alt="Foto <?= e($r['nama_alat']) ?>" class="card-img-top"
                   style="aspect-ratio: 16/9; object-fit: cover;">
              <div class="card-body d-flex flex-column p-3">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                  <span class="badge text-bg-secondary"><?= e($r['nama_kategori']) ?></span>
                  <span class="badge <?= e(statusBadgeClass($r['kondisi'])) ?> text-capitalize"><?= e($r['kondisi']) ?></span>
                </div>
                <h3 class="h6 fw-bold mb-1"><?= e($r['nama_alat']) ?></h3>
                <div class="small font-monospace text-body-secondary mb-2"><?= e($r['kode_alat']) ?></div>
                <div class="d-flex justify-content-between small text-body-secondary mb-3">
                  <span>Tersedia: <strong class="<?= $stok <= 2 ? 'text-danger' : 'text-success' ?>"><?= $stok ?></strong></span>
                  <span>Dipinjam: <strong class="text-info"><?= (int)$r['sedang_dipinjam'] ?></strong></span>
                  <span>Total: <strong><?= (int)$r['total_aset'] ?></strong></span>
                </div>
                <div class="mt-auto d-flex justify-content-between align-items-center gap-1 pt-2 border-top">
                  <?php if ($stok <= 2): ?>
                    <span class="badge text-bg-warning">Stok Menipis</span>
                  <?php else: ?>
                    <span class="small text-success fw-semibold">Stok Aman</span>
                  <?php endif; ?>
                  <div class="d-flex gap-1">
                    <button type="button" class="btn btn-outline-primary btn-sm btn-edit-alat"
                            data-id="<?= (int)$r['id_alat'] ?>"
                            data-kat="<?= (int)$r['id_kategori'] ?>"
                            data-kode="<?= e($r['kode_alat']) ?>"
                            data-barcode="<?= e($r['barcode'] ?? '') ?>"
                            data-nama="<?= e($r['nama_alat']) ?>"
                            data-stok="<?= $stok ?>"
                            data-kondisi="<?= e($r['kondisi']) ?>"
                            data-ket="<?= e($r['keterangan'] ?? '') ?>"
                            data-foto="<?= e($foto) ?>"
                            title="Ubah Alat" aria-label="Ubah <?= e($r['nama_alat']) ?>">
                      <i class="bi bi-pencil"></i>
                    </button>
                    <a href="<?= e(url('admin/cetak_label.php?id_alat=' . (int)$r['id_alat'])) ?>"
                       target="_blank" class="btn btn-outline-secondary btn-sm" title="Cetak Label">
                      <i class="bi bi-printer"></i>
                    </a>
                  </div>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <?= renderPagination($meta, ['q' => $q, 'id_kategori' => $fKat ?: '', 'kondisi' => $fKondisi]) ?>
  </div>
</div>

<!-- Modal Ubah Alat -->
<div class="modal fade" id="editAlatModal" tabindex="-1" aria-labelledby="editAlatModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= e(url('petugas/alat.php')) ?>" enctype="multipart/form-data" class="modal-content">
      <?= csrfField() ?>
      <input type="hidden" name="aksi" value="update">
      <input type="hidden" name="id_alat" id="editAlatId" value="">
      <div class="modal-header">
        <h2 class="modal-title h6 fw-bold" id="editAlatModalLabel">Ubah Data Alat</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label for="editAlatKode" class="form-label small fw-semibold">Kode Alat <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="editAlatKode" name="kode_alat" required maxlength="20">
          </div>
          <div class="col-6">
            <label for="editAlatBarcode" class="form-label small fw-semibold">Barcode</label>
            <input type="text" class="form-control" id="editAlatBarcode" name="barcode" maxlength="30">
          </div>
        </div>
        <div class="mb-3">
          <label for="editAlatNama" class="form-label small fw-semibold">Nama Alat <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="editAlatNama" name="nama_alat" required maxlength="100">
        </div>
        <div class="row g-2 mb-3">
          <div class="col-md-5">
            <label for="editAlatKat" class="form-label small fw-semibold">Kategori <span class="text-danger">*</span></label>
            <select class="form-select" id="editAlatKat" name="id_kategori" required>
              <?php foreach ($kategoriList as $k): ?>
                <option value="<?= (int)$k['id_kategori'] ?>"><?= e($k['nama_kategori']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-6 col-md-3">
            <label for="editAlatStok" class="form-label small fw-semibold">Stok <span class="text-danger">*</span></label>
            <input type="number" class="form-control" id="editAlatStok" name="stok" min="0" required>
          </div>
          <div class="col-6 col-md-4">
            <label for="editAlatKondisi" class="form-label small fw-semibold">Kondisi <span class="text-danger">*</span></label>
            <select class="form-select" id="editAlatKondisi" name="kondisi" required>
              <option value="baik">Baik</option>
              <option value="rusak ringan">Rusak Ringan</option>
              <option value="rusak berat">Rusak Berat</option>
            </select>
          </div>
        </div>
        <div class="mb-3">
          <label for="editAlatKet" class="form-label small fw-semibold">Keterangan</label>
          <textarea class="form-control" id="editAlatKet" name="keterangan" rows="2" maxlength="255"></textarea>
        </div>
        <div class="mb-2">
          <label for="editAlatFoto" class="form-label small fw-semibold">Ganti Gambar Alat (JPG/PNG/WEBP, maks 2MB)</label>
          <div class="d-flex align-items-center gap-3">
            <img id="editAlatFotoPreview" src="" alt="Preview foto alat" class="rounded border"
                 style="width: 96px; height: 54px; object-fit: cover;">
            <input type="file" class="form-control form-control-sm" id="editAlatFoto" name="foto"
                   accept="image/jpeg,image/png,image/webp">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary btn-sm">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<?php
$searchApiUrl = json_encode(url('api/search.php'));
$cetakBaseUrl = json_encode(url('admin/cetak_label.php?id_alat='));
$pageScripts = <<<HTML
<script>
(function () {
  var editModal = new bootstrap.Modal(document.getElementById('editAlatModal'));

  function bindEditAlat() {
    document.querySelectorAll('.btn-edit-alat').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.getElementById('editAlatId').value = btn.dataset.id;
        document.getElementById('editAlatKat').value = btn.dataset.kat;
        document.getElementById('editAlatKode').value = btn.dataset.kode;
        document.getElementById('editAlatBarcode').value = btn.dataset.barcode;
        document.getElementById('editAlatNama').value = btn.dataset.nama;
        document.getElementById('editAlatStok').value = btn.dataset.stok;
        document.getElementById('editAlatKondisi').value = btn.dataset.kondisi;
        document.getElementById('editAlatKet').value = btn.dataset.ket;
        document.getElementById('editAlatFoto').value = '';
        document.getElementById('editAlatFotoPreview').src = btn.dataset.foto || '';
        editModal.show();
      });
    });
  }
  bindEditAlat();

  document.getElementById('editAlatFoto').addEventListener('change', function () {
    var file = this.files && this.files[0];
    if (file) {
      document.getElementById('editAlatFotoPreview').src = URL.createObjectURL(file);
    }
  });

  var searchInput = document.getElementById('searchAlat');
  var filterKat = document.getElementById('filterKatAlat');
  var filterKondisi = document.getElementById('filterKondisiAlat');
  var grid = document.getElementById('alatGrid');
  var apiUrl = {$searchApiUrl};
  var cetakBase = {$cetakBaseUrl};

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
        id_kategori: filterKat.value,
        kondisi: filterKondisi.value
      });
      var res = await fetch(apiUrl + '?' + qs.toString());
      var json = await res.json();
      if (!json.success) return;
      if (json.data.length === 0) {
        grid.innerHTML = '<div class="col-12"><div class="text-center text-body-secondary py-5 small">Tidak ada alat yang sesuai.</div></div>';
        return;
      }
      grid.innerHTML = json.data.map(function (r) {
        var stok = Number(r.stok_tersedia);
        var stokCls = stok <= 2 ? 'text-danger' : 'text-success';
        var statusStok = stok <= 2
          ? '<span class="badge text-bg-warning">Stok Menipis</span>'
          : '<span class="small text-success fw-semibold">Stok Aman</span>';
        return '<div class="col-sm-6 col-lg-4 col-xl-3">' +
          '<div class="card border h-100 overflow-hidden">' +
          '<img src="' + AppHelper.escapeHtml(r.foto_url || '') + '" alt="Foto ' + AppHelper.escapeHtml(r.nama_alat) + '" class="card-img-top" style="aspect-ratio: 16/9; object-fit: cover;">' +
          '<div class="card-body d-flex flex-column p-3">' +
            '<div class="d-flex justify-content-between align-items-start gap-2 mb-2">' +
              '<span class="badge text-bg-secondary">' + AppHelper.escapeHtml(r.nama_kategori) + '</span>' +
              '<span class="badge ' + badgeKondisi(r.kondisi) + ' text-capitalize">' + AppHelper.escapeHtml(r.kondisi) + '</span>' +
            '</div>' +
            '<h3 class="h6 fw-bold mb-1">' + AppHelper.escapeHtml(r.nama_alat) + '</h3>' +
            '<div class="small font-monospace text-body-secondary mb-2">' + AppHelper.escapeHtml(r.kode_alat) + '</div>' +
            '<div class="d-flex justify-content-between small text-body-secondary mb-3">' +
              '<span>Tersedia: <strong class="' + stokCls + '">' + stok + '</strong></span>' +
              '<span>Dipinjam: <strong class="text-info">' + Number(r.sedang_dipinjam) + '</strong></span>' +
              '<span>Total: <strong>' + Number(r.total_aset) + '</strong></span>' +
            '</div>' +
            '<div class="mt-auto d-flex justify-content-between align-items-center gap-1 pt-2 border-top">' +
              statusStok +
              '<div class="d-flex gap-1">' +
                '<button type="button" class="btn btn-outline-primary btn-sm btn-edit-alat" data-id="' + r.id_alat + '" data-kat="' + r.id_kategori + '" data-kode="' + AppHelper.escapeHtml(r.kode_alat) + '" data-barcode="' + AppHelper.escapeHtml(r.barcode || '') + '" data-nama="' + AppHelper.escapeHtml(r.nama_alat) + '" data-stok="' + stok + '" data-kondisi="' + AppHelper.escapeHtml(r.kondisi) + '" data-ket="' + AppHelper.escapeHtml(r.keterangan || '') + '" data-foto="' + AppHelper.escapeHtml(r.foto_url || '') + '" title="Ubah Alat"><i class="bi bi-pencil"></i></button>' +
                '<a href="' + cetakBase + r.id_alat + '" target="_blank" class="btn btn-outline-secondary btn-sm" title="Cetak Label"><i class="bi bi-printer"></i></a>' +
              '</div>' +
            '</div>' +
          '</div></div></div>';
      }).join('');
      bindEditAlat();
    } catch (err) {
      AppHelper.showToast('Gagal mencari alat.', 'danger');
    }
  }, 300));
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
?>
