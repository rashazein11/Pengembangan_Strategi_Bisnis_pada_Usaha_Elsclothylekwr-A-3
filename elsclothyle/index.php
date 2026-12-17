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

// Media sosial Elsclothyle
$instagram = "https://www.instagram.com/elsclothyle";
$tiktok = "https://www.tiktok.com/@elsclothyle";
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Elsclothyle | Fashion Store</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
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
        <a href="#kontak">Kontak</a>
    </nav>

    <div class="nav-actions">

        <a href="keranjang.php" class="cart">
            <i class="fa-solid fa-bag-shopping"></i>
            Keranjang (<?= $totalKeranjang ?>)
        </a>

        <?php if ($sudahLogin): ?>
            <a href="akun.php" class="cart account-btn">
                <i class="fa-regular fa-user"></i> Akun Saya
            </a>
        <?php else: ?>
            <a href="login_pelanggan.php" class="cart account-btn">
                <i class="fa-regular fa-user"></i> Masuk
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
            Tampil percaya diri dengan gaya yang kamu sukai.
        </p>

        <a href="#produk" class="btn">
            Belanja Sekarang
            <i class="fa-solid fa-arrow-right"></i>
        </a>

    </div>

</section>


<!-- PRODUCTS -->
<section class="products" id="produk">

    <div class="section-heading">

        <p class="subtitle">OUR COLLECTION</p>

        <h2>Produk Terbaru</h2>

        <p>
            Pilihan fashion terbaik dari Elsclothyle.
            Temukan gaya favoritmu di sini.
        </p>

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
                            <i class="fa-regular fa-image"></i>
                            <p>No Image</p>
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
                            <i class="fa-solid fa-arrow-right"></i>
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

    <div class="about-content">

        <p class="subtitle">GET TO KNOW US</p>

        <h2>About Elsclothyle</h2>

        <p>
            Elsclothyle hadir untuk memberikan pilihan fashion
            yang stylish dan nyaman untuk setiap kesempatan.
            Kami percaya bahwa setiap orang memiliki gaya
            unik yang bisa menjadi cara untuk mengekspresikan diri.
        </p>

        <a href="#produk" class="about-btn">
            Explore Collection
        </a>

    </div>

</section>


<!-- SOCIAL MEDIA -->
<section class="social-section" id="kontak">

    <p class="subtitle">STAY CONNECTED</p>

    <h2>Let's Be Friends!</h2>

    <p>
        Ikuti media sosial Elsclothyle untuk mendapatkan
        informasi produk terbaru dan penawaran menarik.
    </p>

    <div class="social-links">

        <a href="<?= htmlspecialchars($instagram) ?>"
           target="_blank"
           rel="noopener noreferrer"
           class="social-item instagram">

            <i class="fa-brands fa-instagram"></i>

            <span>Instagram</span>

            <small>@elsclothyle</small>

        </a>

        <a href="<?= htmlspecialchars($tiktok) ?>"
           target="_blank"
           rel="noopener noreferrer"
           class="social-item tiktok">

            <i class="fa-brands fa-tiktok"></i>

            <span>TikTok</span>

            <small>@elsclothyle</small>

        </a>

    </div>

</section>


<!-- FOOTER -->
<footer class="footer">

    <div class="footer-content">

        <div class="footer-brand">

            <a href="index.php" class="logo">
                ELS<span>CLOTHYLE</span>
            </a>

            <p>
                Your Style, Your Story.
                Temukan gaya terbaikmu bersama Elsclothyle.
            </p>

        </div>

        <div class="footer-menu">

            <h3>Quick Links</h3>

            <a href="index.php">Beranda</a>
            <a href="#produk">Produk</a>
            <a href="#tentang">Tentang Kami</a>
            <a href="#kontak">Kontak</a>

        </div>

        <div class="footer-social">

            <h3>Follow Us</h3>

            <div class="footer-icons">

                <a href="<?= htmlspecialchars($instagram) ?>"
                   target="_blank"
                   rel="noopener noreferrer"
                   aria-label="Instagram">
                    <i class="fa-brands fa-instagram"></i>
                </a>

                <a href="<?= htmlspecialchars($tiktok) ?>"
                   target="_blank"
                   rel="noopener noreferrer"
                   aria-label="TikTok">
                    <i class="fa-brands fa-tiktok"></i>
                </a>

            </div>

        </div>

    </div>

    <div class="footer-bottom">

        <p>
            &copy; <?= date('Y') ?> Elsclothyle.
            All Rights Reserved.
        </p>

        <p>Made with care for your everyday style.</p>

    </div>

</footer>

</body>
</html>
