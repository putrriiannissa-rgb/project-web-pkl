<?php
require 'database.php';
header('Content-Type: application/json');

$skpd_id      = (int) ($_GET['skpd_id'] ?? 0);
$jenis_barang = trim($_GET['jenis_barang'] ?? '');
$tahun        = (int) ($_GET['tahun'] ?? 0);
$tahap        = $_GET['tahap'] ?? '';

if (!$skpd_id || $jenis_barang === '') {
    echo json_encode(['found' => false, 'message' => 'SKPD dan Jenis Barang wajib diisi.']);
    exit;
}

$stmt = $conn->prepare("SELECT id_aset, jumlah_barang, harga_perolehan 
                        FROM aset WHERE skpd_id=? AND jenis_barang=? LIMIT 1");
$stmt->bind_param("is", $skpd_id, $jenis_barang);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows === 0) {
    echo json_encode([
        'found'   => false,
        'message' => 'Aset belum ada. Silakan input Tahap I dulu untuk jenis barang ini.'
    ]);
    exit;
}

$aset            = $res->fetch_assoc();
$aset_id         = (int)$aset['id_aset'];
$jumlah_barang   = (int)$aset['jumlah_barang'];
$harga_perolehan = (float)$aset['harga_perolehan'];

// Total SEMUA yang sudah dinilai (Tahap I + II, semua tahun)
$stmt2 = $conn->prepare("
    SELECT 
        IFNULL(SUM(CASE WHEN tahap='Tahap I' THEN jumlah_dinilai  ELSE 0 END),0) AS total_t1,
        IFNULL(SUM(CASE WHEN tahap='Tahap I' THEN nilai_penilaian ELSE 0 END),0) AS nilai_t1,
        IFNULL(SUM(jumlah_dinilai),0) AS total_semua
    FROM penilaian_kjpp 
    WHERE aset_id=?
");
$stmt2->bind_param("i", $aset_id);
$stmt2->execute();
$t = $stmt2->get_result()->fetch_assoc();

$total_dinilai_t1 = (int)$t['total_t1'];
$total_semua      = (int)$t['total_semua'];
$sisa             = $jumlah_barang - $total_semua;
if ($sisa < 0) $sisa = 0;

$rata_per_barang = ($total_dinilai_t1 > 0)
                  ? ((float)$t['nilai_t1'] / $total_dinilai_t1)
                  : ($harga_perolehan / max($jumlah_barang, 1));

if ($total_dinilai_t1 === 0) {
    $message = "⚠️ Tahap I belum ada data. Sisa barang: " . number_format($sisa, 0, ',', '.');
} elseif ($sisa === 0) {
    $message = "✅ Semua barang sudah selesai dinilai. Tidak ada sisa.";
} else {
    $message = "ℹ️ Aset ditemukan. Sisa belum dinilai: " . number_format($sisa, 0, ',', '.') . " barang. Data terisi otomatis.";
}

echo json_encode([
    'found'            => true,
    'id_aset'          => $aset_id,
    'jumlah_barang'    => $jumlah_barang,
    'harga_perolehan'  => $harga_perolehan,
    'sisa'             => $sisa,
    'rata_per_barang'  => $rata_per_barang,
    'message'          => $message
]);