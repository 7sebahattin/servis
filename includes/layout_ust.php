<?php
declare(strict_types=1);

/**
 * Ortak üst şablon (HTML head, sticky topbar, masaüstü nav, Super Admin işletme seçici, flash mesajlar).
 * Beklenen opsiyonel değişkenler:
 *   $sayfaBaslik (string)
 *   $aktifMenu   ('anasayfa'|'kayit'|'tahsilat'|'liste'|'ozet'|'rapor'|'tanimlamalar'|'sifre')
 *   $ekHead      (string)
 *   $bodyClass   (string)
 */

if (!isset($kullanici) || !is_array($kullanici)) {
    $kullanici = aktif_kullanici();
}
$sayfaBaslik = isset($sayfaBaslik) && trim((string)$sayfaBaslik) !== '' ? trim((string)$sayfaBaslik) : 'Ana Sayfa';
$aktifMenu = isset($aktifMenu) ? (string)$aktifMenu : 'anasayfa';
$ekHead = isset($ekHead) ? (string)$ekHead : '';
$bodyClass = isset($bodyClass) ? trim((string)$bodyClass) : '';

$uygulamaAdi = ayar_getir('uygulama_adi', 'Servis Takip');
$superAdmin = super_admin_mi($kullanici);
$aktifIsletmeId = aktif_isletme_id();
$isletmeListesi = $superAdmin ? isletme_listele(false) : [];
$aktifIsletmeBilgi = isletme_bilgisi($aktifIsletmeId);

$tanimYetkisi = yetki_var_mi('tanim_yonet', $kullanici)
    || yetki_var_mi('kullanici_yonet', $kullanici)
    || yetki_var_mi('isletme_yonet', $kullanici)
    || yetki_var_mi('denetim_gor', $kullanici);

$adSoyad = (string)($kullanici['ad_soyad'] ?? 'Kullanıcı');
$rolAd = (string)($kullanici['rol_ad'] ?? '');
$parcalar = preg_split('/\s+/u', trim($adSoyad)) ?: [];
$basHarf = mb_strtoupper(
    mb_substr((string)($parcalar[0] ?? 'K'), 0, 1, 'UTF-8')
    . (count($parcalar) > 1 ? mb_substr((string)$parcalar[count($parcalar) - 1], 0, 1, 'UTF-8') : ''),
    'UTF-8'
);

$flashlar = flash_al();
$ustAltBaslik = $superAdmin
    ? ($aktifIsletmeId ? (string)($aktifIsletmeBilgi['ad'] ?? '') : 'Tüm İşletmeler')
    : (string)($kullanici['isletme_adi'] ?? '');
?>
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#13233A">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="<?= e($uygulamaAdi) ?>">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($sayfaBaslik) ?> — <?= e($uygulamaAdi) ?></title>
    <link rel="manifest" href="manifest.json">
    <link rel="icon" type="image/png" href="assets/icons/icon-192.png">
    <link rel="apple-touch-icon" href="assets/icons/icon-192.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/app.css?v=1">
    <?= $ekHead ?>
</head>
<body class="app-body<?= $bodyClass !== '' ? ' ' . e($bodyClass) : '' ?>">
<header class="app-topbar">
    <div class="topbar-inner">
        <a class="brand-link" href="index.php">
            <img class="brand-logo" src="assets/icons/logo.png" alt="<?= e($uygulamaAdi) ?>">
            <span class="brand-meta">
                <span class="brand-name"><?= e($uygulamaAdi) ?></span>
                <?php if ($ustAltBaslik !== ''): ?>
                    <span class="brand-sub"><?= e($ustAltBaslik) ?></span>
                <?php endif; ?>
            </span>
        </a>

        <nav class="desktop-nav" aria-label="Ana menü">
            <a href="index.php" class="<?= $aktifMenu === 'anasayfa' ? 'active' : '' ?>">Ana Sayfa</a>
            <?php if (yetki_var_mi('ogrenci_ekle', $kullanici)): ?>
                <a href="ogrenci_kayit.php" class="<?= $aktifMenu === 'kayit' ? 'active' : '' ?>">Kayıt</a>
            <?php endif; ?>
            <?php if (yetki_var_mi('tahsilat_ekle', $kullanici)): ?>
                <a href="tahsilat.php" class="<?= $aktifMenu === 'tahsilat' ? 'active' : '' ?>">Tahsilat</a>
            <?php endif; ?>
            <?php if (yetki_var_mi('ogrenci_gor', $kullanici)): ?>
                <a href="ogrenciler.php" class="<?= $aktifMenu === 'liste' ? 'active' : '' ?>">Öğrenciler</a>
            <?php endif; ?>
            <?php if (yetki_var_mi('ozet_gor', $kullanici)): ?>
                <a href="ozet.php" class="<?= $aktifMenu === 'ozet' ? 'active' : '' ?>">Özet</a>
            <?php endif; ?>
            <?php if (yetki_var_mi('rapor_gor', $kullanici)): ?>
                <a href="raporlar.php" class="<?= $aktifMenu === 'rapor' ? 'active' : '' ?>">Raporlar</a>
            <?php endif; ?>
            <?php if ($tanimYetkisi): ?>
                <a href="tanimlamalar.php" class="<?= $aktifMenu === 'tanimlamalar' ? 'active' : '' ?>">Tanımlamalar</a>
            <?php endif; ?>
        </nav>

        <div class="topbar-actions">
            <?php if ($superAdmin && !empty($isletmeListesi)): ?>
                <label class="sr-only" for="globalIsletmeSec">İşletme Filtresi</label>
                <select id="globalIsletmeSec" class="isletme-switch" title="Aktif işletme filtresi">
                    <option value="">Tüm İşletmeler</option>
                    <?php foreach ($isletmeListesi as $isl): ?>
                        <option value="<?= (int)$isl['id'] ?>" <?= $aktifIsletmeId === (int)$isl['id'] ? 'selected' : '' ?>>
                            <?= e((string)$isl['ad']) ?><?= (int)$isl['aktif'] === 0 ? ' (Pasif)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>

            <?php if ($kullanici): ?>
                <div class="user-menu-wrap">
                    <button type="button" id="userMenuBtn" class="user-trigger" aria-haspopup="true" aria-expanded="false">
                        <span class="user-avatar"><?= e($basHarf) ?></span>
                        <span class="user-trigger-text">
                            <span class="user-trigger-name"><?= e($adSoyad) ?></span>
                            <span class="user-trigger-role"><?= e($rolAd) ?></span>
                        </span>
                    </button>
                    <div id="userDropdown" class="user-dropdown" role="menu">
                        <div class="user-dropdown-head">
                            <strong><?= e($adSoyad) ?></strong>
                            <span><?= e($rolAd) ?><?= $kullanici['isletme_adi'] !== '' ? ' · ' . e((string)$kullanici['isletme_adi']) : '' ?></span>
                        </div>
                        <a class="user-dropdown-item" href="sifre_degistir.php" role="menuitem">🔐 Şifre Değiştir</a>
                        <?php if ($tanimYetkisi): ?>
                            <a class="user-dropdown-item" href="tanimlamalar.php" role="menuitem">⚙️ Tanımlamalar</a>
                        <?php endif; ?>
                        <button type="button" class="user-dropdown-item" data-pwa-install role="menuitem" style="width:100%;border:0;background:transparent;text-align:left;cursor:pointer;font:inherit;">📲 Uygulamayı İndir</button>
                        <div class="user-dropdown-sep"></div>
                        <form method="post" action="logout.php" style="margin:0;">
                            <?= csrf_input() ?>
                            <button type="submit" class="user-dropdown-item danger" role="menuitem" style="width:100%;border:0;background:transparent;text-align:left;cursor:pointer;font-family:inherit;">🚪 Çıkış Yap</button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</header>

<main class="app-main">
    <?php foreach ($flashlar as $fl): ?>
        <?php
        $tur = (string)($fl['tur'] ?? 'info');
        $sinif = match ($tur) {
            'basari', 'success' => 'alert-success',
            'hata', 'danger', 'error' => 'alert-danger',
            'uyari', 'warning' => 'alert-warning',
            default => 'alert-info',
        };
        ?>
        <div class="alert <?= e($sinif) ?>" role="alert"><?= e((string)($fl['mesaj'] ?? '')) ?></div>
    <?php endforeach; ?>
