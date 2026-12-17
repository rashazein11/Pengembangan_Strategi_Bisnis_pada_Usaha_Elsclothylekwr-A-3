<?php
require_once "auth.php";
require_once "../config.php";

$query = "
    SELECT
        p.id,
        p.total_harga,
        p.metode_pembayaran,
        p.status,
        p.status_pembayaran,
        p.status_pengiriman,
        p.dibuat_pada,
        pl.nama,
        pl.email,
        COUNT(DISTINCT dp.id) AS jumlah_item,
        (
            SELECT bp.status_verifikasi
            FROM bukti_pembayaran bp
            WHERE bp.pesanan_id = p.id
            ORDER BY bp.diunggah_pada DESC, bp.id DESC
            LIMIT 1
        ) AS status_bukti
    FROM pesanan p
    LEFT JOIN pelanggan pl ON p.pelanggan_id = pl.id
    LEFT JOIN detail_pesanan dp ON p.id = dp.pesanan_id
    GROUP BY
        p.id,
        p.total_harga,
        p.metode_pembayaran,
        p.status,
        p.status_pembayaran,
        p.status_pengiriman,
        p.dibuat_pada,
        pl.nama,
        pl.email
    ORDER BY p.dibuat_pada DESC
";

$result = $conn->query($query);

if (!$result) {
    die("Gagal mengambil data pesanan: " . htmlspecialchars($conn->error));
}

function rupiah($angka) {
    return "Rp" . number_format((float)$angka, 0, ",", ".");
}

function statusClass($status) {
    if (
        in_array($status, ["Sudah Dibayar", "Disetujui", "Selesai"], true)
    ) {
        return "dibayar";
    }

    if (
        in_array($status, [
            "Menunggu Pembayaran",
            "Menunggu Verifikasi",
            "Diproses",
            "Kurir Menjemput",
            "Dikirim"
        ], true)
    ) {
        return "menunggu";
    }

    if (
        in_array($status, ["Pembayaran Ditolak", "Ditolak"], true)
    ) {
        return "ditolak";
    }

    return "lainnya";
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Daftar Pesanan - Elsclothyle</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f7f5f2;
            color: #333;
        }

        .container {
            max-width: 1500px;
            margin: 35px auto;
            padding: 20px;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }

        h1 {
            margin: 0;
            font-size: 27px;
        }

        .back {
            color: #9b705c;
            text-decoration: none;
            font-weight: bold;
        }

        .table-box {
            background: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1350px;
        }

        th, td {
            padding: 14px 12px;
            text-align: left;
            border-bottom: 1px solid #eee;
            font-size: 13px;
        }

        th {
            background: #f7f5f2;
            color: #755541;
            white-space: nowrap;
        }

        .status {
            display: inline-block;
            padding: 7px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            white-space: nowrap;
        }

        .menunggu {
            background: #fff0cf;
            color: #946600;
        }

        .dibayar {
            background: #dff4e3;
            color: #26743b;
        }

        .ditolak {
            background: #ffe5e5;
            color: #b42318;
        }

        .lainnya {
            background: #eee;
            color: #555;
        }

        .aksi-wrapper {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }

        .aksi {
            display: inline-block;
            padding: 9px 12px;
            background: #8A6B56;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            font-size: 12px;
            font-weight: bold;
            text-align: center;
            white-space: nowrap;
        }

        .aksi:hover {
            background: #735642;
        }

        .aksi-pengiriman {
            background: #526f83;
        }

        .aksi-pengiriman:hover {
            background: #3e596b;
        }

        .aksi-nonaktif {
            display: inline-block;
            padding: 9px 12px;
            background: #eee;
            color: #888;
            border-radius: 6px;
            font-size: 12px;
            text-align: center;
        }

        .kosong {
            text-align: center;
            padding: 35px;
            color: #888;
        }

        small {
            color: #888;
        }

        @media (max-width: 600px) {
            .container {
                padding: 12px;
            }

            h1 {
                font-size: 22px;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <div class="header">
        <h1>Daftar Pesanan</h1>
        <a href="index.php" class="back">← Kembali ke Dashboard</a>
    </div>

    <div class="table-box">

        <table>
            <thead>
                <tr>
                    <th>No. Pesanan</th>
                    <th>Pelanggan</th>
                    <th>Tanggal</th>
                    <th>Jumlah Item</th>
                    <th>Total Harga</th>
                    <th>Metode Pembayaran</th>
                    <th>Status Pembayaran</th>
                    <th>Status Pengiriman</th>
                    <th>Bukti Pembayaran</th>
                    <th>Aksi</th>
                </tr>
            </thead>

            <tbody>

            <?php if ($result->num_rows > 0): ?>

                <?php while ($pesanan = $result->fetch_assoc()): ?>

                    <?php
                    $statusPembayaran = $pesanan["status_pembayaran"]
                        ?: "Menunggu Pembayaran";

                    $statusPengiriman = $pesanan["status_pengiriman"]
                        ?: "Belum Diproses";

                    $statusBukti = $pesanan["status_bukti"]
                        ?: "Belum Ada";

                    $sudahDibayar = $statusPembayaran === "Sudah Dibayar";
                    ?>

                    <tr>
                        <td>
                            <strong>#<?= (int)$pesanan["id"] ?></strong>
                        </td>

                        <td>
                            <?= htmlspecialchars($pesanan["nama"] ?? "Pelanggan") ?>
                            <br>
                            <small>
                                <?= htmlspecialchars($pesanan["email"] ?? "-") ?>
                            </small>
                        </td>

                        <td>
                            <?= date("d-m-Y H:i", strtotime($pesanan["dibuat_pada"])) ?>
                        </td>

                        <td>
                            <?= (int)$pesanan["jumlah_item"] ?> item
                        </td>

                        <td>
                            <?= rupiah($pesanan["total_harga"]) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($pesanan["metode_pembayaran"] ?? "-") ?>
                        </td>

                        <td>
                            <span class="status <?= statusClass($statusPembayaran) ?>">
                                <?= htmlspecialchars($statusPembayaran) ?>
                            </span>
                        </td>

                        <td>
                            <span class="status <?= statusClass($statusPengiriman) ?>">
                                <?= htmlspecialchars($statusPengiriman) ?>
                            </span>
                        </td>

                        <td>
                            <span class="status <?= statusClass($statusBukti) ?>">
                                <?= htmlspecialchars($statusBukti) ?>
                            </span>
                        </td>

                        <td>
                            <div class="aksi-wrapper">

                                <a
                                    href="verifikasi_pembayaran.php?id=<?= (int)$pesanan["id"] ?>"
                                    class="aksi"
                                >
                                    Verifikasi
                                </a>

                                <?php if ($sudahDibayar): ?>

                                    <a
                                        href="kelola_pengiriman.php?id=<?= (int)$pesanan["id"] ?>"
                                        class="aksi aksi-pengiriman"
                                    >
                                        Kelola Pengiriman
                                    </a>

                                <?php else: ?>

                                    <span class="aksi-nonaktif">
                                        Pengiriman belum tersedia
                                    </span>

                                <?php endif; ?>

                            </div>
                        </td>
                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>
                    <td colspan="10" class="kosong">
                        Belum ada pesanan.
                    </td>
                </tr>

            <?php endif; ?>

            </tbody>
        </table>

    </div>

</div>

</body>
</html>
