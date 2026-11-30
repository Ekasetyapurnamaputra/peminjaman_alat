<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authUser = requireRole(['admin']);
$pdo = getDB();

// Handle POST (PRG)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfOrRedirect('admin/kategori.php');
    $aksi = (string)($_POST['aksi'] ?? '');

    try {
        if ($aksi === 'create') {
            $nama = trim((string)($_POST['nama_kategori'] ?? ''));
            $deskripsi = trim((string)($_POST['deskripsi'] ?? ''));
            if (mb_strlen($nama) < 2) {
                setFlash('danger', 'Nama kategori minimal 2 karakter.');
                redirect('admin/kategori.php');
            }
            $stmt = $pdo->prepare('INSERT INTO kategori (nama_kategori, deskripsi) VALUES (?, ?)');
            $stmt->execute([$nama, $deskripsi !== '' ? $deskripsi : null]);
            setFlash('success', 'Kategori berhasil ditambahkan.');
        } elseif ($aksi === 'update') {
            $id = (int)($_POST['id_kategori'] ?? 0);
            $nama = trim((string)($_POST['nama_kategori'] ?? ''));
            $deskripsi = trim((string)($_POST['deskripsi'] ?? ''));
            if ($id <= 0 || mb_strlen($nama) < 2) {
                setFlash('danger', 'Data kategori tidak valid.');
                redirect('admin/kategori.php');
            }
            $stmt = $pdo->prepare('UPDATE kategori SET nama_kategori = ?, deskripsi = ? WHERE id_kategori = ?');
            $stmt->execute([$nama, $deskripsi !== '' ? $deskripsi : null, $id]);
            setFlash('success', 'Kategori berhasil diperbarui.');
        } elseif ($aksi === 'delete') {
            $id = (int)($_POST['id_kategori'] ?? 0);
            $stmt = $pdo->prepare('DELETE FROM kategori WHERE id_kategori = ?');
            $stmt->execute([$id]);
            setFlash('success', 'Kategori berhasil dihapus.');
        }
    } catch (PDOException $e) {
        setFlash('danger', formatDbException($e, 'kategori'));
    }

    redirect('admin/kategori.php');
}

// Query GET
$q = trim((string)($_GET['q'] ?? ''));
$sortMap = ['nama_kategori' => 'k.nama_kategori', 'jumlah_alat' => 'jumlah_alat'];
$sortBy = $sortMap[$_GET['sort'] ?? ''] ?? 'k.nama_kategori';
$sortDir = strtoupper((string)($_GET['dir'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';

$where = '';
$params = [];
if ($q !== '') {
    $where = 'WHERE k.nama_kategori LIKE ? OR k.deskripsi LIKE ?';
    $like = "%{$q}%";
    $params = [$like, $like];
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM kategori k {$where}");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();

$meta = parsePagination($total, 10);
$stmt = $pdo->prepare(
    "SELECT k.id_kategori, k.nama_kategori, k.deskripsi, COUNT(a.id_alat) AS jumlah_alat
     FROM kategori k
     LEFT JOIN alat a ON a.id_kategori = k.id_kategori
     {$where}
     GROUP BY k.id_kategori, k.nama_kategori, k.deskripsi
     ORDER BY {$sortBy} {$sortDir}
     LIMIT ? OFFSET ?"
);
$stmt->execute(array_merge($params, [$meta['per_page'], $meta['offset']]));
$rows = $stmt->fetchAll();

$pageTitle = 'Kelola Kategori';
$activeMenu = 'kategori';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h2 class="h5 fw-bold mb-0">Daftar Kategori Alat</h2>
    <small class="text-body-secondary">Kelompokkan peralatan laboratorium RPL</small>
  </div>
  <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#kategoriModal" id="btnTambahKategori">
    <i class="bi bi-plus-lg me-1"></i> Tambah Kategori
  </button>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-body">
    <form method="get" class="row g-2 mb-3" onsubmit="return false;">
      <div class="col-sm-6 col-md-4">
        <div class="input-group input-group-sm">
          <span class="input-group-text"><i class="bi bi-search"></i></span>
          <input type="search" class="form-control" id="searchKategori" name="q" value="<?= e($q) ?>"
                 placeholder="Cari nama atau deskripsi..." aria-label="Cari kategori">
        </div>
      </div>
    </form>

    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 table-mobile-cards">
        <thead class="table-light small">
          <tr>
            <th>
              <a href="?<?= e(http_build_query(['q' => $q, 'sort' => 'nama_kategori', 'dir' => $sortDir === 'ASC' ? 'DESC' : 'ASC'])) ?>" class="text-decoration-none text-reset">
                Nama Kategori <i class="bi bi-arrow-down-up small"></i>
              </a>
            </th>
            <th>Deskripsi</th>
            <th>
              <a href="?<?= e(http_build_query(['q' => $q, 'sort' => 'jumlah_alat', 'dir' => $sortDir === 'ASC' ? 'DESC' : 'ASC'])) ?>" class="text-decoration-none text-reset">
                Jumlah Alat <i class="bi bi-arrow-down-up small"></i>
              </a>
            </th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody id="kategoriTbody">
          <?php if (empty($rows)): ?>
            <tr>
              <td colspan="4" class="text-center text-body-secondary py-4 small">Belum ada data kategori.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td data-label="Nama Kategori" class="fw-semibold"><?= e($r['nama_kategori']) ?></td>
                <td data-label="Deskripsi" class="small"><?= $r['deskripsi'] ? e($r['deskripsi']) : '<span class="text-body-secondary">-</span>' ?></td>
                <td data-label="Jumlah Alat"><span class="badge text-bg-info"><?= (int)$r['jumlah_alat'] ?> jenis</span></td>
                <td data-label="Aksi" class="text-end text-nowrap">
                  <button type="button" class="btn btn-outline-primary btn-sm btn-edit-kat"
                          data-id="<?= (int)$r['id_kategori'] ?>"
                          data-nama="<?= e($r['nama_kategori']) ?>"
                          data-deskripsi="<?= e($r['deskripsi'] ?? '') ?>"
                          aria-label="Ubah <?= e($r['nama_kategori']) ?>">
                    <i class="bi bi-pencil"></i>
                  </button>
                  <button type="button" class="btn btn-outline-danger btn-sm btn-del-kat"
                          data-id="<?= (int)$r['id_kategori'] ?>"
                          data-nama="<?= e($r['nama_kategori']) ?>"
                          aria-label="Hapus <?= e($r['nama_kategori']) ?>">
                    <i class="bi bi-trash"></i>
                  </button>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?= renderPagination($meta, ['q' => $q, 'sort' => $_GET['sort'] ?? '', 'dir' => $sortDir]) ?>
  </div>
</div>

<!-- Modal Tambah/Ubah -->
<div class="modal fade" id="kategoriModal" tabindex="-1" aria-labelledby="kategoriModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= e(url('admin/kategori.php')) ?>" class="modal-content">
      <?= csrfField() ?>
      <input type="hidden" name="aksi" id="katAksi" value="create">
      <input type="hidden" name="id_kategori" id="katId" value="">
      <div class="modal-header">
        <h2 class="modal-title h6 fw-bold" id="kategoriModalLabel">Tambah Kategori</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label for="katNama" class="form-label small fw-semibold">Nama Kategori <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="katNama" name="nama_kategori" required minlength="2" maxlength="50">
        </div>
        <div class="mb-2">
          <label for="katDeskripsi" class="form-label small fw-semibold">Deskripsi</label>
          <textarea class="form-control" id="katDeskripsi" name="deskripsi" rows="3" maxlength="255"></textarea>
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
<div class="modal fade" id="deleteKatModal" tabindex="-1" aria-labelledby="deleteKatLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <form method="post" action="<?= e(url('admin/kategori.php')) ?>" class="modal-content">
      <?= csrfField() ?>
      <input type="hidden" name="aksi" value="delete">
      <input type="hidden" name="id_kategori" id="delKatId">
      <div class="modal-header">
        <h2 class="modal-title h6 fw-bold" id="deleteKatLabel">Hapus Kategori</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body small">
        Yakin ingin menghapus kategori <strong id="delKatNama"></strong>?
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
  var katModal = new bootstrap.Modal(document.getElementById('kategoriModal'));
  var delModal = new bootstrap.Modal(document.getElementById('deleteKatModal'));

  document.getElementById('btnTambahKategori').addEventListener('click', function () {
    document.getElementById('kategoriModalLabel').textContent = 'Tambah Kategori';
    document.getElementById('katAksi').value = 'create';
    document.getElementById('katId').value = '';
    document.getElementById('katNama').value = '';
    document.getElementById('katDeskripsi').value = '';
  });

  function bindRowActions() {
    document.querySelectorAll('.btn-edit-kat').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.getElementById('kategoriModalLabel').textContent = 'Ubah Kategori';
        document.getElementById('katAksi').value = 'update';
        document.getElementById('katId').value = btn.dataset.id;
        document.getElementById('katNama').value = btn.dataset.nama;
        document.getElementById('katDeskripsi').value = btn.dataset.deskripsi;
        katModal.show();
      });
    });

    document.querySelectorAll('.btn-del-kat').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.getElementById('delKatId').value = btn.dataset.id;
        document.getElementById('delKatNama').textContent = btn.dataset.nama;
        delModal.show();
      });
    });
  }
  bindRowActions();

  var searchInput = document.getElementById('searchKategori');
  var tbody = document.getElementById('kategoriTbody');
  var apiUrl = {$searchApiUrl};

  searchInput.addEventListener('input', AppHelper.debounce(async function () {
    try {
      var res = await fetch(apiUrl + '?type=kategori&q=' + encodeURIComponent(searchInput.value.trim()));
      var json = await res.json();
      if (!json.success) return;
      if (json.data.length === 0) {
        tbody.innerHTML = '<tr><td colspan="4" class="text-center text-body-secondary py-4 small">Tidak ada kategori yang sesuai.</td></tr>';
        return;
      }
      tbody.innerHTML = json.data.map(function (r) {
        var desc = r.deskripsi ? AppHelper.escapeHtml(r.deskripsi) : '<span class="text-body-secondary">-</span>';
        return '<tr>' +
          '<td data-label="Nama Kategori" class="fw-semibold">' + AppHelper.escapeHtml(r.nama_kategori) + '</td>' +
          '<td data-label="Deskripsi" class="small">' + desc + '</td>' +
          '<td data-label="Jumlah Alat"><span class="badge text-bg-info">' + Number(r.jumlah_alat) + ' jenis</span></td>' +
          '<td data-label="Aksi" class="text-end text-nowrap">' +
            '<button type="button" class="btn btn-outline-primary btn-sm btn-edit-kat me-1" data-id="' + r.id_kategori + '" data-nama="' + AppHelper.escapeHtml(r.nama_kategori) + '" data-deskripsi="' + AppHelper.escapeHtml(r.deskripsi || '') + '"><i class="bi bi-pencil"></i></button>' +
            '<button type="button" class="btn btn-outline-danger btn-sm btn-del-kat" data-id="' + r.id_kategori + '" data-nama="' + AppHelper.escapeHtml(r.nama_kategori) + '"><i class="bi bi-trash"></i></button>' +
          '</td></tr>';
      }).join('');
      bindRowActions();
    } catch (err) {
      AppHelper.showToast('Gagal mencari kategori.', 'danger');
    }
  }, 300));
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
?>
