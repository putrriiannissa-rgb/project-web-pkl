<?php
$host = 'localhost';
$user = 'root';
$pass = '';
$db   = 'db_aset';

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    die('Koneksi gagal: ' . $conn->connect_error);
}
$conn->set_charset('utf8mb4');

function rupiah($n) { return 'Rp ' . number_format((float)$n, 0, ',', '.'); }
function angka($n)  { return number_format((float)$n, 0, ',', '.'); }