<?php
require_once "auth.php";
require_once "../config.php";

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header("Location: daftar_pelanggan.php");
    exit;
}

// Ambil data pelanggan
$stmt = $conn->prepare("
    SELECT id, nama, email, no_hp, dibuat_pada
    FROM pelanggan
    WHERE id = ?
    LIMIT 1
");
$stmt->bind_param("i", $id);
$stmt->execute();

$pelanggan = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pelanggan) {
    header("Location: daftar_pelanggan.php");
    exit;
}

// Ambil riwayat pesanan pelanggan
$stmt = $conn->prepare("
    SELECT
        id,
        total_harga,
        metode_pembayaran,
        status,
        status_pembayaran,
        status_pengiriman,
        dibuat_pada
    FROM pesanan
    WHERE pelanggan_id = ?
    ORDER BY dibuat_pada DESC
");
$stmt->bind_param("i", $id);
$stmt->execute();

$pesanan = $stmt->get_result();

$totalPesanan = $pesanan->num_rows;
$totalTransaksi = 0;

// Hitung transaksi yang sudah dibayar
$stmtTotal = $conn->prepare("
    SELECT COALESCE(SUM(total_harga), 0) AS total
    FROM pesanan
    WHERE pelanggan_id = ?
    AND status_pembayaran = 'Sudah Dibayar'
");
$stmtTotal->bind_param("i", $id);
$stmtTotal->execute();

$totalData = $stmtTotal->get_result()->fetch_assoc();
$totalTransaksi = $totalData["total"] ?? 0;

$stmtTotal->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Pelanggan - Elsclothyle</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 25px;
            background: #f7f5f2;
            font-family: Arial, sans-serif;
            color: #333;
        }

        .container {
            max-width: 1100px;
            margin: auto;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 25px;
        }

        h2 {
            margin: 0;
        }

        .back {
            text-decoration: none;
            background: #e8e1d9;
            color: #333;
            padding: 10px 16px;
            border-radius: 8px;
        }

        .card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            margin-bottom: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,.04);
        }

        .info {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px;
        }

        .info p {
            margin: 0;
            line-height: 1.7;
        }

        .label {
            color: #888;
            font-size: 13px;
        }

        .value {
            font-weight: bold;
        }

        .summary {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
        }

        .summary-item {
            background: #f8f5f1;
            padding: 18px;
            border-radius: 10px;
        }

        .summary-item h3 {
            margin: 8px 0 0;
            font-size: 22px;
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
        }

        th, td {
            padding: 13px;
            border-bottom: 1px solid #eee;
            text-align: left;
            font-size: 14px;
        }

        th {
            background: #f8f5f1;
        }

        .empty {
            text-align: center;
            color: #888;
            padding: 25px;
        }

        @media (max-width: 600px) {
            body {
                padding: 15px;
            }

            .info, .summary {
                grid-template-columns: 1fr;
            }

            .header {
                align-items: flex-start;
                flex-direction: column;
            }
        }
    </style>
</head>

<body>
<div class="container">

    <div class="header">
        <h2>Detail Pelanggan</h2>
        <a href="daftar_pelanggan.php" class="back">Kembali</a>
    </div>

    <div class="card">
        <h3>Informasi Pelanggan</h3>
        <div class="info">
            <p>
                <span class="label">Nama</span><br>
                <span class="value"><?= e($pelanggan["nama"]) ?></span>
            </p>

            <p>
                <span class="label">Email</span><br>
                <span class="value"><?= e($pelanggan["email"]) ?></span>
            </p>

            <p>
                <span class="label">Nomor HP</span><br>
                <span class="value"><?= e($pelanggan["no_hp"]) ?></span>
            </p>

            <p>
                <span class="label">Tanggal Bergabung</span><br>
                <span class="value"><?= e($pelanggan["dibuat_pada"]) ?></span>
            </p>
        </div>
    </div>

    <div class="summary">
        <div class="summary-item">
            <span class="label">Total Pesanan</span>
            <h3><?= number_format($totalPesanan) ?></h3>
        </div>

        <div class="summary-item">
            <span class="label">Total Transaksi Berhasil</span>
            <h3>Rp <?= number_format((float)$totalTransaksi, 0, ",", ".") ?></h3>
        </div>
    </div>

    <div class="card">
        <h3>Riwayat Pesanan</h3>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>ID Pesanan</th>
                        <th>Tanggal</th>
                        <th>Total</th>
                        <th>Metode Pembayaran</th>
                        <th>Status Pembayaran</th>
                        <th>Status Pengiriman</th>
                    </tr>
                </thead>

                <tbody>
                <?php if ($totalPesanan > 0): ?>
                    <?php while ($row = $pesanan->fetch_assoc()): ?>
                        <tr>
                            <td>#<?= e($row["id"]) ?></td>
                            <td><?= e($row["dibuat_pada"]) ?></td>
                            <td>
                                Rp <?= number_format((float)$row["total_harga"], 0, ",", ".") ?>
                            </td>
                            <td><?= e($row["metode_pembayaran"] ?: "-") ?></td>
                            <td><?= e($row["status_pembayaran"]) ?></td>
                            <td><?= e($row["status_pengiriman"]) ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="empty">
                            Pelanggan belum memiliki pesanan.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>
</body>
</html>

<?php
$stmt->close();
$conn->close();
?>
