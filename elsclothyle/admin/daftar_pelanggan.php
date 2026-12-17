<?php
require_once "auth.php";
require_once "../config.php";

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

$keyword = trim($_GET["cari"] ?? "");

$sql = "
    SELECT
        p.id,
        p.nama,
        p.email,
        p.no_hp,
        p.dibuat_pada,
        COUNT(ps.id) AS jumlah_pesanan,
        COALESCE(SUM(
            CASE
                WHEN ps.status_pembayaran = 'Sudah Dibayar'
                THEN ps.total_harga
                ELSE 0
            END
        ), 0) AS total_transaksi
    FROM pelanggan p
    LEFT JOIN pesanan ps ON ps.pelanggan_id = p.id
";

if ($keyword !== "") {
    $sql .= "
        WHERE p.nama LIKE ?
        OR p.email LIKE ?
        OR p.no_hp LIKE ?
    ";
}

$sql .= "
    GROUP BY p.id, p.nama, p.email, p.no_hp, p.dibuat_pada
    ORDER BY p.dibuat_pada DESC
";

$stmt = $conn->prepare($sql);

if ($keyword !== "") {
    $cari = "%" . $keyword . "%";
    $stmt->bind_param("sss", $cari, $cari, $cari);
}

$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Pelanggan - Elsclothyle</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px;
            background: #f8f6f3;
            color: #333;
            font-family: Arial, sans-serif;
        }

        .container {
            max-width: 1200px;
            margin: auto;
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
            margin: 0 0 8px;
            font-size: 26px;
        }

        .subtitle {
            color: #777;
            margin: 0;
            font-size: 14px;
        }

        .back {
            color: #fff;
            background: #806b5b;
            padding: 11px 17px;
            border-radius: 7px;
            text-decoration: none;
            font-size: 14px;
        }

        .search-box {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }

        .search-box input {
            flex: 1;
            min-width: 0;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 7px;
            font-size: 14px;
        }

        .search-box button {
            border: none;
            background: #806b5b;
            color: white;
            padding: 0 20px;
            border-radius: 7px;
            cursor: pointer;
        }

        .table-wrapper {
            overflow-x: auto;
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,.04);
        }

        table {
            width: 100%;
            min-width: 950px;
            border-collapse: collapse;
        }

        th, td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #eee;
            font-size: 13px;
        }

        th {
            background: #f1ece7;
            color: #5d5047;
        }

        tr:last-child td {
            border-bottom: none;
        }

        .detail {
            display: inline-block;
            padding: 8px 12px;
            color: white;
            background: #806b5b;
            border-radius: 6px;
            text-decoration: none;
            font-size: 12px;
        }

        .empty {
            text-align: center;
            padding: 30px;
            color: #888;
        }

        @media (max-width: 600px) {
            body {
                padding: 18px;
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
        <div>
            <h1>Daftar Pelanggan</h1>
            <p class="subtitle">Kelola dan lihat informasi pelanggan Elsclothyle.</p>
        </div>

        <a href="index.php" class="back">Kembali ke Dashboard</a>
    </div>

    <form method="GET" class="search-box">
        <input
            type="text"
            name="cari"
            placeholder="Cari nama, email, atau nomor HP..."
            value="<?= e($keyword) ?>"
        >
        <button type="submit">Cari</button>
    </form>

    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Nama Pelanggan</th>
                    <th>Email</th>
                    <th>No. HP</th>
                    <th>Jumlah Pesanan</th>
                    <th>Total Transaksi</th>
                    <th>Tanggal Bergabung</th>
                    <th>Aksi</th>
                </tr>
            </thead>

            <tbody>
            <?php if ($result->num_rows > 0): ?>
                <?php $no = 1; ?>
                <?php while ($row = $result->fetch_assoc()): ?>
                    <tr>
                        <td><?= $no++ ?></td>
                        <td><?= e($row["nama"]) ?></td>
                        <td><?= e($row["email"]) ?></td>
                        <td><?= e($row["no_hp"]) ?></td>
                        <td><?= (int) $row["jumlah_pesanan"] ?></td>
                        <td>Rp <?= number_format((float) $row["total_transaksi"], 0, ",", ".") ?></td>
                        <td><?= e(date("d-m-Y", strtotime($row["dibuat_pada"]))) ?></td>
                        <td>
                            <a
                                class="detail"
                                href="detail_pelanggan.php?id=<?= (int) $row["id"] ?>"
                            >
                                Detail
                            </a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="8" class="empty">
                        Data pelanggan tidak ditemukan.
                    </td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

</div>
</body>
</html>

<?php
$stmt->close();
$conn->close();
?>
