<?php
require_once "auth.php";
require_once "../config.php";

if (empty($_SESSION["csrf_produk"])) {
    $_SESSION["csrf_produk"] = bin2hex(random_bytes(32));
}

$pesan = "";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["hapus_id"])) {
    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_produk"], $token)) {
        $pesan = "Permintaan tidak valid. Muat ulang halaman.";
    } else {
        $id = filter_var($_POST["hapus_id"], FILTER_VALIDATE_INT);

        if (!$id || $id < 1) {
            $pesan = "ID produk tidak valid.";
        } else {
            $transaksiDimulai = false;

            try {
                $stmtFoto = $conn->prepare(
                    "SELECT foto FROM produk WHERE id = ? LIMIT 1"
                );
                $stmtFoto->bind_param("i", $id);
                $stmtFoto->execute();
                $dataFoto = $stmtFoto->get_result()->fetch_assoc();

                if (!$dataFoto) {
                    throw new Exception("Produk tidak ditemukan.");
                }

                $conn->begin_transaction();
                $transaksiDimulai = true;

                $stmtVariasi = $conn->prepare(
                    "DELETE FROM variasi_produk WHERE produk_id = ?"
                );
                $stmtVariasi->bind_param("i", $id);

                if (!$stmtVariasi->execute()) {
                    throw new Exception("Variasi produk gagal dihapus.");
                }

                $stmtProduk = $conn->prepare(
                    "DELETE FROM produk WHERE id = ?"
                );
                $stmtProduk->bind_param("i", $id);

                if (!$stmtProduk->execute() || $stmtProduk->affected_rows !== 1) {
                    throw new Exception("Produk gagal dihapus.");
                }

                $conn->commit();
                $transaksiDimulai = false;

                if (!empty($dataFoto["foto"])) {
                    $lokasiFoto = "../uploads/" . basename($dataFoto["foto"]);

                    if (is_file($lokasiFoto)) {
                        unlink($lokasiFoto);
                    }
                }

                header("Location: daftar_produk.php?status=terhapus");
                exit;

            } catch (Throwable $e) {
                if ($transaksiDimulai) {
                    $conn->rollback();
                }

                error_log("Hapus produk gagal: " . $e->getMessage());
                $pesan = "Produk gagal dihapus. Periksa apakah produk masih digunakan dalam riwayat pesanan.";
            }
        }
    }
}

$query = $conn->query(
    "SELECT * FROM produk ORDER BY dibuat_pada DESC"
);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Produk - Elsclothyle</title>
    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            padding: 30px 15px;
            background: #f7f3ed;
            font-family: Arial, sans-serif;
            color: #493b32;
        }

        .container {
            max-width: 1100px;
            margin: auto;
            padding: 25px;
            background: white;
            border-radius: 15px;
        }

        h1 { margin-top: 0; }

        .tombol {
            display: inline-block;
            padding: 10px 15px;
            border: none;
            border-radius: 7px;
            background: #725847;
            color: white;
            text-decoration: none;
            cursor: pointer;
            font-size: 14px;
        }

        .tombol:hover { opacity: .85; }
        .hapus { background: #a94442; }

        .pesan, .berhasil {
            padding: 12px;
            margin: 15px 0;
            border-radius: 7px;
        }

        .pesan {
            background: #f9e8e5;
            color: #963d34;
        }

        .berhasil {
            background: #e6f3e7;
            color: #326b3b;
        }

        .table-wrapper {
            overflow-x: auto;
            margin-top: 20px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 650px;
        }

        th, td {
            padding: 13px;
            text-align: left;
            border-bottom: 1px solid #eee5dc;
        }

        th { background: #f5eee7; }

        .foto {
            width: 65px;
            height: 65px;
            object-fit: cover;
            border-radius: 7px;
        }

        .kosong {
            text-align: center;
            padding: 25px;
            color: #81746a;
        }

        .aksi {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .aksi form { margin: 0; }
    </style>
</head>
<body>

<div class="container">
    <h1>Daftar Produk</h1>
    <p>Kelola, edit, dan hapus produk Elsclothyle.</p>

    <a href="index.php" class="tombol">← Dashboard</a>
    <a href="tambah_produk.php" class="tombol">+ Tambah Produk</a>

    <?php if (($_GET["status"] ?? "") === "terhapus"): ?>
        <div class="berhasil">Produk berhasil dihapus.</div>
    <?php endif; ?>

    <?php if (($_GET["status"] ?? "") === "diubah"): ?>
        <div class="berhasil">Produk berhasil diperbarui.</div>
    <?php endif; ?>

    <?php if (($_GET["status"] ?? "") === "ditambah"): ?>
        <div class="berhasil">Produk berhasil ditambahkan.</div>
    <?php endif; ?>

    <?php if ($pesan !== ""): ?>
        <div class="pesan"><?= htmlspecialchars($pesan) ?></div>
    <?php endif; ?>

    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>Foto</th>
                    <th>Kode</th>
                    <th>Nama Produk</th>
                    <th>Kategori</th>
                    <th>Harga</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($query && $query->num_rows > 0): ?>
                <?php while ($produk = $query->fetch_assoc()): ?>
                    <tr>
                        <td>
                            <?php if (!empty($produk["foto"])): ?>
                                <img
                                    class="foto"
                                    src="../uploads/<?= rawurlencode(basename($produk["foto"])) ?>"
                                    alt="Foto produk"
                                >
                            <?php else: ?>
                                Tidak ada foto
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($produk["kode_produk"]) ?></td>
                        <td><?= htmlspecialchars($produk["nama_produk"]) ?></td>
                        <td><?= htmlspecialchars($produk["kategori"]) ?></td>
                        <td>Rp <?= number_format((float)$produk["harga"], 0, ",", ".") ?></td>
                        <td>
                            <div class="aksi">
                                <a
                                    href="edit_produk.php?id=<?= (int)$produk["id"] ?>"
                                    class="tombol"
                                >Edit</a>

                                <form method="POST"
                                      onsubmit="return confirm('Yakin ingin menghapus produk ini beserta variasinya?');">
                                    <input type="hidden" name="csrf_token"
                                           value="<?= htmlspecialchars($_SESSION["csrf_produk"]) ?>">
                                    <input type="hidden" name="hapus_id"
                                           value="<?= (int)$produk["id"] ?>">
                                    <button type="submit" class="tombol hapus">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6" class="kosong">Belum ada produk.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>
