<?php
session_start();
require_once "config.php";

// Pastikan pelanggan sudah login
if (!isset($_SESSION["pelanggan_id"])) {
    $_SESSION["redirect_after_login"] = "checkout.php";
    header("Location: login_pelanggan.php");
    exit;
}

// Pastikan keranjang tidak kosong
if (empty($_SESSION["keranjang"])) {
    header("Location: keranjang.php");
    exit;
}

$pelangganId = (int) $_SESSION["pelanggan_id"];
$pesanError = "";

// CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Ambil data pelanggan
$stmt = $conn->prepare("
    SELECT nama, email, no_hp, alamat
    FROM pelanggan
    WHERE id = ?
");

$stmt->bind_param("i", $pelangganId);
$stmt->execute();
$pelanggan = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pelanggan) {
    die("Data pelanggan tidak ditemukan.");
}

// Ambil isi keranjang
function ambilKeranjang($conn, $keranjang) {
    $items = [];
    $total = 0;
    $keranjangValid = [];

    $stmt = $conn->prepare("
        SELECT
            v.id AS variasi_id,
            v.produk_id,
            v.ukuran,
            v.warna,
            v.stok,
            p.nama_produk,
            p.harga,
            p.foto
        FROM variasi_produk v
        JOIN produk p ON p.id = v.produk_id
        WHERE v.id = ? AND p.aktif = 1
    ");

    foreach ($keranjang as $variasiId => $jumlah) {
        $variasiId = (int) $variasiId;
        $jumlah = (int) $jumlah;

        if ($variasiId < 1 || $jumlah < 1) {
            continue;
        }

        $stmt->bind_param("i", $variasiId);
        $stmt->execute();

        $produk = $stmt->get_result()->fetch_assoc();

        if (!$produk) {
            continue;
        }

        $stok = (int) $produk["stok"];

        if ($stok < 1) {
            continue;
        }

        $produk["jumlah"] = min($jumlah, $stok);
        $produk["subtotal"] = (float) $produk["harga"] * $produk["jumlah"];

        $items[] = $produk;
        $total += $produk["subtotal"];

        $keranjangValid[$variasiId] = $produk["jumlah"];
    }

    $stmt->close();

    return [
        "items" => $items,
        "total" => $total,
        "keranjangValid" => $keranjangValid
    ];
}

// Proses checkout
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $alamat = trim($_POST["alamat"] ?? "");
    $noHp = trim($_POST["no_hp"] ?? "");
    $catatan = trim($_POST["catatan"] ?? "");
    $metodePembayaran = $_POST["metode_pembayaran"] ?? "";
    $token = $_POST["csrf_token"] ?? "";

    $metodeTersedia = ["QRIS", "Transfer Bank"];

    if (!hash_equals($_SESSION["csrf_token"], $token)) {
        $pesanError = "Permintaan tidak valid. Silakan muat ulang halaman.";

    } elseif ($alamat === "" || $noHp === "") {
        $pesanError = "Alamat dan nomor HP wajib diisi.";

    } elseif (!preg_match('/^[0-9+\-\s]{9,20}$/', $noHp)) {
        $pesanError = "Format nomor HP tidak valid.";

    } elseif (strlen($alamat) > 1000 || strlen($catatan) > 1000) {
        $pesanError = "Alamat atau catatan terlalu panjang.";

    } elseif (!in_array($metodePembayaran, $metodeTersedia, true)) {
        $pesanError = "Silakan pilih metode pembayaran.";

    } else {

        // Pastikan metode pembayaran tersedia dan aktif
        $stmtCekMetode = $conn->prepare("
            SELECT id
            FROM metode_pembayaran
            WHERE jenis = ? AND aktif = 1
            LIMIT 1
        ");

        $stmtCekMetode->bind_param("s", $metodePembayaran);
        $stmtCekMetode->execute();

        $metodeAktif = $stmtCekMetode->get_result()->fetch_assoc();
        $stmtCekMetode->close();

        if (!$metodeAktif) {
            $pesanError = "Metode pembayaran yang dipilih belum tersedia. Silakan pilih metode lain.";

        } else {

            $conn->begin_transaction();

            try {
                $items = [];
                $total = 0;

                // Periksa ulang harga dan stok dari database
                $stmt = $conn->prepare("
                    SELECT
                        v.id AS variasi_id,
                        v.produk_id,
                        v.ukuran,
                        v.warna,
                        v.stok,
                        p.nama_produk,
                        p.harga
                    FROM variasi_produk v
                    JOIN produk p ON p.id = v.produk_id
                    WHERE v.id = ? AND p.aktif = 1
                    FOR UPDATE
                ");

                foreach ($_SESSION["keranjang"] as $variasiId => $jumlah) {

                    $variasiId = (int) $variasiId;
                    $jumlah = (int) $jumlah;

                    if ($variasiId < 1 || $jumlah < 1) {
                        throw new Exception("Jumlah produk tidak valid.");
                    }

                    $stmt->bind_param("i", $variasiId);
                    $stmt->execute();

                    $produk = $stmt->get_result()->fetch_assoc();

                    if (!$produk) {
                        throw new Exception(
                            "Ada produk yang sudah tidak tersedia."
                        );
                    }

                    if ($jumlah > (int) $produk["stok"]) {
                        throw new Exception(
                            "Stok " . $produk["nama_produk"] .
                            " tidak mencukupi. Silakan periksa keranjang."
                        );
                    }

                    $produk["jumlah"] = $jumlah;
                    $produk["subtotal"] = (float) $produk["harga"] * $jumlah;

                    $items[] = $produk;
                    $total += $produk["subtotal"];
                }

                $stmt->close();

                if (empty($items)) {
                    throw new Exception(
                        "Keranjang kosong atau produk tidak tersedia."
                    );
                }

                // Status awal pesanan
                $status = "Menunggu Pembayaran";
                $statusPembayaran = "Menunggu Pembayaran";
                $statusPengiriman = "Belum Diproses";

                // Simpan pesanan
                $stmtPesanan = $conn->prepare("
                    INSERT INTO pesanan (
                        pelanggan_id,
                        total_harga,
                        metode_pembayaran,
                        alamat_pengiriman,
                        no_hp,
                        catatan,
                        status,
                        status_pembayaran,
                        status_pengiriman
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $stmtPesanan->bind_param(
                    "idsssssss",
                    $pelangganId,
                    $total,
                    $metodePembayaran,
                    $alamat,
                    $noHp,
                    $catatan,
                    $status,
                    $statusPembayaran,
                    $statusPengiriman
                );

                $stmtPesanan->execute();
                $pesananId = $conn->insert_id;
                $stmtPesanan->close();

                // Simpan detail pesanan
                $stmtDetail = $conn->prepare("
                    INSERT INTO detail_pesanan (
                        pesanan_id,
                        produk_id,
                        variasi_id,
                        nama_produk,
                        ukuran,
                        warna,
                        harga,
                        jumlah,
                        subtotal
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                // Kurangi stok
                $stmtStok = $conn->prepare("
                    UPDATE variasi_produk
                    SET stok = stok - ?
                    WHERE id = ? AND stok >= ?
                ");

                foreach ($items as $item) {

                    $produkId = (int) $item["produk_id"];
                    $variasiId = (int) $item["variasi_id"];
                    $namaProduk = $item["nama_produk"];
                    $ukuran = $item["ukuran"];
                    $warna = $item["warna"];
                    $harga = (float) $item["harga"];
                    $jumlah = (int) $item["jumlah"];
                    $subtotal = (float) $item["subtotal"];

                    $stmtDetail->bind_param(
                        "iiisssdid",
                        $pesananId,
                        $produkId,
                        $variasiId,
                        $namaProduk,
                        $ukuran,
                        $warna,
                        $harga,
                        $jumlah,
                        $subtotal
                    );

                    $stmtDetail->execute();

                    $stmtStok->bind_param(
                        "iii",
                        $jumlah,
                        $variasiId,
                        $jumlah
                    );

                    $stmtStok->execute();

                    if ($stmtStok->affected_rows !== 1) {
                        throw new Exception(
                            "Gagal memperbarui stok produk."
                        );
                    }
                }

                $stmtDetail->close();
                $stmtStok->close();

                // Simpan riwayat awal pesanan
                $keteranganRiwayat = "Pesanan berhasil dibuat.";

                $stmtRiwayat = $conn->prepare("
                    INSERT INTO riwayat_pesanan (
                        pesanan_id,
                        status,
                        keterangan
                    )
                    VALUES (?, ?, ?)
                ");

                $stmtRiwayat->bind_param(
                    "iss",
                    $pesananId,
                    $status,
                    $keteranganRiwayat
                );

                $stmtRiwayat->execute();
                $stmtRiwayat->close();

                // Selesaikan transaksi
                $conn->commit();

                // Kosongkan keranjang
                unset($_SESSION["keranjang"]);

                // Arahkan ke halaman pembayaran
                header("Location: bayar.php?id=" . $pesananId);
                exit;

            } catch (Throwable $e) {

                $conn->rollback();

                error_log("Checkout error: " . $e->getMessage());

                $pesanError = $e instanceof Exception
                    ? $e->getMessage()
                    : "Terjadi kesalahan saat membuat pesanan.";
            }
        }
    }
}

// Ambil data keranjang untuk ditampilkan
$dataKeranjang = ambilKeranjang($conn, $_SESSION["keranjang"]);

// Hapus variasi yang sudah tidak tersedia dari session
$_SESSION["keranjang"] = $dataKeranjang["keranjangValid"];

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Checkout - Elsclothyle</title>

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
            --danger-bg: #FCE8E5;
            --danger: #A33D32;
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
                --danger-bg: #492B29;
                --danger: #F0A49B;
            }
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: var(--bg);
            color: var(--text);
        }

        header {
            background: var(--surface);
            padding: 20px 7%;
            border-bottom: 1px solid var(--border);
        }

        header a {
            color: var(--text);
            text-decoration: none;
            font-size: 23px;
            font-weight: bold;
            letter-spacing: 1px;
        }

        .container {
            max-width: 850px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .judul {
            margin-bottom: 22px;
        }

        .judul p {
            color: var(--muted);
            margin-top: 7px;
        }

        .panel {
            background: var(--surface);
            padding: 25px;
            margin-bottom: 20px;
            border: 1px solid var(--border);
            border-radius: 12px;
        }

        h2 {
            margin-top: 0;
            font-size: 20px;
        }

        label {
            display: block;
            margin: 16px 0 7px;
            font-weight: bold;
            font-size: 14px;
        }

        input,
        textarea,
        select {
            width: 100%;
            padding: 12px;
            border: 1px solid var(--border);
            border-radius: 7px;
            font-size: 15px;
            background: var(--surface);
            color: var(--text);
            font-family: inherit;
        }

        input:disabled {
            background: var(--soft);
            color: var(--muted);
            opacity: 1;
        }

        textarea {
            min-height: 90px;
            resize: vertical;
        }

        input:focus,
        textarea:focus,
        select:focus {
            outline: 2px solid var(--primary);
            outline-offset: 1px;
        }

        .item {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 15px 0;
            border-bottom: 1px solid var(--border);
        }

        .item strong {
            display: inline-block;
            margin-bottom: 6px;
        }

        .detail-item {
            color: var(--muted);
            font-size: 14px;
            line-height: 1.8;
        }

        .harga-item {
            font-weight: bold;
            white-space: nowrap;
        }

        .total {
            display: flex;
            justify-content: space-between;
            font-size: 19px;
            font-weight: bold;
            margin-top: 20px;
            gap: 10px;
        }

        .total span:last-child {
            color: var(--primary);
        }

        .tombol {
            display: block;
            width: 100%;
            padding: 14px;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 7px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 20px;
            text-decoration: none;
            text-align: center;
        }

        .tombol:hover {
            background: var(--primary-hover);
        }

        .error {
            padding: 13px;
            background: var(--danger-bg);
            color: var(--danger);
            border: 1px solid var(--border);
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .kembali {
            color: var(--primary);
            text-decoration: none;
            display: inline-block;
            margin-top: 17px;
            font-size: 14px;
            font-weight: bold;
        }

        .info-pembayaran {
            color: var(--muted);
            font-size: 13px;
            margin-top: 10px;
            line-height: 1.6;
        }

        .kosong {
            text-align: center;
            padding: 35px 20px;
        }

        @media (max-width: 600px) {
            header {
                padding: 18px 5%;
            }

            .container {
                margin: 25px auto;
                padding: 0 14px;
            }

            .panel {
                padding: 18px;
            }

            .item {
                flex-direction: column;
                gap: 8px;
            }

            .harga-item {
                text-align: right;
            }

            .total {
                font-size: 17px;
            }
        }
    </style>
</head>

<body>

<header>
    <a href="index.php">ELSclothyle</a>
</header>

<div class="container">

    <div class="judul">
        <h2>Checkout</h2>
        <p>Periksa informasi pengiriman dan pesanan sebelum melanjutkan.</p>
    </div>

    <?php if ($pesanError !== ""): ?>
        <div class="error">
            <?= htmlspecialchars($pesanError, ENT_QUOTES, "UTF-8") ?>
        </div>
    <?php endif; ?>

    <?php if (empty($dataKeranjang["items"])): ?>

        <div class="panel kosong">
            <h3>Keranjang belanja kosong</h3>
            <p>Silakan pilih produk terlebih dahulu.</p>
            <a href="index.php" class="tombol">Mulai Belanja</a>
        </div>

    <?php else: ?>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8") ?>"
            >

            <div class="panel">

                <h2>Informasi Pengiriman</h2>

                <label>Nama Pelanggan</label>
                <input
                    type="text"
                    value="<?= htmlspecialchars($pelanggan["nama"], ENT_QUOTES, "UTF-8") ?>"
                    disabled
                >

                <label>Email</label>
                <input
                    type="email"
                    value="<?= htmlspecialchars($pelanggan["email"], ENT_QUOTES, "UTF-8") ?>"
                    disabled
                >

                <label>Nomor HP</label>
                <input
                    type="tel"
                    name="no_hp"
                    value="<?= htmlspecialchars($_POST["no_hp"] ?? $pelanggan["no_hp"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                    placeholder="Masukkan nomor HP"
                    maxlength="20"
                    required
                >

                <label>Alamat Pengiriman</label>
                <textarea
                    name="alamat"
                    maxlength="1000"
                    placeholder="Masukkan alamat lengkap"
                    required
                ><?= htmlspecialchars($_POST["alamat"] ?? $pelanggan["alamat"] ?? "", ENT_QUOTES, "UTF-8") ?></textarea>

                <label>Catatan (Opsional)</label>
                <textarea
                    name="catatan"
                    maxlength="1000"
                    placeholder="Catatan tambahan untuk pesanan"
                ><?= htmlspecialchars($_POST["catatan"] ?? "", ENT_QUOTES, "UTF-8") ?></textarea>

            </div>

            <div class="panel">

                <h2>Metode Pembayaran</h2>

                <label>Pilih metode pembayaran</label>

                <select name="metode_pembayaran" required>
                    <option value="">-- Pilih Pembayaran --</option>

                    <option value="QRIS"
                        <?= (($_POST["metode_pembayaran"] ?? "") === "QRIS") ? "selected" : "" ?>>
                        QRIS
                    </option>

                    <option value="Transfer Bank"
                        <?= (($_POST["metode_pembayaran"] ?? "") === "Transfer Bank") ? "selected" : "" ?>>
                        Transfer Bank
                    </option>
                </select>

                <p class="info-pembayaran">
                    Setelah pesanan dibuat, kamu akan diarahkan ke halaman pembayaran
                    untuk melihat instruksi pembayaran dan mengunggah bukti pembayaran.
                </p>

            </div>

            <div class="panel">

                <h2>Ringkasan Pesanan</h2>

                <?php foreach ($dataKeranjang["items"] as $item): ?>

                    <div class="item">

                        <div>
                            <strong>
                                <?= htmlspecialchars($item["nama_produk"], ENT_QUOTES, "UTF-8") ?>
                            </strong>

                            <div class="detail-item">
                                Ukuran: <?= htmlspecialchars($item["ukuran"], ENT_QUOTES, "UTF-8") ?>
                                <br>
                                Warna: <?= htmlspecialchars($item["warna"], ENT_QUOTES, "UTF-8") ?>
                                <br>
                                Jumlah: <?= (int) $item["jumlah"] ?>
                            </div>
                        </div>

                        <div class="harga-item">
                            Rp<?= number_format($item["subtotal"], 0, ",", ".") ?>
                        </div>

                    </div>

                <?php endforeach; ?>

                <div class="total">
                    <span>Total Pembayaran</span>

                    <span>
                        Rp<?= number_format($dataKeranjang["total"], 0, ",", ".") ?>
                    </span>
                </div>

                <button type="submit" class="tombol">
                    Buat Pesanan
                </button>

                <a href="keranjang.php" class="kembali">
                    ← Kembali ke Keranjang
                </a>

            </div>

        </form>

    <?php endif; ?>

</div>

</body>
</html>