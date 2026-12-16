<?php
session_start();
require_once "config.php";

if (!isset($_SESSION["keranjang"])) {
    $_SESSION["keranjang"] = [];
}

// Token keamanan form
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$pesan = "";

// ======================================
// HAPUS BARANG
// ======================================

if (isset($_POST["hapus"])) {

    if (!hash_equals(
        $_SESSION["csrf_token"],
        $_POST["csrf_token"] ?? ""
    )) {
        die("Permintaan tidak valid.");
    }

    $variasiId = (int) $_POST["hapus"];

    unset($_SESSION["keranjang"][$variasiId]);

    $_SESSION["pesan_keranjang"] = "Produk berhasil dihapus dari keranjang.";

    header("Location: keranjang.php");
    exit;
}


// ======================================
// UPDATE JUMLAH
// ======================================

if (isset($_POST["update"])) {

    if (!hash_equals(
        $_SESSION["csrf_token"],
        $_POST["csrf_token"] ?? ""
    )) {
        die("Permintaan tidak valid.");
    }

    foreach (($_POST["jumlah"] ?? []) as $id => $jumlah) {

        $id = (int) $id;
        $jumlah = (int) $jumlah;

        if (!isset($_SESSION["keranjang"][$id])) {
            continue;
        }

        $stmt = $conn->prepare(
            "SELECT stok FROM variasi_produk WHERE id = ?"
        );

        $stmt->bind_param("i", $id);
        $stmt->execute();

        $dataStok = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$dataStok || $dataStok["stok"] <= 0) {
            unset($_SESSION["keranjang"][$id]);
            $pesan = "Produk yang stoknya habis telah dihapus.";
            continue;
        }

        if ($jumlah <= 0) {
            unset($_SESSION["keranjang"][$id]);
            continue;
        }

        if ($jumlah > $dataStok["stok"]) {
            $jumlah = (int) $dataStok["stok"];
            $pesan = "Jumlah disesuaikan dengan stok yang tersedia.";
        }

        $_SESSION["keranjang"][$id] = $jumlah;
    }

    if ($pesan !== "") {
        $_SESSION["pesan_keranjang"] = $pesan;
    }

    header("Location: keranjang.php");
    exit;
}


// ======================================
// PESAN NOTIFIKASI
// ======================================

if (isset($_SESSION["pesan_keranjang"])) {

    $pesan = $_SESSION["pesan_keranjang"];

    unset($_SESSION["pesan_keranjang"]);
}


// ======================================
// AMBIL DATA KERANJANG
// ======================================

$items = [];
$total = 0;

foreach ($_SESSION["keranjang"] as $variasiId => $jumlah) {

    $stmt = $conn->prepare(
        "SELECT
            v.id AS variasi_id,
            v.ukuran,
            v.warna,
            v.stok,
            p.id AS produk_id,
            p.nama_produk,
            p.harga,
            p.foto
         FROM variasi_produk v
         JOIN produk p ON p.id = v.produk_id
         WHERE v.id = ? AND p.aktif = 1"
    );

    $stmt->bind_param("i", $variasiId);
    $stmt->execute();

    $item = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$item || $item["stok"] <= 0) {

        unset($_SESSION["keranjang"][$variasiId]);
        continue;
    }

    if ($jumlah > $item["stok"]) {

        $jumlah = (int) $item["stok"];

        $_SESSION["keranjang"][$variasiId] = $jumlah;
    }

    $item["jumlah"] = $jumlah;

    $item["subtotal"] = $item["harga"] * $jumlah;

    $total += $item["subtotal"];

    $items[] = $item;
}

$totalBarang = array_sum($_SESSION["keranjang"]);

?>

<!DOCTYPE html>
<html lang="id">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Keranjang Belanja - Elsclothyle</title>

<style>

/* =====================================
   THEME
===================================== */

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

    --danger: #A34E4E;
    --danger-soft: #F5E8E6;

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

        --danger: #D58A83;
        --danger-soft: #402B29;

        --shadow: 0 8px 25px rgba(0,0,0,.22);
    }

}


/* =====================================
   BODY
===================================== */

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


/* =====================================
   NAVBAR
===================================== */

.navbar {

    min-height: 75px;

    padding: 0 8%;

    background: var(--nav);

    display: flex;
    align-items: center;
    justify-content: space-between;
}

.logo {

    color: white;

    font-size: 21px;
    font-weight: bold;

    letter-spacing: 2px;

    text-decoration: none;
}

.logo span {
    color: #C2A58B;
}

.nav-links {
    display: flex;
    gap: 20px;
    align-items: center;
}

.nav-links a {

    color: white;

    font-size: 13px;
    text-decoration: none;
}

.nav-links a:hover {
    color: #C2A58B;
}


/* =====================================
   CONTAINER
===================================== */

.container {

    max-width: 1150px;

    margin: 45px auto;

    padding: 0 25px;
}

.page-heading {
    margin-bottom: 30px;
}

.page-heading h1 {

    font-size: 27px;

    margin-bottom: 8px;
}

.page-heading p {

    color: var(--muted);

    font-size: 13px;
}


/* =====================================
   NOTIFICATION
===================================== */

.notification {

    padding: 15px 18px;

    margin-bottom: 20px;

    background: var(--soft);

    border: 1px solid var(--border);

    border-radius: 7px;

    color: var(--text);

    font-size: 13px;
}


/* =====================================
   CART LAYOUT
===================================== */

.cart-layout {

    display: grid;

    grid-template-columns: 1fr 320px;

    gap: 25px;

    align-items: start;
}


/* =====================================
   CART ITEM
===================================== */

.cart-list {

    display: flex;
    flex-direction: column;

    gap: 15px;
}

.item {

    display: flex;

    gap: 20px;

    padding: 20px;

    background: var(--surface);

    border: 1px solid var(--border);

    border-radius: 9px;

    box-shadow: var(--shadow);

}

.item img {

    width: 120px;
    height: 135px;

    object-fit: cover;

    border-radius: 6px;

    background: var(--soft);
}

.no-image {

    width: 120px;
    height: 135px;

    display: flex;
    align-items: center;
    justify-content: center;

    background: var(--soft);

    color: var(--muted);

    border-radius: 6px;

    font-size: 12px;
}

.item-info {
    flex: 1;
    min-width: 0;
}

.item-info h3 {

    font-size: 16px;

    margin-bottom: 12px;
}

.variant-info {

    display: flex;
    flex-wrap: wrap;

    gap: 8px;

    margin-bottom: 12px;
}

.variant-tag {

    padding: 6px 10px;

    background: var(--soft);

    border-radius: 4px;

    color: var(--text);

    font-size: 11px;
}

.item-price {

    font-size: 13px;

    color: var(--muted);

    margin-bottom: 12px;
}


/* =====================================
   QUANTITY
===================================== */

.quantity-label {

    display: block;

    color: var(--muted);

    font-size: 12px;

    margin-bottom: 8px;
}

.quantity-control {

    display: flex;

    width: fit-content;

    border: 1px solid var(--border);

    border-radius: 5px;

    overflow: hidden;
}

.quantity-control button {

    width: 35px;
    height: 35px;

    border: none;

    background: var(--soft);

    color: var(--text);

    font-size: 17px;

    cursor: pointer;
}

.quantity-control input {

    width: 45px;
    height: 35px;

    border: none;

    outline: none;

    text-align: center;

    background: var(--surface);

    color: var(--text);

    font-size: 13px;
}

.quantity-control button:hover {
    background: var(--primary);
    color: white;
}


/* =====================================
   ITEM FOOTER
===================================== */

.item-footer {

    display: flex;

    align-items: center;
    justify-content: space-between;

    gap: 12px;

    margin-top: 15px;
}

.subtotal {

    font-size: 13px;

    color: var(--muted);
}

.subtotal strong {

    display: block;

    color: var(--primary);

    font-size: 15px;

    margin-top: 5px;
}

.delete-btn {

    padding: 8px 12px;

    border: 1px solid var(--danger);

    background: transparent;

    color: var(--danger);

    border-radius: 5px;

    font-size: 11px;

    cursor: pointer;

    transition: .2s;
}

.delete-btn:hover {

    background: var(--danger);

    color: white;
}


/* =====================================
   SUMMARY
===================================== */

.summary {

    padding: 25px;

    background: var(--surface);

    border: 1px solid var(--border);

    border-radius: 9px;

    box-shadow: var(--shadow);

    position: sticky;
    top: 25px;
}

.summary h2 {

    font-size: 18px;

    margin-bottom: 22px;
}

.summary-row {

    display: flex;

    justify-content: space-between;

    gap: 10px;

    margin-bottom: 17px;

    color: var(--muted);

    font-size: 13px;
}

.summary-total {

    padding-top: 17px;

    border-top: 1px solid var(--border);

    margin-top: 17px;
}

.summary-total strong {

    color: var(--primary);

    font-size: 19px;
}

.checkout-btn {

    display: block;

    width: 100%;

    margin-top: 22px;

    padding: 15px;

    background: var(--primary);

    color: white;

    border: none;

    border-radius: 5px;

    font-size: 13px;

    font-weight: bold;

    text-align: center;

    text-decoration: none;

    cursor: pointer;

    transition: .2s;
}

.checkout-btn:hover {
    background: var(--primary-hover);
}


/* =====================================
   BUTTONS
===================================== */

.update-btn {

    padding: 13px 18px;

    background: var(--soft);

    border: 1px solid var(--border);

    color: var(--text);

    border-radius: 5px;

    font-size: 12px;

    cursor: pointer;

    margin-top: 15px;
}

.update-btn:hover {
    border-color: var(--primary);
    color: var(--primary);
}

.back-link {

    display: inline-block;

    margin-top: 25px;

    color: var(--primary);

    font-size: 13px;

    text-decoration: none;
}

.back-link:hover {
    text-decoration: underline;
}


/* =====================================
   EMPTY CART
===================================== */

.empty-cart {

    padding: 65px 20px;

    text-align: center;

    background: var(--surface);

    border: 1px solid var(--border);

    border-radius: 9px;

}

.empty-cart h2 {

    font-size: 20px;

    margin-bottom: 12px;
}

.empty-cart p {

    color: var(--muted);

    font-size: 13px;

    margin-bottom: 22px;
}

.shop-btn {

    display: inline-block;

    padding: 13px 22px;

    background: var(--primary);

    color: white;

    border-radius: 5px;

    text-decoration: none;

    font-size: 13px;
}


/* =====================================
   RESPONSIVE
===================================== */

@media (max-width: 850px) {

    .cart-layout {
        grid-template-columns: 1fr;
    }

    .summary {
        position: static;
    }

}

@media (max-width: 550px) {

    .navbar {
        padding: 0 5%;
    }

    .logo {
        font-size: 17px;
    }

    .container {
        padding: 0 15px;
        margin: 30px auto;
    }

    .item {
        gap: 12px;
        padding: 13px;
    }

    .item img,
    .no-image {
        width: 85px;
        height: 105px;
    }

    .item-info h3 {
        font-size: 14px;
    }

    .item-footer {
        align-items: flex-start;
        flex-direction: column;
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

    <div class="nav-links">

        <a href="index.php">Belanja</a>

    </div>

</header>


<!-- MAIN -->

<main class="container">

    <div class="page-heading">

        <h1>Keranjang Belanja</h1>

        <p>Periksa kembali produk dan variasi pilihanmu sebelum checkout.</p>

    </div>


    <?php if ($pesan !== ""): ?>

        <div class="notification">
            <?= htmlspecialchars($pesan) ?>
        </div>

    <?php endif; ?>


    <?php if (count($items) > 0): ?>


        <div class="cart-layout">


            <!-- CART ITEMS -->

            <div class="cart-list">

                <form method="POST" id="cartForm">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
                    >

                    <?php foreach ($items as $item): ?>

                        <div class="item">

                            <?php if (!empty($item["foto"])): ?>

                                <img
                                    src="uploads/<?= htmlspecialchars($item["foto"]) ?>"
                                    alt="<?= htmlspecialchars($item["nama_produk"]) ?>"
                                >

                            <?php else: ?>

                                <div class="no-image">
                                    No Image
                                </div>

                            <?php endif; ?>


                            <div class="item-info">

                                <h3>
                                    <?= htmlspecialchars($item["nama_produk"]) ?>
                                </h3>


                                <div class="variant-info">

                                    <span class="variant-tag">
                                        Warna: <?= htmlspecialchars($item["warna"]) ?>
                                    </span>

                                    <span class="variant-tag">
                                        Ukuran: <?= htmlspecialchars($item["ukuran"]) ?>
                                    </span>

                                </div>


                                <p class="item-price">

                                    Rp <?= number_format($item["harga"], 0, ",", ".") ?>

                                </p>


                                <label class="quantity-label">
                                    Jumlah barang
                                </label>


                                <div class="quantity-control">

                                    <button
                                        type="button"
                                        onclick="ubahJumlah(this, -1)"
                                    >
                                        −
                                    </button>

                                    <input
                                        type="number"
                                        name="jumlah[<?= $item["variasi_id"] ?>]"
                                        value="<?= $item["jumlah"] ?>"
                                        min="1"
                                        max="<?= $item["stok"] ?>"
                                    >

                                    <button
                                        type="button"
                                        onclick="ubahJumlah(this, 1)"
                                    >
                                        +
                                    </button>

                                </div>


                                <div class="item-footer">

                                    <div class="subtotal">

                                        Subtotal

                                        <strong>
                                            Rp <?= number_format($item["subtotal"], 0, ",", ".") ?>
                                        </strong>

                                    </div>


                                    <button
                                        type="submit"
                                        name="hapus"
                                        value="<?= $item["variasi_id"] ?>"
                                        class="delete-btn"
                                        formnovalidate
                                        onclick="return confirm('Yakin ingin menghapus produk ini dari keranjang?')"
                                    >
                                        Hapus Produk
                                    </button>

                                </div>

                            </div>

                        </div>

                    <?php endforeach; ?>


                    <button
                        type="submit"
                        name="update"
                        class="update-btn"
                    >
                        Perbarui Keranjang
                    </button>

                </form>

            </div>


            <!-- SUMMARY -->

            <aside class="summary">

                <h2>Ringkasan Belanja</h2>


                <div class="summary-row">

                    <span>Total Barang</span>

                    <strong>
                        <?= $totalBarang ?>
                    </strong>

                </div>


                <div class="summary-row">

                    <span>Jumlah Variasi</span>

                    <strong>
                        <?= count($items) ?>
                    </strong>

                </div>


                <div class="summary-row summary-total">

                    <span>Total Harga</span>

                    <strong>
                        Rp <?= number_format($total, 0, ",", ".") ?>
                    </strong>

                </div>


                <a href="checkout.php" class="checkout-btn">
                    Lanjut Checkout
                </a>

            </aside>


        </div>


    <?php else: ?>


        <div class="empty-cart">

            <h2>Keranjang Masih Kosong</h2>

            <p>
                Belum ada produk yang ditambahkan ke keranjang.
            </p>

            <a href="index.php" class="shop-btn">
                Mulai Belanja
            </a>

        </div>


    <?php endif; ?>


    <a href="index.php" class="back-link">
        ← Kembali Belanja
    </a>

</main>


<script>

// ======================================
// UBAH JUMLAH BARANG
// ======================================

function ubahJumlah(button, perubahan) {

    const input = button.parentElement.querySelector("input");

    const min = parseInt(input.min) || 1;
    const max = parseInt(input.max) || 1;

    let nilai = parseInt(input.value) || min;

    nilai += perubahan;

    if (nilai < min) nilai = min;
    if (nilai > max) nilai = max;

    input.value = nilai;

}

</script>

</body>
</html>
