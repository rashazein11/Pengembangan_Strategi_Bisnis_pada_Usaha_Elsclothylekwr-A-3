<?php
session_start();
require_once "config.php";

if (!isset($_SESSION["pelanggan_id"])) {
    header("Location: login_pelanggan.php");
    exit;
}

$pelanggan_id = (int) $_SESSION["pelanggan_id"];

$query = "
    SELECT 
        p.id,
        p.total_harga,
        p.metode_pembayaran,
        p.status,
        p.status_pembayaran,
        p.status_pengiriman,
        p.dibuat_pada,
        (
            SELECT COUNT(*)
            FROM detail_pesanan dp
            WHERE dp.pesanan_id = p.id
        ) AS jumlah_produk
    FROM pesanan p
    WHERE p.pelanggan_id = ?
    ORDER BY p.dibuat_pada DESC
";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $pelanggan_id);
$stmt->execute();

$result = $stmt->get_result();
$pesanan = $result->fetch_all(MYSQLI_ASSOC);

function rupiah($angka) {
    return "Rp " . number_format((float)$angka, 0, ",", ".");
}

function tanggalIndonesia($tanggal) {
    return date("d-m-Y H:i", strtotime($tanggal));
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesanan Saya - Elsclothyle</title>

    <style>
        :root {
            color-scheme: light;
            --bg: #EDE8DF;
            --surface: #F7F4EF;
            --soft: #E5DDD2;
            --primary: #8A6B56;
            --primary-hover: #735642;
            --text: #292824;
            --muted: #706961;
            --border: #D8CFC3;
            --nav: #292824;
        }

        @media (prefers-color-scheme: dark) {
            :root {
                color-scheme: dark;
                --bg: #1C1B19;
                --surface: #292724;
                --soft: #34302B;
                --primary: #C2A58B;
                --primary-hover: #D4B99F;
                --text: #F2EEE8;
                --muted: #C0B7AC;
                --border: #494239;
                --nav: #151514;
            }
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
        }

        nav {
            background: var(--nav);
            color: #F7F4EF;
            padding: 20px 7%;
        }

        .nav-content {
            max-width: 1100px;
            margin: auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .brand {
            font-size: 22px;
            font-weight: bold;
            letter-spacing: 1px;
        }

        nav a {
            color: #F7F4EF;
            text-decoration: none;
            font-size: 14px;
        }

        .container {
            max-width: 1000px;
            margin: 45px auto;
            padding: 0 20px;
        }

        .page-title {
            margin-bottom: 25px;
        }

        .page-title h1 {
            font-size: 28px;
            margin-bottom: 8px;
        }

        .page-title p {
            color: var(--muted);
            font-size: 14px;
        }

        .order-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 22px;
            margin-bottom: 18px;
        }

        .order-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border);
        }

        .order-number {
            font-weight: bold;
            font-size: 16px;
        }

        .order-date {
            color: var(--muted);
            font-size: 13px;
            margin-top: 6px;
        }

        .status {
            display: inline-block;
            background: var(--soft);
            color: var(--text);
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 12px;
        }

        .order-info {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            padding: 20px 0;
        }

        .info-label {
            color: var(--muted);
            font-size: 12px;
            margin-bottom: 7px;
        }

        .info-value {
            font-size: 14px;
            font-weight: bold;
            line-height: 1.5;
        }

        .order-footer {
            display: flex;
            justify-content: flex-end;
            padding-top: 15px;
            border-top: 1px solid var(--border);
        }

        .btn {
            display: inline-block;
            background: var(--primary);
            color: white;
            padding: 10px 17px;
            border-radius: 7px;
            text-decoration: none;
            font-size: 13px;
            transition: .2s;
        }

        .btn:hover {
            background: var(--primary-hover);
        }

        .empty {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 50px 20px;
            text-align: center;
        }

        .empty p {
            color: var(--muted);
            margin: 12px 0 20px;
        }

        @media (max-width: 600px) {
            .container {
                margin-top: 30px;
            }

            .order-info {
                grid-template-columns: 1fr 1fr;
            }

            .page-title h1 {
                font-size: 23px;
            }
        }
    </style>
</head>

<body>

<nav>
    <div class="nav-content">
        <div class="brand">ELS CLOTHYLE</div>
        <a href="index.php">Kembali ke Beranda</a>
    </div>
</nav>

<div class="container">

    <div class="page-title">
        <h1>Pesanan Saya</h1>
        <p>Lihat dan pantau pesanan yang sudah kamu buat.</p>
    </div>

    <?php if (count($pesanan) > 0): ?>

        <?php foreach ($pesanan as $item): ?>

            <div class="order-card">

                <div class="order-header">
                    <div>
                        <div class="order-number">
                            Pesanan #<?= (int)$item["id"]; ?>
                        </div>

                        <div class="order-date">
                            <?= htmlspecialchars(
                                tanggalIndonesia($item["dibuat_pada"])
                            ); ?>
                        </div>
                    </div>

                    <span class="status">
                        <?= htmlspecialchars($item["status"]); ?>
                    </span>
                </div>

                <div class="order-info">

                    <div>
                        <div class="info-label">Jumlah Produk</div>
                        <div class="info-value">
                            <?= (int)$item["jumlah_produk"]; ?> produk
                        </div>
                    </div>

                    <div>
                        <div class="info-label">Metode Pembayaran</div>
                        <div class="info-value">
                            <?= htmlspecialchars(
                                $item["metode_pembayaran"] ?? "-"
                            ); ?>
                        </div>
                    </div>

                    <div>
                        <div class="info-label">Total Pembayaran</div>
                        <div class="info-value">
                            <?= rupiah($item["total_harga"]); ?>
                        </div>
                    </div>

                    <div>
                        <div class="info-label">Status Pembayaran</div>
                        <div class="info-value">
                            <span class="status">
                                <?= htmlspecialchars(
                                    $item["status_pembayaran"] ?? "Menunggu Pembayaran"
                                ); ?>
                            </span>
                        </div>
                    </div>

                    <div>
                        <div class="info-label">Status Pengiriman</div>
                        <div class="info-value">
                            <span class="status">
                                <?= htmlspecialchars(
                                    $item["status_pengiriman"] ?? "Belum Diproses"
                                ); ?>
                            </span>
                        </div>
                    </div>

                </div>

                <div class="order-footer">
                    <a
                        href="detail_pesanan.php?id=<?= (int)$item["id"]; ?>"
                        class="btn"
                    >
                        Lihat Detail
                    </a>
                </div>

            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <div class="empty">
            <h3>Belum Ada Pesanan</h3>
            <p>Kamu belum melakukan pemesanan produk.</p>
            <a href="index.php" class="btn">Mulai Belanja</a>
        </div>

    <?php endif; ?>

</div>

</body>
</html>

<?php
$stmt->close();
?>
