<?php
require_once "auth.php";
require_once "../config.php";

$pesananId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$pesananId || $pesananId < 1) {
    header("Location: daftar_pesanan.php");
    exit;
}

if (empty($_SESSION["csrf_pengiriman"])) {
    $_SESSION["csrf_pengiriman"] = bin2hex(random_bytes(32));
}

$pesan = "";
$jenisPesan = "";

$daftarStatus = [
    "Belum Diproses",
    "Diproses",
    "Kurir Menjemput",
    "Dikirim",
    "Selesai"
];

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function rupiah($angka) {
    return "Rp" . number_format((float)$angka, 0, ",", ".");
}

// Proses perubahan pengiriman
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";
    $statusBaru = $_POST["status_pengiriman"] ?? "";
    $namaKurir = trim($_POST["nama_kurir"] ?? "");
    $nomorResi = trim($_POST["nomor_resi"] ?? "");
    $keterangan = trim($_POST["keterangan"] ?? "");

    $fileBaru = null;
    $pathFileBaru = null;

    if (!hash_equals($_SESSION["csrf_pengiriman"], $token)) {
        $pesan = "Permintaan tidak valid. Muat ulang halaman.";
        $jenisPesan = "error";

    } elseif (!in_array($statusBaru, $daftarStatus, true)) {
        $pesan = "Status pengiriman tidak valid.";
        $jenisPesan = "error";

    } elseif (
        strlen($namaKurir) > 100 ||
        strlen($nomorResi) > 100 ||
        strlen($keterangan) > 2000
    ) {
        $pesan = "Data yang dimasukkan terlalu panjang.";
        $jenisPesan = "error";

    } else {

        try {
            $conn->begin_transaction();

            // Kunci data pesanan
            $stmt = $conn->prepare("
                SELECT
                    id,
                    status_pembayaran,
                    status_pengiriman,
                    foto_bukti_penerimaan
                FROM pesanan
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->bind_param("i", $pesananId);
            $stmt->execute();

            $pesananTerkunci = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$pesananTerkunci) {
                throw new Exception("Pesanan tidak ditemukan.");
            }

            if ($pesananTerkunci["status_pembayaran"] !== "Sudah Dibayar") {
                throw new Exception(
                    "Pengiriman hanya dapat diproses setelah pembayaran disetujui."
                );
            }

            $statusLama = $pesananTerkunci["status_pengiriman"] ?: "Belum Diproses";
            $fotoLama = $pesananTerkunci["foto_bukti_penerimaan"] ?? null;

            if ($statusLama === "Selesai" && $statusBaru !== "Selesai") {
                throw new Exception(
                    "Pesanan yang sudah selesai tidak dapat diubah kembali."
                );
            }

            if (
                ($statusBaru === "Kurir Menjemput" || $statusBaru === "Dikirim") &&
                $namaKurir === ""
            ) {
                throw new Exception("Nama kurir wajib diisi.");
            }

            if (
                ($statusBaru === "Dikirim" || $statusBaru === "Selesai") &&
                $nomorResi === ""
            ) {
                throw new Exception("Nomor resi wajib diisi.");
            }

            // Validasi dan simpan foto bukti penerimaan
            if ($statusBaru === "Selesai") {

                $adaUpload = isset($_FILES["foto_bukti"])
                    && $_FILES["foto_bukti"]["error"] !== UPLOAD_ERR_NO_FILE;

                if (!$adaUpload && empty($fotoLama)) {
                    throw new Exception(
                        "Foto bukti penerimaan wajib diunggah sebelum pesanan diselesaikan."
                    );
                }

                if ($adaUpload) {

                    if ($_FILES["foto_bukti"]["error"] !== UPLOAD_ERR_OK) {
                        throw new Exception("Gagal mengunggah foto bukti penerimaan.");
                    }

                    if ($_FILES["foto_bukti"]["size"] > 5 * 1024 * 1024) {
                        throw new Exception("Ukuran foto maksimal 5 MB.");
                    }

                    $tmpFile = $_FILES["foto_bukti"]["tmp_name"];

                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime = $finfo->file($tmpFile);

                    $daftarMime = [
                        "image/jpeg" => "jpg",
                        "image/png" => "png",
                        "image/webp" => "webp"
                    ];

                    if (!isset($daftarMime[$mime]) || getimagesize($tmpFile) === false) {
                        throw new Exception(
                            "Format foto harus JPG, JPEG, PNG, atau WEBP."
                        );
                    }

                    $folderUpload = "../uploads/bukti_penerimaan/";

                    if (
                        !is_dir($folderUpload) &&
                        !mkdir($folderUpload, 0755, true) &&
                        !is_dir($folderUpload)
                    ) {
                        throw new Exception("Folder penyimpanan foto tidak dapat dibuat.");
                    }

                    $fileBaru = "bukti_" . $pesananId . "_"
                        . bin2hex(random_bytes(12))
                        . "." . $daftarMime[$mime];

                    $pathFileBaru = $folderUpload . $fileBaru;

                    if (!move_uploaded_file($tmpFile, $pathFileBaru)) {
                        throw new Exception("Foto bukti gagal disimpan.");
                    }
                }
            }

            $fotoUntukDatabase = $fileBaru ?? $fotoLama;

            // Perbarui data pesanan
            $stmt = $conn->prepare("
                UPDATE pesanan
                SET status_pengiriman = ?,
                    nama_kurir = ?,
                    nomor_resi = ?,
                    foto_bukti_penerimaan = ?
                WHERE id = ?
            ");

            $stmt->bind_param(
                "ssssi",
                $statusBaru,
                $namaKurir,
                $nomorResi,
                $fotoUntukDatabase,
                $pesananId
            );

            if (!$stmt->execute()) {
                throw new Exception("Gagal memperbarui pengiriman.");
            }

            $stmt->close();

            // Catat riwayat jika status berubah
            if ($statusLama !== $statusBaru) {

                $detailRiwayat = "Status pengiriman berubah dari "
                    . $statusLama . " menjadi " . $statusBaru . ".";

                if ($namaKurir !== "") {
                    $detailRiwayat .= " Kurir: " . $namaKurir . ".";
                }

                if ($nomorResi !== "") {
                    $detailRiwayat .= " Nomor resi: " . $nomorResi . ".";
                }

                if ($statusBaru === "Selesai") {
                    $detailRiwayat .= " Foto bukti penerimaan telah diunggah.";
                }

                if ($keterangan !== "") {
                    $detailRiwayat .= " Catatan: " . $keterangan;
                }

                $stmt = $conn->prepare("
                    INSERT INTO riwayat_pesanan
                    (pesanan_id, status, keterangan)
                    VALUES (?, ?, ?)
                ");

                $stmt->bind_param(
                    "iss",
                    $pesananId,
                    $statusBaru,
                    $detailRiwayat
                );

                if (!$stmt->execute()) {
                    throw new Exception("Gagal menyimpan riwayat pengiriman.");
                }

                $stmt->close();
            }

            $conn->commit();

            // Hapus foto lama setelah foto baru berhasil disimpan ke database
            if ($fileBaru && !empty($fotoLama)) {
                $fileLama = "../uploads/bukti_penerimaan/" . basename($fotoLama);

                if (is_file($fileLama)) {
                    unlink($fileLama);
                }
            }

            header(
                "Location: kelola_pengiriman.php?id="
                . $pesananId . "&berhasil=1"
            );
            exit;

        } catch (Throwable $e) {
            $conn->rollback();

            // Hapus file baru jika transaksi gagal
            if ($pathFileBaru && is_file($pathFileBaru)) {
                unlink($pathFileBaru);
            }

            error_log("Kelola pengiriman: " . $e->getMessage());

            $pesan = $e->getMessage();
            $jenisPesan = "error";
        }
    }
}

// Ambil informasi pesanan
$stmt = $conn->prepare("
    SELECT
        p.id,
        p.total_harga,
        p.status_pembayaran,
        p.status_pengiriman,
        p.nama_kurir,
        p.nomor_resi,
        p.foto_bukti_penerimaan,
        p.alamat_pengiriman,
        p.dibuat_pada,
        pl.nama AS nama_pelanggan,
        pl.email
    FROM pesanan p
    LEFT JOIN pelanggan pl ON p.pelanggan_id = pl.id
    WHERE p.id = ?
    LIMIT 1
");

$stmt->bind_param("i", $pesananId);
$stmt->execute();

$pesanan = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pesanan) {
    die("Pesanan tidak ditemukan.");
}

// Ambil riwayat pengiriman
$stmt = $conn->prepare("
    SELECT status, keterangan, dibuat_pada
    FROM riwayat_pesanan
    WHERE pesanan_id = ?
    ORDER BY dibuat_pada DESC, id DESC
");

$stmt->bind_param("i", $pesananId);
$stmt->execute();

$riwayat = $stmt->get_result();
$stmt->close();

if (isset($_GET["berhasil"])) {
    $pesan = "Data pengiriman berhasil diperbarui.";
    $jenisPesan = "success";
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Pengiriman - Elsclothyle</title>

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
            max-width: 850px;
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
            font-size: 25px;
            margin: 0;
        }

        h2 {
            font-size: 19px;
            color: #755541;
            margin-top: 0;
        }

        .back {
            color: #9b705c;
            text-decoration: none;
            font-weight: bold;
        }

        .panel {
            background: white;
            padding: 25px;
            margin-bottom: 20px;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
        }

        .detail {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .detail-item small {
            display: block;
            color: #888;
            margin-bottom: 6px;
        }

        .detail-item strong {
            overflow-wrap: anywhere;
        }

        label {
            display: block;
            font-weight: bold;
            font-size: 14px;
            margin: 17px 0 8px;
        }

        input, select, textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 7px;
            font-size: 14px;
            font-family: Arial, sans-serif;
        }

        textarea {
            min-height: 90px;
            resize: vertical;
        }

        .btn {
            display: inline-block;
            padding: 13px 20px;
            border: none;
            border-radius: 7px;
            background: #8a6b56;
            color: white;
            font-weight: bold;
            cursor: pointer;
            margin-top: 20px;
        }

        .btn:hover {
            background: #735642;
        }

        .pesan {
            padding: 13px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .success {
            background: #dff4e3;
            color: #26743b;
        }

        .error {
            background: #ffe5e5;
            color: #b42318;
        }

        .status {
            display: inline-block;
            padding: 7px 12px;
            background: #f8efd9;
            color: #856323;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .riwayat {
            border-left: 3px solid #c5a48b;
            padding: 3px 0 20px 18px;
            margin-left: 5px;
        }

        .riwayat:last-child {
            padding-bottom: 0;
        }

        .riwayat strong {
            display: block;
            margin-bottom: 6px;
        }

        .riwayat small {
            color: #888;
        }

        .riwayat p {
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 0;
        }

        .peringatan {
            background: #fff0cf;
            color: #946600;
            padding: 14px;
            border-radius: 8px;
            line-height: 1.6;
            font-size: 14px;
        }

        .foto-bukti {
            margin-top: 15px;
        }

        .foto-bukti img {
            display: block;
            max-width: 100%;
            max-height: 300px;
            border-radius: 8px;
            border: 1px solid #ddd;
            margin-top: 10px;
        }

        .petunjuk {
            color: #888;
            font-size: 12px;
            margin-top: 7px;
            line-height: 1.5;
        }

        @media (max-width: 600px) {
            .container {
                padding: 12px;
            }

            .panel {
                padding: 18px;
            }

            .detail {
                grid-template-columns: 1fr;
                gap: 12px;
            }

            .btn {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <div class="header">
        <h1>Kelola Pengiriman</h1>
        <a href="daftar_pesanan.php" class="back">← Kembali</a>
    </div>

    <?php if ($pesan !== ""): ?>
        <div class="pesan <?= e($jenisPesan) ?>">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <div class="panel">
        <h2>Informasi Pesanan #<?= (int)$pesanan["id"] ?></h2>

        <div class="detail">
            <div class="detail-item">
                <small>Nama Pelanggan</small>
                <strong><?= e($pesanan["nama_pelanggan"] ?? "-") ?></strong>
            </div>

            <div class="detail-item">
                <small>Email</small>
                <strong><?= e($pesanan["email"] ?? "-") ?></strong>
            </div>

            <div class="detail-item">
                <small>Total Pesanan</small>
                <strong><?= rupiah($pesanan["total_harga"]) ?></strong>
            </div>

            <div class="detail-item">
                <small>Status Pembayaran</small>
                <strong><?= e($pesanan["status_pembayaran"]) ?></strong>
            </div>

            <div class="detail-item">
                <small>Status Pengiriman</small>
                <span class="status">
                    <?= e($pesanan["status_pengiriman"] ?: "Belum Diproses") ?>
                </span>
            </div>

            <div class="detail-item">
                <small>Tanggal Pesanan</small>
                <strong><?= e(date("d-m-Y H:i", strtotime($pesanan["dibuat_pada"]))) ?></strong>
            </div>
        </div>

        <p style="margin-top:20px; line-height:1.6;">
            <strong>Alamat Pengiriman:</strong><br>
            <?= nl2br(e($pesanan["alamat_pengiriman"] ?? "-")) ?>
        </p>

        <?php if (!empty($pesanan["foto_bukti_penerimaan"])): ?>
            <div class="foto-bukti">
                <strong>Foto Bukti Penerimaan Saat Ini</strong>
                <img
                    src="../uploads/bukti_penerimaan/<?= rawurlencode(basename($pesanan["foto_bukti_penerimaan"])) ?>"
                    alt="Foto bukti penerimaan paket"
                >
            </div>
        <?php endif; ?>
    </div>

    <?php if ($pesanan["status_pembayaran"] !== "Sudah Dibayar"): ?>

        <div class="panel">
            <div class="peringatan">
                Pesanan belum dapat diproses untuk pengiriman karena pembayaran belum disetujui.
            </div>
        </div>

    <?php else: ?>

        <div class="panel">
            <h2>Perbarui Informasi Pengiriman</h2>

            <form method="POST" enctype="multipart/form-data">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION["csrf_pengiriman"]) ?>"
                >

                <label for="status_pengiriman">Status Pengiriman</label>

                <select name="status_pengiriman" id="status_pengiriman" required>
                    <?php foreach ($daftarStatus as $status): ?>
                        <option
                            value="<?= e($status) ?>"
                            <?= ($pesanan["status_pengiriman"] === $status) ? "selected" : "" ?>
                        >
                            <?= e($status) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="nama_kurir">Nama Kurir</label>
                <input
                    type="text"
                    id="nama_kurir"
                    name="nama_kurir"
                    maxlength="100"
                    value="<?= e($pesanan["nama_kurir"] ?? "") ?>"
                    placeholder="Contoh: JNE, J&T, SiCepat"
                >

                <label for="nomor_resi">Nomor Resi</label>
                <input
                    type="text"
                    id="nomor_resi"
                    name="nomor_resi"
                    maxlength="100"
                    value="<?= e($pesanan["nomor_resi"] ?? "") ?>"
                    placeholder="Masukkan nomor resi pengiriman"
                >

                <label for="foto_bukti">
                    Foto Bukti Penerimaan Paket
                    <?php if (empty($pesanan["foto_bukti_penerimaan"])): ?>
                        (Wajib saat status Selesai)
                    <?php else: ?>
                        (Opsional untuk mengganti foto)
                    <?php endif; ?>
                </label>

                <input
                    type="file"
                    id="foto_bukti"
                    name="foto_bukti"
                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                >

                <p class="petunjuk">
                    Format JPG, JPEG, PNG, atau WEBP. Maksimal 5 MB.
                    Foto wajib diunggah saat status diubah menjadi Selesai.
                </p>

                <label for="keterangan">Catatan Pengiriman</label>
                <textarea
                    id="keterangan"
                    name="keterangan"
                    maxlength="2000"
                    placeholder="Tambahkan catatan jika diperlukan..."
                ></textarea>

                <button type="submit" class="btn">
                    Simpan Perubahan
                </button>

            </form>
        </div>

    <?php endif; ?>

    <div class="panel">
        <h2>Riwayat Pesanan dan Pengiriman</h2>

        <?php if ($riwayat->num_rows > 0): ?>

            <?php while ($item = $riwayat->fetch_assoc()): ?>
                <div class="riwayat">
                    <strong><?= e($item["status"]) ?></strong>
                    <small><?= e(date("d-m-Y H:i", strtotime($item["dibuat_pada"]))) ?></small>
                    <p><?= nl2br(e($item["keterangan"] ?? "")) ?></p>
                </div>
            <?php endwhile; ?>

        <?php else: ?>
            <p>Belum ada riwayat pesanan.</p>
        <?php endif; ?>
    </div>

</div>

</body>
</html>
