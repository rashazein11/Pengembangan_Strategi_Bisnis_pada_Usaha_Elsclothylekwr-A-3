<?php
require_once "auth.php";
require_once "../config.php";

$pesan = "";
$ukuranList = ["S", "M", "L", "XL"];

if (empty($_SESSION["csrf_produk"])) {
    $_SESSION["csrf_produk"] = bin2hex(random_bytes(32));
}

function validasiFotoProduk($file) {
    if (!isset($file) || $file["error"] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file["error"] !== UPLOAD_ERR_OK) {
        throw new Exception("Foto gagal diunggah.");
    }

    if ($file["size"] > 2 * 1024 * 1024) {
        throw new Exception("Ukuran foto maksimal 2 MB.");
    }

    $mimeDiizinkan = [
        "image/jpeg" => "jpg",
        "image/png" => "png",
        "image/webp" => "webp"
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file["tmp_name"]);

    if (!isset($mimeDiizinkan[$mime]) || getimagesize($file["tmp_name"]) === false) {
        throw new Exception("Format foto harus JPG, PNG, atau WEBP yang valid.");
    }

    return $mimeDiizinkan[$mime];
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $transaksiDimulai = false;
    $fotoBaru = "";

    try {
        if (!hash_equals($_SESSION["csrf_produk"], $_POST["csrf_token"] ?? "")) {
            throw new Exception("Permintaan tidak valid. Muat ulang halaman.");
        }

        $kode = trim($_POST["kode_produk"] ?? "");
        $nama = trim($_POST["nama_produk"] ?? "");
        $kategori = trim($_POST["kategori"] ?? "");
        $deskripsi = trim($_POST["deskripsi"] ?? "");
        $hargaInput = $_POST["harga"] ?? "";

        if (
            $kode === "" || $nama === "" || $kategori === "" ||
            $hargaInput === "" || !is_numeric($hargaInput) ||
            (float)$hargaInput < 0
        ) {
            throw new Exception("Lengkapi data produk dengan benar.");
        }

        $harga = (float)$hargaInput;

        if ($harga > 999999999999) {
            throw new Exception("Harga produk terlalu besar.");
        }

        $warnaData = $_POST["warna"] ?? [];
        $stokData = $_POST["stok"] ?? [];

        if (!is_array($warnaData) || !is_array($stokData) || count($warnaData) < 1) {
            throw new Exception("Tambahkan minimal satu warna.");
        }

        if (count($warnaData) > 20) {
            throw new Exception("Maksimal 20 warna untuk satu produk.");
        }

        $warnaValid = [];
        $warnaUnik = [];

        foreach ($warnaData as $index => $warna) {
            if (!is_string($warna)) {
                throw new Exception("Data warna tidak valid.");
            }

            $warna = trim($warna);

            if ($warna === "" || mb_strlen($warna) > 50) {
                throw new Exception("Nama warna wajib diisi dan maksimal 50 karakter.");
            }

            $warnaKey = mb_strtolower($warna);

            if (in_array($warnaKey, $warnaUnik, true)) {
                throw new Exception("Nama warna tidak boleh sama.");
            }

            $warnaUnik[] = $warnaKey;
            $warnaValid[] = [
                "warna" => $warna,
                "stok" => []
            ];

            $posisi = count($warnaValid) - 1;

            foreach ($ukuranList as $ukuran) {
                $stok = $stokData[$index][$ukuran] ?? null;

                if (
                    !is_scalar($stok) ||
                    filter_var($stok, FILTER_VALIDATE_INT) === false ||
                    (int)$stok < 0
                ) {
                    throw new Exception("Stok warna $warna ukuran $ukuran harus berupa bilangan bulat 0 atau lebih.");
                }

                $warnaValid[$posisi]["stok"][$ukuran] = (int)$stok;
            }
        }

        $ekstensi = validasiFotoProduk($_FILES["foto"] ?? null);
        $foto = "";

        if ($ekstensi !== null) {
            $folderUpload = "../uploads/";

            if (!is_dir($folderUpload) && !mkdir($folderUpload, 0755, true)) {
                throw new Exception("Folder upload tidak dapat dibuat.");
            }

            $namaFoto = bin2hex(random_bytes(16)) . "." . $ekstensi;
            $fotoBaru = $folderUpload . $namaFoto;

            if (!move_uploaded_file($_FILES["foto"]["tmp_name"], $fotoBaru)) {
                throw new Exception("Foto tidak berhasil disimpan.");
            }

            $foto = $namaFoto;
        }

        $conn->begin_transaction();
        $transaksiDimulai = true;

        $stmtProduk = $conn->prepare(
            "INSERT INTO produk
            (kode_produk, nama_produk, kategori, deskripsi, harga, foto, aktif)
            VALUES (?, ?, ?, ?, ?, ?, 1)"
        );

        $stmtProduk->bind_param(
            "ssssds",
            $kode,
            $nama,
            $kategori,
            $deskripsi,
            $harga,
            $foto
        );

        if (!$stmtProduk->execute()) {
            throw new Exception("Produk gagal disimpan. Periksa kode produk.");
        }

        $produkId = $conn->insert_id;

        $stmtVariasi = $conn->prepare(
            "INSERT INTO variasi_produk (produk_id, ukuran, warna, stok)
             VALUES (?, ?, ?, ?)"
        );

        foreach ($warnaValid as $item) {
            foreach ($ukuranList as $ukuran) {
                $stok = $item["stok"][$ukuran];
                $warna = $item["warna"];

                $stmtVariasi->bind_param(
                    "issi",
                    $produkId,
                    $ukuran,
                    $warna,
                    $stok
                );

                if (!$stmtVariasi->execute()) {
                    throw new Exception("Variasi produk gagal disimpan.");
                }
            }
        }

        $conn->commit();
        $transaksiDimulai = false;

        header("Location: daftar_produk.php?status=ditambah");
        exit;

    } catch (Throwable $e) {
        if ($transaksiDimulai) {
            $conn->rollback();
        }

        if ($fotoBaru !== "" && is_file($fotoBaru)) {
            unlink($fotoBaru);
        }

        error_log("Tambah produk gagal: " . $e->getMessage());
        $pesan = $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Tambah Produk - Elsclothyle</title>
<style>
* { box-sizing: border-box; }
body {
    margin: 0; padding: 30px 15px;
    background: #f7f3ed;
    font-family: Arial, sans-serif; color: #493b32;
}
.container {
    max-width: 850px; margin: auto; padding: 30px;
    background: white; border-radius: 15px;
    box-shadow: 0 4px 20px rgba(0,0,0,.06);
}
h1 { margin-top: 0; }
.deskripsi, .keterangan { color: #81746a; }
label { display: block; margin: 15px 0 7px; font-weight: bold; }
input, textarea {
    width: 100%; padding: 11px;
    border: 1px solid #ddd2c7; border-radius: 8px; font-size: 14px;
}
textarea { min-height: 100px; resize: vertical; }
.warna-card {
    padding: 18px; margin-top: 18px;
    border: 1px solid #e5dcd2; border-radius: 12px;
    background: #fdfbf8;
}
.warna-header {
    display: flex; justify-content: space-between;
    align-items: center; gap: 10px; margin-bottom: 12px;
}
.warna-header h3 { margin: 0; }
.stok-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; }
.stok-grid label { font-size: 13px; }
.tombol {
    display: inline-block; padding: 11px 17px;
    border: none; border-radius: 8px;
    background: #725847; color: white;
    cursor: pointer; text-decoration: none; font-size: 14px;
}
.tombol:hover { background: #594434; }
.hapus { background: #a94c43; }
.hapus:hover { background: #873a33; }
.tambah-warna { margin-top: 18px; background: #eee5dc; color: #493b32; }
.simpan { margin-top: 25px; width: 100%; padding: 14px; font-size: 16px; }
.pesan {
    padding: 12px; margin-bottom: 15px;
    background: #f9e8e5; color: #963d34; border-radius: 8px;
}
@media (max-width: 600px) {
    .container { padding: 20px; }
    .stok-grid { grid-template-columns: repeat(2, 1fr); }
}
</style>
</head>
<body>

<div class="container">
    <h1>Tambah Produk</h1>
    <p class="deskripsi">Masukkan informasi produk dan atur warna serta stok setiap ukuran.</p>

    <?php if ($pesan !== ""): ?>
        <div class="pesan"><?= htmlspecialchars($pesan) ?></div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token"
               value="<?= htmlspecialchars($_SESSION["csrf_produk"]) ?>">

        <label>Kode Produk</label>
        <input type="text" name="kode_produk" maxlength="50"
               placeholder="Contoh: ELS003" required>

        <label>Nama Produk</label>
        <input type="text" name="nama_produk" maxlength="150"
               placeholder="Nama produk" required>

        <label>Kategori</label>
        <input type="text" name="kategori" maxlength="100"
               placeholder="Contoh: Cardigan" required>

        <label>Deskripsi Produk</label>
        <textarea name="deskripsi" placeholder="Deskripsi produk..."></textarea>

        <label>Harga Produk</label>
        <input type="number" name="harga" min="0" step="1"
               placeholder="Contoh: 150000" required>

        <label>Foto Produk</label>
        <input type="file" name="foto" accept=".jpg,.jpeg,.png,.webp">
        <p class="keterangan">Format JPG, PNG, atau WEBP. Maksimal 2 MB.</p>

        <hr style="margin:25px 0; border:0; border-top:1px solid #eee;">

        <h2>Warna dan Stok Produk</h2>
        <p class="keterangan">Isi nama warna dan stok untuk setiap ukuran.</p>

        <div id="daftar-warna">
            <div class="warna-card">
                <div class="warna-header"><h3>Warna 1</h3></div>
                <label>Nama Warna</label>
                <input type="text" name="warna[0]" maxlength="50"
                       placeholder="Ketik nama warna sendiri" required>

                <div class="stok-grid">
                    <?php foreach ($ukuranList as $ukuran): ?>
                        <div>
                            <label>Stok <?= $ukuran ?></label>
                            <input type="number" name="stok[0][<?= $ukuran ?>]"
                                   min="0" step="1" value="0" required>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <button type="button" class="tombol tambah-warna" id="tambahWarna">
            + Tambah Warna
        </button>

        <button type="submit" class="tombol simpan">Simpan Produk</button>
    </form>

    <p style="margin-top:20px;">
        <a href="daftar_produk.php" style="color:#725847;">← Kembali ke Daftar Produk</a>
    </p>
</div>

<script>
let nomorWarna = 1;
const daftarWarna = document.getElementById("daftar-warna");

document.getElementById("tambahWarna").addEventListener("click", function () {
    if (daftarWarna.children.length >= 20) {
        alert("Maksimal 20 warna untuk satu produk.");
        return;
    }

    const index = nomorWarna++;
    const kartu = document.createElement("div");
    kartu.className = "warna-card";

    kartu.innerHTML = `
        <div class="warna-header">
            <h3>Warna ${daftarWarna.children.length + 1}</h3>
            <button type="button" class="tombol hapus">Hapus</button>
        </div>
        <label>Nama Warna</label>
        <input type="text" name="warna[${index}]" maxlength="50"
               placeholder="Ketik nama warna sendiri" required>
        <div class="stok-grid">
            ${["S","M","L","XL"].map(ukuran => `
                <div>
                    <label>Stok ${ukuran}</label>
                    <input type="number" name="stok[${index}][${ukuran}]"
                           min="0" step="1" value="0" required>
                </div>
            `).join("")}
        </div>
    `;

    daftarWarna.appendChild(kartu);
});

daftarWarna.addEventListener("click", function(event) {
    if (event.target.classList.contains("hapus")) {
        event.target.closest(".warna-card").remove();
    }
});
</script>
</body>
</html>
