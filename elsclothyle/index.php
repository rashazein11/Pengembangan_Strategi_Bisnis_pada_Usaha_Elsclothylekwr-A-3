<?php
session_start();
require_once "config.php";

// Mengambil produk aktif
$query = "SELECT * FROM produk WHERE aktif = 1 ORDER BY dibuat_pada DESC";
$result = $conn->query($query);

// Menghitung jumlah barang di keranjang
$totalKeranjang = 0;

if (isset($_SESSION["keranjang"])) {
    foreach ($_SESSION["keranjang"] as $jumlah) {
        $totalKeranjang += (int) $jumlah;
    }
}

// Mengecek status login pelanggan
$sudahLogin = isset($_SESSION["pelanggan_id"]);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Elsclothyle | Fashion Store</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

    <!-- NAVBAR -->
    <header class="navbar">

        <a href="index.php" class="logo">
            ELS<span>CLOTHYLE</span>
        </a>

        <nav>
            <a href="index.php">Beranda</a>
            <a href="#produk">Produk</a>
            <a href="#tentang">Tentang Kami</a>
        </nav>

        <div class="nav-actions">

            <a href="keranjang.php" class="cart">
                Keranjang (<?= $totalKeranjang ?>)
            </a>

            <?php if ($sudahLogin): ?>
                <a href="akun.php" class="cart account-btn">
                    Akun Saya
                </a>
            <?php else: ?>
                <a href="login_pelanggan.php" class="cart account-btn">
                    Masuk
                </a>
            <?php endif; ?>

        </div>

    </header>

    <!-- HERO -->
    <section class="hero">
        <div class="hero-content">

            <p class="subtitle">NEW COLLECTION</p>

            <h1>Discover Your<br>Own Style.</h1>

            <p>
                Temukan pilihan fashion terbaik untuk
                melengkapi gaya sehari-harimu.
            </p>

            <a href="#produk" class="btn">
                Belanja Sekarang
            </a>

        </div>
    </section>

    <!-- PRODUCTS -->
    <section class="products" id="produk">

        <div class="section-heading">
            <p class="subtitle">OUR COLLECTION</p>
            <h2>Produk Terbaru</h2>
            <p>Pilihan fashion terbaik dari Elsclothyle.</p>
        </div>

        <div class="product-list">

            <?php if ($result && $result->num_rows > 0): ?>

                <?php while ($produk = $result->fetch_assoc()): ?>

                    <div class="product-card">

                        <?php if (!empty($produk['foto'])): ?>

                            <img
                                src="uploads/<?= htmlspecialchars($produk['foto'], ENT_QUOTES, 'UTF-8') ?>"
                                alt="<?= htmlspecialchars($produk['nama_produk'], ENT_QUOTES, 'UTF-8') ?>"
                            >

                        <?php else: ?>

                            <div class="no-image">
                                No Image
                            </div>

                        <?php endif; ?>

                        <div class="product-info">

                            <p class="category">
                                <?= htmlspecialchars($produk['kategori'], ENT_QUOTES, 'UTF-8') ?>
                            </p>

                            <h3>
                                <?= htmlspecialchars($produk['nama_produk'], ENT_QUOTES, 'UTF-8') ?>
                            </h3>

                            <p class="price">
                                Rp <?= number_format($produk['harga'], 0, ',', '.') ?>
                            </p>

                            <a
                                href="detail_produk.php?id=<?= (int) $produk['id'] ?>"
                                class="detail-btn"
                            >
                                Lihat Detail
                            </a>

                        </div>

                    </div>

                <?php endwhile; ?>

            <?php else: ?>

                <p class="empty-product">
                    Belum ada produk. Produk akan segera hadir!
                </p>

            <?php endif; ?>

        </div>

    </section>

    <!-- ABOUT -->
    <section class="about" id="tentang">

        <h2>About Elsclothyle</h2>

        <p>
            Elsclothyle hadir untuk memberikan pilihan fashion
            yang stylish dan nyaman untuk setiap kesempatan.
        </p>

    </section>

    <!-- FOOTER -->
    <footer>
        <p>
            &copy; <?= date('Y') ?> Elsclothyle. All Rights Reserved.
        </p>
    </footer>

</body>
</html>
