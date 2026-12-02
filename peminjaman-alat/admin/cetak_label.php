<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authUser = requireRole(['admin', 'petugas']);
$pdo = getDB();
$rolePrefix = $authUser['role'] === 'petugas' ? 'petugas' : 'admin';

$idAlat = (int)($_GET['id_alat'] ?? 0);
$idPeminjaman = (int)($_GET['id_peminjaman'] ?? 0);
$semua = isset($_GET['semua']) && $_GET['semua'] === '1';
$perUnit = !isset($_GET['per_unit']) || $_GET['per_unit'] === '1';
$qtyParam = isset($_GET['qty']) ? max(1, min(100, (int)$_GET['qty'])) : null;
$startNum = isset($_GET['start']) ? max(1, (int)$_GET['start']) : 1;

function makeUnitCode(string $baseCode, int $unitNumber, ?int $idPeminjaman = null): string
{
    $pad = str_pad((string)$unitNumber, 2, '0', STR_PAD_LEFT);
    if ($idPeminjaman !== null && $idPeminjaman > 0) {
        return $baseCode . '-P' . $idPeminjaman . '-U' . $pad;
    }
    return $baseCode . '-U' . $pad;
}

$labels = [];
$modeTitle = 'Cetak Label Barcode Alat';
$backUrl = url($rolePrefix . '/alat.php');
$showQtyControl = false;
$currentQty = 1;

if ($idPeminjaman > 0) {
    $stmt = $pdo->prepare("
        SELECT p.id_peminjaman, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana, p.status,
               u.nama_lengkap AS nama_peminjam, u.username,
               a.id_alat, a.kode_alat, COALESCE(NULLIF(a.barcode, ''), a.kode_alat) AS barcode,
               a.nama_alat, k.nama_kategori
        FROM peminjaman p
        JOIN users u ON u.id_user = p.id_user
        JOIN alat a ON a.id_alat = p.id_alat
        JOIN kategori k ON k.id_kategori = a.id_kategori
        WHERE p.id_peminjaman = ?
        LIMIT 1
    ");
    $stmt->execute([$idPeminjaman]);
    $pinjam = $stmt->fetch();

    if (!$pinjam) {
        setFlash('danger', 'Data peminjaman tidak ditemukan.');
        redirect('admin/peminjaman.php');
    }

    $currentQty = $qtyParam ?? max(1, min(100, (int)$pinjam['jumlah']));
    $showQtyControl = true;
    $modeTitle = 'Label Alat Dipinjam #' . $idPeminjaman;
    $backUrl = url($rolePrefix . '/peminjaman.php');

    for ($i = 0; $i < $currentQty; $i++) {
        $unitNo = $startNum + $i;
        $uniqueCode = makeUnitCode($pinjam['barcode'], $unitNo, (int)$pinjam['id_peminjaman']);
        $labels[] = [
            'kode_alat' => $pinjam['kode_alat'],
            'unit_code' => $uniqueCode,
            'unit_label' => 'Unit ' . ($i + 1) . '/' . $currentQty,
            'nama_alat' => $pinjam['nama_alat'],
            'nama_kategori' => $pinjam['nama_kategori'],
            'pinjam_info' => 'Pinjam #' . $pinjam['id_peminjaman'] . ' • ' . $pinjam['nama_peminjam'],
            'jadwal_info' => formatTanggal($pinjam['tgl_pinjam']) . ' s/d ' . formatTanggal($pinjam['tgl_kembali_rencana']),
        ];
    }
} elseif ($idAlat > 0) {
    $stmt = $pdo->prepare("
        SELECT a.id_alat, a.kode_alat, COALESCE(NULLIF(a.barcode, ''), a.kode_alat) AS barcode,
               a.nama_alat, k.nama_kategori, v.total_aset
        FROM alat a
        JOIN kategori k ON k.id_kategori = a.id_kategori
        JOIN v_inventaris_alat v ON v.id_alat = a.id_alat
        WHERE a.id_alat = ?
        LIMIT 1
    ");
    $stmt->execute([$idAlat]);
    $alat = $stmt->fetch();

    if (!$alat) {
        setFlash('danger', 'Data alat tidak ditemukan.');
        redirect('admin/alat.php');
    }

    $currentQty = $qtyParam ?? max(1, min(100, (int)$alat['total_aset']));
    $showQtyControl = true;
    $modeTitle = 'Label Alat: ' . $alat['nama_alat'];

    for ($i = 0; $i < $currentQty; $i++) {
        $unitNo = $startNum + $i;
        $uniqueCode = makeUnitCode($alat['barcode'], $unitNo);
        $labels[] = [
            'kode_alat' => $alat['kode_alat'],
            'unit_code' => $uniqueCode,
            'unit_label' => 'Unit #' . str_pad((string)$unitNo, 3, '0', STR_PAD_LEFT),
            'nama_alat' => $alat['nama_alat'],
            'nama_kategori' => $alat['nama_kategori'],
            'pinjam_info' => null,
            'jadwal_info' => null,
        ];
    }
} elseif ($semua) {
    $rows = $pdo->query("
        SELECT a.kode_alat, COALESCE(NULLIF(a.barcode, ''), a.kode_alat) AS barcode,
               a.nama_alat, k.nama_kategori, v.total_aset
        FROM alat a
        JOIN kategori k ON k.id_kategori = a.id_kategori
        JOIN v_inventaris_alat v ON v.id_alat = a.id_alat
        ORDER BY a.kode_alat ASC
    ")->fetchAll();

    $modeTitle = 'Cetak Semua Label Alat';
    foreach ($rows as $r) {
        $count = $perUnit ? max(1, min(100, (int)$r['total_aset'])) : 1;
        for ($unitNo = 1; $unitNo <= $count; $unitNo++) {
            $uniqueCode = makeUnitCode($r['barcode'], $unitNo);
            $labels[] = [
                'kode_alat' => $r['kode_alat'],
                'unit_code' => $uniqueCode,
                'unit_label' => 'Unit #' . str_pad((string)$unitNo, 3, '0', STR_PAD_LEFT),
                'nama_alat' => $r['nama_alat'],
                'nama_kategori' => $r['nama_kategori'],
                'pinjam_info' => null,
                'jadwal_info' => null,
            ];
        }
    }
} else {
    setFlash('warning', 'Pilih alat atau peminjaman yang akan dicetak labelnya.');
    redirect('admin/alat.php');
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($modeTitle) ?> - Lab RPL</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    body {
      background-color: #f8f9fa;
    }
    .label-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
      gap: 12px;
    }
    .label-card {
      background: #fff;
      border: 1px dashed #6c757d;
      border-radius: 6px;
      padding: 10px 12px;
      text-align: center;
      break-inside: avoid;
      page-break-inside: avoid;
    }
    .label-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      font-size: 10.5px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.3px;
      color: #495057;
      border-bottom: 1px solid #dee2e6;
      padding-bottom: 4px;
      margin-bottom: 6px;
    }
    .label-name {
      font-size: 13px;
      font-weight: 700;
      color: #111;
      line-height: 1.25;
      margin-bottom: 2px;
    }
    .label-cat {
      font-size: 11px;
      color: #6c757d;
      margin-bottom: 4px;
    }
    .label-barcode {
      max-width: 100%;
      height: auto;
    }
    .label-pinjam {
      margin-top: 4px;
      padding-top: 4px;
      border-top: 1px dotted #ced4da;
      font-size: 10.5px;
      color: #212529;
      line-height: 1.3;
    }
    @media print {
      body {
        background: #fff !important;
      }
      .no-print {
        display: none !important;
      }
      .container-fluid {
        padding: 0 !important;
      }
      .label-grid {
        grid-template-columns: repeat(3, 1fr);
        gap: 8px;
      }
      .label-card {
        border: 1px dashed #999;
      }
    }
  </style>
</head>
<body>
  <div class="container-fluid py-3 px-3 px-lg-4">
    <div class="card border-0 shadow-sm mb-3 no-print">
      <div class="card-body py-2.5 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2">
          <a href="<?= e($backUrl) ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Kembali
          </a>
          <h1 class="h6 fw-bold mb-0"><?= e($modeTitle) ?></h1>
          <span class="badge text-bg-secondary"><?= count($labels) ?> label unik</span>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
          <?php if ($semua): ?>
            <a href="?semua=1&amp;per_unit=<?= $perUnit ? '0' : '1' ?>" class="btn btn-outline-secondary btn-sm">
              <?= $perUnit ? 'Mode: Semua Unit' : 'Mode: 1 per Jenis' ?>
            </a>
          <?php endif; ?>
          <?php if ($showQtyControl): ?>
            <form method="get" class="d-flex flex-wrap align-items-center gap-1">
              <?php if ($idAlat > 0): ?>
                <input type="hidden" name="id_alat" value="<?= $idAlat ?>">
              <?php endif; ?>
              <?php if ($idPeminjaman > 0): ?>
                <input type="hidden" name="id_peminjaman" value="<?= $idPeminjaman ?>">
              <?php endif; ?>
              <label for="startInput" class="small text-body-secondary">Mulai No:</label>
              <input type="number" id="startInput" name="start" value="<?= $startNum ?>" min="1" max="999"
                     class="form-control form-control-sm" style="width: 70px;">
              <label for="qtyInput" class="small text-body-secondary ms-1">Jumlah:</label>
              <input type="number" id="qtyInput" name="qty" value="<?= $currentQty ?>" min="1" max="100"
                     class="form-control form-control-sm" style="width: 70px;">
              <button type="submit" class="btn btn-outline-primary btn-sm">Terapkan</button>
            </form>
          <?php endif; ?>
          <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Cetak Label
          </button>
        </div>
      </div>
    </div>

    <?php if (empty($labels)): ?>
      <div class="alert alert-info small">Tidak ada label alat untuk dicetak.</div>
    <?php else: ?>
      <div class="label-grid">
        <?php foreach ($labels as $idx => $lbl): ?>
          <div class="label-card">
            <div class="label-header">
              <span>Lab RPL • <?= e($lbl['kode_alat']) ?></span>
              <span><?= e($lbl['unit_label']) ?></span>
            </div>
            <div class="label-name"><?= e($lbl['nama_alat']) ?></div>
            <div class="label-cat"><?= e($lbl['nama_kategori']) ?></div>
            <svg class="label-barcode js-barcode"
                 data-value="<?= e($lbl['unit_code']) ?>"
                 id="bc-<?= $idx ?>"></svg>
            <?php if (!empty($lbl['pinjam_info'])): ?>
              <div class="label-pinjam">
                <div class="fw-semibold"><?= e($lbl['pinjam_info']) ?></div>
                <div><?= e($lbl['jadwal_info']) ?></div>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
  <script>
    (function () {
      if (typeof JsBarcode === 'undefined') return;
      document.querySelectorAll('.js-barcode').forEach(function (svg) {
        var val = svg.getAttribute('data-value') || '';
        if (!val) return;
        try {
          JsBarcode(svg, val, {
            format: 'CODE128',
            width: 1.8,
            height: 48,
            displayValue: true,
            fontSize: 11,
            margin: 8
          });
        } catch (e) {}
      });
    })();
  </script>
</body>
</html>
