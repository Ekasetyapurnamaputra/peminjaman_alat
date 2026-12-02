<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authUser = requireApiRole(['admin', 'petugas', 'peminjam']);

$type = (string)($_GET['type'] ?? '');
$q = trim((string)($_GET['q'] ?? ''));

try {
    $pdo = getDB();

    if ($type === 'kategori') {
        if (!in_array($authUser['role'], ['admin', 'petugas'], true)) {
            jsonResponse(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }
        $params = [];
        $where = '';
        if ($q !== '') {
            $where = 'WHERE k.nama_kategori LIKE ? OR k.deskripsi LIKE ?';
            $like = "%{$q}%";
            $params = [$like, $like];
        }
        $stmt = $pdo->prepare(
            "SELECT k.id_kategori, k.nama_kategori, k.deskripsi, COUNT(a.id_alat) AS jumlah_alat
             FROM kategori k
             LEFT JOIN alat a ON a.id_kategori = k.id_kategori
             {$where}
             GROUP BY k.id_kategori, k.nama_kategori, k.deskripsi
             ORDER BY k.nama_kategori ASC
             LIMIT 50"
        );
        $stmt->execute($params);
        jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
    }

    if ($type === 'alat') {
        $conds = [];
        $params = [];
        if ($q !== '') {
            $baseQ = preg_replace('/(?:-P\d+)?-U\d+$/i', '', $q);
            $conds[] = '(v.kode_alat LIKE ? OR v.barcode LIKE ? OR v.nama_alat LIKE ? OR v.nama_kategori LIKE ?)';
            $like = '%' . ($baseQ !== '' ? $baseQ : $q) . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if (!empty($_GET['id_kategori'])) {
            $conds[] = 'a.id_kategori = ?';
            $params[] = (int)$_GET['id_kategori'];
        }
        if (!empty($_GET['kondisi']) && in_array($_GET['kondisi'], ['baik', 'rusak ringan', 'rusak berat'], true)) {
            $conds[] = 'v.kondisi = ?';
            $params[] = $_GET['kondisi'];
        }
        $where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';

        $stmt = $pdo->prepare(
            "SELECT v.id_alat, v.kode_alat, v.barcode, v.nama_alat, v.nama_kategori, v.kondisi,
                    v.stok_tersedia, v.sedang_dipinjam, v.total_aset, a.id_kategori, a.keterangan
             FROM v_inventaris_alat v
             JOIN alat a ON a.id_alat = v.id_alat
             {$where}
             ORDER BY v.id_alat DESC
             LIMIT 50"
        );
        $stmt->execute($params);
        $items = $stmt->fetchAll();
        foreach ($items as &$item) {
            $item['foto_url'] = alatPhotoUrl(
                (string)$item['kode_alat'],
                (string)$item['nama_alat'],
                (string)($item['nama_kategori'] ?? '')
            );
        }
        unset($item);
        jsonResponse(['success' => true, 'data' => $items]);
    }

    if ($type === 'pengguna') {
        if ($authUser['role'] !== 'admin') {
            jsonResponse(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }
        $conds = [];
        $params = [];
        if ($q !== '') {
            $conds[] = '(nama_lengkap LIKE ? OR username LIKE ? OR no_telp LIKE ?)';
            $like = "%{$q}%";
            array_push($params, $like, $like, $like);
        }
        if (!empty($_GET['role']) && in_array($_GET['role'], ['admin', 'petugas', 'peminjam'], true)) {
            $conds[] = 'role = ?';
            $params[] = $_GET['role'];
        }
        if (!empty($_GET['status']) && in_array($_GET['status'], ['aktif', 'nonaktif'], true)) {
            $conds[] = 'status = ?';
            $params[] = $_GET['status'];
        }
        $where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';

        $stmt = $pdo->prepare(
            "SELECT id_user, nama_lengkap, username, role, no_telp, status, created_at
             FROM users {$where}
             ORDER BY id_user DESC
             LIMIT 50"
        );
        $stmt->execute($params);
        jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
    }

    if ($type === 'peminjaman') {
        $conds = [];
        $params = [];
        if ($authUser['role'] === 'peminjam') {
            $conds[] = 'p.id_user = ?';
            $params[] = (int)$authUser['id_user'];
        }
        if ($q !== '') {
            if (preg_match('/^(?:PJM-|#)(\d+)$/i', $q, $m)) {
                $conds[] = 'p.id_peminjaman = ?';
                $params[] = (int)$m[1];
            } else {
                $conds[] = '(u.nama_lengkap LIKE ? OR u.username LIKE ? OR a.nama_alat LIKE ? OR a.kode_alat LIKE ?)';
                $like = "%{$q}%";
                array_push($params, $like, $like, $like, $like);
            }
        }
        $status = (string)($_GET['status'] ?? '');
        if ($status === 'terlambat') {
            $conds[] = "p.status = 'disetujui' AND p.tgl_kembali_rencana < CURDATE()";
        } elseif (in_array($status, ['menunggu', 'disetujui', 'ditolak', 'dikembalikan'], true)) {
            $conds[] = 'p.status = ?';
            $params[] = $status;
        }
        if (!empty($_GET['start_date'])) {
            $conds[] = 'p.tgl_pinjam >= ?';
            $params[] = $_GET['start_date'];
        }
        if (!empty($_GET['end_date'])) {
            $conds[] = 'p.tgl_pinjam <= ?';
            $params[] = $_GET['end_date'];
        }
        $where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';

        $stmt = $pdo->prepare(
            "SELECT p.id_peminjaman, p.jumlah, p.tgl_pengajuan, p.tgl_pinjam, p.tgl_kembali_rencana,
                    p.status, p.catatan, u.nama_lengkap AS nama_peminjam, u.username,
                    a.kode_alat, a.nama_alat,
                    CASE WHEN p.status = 'disetujui' AND p.tgl_kembali_rencana < CURDATE() THEN 1 ELSE 0 END AS is_terlambat
             FROM peminjaman p
             JOIN users u ON u.id_user = p.id_user
             JOIN alat a ON a.id_alat = p.id_alat
             {$where}
             ORDER BY p.tgl_pengajuan DESC
             LIMIT 50"
        );
        $stmt->execute($params);
        jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
    }

    jsonResponse(['success' => false, 'message' => 'Tipe pencarian tidak valid.'], 400);
} catch (PDOException $e) {
    jsonResponse(['success' => false, 'message' => formatDbException($e)], 500);
}
