<?php
session_start();
require_once "config.php";

if (!isset($_SESSION["pelanggan_id"])) {
    header("Location: login_pelanggan.php");
    exit;
}

$pelanggan_id = (int) $_SESSION["pelanggan_id"];
$pesanan_id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$pesanan_id || $pesanan_id <= 0) {
    header("Location: pesanan_saya.php");
    exit;
}

// Ambil pesanan milik pelanggan yang sedang login
$query = "
    SELECT *
    FROM pesanan
    WHERE id = ? AND pelanggan_id = ?
    LIMIT 1
";

$stmt = $conn->prepare($query);
$stmt->bind_param("ii", $pesanan_id, $pelanggan_id);
$stmt->execute();

$pesanan = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pesanan) {
    header("Location: pesanan_saya.php");
    exit;
}

// Ambil detail produk
$queryDetail = "
    SELECT *
    FROM detail_pesanan
    WHERE pesanan_id = ?
    ORDER BY id ASC
";

$stmtDetail = $conn->prepare($queryDetail);
$stmtDetail->bind_param("i", $pesanan_id);
$stmtDetail->execute();

$detail = $stmtDetail->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtDetail->close();

// Ambil riwayat pesanan dan pengiriman
$queryRiwayat = "
    SELECT status, keterangan, dibuat_pada
    FROM riwayat_pesanan
    WHERE pesanan_id = ?
    ORDER BY dibuat_pada ASC, id ASC
";

$stmtRiwayat = $conn->prepare($queryRiwayat);
$stmtRiwayat->bind_param("i", $pesanan_id);
$stmtRiwayat->execute();

$riwayat = $stmtRiwayat->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtRiwayat->close();

function rupiah($angka) {
    return "Rp " . number_format((float)$angka, 0, ",", ".");
}

function tanggalIndonesia($tanggal) {
    return date("d-m-Y H:i", strtotime($tanggal));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// Foto hanya ditampilkan jika status pengiriman sudah Selesai
$fotoBukti = null;

if (
    ($pesanan["status_pengiriman"] ?? "") === "Selesai" &&
    !empty($pesanan["foto_bukti_penerimaan"])
) {
    $namaFoto = basename($pesanan["foto_bukti_penerimaan"]);
    $pathFoto = __DIR__ . "/uploads/bukti_penerimaan/" . $namaFoto;

    if (is_file($pathFoto)) {
        $fotoBukti = "uploads/bukti_penerimaan/" . rawurlencode($namaFoto);
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Pesanan - Elsclothyle</title>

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
            max-width: 1000px;
            margin: auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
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
            margin: 40px auto;
            padding: 0 20px;
        }

        h1 {
            font-size: 27px;
            margin-bottom: 8px;
        }

        .subtitle {
            color: var(--muted);
            font-size: 14px;
            margin-bottom: 25px;
        }

        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 22px;
            margin-bottom: 20px;
        }

        .card h2 {
            font-size: 18px;
            margin-bottom: 18px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px;
        }

        .label {
            color: var(--muted);
            font-size: 12px;
            margin-bottom: 6px;
        }

        .value {
            font-size: 14px;
            font-weight: bold;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        .status {
            display: inline-block;
            background: var(--soft);
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 12px;
        }

        .product {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 17px 0;
            border-bottom: 1px solid var(--border);
        }

        .product:last-child {
            border-bottom: none;
        }

        .product-name {
            font-weight: bold;
            font-size: 15px;
            margin-bottom: 7px;
        }

        .product-detail {
            color: var(--muted);
            font-size: 13px;
            line-height: 1.7;
        }

        .product-price {
            text-align: right;
            white-space: nowrap;
            font-size: 14px;
            font-weight: bold;
        }

        .total {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            border-top: 1px solid var(--border);
            padding-top: 18px;
            margin-top: 10px;
            font-weight: bold;
        }

        .total strong {
            font-size: 18px;
        }

        .timeline {
            position: relative;
            padding-left: 10px;
        }

        .timeline-item {
            position: relative;
            padding: 0 0 25px 30px;
            border-left: 2px solid var(--border);
        }

        .timeline-item:last-child {
            border-left-color: transparent;
            padding-bottom: 0;
        }

        .timeline-dot {
            position: absolute;
            left: -8px;
            top: 0;
            width: 14px;
            height: 14px;
            border-radius: 50%;
            background: var(--primary);
            border: 3px solid var(--surface);
            box-shadow: 0 0 0 1px var(--primary);
        }

        .timeline-status {
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 6px;
        }

        .timeline-date {
            color: var(--muted);
            font-size: 12px;
            margin-bottom: 7px;
        }

        .timeline-description {
            color: var(--muted);
            font-size: 13px;
            line-height: 1.6;
        }

        .empty-history {
            color: var(--muted);
            font-size: 13px;
            line-height: 1.6;
        }

        .foto-bukti {
            width: 100%;
            max-width: 600px;
        }

        .foto-bukti img {
            display: block;
            width: 100%;
            max-height: 450px;
            object-fit: contain;
            border-radius: 10px;
            border: 1px solid var(--border);
            background: var(--soft);
        }

        .foto-keterangan {
            color: var(--muted);
            font-size: 13px;
            line-height: 1.6;
            margin-top: 10px;
        }

        .btn {
            display: inline-block;
            background: var(--primary);
            color: white;
            text-decoration: none;
            padding: 11px 18px;
            border-radius: 7px;
            font-size: 13px;
        }

        .btn:hover {
            background: var(--primary-hover);
        }

        @media (max-width: 600px) {
            .info-grid {
                grid-template-columns: 1fr;
            }

            .product {
                flex-direction: column;
            }

            .product-price {
                text-align: left;
            }
        }
    </style>
</head>

<body>

<nav>
    <div class="nav-content">
        <div class="brand">ELS CLOTHYLE</div>
        <a href="pesanan_saya.php">Kembali ke Pesanan</a>
    </div>
</nav>

<div class="container">

    <h1>Detail Pesanan</h1>
    <p class="subtitle">
        Informasi lengkap mengenai pesanan kamu.
    </p>

    <div class="card">
        <h2>Informasi Pesanan</h2>

        <div class="info-grid">

            <div>
                <div class="label">Nomor Pesanan</div>
                <div class="value">
                    #<?= (int)$pesanan["id"]; ?>
                </div>
            </div>

            <div>
                <div class="label">Tanggal Pesanan</div>
                <div class="value">
                    <?= e(tanggalIndonesia($pesanan["dibuat_pada"])); ?>
                </div>
            </div>

            <div>
                <div class="label">Status Pesanan</div>
                <div class="value">
                    <span class="status">
                        <?= e($pesanan["status"]); ?>
                    </span>
                </div>
            </div>

            <div>
                <div class="label">Status Pembayaran</div>
                <div class="value">
                    <span class="status">
                        <?= e($pesanan["status_pembayaran"] ?? "Menunggu Pembayaran"); ?>
                    </span>
                </div>
            </div>

            <div>
                <div class="label">Metode Pembayaran</div>
                <div class="value">
                    <?= e($pesanan["metode_pembayaran"] ?? "-"); ?>
                </div>
            </div>

            <div>
                <div class="label">Nomor HP</div>
                <div class="value">
                    <?= e($pesanan["no_hp"]); ?>
                </div>
            </div>

            <div>
                <div class="label">Alamat Pengiriman</div>
                <div class="value">
                    <?= nl2br(e($pesanan["alamat_pengiriman"])); ?>
                </div>
            </div>

            <div>
                <div class="label">Status Pengiriman</div>
                <div class="value">
                    <span class="status">
                        <?= e($pesanan["status_pengiriman"] ?? "Belum Diproses"); ?>
                    </span>
                </div>
            </div>

            <div>
                <div class="label">Nama Kurir</div>
                <div class="value">
                    <?= e($pesanan["nama_kurir"] ?: "Belum ditentukan"); ?>
                </div>
            </div>

            <div>
                <div class="label">Nomor Resi</div>
                <div class="value">
                    <?= e($pesanan["nomor_resi"] ?: "Belum tersedia"); ?>
                </div>
            </div>

            <?php if (!empty($pesanan["catatan"])): ?>
                <div>
                    <div class="label">Catatan</div>
                    <div class="value">
                        <?= nl2br(e($pesanan["catatan"])); ?>
                    </div>
                </div>
            <?php endif; ?>

        </div>
    </div>

    <?php if ($fotoBukti !== null): ?>
        <div class="card">
            <h2>Foto Bukti Penerimaan Paket</h2>

            <div class="foto-bukti">
                <img
                    src="<?= e($fotoBukti); ?>"
                    alt="Bukti penerimaan paket pesanan"
                >

                <p class="foto-keterangan">
                    Berikut adalah foto bukti penerimaan paket yang diunggah oleh admin.
                </p>
            </div>
        </div>
    <?php endif; ?>

    <div class="card">
        <h2>Riwayat Pesanan dan Pengiriman</h2>

        <?php if (count($riwayat) > 0): ?>

            <div class="timeline">

                <?php foreach ($riwayat as $item): ?>

                    <div class="timeline-item">
                        <div class="timeline-dot"></div>

                        <div class="timeline-status">
                            <?= e($item["status"]); ?>
                        </div>

                        <div class="timeline-date">
                            <?= e(tanggalIndonesia($item["dibuat_pada"])); ?>
                        </div>

                        <?php if (!empty($item["keterangan"])): ?>
                            <div class="timeline-description">
                                <?= nl2br(e($item["keterangan"])); ?>
                            </div>
                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <p class="empty-history">
                Belum ada riwayat perubahan status untuk pesanan ini.
            </p>

        <?php endif; ?>
    </div>

    <div class="card">
        <h2>Produk yang Dipesan</h2>

        <?php if (count($detail) > 0): ?>

            <?php foreach ($detail as $item): ?>

                <div class="product">
                    <div>
                        <div class="product-name">
                            <?= e($item["nama_produk"]); ?>
                        </div>

                        <div class="product-detail">
                            Ukuran: <?= e($item["ukuran"]); ?><br>
                            Warna: <?= e($item["warna"]); ?><br>
                            Harga: <?= rupiah($item["harga"]); ?><br>
                            Jumlah: <?= (int)$item["jumlah"]; ?>
                        </div>
                    </div>

                    <div class="product-price">
                        <?= rupiah($item["subtotal"]); ?>
                    </div>
                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <p class="product-detail">Tidak ada detail produk.</p>

        <?php endif; ?>

        <div class="total">
            <span>Total Pembayaran</span>
            <strong>
                <?= rupiah($pesanan["total_harga"]); ?>
            </strong>
        </div>
    </div>

    <a href="pesanan_saya.php" class="btn">
        Kembali ke Pesanan Saya
    </a>

</div>

</body>
</html>
