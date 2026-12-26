<?php
declare(strict_types=1);

/**
 * Ortak yardımcı fonksiyonlar — XSS kaçışı, Türkçe biçimlendirme,
 * CSRF koruması, JSON yanıt, telefon normalizasyonu ve flash mesajlar.
 */

function oturum_baslat(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    if (headers_sent()) {
        return;
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    session_name('SERVISSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

function e(?string $s): string
{
    return htmlspecialchars((string)($s ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function sayi_parse(mixed $deger): float
{
    if (is_int($deger) || is_float($deger)) {
        return round((float)$deger, 2);
    }

    $s = trim((string)($deger ?? ''));
    if ($s === '') {
        return 0.0;
    }

    // Para birimi ve boşluk temizliği
    $s = str_replace(['₺', 'TL', 'tl', ' ', "\u{00A0}"], '', $s);

    // Hem nokta hem virgül varsa son görülen ondalık ayırıcıdır
    $sonNokta = strrpos($s, '.');
    $sonVirgul = strrpos($s, ',');

    if ($sonNokta !== false && $sonVirgul !== false) {
        if ($sonVirgul > $sonNokta) {
            // 1.250,50 -> 1250.50
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } else {
            // 1,250.50 -> 1250.50
            $s = str_replace(',', '', $s);
        }
    } elseif ($sonVirgul !== false) {
        // 1250,50 -> 1250.50
        $s = str_replace(',', '.', $s);
    }

    if (!is_numeric($s)) {
        return 0.0;
    }

    return round((float)$s, 2);
}

/**
 * Kullanıcının yazdığı para tutarını Türkçe biçime göre çözer.
 * "2500", "2500,50", "2500.50", "2.500", "2.500,50" ve "2,500.50" kabul edilir;
 * boş, belirsiz veya sayı olmayan girişte null döner (sessizce 0 kabul edilmez).
 *
 * Not: Veritabanından okunan değerler için sayi_parse() kullanılır.
 */
function tutar_coz(mixed $deger): ?float
{
    if (is_int($deger) || is_float($deger)) {
        return is_finite((float)$deger) ? round((float)$deger, 2) : null;
    }
    if (!is_string($deger)) {
        return null;
    }

    $s = preg_replace('/₺|TL|[\s\x{00A0}]/iu', '', $deger) ?? '';
    $eksi = str_starts_with($s, '-');
    if ($eksi) {
        $s = substr($s, 1);
    }

    if (preg_match('/^[1-9]\d{0,2}(\.\d{3})+(,\d{1,2})?$/', $s)) {
        // 2.500 / 1.250.000,50
        $s = str_replace(',', '.', str_replace('.', '', $s));
    } elseif (preg_match('/^[1-9]\d{0,2}(,\d{3})+(\.\d{1,2})?$/', $s)) {
        // 2,500 / 1,250,000.50
        $s = str_replace(',', '', $s);
    } elseif (preg_match('/^\d+([.,]\d{1,2})?$/', $s)) {
        // 2500 / 2500,50 / 2500.50
        $s = str_replace(',', '.', $s);
    } else {
        return null;
    }

    return round((float)$s, 2) * ($eksi ? -1 : 1);
}

function tutar_zorunlu(mixed $deger, string $alan): float
{
    if ($deger === null || (is_string($deger) && trim($deger) === '')) {
        throw new InvalidArgumentException($alan . ' boş bırakılamaz.', 400);
    }
    $tutar = tutar_coz($deger);
    if ($tutar === null) {
        throw new InvalidArgumentException($alan . ' anlaşılamadı. Örnek: 2500 veya 2.500,50', 400);
    }
    if ($tutar < 0) {
        throw new InvalidArgumentException($alan . ' negatif olamaz.', 400);
    }
    if ($tutar > 9999999.99) {
        throw new InvalidArgumentException($alan . ' çok yüksek (en fazla 9.999.999,99).', 400);
    }
    return $tutar;
}

function kurus_yap(float|int|string $tutar): int
{
    return (int)round(sayi_parse($tutar) * 100);
}

function kurus_dan_tl(int $kurus): float
{
    return round($kurus / 100, 2);
}

function para_format(float $tutar, string $birim = '₺'): string
{
    $birim = trim($birim) !== '' ? trim($birim) : '₺';
    return number_format($tutar, 2, ',', '.') . ' ' . $birim;
}

function gecerli_tarih_mi(?string $tarih): bool
{
    $tarih = trim((string)($tarih ?? ''));
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $tarih, $m)) {
        return false;
    }
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}

function gecerli_ay_mi(?string $ym): bool
{
    $ym = trim((string)($ym ?? ''));
    if (!preg_match('/^(\d{4})-(\d{2})$/', $ym, $m)) {
        return false;
    }
    $ay = (int)$m[2];
    return $ay >= 1 && $ay <= 12 && (int)$m[1] >= 2000 && (int)$m[1] <= 2100;
}

function tarih_format(?string $tarih): string
{
    $tarih = trim((string)($tarih ?? ''));
    if ($tarih === '' || str_starts_with($tarih, '0000-00-00')) {
        return '-';
    }

    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $tarih)
        ?: DateTimeImmutable::createFromFormat('Y-m-d', substr($tarih, 0, 10));

    if (!$dt) {
        $ts = strtotime($tarih);
        if ($ts === false) {
            return $tarih;
        }
        return date('d.m.Y', $ts);
    }

    return $dt->format('d.m.Y');
}

function tarih_saat_format(?string $tarih): string
{
    $tarih = trim((string)($tarih ?? ''));
    if ($tarih === '' || str_starts_with($tarih, '0000-00-00')) {
        return '-';
    }

    $ts = strtotime($tarih);
    if ($ts === false) {
        return $tarih;
    }
    return date('d.m.Y H:i', $ts);
}

function ay_isimleri_tr(): array
{
    return [
        1 => 'Ocak',
        2 => 'Şubat',
        3 => 'Mart',
        4 => 'Nisan',
        5 => 'Mayıs',
        6 => 'Haziran',
        7 => 'Temmuz',
        8 => 'Ağustos',
        9 => 'Eylül',
        10 => 'Ekim',
        11 => 'Kasım',
        12 => 'Aralık',
    ];
}

function ay_adi_tr(string $ym): string
{
    if (!preg_match('/^(\d{4})-(\d{2})$/', trim($ym), $m)) {
        return $ym;
    }
    $yil = (int)$m[1];
    $ay = (int)$m[2];
    $isimler = ay_isimleri_tr();
    if (!isset($isimler[$ay])) {
        return $ym;
    }
    return $isimler[$ay] . ' ' . $yil;
}

const EN_FAZLA_DONEM_AYI = 60;

/** İki tarihin ayları arasındaki ay sayısı (ikisi de dahil). */
function ay_sayisi(string $baslangic, string $bitis): int
{
    return ((int)substr($bitis, 0, 4) - (int)substr($baslangic, 0, 4)) * 12
        + (int)substr($bitis, 5, 2) - (int)substr($baslangic, 5, 2) + 1;
}

function ay_araligi_uret(string $baslangic, string $bitis): array
{
    $bas = substr(trim($baslangic), 0, 7);
    $bit = substr(trim($bitis), 0, 7);

    if (!gecerli_ay_mi($bas) || !gecerli_ay_mi($bit)) {
        return [];
    }

    $cur = DateTimeImmutable::createFromFormat('Y-m-d', $bas . '-01');
    $end = DateTimeImmutable::createFromFormat('Y-m-d', $bit . '-01');
    if (!$cur || !$end || $cur > $end) {
        return [];
    }

    $sonuc = [];
    $sayac = 0;
    while ($cur <= $end && $sayac < EN_FAZLA_DONEM_AYI) {
        $sonuc[] = $cur->format('Y-m');
        $cur = $cur->modify('+1 month');
        $sayac++;
    }

    return $sonuc;
}

function tr_kucult(?string $s): string
{
    $s = (string)($s ?? '');
    $s = strtr($s, [
        'İ' => 'i',
        'I' => 'ı',
        'Ş' => 'ş',
        'Ğ' => 'ğ',
        'Ü' => 'ü',
        'Ö' => 'ö',
        'Ç' => 'ç',
    ]);
    return mb_strtolower($s, 'UTF-8');
}

function slug_kod(string $metin): string
{
    $map = [
        'ç' => 'c', 'Ç' => 'c',
        'ğ' => 'g', 'Ğ' => 'g',
        'ı' => 'i', 'I' => 'i', 'İ' => 'i',
        'ö' => 'o', 'Ö' => 'o',
        'ş' => 's', 'Ş' => 's',
        'ü' => 'u', 'Ü' => 'u',
    ];
    $s = strtr(trim($metin), $map);
    $s = strtolower($s);
    $s = preg_replace('/[^a-z0-9]+/', '_', $s) ?? '';
    return trim($s, '_');
}

function telefon_temizle(?string $tel): string
{
    return preg_replace('/\D+/', '', (string)($tel ?? '')) ?? '';
}

function whatsapp_telefon(?string $tel): string
{
    $digits = telefon_temizle($tel);
    if ($digits === '') {
        return '';
    }

    if (str_starts_with($digits, '0090')) {
        $digits = substr($digits, 2);
    } elseif (str_starts_with($digits, '0') && strlen($digits) === 11) {
        $digits = '90' . substr($digits, 1);
    } elseif (strlen($digits) === 10 && str_starts_with($digits, '5')) {
        $digits = '90' . $digits;
    }

    if (strlen($digits) < 10 || strlen($digits) > 15) {
        return '';
    }

    return $digits;
}

function csrf_token(): string
{
    oturum_baslat();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_dogrula(?string $token): bool
{
    oturum_baslat();
    $beklenen = (string)($_SESSION['csrf_token'] ?? '');
    if ($beklenen === '' || $token === null || $token === '') {
        return false;
    }
    return hash_equals($beklenen, $token);
}

function csrf_istekten_al(): ?string
{
    $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_SERVER['HTTP_X_XSRF_TOKEN'] ?? '';
    if (is_string($header) && $header !== '') {
        return trim($header);
    }

    if (isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) && $_POST['csrf_token'] !== '') {
        return trim($_POST['csrf_token']);
    }

    if (isset($_POST['_csrf']) && is_string($_POST['_csrf']) && $_POST['_csrf'] !== '') {
        return trim($_POST['_csrf']);
    }

    $json = istek_json();
    if (isset($json['csrf_token']) && is_string($json['csrf_token']) && $json['csrf_token'] !== '') {
        return trim($json['csrf_token']);
    }

    return null;
}

function csrf_zorunlu(bool $api = false): void
{
    $token = csrf_istekten_al();
    if (csrf_dogrula($token)) {
        return;
    }

    if ($api) {
        json_yanit(false, 'Güvenlik doğrulaması (CSRF) başarısız. Sayfayı yenileyip tekrar deneyin.', [], 403);
    }

    http_response_code(403);
    echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Güvenlik Hatası</title></head><body style="font-family:system-ui,sans-serif;padding:24px;max-width:480px;margin:40px auto;text-align:center;"><h2>Güvenlik doğrulaması başarısız</h2><p>Oturum güvenlik anahtarı geçersiz veya süresi dolmuş. Lütfen geri dönüp sayfayı yenileyin.</p><p><a href="javascript:history.back()">Geri Dön</a></p></body></html>';
    exit;
}

function csrf_input(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function istek_json(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $contentType = (string)($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
    if (!str_contains(strtolower($contentType), 'application/json')) {
        $cache = [];
        return $cache;
    }

    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        $cache = [];
        return $cache;
    }

    $decoded = json_decode($raw, true);
    $cache = is_array($decoded) ? $decoded : [];
    return $cache;
}

function istek_param(string $anahtar, mixed $varsayilan = null): mixed
{
    $json = istek_json();
    if (array_key_exists($anahtar, $json)) {
        return $json[$anahtar];
    }
    if (array_key_exists($anahtar, $_POST)) {
        return $_POST[$anahtar];
    }
    if (array_key_exists($anahtar, $_GET)) {
        return $_GET[$anahtar];
    }
    return $varsayilan;
}

function json_yanit(bool $ok, string $mesaj = '', array $veri = [], int $kod = 200): never
{
    if (!headers_sent()) {
        http_response_code($kod);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }

    echo json_encode([
        'ok' => $ok,
        'mesaj' => $mesaj,
        'veri' => $veri,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function flash_ekle(string $tur, string $mesaj): void
{
    oturum_baslat();
    if (!isset($_SESSION['flash_mesajlar']) || !is_array($_SESSION['flash_mesajlar'])) {
        $_SESSION['flash_mesajlar'] = [];
    }
    $_SESSION['flash_mesajlar'][] = [
        'tur' => $tur,
        'mesaj' => $mesaj,
    ];
}

function flash_al(): array
{
    oturum_baslat();
    $liste = $_SESSION['flash_mesajlar'] ?? [];
    unset($_SESSION['flash_mesajlar']);
    return is_array($liste) ? $liste : [];
}

function url_olustur(string $yol = '', array $param = []): string
{
    $yol = ltrim($yol, '/');
    if (empty($param)) {
        return $yol;
    }
    $qs = http_build_query($param);
    return $yol . (str_contains($yol, '?') ? '&' : '?') . $qs;
}

function istemci_ip(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if ($ip === '') {
        return '';
    }
    return substr(trim($ip), 0, 45);
}

function guvenli_donus_url(?string $url, string $varsayilan = 'index.php'): string
{
    $url = trim((string)($url ?? ''));
    if ($url === '' || str_contains($url, '://') || str_starts_with($url, '//') || str_contains($url, '\\')) {
        return $varsayilan;
    }
    if (preg_match('/[\r\n]/', $url)) {
        return $varsayilan;
    }
    $yol = ltrim($url, '/');
    if ($yol === '' || str_starts_with(strtolower($yol), 'login.php') || str_starts_with(strtolower($yol), 'logout.php')) {
        return $varsayilan;
    }
    return $yol;
}

function hata_kodu_ayikla(Throwable $e, int $varsayilan = 400): int
{
    $kod = (int)$e->getCode();
    if ($kod >= 400 && $kod <= 599) {
        return $kod;
    }
    return $varsayilan;
}

/**
 * Veritabanı hatasını kullanıcıya SQL ayrıntısı göstermeden bildirir.
 * PDOException, RuntimeException'dan türediği için API'lerde ondan önce yakalanmalıdır.
 */
function vt_hatasi_yanitla(PDOException $e, string $kaynak): never
{
    error_log("[{$kaynak}] " . $e->getMessage());
    $kod = (int)($e->errorInfo[1] ?? 0);
    // MySQL 1205/1213: kilit bekleme/çakışma, SQLite 5: veritabanı meşgul
    if (in_array($kod, db_is_sqlite() ? [5] : [1205, 1213], true)) {
        json_yanit(false, 'Aynı anda başka bir işlem yapılıyordu. Lütfen tekrar deneyin.', [], 409);
    }
    json_yanit(false, app_debug_mi() ? $e->getMessage() : 'Kayıt sırasında bir veritabanı hatası oluştu. Bilgileri kontrol edip tekrar deneyin.', [], 500);
}

/** Metni kırpar; sütuna sığmayacak kadar uzunsa anlaşılır bir hata verir. */
function metin_sinirli(mixed $deger, int $enFazla, string $alan): string
{
    $metin = trim(is_scalar($deger) ? (string)$deger : '');
    if (mb_strlen($metin, 'UTF-8') > $enFazla) {
        throw new InvalidArgumentException("{$alan} en fazla {$enFazla} karakter olabilir.", 400);
    }
    return $metin;
}

/**
 * Kullanıcı adını küçük harfe çevirir. Veritabanının Türkçe karşılaştırması I/ı ile i'yi
 * ayrı saydığından "ILKER" ve "İLKER" burada "ilker" yapılır.
 */
function kullanici_adi_duzelt(string $ad): string
{
    return strtolower(strtr(trim($ad), ['İ' => 'i', 'ı' => 'i', 'I' => 'i']));
}

const KULLANICI_ADI_KURALI = 'Kullanıcı adı 3-60 karakter olmalı ve yalnızca küçük harf (a-z), rakam, nokta (.), tire (-) veya alt çizgi (_) içermelidir.';

function kullanici_adi_gecerli_mi(string $ad): bool
{
    return preg_match('/^[a-z0-9._-]{3,60}$/D', $ad) === 1;
}

function app_debug_mi(): bool
{
    if (defined('APP_DEBUG')) {
        return (bool)APP_DEBUG;
    }
    $env = getenv('SERVIS_APP_DEBUG');
    return $env !== false && in_array(strtolower($env), ['1', 'true', 'yes', 'on'], true);
}
