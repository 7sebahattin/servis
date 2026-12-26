<?php
declare(strict_types=1);

/**
 * Güvenli oturum kapatma uç noktası.
 */

require_once __DIR__ . '/includes/bootstrap.php';

// Süresi dolmuş oturumda anahtar hatası göstermek yerine giriş ekranına dön
if (aktif_kullanici() === null) {
    header('Location: login.php');
    exit;
}

// Başka bir sitedeki bağlantı veya resim oturumu kapatamasın
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    flash_ekle('info', 'Çıkmak için sağ üstteki menüden "Çıkış Yap" düğmesini kullanın.');
    header('Location: index.php');
    exit;
}
csrf_zorunlu(false);

cikis_yap();
header('Location: login.php');
exit;
