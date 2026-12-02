<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$authUser = requireRole(['admin']);
$pdo = getDB();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    setFlash('danger', 'ID peminjaman tidak valid.');
    redirect('admin/peminjaman.php');
}

$stmt = $pdo->prepare("
    SELECT p.*, u.nama_lengkap AS nama_peminjam, u.username, u.no_telp,
           pt.nama_lengkap AS nama_petugas,
           a.kode_alat, a.nama_alat, k.nama_kategori,
           pg.id_pengembalian, pg.tgl_kembali AS tgl_kembali_aktual, pg.kondisi_kembali,
           pg.hari_terlambat, pg.denda,
           CASE WHEN p.status = 'disetujui' AND p.tgl_kembali_rencana < CURDATE() THEN 1 ELSE 0 END AS is_terlambat
    FROM peminjaman p
    JOIN users u ON u.id_user = p.id_user
    JOIN alat a ON a.id_alat = p.id_alat
    JOIN kategori k ON k.id_kategori = a.id_kategori
    LEFT JOIN users pt ON pt.id_user = p.id_petugas
    LEFT JOIN pengembalian pg ON pg.id_peminjaman = p.id_peminjaman
    WHERE p.id_peminjaman = ?
    LIMIT 1
");
$stmt->execute([$id]);
$row = $stmt->fetch();

if (!$row) {
    setFlash('danger', 'Data peminjaman tidak ditemukan.');
    redirect('admin/peminjaman.php');
}

$pageTitle = 'Detail Peminjaman #' . $id;
$activeMenu = 'peminjaman';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <a href="<?= e(url('admin/peminjaman.php')) ?>" class="btn btn-outline-secondary btn-sm">
    <i class="bi bi-arrow-left me-1"></i> Kembali ke Daftar
  </a>
  <div class="d-flex flex-wrap gap-2">
    <a href="<?= e(url('admin/struk_peminjaman.php?id=' . (int)$row['id_peminjaman'])) ?>" target="_blank" class="btn btn-outline-info btn-sm">
      <i class="bi bi-receipt me-1"></i> Cetak Struk Nota
    </a>
    <a href="<?= e(url('admin/cetak_label.php?id_peminjaman=' . (int)$row['id_peminjaman'])) ?>" target="_blank" class="btn btn-primary btn-sm">
      <i class="bi bi-printer me-1"></i> Cetak Label Alat Dipinjam
    </a>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
    <span class="fw-bold">Transaksi Peminjaman #<?= (int)$row['id_peminjaman'] ?></span>
    <div>
      <span class="badge <?= e(statusBadgeClass($row['status'])) ?> text-capitalize"><?= e($row['status']) ?></span>
      <?php if ((int)$row['is_terlambat'] === 1): ?>
        <span class="badge text-bg-danger ms-1">Terlambat</span>
      <?php endif; ?>
    </div>
  </div>
  <div class="card-body">
    <div class="row g-3 small">
      <div class="col-md-6">
        <div class="text-body-secondary">Peminjam</div>
        <div class="fw-semibold"><?= e($row['nama_peminjam']) ?> (@<?= e($row['username']) ?>)</div>
      </div>
      <div class="col-md-6">
        <div class="text-body-secondary">No. Telepon</div>
        <div class="fw-semibold"><?= e($row['no_telp'] ?: '-') ?></div>
      </div>
      <div class="col-md-6">
        <div class="text-body-secondary">Alat / Barang</div>
        <div class="fw-semibold"><?= e($row['nama_alat']) ?> (<?= e($row['kode_alat']) ?> • <?= e($row['nama_kategori']) ?>)</div>
      </div>
      <div class="col-md-6">
        <div class="text-body-secondary">Jumlah Dipinjam</div>
        <div class="fw-semibold"><?= (int)$row['jumlah'] ?> unit</div>
      </div>
      <div class="col-md-4">
        <div class="text-body-secondary">Tanggal Pengajuan</div>
        <div class="fw-semibold"><?= e(formatWaktu($row['tgl_pengajuan'])) ?></div>
      </div>
      <div class="col-md-4">
        <div class="text-body-secondary">Tanggal Pinjam</div>
        <div class="fw-semibold"><?= e(formatTanggal($row['tgl_pinjam'])) ?></div>
      </div>
      <div class="col-md-4">
        <div class="text-body-secondary">Rencana Kembali</div>
        <div class="fw-semibold"><?= e(formatTanggal($row['tgl_kembali_rencana'])) ?></div>
      </div>
      <div class="col-md-6">
        <div class="text-body-secondary">Petugas Penyetuju</div>
        <div class="fw-semibold"><?= e($row['nama_petugas'] ?: '-') ?></div>
      </div>
      <?php if (!empty($row['catatan'])): ?>
        <div class="col-12">
          <div class="text-body-secondary">Catatan</div>
          <div class="p-2 rounded bg-body-tertiary border"><?= e($row['catatan']) ?></div>
        </div>
      <?php endif; ?>
    </div>

    <?php if (!empty($row['id_pengembalian'])): ?>
      <hr>
      <h2 class="h6 fw-bold mb-3">Informasi Pengembalian</h2>
      <div class="row g-3 small">
        <div class="col-sm-3">
          <div class="text-body-secondary">Tanggal Kembali</div>
          <div class="fw-semibold"><?= e(formatTanggal($row['tgl_kembali_aktual'])) ?></div>
        </div>
        <div class="col-sm-3">
          <div class="text-body-secondary">Kondisi</div>
          <span class="badge <?= e(statusBadgeClass($row['kondisi_kembali'])) ?> text-capitalize"><?= e($row['kondisi_kembali']) ?></span>
        </div>
        <div class="col-sm-3">
          <div class="text-body-secondary">Hari Terlambat</div>
          <div class="fw-semibold"><?= (int)$row['hari_terlambat'] ?> hari</div>
        </div>
        <div class="col-sm-3">
          <div class="text-body-secondary">Denda</div>
          <div class="fw-bold text-danger"><?= e(formatRupiah($row['denda'])) ?></div>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
