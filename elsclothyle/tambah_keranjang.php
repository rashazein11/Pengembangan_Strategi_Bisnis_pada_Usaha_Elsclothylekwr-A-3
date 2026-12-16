<?php
session_start();
require_once "config.php";

// Pastikan request berasal dari POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: index.php");
    exit;
}

// Ambil input
$variasiId = (int) ($_POST["variasi_id"] ?? 0);
$jumlah = (int) ($_POST["jumlah"] ?? 0);

// Validasi input
if ($variasiId <= 0 || $jumlah <= 0) {
    die("Pilihan produk atau jumlah tidak valid.");
}

// Ambil data variasi dan produk
$stmt = $conn->prepare(
    "SELECT
        v.id,
        v.stok,
        v.ukuran,
        v.warna,
        p.id AS produk_id,
        p.nama_produk,
        p.aktif
     FROM variasi_produk v
     JOIN produk p ON p.id = v.produk_id
     WHERE v.id = ?
     AND p.aktif = 1
     LIMIT 1"
);

$stmt->bind_param("i", $variasiId);
$stmt->execute();

$variasi = $stmt->get_result()->fetch_assoc();

$stmt->close();

// Pastikan variasi ditemukan
if (!$variasi) {
    die("Variasi produk tidak ditemukan.");
}

// Periksa stok
if ($variasi["stok"] <= 0) {
    die("Maaf, stok produk sedang habis.");
}

// Inisialisasi keranjang
if (!isset($_SESSION["keranjang"])) {
    $_SESSION["keranjang"] = [];
}

// Jumlah variasi yang sudah ada di keranjang
$jumlahLama = (int) (
    $_SESSION["keranjang"][$variasiId] ?? 0
);

// Total jumlah setelah ditambahkan
$totalJumlah = $jumlahLama + $jumlah;

// Validasi stok
if ($totalJumlah > $variasi["stok"]) {

    die(
        "Jumlah melebihi stok yang tersedia. " .
        "Stok " . htmlspecialchars($variasi["warna"]) .
        " ukuran " . htmlspecialchars($variasi["ukuran"]) .
        " saat ini hanya " . $variasi["stok"] . " pcs."
    );

}

// Simpan ke keranjang
$_SESSION["keranjang"][$variasiId] = $totalJumlah;

// Kembali ke halaman keranjang
header("Location: keranjang.php");
exit;
?>
