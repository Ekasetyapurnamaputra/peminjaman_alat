<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = currentUser();
if ($user) {
    $home = match ($user['role']) {
        'admin' => 'admin/dashboard.php',
        'petugas' => 'petugas/dashboard.php',
        default => 'peminjam/dashboard.php',
    };
    redirect($home);
}
redirect('login.php');
