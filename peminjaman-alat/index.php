<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = currentUser();
if ($user) {
    redirect('admin/dashboard.php');
}
redirect('login.php');
