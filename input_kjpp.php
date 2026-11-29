<?php
include 'database.php';

$pesan = "";

// ===============================
// SIMPAN DATA KJPP
// ===============================
if (isset($_POST['simpan'])) {

    $aset_id = $_POST['aset_id'];
    $tahun = $_POST['tahun'];
    $tahap = $_POST['tahap'];
    $jumlah_dinilai = $_POST['jumlah_dinilai'];
    $nilai_penilaian = $_POST['nilai_penilaian'];

    // Ambil jumlah barang dari aset
    $cek_aset = mysqli_query($conn, "
        SELECT jumlah_barang
        FROM aset
        WHERE id_aset = '$aset_id'
    ");

    $aset = mysqli_fetch_assoc($cek_aset);
    $jumlah_barang = $aset['jumlah_barang'];

    // Hitung jumlah yang sudah pernah dinilai
    $cek_dinilai = mysqli_query($conn, "
        SELECT COALESCE(SUM(jumlah_dinilai), 0) AS total_dinilai
        FROM penilaian_kjpp
        WHERE aset_id = '$aset_id'
    ");

    $hasil_dinilai = mysqli_fetch_assoc($cek_dinilai);
    $total_sebelumnya = $hasil_dinilai['total_dinilai'];

    // Cek supaya jumlah tidak melebihi jumlah barang
    if (($total_sebelumnya + $jumlah_dinilai) > $jumlah_barang) {

        $pesan = "Jumlah yang dinilai melebihi jumlah barang yang tersedia.";

    } else {

        // Simpan sebagai data baru
        $simpan = mysqli_query($conn, "
            INSERT INTO penilaian_kjpp
            (aset_id, tahun, tahap, jumlah_dinilai, nilai_penilaian)
            VALUES
            ('$aset_id', '$tahun', '$tahap', '$jumlah_dinilai', '$nilai_penilaian')
        ");

        if ($simpan) {
            $pesan = "Data KJPP berhasil disimpan.";
        } else {
            $pesan = "Data gagal disimpan: " . mysqli_error($conn);
        }
    }
}


// ===============================
// AMBIL DATA ASET
// ===============================
$data_aset = mysqli_query($conn, "
    SELECT aset.*, skpd.nama_skpd
    FROM aset
    JOIN skpd ON aset.skpd_id = skpd.id_skpd
    ORDER BY skpd.nama_skpd, aset.jenis_barang
");


// ===============================
// TAHUN OTOMATIS
// ===============================
$tahun_awal = 2023;
$tahun_sekarang = date('Y');
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Input KJPP</title>

    <link rel="stylesheet" href="style.css">

</head>


<body>

<div class="container">

    <h1>Input Data KJPP</h1>


    <?php if ($pesan != "") { ?>

        <div class="pesan">
            <?= htmlspecialchars($pesan); ?>
        </div>

    <?php } ?>


    <form method="POST" class="form-input">


        <!-- PILIH ASET -->

        <label>Jenis Barang</label>

        <select name="aset_id" id="aset_id" required>

            <option value="">-- Pilih Jenis Barang --</option>

            <?php while ($aset = mysqli_fetch_assoc($data_aset)) { ?>

                <option
                    value="<?= $aset['id_aset']; ?>"
                    data-jumlah="<?= $aset['jumlah_barang']; ?>"
                >

                    <?= htmlspecialchars($aset['nama_skpd']); ?>
                    -
                    <?= htmlspecialchars($aset['jenis_barang']); ?>
                    (<?= $aset['jumlah_barang']; ?> barang)

                </option>

            <?php } ?>

        </select>


        <!-- JUMLAH BARANG -->

        <label>Jumlah Barang</label>

        <input
            type="number"
            id="jumlah_barang"
            value=""
            readonly
        >


        <!-- TAHUN -->

        <label>Tahun</label>

        <select name="tahun" required>

            <option value="">-- Pilih Tahun --</option>

            <?php

            for ($tahun = $tahun_awal; $tahun <= $tahun_sekarang; $tahun++) {

            ?>

                <option value="<?= $tahun; ?>">
                    <?= $tahun; ?>
                </option>

            <?php } ?>

        </select>


        <!-- TAHAP -->

        <label>Tahap</label>

        <select name="tahap" required>

            <option value="">-- Pilih Tahap --</option>

            <option value="Tahap I">
                Tahap I
            </option>

            <option value="Tahap II">
                Tahap II
            </option>

        </select>


        <!-- JUMLAH DINILAI -->

        <label>Jumlah Barang yang Sudah Dinilai</label>

        <input
            type="number"
            name="jumlah_dinilai"
            id="jumlah_dinilai"
            min="0"
            required
        >


        <!-- NILAI PENILAIAN -->

        <label>Nilai Hasil Penilaian</label>

        <input
            type="number"
            name="nilai_penilaian"
            min="0"
            step="0.01"
            required
        >


        <!-- SISA -->

        <label>Sisa Barang yang Belum Dinilai</label>

        <input
            type="number"
            id="sisa_barang"
            value=""
            readonly
        >


        <button
            type="submit"
            name="simpan"
        >
            Simpan Data KJPP
        </button>


        <a href="index.php" class="btn-kembali">
            Kembali ke Data Aset
        </a>


    </form>

</div>


<script>

const aset = document.getElementById('aset_id');

const jumlahBarang = document.getElementById('jumlah_barang');

const jumlahDinilai = document.getElementById('jumlah_dinilai');

const sisaBarang = document.getElementById('sisa_barang');


aset.addEventListener('change', function () {

    const pilihan = this.options[this.selectedIndex];

    const jumlah = pilihan.getAttribute('data-jumlah');

    jumlahBarang.value = jumlah || "";

    hitungSisa();

});


jumlahDinilai.addEventListener('input', function () {

    hitungSisa();

});


function hitungSisa() {

    const jumlah = parseInt(jumlahBarang.value) || 0;

    const dinilai = parseInt(jumlahDinilai.value) || 0;

    const sisa = jumlah - dinilai;

    sisaBarang.value = sisa >= 0 ? sisa : 0;

}

</script>


</body>

</html>