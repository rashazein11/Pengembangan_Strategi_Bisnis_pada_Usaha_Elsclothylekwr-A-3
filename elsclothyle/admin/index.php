<?php
require_once "auth.php";
require_once "../config.php";

// Fungsi menghitung data
function hitungData($conn, $query) {
    $result = $conn->query($query);

    if (!$result) {
        return 0;
    }

    return (int) $result->fetch_assoc()["total"];
}

// Statistik dashboard
$totalProduk = hitungData(
    $conn,
    "SELECT COUNT(*) AS total FROM produk"
);

$totalPelanggan = hitungData(
    $conn,
    "SELECT COUNT(*) AS total FROM pelanggan"
);

$totalPesanan = hitungData(
    $conn,
    "SELECT COUNT(*) AS total FROM pesanan"
);

$menungguVerifikasi = hitungData(
    $conn,
    "SELECT COUNT(*) AS total
     FROM pesanan
     WHERE status_pembayaran = 'Menunggu Verifikasi'"
);

$namaAdmin = htmlspecialchars(
    $_SESSION["admin_username"] ?? "Admin",
    ENT_QUOTES,
    "UTF-8"
);
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin - Elsclothyle</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #EDE8DF;
            color: #292824;
        }

        header {
            background: #292321;
            color: white;
            padding: 20px 7%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        header h2 {
            margin: 0;
            font-size: 21px;
            letter-spacing: 1px;
        }

        .logout {
            background: #8A6B56;
            color: white;
            padding: 10px 16px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 14px;
        }

        .logout:hover {
            background: #735642;
        }

        .container {
            max-width: 1100px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .welcome {
            margin-bottom: 25px;
        }

        .welcome p {
            color: #706961;
        }

        .cards {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
        }

        .card {
            background: #F7F4EF;
            padding: 23px;
            border: 1px solid #D8CFC3;
            border-radius: 10px;
        }

        .card p {
            color: #706961;
            margin: 0 0 12px;
            font-size: 14px;
        }

        .card h2 {
            margin: 0;
            font-size: 30px;
            color: #8A6B56;
        }

        .section {
            margin-top: 30px;
            background: #F7F4EF;
            padding: 25px;
            border: 1px solid #D8CFC3;
            border-radius: 10px;
        }

        .section h3 {
            margin-top: 0;
        }

        .menu {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
        }

        .menu a {
            display: block;
            padding: 16px;
            background: #E5DDD2;
            color: #292824;
            text-decoration: none;
            border-radius: 7px;
            font-weight: bold;
        }

        .menu a:hover {
            background: #D8CFC3;
        }

        @media (max-width: 750px) {
            .cards {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 480px) {
            header {
                padding: 18px 5%;
            }

            .cards,
            .menu {
                grid-template-columns: 1fr;
            }

            .container {
                padding: 0 14px;
            }
        }
    </style>
</head>

<body>

<header>
    <h2>ELSclothyle Admin</h2>
    <a href="logout.php" class="logout">Logout</a>
</header>

<div class="container">

    <div class="welcome">
        <h2>Dashboard Admin</h2>
        <p>Selamat datang, <?= $namaAdmin ?>.</p>
        <p>Kelola toko Elsclothyle melalui halaman administrasi.</p>
    </div>

    <div class="cards">

        <div class="card">
            <p>Total Produk</p>
            <h2><?= $totalProduk ?></h2>
        </div>

        <div class="card">
            <p>Total Pelanggan</p>
            <h2><?= $totalPelanggan ?></h2>
        </div>

        <div class="card">
            <p>Total Pesanan</p>
            <h2><?= $totalPesanan ?></h2>
        </div>

        <div class="card">
            <p>Menunggu Verifikasi</p>
            <h2><?= $menungguVerifikasi ?></h2>
        </div>

    </div>

    <div class="section">
        <h3>Menu Administrasi</h3>

        <div class="menu">

            <a href="metode_pembayaran.php">
                Pengaturan Metode Pembayaran
            </a>

            <a href="daftar_pesanan.php">
                Manajemen Pesanan
            </a>

            <a href="daftar_produk.php">
                Manajemen Produk
            </a>

            <a href="daftar_pelanggan.php">
                Manajemen Pelanggan
            </a>

        </div>
    </div>

</div>

</body>
</html>
