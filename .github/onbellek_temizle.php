<?php
declare(strict_types=1);

/**
 * Dağıtımdan sonra PHP önbelleğini (OPcache) temizler; deploy.yml tarafından kullanılır.
 *
 * Sunucuya her dağıtımda rastgele bir adla kök klasöre yüklenir, bir kez çağrılır ve kendini siler.
 * Uygulama dosyalarını yüklemez: onların önbellekteki hâli eski olabilir.
 */

@unlink(__FILE__);
clearstatcache(true);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

/** Önbellekteki tarihi diskteki dosyadan farklı olan site dosyaları; okunamıyorsa null. */
function eski_dosyalar(): ?array
{
    $durum = function_exists('opcache_get_status') ? @opcache_get_status(true) : false;
    if (!is_array($durum) || !isset($durum['scripts'])) {
        return null;
    }
    $eski = [];
    foreach ($durum['scripts'] as $yol => $bilgi) {
        if (str_starts_with($yol, __DIR__ . '/') && is_file($yol) && !empty($bilgi['timestamp'])
            && (int)$bilgi['timestamp'] !== filemtime($yol)) {
            $eski[] = substr($yol, strlen(__DIR__) + 1);
        }
    }
    return $eski;
}

$once = eski_dosyalar();
$temizlenen = 0;
$basarisiz = 0;
$acik = function_exists('opcache_invalidate') && filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOL);
if ($acik) {
    foreach (['', '/api', '/includes'] as $klasor) {
        foreach (glob(__DIR__ . $klasor . '/*.php') ?: [] as $dosya) {
            @opcache_invalidate($dosya, true) ? $temizlenen++ : $basarisiz++;
        }
    }
}

echo json_encode([
    'ok' => !$acik || ($temizlenen > 0 && $basarisiz === 0),
    'opcache_acik' => $acik,
    'temizlenen' => $temizlenen,
    'basarisiz' => $basarisiz,
    'onceki_eski_dosyalar' => $once,
    'kalan_eski_dosyalar' => eski_dosyalar(),
    'dosya_tarihi_kontrolu' => ini_get('opcache.validate_timestamps'),
    'kontrol_araligi_sn' => ini_get('opcache.revalidate_freq'),
    'betik_silindi' => !file_exists(__FILE__),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
