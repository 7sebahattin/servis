<?php
declare(strict_types=1);

/**
 * Anahtar veya Süper Yönetici oturumu korumalı veritabanı göç (migration) çalıştırıcısı.
 * Kullanım:
 * - Web (anahtar): https://servis.scai.tr/goc.php?anahtar=GOC_ANAHTARI
 * - Web (oturum):  Süper Yönetici girişi yapılmışken https://servis.scai.tr/goc.php
 * - CLI:           php goc.php
 */

define('SERVIS_BOOTSTRAP_MINIMAL', true);
require_once __DIR__ . '/includes/bootstrap.php';

$jsonIstek = (($_GET['format'] ?? '') === 'json')
    || str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');

$yetkili = false;
$yontem = '';

if (PHP_SAPI === 'cli') {
    $yetkili = true;
    $yontem = 'cli';
} else {
    $tanimliAnahtar = db_goc_anahtari();
    $gelenAnahtar = trim((string)($_GET['anahtar'] ?? $_POST['anahtar'] ?? ($_SERVER['HTTP_X_GOC_ANAHTARI'] ?? '')));

    if ($tanimliAnahtar !== '' && $gelenAnahtar !== '' && hash_equals($tanimliAnahtar, $gelenAnahtar)) {
        $yetkili = true;
        $yontem = 'anahtar';
    } else {
        oturum_baslat();
        try {
            if (db_tablo_var_mi('kullanicilar') && db_tablo_var_mi('roller') && super_admin_mi()) {
                $yetkili = true;
                $yontem = 'super_admin';
            }
        } catch (Throwable) {
            // İlk kurulum öncesinde tablolar henüz yoksa anahtar zorunludur
        }
    }
}

if (!$yetkili) {
    if ($jsonIstek) {
        json_yanit(false, 'Göç çalıştırmak için geçerli anahtar veya Süper Yönetici oturumu gereklidir.', [], 403);
    }
    http_response_code(403);
    echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Yetkisiz Erişim — Göç</title>'
        . '<style>body{font-family:system-ui,-apple-system,sans-serif;background:#f4f7fb;color:#1b2a41;margin:0;padding:24px;display:flex;align-items:center;justify-content:center;min-height:100vh}'
        . '.kart{background:#fff;border-radius:18px;padding:28px;max-width:440px;width:100%;box-shadow:0 12px 32px rgba(27,42,65,.08);text-align:center}'
        . 'h1{font-size:20px;margin:0 0 10px}p{font-size:14px;color:#475569;line-height:1.5}</style></head>'
        . '<body><div class="kart"><h1>Yetkisiz Erişim</h1>'
        . '<p>Veritabanı göçünü çalıştırmak için geçerli <code>?anahtar=...</code> parametresi veya Süper Yönetici oturumu gereklidir.</p>'
        . '</div></body></html>';
    exit;
}

try {
    $sonuc = goc_calistir();
    if ($yontem !== 'cli' && db_tablo_var_mi('denetim_kayitlari')) {
        denetim_yaz('goc_calistir', 'semalar_goc', null, [
            'yontem' => $yontem,
            'uygulanan' => $sonuc['uygulanan'],
            'atlanan' => $sonuc['atlanan'],
        ]);
    }
} catch (Throwable $e) {
    error_log('[goc.php] ' . $e->getMessage());
    $mesaj = app_debug_mi() ? $e->getMessage() : 'Göç işlemi sırasında veritabanı hatası oluştu.';
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'HATA: ' . $mesaj . PHP_EOL);
        exit(1);
    }
    if ($jsonIstek) {
        json_yanit(false, $mesaj, [], 500);
    }
    http_response_code(500);
    echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Göç Hatası</title></head><body style="font-family:system-ui,sans-serif;padding:24px;">'
        . '<h1>Göç Hatası</h1><p>' . e($mesaj) . '</p></body></html>';
    exit;
}

if (PHP_SAPI === 'cli') {
    echo 'Sürücü: ' . $sonuc['surucu'] . PHP_EOL;
    echo 'Uygulanan: ' . (empty($sonuc['uygulanan']) ? 'Yok' : implode(', ', $sonuc['uygulanan'])) . PHP_EOL;
    echo 'Atlanan (mevcut): ' . (empty($sonuc['atlanan']) ? 'Yok' : implode(', ', $sonuc['atlanan'])) . PHP_EOL;
    exit(0);
}

if ($jsonIstek) {
    json_yanit(true, 'Veritabanı göç kontrolü tamamlandı.', $sonuc);
}

$uygulananHtml = empty($sonuc['uygulanan'])
    ? '<li>Yeni uygulanacak göç bulunmadı (veritabanı güncel).</li>'
    : implode('', array_map(static fn($s) => '<li><strong>' . e($s) . '</strong> uygulandı.</li>', $sonuc['uygulanan']));
$atlananHtml = empty($sonuc['atlanan'])
    ? '<li>-</li>'
    : implode('', array_map(static fn($s) => '<li>' . e($s) . '</li>', $sonuc['atlanan']));
?>
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Veritabanı Göçü — Servis Takip</title>
    <style>
        body {
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background: #f1f5f9;
            color: #0f172a;
            margin: 0;
            padding: 24px 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            box-sizing: border-box;
        }
        .kart {
            background: #fff;
            border-radius: 20px;
            padding: 28px;
            max-width: 520px;
            width: 100%;
            box-shadow: 0 14px 36px rgba(15, 23, 42, .08);
        }
        h1 { font-size: 21px; margin: 0 0 8px; }
        .badge {
            display: inline-block;
            background: #dcfce7;
            color: #166534;
            font-size: 12px;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 999px;
            margin-bottom: 16px;
        }
        h2 { font-size: 14px; color: #475569; margin: 16px 0 6px; text-transform: uppercase; letter-spacing: .04em; }
        ul { margin: 0; padding-left: 18px; font-size: 14px; line-height: 1.7; }
        .btn {
            display: inline-block;
            margin-top: 22px;
            background: #1d4ed8;
            color: #fff;
            text-decoration: none;
            padding: 12px 20px;
            border-radius: 12px;
            font-weight: 600;
            font-size: 14px;
        }
    </style>
</head>
<body>
<div class="kart">
    <span class="badge">Tamamlandı · <?= e(strtoupper($sonuc['surucu'])) ?></span>
    <h1>Veritabanı Göç Raporu</h1>
    <h2>Uygulanan Sürümler</h2>
    <ul><?= $uygulananHtml ?></ul>
    <h2>Daha Önce Uygulanmış Sürümler</h2>
    <ul><?= $atlananHtml ?></ul>
    <?php if (kurulum_gerekli_mi()): ?>
        <a class="btn" href="kurulum.php">İlk Kuruluma Geç</a>
    <?php else: ?>
        <a class="btn" href="index.php">Uygulamaya Dön</a>
    <?php endif; ?>
</div>
</body>
</html>
