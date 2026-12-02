<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authUser = requireApiRole(['admin', 'petugas']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Metode tidak diizinkan.'], 405);
}

if (!verifyCsrf()) {
    jsonResponse(['success' => false, 'message' => 'Token CSRF tidak valid.'], 403);
}

$raw = file_get_contents('php://input');
$input = json_decode($raw ?: '{}', true);
if (!is_array($input)) {
    $input = $_POST;
}

$aksi = (string)($input['aksi'] ?? '');
$idPeminjaman = (int)($input['id_peminjaman'] ?? 0);
$idPetugas = (int)$authUser['id_user'];

if ($idPeminjaman <= 0) {
    jsonResponse(['success' => false, 'message' => 'ID peminjaman tidak valid.'], 400);
}

try {
    $pdo = getDB();

    if ($aksi === 'setujui') {
        $stmt = $pdo->prepare('CALL sp_setujui_peminjaman(?, ?)');
        $stmt->execute([$idPeminjaman, $idPetugas]);
        $row = $stmt->fetch() ?: null;
        $stmt->closeCursor();

        $err = extractProcedureError($row);
        if ($err !== null) {
            jsonResponse(['success' => false, 'message' => $err], 422);
        }

        jsonResponse([
            'success' => true,
            'message' => $row['pesan'] ?? 'Peminjaman berhasil disetujui.',
        ]);
    }

    if ($aksi === 'tolak') {
        $catatan = trim((string)($input['catatan'] ?? ''));
        if (mb_strlen($catatan) < 3) {
            jsonResponse(['success' => false, 'message' => 'Catatan penolakan wajib diisi minimal 3 karakter.'], 400);
        }

        $stmt = $pdo->prepare('CALL sp_tolak_peminjaman(?, ?, ?)');
        $stmt->execute([$idPeminjaman, $idPetugas, $catatan]);
        $row = $stmt->fetch() ?: null;
        $stmt->closeCursor();

        $err = extractProcedureError($row);
        if ($err !== null) {
            jsonResponse(['success' => false, 'message' => $err], 422);
        }

        jsonResponse([
            'success' => true,
            'message' => $row['pesan'] ?? 'Peminjaman berhasil ditolak.',
        ]);
    }

    if ($aksi === 'kembalikan') {
        $tglKembali = (string)($input['tgl_kembali'] ?? '');
        $kondisi = (string)($input['kondisi'] ?? 'baik');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglKembali)) {
            jsonResponse(['success' => false, 'message' => 'Format tanggal kembali tidak valid.'], 400);
        }
        if (!in_array($kondisi, ['baik', 'rusak ringan', 'rusak berat'], true)) {
            jsonResponse(['success' => false, 'message' => 'Kondisi kembali tidak valid.'], 400);
        }

        $stmt = $pdo->prepare('CALL sp_proses_pengembalian(?, ?, ?, ?)');
        $stmt->execute([$idPeminjaman, $idPetugas, $tglKembali, $kondisi]);
        $row = $stmt->fetch() ?: null;
        $stmt->closeCursor();

        $err = extractProcedureError($row);
        if ($err !== null) {
            jsonResponse(['success' => false, 'message' => $err], 422);
        }

        $hari = (int)($row['hari_terlambat'] ?? 0);
        $denda = (float)($row['denda'] ?? 0);

        jsonResponse([
            'success' => true,
            'message' => $hari > 0
                ? "Pengembalian diproses. Terlambat {$hari} hari, denda " . formatRupiah($denda)
                : 'Pengembalian berhasil diproses tanpa denda.',
            'data' => [
                'hari_terlambat' => $hari,
                'denda' => $denda,
            ],
        ]);
    }

    jsonResponse(['success' => false, 'message' => 'Aksi tidak dikenali.'], 400);
} catch (PDOException $e) {
    $sqlState = (string)($e->errorInfo[0] ?? $e->getCode());
    $status = ($sqlState === '45000' || (int)($e->errorInfo[1] ?? 0) === 1644) ? 422 : 500;
    jsonResponse(['success' => false, 'message' => formatDbException($e, 'peminjaman')], $status);
}
