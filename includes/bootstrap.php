<?php
declare(strict_types=1);

/**
 * Tüm sayfalar ve API uç noktaları için tek giriş noktası (bootstrap).
 */

date_default_timezone_set('Europe/Istanbul');
if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding('UTF-8');
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/goc.php';
require_once __DIR__ . '/denetim.php';
require_once __DIR__ . '/rbac.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/tanim_servis.php';
require_once __DIR__ . '/ogrenci_servis.php';
require_once __DIR__ . '/tahsilat_servis.php';
require_once __DIR__ . '/rapor_servis.php';

if (defined('SERVIS_BOOTSTRAP_MINIMAL') && SERVIS_BOOTSTRAP_MINIMAL) {
    return;
}

$apiModu = (defined('SERVIS_API') && SERVIS_API)
    || str_contains(str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '')), '/api/');

// Hata görünürlüğü: üretimde asla teknik detay sızdırılmaz
if (app_debug_mi()) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

if (PHP_SAPI !== 'cli') {
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('X-LiteSpeed-Cache-Control: no-cache');
    }
    oturum_baslat();
}

// Veritabanı erişilebilirlik kontrolü ve otomatik şema göçü
try {
    if (goc_gerekli_mi()) {
        goc_calistir();
    }
} catch (Throwable $e) {
    error_log('[bootstrap/db] ' . $e->getMessage());
    $hataMesaj = app_debug_mi()
        ? 'Veritabanı bağlantı/göç hatası: ' . $e->getMessage()
        : 'Veritabanına bağlanılamadı. Lütfen config.php ayarlarını ve sunucu durumunu kontrol edin.';

    if ($apiModu) {
        json_yanit(false, $hataMesaj, [], 503);
    }

    if (PHP_SAPI !== 'cli') {
        http_response_code(503);
        echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Sistem Hazırlanıyor</title>'
            . '<style>body{font-family:system-ui,-apple-system,sans-serif;background:#f4f7fb;color:#1b2a41;margin:0;padding:24px;display:flex;align-items:center;justify-content:center;min-height:100vh}'
            . '.k{background:#fff;border-radius:18px;padding:28px;max-width:480px;width:100%;box-shadow:0 12px 32px rgba(27,42,65,.08);text-align:center}'
            . 'h1{font-size:20px;margin:0 0 10px}p{color:#475569;line-height:1.5;font-size:14px}</style></head>'
            . '<body><div class="k"><h1>Veritabanı Bağlantısı Kurulamadı</h1><p>' . e($hataMesaj) . '</p></div></body></html>';
        exit;
    }
}

// İlk kurulum kontrolü (yalnızca web isteklerinde)
if (PHP_SAPI !== 'cli') {
    $betikAdi = strtolower(basename((string)($_SERVER['SCRIPT_NAME'] ?? '')));
    $kurulumMuaf = ['kurulum.php', 'goc.php'];

    if (!in_array($betikAdi, $kurulumMuaf, true) && kurulum_gerekli_mi()) {
        if ($apiModu) {
            json_yanit(false, 'İlk kurulum henüz tamamlanmadı. Lütfen kurulum.php sayfasını açın.', ['kurulum_gerekli' => true], 503);
        }
        header('Location: kurulum.php');
        exit;
    }
}
