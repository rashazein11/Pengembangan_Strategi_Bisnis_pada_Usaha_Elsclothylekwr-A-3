<?php
session_start();

// Hapus session khusus pelanggan
unset(
    $_SESSION["pelanggan_id"],
    $_SESSION["pelanggan_nama"],
    $_SESSION["pelanggan_email"],
    $_SESSION["redirect_after_login"]
);

// Kembali ke halaman utama
header("Location: index.php");
exit;
?>
