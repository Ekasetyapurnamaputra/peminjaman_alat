<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$existing = currentUser();
if ($existing) {
    $home = match ($existing['role']) {
        'admin' => 'admin/dashboard.php',
        'petugas' => 'petugas/dashboard.php',
        default => 'peminjam/dashboard.php',
    };
    redirect($home);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfOrRedirect('login.php');

    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        setFlash('danger', 'Username dan password wajib diisi.');
        redirect('login.php');
    }

    try {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            'SELECT id_user, nama_lengkap, username, password, role, status FROM users WHERE username = ? LIMIT 1'
        );
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if (!$user) {
            setFlash('danger', 'Username atau password salah.');
            redirect('login.php');
        }

        $check = verifyUserPassword($password, $user['password']);
        if (!$check['valid']) {
            setFlash('danger', 'Username atau password salah.');
            redirect('login.php');
        }

        if ($user['status'] !== 'aktif') {
            setFlash('danger', 'Akun Anda berstatus nonaktif. Hubungi administrator.');
            redirect('login.php');
        }

        // Auto-upgrade legacy SHA2-256 ke password_hash()
        if ($check['needs_upgrade']) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $upd = $pdo->prepare('UPDATE users SET password = ? WHERE id_user = ?');
            $upd->execute([$newHash, (int)$user['id_user']]);
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id_user'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['user_name'] = $user['nama_lengkap'];

        setFlash('success', 'Selamat datang, ' . $user['nama_lengkap'] . '!');
        $home = match ($user['role']) {
            'admin' => 'admin/dashboard.php',
            'petugas' => 'petugas/dashboard.php',
            default => 'peminjam/dashboard.php',
        };
        redirect($home);
    } catch (PDOException $e) {
        setFlash('danger', formatDbException($e));
        redirect('login.php');
    }
}

$flashes = getFlashes();
$csrf = csrfToken();
?>
<!doctype html>
<html lang="id" data-bs-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login - Peminjaman Alat Lab RPL</title>
  <script>
    (function () {
      var saved = localStorage.getItem('peminjaman_theme');
      if (saved === 'dark') document.documentElement.setAttribute('data-bs-theme', 'dark');
    })();
  </script>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="d-flex align-items-center justify-content-center min-vh-100 p-3">
  <button type="button" id="themeToggleBtn" class="btn btn-outline-secondary btn-sm position-fixed top-0 end-0 m-3"
          aria-label="Ubah mode gelap atau terang">
    <i class="bi bi-moon-stars" id="themeIcon"></i>
  </button>

  <div class="card shadow-sm border-0" style="max-width: 420px; width: 100%;">
    <div class="card-body p-4 p-sm-5">
      <div class="text-center mb-4">
        <div class="brand-badge mx-auto mb-3" style="width: 48px; height: 48px; font-size: 1.4rem;">
          <i class="bi bi-cpu"></i>
        </div>
        <h1 class="h5 fw-bold mb-1">Aplikasi Peminjaman Alat</h1>
        <p class="text-body-secondary small mb-0">Laboratorium RPL • Sistem Peminjaman Alat</p>
      </div>

      <?php foreach ($flashes as $fl): ?>
        <div class="alert alert-<?= e($fl['type']) ?> small py-2" role="alert">
          <?= e($fl['message']) ?>
        </div>
      <?php endforeach; ?>

      <form method="post" action="<?= e(url('login.php')) ?>" novalidate>
        <?= csrfField() ?>
        <div class="mb-3">
          <label for="username" class="form-label small fw-semibold">Username</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-person"></i></span>
            <input type="text" class="form-control" id="username" name="username"
                   placeholder="Masukkan username" autocomplete="username" required autofocus>
          </div>
        </div>

        <div class="mb-4">
          <label for="password" class="form-label small fw-semibold">Password</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-lock"></i></span>
            <input type="password" class="form-control" id="password" name="password"
                   placeholder="Masukkan password" autocomplete="current-password" required>
            <button class="btn btn-outline-secondary" type="button" id="togglePassword"
                    aria-label="Tampilkan atau sembunyikan password">
              <i class="bi bi-eye"></i>
            </button>
          </div>
        </div>

        <button type="submit" class="btn btn-primary w-100 fw-semibold">
          <i class="bi bi-box-arrow-in-right me-1"></i> Masuk
        </button>
      </form>

      <div class="mt-4 pt-3 border-top">
        <p class="small fw-semibold text-body-secondary mb-2">
          <i class="bi bi-info-circle me-1"></i> Catatan Akun Contoh:
        </p>
        <div class="list-group list-group-flush border rounded small">
          <button type="button" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2 btn-fill-demo"
                  data-user="admin" data-pass="admin123">
            <span><span class="badge text-bg-primary me-1">Admin</span> <code>admin</code> / <code>admin123</code></span>
            <span class="text-primary" style="font-size: 0.75rem;">Isi</span>
          </button>
          <button type="button" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2 btn-fill-demo"
                  data-user="petugas1" data-pass="petugas123">
            <span><span class="badge text-bg-info me-1">Petugas</span> <code>petugas1</code> / <code>petugas123</code></span>
            <span class="text-primary" style="font-size: 0.75rem;">Isi</span>
          </button>
          <button type="button" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2 btn-fill-demo"
                  data-user="siswa1" data-pass="siswa123">
            <span><span class="badge text-bg-secondary me-1">Peminjam</span> <code>siswa1</code> / <code>siswa123</code></span>
            <span class="text-primary" style="font-size: 0.75rem;">Isi</span>
          </button>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="<?= e(url('assets/js/app.js')) ?>"></script>
  <script>
    document.getElementById('togglePassword').addEventListener('click', function () {
      var input = document.getElementById('password');
      var icon = this.querySelector('i');
      if (input.type === 'password') {
        input.type = 'text';
        icon.className = 'bi bi-eye-slash';
      } else {
        input.type = 'password';
        icon.className = 'bi bi-eye';
      }
    });

    document.querySelectorAll('.btn-fill-demo').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.getElementById('username').value = btn.dataset.user;
        document.getElementById('password').value = btn.dataset.pass;
        document.getElementById('username').focus();
      });
    });
  </script>
</body>
</html>
