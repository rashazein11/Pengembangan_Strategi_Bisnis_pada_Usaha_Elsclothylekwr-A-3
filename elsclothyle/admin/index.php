<?php
require_once "auth.php";
require_once "../config.php";

// Statistik dashboard
$queryProduk = $conn->query("SELECT COUNT(*) AS total FROM produk");
$totalProduk = $queryProduk->fetch_assoc()['total'];

$queryStok = $conn->query("SELECT SUM(stok) AS total FROM variasi_produk");
$totalStok = $queryStok->fetch_assoc()['total'] ?? 0;

$queryKategori = $conn->query("SELECT COUNT(DISTINCT kategori) AS total FROM produk");
$totalKategori = $queryKategori->fetch_assoc()['total'];

$queryPesanan = $conn->query("SELECT COUNT(*) AS total FROM pesanan");
$totalPesanan = $queryPesanan->fetch_assoc()['total'];
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard Admin - Elsclothyle</title>

    <style>
        /* =================================
           RESET & THEME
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
            --surface-soft: #E5DDD2;

            --primary: #8A6B56;
            --primary-hover: #735642;
            --accent: #C2A58B;

            --text: #292824;
            --muted: #706961;

            --sidebar: #292824;
            --sidebar-text: #F7F4EF;
            --sidebar-muted: #B7ADA2;

            --border: #D8CFC3;
            --shadow: 0 8px 25px rgba(41, 40, 36, .06);
        }

        @media (prefers-color-scheme: dark) {
            :root {
                color-scheme: dark;

                --bg: #1C1B19;
                --surface: #292724;
                --surface-soft: #34302B;

                --primary: #C2A58B;
                --primary-hover: #D4B99F;
                --accent: #B99A7D;

                --text: #F2EEE8;
                --muted: #C0B7AC;

                --sidebar: #151514;
                --sidebar-text: #F5F0E8;
                --sidebar-muted: #AFA59A;

                --border: #494239;
                --shadow: 0 8px 25px rgba(0, 0, 0, .22);
            }
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            transition: background .25s, color .25s;
        }

        a {
            -webkit-tap-highlight-color: transparent;
        }

        /* =================================
           SIDEBAR
        ================================= */

        .sidebar {
            width: 250px;
            height: 100vh;

            position: fixed;
            top: 0;
            left: 0;

            padding: 30px 20px;

            display: flex;
            flex-direction: column;

            background: var(--sidebar);
            color: var(--sidebar-text);

            z-index: 100;
        }

        .brand {
            font-size: 21px;
            font-weight: 700;
            letter-spacing: 2px;

            margin-bottom: 48px;
            padding-left: 5px;

            color: var(--sidebar-text);
        }

        .brand span {
            color: var(--accent);
        }

        .menu-label {
            color: var(--sidebar-muted);

            font-size: 10px;
            font-weight: 600;
            letter-spacing: 1.8px;

            margin: 0 12px 14px;
        }

        .sidebar-menu {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }

        .sidebar a {
            display: flex;
            align-items: center;
            gap: 12px;

            padding: 13px 14px;

            color: var(--sidebar-text);
            text-decoration: none;

            font-size: 13px;
            border-radius: 7px;

            transition: .2s ease;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background: var(--primary);
            color: #FFFFFF;
        }

        .sidebar a svg {
            width: 18px;
            height: 18px;
            flex-shrink: 0;
        }

        .sidebar-other {
            margin-top: 32px;
        }

        .sidebar-bottom {
            margin-top: auto;
        }

        .sidebar .logout {
            background: rgba(255,255,255,.08);
        }

        .sidebar .logout:hover {
            background: #934D4D;
        }

        /* =================================
           MAIN CONTENT
        ================================= */

        .main {
            margin-left: 250px;
            padding: 38px 40px;
            min-height: 100vh;
        }

        /* =================================
           TOPBAR
        ================================= */

        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;

            gap: 20px;
            margin-bottom: 35px;
        }

        .page-title h1 {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 9px;
            letter-spacing: -.5px;
        }

        .page-title p {
            font-size: 13px;
            color: var(--muted);
            line-height: 1.6;
        }

        .admin-badge {
            display: flex;
            align-items: center;
            gap: 10px;

            padding: 11px 16px;

            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;

            font-size: 12px;
            color: var(--text);
        }

        .admin-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #8B9D78;
        }

        /* =================================
           SECTION HEADING
        ================================= */

        .section-title {
            display: flex;
            align-items: center;
            justify-content: space-between;

            margin-bottom: 17px;
        }

        .section-title h2 {
            font-size: 16px;
            font-weight: 700;
        }

        .section-title span {
            color: var(--muted);
            font-size: 12px;
        }

        /* =================================
           STATISTICS CARDS
        ================================= */

        .cards {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 18px;
        }

        .card {
            position: relative;
            overflow: hidden;

            padding: 23px 21px;

            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 10px;

            box-shadow: var(--shadow);

            transition: transform .25s, box-shadow .25s;
        }

        .card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 28px rgba(41,40,36,.10);
        }

        .card-top {
            display: flex;
            align-items: center;
            justify-content: space-between;

            margin-bottom: 23px;
        }

        .card-icon {
            width: 43px;
            height: 43px;

            display: flex;
            align-items: center;
            justify-content: center;

            background: var(--surface-soft);
            color: var(--primary);

            border-radius: 9px;
        }

        .card-icon svg {
            width: 21px;
            height: 21px;
        }

        .card-label {
            font-size: 12px;
            color: var(--muted);
            margin-bottom: 10px;
        }

        .card-value {
            font-size: 30px;
            font-weight: 700;
            color: var(--text);
        }

        .card-description {
            font-size: 11px;
            color: var(--muted);
            margin-top: 7px;
        }

        /* =================================
           WELCOME PANEL
        ================================= */

        .welcome {
            position: relative;
            overflow: hidden;

            display: flex;
            align-items: center;
            justify-content: space-between;

            gap: 25px;

            margin-top: 28px;
            padding: 30px;

            background: var(--surface-soft);
            border: 1px solid var(--border);
            border-radius: 11px;
        }

        .welcome-content {
            max-width: 580px;
            position: relative;
            z-index: 1;
        }

        .welcome-tag {
            display: inline-block;

            padding: 7px 11px;
            margin-bottom: 16px;

            background: var(--surface);
            color: var(--primary);

            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1.3px;

            border-radius: 4px;
        }

        .welcome h2 {
            font-size: 21px;
            margin-bottom: 12px;
        }

        .welcome p {
            color: var(--muted);
            font-size: 13px;
            line-height: 1.8;
        }

        .welcome-decoration {
            width: 110px;
            height: 110px;
            flex-shrink: 0;

            display: flex;
            align-items: center;
            justify-content: center;

            background: rgba(138,107,86,.12);
            color: var(--primary);

            border-radius: 50%;
        }

        .welcome-decoration svg {
            width: 53px;
            height: 53px;
        }

        /* =================================
           QUICK ACCESS
        ================================= */

        .quick-section {
            margin-top: 32px;
        }

        .quick-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
        }

        .quick-card {
            display: flex;
            align-items: center;
            gap: 14px;

            padding: 19px;

            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 9px;

            color: var(--text);
            text-decoration: none;

            transition: .2s ease;
        }

        .quick-card:hover {
            transform: translateY(-3px);
            border-color: var(--primary);
            box-shadow: var(--shadow);
        }

        .quick-icon {
            width: 42px;
            height: 42px;
            flex-shrink: 0;

            display: flex;
            align-items: center;
            justify-content: center;

            background: var(--surface-soft);
            color: var(--primary);

            border-radius: 8px;
        }

        .quick-icon svg {
            width: 20px;
            height: 20px;
        }

        .quick-info h3 {
            font-size: 12px;
            margin-bottom: 5px;
        }

        .quick-info p {
            font-size: 11px;
            color: var(--muted);
        }

        .quick-arrow {
            margin-left: auto;
            color: var(--muted);
            font-size: 19px;
        }

        /* =================================
           FOOTER
        ================================= */

        .dashboard-footer {
            margin-top: 40px;
            padding-top: 20px;

            border-top: 1px solid var(--border);

            color: var(--muted);
            font-size: 11px;
            text-align: center;
        }

        /* =================================
           TABLET
        ================================= */

        @media (max-width: 1150px) {
            .cards {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .quick-grid {
                grid-template-columns: 1fr;
            }
        }

        /* =================================
           MOBILE
        ================================= */

        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;

                padding: 20px;
            }

            .brand {
                margin-bottom: 22px;
            }

            .sidebar-menu {
                flex-direction: row;
                flex-wrap: wrap;
                gap: 5px;
            }

            .sidebar a {
                padding: 11px;
                font-size: 12px;
            }

            .sidebar-other {
                margin-top: 15px;
            }

            .sidebar-bottom {
                margin-top: 15px;
            }

            .main {
                margin-left: 0;
                padding: 25px 20px;
            }

            .topbar {
                align-items: flex-start;
                flex-direction: column;
            }

            .welcome-decoration {
                display: none;
            }
        }

        @media (max-width: 480px) {
            .cards {
                grid-template-columns: 1fr;
            }

            .main {
                padding: 22px 15px;
            }

            .page-title h1 {
                font-size: 24px;
            }

            .card {
                padding: 20px;
            }

            .welcome {
                padding: 23px;
            }

            .quick-card {
                padding: 15px;
            }
        }

    </style>
</head>

<body>

    <!-- SIDEBAR -->

    <aside class="sidebar">

        <h2 class="brand">
            ELS<span>CLOTHYLE</span>
        </h2>

        <p class="menu-label">MENU UTAMA</p>

        <nav class="sidebar-menu">

            <a href="index.php" class="active">
                <svg viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.8">
                    <rect x="3" y="3" width="7" height="7" rx="1"/>
                    <rect x="14" y="3" width="7" height="7" rx="1"/>
                    <rect x="3" y="14" width="7" height="7" rx="1"/>
                    <rect x="14" y="14" width="7" height="7" rx="1"/>
                </svg>
                Dashboard
            </a>

            <a href="tambah_produk.php">
                <svg viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.8">
                    <path d="M12 5v14M5 12h14"/>
                    <rect x="3" y="3" width="18" height="18" rx="3"/>
                </svg>
                Tambah Produk
            </a>

            <a href="daftar_produk.php">
                <svg viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.8">
                    <path d="M4 7h16M4 12h16M4 17h16"/>
                    <rect x="3" y="3" width="18" height="18" rx="2"/>
                </svg>
                Kelola Produk
            </a>

            <a href="daftar_pesanan.php">
                <svg viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.8">
                    <path d="M5 8h14l1 12H4L5 8Z"/>
                    <path d="M9 8a3 3 0 0 1 6 0"/>
                </svg>
                Daftar Pesanan
            </a>

        </nav>

        <div class="sidebar-other">

            <p class="menu-label">LAINNYA</p>

            <nav class="sidebar-menu">

                <a href="../index.php">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="1.8">
                        <path d="M3 11 12 3l9 8"/>
                        <path d="M5 10v10h14V10"/>
                        <path d="M9 20v-6h6v6"/>
                    </svg>
                    Lihat Website
                </a>

            </nav>

        </div>

        <div class="sidebar-bottom">

            <a href="logout.php" class="logout"
               onclick="return confirm('Yakin ingin logout?')">

                <svg viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.8">
                    <path d="M10 17l5-5-5-5"/>
                    <path d="M15 12H3"/>
                    <path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/>
                </svg>

                Logout
            </a>

        </div>

    </aside>


    <!-- MAIN CONTENT -->

    <main class="main">

        <!-- TOPBAR -->

        <header class="topbar">

            <div class="page-title">
                <h1>Dashboard</h1>
                <p>
                    Selamat datang di halaman pengelolaan Elsclothyle.
                    Berikut ringkasan toko kamu.
                </p>
            </div>

            <div class="admin-badge">
                <span class="admin-dot"></span>
                Admin Panel
            </div>

        </header>


        <!-- STATISTICS -->

        <div class="section-title">
            <h2>Ringkasan Toko</h2>
            <span>Data dari database</span>
        </div>

        <section class="cards">

            <!-- TOTAL PRODUK -->

            <div class="card">

                <div class="card-top">
                    <div class="card-icon">
                        <svg viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="1.7">
                            <path d="m12 3 9 5-9 5-9-5 9-5Z"/>
                            <path d="m3 8 9 5 9-5"/>
                            <path d="M3 8v9l9 5 9-5V8"/>
                            <path d="M12 13v9"/>
                        </svg>
                    </div>
                </div>

                <p class="card-label">Total Produk</p>
                <h2 class="card-value">
                    <?= $totalProduk ?>
                </h2>
                <p class="card-description">
                    Jumlah produk terdaftar
                </p>

            </div>


            <!-- TOTAL STOK -->

            <div class="card">

                <div class="card-top">
                    <div class="card-icon">
                        <svg viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="1.7">
                            <path d="M4 7h16v13H4z"/>
                            <path d="M8 7V4h8v3"/>
                            <path d="M8 12h8M8 16h8"/>
                        </svg>
                    </div>
                </div>

                <p class="card-label">Total Stok</p>
                <h2 class="card-value">
                    <?= $totalStok ?>
                </h2>
                <p class="card-description">
                    Jumlah stok seluruh variasi
                </p>

            </div>


            <!-- TOTAL KATEGORI -->

            <div class="card">

                <div class="card-top">
                    <div class="card-icon">
                        <svg viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="1.7">
                            <path d="M3 7h18v14H3z"/>
                            <path d="M3 7l3-4h12l3 4"/>
                            <path d="M8 12h8"/>
                        </svg>
                    </div>
                </div>

                <p class="card-label">Total Kategori</p>
                <h2 class="card-value">
                    <?= $totalKategori ?>
                </h2>
                <p class="card-description">
                    Kategori produk tersedia
                </p>

            </div>


            <!-- TOTAL PESANAN -->

            <div class="card">

                <div class="card-top">
                    <div class="card-icon">
                        <svg viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="1.7">
                            <path d="M5 8h14l1 12H4L5 8Z"/>
                            <path d="M9 8a3 3 0 0 1 6 0"/>
                            <path d="M9 13h6"/>
                        </svg>
                    </div>
                </div>

                <p class="card-label">Total Pesanan</p>
                <h2 class="card-value">
                    <?= $totalPesanan ?>
                </h2>
                <p class="card-description">
                    Jumlah pesanan tercatat
                </p>

            </div>

        </section>


        <!-- WELCOME PANEL -->

        <section class="welcome">

            <div class="welcome-content">

                <span class="welcome-tag">
                    ELSCLOTHYLE ADMIN PANEL
                </span>

                <h2>Selamat Datang, Admin!</h2>

                <p>
                    Kelola produk, harga, kategori, ukuran, warna,
                    stok, dan pesanan fashion Elsclothyle melalui
                    dashboard ini. Pastikan informasi toko selalu
                    diperbarui agar pengelolaan berjalan dengan baik.
                </p>

            </div>

            <div class="welcome-decoration">

                <svg viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.2">
                    <path d="M16 4a4 4 0 0 0-8 0"/>
                    <path d="M4 8h16l-1 13H5L4 8Z"/>
                    <path d="M9 8a3 3 0 0 0 6 0"/>
                </svg>

            </div>

        </section>


        <!-- QUICK ACCESS -->

        <section class="quick-section">

            <div class="section-title">
                <h2>Akses Cepat</h2>
                <span>Pengelolaan toko</span>
            </div>

            <div class="quick-grid">

                <a href="tambah_produk.php" class="quick-card">

                    <div class="quick-icon">
                        <svg viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="1.8">
                            <path d="M12 5v14M5 12h14"/>
                            <rect x="3" y="3" width="18" height="18" rx="3"/>
                        </svg>
                    </div>

                    <div class="quick-info">
                        <h3>Tambah Produk</h3>
                        <p>Tambahkan produk baru ke toko.</p>
                    </div>

                    <span class="quick-arrow">›</span>

                </a>


                <a href="daftar_produk.php" class="quick-card">

                    <div class="quick-icon">
                        <svg viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="1.8">
                            <path d="M4 7h16M4 12h16M4 17h16"/>
                            <rect x="3" y="3" width="18" height="18" rx="2"/>
                        </svg>
                    </div>

                    <div class="quick-info">
                        <h3>Kelola Produk</h3>
                        <p>Lihat dan kelola produk toko.</p>
                    </div>

                    <span class="quick-arrow">›</span>

                </a>


                <a href="daftar_pesanan.php" class="quick-card">

                    <div class="quick-icon">
                        <svg viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="1.8">
                            <path d="M5 8h14l1 12H4L5 8Z"/>
                            <path d="M9 8a3 3 0 0 1 6 0"/>
                        </svg>
                    </div>

                    <div class="quick-info">
                        <h3>Daftar Pesanan</h3>
                        <p>Lihat pesanan pelanggan.</p>
                    </div>

                    <span class="quick-arrow">›</span>

                </a>

            </div>

        </section>


        <!-- FOOTER -->

        <footer class="dashboard-footer">
            &copy; <?= date('Y') ?> Elsclothyle. All Rights Reserved.
        </footer>

    </main>

</body>
</html>
