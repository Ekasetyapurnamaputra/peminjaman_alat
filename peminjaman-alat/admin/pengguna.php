<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authUser = requireRole(['admin']);
$pdo = getDB();

// Handle POST (PRG)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfOrRedirect('admin/pengguna.php');
    $aksi = (string)($_POST['aksi'] ?? '');

    try {
        if ($aksi === 'create' || $aksi === 'update') {
            $id = (int)($_POST['id_user'] ?? 0);
            $nama = trim((string)($_POST['nama_lengkap'] ?? ''));
            $username = trim((string)($_POST['username'] ?? ''));
            $password = (string)($_POST['password'] ?? '');
            $role = (string)($_POST['role'] ?? 'peminjam');
            $telp = trim((string)($_POST['no_telp'] ?? ''));
            $status = (string)($_POST['status'] ?? 'aktif');

            if (mb_strlen($nama) < 2 || mb_strlen($username) < 3) {
                setFlash('danger', 'Nama minimal 2 karakter dan username minimal 3 karakter.');
                redirect('admin/pengguna.php');
            }
            if (!in_array($role, ['admin', 'petugas', 'peminjam'], true)) {
                $role = 'peminjam';
            }
            if (!in_array($status, ['aktif', 'nonaktif'], true)) {
                $status = 'aktif';
            }

            if ($aksi === 'create') {
                if (mb_strlen($password) < 6) {
                    setFlash('danger', 'Password minimal 6 karakter.');
                    redirect('admin/pengguna.php');
                }
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare(
                    'INSERT INTO users (nama_lengkap, username, password, role, no_telp, status)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$nama, $username, $hash, $role, $telp !== '' ? $telp : null, $status]);
                setFlash('success', 'Pengguna berhasil ditambahkan.');
            } else {
                if ($password !== '' && mb_strlen($password) < 6) {
                    setFlash('danger', 'Password baru minimal 6 karakter.');
                    redirect('admin/pengguna.php');
                }
                if ($password !== '') {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare(
                        'UPDATE users SET nama_lengkap = ?, username = ?, password = ?, role = ?, no_telp = ?, status = ? WHERE id_user = ?'
                    );
                    $stmt->execute([$nama, $username, $hash, $role, $telp !== '' ? $telp : null, $status, $id]);
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE users SET nama_lengkap = ?, username = ?, role = ?, no_telp = ?, status = ? WHERE id_user = ?'
                    );
                    $stmt->execute([$nama, $username, $role, $telp !== '' ? $telp : null, $status, $id]);
                }
                setFlash('success', 'Data pengguna berhasil diperbarui.');
            }
        } elseif ($aksi === 'delete') {
            $id = (int)($_POST['id_user'] ?? 0);
            if ($id === (int)$authUser['id_user']) {
                setFlash('danger', 'Anda tidak dapat menghapus akun yang sedang login.');
                redirect('admin/pengguna.php');
            }
            $stmt = $pdo->prepare('DELETE FROM users WHERE id_user = ?');
            $stmt->execute([$id]);
            setFlash('success', 'Pengguna berhasil dihapus.');
        }
    } catch (PDOException $e) {
        setFlash('danger', formatDbException($e, 'user'));
    }

    redirect('admin/pengguna.php');
}

// Query GET
$q = trim((string)($_GET['q'] ?? ''));
$fRole = (string)($_GET['role'] ?? '');
$fStatus = (string)($_GET['status'] ?? '');

$sortMap = [
    'nama_lengkap' => 'nama_lengkap',
    'username' => 'username',
    'role' => 'role',
    'status' => 'status',
    'created_at' => 'created_at',
];
$sortBy = $sortMap[$_GET['sort'] ?? ''] ?? 'created_at';
$sortDir = strtoupper((string)($_GET['dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

$conds = [];
$params = [];
if ($q !== '') {
    $conds[] = '(nama_lengkap LIKE ? OR username LIKE ? OR no_telp LIKE ?)';
    $like = "%{$q}%";
    array_push($params, $like, $like, $like);
}
if (in_array($fRole, ['admin', 'petugas', 'peminjam'], true)) {
    $conds[] = 'role = ?';
    $params[] = $fRole;
}
if (in_array($fStatus, ['aktif', 'nonaktif'], true)) {
    $conds[] = 'status = ?';
    $params[] = $fStatus;
}
$where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM users {$where}");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();

$meta = parsePagination($total, 10);
$stmt = $pdo->prepare(
    "SELECT id_user, nama_lengkap, username, role, no_telp, status, created_at
     FROM users {$where}
     ORDER BY {$sortBy} {$sortDir}
     LIMIT ? OFFSET ?"
);
$stmt->execute(array_merge($params, [$meta['per_page'], $meta['offset']]));
$rows = $stmt->fetchAll();

$pageTitle = 'Kelola Pengguna';
$activeMenu = 'pengguna';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h2 class="h5 fw-bold mb-0">Manajemen Pengguna</h2>
    <small class="text-body-secondary">Kelola akun admin, petugas, dan peminjam</small>
  </div>
  <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#userModal" id="btnTambahUser">
    <i class="bi bi-plus-lg me-1"></i> Tambah Pengguna
  </button>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-body">
    <form method="get" class="row g-2 mb-3">
      <div class="col-md-4">
        <div class="input-group input-group-sm">
          <span class="input-group-text"><i class="bi bi-search"></i></span>
          <input type="search" class="form-control" id="searchUser" name="q" value="<?= e($q) ?>"
                 placeholder="Cari nama, username, telepon..." aria-label="Cari pengguna">
        </div>
      </div>
      <div class="col-6 col-md-3">
        <select name="role" id="filterRoleUser" class="form-select form-select-sm" aria-label="Filter peran">
          <option value="">Semua Peran</option>
          <option value="admin" <?= $fRole === 'admin' ? 'selected' : '' ?>>Admin</option>
          <option value="petugas" <?= $fRole === 'petugas' ? 'selected' : '' ?>>Petugas</option>
          <option value="peminjam" <?= $fRole === 'peminjam' ? 'selected' : '' ?>>Peminjam</option>
        </select>
      </div>
      <div class="col-6 col-md-3">
        <select name="status" id="filterStatusUser" class="form-select form-select-sm" aria-label="Filter status">
          <option value="">Semua Status</option>
          <option value="aktif" <?= $fStatus === 'aktif' ? 'selected' : '' ?>>Aktif</option>
          <option value="nonaktif" <?= $fStatus === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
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
            <th><a href="?<?= e(http_build_query(['q' => $q, 'role' => $fRole, 'status' => $fStatus, 'sort' => 'nama_lengkap', 'dir' => $sortDir === 'ASC' ? 'DESC' : 'ASC'])) ?>" class="text-decoration-none text-reset">Nama <i class="bi bi-arrow-down-up small"></i></a></th>
            <th><a href="?<?= e(http_build_query(['q' => $q, 'role' => $fRole, 'status' => $fStatus, 'sort' => 'role', 'dir' => $sortDir === 'ASC' ? 'DESC' : 'ASC'])) ?>" class="text-decoration-none text-reset">Peran <i class="bi bi-arrow-down-up small"></i></a></th>
            <th>No. Telepon</th>
            <th><a href="?<?= e(http_build_query(['q' => $q, 'role' => $fRole, 'status' => $fStatus, 'sort' => 'status', 'dir' => $sortDir === 'ASC' ? 'DESC' : 'ASC'])) ?>" class="text-decoration-none text-reset">Status <i class="bi bi-arrow-down-up small"></i></a></th>
            <th>Terdaftar</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody id="userTbody">
          <?php if (empty($rows)): ?>
            <tr><td colspan="6" class="text-center text-body-secondary py-4 small">Belum ada data pengguna.</td></tr>
          <?php else: ?>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td data-label="Nama">
                  <div class="fw-semibold small"><?= e($r['nama_lengkap']) ?></div>
                  <small class="text-body-secondary">@<?= e($r['username']) ?></small>
                </td>
                <td data-label="Peran"><span class="badge text-bg-primary text-capitalize"><?= e($r['role']) ?></span></td>
                <td data-label="No. Telepon" class="small"><?= $r['no_telp'] ? e($r['no_telp']) : '-' ?></td>
                <td data-label="Status"><span class="badge <?= e(statusBadgeClass($r['status'])) ?> text-capitalize"><?= e($r['status']) ?></span></td>
                <td data-label="Terdaftar" class="small"><?= e(formatWaktu($r['created_at'])) ?></td>
                <td data-label="Aksi" class="text-end text-nowrap">
                  <button type="button" class="btn btn-outline-primary btn-sm btn-edit-user"
                          data-id="<?= (int)$r['id_user'] ?>"
                          data-nama="<?= e($r['nama_lengkap']) ?>"
                          data-username="<?= e($r['username']) ?>"
                          data-role="<?= e($r['role']) ?>"
                          data-telp="<?= e($r['no_telp'] ?? '') ?>"
                          data-status="<?= e($r['status']) ?>"
                          aria-label="Ubah <?= e($r['nama_lengkap']) ?>">
                    <i class="bi bi-pencil"></i>
                  </button>
                  <button type="button" class="btn btn-outline-danger btn-sm btn-del-user"
                          <?= (int)$r['id_user'] === (int)$authUser['id_user'] ? 'disabled' : '' ?>
                          data-id="<?= (int)$r['id_user'] ?>"
                          data-nama="<?= e($r['nama_lengkap']) ?>"
                          aria-label="Hapus <?= e($r['nama_lengkap']) ?>">
                    <i class="bi bi-trash"></i>
                  </button>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?= renderPagination($meta, ['q' => $q, 'role' => $fRole, 'status' => $fStatus, 'sort' => $_GET['sort'] ?? '', 'dir' => $sortDir]) ?>
  </div>
</div>

<!-- Modal Tambah/Ubah User -->
<div class="modal fade" id="userModal" tabindex="-1" aria-labelledby="userModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= e(url('admin/pengguna.php')) ?>" class="modal-content">
      <?= csrfField() ?>
      <input type="hidden" name="aksi" id="userAksi" value="create">
      <input type="hidden" name="id_user" id="userId" value="">
      <div class="modal-header">
        <h2 class="modal-title h6 fw-bold" id="userModalLabel">Tambah Pengguna</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label for="userNama" class="form-label small fw-semibold">Nama Lengkap <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="userNama" name="nama_lengkap" required maxlength="100">
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label for="userUsername" class="form-label small fw-semibold">Username <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="userUsername" name="username" required maxlength="50">
          </div>
          <div class="col-6">
            <label for="userTelp" class="form-label small fw-semibold">No. Telepon</label>
            <input type="text" class="form-control" id="userTelp" name="no_telp" maxlength="15">
          </div>
        </div>
        <div class="mb-3">
          <label for="userPassword" class="form-label small fw-semibold" id="userPassLabel">Password <span class="text-danger">*</span></label>
          <input type="password" class="form-control" id="userPassword" name="password" minlength="6">
          <div class="form-text d-none" id="userPassHint">Kosongkan jika tidak ingin mengubah password.</div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-6">
            <label for="userRole" class="form-label small fw-semibold">Peran <span class="text-danger">*</span></label>
            <select class="form-select" id="userRole" name="role" required>
              <option value="peminjam">Peminjam</option>
              <option value="petugas">Petugas</option>
              <option value="admin">Admin</option>
            </select>
          </div>
          <div class="col-6">
            <label for="userStatus" class="form-label small fw-semibold">Status <span class="text-danger">*</span></label>
            <select class="form-select" id="userStatus" name="status" required>
              <option value="aktif">Aktif</option>
              <option value="nonaktif">Nonaktif</option>
            </select>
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
<div class="modal fade" id="deleteUserModal" tabindex="-1" aria-labelledby="deleteUserLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <form method="post" action="<?= e(url('admin/pengguna.php')) ?>" class="modal-content">
      <?= csrfField() ?>
      <input type="hidden" name="aksi" value="delete">
      <input type="hidden" name="id_user" id="delUserId">
      <div class="modal-header">
        <h2 class="modal-title h6 fw-bold" id="deleteUserLabel">Hapus Pengguna</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body small">
        Yakin ingin menghapus pengguna <strong id="delUserNama"></strong>?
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
$currentUserId = (int)$authUser['id_user'];
$pageScripts = <<<HTML
<script>
(function () {
  var userModal = new bootstrap.Modal(document.getElementById('userModal'));
  var delModal = new bootstrap.Modal(document.getElementById('deleteUserModal'));

  document.getElementById('btnTambahUser').addEventListener('click', function () {
    document.getElementById('userModalLabel').textContent = 'Tambah Pengguna';
    document.getElementById('userAksi').value = 'create';
    document.getElementById('userId').value = '';
    document.getElementById('userNama').value = '';
    document.getElementById('userUsername').value = '';
    document.getElementById('userTelp').value = '';
    document.getElementById('userPassword').value = '';
    document.getElementById('userPassword').required = true;
    document.getElementById('userPassHint').classList.add('d-none');
    document.getElementById('userRole').value = 'peminjam';
    document.getElementById('userStatus').value = 'aktif';
  });

  function bindUserActions() {
    document.querySelectorAll('.btn-edit-user').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.getElementById('userModalLabel').textContent = 'Ubah Pengguna';
        document.getElementById('userAksi').value = 'update';
        document.getElementById('userId').value = btn.dataset.id;
        document.getElementById('userNama').value = btn.dataset.nama;
        document.getElementById('userUsername').value = btn.dataset.username;
        document.getElementById('userTelp').value = btn.dataset.telp;
        document.getElementById('userPassword').value = '';
        document.getElementById('userPassword').required = false;
        document.getElementById('userPassHint').classList.remove('d-none');
        document.getElementById('userRole').value = btn.dataset.role;
        document.getElementById('userStatus').value = btn.dataset.status;
        userModal.show();
      });
    });

    document.querySelectorAll('.btn-del-user').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.getElementById('delUserId').value = btn.dataset.id;
        document.getElementById('delUserNama').textContent = btn.dataset.nama;
        delModal.show();
      });
    });
  }
  bindUserActions();

  var searchInput = document.getElementById('searchUser');
  var filterRole = document.getElementById('filterRoleUser');
  var filterStatus = document.getElementById('filterStatusUser');
  var tbody = document.getElementById('userTbody');
  var apiUrl = {$searchApiUrl};
  var selfId = {$currentUserId};

  searchInput.addEventListener('input', AppHelper.debounce(async function () {
    try {
      var qs = new URLSearchParams({
        type: 'pengguna',
        q: searchInput.value.trim(),
        role: filterRole.value,
        status: filterStatus.value
      });
      var res = await fetch(apiUrl + '?' + qs.toString());
      var json = await res.json();
      if (!json.success) return;
      if (json.data.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6" class="text-center text-body-secondary py-4 small">Tidak ada pengguna yang sesuai.</td></tr>';
        return;
      }
      tbody.innerHTML = json.data.map(function (r) {
        var stCls = r.status === 'aktif' ? 'text-bg-success' : 'text-bg-danger';
        var dis = Number(r.id_user) === selfId ? 'disabled' : '';
        return '<tr>' +
          '<td data-label="Nama"><div class="fw-semibold small">' + AppHelper.escapeHtml(r.nama_lengkap) + '</div><small class="text-body-secondary">@' + AppHelper.escapeHtml(r.username) + '</small></td>' +
          '<td data-label="Peran"><span class="badge text-bg-primary text-capitalize">' + AppHelper.escapeHtml(r.role) + '</span></td>' +
          '<td data-label="No. Telepon" class="small">' + AppHelper.escapeHtml(r.no_telp || '-') + '</td>' +
          '<td data-label="Status"><span class="badge ' + stCls + ' text-capitalize">' + AppHelper.escapeHtml(r.status) + '</span></td>' +
          '<td data-label="Terdaftar" class="small">' + AppHelper.escapeHtml(r.created_at) + '</td>' +
          '<td data-label="Aksi" class="text-end text-nowrap">' +
            '<button type="button" class="btn btn-outline-primary btn-sm btn-edit-user me-1" data-id="' + r.id_user + '" data-nama="' + AppHelper.escapeHtml(r.nama_lengkap) + '" data-username="' + AppHelper.escapeHtml(r.username) + '" data-role="' + AppHelper.escapeHtml(r.role) + '" data-telp="' + AppHelper.escapeHtml(r.no_telp || '') + '" data-status="' + AppHelper.escapeHtml(r.status) + '"><i class="bi bi-pencil"></i></button>' +
            '<button type="button" class="btn btn-outline-danger btn-sm btn-del-user" ' + dis + ' data-id="' + r.id_user + '" data-nama="' + AppHelper.escapeHtml(r.nama_lengkap) + '"><i class="bi bi-trash"></i></button>' +
          '</td></tr>';
      }).join('');
      bindUserActions();
    } catch (err) {
      AppHelper.showToast('Gagal mencari pengguna.', 'danger');
    }
  }, 300));
})();
</script>
HTML;

require __DIR__ . '/../includes/footer.php';
?>
