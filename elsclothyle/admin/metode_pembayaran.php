<?php
require_once "auth.php";
require_once "../config.php";

$pesan = "";
$jenisPesan = "";

$folderQRIS = "../uploads/qris/";

if (!is_dir($folderQRIS)) {
    mkdir($folderQRIS, 0755, true);
}

// CSRF token
if (empty($_SESSION["csrf_pembayaran"])) {
    $_SESSION["csrf_pembayaran"] = bin2hex(random_bytes(32));
}

// Ambil data metode pembayaran
function ambilMetode($conn, $jenis) {
    $stmt = $conn->prepare("
        SELECT *
        FROM metode_pembayaran
        WHERE jenis = ?
        LIMIT 1
    ");

    $stmt->bind_param("s", $jenis);
    $stmt->execute();

    $data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $data ?: [];
}

$qris = ambilMetode($conn, "QRIS");
$bank = ambilMetode($conn, "Transfer Bank");

// Proses penyimpanan
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_pembayaran"], $token)) {
        $pesan = "Permintaan tidak valid. Silakan muat ulang halaman.";
        $jenisPesan = "error";

    } else {

        $namaBank = trim($_POST["nama_bank"] ?? "");
        $namaPemilik = trim($_POST["nama_pemilik"] ?? "");
        $nomorRekening = trim($_POST["nomor_rekening"] ?? "");

        $qrisAktif = isset($_POST["qris_aktif"]) ? 1 : 0;
        $bankAktif = isset($_POST["bank_aktif"]) ? 1 : 0;

        $gambarBaru = null;
        $gambarLama = $qris["gambar_qris"] ?? null;

        try {

            // Validasi data transfer bank
            if (
                $bankAktif === 1 &&
                (
                    $namaBank === "" ||
                    $namaPemilik === "" ||
                    $nomorRekening === ""
                )
            ) {
                throw new Exception(
                    "Lengkapi informasi rekening sebelum mengaktifkan Transfer Bank."
                );
            }

            if (
                strlen($namaBank) > 100 ||
                strlen($namaPemilik) > 100 ||
                strlen($nomorRekening) > 50
            ) {
                throw new Exception("Informasi rekening terlalu panjang.");
            }

            // Proses upload gambar QRIS
            if (
                isset($_FILES["gambar_qris"]) &&
                $_FILES["gambar_qris"]["error"] !== UPLOAD_ERR_NO_FILE
            ) {

                if ($_FILES["gambar_qris"]["error"] !== UPLOAD_ERR_OK) {
                    throw new Exception("Gagal mengunggah gambar QRIS.");
                }

                if ($_FILES["gambar_qris"]["size"] > 5 * 1024 * 1024) {
                    throw new Exception("Ukuran gambar maksimal 5 MB.");
                }

                $tmpFile = $_FILES["gambar_qris"]["tmp_name"];

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($tmpFile);

                $ekstensi = [
                    "image/jpeg" => "jpg",
                    "image/png" => "png",
                    "image/webp" => "webp"
                ];

                if (!isset($ekstensi[$mime]) || !getimagesize($tmpFile)) {
                    throw new Exception(
                        "Format gambar harus JPG, PNG, atau WEBP."
                    );
                }

                $gambarBaru = bin2hex(random_bytes(16))
                    . "." . $ekstensi[$mime];

                if (!move_uploaded_file(
                    $tmpFile,
                    $folderQRIS . $gambarBaru
                )) {
                    throw new Exception("Gagal menyimpan gambar QRIS.");
                }
            }

            // QRIS tidak boleh aktif tanpa gambar
            $gambarFinal = $gambarBaru ?? $gambarLama;

            if ($qrisAktif === 1 && empty($gambarFinal)) {
                throw new Exception(
                    "Unggah gambar QRIS sebelum mengaktifkan metode QRIS."
                );
            }

            $conn->begin_transaction();

            // Simpan QRIS
            if (!empty($qris)) {

                $stmt = $conn->prepare("
                    UPDATE metode_pembayaran
                    SET gambar_qris = ?, aktif = ?
                    WHERE id = ?
                ");

                $idQris = (int) $qris["id"];

                $stmt->bind_param(
                    "sii",
                    $gambarFinal,
                    $qrisAktif,
                    $idQris
                );

            } else {

                $jenis = "QRIS";

                $stmt = $conn->prepare("
                    INSERT INTO metode_pembayaran
                    (jenis, gambar_qris, aktif)
                    VALUES (?, ?, ?)
                ");

                $stmt->bind_param(
                    "ssi",
                    $jenis,
                    $gambarFinal,
                    $qrisAktif
                );
            }

            if (!$stmt->execute()) {
                throw new Exception("Gagal menyimpan pengaturan QRIS.");
            }

            $stmt->close();

            // Simpan Transfer Bank
            if (!empty($bank)) {

                $stmt = $conn->prepare("
                    UPDATE metode_pembayaran
                    SET nama_bank = ?,
                        nama_pemilik = ?,
                        nomor_rekening = ?,
                        aktif = ?
                    WHERE id = ?
                ");

                $idBank = (int) $bank["id"];

                $stmt->bind_param(
                    "sssii",
                    $namaBank,
                    $namaPemilik,
                    $nomorRekening,
                    $bankAktif,
                    $idBank
                );

            } else {

                $jenis = "Transfer Bank";

                $stmt = $conn->prepare("
                    INSERT INTO metode_pembayaran
                    (jenis, nama_bank, nama_pemilik, nomor_rekening, aktif)
                    VALUES (?, ?, ?, ?, ?)
                ");

                $stmt->bind_param(
                    "ssssi",
                    $jenis,
                    $namaBank,
                    $namaPemilik,
                    $nomorRekening,
                    $bankAktif
                );
            }

            if (!$stmt->execute()) {
                throw new Exception("Gagal menyimpan pengaturan bank.");
            }

            $stmt->close();

            $conn->commit();

            // Hapus gambar lama setelah data baru tersimpan
            if (
                $gambarBaru !== null &&
                !empty($gambarLama) &&
                $gambarLama !== $gambarBaru
            ) {
                $fileLama = $folderQRIS . basename($gambarLama);

                if (is_file($fileLama)) {
                    unlink($fileLama);
                }
            }

            header("Location: metode_pembayaran.php?berhasil=1");
            exit;

        } catch (Throwable $e) {

            if ($conn->errno || $conn->connect_errno === 0) {
                try {
                    $conn->rollback();
                } catch (Throwable $ignored) {
                }
            }

            if ($gambarBaru !== null) {
                $fileBaru = $folderQRIS . $gambarBaru;

                if (is_file($fileBaru)) {
                    unlink($fileBaru);
                }
            }

            error_log("Pengaturan pembayaran: " . $e->getMessage());

            $pesan = $e->getMessage();
            $jenisPesan = "error";
        }
    }
}

// Pesan berhasil
if (isset($_GET["berhasil"])) {
    $pesan = "Pengaturan metode pembayaran berhasil disimpan.";
    $jenisPesan = "success";
}

// Ambil ulang data terbaru
$qris = ambilMetode($conn, "QRIS");
$bank = ambilMetode($conn, "Transfer Bank");
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Metode Pembayaran - Elsclothyle</title>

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
        }

        header a {
            color: white;
            text-decoration: none;
        }

        .container {
            max-width: 850px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .panel {
            background: #F7F4EF;
            padding: 25px;
            margin-bottom: 20px;
            border: 1px solid #D8CFC3;
            border-radius: 12px;
        }

        h2 {
            margin-top: 0;
        }

        label {
            display: block;
            margin: 16px 0 7px;
            font-weight: bold;
            font-size: 14px;
        }

        input[type="text"],
        input[type="file"] {
            width: 100%;
            padding: 12px;
            border: 1px solid #D8CFC3;
            border-radius: 7px;
            background: white;
            color: #292824;
        }

        .status {
            display: flex;
            align-items: center;
            gap: 9px;
            margin-top: 18px;
        }

        .status input {
            width: 17px;
            height: 17px;
        }

        .status label {
            margin: 0;
        }

        .qris-preview {
            display: block;
            max-width: 230px;
            max-height: 230px;
            object-fit: contain;
            margin-top: 15px;
            border: 1px solid #D8CFC3;
            border-radius: 8px;
            padding: 8px;
            background: white;
        }

        .info {
            color: #706961;
            font-size: 13px;
            line-height: 1.6;
        }

        .pesan {
            padding: 13px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .success {
            background: #E4F3E5;
            color: #28643A;
        }

        .error {
            background: #FCE8E5;
            color: #A33D32;
        }

        button {
            width: 100%;
            padding: 14px;
            background: #8A6B56;
            color: white;
            border: none;
            border-radius: 7px;
            font-size: 15px;
            font-weight: bold;
            cursor: pointer;
        }

        button:hover {
            background: #735642;
        }

        .kembali {
            display: inline-block;
            margin-bottom: 20px;
            color: #8A6B56;
            text-decoration: none;
            font-weight: bold;
        }

        @media (max-width: 600px) {
            header {
                padding: 18px 5%;
            }

            .container {
                padding: 0 14px;
            }

            .panel {
                padding: 18px;
            }
        }
    </style>
</head>

<body>

<header>
    <strong>ELSclothyle Admin</strong>
    <a href="index.php">Dashboard</a>
</header>

<div class="container">

    <a href="index.php" class="kembali">← Kembali ke Dashboard</a>

    <h2>Pengaturan Metode Pembayaran</h2>
    <p class="info">
        Atur informasi pembayaran yang akan ditampilkan kepada pelanggan.
    </p>

    <?php if ($pesan !== ""): ?>
        <div class="pesan <?= $jenisPesan ?>">
            <?= htmlspecialchars($pesan, ENT_QUOTES, "UTF-8") ?>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION["csrf_pembayaran"], ENT_QUOTES, "UTF-8") ?>"
        >

        <div class="panel">

            <h2>QRIS</h2>

            <label>Upload Gambar QRIS</label>

            <input
                type="file"
                name="gambar_qris"
                accept="image/jpeg,image/png,image/webp"
            >

            <p class="info">
                Format JPG, PNG, atau WEBP. Maksimal 5 MB.
                Kosongkan jika tidak ingin mengganti gambar.
            </p>

            <?php if (!empty($qris["gambar_qris"])): ?>
                <p><strong>Gambar QRIS saat ini:</strong></p>

                <img
                    class="qris-preview"
                    src="../uploads/qris/<?= htmlspecialchars(basename($qris["gambar_qris"]), ENT_QUOTES, "UTF-8") ?>"
                    alt="Gambar QRIS"
                >
            <?php else: ?>
                <p class="info">Belum ada gambar QRIS.</p>
            <?php endif; ?>

            <div class="status">
                <input
                    type="checkbox"
                    id="qris_aktif"
                    name="qris_aktif"
                    value="1"
                    <?= !empty($qris["aktif"]) ? "checked" : "" ?>
                >

                <label for="qris_aktif">Aktifkan pembayaran QRIS</label>
            </div>

        </div>

        <div class="panel">

            <h2>Transfer Bank</h2>

            <label>Nama Bank</label>
            <input
                type="text"
                name="nama_bank"
                maxlength="100"
                placeholder="Contoh: BCA"
                value="<?= htmlspecialchars($bank["nama_bank"] ?? "", ENT_QUOTES, "UTF-8") ?>"
            >

            <label>Nama Pemilik Rekening</label>
            <input
                type="text"
                name="nama_pemilik"
                maxlength="100"
                placeholder="Nama pemilik rekening"
                value="<?= htmlspecialchars($bank["nama_pemilik"] ?? "", ENT_QUOTES, "UTF-8") ?>"
            >

            <label>Nomor Rekening</label>
            <input
                type="text"
                name="nomor_rekening"
                maxlength="50"
                placeholder="Masukkan nomor rekening"
                value="<?= htmlspecialchars($bank["nomor_rekening"] ?? "", ENT_QUOTES, "UTF-8") ?>"
            >

            <div class="status">
                <input
                    type="checkbox"
                    id="bank_aktif"
                    name="bank_aktif"
                    value="1"
                    <?= !empty($bank["aktif"]) ? "checked" : "" ?>
                >

                <label for="bank_aktif">Aktifkan Transfer Bank</label>
            </div>

        </div>

        <button type="submit">Simpan Pengaturan Pembayaran</button>

    </form>

</div>

</body>
</html>
