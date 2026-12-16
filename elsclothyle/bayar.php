<?php
session_start();
require_once "config.php";

// Pastikan pelanggan sudah login
if (!isset($_SESSION["pelanggan_id"])) {
    $_SESSION["redirect_after_login"] = "index.php";
    header("Location: login_pelanggan.php");
    exit;
}

$pelangganId = (int) $_SESSION["pelanggan_id"];
$pesananId = isset($_GET["id"]) ? (int) $_GET["id"] : 0;

if ($pesananId <= 0) {
    header("Location: index.php");
    exit;
}

// CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$pesanError = "";

// Proses simulasi pembayaran
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $token)) {
        $pesanError = "Permintaan tidak valid. Silakan muat ulang halaman.";

    } else {

        $conn->begin_transaction();

        try {
            // Kunci pesanan selama proses pembayaran
            $stmt = $conn->prepare("
                SELECT id, status
                FROM pesanan
                WHERE id = ? AND pelanggan_id = ?
                FOR UPDATE
            ");

            $stmt->bind_param("ii", $pesananId, $pelangganId);
            $stmt->execute();

            $dataPesanan = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$dataPesanan) {
                throw new Exception("Pesanan tidak ditemukan.");
            }

            if ($dataPesanan["status"] !== "Menunggu Pembayaran") {
                throw new Exception("Pesanan ini tidak dapat dibayar kembali.");
            }

            $stmt = $conn->prepare("
                UPDATE pesanan
                SET status = 'Sudah Dibayar'
                WHERE id = ?
                AND pelanggan_id = ?
                AND status = 'Menunggu Pembayaran'
            ");

            $stmt->bind_param("ii", $pesananId, $pelangganId);
            $stmt->execute();

            if ($stmt->affected_rows !== 1) {
                $stmt->close();
                throw new Exception("Pembayaran gagal diproses.");
            }

            $stmt->close();

            $conn->commit();

            header("Location: bayar.php?id=" . $pesananId . "&sukses=1");
            exit;

        } catch (Throwable $e) {

            $conn->rollback();

            error_log("Payment error: " . $e->getMessage());

            $pesanError = $e instanceof Exception
                ? $e->getMessage()
                : "Terjadi kesalahan saat memproses pembayaran.";
        }
    }
}

// Ambil data pesanan milik pelanggan
$stmt = $conn->prepare("
    SELECT
        id,
        total_harga,
        metode_pembayaran,
        status,
        dibuat_pada
    FROM pesanan
    WHERE id = ? AND pelanggan_id = ?
    LIMIT 1
");

$stmt->bind_param("ii", $pesananId, $pelangganId);
$stmt->execute();

$pesanan = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pesanan) {
    die("Pesanan tidak ditemukan.");
}

// Status pembayaran
$berhasil = isset($_GET["sukses"])
    && $_GET["sukses"] === "1"
    && $pesanan["status"] === "Sudah Dibayar";

$metode = $pesanan["metode_pembayaran"];

$namaMetode = [
    "QRIS" => "QRIS",
    "GoPay" => "GoPay",
    "Transfer Bank" => "Transfer Bank"
];

if (!isset($namaMetode[$metode])) {
    $metode = "QRIS";
}

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Pembayaran - Elsclothyle</title>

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
            --success-bg: #E5F1E7;
            --success: #276B3B;
            --danger-bg: #FCE8E5;
            --danger: #A33D32;
            --warning-bg: #F8EFD9;
            --warning: #856323;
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
                --success-bg: #25392A;
                --success: #A6D5AE;
                --danger-bg: #492B29;
                --danger: #F0A49B;
                --warning-bg: #443A27;
                --warning: #E5C783;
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
            max-width: 600px;
            margin: 45px auto;
            padding: 20px;
        }

        .card {
            background: var(--surface);
            padding: 30px;
            border: 1px solid var(--border);
            border-radius: 12px;
        }

        h1 {
            text-align: center;
            margin-top: 0;
            font-size: 25px;
        }

        .subtitle {
            text-align: center;
            color: var(--muted);
            line-height: 1.6;
            font-size: 14px;
        }

        .info {
            background: var(--soft);
            padding: 18px;
            border-radius: 9px;
            margin: 20px 0;
        }

        .info p {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            margin: 12px 0;
            font-size: 14px;
        }

        .info p:last-child {
            margin-bottom: 0;
        }

        .info span {
            color: var(--muted);
        }

        .info strong {
            text-align: right;
        }

        .total {
            font-size: 18px !important;
            font-weight: bold;
            padding-top: 12px;
            border-top: 1px solid var(--border);
        }

        .total strong {
            color: var(--primary);
        }

        .payment-box {
            text-align: center;
            padding: 25px 15px;
            border: 1px solid var(--border);
            border-radius: 10px;
            margin: 20px 0;
        }

        .payment-box h2 {
            color: var(--primary);
            margin-top: 0;
        }

        .payment-icon {
            font-size: 48px;
            font-weight: bold;
            margin: 18px 0;
        }

        .simulation {
            color: var(--muted);
            font-size: 13px;
            line-height: 1.7;
        }

        .btn {
            display: block;
            width: 100%;
            padding: 14px;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 7px;
            text-decoration: none;
            text-align: center;
            font-size: 15px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 15px;
        }

        .btn:hover {
            background: var(--primary-hover);
        }

        .success,
        .warning,
        .error {
            padding: 14px;
            border-radius: 8px;
            font-size: 14px;
            line-height: 1.6;
            margin: 20px 0;
        }

        .success {
            background: var(--success-bg);
            color: var(--success);
            text-align: center;
        }

        .warning {
            background: var(--warning-bg);
            color: var(--warning);
        }

        .error {
            background: var(--danger-bg);
            color: var(--danger);
        }

        @media (max-width: 600px) {
            header {
                padding: 18px 5%;
            }

            .container {
                margin: 25px auto;
                padding: 12px;
            }

            .card {
                padding: 20px;
            }

            .info {
                padding: 14px;
            }
        }
    </style>
</head>

<body>

<header>
    <a href="index.php">ELSclothyle</a>
</header>

<div class="container">

    <div class="card">

        <?php if ($pesanError !== ""): ?>
            <div class="error">
                <?= htmlspecialchars($pesanError) ?>
            </div>
        <?php endif; ?>

        <?php if ($berhasil): ?>

            <h1>Pembayaran Berhasil!</h1>

            <div class="success">
                Pesanan kamu sudah berhasil dibayar melalui simulasi.
            </div>

            <div class="info">

                <p>
                    <span>Nomor Pesanan</span>
                    <strong>#<?= (int) $pesanan["id"] ?></strong>
                </p>

                <p>
                    <span>Metode Pembayaran</span>
                    <strong><?= htmlspecialchars($metode) ?></strong>
                </p>

                <p>
                    <span>Total Pembayaran</span>
                    <strong>
                        Rp<?= number_format($pesanan["total_harga"], 0, ",", ".") ?>
                    </strong>
                </p>

                <p>
                    <span>Status</span>
                    <strong>Sudah Dibayar</strong>
                </p>

            </div>

            <a href="index.php" class="btn">
                Kembali ke Beranda
            </a>

        <?php elseif ($pesanan["status"] === "Menunggu Pembayaran"): ?>

            <h1>Pembayaran Pesanan</h1>

            <p class="subtitle">
                Selesaikan pembayaran pesanan Elsclothyle kamu.
            </p>

            <div class="info">

                <p>
                    <span>Nomor Pesanan</span>
                    <strong>#<?= (int) $pesanan["id"] ?></strong>
                </p>

                <p>
                    <span>Metode Pembayaran</span>
                    <strong><?= htmlspecialchars($metode) ?></strong>
                </p>

                <p class="total">
                    <span>Total</span>
                    <strong>
                        Rp<?= number_format($pesanan["total_harga"], 0, ",", ".") ?>
                    </strong>
                </p>

            </div>

            <div class="payment-box">

                <h2><?= htmlspecialchars($metode) ?></h2>

                <?php if ($metode === "QRIS"): ?>

                    <p>Simulasi pembayaran menggunakan QRIS.</p>
                    <div class="payment-icon">▦</div>

                <?php elseif ($metode === "GoPay"): ?>

                    <p>Simulasi pembayaran menggunakan GoPay.</p>
                    <div class="payment-icon">GoPay</div>

                <?php else: ?>

                    <p>Simulasi pembayaran melalui Transfer Bank.</p>

                    <div class="payment-icon" style="font-size:25px;">
                        1234567890
                    </div>

                    <p>Nomor rekening simulasi, bukan rekening asli.</p>

                <?php endif; ?>

                <p class="simulation">
                    Informasi pembayaran ini hanya untuk demonstrasi proyek.
                    Tidak ada transaksi uang sungguhan.
                </p>

            </div>

            <div class="warning">
                Ini adalah halaman simulasi. Tekan tombol di bawah untuk
                mengubah status pesanan menjadi Sudah Dibayar.
            </div>

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
                >

                <button
                    type="submit"
                    class="btn"
                    onclick="return confirm('Konfirmasi simulasi pembayaran berhasil?')"
                >
                    Simulasi Pembayaran Berhasil
                </button>

            </form>

        <?php else: ?>

            <h1>Status Pesanan</h1>

            <div class="info">

                <p>
                    <span>Nomor Pesanan</span>
                    <strong>#<?= (int) $pesanan["id"] ?></strong>
                </p>

                <p>
                    <span>Status</span>
                    <strong><?= htmlspecialchars($pesanan["status"]) ?></strong>
                </p>

            </div>

            <p class="simulation">
                Pesanan ini tidak sedang menunggu pembayaran.
            </p>

            <a href="index.php" class="btn">
                Kembali ke Beranda
            </a>

        <?php endif; ?>

    </div>

</div>

</body>
</html>
