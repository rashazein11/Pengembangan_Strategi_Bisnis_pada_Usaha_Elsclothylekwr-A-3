<?php
session_start();
require_once "config.php";

// Validasi ID pesanan
$pesananId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$pesananId || $pesananId <= 0) {
    header("Location: index.php");
    exit;
}

// Login pelanggan wajib
if (!isset($_SESSION["pelanggan_id"])) {
    $_SESSION["redirect_after_login"] = "bayar.php?id=" . $pesananId;
    header("Location: login_pelanggan.php");
    exit;
}

$pelangganId = (int) $_SESSION["pelanggan_id"];
$pesanError = "";
$pesanSukses = "";

// CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Ambil pesanan milik pelanggan
$stmt = $conn->prepare("
    SELECT id, total_harga, metode_pembayaran, status,
           status_pembayaran, dibuat_pada
    FROM pesanan
    WHERE id = ? AND pelanggan_id = ?
    LIMIT 1
");

$stmt->bind_param("ii", $pesananId, $pelangganId);
$stmt->execute();
$pesanan = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pesanan) {
    header("Location: pesanan_saya.php");
    exit;
}

// Validasi metode pembayaran
$metode = $pesanan["metode_pembayaran"];
$metodeDiizinkan = ["QRIS", "Transfer Bank"];

if (!in_array($metode, $metodeDiizinkan, true)) {
    die("Metode pembayaran pesanan tidak valid.");
}

// Ambil informasi pembayaran aktif
$stmt = $conn->prepare("
    SELECT jenis, nama_bank, nama_pemilik,
           nomor_rekening, gambar_qris
    FROM metode_pembayaran
    WHERE jenis = ? AND aktif = 1
    LIMIT 1
");

$stmt->bind_param("s", $metode);
$stmt->execute();
$informasiPembayaran = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Cari lokasi gambar QRIS
$pathQRIS = "";
$lokasiQRIS = "";

if (
    $metode === "QRIS" &&
    $informasiPembayaran &&
    !empty($informasiPembayaran["gambar_qris"])
) {
    $namaQRIS = basename(
        str_replace("\\", "/", $informasiPembayaran["gambar_qris"])
    );

    $pathTersimpan = trim(
        str_replace("\\", "/", $informasiPembayaran["gambar_qris"]),
        "/"
    );

    $kandidatQRIS = [
        $pathTersimpan,
        "uploads/qris/" . $namaQRIS,
        "uploads/bukti_pembayaran/" . $namaQRIS
    ];

    foreach ($kandidatQRIS as $kandidat) {
        $lokasi = __DIR__ . "/" . $kandidat;

        if (is_file($lokasi)) {
            $pathQRIS = $kandidat;
            $lokasiQRIS = $lokasi;
            break;
        }
    }
}

// Periksa kelengkapan informasi pembayaran
$metodeSiapDigunakan = false;

if ($informasiPembayaran) {
    if ($metode === "QRIS" && $pathQRIS !== "") {
        $metodeSiapDigunakan = true;
    }

    if (
        $metode === "Transfer Bank" &&
        !empty($informasiPembayaran["nama_bank"]) &&
        !empty($informasiPembayaran["nama_pemilik"]) &&
        !empty($informasiPembayaran["nomor_rekening"])
    ) {
        $metodeSiapDigunakan = true;
    }
}

// Ambil bukti pembayaran terbaru
function ambilBuktiTerbaru($conn, $pesananId) {
    $stmt = $conn->prepare("
        SELECT id, nama_file, status_verifikasi,
               catatan_admin, diunggah_pada, diverifikasi_pada
        FROM bukti_pembayaran
        WHERE pesanan_id = ?
        ORDER BY id DESC
        LIMIT 1
    ");

    $stmt->bind_param("i", $pesananId);
    $stmt->execute();
    $bukti = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $bukti;
}

$bukti = ambilBuktiTerbaru($conn, $pesananId);

// Proses unggah bukti pembayaran
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $token)) {
        $pesanError = "Permintaan tidak valid. Silakan muat ulang halaman.";

    } elseif (
        !in_array(
            $pesanan["status_pembayaran"],
            ["Menunggu Pembayaran", "Pembayaran Ditolak"],
            true
        )
    ) {
        $pesanError = "Pesanan belum dapat menerima bukti pembayaran baru.";

    } elseif (
        $bukti &&
        $bukti["status_verifikasi"] === "Menunggu Verifikasi"
    ) {
        $pesanError = "Bukti pembayaran sedang menunggu verifikasi.";

    } elseif (!$metodeSiapDigunakan) {
        $pesanError = "Informasi pembayaran belum lengkap.";

    } elseif (
        !isset($_FILES["bukti_pembayaran"]) ||
        $_FILES["bukti_pembayaran"]["error"] !== UPLOAD_ERR_OK
    ) {
        $pesanError = "Silakan pilih gambar bukti pembayaran.";

    } else {

        $file = $_FILES["bukti_pembayaran"];
        $maksimalUkuran = 5 * 1024 * 1024;

        if ($file["size"] <= 0 || $file["size"] > $maksimalUkuran) {
            $pesanError = "Ukuran gambar maksimal 5 MB.";

        } elseif (!is_uploaded_file($file["tmp_name"])) {
            $pesanError = "File yang diunggah tidak valid.";

        } else {

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file["tmp_name"]);

            $formatDiizinkan = [
                "image/jpeg" => "jpg",
                "image/png" => "png",
                "image/webp" => "webp"
            ];

            if (!isset($formatDiizinkan[$mime])) {
                $pesanError = "Format gambar harus JPG, PNG, atau WEBP.";

            } elseif (@getimagesize($file["tmp_name"]) === false) {
                $pesanError = "File yang diunggah bukan gambar valid.";

            } else {

                $folderUpload = __DIR__ . "/uploads/bukti_pembayaran/";

                if (
                    !is_dir($folderUpload) &&
                    !mkdir($folderUpload, 0755, true)
                ) {
                    $pesanError = "Folder penyimpanan gagal dibuat.";

                } else {

                    $namaFile = bin2hex(random_bytes(20))
                        . "." . $formatDiizinkan[$mime];

                    $lokasiFile = $folderUpload . $namaFile;
                    $pathDatabase = "uploads/bukti_pembayaran/" . $namaFile;

                    if (!move_uploaded_file($file["tmp_name"], $lokasiFile)) {
                        $pesanError = "Gagal menyimpan gambar.";

                    } else {

                        $conn->begin_transaction();

                        try {

                            $stmt = $conn->prepare("
                                SELECT status_pembayaran
                                FROM pesanan
                                WHERE id = ? AND pelanggan_id = ?
                                FOR UPDATE
                            ");

                            $stmt->bind_param("ii", $pesananId, $pelangganId);
                            $stmt->execute();
                            $pesananTerkunci = $stmt->get_result()->fetch_assoc();
                            $stmt->close();

                            if (
                                !$pesananTerkunci ||
                                !in_array(
                                    $pesananTerkunci["status_pembayaran"],
                                    ["Menunggu Pembayaran", "Pembayaran Ditolak"],
                                    true
                                )
                            ) {
                                throw new Exception(
                                    "Status pembayaran sudah berubah. Muat ulang halaman."
                                );
                            }

                            $stmt = $conn->prepare("
                                SELECT status_verifikasi
                                FROM bukti_pembayaran
                                WHERE pesanan_id = ?
                                ORDER BY id DESC
                                LIMIT 1
                                FOR UPDATE
                            ");

                            $stmt->bind_param("i", $pesananId);
                            $stmt->execute();
                            $buktiTerkunci = $stmt->get_result()->fetch_assoc();
                            $stmt->close();

                            if (
                                $buktiTerkunci &&
                                $buktiTerkunci["status_verifikasi"] === "Menunggu Verifikasi"
                            ) {
                                throw new Exception(
                                    "Bukti pembayaran sedang menunggu verifikasi."
                                );
                            }

                            $statusVerifikasi = "Menunggu Verifikasi";

                            $stmt = $conn->prepare("
                                INSERT INTO bukti_pembayaran
                                (pesanan_id, nama_file, status_verifikasi)
                                VALUES (?, ?, ?)
                            ");

                            $stmt->bind_param(
                                "iss",
                                $pesananId,
                                $pathDatabase,
                                $statusVerifikasi
                            );

                            if (!$stmt->execute()) {
                                throw new Exception("Gagal menyimpan bukti pembayaran.");
                            }

                            $stmt->close();

                            $stmt = $conn->prepare("
                                UPDATE pesanan
                                SET status_pembayaran = ?
                                WHERE id = ? AND pelanggan_id = ?
                            ");

                            $stmt->bind_param(
                                "sii",
                                $statusVerifikasi,
                                $pesananId,
                                $pelangganId
                            );

                            if (!$stmt->execute()) {
                                throw new Exception("Gagal memperbarui status pembayaran.");
                            }

                            $stmt->close();

                            $conn->commit();

                            header(
                                "Location: bayar.php?id=" .
                                $pesananId .
                                "&unggah=berhasil"
                            );
                            exit;

                        } catch (Throwable $e) {

                            $conn->rollback();

                            if (file_exists($lokasiFile)) {
                                unlink($lokasiFile);
                            }

                            error_log("Upload pembayaran: " . $e->getMessage());
                            $pesanError = $e->getMessage();
                        }
                    }
                }
            }
        }
    }
}

// Muat ulang data pesanan
$stmt = $conn->prepare("
    SELECT id, total_harga, metode_pembayaran,
           status, status_pembayaran, dibuat_pada
    FROM pesanan
    WHERE id = ? AND pelanggan_id = ?
    LIMIT 1
");

$stmt->bind_param("ii", $pesananId, $pelangganId);
$stmt->execute();
$pesanan = $stmt->get_result()->fetch_assoc();
$stmt->close();

$bukti = ambilBuktiTerbaru($conn, $pesananId);

if (isset($_GET["unggah"]) && $_GET["unggah"] === "berhasil") {
    $pesanSukses = "Bukti pembayaran berhasil diunggah. Silakan tunggu verifikasi admin.";
}

$metode = $pesanan["metode_pembayaran"];
$statusPembayaran = $pesanan["status_pembayaran"];

$bolehUnggah = in_array(
    $statusPembayaran,
    ["Menunggu Pembayaran", "Pembayaran Ditolak"],
    true
);

function tanggalIndonesia($tanggal) {
    return date("d-m-Y H:i", strtotime($tanggal));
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

        h2 {
            font-size: 19px;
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
            padding: 22px;
            border: 1px solid var(--border);
            border-radius: 10px;
            margin: 20px 0;
        }

        .payment-box h2 {
            color: var(--primary);
            text-align: center;
            margin-top: 0;
        }

        .qris-link {
            display: block;
            width: fit-content;
            max-width: 100%;
            margin: 20px auto;
            cursor: zoom-in;
        }

        .qris-image {
            display: block;
            width: 100%;
            max-width: 280px;
            margin: 0 auto;
            border-radius: 8px;
        }

        .rekening {
            background: var(--soft);
            padding: 15px;
            border-radius: 8px;
            margin-top: 15px;
            line-height: 1.8;
        }

        .rekening strong {
            display: block;
            font-size: 18px;
            overflow-wrap: anywhere;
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

        .success, .warning, .error {
            padding: 14px;
            border-radius: 8px;
            font-size: 14px;
            line-height: 1.6;
            margin: 20px 0;
        }

        .success {
            background: var(--success-bg);
            color: var(--success);
        }

        .warning {
            background: var(--warning-bg);
            color: var(--warning);
        }

        .error {
            background: var(--danger-bg);
            color: var(--danger);
        }

        .upload-box {
            margin-top: 20px;
        }

        .upload-box label {
            display: block;
            font-weight: bold;
            margin: 15px 0 8px;
            font-size: 14px;
        }

        .upload-box input[type="file"] {
            width: 100%;
            padding: 12px;
            border: 1px solid var(--border);
            border-radius: 7px;
            background: var(--surface);
            color: var(--text);
        }

        .bukti-info {
            background: var(--soft);
            padding: 15px;
            border-radius: 8px;
            margin: 20px 0;
            font-size: 14px;
            line-height: 1.7;
        }

        .status {
            font-weight: bold;
            color: var(--primary);
        }

        .status-ditolak {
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

        <h1>Pembayaran Pesanan</h1>

        <p class="subtitle">
            Selesaikan pembayaran pesanan Elsclothyle dan unggah bukti pembayaran.
        </p>

        <?php if ($pesanError !== ""): ?>
            <div class="error">
                <?= htmlspecialchars($pesanError, ENT_QUOTES, "UTF-8") ?>
            </div>
        <?php endif; ?>

        <?php if ($pesanSukses !== ""): ?>
            <div class="success">
                <?= htmlspecialchars($pesanSukses, ENT_QUOTES, "UTF-8") ?>
            </div>
        <?php endif; ?>

        <div class="info">
            <p>
                <span>Nomor Pesanan</span>
                <strong>#<?= (int)$pesanan["id"] ?></strong>
            </p>

            <p>
                <span>Metode Pembayaran</span>
                <strong><?= htmlspecialchars($metode, ENT_QUOTES, "UTF-8") ?></strong>
            </p>

            <p>
                <span>Tanggal Pesanan</span>
                <strong><?= htmlspecialchars(tanggalIndonesia($pesanan["dibuat_pada"])) ?></strong>
            </p>

            <p class="total">
                <span>Total Pembayaran</span>
                <strong>
                    Rp<?= number_format($pesanan["total_harga"], 0, ",", ".") ?>
                </strong>
            </p>

            <p>
                <span>Status Pembayaran</span>
                <strong class="status">
                    <?= htmlspecialchars($statusPembayaran, ENT_QUOTES, "UTF-8") ?>
                </strong>
            </p>
        </div>

        <?php if ($statusPembayaran === "Sudah Dibayar"): ?>

            <div class="success">
                Pembayaran pesanan ini sudah diverifikasi oleh admin.
            </div>

        <?php else: ?>

            <div class="payment-box">
                <h2><?= htmlspecialchars($metode, ENT_QUOTES, "UTF-8") ?></h2>

                <?php if (!$informasiPembayaran): ?>

                    <div class="warning">
                        Informasi metode pembayaran belum tersedia atau sedang tidak aktif.
                        Silakan hubungi admin toko.
                    </div>

                <?php elseif ($metode === "QRIS"): ?>

                    <?php if ($pathQRIS !== ""): ?>

                        <p class="simulation">
                            Scan kode QRIS berikut menggunakan aplikasi pembayaran.
                        </p>

                        <a
                            href="<?= htmlspecialchars($pathQRIS, ENT_QUOTES, "UTF-8") ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="qris-link"
                        >
                            <img
                                src="<?= htmlspecialchars($pathQRIS, ENT_QUOTES, "UTF-8") ?>"
                                alt="Kode QRIS Elsclothyle"
                                class="qris-image"
                            >
                        </a>

                        <p class="simulation" style="text-align:center;">
                            Klik gambar QRIS untuk membuka ukuran penuh.
                        </p>

                    <?php else: ?>

                        <div class="warning">
                            Gambar QRIS tidak ditemukan. Periksa file dan lokasi penyimpanannya.
                        </div>

                    <?php endif; ?>

                <?php elseif ($metode === "Transfer Bank"): ?>

                    <?php if (
                        !empty($informasiPembayaran["nama_bank"]) &&
                        !empty($informasiPembayaran["nama_pemilik"]) &&
                        !empty($informasiPembayaran["nomor_rekening"])
                    ): ?>

                        <p class="simulation">
                            Silakan transfer sesuai total pembayaran ke rekening berikut.
                        </p>

                        <div class="rekening">
                            Nama Bank
                            <strong>
                                <?= htmlspecialchars($informasiPembayaran["nama_bank"], ENT_QUOTES, "UTF-8") ?>
                            </strong>

                            Nama Pemilik
                            <strong>
                                <?= htmlspecialchars($informasiPembayaran["nama_pemilik"], ENT_QUOTES, "UTF-8") ?>
                            </strong>

                            Nomor Rekening
                            <strong>
                                <?= htmlspecialchars($informasiPembayaran["nomor_rekening"], ENT_QUOTES, "UTF-8") ?>
                            </strong>
                        </div>

                    <?php else: ?>

                        <div class="warning">
                            Informasi rekening belum lengkap. Silakan hubungi admin toko.
                        </div>

                    <?php endif; ?>

                <?php endif; ?>
            </div>

            <?php if ($bukti): ?>

                <div class="bukti-info">
                    <strong>Bukti Pembayaran Terakhir</strong>

                    <p>
                        Status:
                        <span class="status">
                            <?= htmlspecialchars($bukti["status_verifikasi"], ENT_QUOTES, "UTF-8") ?>
                        </span>
                    </p>

                    <p>
                        Diunggah:
                        <?= htmlspecialchars(tanggalIndonesia($bukti["diunggah_pada"])) ?>
                    </p>

                    <?php if ($bukti["status_verifikasi"] === "Ditolak"): ?>

                        <p class="status-ditolak">
                            Bukti pembayaran ditolak.
                        </p>

                        <?php if (!empty($bukti["catatan_admin"])): ?>
                            <p>
                                Catatan admin:
                                <?= nl2br(htmlspecialchars($bukti["catatan_admin"], ENT_QUOTES, "UTF-8")) ?>
                            </p>
                        <?php endif; ?>

                    <?php elseif ($bukti["status_verifikasi"] === "Menunggu Verifikasi"): ?>

                        <p>
                            Bukti pembayaran sedang diperiksa oleh admin.
                            Silakan tunggu hasil verifikasi.
                        </p>

                    <?php endif; ?>
                </div>

            <?php endif; ?>

            <?php if ($bolehUnggah): ?>

                <?php if ($metodeSiapDigunakan): ?>

                    <div class="upload-box">
                        <h2>Unggah Bukti Pembayaran</h2>

                        <p class="simulation">
                            Unggah foto atau screenshot bukti pembayaran.
                            Format JPG, PNG, atau WEBP dengan ukuran maksimal 5 MB.
                        </p>

                        <form method="POST" enctype="multipart/form-data">
                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8") ?>"
                            >

                            <label for="bukti_pembayaran">
                                Pilih gambar bukti pembayaran
                            </label>

                            <input
                                type="file"
                                id="bukti_pembayaran"
                                name="bukti_pembayaran"
                                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                required
                            >

                            <button type="submit" class="btn">
                                Unggah Bukti Pembayaran
                            </button>
                        </form>
                    </div>

                <?php else: ?>

                    <div class="warning">
                        Bukti pembayaran belum dapat diunggah karena informasi pembayaran belum lengkap.
                    </div>

                <?php endif; ?>

            <?php else: ?>

                <div class="warning">
                    Bukti pembayaran sudah dikirim dan sedang menunggu verifikasi admin.
                    Kamu belum dapat mengunggah bukti baru.
                </div>

            <?php endif; ?>

        <?php endif; ?>

        <a href="pesanan_saya.php" class="btn">
            Lihat Pesanan Saya
        </a>

    </div>
</div>

</body>
</html>
