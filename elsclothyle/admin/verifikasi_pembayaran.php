<?php
require_once "auth.php";
require_once "../config.php";

$pesananId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$pesananId || $pesananId < 1) {
    header("Location: daftar_pesanan.php");
    exit;
}

$pesan = "";
$jenisPesan = "";

// CSRF token
if (empty($_SESSION["csrf_verifikasi"])) {
    $_SESSION["csrf_verifikasi"] = bin2hex(random_bytes(32));
}

// Proses verifikasi
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";
    $aksi = $_POST["aksi"] ?? "";
    $catatan = trim($_POST["catatan_admin"] ?? "");

    if (!hash_equals($_SESSION["csrf_verifikasi"], $token)) {
        $pesan = "Permintaan tidak valid. Muat ulang halaman.";
        $jenisPesan = "error";

    } elseif (!in_array($aksi, ["setujui", "tolak"], true)) {
        $pesan = "Aksi tidak valid.";
        $jenisPesan = "error";

    } elseif ($aksi === "tolak" && $catatan === "") {
        $pesan = "Catatan penolakan wajib diisi.";
        $jenisPesan = "error";

    } elseif (strlen($catatan) > 2000) {
        $pesan = "Catatan terlalu panjang.";
        $jenisPesan = "error";

    } else {

        try {
            $conn->begin_transaction();

            // Kunci pesanan
            $stmt = $conn->prepare("
                SELECT id, status_pembayaran
                FROM pesanan
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->bind_param("i", $pesananId);
            $stmt->execute();

            $pesanan = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$pesanan) {
                throw new Exception("Pesanan tidak ditemukan.");
            }

            if ($pesanan["status_pembayaran"] === "Sudah Dibayar") {
                throw new Exception("Pesanan ini sudah dibayar.");
            }

            // Ambil bukti pembayaran terbaru
            $stmt = $conn->prepare("
                SELECT id, status_verifikasi
                FROM bukti_pembayaran
                WHERE pesanan_id = ?
                ORDER BY diunggah_pada DESC, id DESC
                LIMIT 1
                FOR UPDATE
            ");

            $stmt->bind_param("i", $pesananId);
            $stmt->execute();

            $bukti = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$bukti) {
                throw new Exception("Belum ada bukti pembayaran dari pelanggan.");
            }

            if ($bukti["status_verifikasi"] !== "Menunggu Verifikasi") {
                throw new Exception("Bukti pembayaran ini sudah diproses.");
            }

            if ($aksi === "setujui") {

                $statusBukti = "Disetujui";
                $statusPembayaran = "Sudah Dibayar";
                $keterangan = "Pembayaran telah diverifikasi dan disetujui admin.";

                $catatanSimpan = $catatan !== ""
                    ? $catatan
                    : null;

            } else {

                $statusBukti = "Ditolak";
                $statusPembayaran = "Pembayaran Ditolak";
                $keterangan = "Pembayaran ditolak oleh admin. Catatan: " . $catatan;

                $catatanSimpan = $catatan;
            }

            // Update bukti pembayaran
            $stmt = $conn->prepare("
                UPDATE bukti_pembayaran
                SET status_verifikasi = ?,
                    catatan_admin = ?,
                    diverifikasi_pada = NOW()
                WHERE id = ?
            ");

            $stmt->bind_param(
                "ssi",
                $statusBukti,
                $catatanSimpan,
                $bukti["id"]
            );

            if (!$stmt->execute()) {
                throw new Exception("Gagal memperbarui bukti pembayaran.");
            }

            $stmt->close();

            // Update status pembayaran pesanan
            $stmt = $conn->prepare("
                UPDATE pesanan
                SET status_pembayaran = ?
                WHERE id = ?
            ");

            $stmt->bind_param(
                "si",
                $statusPembayaran,
                $pesananId
            );

            if (!$stmt->execute()) {
                throw new Exception("Gagal memperbarui status pesanan.");
            }

            $stmt->close();

            // Simpan riwayat pesanan
            $stmt = $conn->prepare("
                INSERT INTO riwayat_pesanan
                (pesanan_id, status, keterangan)
                VALUES (?, ?, ?)
            ");

            $stmt->bind_param(
                "iss",
                $pesananId,
                $statusPembayaran,
                $keterangan
            );

            if (!$stmt->execute()) {
                throw new Exception("Gagal menyimpan riwayat pesanan.");
            }

            $stmt->close();

            $conn->commit();

            header("Location: verifikasi_pembayaran.php?id=" . $pesananId . "&berhasil=" . $aksi);
            exit;

        } catch (Throwable $e) {

            $conn->rollback();

            error_log("Verifikasi pembayaran: " . $e->getMessage());

            $pesan = $e->getMessage();
            $jenisPesan = "error";
        }
    }
}

// Ambil detail pesanan
$stmt = $conn->prepare("
    SELECT
        p.id,
        p.total_harga,
        p.metode_pembayaran,
        p.status_pembayaran,
        p.dibuat_pada,
        pl.nama,
        pl.email,
        p.no_hp,
        p.alamat_pengiriman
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

// Ambil bukti pembayaran terbaru
$stmt = $conn->prepare("
    SELECT *
    FROM bukti_pembayaran
    WHERE pesanan_id = ?
    ORDER BY diunggah_pada DESC, id DESC
    LIMIT 1
");

$stmt->bind_param("i", $pesananId);
$stmt->execute();

$bukti = $stmt->get_result()->fetch_assoc();
$stmt->close();

function rupiah($angka) {
    return "Rp" . number_format((float)$angka, 0, ",", ".");
}

if (isset($_GET["berhasil"])) {
    if ($_GET["berhasil"] === "setujui") {
        $pesan = "Pembayaran berhasil disetujui.";
        $jenisPesan = "success";
    } elseif ($_GET["berhasil"] === "tolak") {
        $pesan = "Pembayaran berhasil ditolak.";
        $jenisPesan = "success";
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Verifikasi Pembayaran - Elsclothyle</title>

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

        .panel h2 {
            margin-top: 0;
            font-size: 19px;
            color: #755541;
        }

        .detail {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .detail-item {
            margin-bottom: 5px;
        }

        .detail-item small {
            display: block;
            color: #888;
            margin-bottom: 5px;
        }

        .detail-item strong {
            overflow-wrap: anywhere;
        }

        .status {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            background: #fff0cf;
            color: #946600;
        }

        .bukti-gambar {
            display: block;
            max-width: 100%;
            max-height: 500px;
            object-fit: contain;
            margin: 15px auto;
            border: 1px solid #eee;
            border-radius: 8px;
        }

        .catatan {
            width: 100%;
            min-height: 100px;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 7px;
            font-family: Arial, sans-serif;
            font-size: 14px;
            resize: vertical;
        }

        .tombol {
            display: inline-block;
            padding: 13px 18px;
            border: none;
            border-radius: 7px;
            color: white;
            font-weight: bold;
            cursor: pointer;
            font-size: 14px;
        }

        .setujui {
            background: #287a43;
        }

        .tolak {
            background: #b42318;
        }

        .aksi {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 18px;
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

        .kosong {
            color: #888;
            padding: 15px 0;
        }

        .info {
            color: #777;
            font-size: 13px;
            line-height: 1.6;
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

            .aksi .tombol {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <div class="header">
        <h1>Verifikasi Pembayaran</h1>
        <a href="daftar_pesanan.php" class="back">← Kembali</a>
    </div>

    <?php if ($pesan !== ""): ?>
        <div class="pesan <?= htmlspecialchars($jenisPesan) ?>">
            <?= htmlspecialchars($pesan) ?>
        </div>
    <?php endif; ?>

    <div class="panel">

        <h2>Informasi Pesanan #<?= (int)$pesanan["id"] ?></h2>

        <div class="detail">

            <div class="detail-item">
                <small>Nama Pelanggan</small>
                <strong><?= htmlspecialchars($pesanan["nama"] ?? "-") ?></strong>
            </div>

            <div class="detail-item">
                <small>Email</small>
                <strong><?= htmlspecialchars($pesanan["email"] ?? "-") ?></strong>
            </div>

            <div class="detail-item">
                <small>Nomor HP</small>
                <strong><?= htmlspecialchars($pesanan["no_hp"] ?? "-") ?></strong>
            </div>

            <div class="detail-item">
                <small>Metode Pembayaran</small>
                <strong><?= htmlspecialchars($pesanan["metode_pembayaran"] ?? "-") ?></strong>
            </div>

            <div class="detail-item">
                <small>Total Pembayaran</small>
                <strong><?= rupiah($pesanan["total_harga"]) ?></strong>
            </div>

            <div class="detail-item">
                <small>Tanggal Pesanan</small>
                <strong><?= date("d-m-Y H:i", strtotime($pesanan["dibuat_pada"])) ?></strong>
            </div>

        </div>

        <p>
            <strong>Status Pembayaran:</strong>
            <span class="status">
                <?= htmlspecialchars($pesanan["status_pembayaran"] ?? "-") ?>
            </span>
        </p>

        <p>
            <strong>Alamat Pengiriman:</strong><br>
            <?= nl2br(htmlspecialchars($pesanan["alamat_pengiriman"] ?? "-")) ?>
        </p>

    </div>

    <div class="panel">

        <h2>Bukti Pembayaran</h2>

        <?php if ($bukti): ?>

            <p>
                <strong>Status Bukti:</strong>
                <?= htmlspecialchars($bukti["status_verifikasi"]) ?>
            </p>

            <p class="info">
                Diunggah:
                <?= date("d-m-Y H:i", strtotime($bukti["diunggah_pada"])) ?>
            </p>

            <?php
            $namaFile = basename($bukti["nama_file"]);
            $pathBukti = "../uploads/bukti_pembayaran/" . $namaFile;
            ?>

            <?php if (
                is_file(__DIR__ . "/../uploads/bukti_pembayaran/" . $namaFile)
            ): ?>

                <a
                    href="<?= htmlspecialchars($pathBukti, ENT_QUOTES, "UTF-8") ?>"
                    target="_blank"
                    rel="noopener"
                >
                    <img
                        src="<?= htmlspecialchars($pathBukti, ENT_QUOTES, "UTF-8") ?>"
                        alt="Bukti Pembayaran"
                        class="bukti-gambar"
                    >
                </a>

                <p class="info">Klik gambar untuk melihat ukuran penuh.</p>

            <?php else: ?>

                <p class="kosong">
                    File bukti pembayaran tidak ditemukan.
                </p>

            <?php endif; ?>

            <?php if (!empty($bukti["catatan_admin"])): ?>
                <p>
                    <strong>Catatan Admin:</strong><br>
                    <?= nl2br(htmlspecialchars($bukti["catatan_admin"])) ?>
                </p>
            <?php endif; ?>

        <?php else: ?>

            <p class="kosong">
                Pelanggan belum mengunggah bukti pembayaran.
            </p>

        <?php endif; ?>

    </div>

    <?php if (
        $bukti &&
        $bukti["status_verifikasi"] === "Menunggu Verifikasi" &&
        $pesanan["status_pembayaran"] !== "Sudah Dibayar"
    ): ?>

        <div class="panel">

            <h2>Keputusan Verifikasi</h2>

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION["csrf_verifikasi"]) ?>"
                >

                <label for="catatan_admin">
                    Catatan Admin (wajib jika menolak)
                </label>

                <textarea
                    class="catatan"
                    id="catatan_admin"
                    name="catatan_admin"
                    maxlength="2000"
                    placeholder="Tuliskan alasan penolakan jika pembayaran tidak valid..."
                ></textarea>

                <div class="aksi">

                    <button
                        type="submit"
                        name="aksi"
                        value="setujui"
                        class="tombol setujui"
                        onclick="return confirm('Yakin pembayaran ini sudah benar dan ingin menyetujuinya?')"
                    >
                        Setujui Pembayaran
                    </button>

                    <button
                        type="submit"
                        name="aksi"
                        value="tolak"
                        class="tombol tolak"
                        onclick="return confirm('Yakin ingin menolak pembayaran ini?')"
                    >
                        Tolak Pembayaran
                    </button>

                </div>

            </form>

            <p class="info">
                Pastikan transaksi benar-benar sudah diterima di rekening
                sebelum menyetujui pembayaran. Screenshot bukti saja
                tidak menjamin transaksi berhasil.
            </p>

        </div>

    <?php endif; ?>

</div>

</body>
</html>
