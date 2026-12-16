<?php
session_start();
require_once "config.php";

// Pastikan pelanggan sudah login
if (!isset($_SESSION["pelanggan_id"])) {
    header("Location: login_pelanggan.php");
    exit;
}

$pelanggan_id = (int) $_SESSION["pelanggan_id"];

// Ambil data pelanggan
$stmt = $conn->prepare("
    SELECT id, nama, email, no_hp, alamat, dibuat_pada
    FROM pelanggan
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $pelanggan_id);
$stmt->execute();

$result = $stmt->get_result();
$pelanggan = $result->fetch_assoc();
$stmt->close();

// Jika data pelanggan tidak ditemukan
if (!$pelanggan) {
    unset(
        $_SESSION["pelanggan_id"],
        $_SESSION["pelanggan_nama"],
        $_SESSION["pelanggan_email"],
        $_SESSION["redirect_after_login"]
    );

    header("Location: login_pelanggan.php");
    exit;
}

// Hitung jumlah pesanan pelanggan
$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM pesanan
    WHERE pelanggan_id = ?
");

$stmt->bind_param("i", $pelanggan_id);
$stmt->execute();

$total_pesanan = $stmt->get_result()->fetch_assoc()["total"];
$stmt->close();

function e($value) {
    return htmlspecialchars((string) ($value ?? ""), ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Akun Saya | Elsclothyle</title>

    <style>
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
            }
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
        }

        header {
            background: var(--nav);
            padding: 20px 7%;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .logo {
            color: #F7F4EF;
            font-size: 23px;
            font-weight: bold;
            text-decoration: none;
            letter-spacing: 1px;
        }

        .back-link {
            color: #F7F4EF;
            text-decoration: none;
            font-size: 14px;
        }

        main {
            max-width: 850px;
            margin: 45px auto;
            padding: 0 20px;
        }

        .heading {
            margin-bottom: 25px;
        }

        .heading h1 {
            font-size: 28px;
            margin-bottom: 8px;
        }

        .heading p {
            color: var(--muted);
            font-size: 14px;
        }

        .profile-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 28px;
            margin-bottom: 20px;
        }

        .profile-top {
            display: flex;
            align-items: center;
            gap: 18px;
            padding-bottom: 25px;
            border-bottom: 1px solid var(--border);
            margin-bottom: 22px;
        }

        .avatar {
            width: 65px;
            height: 65px;
            border-radius: 50%;
            background: var(--soft);
            color: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 26px;
            font-weight: bold;
        }

        .profile-top h2 {
            font-size: 21px;
            margin-bottom: 5px;
        }

        .profile-top p {
            color: var(--muted);
            font-size: 14px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 22px;
        }

        .info-item label {
            display: block;
            color: var(--muted);
            font-size: 13px;
            margin-bottom: 7px;
        }

        .info-item p {
            font-size: 15px;
            overflow-wrap: anywhere;
        }

        .address {
            grid-column: 1 / -1;
        }

        .menu-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
            overflow: hidden;
        }

        .menu-link {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 19px 22px;
            color: var(--text);
            text-decoration: none;
            border-bottom: 1px solid var(--border);
            transition: background .2s;
        }

        .menu-link:last-child {
            border-bottom: none;
        }

        .menu-link:hover {
            background: var(--soft);
        }

        .menu-link span:last-child {
            color: var(--muted);
        }

        .logout {
            color: #B94B42 !important;
        }

        .order-count {
            color: var(--primary);
            font-weight: bold;
        }

        @media (max-width: 600px) {
            header {
                padding: 18px 5%;
            }

            main {
                margin: 30px auto;
            }

            .profile-card {
                padding: 20px;
            }

            .info-grid {
                grid-template-columns: 1fr;
                gap: 18px;
            }

            .address {
                grid-column: auto;
            }
        }
    </style>
</head>

<body>

<header>
    <a href="index.php" class="logo">ELSclothyle</a>
    <a href="index.php" class="back-link">Kembali Belanja</a>
</header>

<main>

    <div class="heading">
        <h1>Akun Saya</h1>
        <p>Kelola informasi akun dan lihat aktivitas pesanan kamu.</p>
    </div>

    <section class="profile-card">

        <div class="profile-top">
            <div class="avatar">
                <?= strtoupper(substr($pelanggan["nama"], 0, 1)) ?>
            </div>

            <div>
                <h2><?= e($pelanggan["nama"]) ?></h2>
                <p><?= e($pelanggan["email"]) ?></p>
            </div>
        </div>

        <div class="info-grid">

            <div class="info-item">
                <label>Nama Lengkap</label>
                <p><?= e($pelanggan["nama"]) ?></p>
            </div>

            <div class="info-item">
                <label>Email</label>
                <p><?= e($pelanggan["email"]) ?></p>
            </div>

            <div class="info-item">
                <label>Nomor HP</label>
                <p><?= e($pelanggan["no_hp"] ?: "Belum diisi") ?></p>
            </div>

            <div class="info-item">
                <label>Bergabung Sejak</label>
                <p>
                    <?= date("d F Y", strtotime($pelanggan["dibuat_pada"])) ?>
                </p>
            </div>

            <div class="info-item address">
                <label>Alamat</label>
                <p><?= nl2br(e($pelanggan["alamat"] ?: "Belum diisi")) ?></p>
            </div>

        </div>

    </section>

    <section class="menu-card">

        <a href="pesanan_saya.php" class="menu-link">
            <span>Pesanan Saya</span>
            <span>
                <strong class="order-count"><?= (int) $total_pesanan ?></strong>
                &nbsp;›
            </span>
        </a>

        <a href="logout_pelanggan.php" class="menu-link logout"
           onclick="return confirm('Yakin ingin keluar dari akun?')">
            <span>Keluar dari Akun</span>
            <span>›</span>
        </a>

    </section>

</main>

</body>
</html>
