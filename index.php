<?php
require 'database.php';

$pesan = ''; $tipe = '';
$action = $_POST['action'] ?? null;

/* ============================================================
   A. SIMPAN (INPUT BARU / MERGE)
   ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'simpan') {
    $skpd_id         = (int)   $_POST['skpd_id'];
    $jenis_barang    = trim(   $_POST['jenis_barang']);
    $tahun           = (int)   $_POST['tahun'];
    $tahap           =          $_POST['tahap'];
    $jumlah_dinilai  = (int)   $_POST['jumlah_dinilai'];
    $nilai_penilaian = (float) $_POST['nilai_penilaian'];
    // Hanya dipakai untuk Tahap I
    $jumlah_barang   = (int)   ($_POST['jumlah_barang']   ?? 0);
    $harga_perolehan = (float) ($_POST['harga_perolehan'] ?? 0);

    if (!$skpd_id || !$jenis_barang || !$tahun || !$tahap) {
        $pesan = "Mohon lengkapi SKPD, Jenis Barang, Tahun, dan Tahap."; $tipe = "error";
    } else {
        $conn->begin_transaction();
        try {
            if ($tahap === 'Tahap II') {
                /* ============ TAHAP II ============ */
                // 1. Aset HARUS sudah ada
                $stmt = $conn->prepare("SELECT id_aset, jumlah_barang FROM aset WHERE skpd_id=? AND jenis_barang=? LIMIT 1");
                $stmt->bind_param("is", $skpd_id, $jenis_barang);
                $stmt->execute();
                $r = $stmt->get_result();
                if ($r->num_rows === 0) {
                    throw new Exception("Tahap II hanya untuk aset yang sudah ada. Silakan input Tahap I terlebih dahulu.");
                }
                $aset = $r->fetch_assoc();
                $aset_id      = (int)$aset['id_aset'];
                $total_barang = (int)$aset['jumlah_barang'];

                // 2. Hitung sisa dari Tahap I
                $stmt2 = $conn->prepare("SELECT IFNULL(SUM(jumlah_dinilai),0) AS total FROM penilaian_kjpp WHERE aset_id=? AND tahap='Tahap I'");
                $stmt2->bind_param("i", $aset_id);
                $stmt2->execute();
                $total_tahap1 = (int)$stmt2->get_result()->fetch_assoc()['total'];
                $sisa = $total_barang - $total_tahap1;

                // Tetap boleh input walau sisa = 0 (mencatat Tahap II sudah dilakukan)
                // Longgarkan: boleh input walau melebihi sisa (untuk mencatat data)
                // if ($jumlah_dinilai > $sisa) {
                //     throw new Exception("...");
                // }

                // 3. Cek / merge / insert entri Tahap II tahun ini
                $stmt3 = $conn->prepare("SELECT id_penilaian, jumlah_dinilai, nilai_penilaian FROM penilaian_kjpp WHERE aset_id=? AND tahun=? AND tahap='Tahap II' LIMIT 1");
                $stmt3->bind_param("ii", $aset_id, $tahun);
                $stmt3->execute();
                $r3 = $stmt3->get_result();

                if ($r3->num_rows > 0) {
                    $p = $r3->fetch_assoc();
                    $new_jumlah = $p['jumlah_dinilai'] + $jumlah_dinilai;
                    $new_nilai  = $p['nilai_penilaian'] + $nilai_penilaian;
                    if ($new_jumlah > $sisa) {
                        throw new Exception("Total Tahap II ($new_jumlah) akan melebihi sisa dari Tahap I ($sisa).");
                    }
                    $up = $conn->prepare("UPDATE penilaian_kjpp SET jumlah_dinilai=?, nilai_penilaian=? WHERE id_penilaian=?");
                    $up->bind_param("idi", $new_jumlah, $new_nilai, $p['id_penilaian']);
                    $up->execute();
                    $pesan = "Data Tahap II berhasil DIGABUNG. Sisa Tahap I setelah ini: " . ($sisa - $new_jumlah);
                } else {
                    $tahapV = 'Tahap II';
                    $ins = $conn->prepare("INSERT INTO penilaian_kjpp (aset_id, tahun, tahap, jumlah_dinilai, nilai_penilaian) VALUES (?,?,?,?,?)");
                    $ins->bind_param("iisid", $aset_id, $tahun, $tahapV, $jumlah_dinilai, $nilai_penilaian);
                    $ins->execute();
                    $pesan = "Data Tahap II berhasil disimpan. Sisa Tahap I setelah ini: " . ($sisa - $jumlah_dinilai);
                }
            } else {
                /* ============ TAHAP I ============ */
                // Cari/buat aset
                $stmt = $conn->prepare("SELECT id_aset, jumlah_barang FROM aset WHERE skpd_id=? AND jenis_barang=? LIMIT 1");
                $stmt->bind_param("is", $skpd_id, $jenis_barang);
                $stmt->execute();
                $r = $stmt->get_result();
                if ($r->num_rows > 0) {
                    $row = $r->fetch_assoc();
                    $aset_id = (int)$row['id_aset'];
                    $total_barang = (int)$row['jumlah_barang'];
                } else {
                    $ins = $conn->prepare("INSERT INTO aset (skpd_id, jenis_barang, jumlah_barang, harga_perolehan) VALUES (?,?,?,?)");
                    $ins->bind_param("isid", $skpd_id, $jenis_barang, $jumlah_barang, $harga_perolehan);
                    $ins->execute();
                    $aset_id = $conn->insert_id;
                    $total_barang = $jumlah_barang;
                }

                // Cek entri Tahap I tahun ini
                $stmt3 = $conn->prepare("SELECT id_penilaian, jumlah_dinilai, nilai_penilaian FROM penilaian_kjpp WHERE aset_id=? AND tahun=? AND tahap='Tahap I' LIMIT 1");
                $stmt3->bind_param("ii", $aset_id, $tahun);
                $stmt3->execute();
                $r3 = $stmt3->get_result();

                if ($r3->num_rows > 0) {
                    $p = $r3->fetch_assoc();
                    if ($p['jumlah_dinilai'] >= $total_barang) {
                        throw new Exception("Tahap I sudah SELESAI untuk aset ini. Data lama aman.");
                    }
                    $new_jumlah = $p['jumlah_dinilai'] + $jumlah_dinilai;
                    $new_nilai  = $p['nilai_penilaian'] + $nilai_penilaian;
                    // Longgarkan: biarkan user input lewat batas
                    // if ($new_jumlah > $total_barang) { throw new Exception("..."); }
                    $up = $conn->prepare("UPDATE penilaian_kjpp SET jumlah_dinilai=?, nilai_penilaian=? WHERE id_penilaian=?");
                    $up->bind_param("idi", $new_jumlah, $new_nilai, $p['id_penilaian']);
                    $up->execute();
                    $pesan = "Data Tahap I berhasil DIGABUNG ke rekap yang belum selesai.";
                } else {
                    // Longgarkan
                    $tahapV = 'Tahap I';
                    $ins2 = $conn->prepare("INSERT INTO penilaian_kjpp (aset_id, tahun, tahap, jumlah_dinilai, nilai_penilaian) VALUES (?,?,?,?,?)");
                    $ins2->bind_param("iisid", $aset_id, $tahun, $tahapV, $jumlah_dinilai, $nilai_penilaian);
                    $ins2->execute();
                    $pesan = "Data Tahap I berhasil disimpan.";
                }
            }
            $conn->commit(); $tipe = "success";
        } catch (Exception $e) {
            $conn->rollback();
            $pesan = "Gagal: " . $e->getMessage(); $tipe = "error";
        }
    }
}

/* ============================================================
   B. UPDATE — edit aset + 1 entri penilaian (yang dipilih)
   SKPD readonly, TOTAL otomatis
   ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'update') {
    $id_aset       = (int)   $_POST['id_aset'];
    $jenis_barang  = trim(   $_POST['jenis_barang']);
    $jumlah_barang = (int)   $_POST['jumlah_barang'];
    $harga         = (float) $_POST['harga_perolehan'];

    $id_penilaian  = (int)  ($_POST['id_penilaian']  ?? 0); // 0 = entri baru
    $tahun         = (int)  ($_POST['tahun']         ?? 0);
    $tahap         = trim(  ($_POST['tahap']         ?? ''));
    $jmlD          = (int)  ($_POST['jumlah_dinilai'] ?? 0);
    $nilai         = (float)($_POST['nilai_penilaian']?? 0);

    if (!$id_aset || !$jenis_barang || $jumlah_barang <= 0) {
        $pesan = "Data tidak lengkap."; $tipe = "error";
    } else {
        $conn->begin_transaction();
        try {
            $conn->query("SET @allow_admin_edit = 1");

            /* 1. Update aset (SKPD TIDAK diubah) */
            $stmt = $conn->prepare("UPDATE aset SET jenis_barang=?, jumlah_barang=?, harga_perolehan=? WHERE id_aset=?");
            $stmt->bind_param("sidi", $jenis_barang, $jumlah_barang, $harga, $id_aset);
            $stmt->execute();

            /* 2. Update / Insert penilaian */
            if ($tahun && $tahap) {
                if ($jmlD > $jumlah_barang) {
                    throw new Exception("Jumlah dinilai melebihi jumlah barang.");
                }

                if ($id_penilaian > 0) {
                    /* UPDATE entri yang sudah ada */
                    $chk = $conn->prepare("SELECT id_penilaian FROM penilaian_kjpp WHERE id_penilaian=? AND aset_id=?");
                    $chk->bind_param("ii", $id_penilaian, $id_aset);
                    $chk->execute();
                    if ($chk->get_result()->num_rows === 0) {
                        throw new Exception("Entri penilaian tidak ditemukan.");
                    }
                    $up = $conn->prepare("UPDATE penilaian_kjpp SET tahun=?, tahap=?, jumlah_dinilai=?, nilai_penilaian=? WHERE id_penilaian=?");
                    $up->bind_param("isidi", $tahun, $tahap, $jmlD, $nilai, $id_penilaian);
                    $up->execute();
                    $pesan = "Perubahan berhasil disimpan.";
                } else {
                    /* INSERT entri baru — cek dulu biar tidak dobel */
                    $cek = $conn->prepare("SELECT id_penilaian FROM penilaian_kjpp WHERE aset_id=? AND tahun=? AND tahap=? LIMIT 1");
                    $cek->bind_param("iis", $id_aset, $tahun, $tahap);
                    $cek->execute();
                    $rc = $cek->get_result();
                    if ($rc->num_rows > 0) {
                        $ex = $rc->fetch_assoc();
                        $up = $conn->prepare("UPDATE penilaian_kjpp SET jumlah_dinilai=?, nilai_penilaian=? WHERE id_penilaian=?");
                        $up->bind_param("idi", $jmlD, $nilai, $ex['id_penilaian']);
                        $up->execute();
                        $pesan = "Entri sudah ada, diperbarui.";
                    } else {
                        $ins = $conn->prepare("INSERT INTO penilaian_kjpp (aset_id, tahun, tahap, jumlah_dinilai, nilai_penilaian) VALUES (?,?,?,?,?)");
                        $ins->bind_param("iisid", $id_aset, $tahun, $tahap, $jmlD, $nilai);
                        $ins->execute();
                        $pesan = "Entri penilaian baru berhasil ditambahkan.";
                    }
                }
            } else {
                $pesan = "Data aset diperbarui (tanpa perubahan penilaian).";
            }

            $conn->commit(); $tipe = "success";
        } catch (Exception $e) {
            $conn->rollback();
            $pesan = "Gagal update: " . $e->getMessage(); $tipe = "error";
        }
    }
}

/* ============================================================
   C. HAPUS SATU
   ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'hapus') {
    $id_aset      = (int)$_POST['id_aset'];
    $id_penilaian = !empty($_POST['id_penilaian']) ? (int)$_POST['id_penilaian'] : null;
    $conn->begin_transaction();
    try {
        $conn->query("SET @allow_admin_edit = 1");
        if ($id_penilaian) {
            $stmt = $conn->prepare("DELETE FROM penilaian_kjpp WHERE id_penilaian=?");
            $stmt->bind_param("i", $id_penilaian); $stmt->execute();
            $pesan = "Baris penilaian berhasil dihapus.";
        } else {
            $d1 = $conn->prepare("DELETE FROM penilaian_kjpp WHERE aset_id=?");
            $d1->bind_param("i", $id_aset); $d1->execute();
            $d2 = $conn->prepare("DELETE FROM aset WHERE id_aset=?");
            $d2->bind_param("i", $id_aset); $d2->execute();
            $pesan = "Data aset beserta penilaiannya berhasil dihapus.";
        }
        $conn->commit(); $tipe = "success";
    } catch (Exception $e) {
        $conn->rollback(); $pesan = "Gagal hapus: " . $e->getMessage(); $tipe = "error";
    }
}

/* ============================================================
   D. BULK DELETE
   ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'bulk_delete') {
    $items = $_POST['items'] ?? [];
    if (empty($items)) {
        $pesan = "Tidak ada data dipilih."; $tipe = "error";
    } else {
        $conn->begin_transaction();
        try {
            $conn->query("SET @allow_admin_edit = 1");
            $cP = 0; $cA = 0;
            foreach ($items as $item) {
                [$asetId, $penId] = array_pad(explode('|', $item), 2, '');
                $asetId = (int)$asetId; $penId = (int)$penId;
                if ($penId > 0) {
                    $s = $conn->prepare("DELETE FROM penilaian_kjpp WHERE id_penilaian=?");
                    $s->bind_param("i", $penId); $s->execute(); $cP++;
                } elseif ($asetId > 0) {
                    $d1 = $conn->prepare("DELETE FROM penilaian_kjpp WHERE aset_id=?");
                    $d1->bind_param("i", $asetId); $d1->execute();
                    $d2 = $conn->prepare("DELETE FROM aset WHERE id_aset=?");
                    $d2->bind_param("i", $asetId); $d2->execute(); $cA++;
                }
            }
            $conn->commit();
            $pesan = "Berhasil hapus <strong>$cP</strong> penilaian & <strong>$cA</strong> aset.";
            $tipe = "success";
        } catch (Exception $e) {
            $conn->rollback(); $pesan = "Gagal: " . $e->getMessage(); $tipe = "error";
        }
    }
}

/* ============================================================
   FILTER & DATA
   ============================================================ */
$f_skpd  = isset($_GET['f_skpd'])  ? (int)$_GET['f_skpd']  : 0;
$f_tahun = isset($_GET['f_tahun']) ? (int)$_GET['f_tahun'] : 0;

$where = [];
if ($f_skpd)  $where[] = "a.skpd_id = " . $f_skpd;
if ($f_tahun) $where[] = "p.tahun = "   . $f_tahun;
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$sql = "
    SELECT a.id_aset, a.skpd_id, s.nama_skpd, a.jenis_barang,
           a.jumlah_barang, a.harga_perolehan,
           p.id_penilaian, p.tahun, p.tahap, p.jumlah_dinilai, p.nilai_penilaian,
           (SELECT IFNULL(SUM(p2.jumlah_dinilai),0)
              FROM penilaian_kjpp p2
             WHERE p2.aset_id = a.id_aset) AS total_semua_tahap
    FROM aset a
    JOIN skpd s ON s.id_skpd = a.skpd_id
    LEFT JOIN penilaian_kjpp p ON p.aset_id = a.id_aset
    $whereSql
    ORDER BY s.nama_skpd, a.jenis_barang, p.tahun DESC, p.tahap
";
$data = $conn->query($sql);

$sqlTotal = "
    SELECT COUNT(DISTINCT a.id_aset) AS total_aset,
           IFNULL(SUM(a.harga_perolehan),0) AS total_harga,
           IFNULL(SUM(p.nilai_penilaian),0) AS total_nilai,
           IFNULL(SUM(p.jumlah_dinilai),0)  AS total_dinilai
    FROM aset a
    LEFT JOIN penilaian_kjpp p ON p.aset_id = a.id_aset
    $whereSql
";
$tot = $conn->query($sqlTotal)->fetch_assoc();

$skpdList  = $conn->query("SELECT id_skpd, nama_skpd FROM skpd ORDER BY nama_skpd");
$tahunList = $conn->query("SELECT DISTINCT tahun FROM penilaian_kjpp ORDER BY tahun DESC");

/* ============================================================
   GROUPING UNTUK ROWSPAN — HARUS DI SINI (setelah $data di-query)
   ============================================================ */
$rows = [];
if ($data && $data->num_rows > 0) {
    while ($d = $data->fetch_assoc()) $rows[] = $d;
}
/* ==== PIVOT: [SKPD][Jenis Barang] ==== */
$yearsInData = [];
foreach ($rows as $r) {
    if (!empty($r['tahun'])) $yearsInData[(int)$r['tahun']] = true;
}
$yearsInData = array_keys($yearsInData);
sort($yearsInData);

$pivot = [];
foreach ($rows as $r) {
    $skpd  = $r['nama_skpd'];
    $jenis = $r['jenis_barang'];

    if (!isset($pivot[$skpd][$jenis])) {
        $pivot[$skpd][$jenis] = [
            'id_aset'       => $r['id_aset'],
            'skpd_id'       => $r['skpd_id'],
            'jenis'         => $jenis,
            'jml'           => (int)$r['jumlah_barang'],
            'harga'         => (float)$r['harga_perolehan'],
            'years'         => [],
            'total_dinilai' => 0,
            'total_nilai'   => 0,
            'entries'       => [],
        ];
    }

    if (!empty($r['tahun']) && !empty($r['tahap'])) {
        $thn = (int)$r['tahun'];
        $thp = $r['tahap'];
        if (!isset($pivot[$skpd][$jenis]['years'][$thn])) {
            $pivot[$skpd][$jenis]['years'][$thn] = [];
        }
        $pivot[$skpd][$jenis]['years'][$thn][$thp] = [
            'jml'          => (int)$r['jumlah_dinilai'],
            'nilai'        => (float)$r['nilai_penilaian'],
            'id_penilaian' => $r['id_penilaian'],
        ];
        $pivot[$skpd][$jenis]['total_dinilai'] += (int)$r['jumlah_dinilai'];
        $pivot[$skpd][$jenis]['total_nilai']   += (float)$r['nilai_penilaian'];
        $pivot[$skpd][$jenis]['entries'][] = [
            'id_penilaian' => $r['id_penilaian'],
            'tahun'        => $thn,
            'tahap'        => $thp,
            'jml'          => (int)$r['jumlah_dinilai'],
            'nilai'        => (float)$r['nilai_penilaian'],
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Sistem Pengelolaan Aset - KJPP</title>
<link rel="stylesheet" href="style.css">
</head>
<body>

<header>
    <h1>📊 Sistem Pengelolaan Aset &amp; Penilaian KJPP</h1>
    <p>Input data penilaian — data lama yang sudah selesai otomatis aman</p>
</header>

<main>

<?php if ($pesan): ?>
    <div class="alert <?= $tipe ?>"><?= $pesan ?></div>
<?php endif; ?>

<!-- FORM INPUT -->
<section class="card">
    <h2>➕ Input Data Penilaian</h2>
    <form method="post" id="formInput">
        <input type="hidden" name="action" value="simpan">
        <div class="grid">
            <div class="field">
                <label>SKPD</label>
                <select name="skpd_id" id="skpd_id" required>
                    <option value="">-- Pilih SKPD --</option>
                    <?php $skpdList->data_seek(0); while ($s = $skpdList->fetch_assoc()): ?>
                        <option value="<?= $s['id_skpd'] ?>"><?= htmlspecialchars($s['nama_skpd']) ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="field"><label>Jenis Barang</label>
                <input type="text" name="jenis_barang" id="jenis_barang" required></div>
            <div class="field"><label>Tahun</label>
                <select name="tahun" id="tahun" required>
                    <option value="">-- Pilih --</option>
                    <option value="2023">2023</option>
                    <option value="2024">2024</option>
                    <option value="2025">2025</option>
                    <option value="2026">2026</option>
                </select></div>
            <div class="field"><label>Tahap</label>
                <select name="tahap" id="tahap" required>
                    <option value="">-- Pilih --</option>
                    <option value="Tahap I">Tahap I</option>
                    <option value="Tahap II">Tahap II</option>
                </select></div>
            <div class="field"><label>Jumlah Barang</label>
                <input type="number" name="jumlah_barang" id="jumlah_barang" min="0" required></div>
            <div class="field"><label>Harga Perolehan (Rp)</label>
                <input type="number" name="harga_perolehan" id="harga_perolehan" step="0.01" min="0" required></div>
            <div class="field span-2">
                <label id="labelJumlah">JUMLAH BARANG YANG SUDAH DINILAI KJPP ...</label>
                <input type="number" name="jumlah_dinilai" id="jumlah_dinilai" min="0" required></div>
            <div class="field conditional span-2" style="display:none">
                <label id="labelNilai">NILAI HASIL PENILAIAN ...</label>
                <input type="number" name="nilai_penilaian" id="nilai_penilaian" step="0.01" min="0" required></div>
            <div class="field conditional span-2" style="display:none">
                <label id="labelSisa">SISA BARANG YANG BELUM DINILAI ...</label>
                <input type="number" id="sisa_preview" readonly></div>
        </div>
        <div id="tahapInfo" class="alert info" style="display:none;margin-top:14px"></div>
        <button type="submit" class="btn-primary">💾 Simpan / Gabungkan</button>
    </form>
</section>

<!-- FILTER -->
<section class="card">
    <h2>🔍 Filter</h2>
    <form method="get" class="filter-form">
        <div class="field"><label>SKPD</label>
            <select name="f_skpd">
                <option value="0">-- Semua SKPD --</option>
                <?php $skpdList->data_seek(0); while ($s = $skpdList->fetch_assoc()): ?>
                    <option value="<?= $s['id_skpd'] ?>" <?= $f_skpd==$s['id_skpd']?'selected':'' ?>>
                        <?= htmlspecialchars($s['nama_skpd']) ?></option>
                <?php endwhile; ?>
            </select></div>
        <div class="field"><label>Tahun</label>
            <select name="f_tahun">
                <option value="0">-- Semua --</option>
                <?php while ($t = $tahunList->fetch_assoc()): ?>
                    <option value="<?= $t['tahun'] ?>" <?= $f_tahun==$t['tahun']?'selected':'' ?>>
                        <?= $t['tahun'] ?></option>
                <?php endwhile; ?>
            </select></div>
        <div class="field btn-field">
            <button type="submit" class="btn-primary">Terapkan</button>
            <a href="index.php" class="btn-secondary">Reset</a>
        </div>
    </form>
</section>

<!-- RINGKASAN -->
<section class="ringkasan">
    <div class="stat"><span>Total Aset</span><strong><?= angka($tot['total_aset']) ?></strong></div>
    <div class="stat"><span>Total Harga Perolehan</span><strong><?= rupiah($tot['total_harga']) ?></strong></div>
    <div class="stat"><span>Total Jumlah Dinilai</span><strong><?= angka($tot['total_dinilai']) ?></strong></div>
    <div class="stat"><span>Total Nilai Penilaian</span><strong><?= rupiah($tot['total_nilai']) ?></strong></div>
</section>

<!-- TABEL DATA -->
<section class="card">
    <h2>📋 Data Aset &amp; Penilaian</h2>
    <form method="post" id="formBulk">
        <input type="hidden" name="action" value="bulk_delete">
        <div class="bulk-bar">
            <label class="chk-all"><input type="checkbox" id="checkAll"> <span>Pilih Semua</span></label>
            <span class="bulk-info">Dipilih: <strong id="bulkCount">0</strong> baris</span>
            <button type="button" class="btn-danger btn-sm" id="btnBulkDelete" disabled>🗑️ Hapus Terpilih</button>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th rowspan="2" style="width:38px"><input type="checkbox" id="checkAllHead"></th>
                        <th rowspan="2" style="width:44px">No</th>
                        <th rowspan="2">SKPD</th>
                        <th rowspan="2">Jenis Barang</th>
                        <th rowspan="2">Jml Barang</th>
                        <th rowspan="2">Harga Perolehan</th>
                        <?php foreach ($yearsInData as $thn): ?>
                            <th colspan="4" class="th-year"><?= $thn ?></th>
                        <?php endforeach; ?>
                        <th colspan="3" class="th-total">TOTAL</th>
                        <th rowspan="2">Status</th>
                        <th rowspan="2">Aksi</th>
                    </tr>
                    <tr>
                        <?php foreach ($yearsInData as $thn): ?>
                            <th class="th-t1">T-I Jml</th>
                            <th class="th-t1">T-I Nilai</th>
                            <th class="th-t2">T-II Jml</th>
                            <th class="th-t2">T-II Nilai</th>
                        <?php endforeach; ?>
                        <th class="th-total">Dinilai</th>
                        <th class="th-total">Nilai</th>
                        <th class="th-total">Sisa</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($pivot)): 
                        $totalCols = 11 + (count($yearsInData) * 4);
                    ?>
                        <tr><td colspan="<?= $totalCols ?>" class="empty">Belum ada data.</td></tr>
                    <?php else: 
                        $no = 1;
                        $grand = ['jml'=>0,'harga'=>0,'dinilai'=>0,'nilai'=>0,'sisa'=>0,'years'=>[]];
                        
                        foreach ($pivot as $skpdNama => $jenisList):
                            $rowspan   = count($jenisList);
                            $first     = true;
                            $skpdTotal = ['jml'=>0,'harga'=>0,'dinilai'=>0,'nilai'=>0,'sisa'=>0,'years'=>[]];
                        ?>
                        
                        <?php foreach ($jenisList as $jenis => $p):
                            $sisa = max(0, $p['jml'] - $p['total_dinilai']);

                            /* === TENTUKAN STATUS === */
                            if ($p['total_dinilai'] == 0) {
                                $statusClass = 'gray';
                                $statusText  = 'Belum Dinilai';
                            } elseif ($p['total_dinilai'] >= $p['jml']) {
                                $statusClass = 'green';
                                $statusText  = 'SELESAI';
                            } else {
                                $statusClass = 'orange';
                                $statusText  = 'Belum Selesai';
                            }

                            
                            // Akumulasi ke SKPD
                            $skpdTotal['jml']     += $p['jml'];
                            $skpdTotal['harga']   += $p['harga'];
                            $skpdTotal['dinilai'] += $p['total_dinilai'];
                            $skpdTotal['nilai']   += $p['total_nilai'];
                            $skpdTotal['sisa']    += $sisa;
                            
                            $grand['jml']     += $p['jml'];
                            $grand['harga']   += $p['harga'];
                            $grand['dinilai'] += $p['total_dinilai'];
                            $grand['nilai']   += $p['total_nilai'];
                            $grand['sisa']    += $sisa;
                            
                            // Akumulasi per tahun per tahap (untuk SKPD total)
                            foreach ($yearsInData as $thn) {
                                foreach (['Tahap I','Tahap II'] as $thp) {
                                    if (isset($p['years'][$thn][$thp])) {
                                        $v = $p['years'][$thn][$thp];
                                        // SKPD
                                        $skpdTotal['years'][$thn][$thp]['jml']   = ($skpdTotal['years'][$thn][$thp]['jml']   ?? 0) + $v['jml'];
                                        $skpdTotal['years'][$thn][$thp]['nilai'] = ($skpdTotal['years'][$thn][$thp]['nilai'] ?? 0) + $v['nilai'];
                                        // Grand
                                        $grand['years'][$thn][$thp]['jml']   = ($grand['years'][$thn][$thp]['jml']   ?? 0) + $v['jml'];
                                        $grand['years'][$thn][$thp]['nilai'] = ($grand['years'][$thn][$thp]['nilai'] ?? 0) + $v['nilai'];
                                    }
                                }
                            }
                        ?>
                        <tr>
                            <td><input type="checkbox" class="chk-row" name="items[]" value="<?= $p['id_aset'] ?>|"></td>
                            <td><?= $no++ ?></td>
                            <?php if ($first): ?>
                                <td rowspan="<?= $rowspan ?>" class="skpd-cell"><?= htmlspecialchars($skpdNama) ?></td>
                                <?php $first = false; ?>
                            <?php endif; ?>
                            <td><?= htmlspecialchars($jenis) ?></td>
                            <td><?= angka($p['jml']) ?></td>
                            <td><?= rupiah($p['harga']) ?></td>
                            
                            <?php foreach ($yearsInData as $thn):
                                $t1 = $p['years'][$thn]['Tahap I']  ?? null;
                                $t2 = $p['years'][$thn]['Tahap II'] ?? null;
                            ?>
                                <td class="cell-t1"><?= $t1 ? angka($t1['jml'])       : '<span class="dash">–</span>' ?></td>
                                <td class="cell-t1"><?= $t1 ? rupiah($t1['nilai'])    : '<span class="dash">–</span>' ?></td>
                                <td class="cell-t2"><?= $t2 ? angka($t2['jml'])       : '<span class="dash">–</span>' ?></td>
                                <td class="cell-t2"><?= $t2 ? rupiah($t2['nilai'])    : '<span class="dash">–</span>' ?></td>
                            <?php endforeach; ?>
                            
                            <td class="cell-total"><?= angka($p['total_dinilai']) ?></td>
                            <td class="cell-total"><?= rupiah($p['total_nilai']) ?></td>
                            <td class="cell-total"><?= angka($sisa) ?></td>
                            <td style="text-align:center">
                                <span class="badge <?= $statusClass ?>"><?= $statusText ?></span>
                            </td>
                            <td class="aksi">
                                <button type="button" class="btn-icon btn-kelola"
                                    data-jenis="<?= htmlspecialchars($jenis, ENT_QUOTES) ?>"
                                    data-entries='<?= htmlspecialchars(json_encode($p['entries']), ENT_QUOTES) ?>'>📋</button>
                                <button type="button" class="btn-icon btn-edit"
                                    data-id-aset="<?= $p['id_aset'] ?>"
                                    data-nama-skpd="<?= htmlspecialchars($skpdNama, ENT_QUOTES) ?>"
                                    data-jenis="<?= htmlspecialchars($jenis, ENT_QUOTES) ?>"
                                    data-jumlah="<?= $p['jml'] ?>"
                                    data-harga="<?= $p['harga'] ?>"
                                    data-entries='<?= htmlspecialchars(json_encode($p['entries']), ENT_QUOTES) ?>'>✏️</button>
                                <button type="button" class="btn-icon btn-delete"
                                    data-id-aset="<?= $p['id_aset'] ?>"
                                    data-id-penilaian=""
                                    data-info="<?= htmlspecialchars($skpdNama . ' — ' . $jenis, ENT_QUOTES) ?>">🗑️</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        
                        <!-- ===== TOTAL PER SKPD ===== -->
                        <tr class="row-total">
                            <td colspan="4" style="text-align:right;">TOTAL <?= htmlspecialchars($skpdNama) ?>:</td>
                            <td><?= angka($skpdTotal['jml']) ?></td>
                            <td><?= rupiah($skpdTotal['harga']) ?></td>
                            <?php foreach ($yearsInData as $thn):
                                $t1 = $skpdTotal['years'][$thn]['Tahap I']  ?? null;
                                $t2 = $skpdTotal['years'][$thn]['Tahap II'] ?? null;
                            ?>
                                <td><?= $t1 ? angka($t1['jml'])    : '–' ?></td>
                                <td><?= $t1 ? rupiah($t1['nilai']) : '–' ?></td>
                                <td><?= $t2 ? angka($t2['jml'])    : '–' ?></td>
                                <td><?= $t2 ? rupiah($t2['nilai']) : '–' ?></td>
                            <?php endforeach; ?>
                            <td><?= angka($skpdTotal['dinilai']) ?></td>
                            <td><?= rupiah($skpdTotal['nilai']) ?></td>
                            <td><?= angka($skpdTotal['sisa']) ?></td>
                            <td></td>
                            <td></td>
                        </tr>
                        <?php endforeach; ?>
                        
                        <!-- ===== GRAND TOTAL ===== -->
                        <?php if (count($pivot) > 1): ?>
                        <tr class="row-grand-total">
                            <td colspan="4" style="text-align:right;">GRAND TOTAL:</td>
                            <td><?= angka($grand['jml']) ?></td>
                            <td><?= rupiah($grand['harga']) ?></td>
                            <?php foreach ($yearsInData as $thn):
                                $t1 = $grand['years'][$thn]['Tahap I']  ?? null;
                                $t2 = $grand['years'][$thn]['Tahap II'] ?? null;
                            ?>
                                <td><?= $t1 ? angka($t1['jml'])    : '–' ?></td>
                                <td><?= $t1 ? rupiah($t1['nilai']) : '–' ?></td>
                                <td><?= $t2 ? angka($t2['jml'])    : '–' ?></td>
                                <td><?= $t2 ? rupiah($t2['nilai']) : '–' ?></td>
                            <?php endforeach; ?>
                            <td><?= angka($grand['dinilai']) ?></td>
                            <td><?= rupiah($grand['nilai']) ?></td>
                            <td><?= angka($grand['sisa']) ?></td>
                            <td></td>
                            <td></td>
                        </tr>
                        <?php endif; ?>
                    <?php endif; ?>
                    </tbody>
            </table>
        </div>
    </form>
</section>
<div class="modal" id="modalKelola">
    <div class="modal-content">
        <div class="modal-header">
            <h3>📋 Kelola Penilaian</h3>
            <button type="button" class="modal-close" data-close="modalKelola">×</button>
        </div>
        <p style="margin:6px 0 14px">Jenis Barang: <strong id="kelola_jenis">-</strong></p>
        <div id="kelola_list"></div>
        <div class="modal-footer">
            <button type="button" class="btn-secondary" data-close="modalKelola">Tutup</button>
        </div>
    </div>
</div>
</main>

<!-- MODAL EDIT -->
<div class="modal" id="modalEdit">
    <div class="modal-content">
        <div class="modal-header">
            <h3>✏️ Edit Data</h3>
            <button type="button" class="modal-close" data-close="modalEdit">×</button>
        </div>
        <form method="post" id="formEdit">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id_aset" id="e_id_aset">
            <input type="hidden" name="id_penilaian" id="e_id_penilaian" value="0">

            <!-- ===== DATA ASET ===== -->
            <div class="grid">
                <div class="field span-2">
                    <label>SKPD <small style="color:#94a3b8">(tidak dapat diubah)</small></label>
                    <input type="text" id="e_skpd_name" readonly
                           style="background:#f1f5f9;cursor:not-allowed;color:#64748b">
                </div>
                <div class="field span-2"><label>Jenis Barang</label>
                    <input type="text" name="jenis_barang" id="e_jenis" required></div>
                <div class="field"><label>Jumlah Barang</label>
                    <input type="number" name="jumlah_barang" id="e_jumlah" min="0" required></div>
                <div class="field"><label>Harga Perolehan (Rp)</label>
                    <input type="number" name="harga_perolehan" id="e_harga" step="0.01" min="0" required></div>
            </div>

            <hr style="margin:18px 0;border:none;border-top:1px dashed #cbd5e1">
            <p class="hint" style="margin:0 0 10px;font-weight:600">📋 Data Penilaian KJPP</p>

            <!-- ===== DATA PENILAIAN ===== -->
            <div class="grid">
                <div class="field">
                    <label>Tahun</label>
                    <select name="tahun" id="e_tahun">
                        <option value="">-- Pilih Tahun --</option>
                        <option value="2023">2023</option>
                        <option value="2024">2024</option>
                        <option value="2025">2025</option>
                        <option value="2026">2026</option>
                    </select>
                </div>
                <div class="field">
                    <label>Tahap</label>
                    <select name="tahap" id="e_tahap">
                        <option value="">-- Pilih Tahap --</option>
                        <option value="Tahap I">Tahap I</option>
                        <option value="Tahap II">Tahap II</option>
                    </select>
                </div>
                <div class="field">
                    <label>Jumlah Dinilai</label>
                    <input type="number" name="jumlah_dinilai" id="e_jml_dinilai" min="0" placeholder="0">
                </div>
                <div class="field">
                    <label>Nilai Penilaian (Rp)</label>
                    <input type="number" name="nilai_penilaian" id="e_nilai" step="0.01" min="0" placeholder="0">
                </div>
            </div>

            <div id="e_entryStatus" class="alert info" style="display:none;margin-top:12px;font-size:0.85em"></div>

            <div class="modal-footer" style="align-items:center">
                <button type="button" class="btn-danger btn-sm" id="e_deleteEntry"
                        style="display:none;margin-right:auto">🗑️ Hapus Entri Ini</button>
                <button type="button" class="btn-secondary" data-close="modalEdit">Batal</button>
                <button type="submit" class="btn-primary">💾 Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL DELETE SINGLE -->
<div class="modal" id="modalDelete">
    <div class="modal-content modal-small">
        <div class="modal-header">
            <h3>🗑️ Konfirmasi Hapus</h3>
            <button type="button" class="modal-close" data-close="modalDelete">×</button>
        </div>
        <p class="confirm-text">Anda akan menghapus:<br><strong id="d_info">-</strong></p>
        <p class="confirm-warning">⚠️ Tidak dapat dibatalkan. Ketik <code>HAPUS</code>:</p>
        <form method="post" id="formDelete">
            <input type="hidden" name="action" value="hapus">
            <input type="hidden" name="id_aset" id="d_id_aset">
            <input type="hidden" name="id_penilaian" id="d_id_penilaian">
            <input type="text" id="d_confirm" placeholder="Ketik HAPUS" autocomplete="off">
            <div class="modal-footer">
                <button type="button" class="btn-secondary" data-close="modalDelete">Batal</button>
                <button type="submit" class="btn-danger" id="d_btn" disabled>Hapus Permanen</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL BULK DELETE -->
<div class="modal" id="modalBulkDelete">
    <div class="modal-content modal-small">
        <div class="modal-header">
            <h3>🗑️ Konfirmasi Hapus Massal</h3>
            <button type="button" class="modal-close" data-close="modalBulkDelete">×</button>
        </div>
        <p class="confirm-text">Anda akan menghapus <strong id="bd_count">0</strong> baris terpilih.</p>
        <p class="confirm-warning">⚠️ Tidak dapat dibatalkan. Ketik <code>HAPUS</code>:</p>
        <input type="text" id="bd_confirm" placeholder="Ketik HAPUS" autocomplete="off">
        <div class="modal-footer">
            <button type="button" class="btn-secondary" data-close="modalBulkDelete">Batal</button>
            <button type="submit" form="formBulk" class="btn-danger" id="bd_btn" disabled>Hapus Permanen</button>
        </div>
    </div>
</div>

<script>
/* Label dinamis */
const tahapSel=document.getElementById('tahap'), tahunSel=document.getElementById('tahun');
const labelJml=document.getElementById('labelJumlah'), labelNilai=document.getElementById('labelNilai'),
      labelSisa=document.getElementById('labelSisa');
function updateLabels(){
    const t=tahapSel.value, y=tahunSel.value;
    const tTxt=t?t.toUpperCase():'I / II', yTxt=y?y:'....';
    labelJml.textContent=`JUMLAH BARANG YANG SUDAH DINILAI KJPP ${tTxt} (MURNI ${yTxt})`;
    labelNilai.textContent=`NILAI HASIL PENILAIAN ${tTxt}`;
    labelSisa.textContent=`SISA BARANG YANG BELUM DINILAI ${tTxt}`;
    document.querySelectorAll('.conditional').forEach(el=>el.style.display=t?'':'none');
    hitungSisa();
}
function hitungSisa(){
    const jb=parseInt(document.getElementById('jumlah_barang').value)||0;
    const jd=parseInt(document.getElementById('jumlah_dinilai').value)||0;
    document.getElementById('sisa_preview').value=Math.max(0,jb-jd);
}
tahapSel.addEventListener('change',updateLabels);
tahunSel.addEventListener('change',updateLabels);
document.getElementById('jumlah_barang').addEventListener('input',hitungSisa);
document.getElementById('jumlah_dinilai').addEventListener('input',hitungSisa);
updateLabels();

/* Modal helper */
function openModal(id){document.getElementById(id).classList.add('open');}
function closeModal(id){document.getElementById(id).classList.remove('open');}
document.querySelectorAll('[data-close]').forEach(b=>b.addEventListener('click',()=>closeModal(b.dataset.close)));
document.querySelectorAll('.modal').forEach(m=>m.addEventListener('click',e=>{if(e.target===m)m.classList.remove('open');}));

/* ============================================================
   TOMBOL EDIT — pilih Tahun & Tahap, auto-fill field
   ============================================================ */
let editEntries = {}; // { "2023|Tahap I": {id_penilaian, jml, nilai}, ... }

const eTahun     = document.getElementById('e_tahun');
const eTahap     = document.getElementById('e_tahap');
const eIdPen     = document.getElementById('e_id_penilaian');
const eJmlD      = document.getElementById('e_jml_dinilai');
const eNilai     = document.getElementById('e_nilai');
const eStatus    = document.getElementById('e_entryStatus');
const eDelEntry  = document.getElementById('e_deleteEntry');

function showEntryStatus(msg, type) {
    if (!msg) { eStatus.style.display = 'none'; return; }
    eStatus.textContent = msg;
    eStatus.className = 'alert ' + type;
    eStatus.style.display = '';
}

function updateEntryFields() {
    const thn = eTahun.value;
    const thp = eTahap.value;

    if (!thn || !thp) {
        eIdPen.value = 0;
        eJmlD.value  = '';
        eNilai.value = '';
        eDelEntry.style.display = 'none';
        showEntryStatus('');
        return;
    }

    const key = thn + '|' + thp;
    if (editEntries[key]) {
        const e = editEntries[key];
        eIdPen.value = e.id_penilaian;
        eJmlD.value  = e.jml;
        eNilai.value = e.nilai;
        eDelEntry.style.display = '';
        showEntryStatus('✅ Entri sudah ada. Perubahan akan meng-update data ini.', 'info');
    } else {
        eIdPen.value = 0;
        eJmlD.value  = '';
        eNilai.value = '';
        eDelEntry.style.display = 'none';
        showEntryStatus('➕ Entri belum ada. Simpan akan menambahkan entri baru untuk ' + thp + ' ' + thn + '.', 'info');
    }
}

eTahun.addEventListener('change', updateEntryFields);
eTahap.addEventListener('change', updateEntryFields);

document.querySelectorAll('.btn-edit').forEach(btn => {
    btn.addEventListener('click', () => {
        const d = btn.dataset;
        document.getElementById('e_id_aset').value   = d.idAset;
        document.getElementById('e_skpd_name').value = d.namaSkpd || '';
        document.getElementById('e_jenis').value     = d.jenis;
        document.getElementById('e_jumlah').value    = d.jumlah;
        document.getElementById('e_harga').value     = d.harga;

        // Bangun map entri
        editEntries = {};
        try {
            const arr = JSON.parse(d.entries || '[]');
            arr.forEach(e => {
                editEntries[e.tahun + '|' + e.tahap] = e;
            });
        } catch(_) {}

        // Pre-select entri pertama (kalau ada)
        const keys = Object.keys(editEntries).sort();
        if (keys.length > 0) {
            const [thn, thp] = keys[0].split('|');
            eTahun.value = thn;
            eTahap.value = thp;
        } else {
            eTahun.value = '';
            eTahap.value = '';
        }
        updateEntryFields();

        openModal('modalEdit');
    });
});

/* Tombol "Hapus Entri Ini" di modal edit */
eDelEntry.addEventListener('click', () => {
    if (!eIdPen.value || eIdPen.value === '0') return;
    document.getElementById('d_id_aset').value = '';
    document.getElementById('d_id_penilaian').value = eIdPen.value;
    document.getElementById('d_info').textContent = 'Penilaian ' + eTahap.value + ' ' + eTahun.value;
    document.getElementById('d_confirm').value = '';
    document.getElementById('d_btn').disabled = true;
    closeModal('modalEdit');
    openModal('modalDelete');
});

/* Tombol Hapus satu */
document.querySelectorAll('.btn-delete').forEach(btn=>{
    btn.addEventListener('click',()=>{
        const d=btn.dataset;
        document.getElementById('d_id_aset').value=d.idAset;
        document.getElementById('d_id_penilaian').value=d.idPenilaian||'';
        document.getElementById('d_info').textContent=d.info;
        document.getElementById('d_confirm').value='';
        document.getElementById('d_btn').disabled=true;
        openModal('modalDelete');
    });
});
document.getElementById('d_confirm').addEventListener('input',e=>{
    document.getElementById('d_btn').disabled=e.target.value.trim().toUpperCase()!=='HAPUS';
});

/* SELECT ALL + BULK */
const chkRows=document.querySelectorAll('.chk-row');
const checkAll=document.getElementById('checkAll');
const checkAllH=document.getElementById('checkAllHead');
const bulkCount=document.getElementById('bulkCount');
const btnBulk=document.getElementById('btnBulkDelete');

function syncCheckAll(){
    const checked=document.querySelectorAll('.chk-row:checked').length;
    const total=chkRows.length;
    bulkCount.textContent=checked;
    btnBulk.disabled=checked===0;
    const state=(checked===0)?false:(checked===total?true:'indeterminate');
    [checkAll,checkAllH].forEach(cb=>{
        if(!cb)return;
        cb.checked=state===true;
        cb.indeterminate=state==='indeterminate';
    });
}
function toggleAll(c){chkRows.forEach(x=>x.checked=c);syncCheckAll();}
if(checkAll) checkAll.addEventListener('change',()=>toggleAll(checkAll.checked));
if(checkAllH) checkAllH.addEventListener('change',()=>toggleAll(checkAllH.checked));
chkRows.forEach(c=>c.addEventListener('change',syncCheckAll));
syncCheckAll();

document.querySelectorAll('#formBulk tbody tr').forEach(tr=>{
    tr.addEventListener('click',e=>{
        if(e.target.closest('button, a, input'))return;
        const cb=tr.querySelector('.chk-row');
        if(cb){cb.checked=!cb.checked;syncCheckAll();}
    });
    tr.style.cursor='pointer';
});

if(btnBulk){
    btnBulk.addEventListener('click',()=>{
        const n=document.querySelectorAll('.chk-row:checked').length;
        if(n===0)return;
        document.getElementById('bd_count').textContent=n;
        document.getElementById('bd_confirm').value='';
        document.getElementById('bd_btn').disabled=true;
        openModal('modalBulkDelete');
    });
}
document.getElementById('bd_confirm').addEventListener('input',e=>{
    document.getElementById('bd_btn').disabled=e.target.value.trim().toUpperCase()!=='HAPUS';
});

/* ============================================================
   AUTO-LOOKUP ASET — berlaku untuk Tahap I & Tahap II
   ============================================================ */
const skpdField  = document.getElementById('skpd_id');
const jenisField = document.getElementById('jenis_barang');
const jmlField   = document.getElementById('jumlah_barang');
const hrgField   = document.getElementById('harga_perolehan');
const dinilaiF   = document.getElementById('jumlah_dinilai');
const nilaiF     = document.getElementById('nilai_penilaian'); // ⬅️ dipindah ke atas
const infoBox    = document.getElementById('tahapInfo');

function showInfo(msg, type = 'info') {
    infoBox.textContent = msg;
    infoBox.className = 'alert ' + type;
    infoBox.style.display = msg ? '' : 'none';
}

function resetReadonly() {
    jmlField.readOnly = false;
    hrgField.readOnly = false;
    dinilaiF.readOnly = false;
    if (nilaiF) nilaiF.readOnly = false;
    dinilaiF.removeAttribute('max');
    if (nilaiF) nilaiF.removeAttribute('max');  // ⬅️ TAMBAH INI
    jmlField.setAttribute('min', '0');
}

async function checkAset() {
    const skpd  = skpdField.value;
    const jenis = jenisField.value.trim();
    const tahap = tahapSel.value;
    const tahun = tahunSel.value;

    resetReadonly();
    showInfo('');

    // Butuh keempat field terisi supaya bisa lookup
    if (!skpd || !jenis || !tahap || !tahun) return;

    try {
        const url = `get_aset.php?skpd_id=${skpd}&jenis_barang=${encodeURIComponent(jenis)}&tahun=${tahun}&tahap=${encodeURIComponent(tahap)}`;
        const res  = await fetch(url);
        const data = await res.json();

        /* ===== ASET BELUM ADA ===== */
        if (!data.found) {
            if (tahap === 'Tahap II') {
                // Aset belum ada — reset tapi tetap bisa diisi
                jmlField.value = '';
                hrgField.value = '';
                dinilaiF.value = '';
                if (nilaiF) nilaiF.value = '';
                // jangan set readonly — biarkan user isi
                showInfo(data.message, 'error');
            } else {
                showInfo('Aset baru. Silakan isi Jumlah Barang & Harga Perolehan.', 'info');
            }
            return;
        }

       /* ===== ASET SUDAH ADA ===== */
        if (tahap === 'Tahap II') {
            /* --- Tahap II --- */
            jmlField.value    = data.jumlah_barang;
            jmlField.readOnly = true;
            jmlField.setAttribute('min', '0');

            hrgField.value    = data.harga_perolehan;
            hrgField.readOnly = true;

            // Jumlah Dinilai: pre-fill sisa, TANPA max — biar bebas edit
            dinilaiF.value    = data.sisa;
            dinilaiF.readOnly = false;
            dinilaiF.removeAttribute('max');   // ⬅️ HAPUS max

            // Nilai Penilaian: auto-fill, TANPA max
            if (nilaiF) {
                const autoNilai = Math.round((data.rata_per_barang || 0) * data.sisa);
                nilaiF.value    = autoNilai;
                nilaiF.readOnly = false;
                nilaiF.removeAttribute('max'); // ⬅️ HAPUS max
            }

            if (data.sisa > 0) {
                showInfo(data.message, 'info');
            } else {
                showInfo('⚠️ Sisa dari Tahap I = 0. Field tetap bisa diisi.', 'warning');
            }

        } else {
            /* --- Tahap I --- */
            jmlField.value    = data.jumlah_barang;
            jmlField.readOnly = true;

            hrgField.value    = data.harga_perolehan;
            hrgField.readOnly = true;

            // Kosongkan — user isi sendiri, TANPA batas max
            dinilaiF.value    = '';
            dinilaiF.readOnly = false;
            dinilaiF.removeAttribute('max');   // ⬅️ HAPUS max

            if (nilaiF) {
                nilaiF.value    = '';
                nilaiF.readOnly = false;
                nilaiF.removeAttribute('max'); // ⬅️ HAPUS max
            }

            if (data.sisa <= 0) {
                showInfo('⚠️ Semua barang sudah selesai dinilai. Field tetap bisa diisi.', 'warning');
            } else {
                showInfo(`ℹ️ Aset ditemukan. Sisa belum dinilai: ${data.sisa} barang.`, 'info');
            }
        }
    } catch (err) {
        console.error(err);
        showInfo('Gagal memuat data aset.', 'error');
    }
}

// ⬇️ Trigger: SKPD, Jenis Barang, TAHUN, dan Tahap
[skpdField, jenisField, tahapSel, tahunSel].forEach(el => {
    el.addEventListener('change', checkAset);
    el.addEventListener('blur',   checkAset); // biar text input (jenis barang) juga trigger
});

// Biarkan user bebas input, cukup update preview sisa
dinilaiF.addEventListener('input', hitungSisa);

/* ===== KELOLA PENILAIAN ===== */
document.querySelectorAll('.btn-kelola').forEach(btn => {
    btn.addEventListener('click', () => {
        const d = btn.dataset;
        document.getElementById('kelola_jenis').textContent = d.jenis;
        const entries = JSON.parse(d.entries || '[]');
        const box = document.getElementById('kelola_list');

        if (entries.length === 0) {
            box.innerHTML = '<p class="hint" style="text-align:center;color:#94a3b8">Belum ada penilaian.</p>';
            openModal('modalKelola');
            return;
        }

        let html = '<table class="tbl-mini"><thead><tr>' +
                   '<th>Tahun</th><th>Tahap</th><th>Jml Dinilai</th><th>Nilai Penilaian</th><th>Aksi</th>' +
                   '</tr></thead><tbody>';
        entries.forEach(e => {
            html += `<tr>
                <td>${e.tahun}</td>
                <td>${e.tahap}</td>
                <td>${(e.jml).toLocaleString('id-ID')}</td>
                <td>Rp ${(e.nilai).toLocaleString('id-ID')}</td>
                <td>
                    <button type="button" class="btn-icon btn-del-pen"
                        data-id-pen="${e.id_penilaian}"
                        data-info="${e.tahap} ${e.tahun}">🗑️</button>
                </td>
            </tr>`;
        });
        html += '</tbody></table>';
        box.innerHTML = html;

        // Pasang event delete per penilaian
        box.querySelectorAll('.btn-del-pen').forEach(b => {
            b.addEventListener('click', () => {
                document.getElementById('d_id_aset').value = '';
                document.getElementById('d_id_penilaian').value = b.dataset.idPen;
                document.getElementById('d_info').textContent = 'Penilaian ' + b.dataset.info;
                document.getElementById('d_confirm').value = '';
                document.getElementById('d_btn').disabled = true;
                closeModal('modalKelola');
                openModal('modalDelete');
            });
        });

        openModal('modalKelola');
    });
});
document.addEventListener('DOMContentLoaded', function () {
    const topBtn = document.getElementById('scrollTopBtn');
    const bottomBtn = document.getElementById('scrollBottomBtn');

    function updateScrollButtons() {
        const scrollTop = window.scrollY;
        const maxScroll =
            document.documentElement.scrollHeight - window.innerHeight;

        topBtn.classList.toggle('hidden', scrollTop < 100);
        bottomBtn.classList.toggle(
            'hidden',
            maxScroll <= 100 || scrollTop >= maxScroll - 100
        );
    }

    topBtn.addEventListener('click', function () {
        window.scrollTo({
            top: 0,
            behavior: 'smooth'
        });
    });

    bottomBtn.addEventListener('click', function () {
        window.scrollTo({
            top: document.documentElement.scrollHeight,
            behavior: 'smooth'
        });
    });

    window.addEventListener('scroll', updateScrollButtons);
    window.addEventListener('resize', updateScrollButtons);

    updateScrollButtons();
});
</script>

<button type="button" id="scrollTopBtn" class="hidden"
        aria-label="Scroll ke atas" title="Scroll ke atas">↑</button>

<button type="button" id="scrollBottomBtn"
        aria-label="Scroll ke bawah" title="Scroll ke bawah">↓</button>

</body>
</html>