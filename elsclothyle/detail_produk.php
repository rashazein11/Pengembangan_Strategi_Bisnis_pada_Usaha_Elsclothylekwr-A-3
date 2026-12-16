<?php
session_start();
require_once "config.php";

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

// Ambil data produk
$stmt = $conn->prepare(
    "SELECT * FROM produk WHERE id = ? AND aktif = 1"
);
$stmt->bind_param("i", $id);
$stmt->execute();

$produk = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$produk) {
    die("Produk tidak ditemukan.");
}

// Ambil seluruh variasi produk
$stmtVariasi = $conn->prepare(
    "SELECT * FROM variasi_produk
     WHERE produk_id = ?
     ORDER BY warna, ukuran"
);
$stmtVariasi->bind_param("i", $id);
$stmtVariasi->execute();

$resultVariasi = $stmtVariasi->get_result();

$variasi = [];

while ($item = $resultVariasi->fetch_assoc()) {
    $variasi[] = [
        'id' => (int) $item['id'],
        'warna' => $item['warna'],
        'ukuran' => $item['ukuran'],
        'stok' => (int) $item['stok']
    ];
}

$stmtVariasi->close();

// Ambil daftar warna
$daftarWarna = [];

foreach ($variasi as $item) {
    if (!in_array($item['warna'], $daftarWarna, true)) {
        $daftarWarna[] = $item['warna'];
    }
}

// Hitung isi keranjang
$totalKeranjang = 0;

if (isset($_SESSION["keranjang"])) {
    foreach ($_SESSION["keranjang"] as $jumlah) {
        $totalKeranjang += $jumlah;
    }
}

// Data variasi untuk JavaScript
$jsonVariasi = json_encode(
    $variasi,
    JSON_HEX_TAG |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_HEX_AMP
);
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        <?= htmlspecialchars($produk['nama_produk']) ?> - Elsclothyle
    </title>

    <style>

        /* =================================
           THEME
        ================================= */

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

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
            --nav: #292824;
            --shadow: 0 8px 25px rgba(0,0,0,.06);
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
                --nav: #151514;
                --shadow: 0 8px 25px rgba(0,0,0,.22);
            }
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background: var(--bg);
            color: var(--text);
            transition: .25s;
        }

        button,
        input {
            font-family: inherit;
        }

        /* =================================
           NAVBAR
        ================================= */

        .navbar {
            min-height: 78px;
            padding: 0 8%;

            display: flex;
            align-items: center;
            justify-content: space-between;

            background: var(--nav);
        }

        .logo {
            color: #FFFFFF;
            font-size: 21px;
            font-weight: bold;
            letter-spacing: 2px;
            text-decoration: none;
        }

        .logo span {
            color: #C2A58B;
        }

        .cart-link {
            padding: 11px 17px;

            background: #8A6B56;
            color: #FFFFFF;

            border-radius: 6px;
            text-decoration: none;
            font-size: 13px;

            transition: .2s;
        }

        .cart-link:hover {
            background: #A88970;
        }

        /* =================================
           PRODUCT CONTAINER
        ================================= */

        .container {
            max-width: 1150px;
            margin: 55px auto;
            padding: 0 25px;

            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 55px;
        }

        /* =================================
           PRODUCT IMAGE
        ================================= */

        .product-image {
            position: sticky;
            top: 25px;
            align-self: start;

            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 10px;
            overflow: hidden;
        }

        .product-image img {
            width: 100%;
            height: 540px;
            display: block;
            object-fit: cover;
        }

        .no-image {
            height: 540px;

            display: flex;
            align-items: center;
            justify-content: center;

            background: var(--soft);
            color: var(--muted);
        }

        /* =================================
           PRODUCT INFORMATION
        ================================= */

        .category {
            color: var(--primary);
            font-size: 13px;
            font-weight: bold;
            margin-bottom: 14px;
        }

        .product-info h1 {
            font-size: 32px;
            line-height: 1.3;
            margin-bottom: 17px;
        }

        .price {
            font-size: 25px;
            font-weight: bold;
            color: var(--primary);
            margin-bottom: 22px;
        }

        .description {
            color: var(--muted);
            font-size: 14px;
            line-height: 1.9;
            margin-bottom: 30px;
        }

        .product-divider {
            border: none;
            border-top: 1px solid var(--border);
            margin: 25px 0;
        }

        /* =================================
           VARIANT SECTION
        ================================= */

        .variant-section {
            margin-bottom: 25px;
        }

        .variant-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 15px;
        }

        .variant-heading h3 {
            font-size: 14px;
            font-weight: 700;
        }

        .selected-label {
            font-size: 12px;
            color: var(--primary);
        }

        /* COLOR OPTIONS */

        .color-options,
        .size-options {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .option-btn {
            min-width: 65px;
            min-height: 42px;

            padding: 10px 17px;

            background: var(--surface);
            color: var(--text);

            border: 1px solid var(--border);
            border-radius: 6px;

            font-size: 13px;
            cursor: pointer;

            transition: .2s;
        }

        .option-btn:hover:not(:disabled) {
            border-color: var(--primary);
            color: var(--primary);
        }

        .option-btn.selected {
            background: rgba(138,107,86,.12);
            color: var(--primary);
            border: 1.5px solid var(--primary);
            font-weight: bold;
        }

        .option-btn:disabled {
            opacity: .35;
            cursor: not-allowed;
            text-decoration: line-through;
        }

        /* =================================
           STOCK INFORMATION
        ================================= */

        .stock-box {
            display: flex;
            align-items: center;
            justify-content: space-between;

            padding: 15px;

            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 7px;

            margin-bottom: 22px;
        }

        .stock-box p {
            color: var(--muted);
            font-size: 12px;
        }

        .stock-value {
            color: var(--primary);
            font-size: 13px;
            font-weight: bold;
        }

        .stock-empty {
            color: #C65D5D;
        }

        /* =================================
           QUANTITY
        ================================= */

        .quantity-heading {
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 12px;
        }

        .quantity-control {
            display: flex;
            align-items: center;

            width: fit-content;

            border: 1px solid var(--border);
            border-radius: 6px;
            overflow: hidden;

            background: var(--surface);
        }

        .quantity-control button {
            width: 43px;
            height: 42px;

            background: var(--soft);
            color: var(--text);

            border: none;
            font-size: 19px;
            cursor: pointer;
        }

        .quantity-control button:hover {
            background: var(--primary);
            color: white;
        }

        .quantity-control input {
            width: 55px;
            height: 42px;

            text-align: center;

            background: var(--surface);
            color: var(--text);

            border: none;
            outline: none;

            font-size: 14px;
        }

        /* =================================
           ADD TO CART
        ================================= */

        .add-cart {
            width: 100%;
            padding: 16px;

            margin-top: 25px;

            background: var(--primary);
            color: #FFFFFF;

            border: none;
            border-radius: 6px;

            font-size: 14px;
            font-weight: bold;

            cursor: pointer;
            transition: .25s;
        }

        .add-cart:hover:not(:disabled) {
            background: var(--primary-hover);
        }

        .add-cart:disabled {
            background: #999;
            cursor: not-allowed;
            opacity: .65;
        }

        .back {
            display: inline-block;
            margin-top: 25px;

            color: var(--primary);
            font-size: 13px;
            text-decoration: none;
        }

        .back:hover {
            text-decoration: underline;
        }

        /* =================================
           RESPONSIVE
        ================================= */

        @media (max-width: 800px) {

            .container {
                grid-template-columns: 1fr;
                gap: 30px;
                margin: 30px auto;
            }

            .product-image {
                position: relative;
                top: 0;
            }

            .product-image img,
            .no-image {
                height: 430px;
            }

        }

        @media (max-width: 480px) {

            .navbar {
                padding: 18px 5%;
            }

            .logo {
                font-size: 17px;
            }

            .container {
                padding: 0 16px;
            }

            .product-image img,
            .no-image {
                height: 350px;
            }

            .product-info h1 {
                font-size: 26px;
            }

            .price {
                font-size: 22px;
            }

            .option-btn {
                min-width: 55px;
                padding: 10px 13px;
            }

        }

    </style>
</head>

<body>

<!-- NAVBAR -->

<header class="navbar">

    <a href="index.php" class="logo">
        ELS<span>CLOTHYLE</span>
    </a>

    <a href="keranjang.php" class="cart-link">
        Keranjang (<?= $totalKeranjang ?>)
    </a>

</header>


<!-- PRODUCT DETAIL -->

<main class="container">

    <!-- IMAGE -->

    <div class="product-image">

        <?php if (!empty($produk['foto'])): ?>

            <img
                src="uploads/<?= htmlspecialchars($produk['foto']) ?>"
                alt="<?= htmlspecialchars($produk['nama_produk']) ?>"
            >

        <?php else: ?>

            <div class="no-image">
                Gambar produk belum tersedia
            </div>

        <?php endif; ?>

    </div>


    <!-- INFORMATION -->

    <div class="product-info">

        <p class="category">
            <?= htmlspecialchars($produk['kategori']) ?>
        </p>

        <h1>
            <?= htmlspecialchars($produk['nama_produk']) ?>
        </h1>

        <p class="price">
            Rp <?= number_format($produk['harga'], 0, ',', '.') ?>
        </p>

        <p class="description">
            <?= nl2br(htmlspecialchars(
                $produk['deskripsi'] ?? 'Belum ada deskripsi produk.'
            )) ?>
        </p>


        <hr class="product-divider">


        <form action="tambah_keranjang.php" method="POST"
              id="formKeranjang">

            <input
                type="hidden"
                name="variasi_id"
                id="variasiId"
                required
            >

            <!-- COLOR -->

            <div class="variant-section">

                <div class="variant-heading">

                    <h3>Pilih Warna</h3>

                    <span class="selected-label" id="warnaTerpilih">
                        Belum dipilih
                    </span>

                </div>

                <div class="color-options" id="pilihanWarna">

                    <?php foreach ($daftarWarna as $warna): ?>

                        <button
                            type="button"
                            class="option-btn color-btn"
                            data-warna="<?= htmlspecialchars($warna, ENT_QUOTES, 'UTF-8') ?>"
                        >
                            <?= htmlspecialchars($warna) ?>
                        </button>

                    <?php endforeach; ?>

                </div>

            </div>


            <!-- SIZE -->

            <div class="variant-section">

                <div class="variant-heading">

                    <h3>Pilih Ukuran</h3>

                    <span class="selected-label" id="ukuranTerpilih">
                        Belum dipilih
                    </span>

                </div>

                <div class="size-options" id="pilihanUkuran">

                    <p style="font-size:12px;color:var(--muted)">
                        Pilih warna terlebih dahulu.
                    </p>

                </div>

            </div>


            <!-- STOCK -->

            <div class="stock-box">

                <p id="infoStok">
                    Stok akan ditampilkan setelah variasi dipilih.
                </p>

                <span class="stock-value" id="statusStok">
                    -
                </span>

            </div>


            <!-- QUANTITY -->

            <h3 class="quantity-heading">
                Jumlah
            </h3>

            <div class="quantity-control">

                <button type="button" id="kurang">−</button>

                <input
                    type="number"
                    name="jumlah"
                    id="jumlah"
                    value="1"
                    min="1"
                    max="1"
                    required
                >

                <button type="button" id="tambah">+</button>

            </div>


            <!-- SUBMIT -->

            <button
                type="submit"
                class="add-cart"
                id="tombolTambah"
                disabled
            >
                Pilih Warna dan Ukuran
            </button>

        </form>


        <a href="index.php" class="back">
            ← Kembali ke Produk
        </a>

    </div>

</main>


<script>

// DATA VARIASI DARI DATABASE

const variasi = <?= $jsonVariasi ?: '[]' ?>;

let warnaAktif = "";
let ukuranAktif = "";
let variasiAktif = null;


// ELEMENT

const warnaContainer = document.getElementById("pilihanWarna");
const ukuranContainer = document.getElementById("pilihanUkuran");

const warnaTerpilih = document.getElementById("warnaTerpilih");
const ukuranTerpilih = document.getElementById("ukuranTerpilih");

const infoStok = document.getElementById("infoStok");
const statusStok = document.getElementById("statusStok");

const variasiId = document.getElementById("variasiId");

const jumlah = document.getElementById("jumlah");
const tombolTambah = document.getElementById("tombolTambah");


// =================================
// PILIH WARNA
// =================================

document.querySelectorAll(".color-btn").forEach(button => {

    button.addEventListener("click", function () {

        warnaAktif = this.dataset.warna;

        ukuranAktif = "";
        variasiAktif = null;

        // Reset tombol warna
        document.querySelectorAll(".color-btn").forEach(btn => {
            btn.classList.remove("selected");
        });

        this.classList.add("selected");

        warnaTerpilih.textContent = warnaAktif;
        ukuranTerpilih.textContent = "Belum dipilih";

        // Tampilkan ukuran sesuai warna
        tampilkanUkuran();

        resetStok();

    });

});


// =================================
// TAMPILKAN UKURAN
// =================================

function tampilkanUkuran() {

    ukuranContainer.innerHTML = "";

    const ukuranTersedia = [
        ...new Set(
            variasi
                .filter(item => item.warna === warnaAktif)
                .map(item => item.ukuran)
        )
    ];

    if (ukuranTersedia.length === 0) {

        ukuranContainer.innerHTML =
            '<p style="font-size:12px;color:var(--muted)">Tidak ada ukuran tersedia.</p>';

        return;
    }

    ukuranTersedia.forEach(ukuran => {

        const item = variasi.find(v =>
            v.warna === warnaAktif &&
            v.ukuran === ukuran
        );

        const button = document.createElement("button");

        button.type = "button";
        button.className = "option-btn size-btn";
        button.textContent = ukuran;

        // Ukuran tanpa stok tidak bisa dipilih
        if (!item || item.stok <= 0) {

            button.disabled = true;
            button.title = "Stok habis";

        }

        button.addEventListener("click", function () {

            pilihUkuran(ukuran);

        });

        ukuranContainer.appendChild(button);

    });

}


// =================================
// PILIH UKURAN
// =================================

function pilihUkuran(ukuran) {

    ukuranAktif = ukuran;

    variasiAktif = variasi.find(item =>
        item.warna === warnaAktif &&
        item.ukuran === ukuranAktif
    );

    if (!variasiAktif || variasiAktif.stok <= 0) {

        resetStok();
        return;

    }

    // Reset tombol ukuran
    document.querySelectorAll(".size-btn").forEach(button => {

        button.classList.remove("selected");

        if (button.textContent === ukuran) {
            button.classList.add("selected");
        }

    });

    ukuranTerpilih.textContent = ukuranAktif;

    // Kirim ID variasi yang benar
    variasiId.value = variasiAktif.id;

    // Tampilkan stok
    infoStok.textContent = "Stok tersedia";
    statusStok.textContent = variasiAktif.stok + " pcs";

    statusStok.classList.remove("stock-empty");

    // Atur jumlah maksimal
    jumlah.value = 1;
    jumlah.min = 1;
    jumlah.max = variasiAktif.stok;

    tombolTambah.disabled = false;
    tombolTambah.textContent = "Tambah ke Keranjang";

}


// =================================
// RESET STOK
// =================================

function resetStok() {

    variasiAktif = null;

    variasiId.value = "";

    infoStok.textContent =
        "Pilih ukuran untuk melihat stok.";

    statusStok.textContent = "-";
    statusStok.classList.remove("stock-empty");

    jumlah.value = 1;
    jumlah.max = 1;

    tombolTambah.disabled = true;
    tombolTambah.textContent = "Pilih Warna dan Ukuran";

}


// =================================
// QUANTITY CONTROL
// =================================

document.getElementById("kurang").addEventListener("click", function () {

    let nilai = parseInt(jumlah.value) || 1;

    if (nilai > 1) {
        jumlah.value = nilai - 1;
    }

});


document.getElementById("tambah").addEventListener("click", function () {

    if (!variasiAktif) return;

    let nilai = parseInt(jumlah.value) || 1;

    if (nilai < variasiAktif.stok) {
        jumlah.value = nilai + 1;
    }

});


jumlah.addEventListener("input", function () {

    if (!variasiAktif) {
        this.value = 1;
        return;
    }

    let nilai = parseInt(this.value);

    if (isNaN(nilai) || nilai < 1) {
        this.value = 1;
    }

    if (nilai > variasiAktif.stok) {
        this.value = variasiAktif.stok;
    }

});


// =================================
// VALIDASI SEBELUM SUBMIT
// =================================

document.getElementById("formKeranjang").addEventListener("submit", function(e) {

    if (
        !variasiAktif ||
        !variasiId.value ||
        parseInt(jumlah.value) < 1 ||
        parseInt(jumlah.value) > variasiAktif.stok
    ) {

        e.preventDefault();

        alert("Silakan pilih warna, ukuran, dan jumlah yang valid.");

    }

});

</script>

</body>
</html>
