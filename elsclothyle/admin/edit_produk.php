<?php
require_once "auth.php";
require_once "../config.php";

$ukuranList = ["S", "M", "L", "XL"];
$pesan = "";

if (empty($_SESSION["csrf_produk"])) {
    $_SESSION["csrf_produk"] = bin2hex(random_bytes(32));
}

function ambilVariasi($conn, $id) {
    $stmt = $conn->prepare(
        "SELECT warna, ukuran, stok
         FROM variasi_produk
         WHERE produk_id = ?
         ORDER BY warna, FIELD(ukuran, 'S', 'M', 'L', 'XL')"
    );

    $stmt->bind_param("i", $id);
    $stmt->execute();

    $hasil = $stmt->get_result();
    $warnaList = [];

    while ($row = $hasil->fetch_assoc()) {
        $warna = $row["warna"];
        $ukuran = $row["ukuran"];

        if (!isset($warnaList[$warna])) {
            $warnaList[$warna] = [
                "S" => 0, "M" => 0, "L" => 0, "XL" => 0
            ];
        }

        if (in_array($ukuran, ["S", "M", "L", "XL"], true)) {
            $warnaList[$warna][$ukuran] = (int)$row["stok"];
        }
    }

    return $warnaList;
}

function validasiFotoEdit($file) {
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

$id = filter_var($_GET["id"] ?? $_POST["id"] ?? 0, FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    die("ID produk tidak valid.");
}

$stmt = $conn->prepare("SELECT * FROM produk WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$produk = $stmt->get_result()->fetch_assoc();

if (!$produk) {
    die("Produk tidak ditemukan.");
}

$variasiAwal = ambilVariasi($conn, $id);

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
                    throw new Exception("Stok warna $warna ukuran $ukuran tidak valid.");
                }

                $warnaValid[$posisi]["stok"][$ukuran] = (int)$stok;
            }
        }

        $foto = $produk["foto"];
        $ekstensi = validasiFotoEdit($_FILES["foto"] ?? null);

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

        // Kunci data produk selama proses perubahan.
        $stmtKunci = $conn->prepare(
            "SELECT id FROM produk WHERE id = ? FOR UPDATE"
        );
        $stmtKunci->bind_param("i", $id);
        $stmtKunci->execute();

        if (!$stmtKunci->get_result()->fetch_assoc()) {
            throw new Exception("Produk tidak ditemukan.");
        }

        $stmtUpdate = $conn->prepare(
            "UPDATE produk
             SET kode_produk = ?, nama_produk = ?, kategori = ?,
                 deskripsi = ?, harga = ?, foto = ?
             WHERE id = ?"
        );

        $stmtUpdate->bind_param(
            "ssssdsi",
            $kode,
            $nama,
            $kategori,
            $deskripsi,
            $harga,
            $foto,
            $id
        );

        if (!$stmtUpdate->execute()) {
            throw new Exception("Data produk gagal diperbarui.");
        }

        $stmtHapus = $conn->prepare(
            "DELETE FROM variasi_produk WHERE produk_id = ?"
        );
        $stmtHapus->bind_param("i", $id);

        if (!$stmtHapus->execute()) {
            throw new Exception("Variasi lama gagal diperbarui.");
        }

        $stmtVariasi = $conn->prepare(
            "INSERT INTO variasi_produk
             (produk_id, ukuran, warna, stok)
             VALUES (?, ?, ?, ?)"
        );

        foreach ($warnaValid as $item) {
            foreach ($ukuranList as $ukuran) {
                $stok = $item["stok"][$ukuran];
                $warna = $item["warna"];

                $stmtVariasi->bind_param(
                    "issi",
                    $id,
                    $ukuran,
                    $warna,
                    $stok
                );

                if (!$stmtVariasi->execute()) {
                    throw new Exception("Variasi produk gagal diperbarui.");
                }
            }
        }

        $conn->commit();
        $transaksiDimulai = false;

        // Hapus foto lama hanya setelah transaksi berhasil.
        if ($fotoBaru !== "" && !empty($produk["foto"])) {
            $fotoLama = "../uploads/" . basename($produk["foto"]);

            if (is_file($fotoLama)) {
                unlink($fotoLama);
            }
        }

        header("Location: daftar_produk.php?status=diubah");
        exit;

    } catch (Throwable $e) {
        if ($transaksiDimulai) {
            $conn->rollback();
        }

        if ($fotoBaru !== "" && is_file($fotoBaru)) {
            unlink($fotoBaru);
        }

        error_log("Edit produk gagal: " . $e->getMessage());
        $pesan = $e->getMessage();

        $produk["kode_produk"] = $kode ?? $produk["kode_produk"];
        $produk["nama_produk"] = $nama ?? $produk["nama_produk"];
        $produk["kategori"] = $kategori ?? $produk["kategori"];
        $produk["deskripsi"] = $deskripsi ?? $produk["deskripsi"];
        $produk["harga"] = $harga ?? $produk["harga"];

        $variasiAwal = [];

        foreach ($warnaValid ?? [] as $item) {
            $variasiAwal[$item["warna"]] = $item["stok"];
        }
    }
}

?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Edit Produk - Elsclothyle</title>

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
    max-width: 850px;
    margin: auto;
    padding: 30px;
    background: white;
    border-radius: 15px;
}

label {
    display: block;
    margin: 15px 0 7px;
    font-weight: bold;
}

input, textarea {
    width: 100%;
    padding: 11px;
    border: 1px solid #ddd2c7;
    border-radius: 8px;
}

textarea { min-height: 100px; }

.warna-card {
    padding: 18px;
    margin-top: 18px;
    border: 1px solid #e5dcd2;
    border-radius: 12px;
    background: #fdfbf8;
}

.warna-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
}

.stok-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 12px;
}

.tombol {
    display: inline-block;
    padding: 11px 17px;
    border: none;
    border-radius: 8px;
    background: #725847;
    color: white;
    cursor: pointer;
    text-decoration: none;
}

.hapus { background: #a94442; }

.tambah {
    margin-top: 18px;
    background: #eee5dc;
    color: #493b32;
}

.simpan {
    width: 100%;
    margin-top: 25px;
    font-size: 16px;
}

.pesan {
    padding: 12px;
    background: #f9e8e5;
    color: #963d34;
    border-radius: 8px;
}

.keterangan {
    color: #81746a;
    font-size: 13px;
}

.foto-lama {
    width: 110px;
    height: 110px;
    object-fit: cover;
    border-radius: 8px;
}

@media (max-width: 600px) {
    .container { padding: 20px; }
    .stok-grid { grid-template-columns: repeat(2, 1fr); }
}
</style>
</head>

<body>
<div class="container">

<h1>Edit Produk</h1>
<p class="keterangan">Ubah informasi produk, warna, dan stok.</p>

<?php if ($pesan !== ""): ?>
    <div class="pesan"><?= htmlspecialchars($pesan) ?></div>
<?php endif; ?>

<form method="POST" enctype="multipart/form-data">
<input type="hidden" name="id" value="<?= (int)$id ?>">
<input type="hidden" name="csrf_token"
       value="<?= htmlspecialchars($_SESSION["csrf_produk"]) ?>">

<label>Kode Produk</label>
<input type="text" name="kode_produk" maxlength="50"
       value="<?= htmlspecialchars($produk["kode_produk"]) ?>" required>

<label>Nama Produk</label>
<input type="text" name="nama_produk" maxlength="150"
       value="<?= htmlspecialchars($produk["nama_produk"]) ?>" required>

<label>Kategori</label>
<input type="text" name="kategori" maxlength="100"
       value="<?= htmlspecialchars($produk["kategori"]) ?>" required>

<label>Deskripsi</label>
<textarea name="deskripsi"><?= htmlspecialchars($produk["deskripsi"] ?? "") ?></textarea>

<label>Harga</label>
<input type="number" name="harga" min="0" step="1"
       value="<?= htmlspecialchars((string)$produk["harga"]) ?>" required>

<label>Foto Produk</label>

<?php if (!empty($produk["foto"])): ?>
    <img class="foto-lama"
         src="../uploads/<?= rawurlencode(basename($produk["foto"])) ?>"
         alt="Foto produk">
<?php endif; ?>

<input type="file" name="foto" accept=".jpg,.jpeg,.png,.webp">
<p class="keterangan">Kosongkan jika tidak ingin mengganti foto. Maksimal 2 MB.</p>

<hr style="margin:25px 0; border:0; border-top:1px solid #eee;">

<h2>Warna dan Stok</h2>
<p class="keterangan">Atur stok untuk setiap ukuran. Kamu juga bisa menambah warna.</p>

<div id="daftar-warna">
<?php $nomor = 0; ?>
<?php foreach ($variasiAwal as $warna => $stokList): ?>
    <div class="warna-card">
        <div class="warna-header">
            <h3>Warna <?= $nomor + 1 ?></h3>
            <button type="button" class="tombol hapus">Hapus</button>
        </div>

        <label>Nama Warna</label>
        <input type="text" name="warna[<?= $nomor ?>]" maxlength="50"
               value="<?= htmlspecialchars($warna) ?>" required>

        <div class="stok-grid">
            <?php foreach ($ukuranList as $ukuran): ?>
                <div>
                    <label>Stok <?= $ukuran ?></label>
                    <input type="number"
                           name="stok[<?= $nomor ?>][<?= $ukuran ?>]"
                           min="0" step="1"
                           value="<?= (int)($stokList[$ukuran] ?? 0) ?>"
                           required>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php $nomor++; ?>
<?php endforeach; ?>
</div>

<button type="button" class="tombol tambah" id="tambahWarna">
    + Tambah Warna
</button>

<button type="submit" class="tombol simpan">Simpan Perubahan</button>
</form>

<p style="margin-top:20px;">
    <a href="daftar_produk.php" style="color:#725847;">
        ← Kembali ke Daftar Produk
    </a>
</p>

</div>

<script>
let nomorWarna = <?= (int)$nomor ?>;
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
               placeholder="Nama warna" required>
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

        Array.from(daftarWarna.children).forEach((kartu, index) => {
            kartu.querySelector("h3").textContent = "Warna " + (index + 1);
        });
    }
});
</script>

</body>
</html>
