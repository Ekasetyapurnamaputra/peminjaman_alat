<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authUser = requireRole(['admin']);
$pdo = getDB();

// Handle POST (PRG)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfOrRedirect('admin/alat.php');
    $aksi = (string)($_POST['aksi'] ?? '');

    try {
        if ($aksi === 'create' || $aksi === 'update') {
            $id = (int)($_POST['id_alat'] ?? 0);
            $idKategori = (int)($_POST['id_kategori'] ?? 0);
            $kode = trim((string)($_POST['kode_alat'] ?? ''));
            $barcode = trim((string)($_POST['barcode'] ?? ''));
            $nama = trim((string)($_POST['nama_alat'] ?? ''));
            $stok = (int)($_POST['stok'] ?? 0);
            $kondisi = (string)($_POST['kondisi'] ?? 'baik');
            $ket = trim((string)($_POST['keterangan'] ?? ''));

            if ($idKategori <= 0 || mb_strlen($kode) < 2 || mb_strlen($nama) < 2 || $stok < 0) {
                setFlash('danger', 'Pastikan kategori, kode, nama alat valid dan stok tidak negatif.');
                redirect('admin/alat.php');
            }
            if (!in_array($kondisi, ['baik', 'rusak ringan', 'rusak berat'], true)) {
                $kondisi = 'baik';
            }

            if ($aksi === 'create') {
                $stmt = $pdo->prepare(
                    'INSERT INTO alat (id_kategori, kode_alat, barcode, nama_alat, stok, kondisi, keterangan)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$idKategori, $kode, $barcode !== '' ? $barcode : null, $nama, $stok, $kondisi, $ket !== '' ? $ket : null]);
                $msg = 'Alat berhasil ditambahkan.';
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE alat SET id_kategori = ?, kode_alat = ?, barcode = ?, nama_alat = ?, stok = ?, kondisi = ?, keterangan = ?
                     WHERE id_alat = ?'
                );
                $stmt->execute([$idKategori, $kode, $barcode !== '' ? $barcode : $kode, $nama, $stok, $kondisi, $ket !== '' ? $ket : null, $id]);
                $msg = 'Data alat berhasil diperbarui.';
            }

            if (isset($_FILES['foto'])) {
                $uploadErr = saveAlatPhotoUpload($_FILES['foto'], $kode);
                if ($uploadErr !== null) {
                    setFlash('warning', $msg . ' Namun gambar gagal diunggah: ' . $uploadErr);
                    redirect('admin/alat.php');
                }
            }
            setFlash('success', $msg);
        } elseif ($aksi === 'delete') {
            $id = (int)($_POST['id_alat'] ?? 0);
            $stmt = $pdo->prepare('DELETE FROM alat WHERE id_alat = ?');
            $stmt->execute([$id]);
            setFlash('success', 'Alat berhasil dihapus.');
        }
    } catch (PDOException $e) {
        setFlash('danger', formatDbException($e, 'alat'));
    }

    redirect('admin/alat.php');
}

// Dropdown kategori
$kategoriList = $pdo->query('SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori ASC')->fetchAll();

// Query GET
$q = trim((string)($_GET['q'] ?? ''));
$fKat = (int)($_GET['id_kategori'] ?? 0);
$fKondisi = (string)($_GET['kondisi'] ?? '');

$sortMap = [
    'kode_alat' => 'v.kode_alat',
    'nama_alat' => 'v.nama_alat',
    'stok_tersedia' => 'v.stok_tersedia',
    'sedang_dipinjam' => 'v.sedang_dipinjam',
    'total_aset' => 'v.total_aset',
];
$sortBy = $sortMap[$_GET['sort'] ?? ''] ?? 'v.id_alat';
$sortDir = strtoupper((string)($_GET['dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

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
     ORDER BY {$sortBy} {$sortDir}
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
    <h2 class="h5 fw-bold mb-0">Data Alat &amp; Barang</h2>
    <small class="text-body-secondary">Menampilkan stok tersedia, sedang dipinjam, dan total aset</small>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a href="<?= e(url('admin/cetak_label.php?semua=1')) ?>" target="_blank" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-printer me-1"></i> Cetak Semua Label
    </a>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#alatModal" id="btnTambahAlat">
      <i class="bi bi-plus-lg me-1"></i> Tambah Alat
    </button>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-body">
    <form method="get" class="row g-2 mb-3" id="filterAlatForm">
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

    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 table-mobile-cards">
        <thead class="table-light small">
          <tr>
            <th><a href="?<?= e(http_build_query(['q' => $q, 'id_kategori' => $fKat ?: '', 'kondisi' => $fKondisi, 'sort' => 'kode_alat', 'dir' => $sortDir === 'ASC' ? 'DESC' : 'ASC'])) ?>" class="text-decoration-none text-reset">Kode <i class="bi bi-arrow-down-up small"></i></a></th>
            <th><a href="?<?= e(http_build_query(['q' => $q, 'id_kategori' => $fKat ?: '', 'kondisi' => $fKondisi, 'sort' => 'nama_alat', 'dir' => $sortDir === 'ASC' ? 'DESC' : 'ASC'])) ?>" class="text-decoration-none text-reset">Nama Alat <i class="bi bi-arrow-down-up small"></i></a></th>
            <th><a href="?<?= e(http_build_query(['q' => $q, 'id_kategori' => $fKat ?: '', 'kondisi' => $fKondisi, 'sort' => 'stok_tersedia', 'dir' => $sortDir === 'ASC' ? 'DESC' : 'ASC'])) ?>" class="text-decoration-none text-reset">Tersedia <i class="bi bi-arrow-down-up small"></i></a></th>
            <th><a href="?<?= e(http_build_query(['q' => $q, 'id_kategori' => $fKat ?: '', 'kondisi' => $fKondisi, 'sort' => 'sedang_dipinjam', 'dir' => $sortDir === 'ASC' ? 'DESC' : 'ASC'])) ?>" class="text-decoration-none text-reset">Dipinjam <i class="bi bi-arrow-down-up small"></i></a></th>
            <th><a href="?<?= e(http_build_query(['q' => $q, 'id_kategori' => $fKat ?: '', 'kondisi' => $fKondisi, 'sort' => 'total_aset', 'dir' => $sortDir === 'ASC' ? 'DESC' : 'ASC'])) ?>" class="text-decoration-none text-reset">Total Aset <i class="bi bi-arrow-down-up small"></i></a></th>
            <th>Kondisi</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody id="alatTbody">
          <?php if (empty($rows)): ?>
            <tr><td colspan="7" class="text-center text-body-secondary py-4 small">Belum ada data alat.</td></tr>
          <?php else: ?>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td data-label="Kode" class="font-monospace small fw-semibold"><?= e($r['kode_alat']) ?></td>
                <td data-label="Nama Alat">
                  <div class="fw-semibold small"><?= e($r['nama_alat']) ?></div>
                  <small class="text-body-secondary"><?= e($r['nama_kategori']) ?></small>
                </td>
                <td data-label="Tersedia">
                  <span class="fw-bold <?= (int)$r['stok_tersedia'] <= 2 ? 'text-danger' : 'text-success' ?>">
                    <?= (int)$r['stok_tersedia'] ?>
                  </span>
                  <?php if ((int)$r['stok_tersedia'] <= 2): ?>
                    <span class="badge text-bg-warning ms-1">Menipis</span>
                  <?php endif; ?>
                </td>
                <td data-label="Dipinjam" class="fw-semibold text-info"><?= (int)$r['sedang_dipinjam'] ?></td>
                <td data-label="Total Aset" class="fw-semibold"><?= (int)$r['total_aset'] ?></td>
                <td data-label="Kondisi">
                  <span class="badge <?= e(statusBadgeClass($r['kondisi'])) ?> text-capitalize"><?= e($r['kondisi']) ?></span>
                </td>
                <td data-label="Aksi" class="text-end text-nowrap">
                  <a href="<?= e(url('admin/cetak_label.php?id_alat=' . (int)$r['id_alat'])) ?>"
                     target="_blank" class="btn btn-outline-secondary btn-sm"
                     title="Cetak label <?= e($r['kode_alat']) ?>" aria-label="Cetak label <?= e($r['nama_alat']) ?>">
                    <i class="bi bi-printer"></i>
                  </a>
                  <button type="button" class="btn btn-outline-primary btn-sm btn-edit-alat"
                          data-id="<?= (int)$r['id_alat'] ?>"
                          data-kat="<?= (int)$r['id_kategori'] ?>"
                          data-kode="<?= e($r['kode_alat']) ?>"
                          data-barcode="<?= e($r['barcode'] ?? '') ?>"
                          data-nama="<?= e($r['nama_alat']) ?>"
                          data-stok="<?= (int)$r['stok_tersedia'] ?>"
                          data-kondisi="<?= e($r['kondisi']) ?>"
                          data-ket="<?= e($r['keterangan'] ?? '') ?>"
                          data-foto="<?= e(alatPhotoUrl((string)$r['kode_alat'], (string)$r['nama_alat'], (string)$r['nama_kategori'])) ?>"
                          aria-label="Ubah <?= e($r['nama_alat']) ?>">
                    <i class="bi bi-pencil"></i>
                  </button>
                  <button type="button" class="btn btn-outline-danger btn-sm btn-del-alat"
                          data-id="<?= (int)$r['id_alat'] ?>"
                          data-nama="<?= e($r['nama_alat']) ?>"
                          aria-label="Hapus <?= e($r['nama_alat']) ?>">
                    <i class="bi bi-trash"></i>
                  </button>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?= renderPagination($meta, ['q' => $q, 'id_kategori' => $fKat ?: '', 'kondisi' => $fKondisi, 'sort' => $_GET['sort'] ?? '', 'dir' => $sortDir]) ?>
  </div>
</div>

<!-- Modal Tambah/Ubah Alat -->
<div class="modal fade" id="alatModal" tabindex="-1" aria-labelledby="alatModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= e(url('admin/alat.php')) ?>" enctype="multipart/form-data" class="modal-content">
      <?= csrfField() ?>
      <input type="hidden" name="aksi" id="alatAksi" value="create">
      <input type="hidden" name="id_alat" id="alatId" value="">
      <div class="modal-header">
        <h2 class="modal-title h6 fw-bold" id="alatModalLabel">Tambah Alat Baru</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label for="alatKode" class="form-label small fw-semibold">Kode Alat <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="alatKode" name="kode_alat" required maxlength="20" placeholder="ALT-010">
          </div>
          <div class="col-6">
            <label for="alatBarcode" class="form-label small fw-semibold">Barcode (Scan Gun)</label>
            <div class="input-group">
              <input type="text" class="form-control" id="alatBarcode" name="barcode" maxlength="30"
                     placeholder="Tembak barcode gun..." autocomplete="off">
              <button class="btn btn-outline-primary" type="button" id="btnFocusBarcodeGun"
                      title="Fokuskan untuk tembak barcode gun" aria-label="Fokuskan untuk scan barcode gun">
                <i class="bi bi-upc-scan"></i>
              </button>
            </div>
            <div class="form-text" id="barcodeGunHint">Siap untuk barcode gun (USB/Bluetooth).</div>
          </div>
        </div>
        <div class="mb-3">
          <label for="alatNama" class="form-label small fw-semibold">Nama Alat <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="alatNama" name="nama_alat" required maxlength="100">
        </div>
        <div class="row g-2 mb-3">
          <div class="col-md-5">
            <label for="alatKat" class="form-label small fw-semibold">Kategori <span class="text-danger">*</span></label>
            <select class="form-select" id="alatKat" name="id_kategori" required>
              <option value="">Pilih...</option>
              <?php foreach ($kategoriList as $k): ?>
                <option value="<?= (int)$k['id_kategori'] ?>"><?= e($k['nama_kategori']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-6 col-md-3">
            <label for="alatStok" class="form-label small fw-semibold">Stok <span class="text-danger">*</span></label>
            <input type="number" class="form-control" id="alatStok" name="stok" min="0" value="0" required>
          </div>
          <div class="col-6 col-md-4">
            <label for="alatKondisi" class="form-label small fw-semibold">Kondisi <span class="text-danger">*</span></label>
            <select class="form-select" id="alatKondisi" name="kondisi" required>
              <option value="baik">Baik</option>
              <option value="rusak ringan">Rusak Ringan</option>
              <option value="rusak berat">Rusak Berat</option>
            </select>
          </div>
        </div>
        <div class="mb-3">
          <label for="alatKet" class="form-label small fw-semibold">Keterangan</label>
          <textarea class="form-control" id="alatKet" name="keterangan" rows="2" maxlength="255"></textarea>
        </div>
        <div class="mb-2">
          <label for="alatFoto" class="form-label small fw-semibold">Gambar Alat (JPG/PNG/WEBP, maks 2MB)</label>
          <div class="d-flex align-items-center gap-3">
            <img id="alatFotoPreview" src="" alt="Preview foto alat" class="rounded border d-none"
                 style="width: 96px; height: 54px; object-fit: cover;">
            <input type="file" class="form-control form-control-sm" id="alatFoto" name="foto"
                   accept="image/jpeg,image/png,image/webp">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Konfirmasi Hapus -->
<div class="modal fade" id="deleteAlatModal" tabindex="-1" aria-labelledby="deleteAlatLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <form method="post" action="<?= e(url('admin/alat.php')) ?>" class="modal-content">
      <?= csrfField() ?>
      <input type="hidden" name="aksi" value="delete">
      <input type="hidden" name="id_alat" id="delAlatId">
      <div class="modal-header">
        <h2 class="modal-title h6 fw-bold" id="deleteAlatLabel">Hapus Alat</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body small">
        Yakin ingin menghapus alat <strong id="delAlatNama"></strong>?
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
      </div>
    </form>
  </div>
</div>

<?php
$searchApiUrl = json_encode(url('api/search.php'));
$pageScripts = <<<HTML
<script>
(function () {
  var alatModalEl = document.getElementById('alatModal');
  var alatModal = new bootstrap.Modal(alatModalEl);
  var delModal = new bootstrap.Modal(document.getElementById('deleteAlatModal'));

  var barcodeInput = document.getElementById('alatBarcode');
  var barcodeHint = document.getElementById('barcodeGunHint');
  var kodeInput = document.getElementById('alatKode');
  var namaInput = document.getElementById('alatNama');
  var apiUrl = {$searchApiUrl};

  function focusBarcodeGun() {
    barcodeInput.focus();
    barcodeInput.select();
    barcodeHint.textContent = 'Siap! Silakan tembak barcode dengan barcode gun...';
    barcodeHint.className = 'form-text text-primary fw-semibold';
  }

  document.getElementById('btnFocusBarcodeGun').addEventListener('click', focusBarcodeGun);

  // Otomatis fokus ke kolom barcode saat modal Tambah Alat dibuka
  alatModalEl.addEventListener('shown.bs.modal', function () {
    if (document.getElementById('alatAksi').value === 'create') {
      focusBarcodeGun();
    }
  });

  // Tangkap Enter dari barcode scanner gun (HID keyboard) agar form tidak langsung submit
  barcodeInput.addEventListener('keydown', async function (e) {
    if (e.key !== 'Enter') return;
    e.preventDefault();

    var code = barcodeInput.value.trim().slice(0, 30);
    barcodeInput.value = code;
    if (code === '') return;

    // Cek apakah barcode sudah terdaftar saat tambah alat baru
    if (document.getElementById('alatAksi').value === 'create') {
      try {
        var res = await fetch(apiUrl + '?type=alat&q=' + encodeURIComponent(code));
        var json = await res.json();
        var exists = (json.data || []).find(function (item) {
          return String(item.barcode || '').toLowerCase() === code.toLowerCase();
        });
        if (exists) {
          barcodeHint.textContent = 'Barcode sudah terdaftar pada: ' + exists.nama_alat + ' (' + exists.kode_alat + ')';
          barcodeHint.className = 'form-text text-danger fw-semibold';
          AppHelper.showToast('Barcode "' + code + '" sudah terdaftar pada ' + exists.nama_alat, 'warning');
          barcodeInput.select();
          return;
        }
      } catch (err) {}
    }

    barcodeHint.textContent = 'Barcode terbaca: ' + code;
    barcodeHint.className = 'form-text text-success fw-semibold';
    AppHelper.showToast('Barcode terbaca: ' + code, 'success');

    if (kodeInput.value.trim() === '') {
      kodeInput.focus();
    } else {
      namaInput.focus();
    }
  });

  document.getElementById('btnTambahAlat').addEventListener('click', function () {
    document.getElementById('alatModalLabel').textContent = 'Tambah Alat Baru';
    document.getElementById('alatAksi').value = 'create';
    document.getElementById('alatId').value = '';
    document.getElementById('alatKode').value = '';
    document.getElementById('alatBarcode').value = '';
    document.getElementById('alatNama').value = '';
    document.getElementById('alatStok').value = '0';
    document.getElementById('alatKondisi').value = 'baik';
    document.getElementById('alatKet').value = '';
    document.getElementById('alatFoto').value = '';
    var prev = document.getElementById('alatFotoPreview');
    prev.src = '';
    prev.classList.add('d-none');
  });

  document.getElementById('alatFoto').addEventListener('change', function () {
    var file = this.files && this.files[0];
    var prev = document.getElementById('alatFotoPreview');
    if (file) {
      prev.src = URL.createObjectURL(file);
      prev.classList.remove('d-none');
    }
  });

  function bindAlatActions() {
    document.querySelectorAll('.btn-edit-alat').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.getElementById('alatModalLabel').textContent = 'Ubah Data Alat';
        document.getElementById('alatAksi').value = 'update';
        document.getElementById('alatId').value = btn.dataset.id;
        document.getElementById('alatKat').value = btn.dataset.kat;
        document.getElementById('alatKode').value = btn.dataset.kode;
        document.getElementById('alatBarcode').value = btn.dataset.barcode;
        document.getElementById('alatNama').value = btn.dataset.nama;
        document.getElementById('alatStok').value = btn.dataset.stok;
        document.getElementById('alatKondisi').value = btn.dataset.kondisi;
        document.getElementById('alatKet').value = btn.dataset.ket;
        document.getElementById('alatFoto').value = '';
        var prev = document.getElementById('alatFotoPreview');
        if (btn.dataset.foto) {
          prev.src = btn.dataset.foto;
          prev.classList.remove('d-none');
        } else {
          prev.src = '';
          prev.classList.add('d-none');
        }
        alatModal.show();
      });
    });

    document.querySelectorAll('.btn-del-alat').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.getElementById('delAlatId').value = btn.dataset.id;
        document.getElementById('delAlatNama').textContent = btn.dataset.nama;
        delModal.show();
      });
    });
  }
  bindAlatActions();

  var searchInput = document.getElementById('searchAlat');
  var filterKat = document.getElementById('filterKatAlat');
  var filterKondisi = document.getElementById('filterKondisiAlat');
  var tbody = document.getElementById('alatTbody');
  var apiUrl = {$searchApiUrl};

  function badgeKondisi(k) {
    if (k === 'baik') return 'text-bg-success';
    if (k === 'rusak ringan') return 'text-bg-warning';
    return 'text-bg-danger';
  }

  async function doSearch() {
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
        tbody.innerHTML = '<tr><td colspan="7" class="text-center text-body-secondary py-4 small">Tidak ada alat yang sesuai.</td></tr>';
        return;
      }
      tbody.innerHTML = json.data.map(function (r) {
        var stok = Number(r.stok_tersedia);
        var lowBadge = stok <= 2 ? '<span class="badge text-bg-warning ms-1">Menipis</span>' : '';
        var stokCls = stok <= 2 ? 'text-danger' : 'text-success';
        return '<tr>' +
          '<td data-label="Kode" class="font-monospace small fw-semibold">' + AppHelper.escapeHtml(r.kode_alat) + '</td>' +
          '<td data-label="Nama Alat"><div class="fw-semibold small">' + AppHelper.escapeHtml(r.nama_alat) + '</div><small class="text-body-secondary">' + AppHelper.escapeHtml(r.nama_kategori) + '</small></td>' +
          '<td data-label="Tersedia"><span class="fw-bold ' + stokCls + '">' + stok + '</span>' + lowBadge + '</td>' +
          '<td data-label="Dipinjam" class="fw-semibold text-info">' + Number(r.sedang_dipinjam) + '</td>' +
          '<td data-label="Total Aset" class="fw-semibold">' + Number(r.total_aset) + '</td>' +
          '<td data-label="Kondisi"><span class="badge ' + badgeKondisi(r.kondisi) + ' text-capitalize">' + AppHelper.escapeHtml(r.kondisi) + '</span></td>' +
          '<td data-label="Aksi" class="text-end text-nowrap">' +
            '<a href="cetak_label.php?id_alat=' + r.id_alat + '" target="_blank" class="btn btn-outline-secondary btn-sm me-1" title="Cetak label"><i class="bi bi-printer"></i></a>' +
            '<button type="button" class="btn btn-outline-primary btn-sm btn-edit-alat me-1" data-id="' + r.id_alat + '" data-kat="' + r.id_kategori + '" data-kode="' + AppHelper.escapeHtml(r.kode_alat) + '" data-barcode="' + AppHelper.escapeHtml(r.barcode || '') + '" data-nama="' + AppHelper.escapeHtml(r.nama_alat) + '" data-stok="' + stok + '" data-kondisi="' + AppHelper.escapeHtml(r.kondisi) + '" data-ket="' + AppHelper.escapeHtml(r.keterangan || '') + '" data-foto="' + AppHelper.escapeHtml(r.foto_url || '') + '"><i class="bi bi-pencil"></i></button>' +
            '<button type="button" class="btn btn-outline-danger btn-sm btn-del-alat" data-id="' + r.id_alat + '" data-nama="' + AppHelper.escapeHtml(r.nama_alat) + '"><i class="bi bi-trash"></i></button>' +
          '</td></tr>';
      }).join('');
      bindAlatActions();
    } catch (err) {
      AppHelper.showToast('Gagal mencari alat.', 'danger');
    }
  }

  searchInput.addEventListener('input', AppHelper.debounce(doSearch, 300));
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
?>
