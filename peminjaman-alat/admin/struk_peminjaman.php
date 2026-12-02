<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authUser = requireRole(['admin', 'petugas', 'peminjam']);
$pdo = getDB();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    setFlash('danger', 'ID peminjaman tidak valid.');
    redirect($authUser['role'] === 'peminjam' ? 'peminjam/riwayat.php' : $authUser['role'] . '/peminjaman.php');
}

$stmt = $pdo->prepare("
    SELECT p.*, u.nama_lengkap AS nama_peminjam,
           pt.nama_lengkap AS nama_petugas,
           a.kode_alat, a.nama_alat,
           pg.id_pengembalian, pg.tgl_kembali AS tgl_kembali_aktual, pg.kondisi_kembali,
           pg.hari_terlambat, pg.denda
    FROM peminjaman p
    JOIN users u ON u.id_user = p.id_user
    JOIN alat a ON a.id_alat = p.id_alat
    LEFT JOIN users pt ON pt.id_user = p.id_petugas
    LEFT JOIN pengembalian pg ON pg.id_peminjaman = p.id_peminjaman
    WHERE p.id_peminjaman = ?
    LIMIT 1
");
$stmt->execute([$id]);
$row = $stmt->fetch();

if (!$row) {
    setFlash('danger', 'Data peminjaman tidak ditemukan.');
    redirect($authUser['role'] === 'peminjam' ? 'peminjam/riwayat.php' : $authUser['role'] . '/peminjaman.php');
}

if ($authUser['role'] === 'peminjam' && (int)$row['id_user'] !== (int)$authUser['id_user']) {
    setFlash('danger', 'Anda tidak memiliki akses ke struk peminjaman ini.');
    redirect('peminjam/riwayat.php');
}

$backUrl = match ($authUser['role']) {
    'admin' => url('admin/peminjaman.php'),
    'petugas' => url('petugas/peminjaman.php'),
    default => url('peminjam/riwayat.php'),
};
$barcodeNota = 'PJM-' . (int)$row['id_peminjaman'];
$flashes = getFlashes();
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Struk <?= e($barcodeNota) ?> - Lab RPL</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    body {
      background-color: #eef2f7;
      font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
    }
    .struk-epson {
      width: 100%;
      max-width: 78mm;
      margin: 0 auto;
      background: #fff;
      border-radius: 14px;
      padding: 18px 16px;
      color: #1e293b;
      font-size: 12.5px;
      line-height: 1.45;
      box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
    }
    .struk-logo {
      width: 38px;
      height: 38px;
      border-radius: 10px;
      background: #0d6efd;
      color: #fff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 18px;
      margin-bottom: 6px;
    }
    .struk-divider {
      border-top: 1.5px dashed #cbd5e1;
      margin: 11px 0;
    }
    .struk-row {
      display: flex;
      justify-content: space-between;
      align-items: baseline;
      gap: 10px;
      margin-bottom: 5px;
    }
    .struk-row .lbl {
      color: #64748b;
      font-size: 12px;
      white-space: nowrap;
    }
    .struk-row .val {
      font-weight: 600;
      text-align: right;
      color: #0f172a;
      word-break: break-word;
    }
    .struk-item-box {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      padding: 10px 12px;
      margin: 8px 0;
    }
    .struk-note {
      background: #fffbeb;
      border: 1px solid #fde68a;
      color: #92400e;
      border-radius: 8px;
      padding: 8px 10px;
      font-size: 11px;
      text-align: center;
      line-height: 1.35;
    }
    @media print {
      @page {
        size: 80mm auto;
        margin: 2mm;
      }
      body {
        background: #fff !important;
        margin: 0 !important;
        padding: 0 !important;
      }
      .no-print {
        display: none !important;
      }
      .struk-epson {
        border-radius: 0;
        box-shadow: none !important;
        max-width: 100%;
        width: 74mm;
        padding: 4px 2px;
      }
      .struk-item-box, .struk-note {
        background: #fff !important;
        border-color: #94a3b8 !important;
        color: #000 !important;
      }
    }
  </style>
</head>
<body class="py-3 px-2">
  <div class="mx-auto" style="max-width: 84mm;">
    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
      <a href="<?= e($backUrl) ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Kembali
      </a>
      <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
        <i class="bi bi-printer me-1"></i> Cetak Struk Epson
      </button>
    </div>

    <?php foreach ($flashes as $fl): ?>
      <div class="alert alert-<?= e($fl['type']) ?> small py-2 no-print" role="alert">
        <?= e($fl['message']) ?>
      </div>
    <?php endforeach; ?>

    <div class="struk-epson">
      <div class="text-center">
        <div class="struk-logo"><i class="bi bi-cpu"></i></div>
        <div class="fw-bold" style="font-size: 14px;">Laboratorium RPL Sekolah</div>
        <div class="text-muted" style="font-size: 11.5px;">Bukti Peminjaman Alat</div>
        <div class="mt-2 d-flex justify-content-center align-items-center gap-2">
          <span class="badge rounded-pill text-bg-dark"><?= e($barcodeNota) ?></span>
          <span class="badge rounded-pill <?= e(statusBadgeClass($row['status'])) ?> text-capitalize"><?= e($row['status']) ?></span>
        </div>
      </div>

      <div class="struk-divider"></div>

      <div class="struk-row">
        <span class="lbl">Peminjam</span>
        <span class="val"><?= e($row['nama_peminjam']) ?></span>
      </div>
      <div class="struk-row">
        <span class="lbl">Petugas</span>
        <span class="val"><?= e($row['nama_petugas'] ?: '-') ?></span>
      </div>

      <div class="struk-item-box">
        <div class="d-flex justify-content-between align-items-start gap-2">
          <div>
            <div class="fw-bold" style="font-size: 13px; color: #0f172a;"><?= e($row['nama_alat']) ?></div>
            <div style="font-size: 11px; color: #64748b;">Kode: <?= e($row['kode_alat']) ?></div>
          </div>
          <span class="badge text-bg-primary rounded-pill"><?= (int)$row['jumlah'] ?> unit</span>
        </div>
      </div>

      <div class="struk-row">
        <span class="lbl">Tgl Pinjam</span>
        <span class="val"><?= e(formatTanggal($row['tgl_pinjam'])) ?></span>
      </div>
      <div class="struk-row">
        <span class="lbl">Batas Kembali</span>
        <span class="val text-danger"><?= e(formatTanggal($row['tgl_kembali_rencana'])) ?></span>
      </div>

      <?php if (!empty($row['id_pengembalian'])): ?>
        <div class="struk-divider"></div>
        <div class="struk-row">
          <span class="lbl">Dikembalikan</span>
          <span class="val"><?= e(formatTanggal($row['tgl_kembali_aktual'])) ?> (<?= e($row['kondisi_kembali']) ?>)</span>
        </div>
        <div class="struk-row">
          <span class="lbl">Denda (<?= (int)$row['hari_terlambat'] ?> hr)</span>
          <span class="val text-danger"><?= e(formatRupiah($row['denda'])) ?></span>
        </div>
      <?php endif; ?>

      <div class="struk-divider"></div>

      <div class="text-center mb-2">
        <svg id="strukBarcode" data-value="<?= e($barcodeNota) ?>"></svg>
      </div>

      <div class="struk-note">
        Scan barcode di atas saat pengembalian alat.<br>
        Denda keterlambatan <strong>Rp2.000/hari/unit</strong>.
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
  <script>
    (function () {
      var svg = document.getElementById('strukBarcode');
      if (svg && typeof JsBarcode !== 'undefined') {
        try {
          JsBarcode(svg, svg.getAttribute('data-value'), {
            format: 'CODE128',
            width: 1.7,
            height: 40,
            displayValue: true,
            fontSize: 12,
            margin: 2
          });
        } catch (e) {}
      }
    })();
  </script>
</body>
</html>
