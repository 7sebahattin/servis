<?php
declare(strict_types=1);

/**
 * Okul Servisi Takip — Kapsamlı Otomatik Entegrasyon Test Paketi
 *
 * Geçici ve izole bir SQLite veritabanı üzerinde çalışır; çıkışta tüm geçici
 * dosyaları (SQLite, WAL/SHM, çerezler, oturumlar, test hız limiti dosyaları) temizler.
 *
 * Kullanım:
 *   php tests/run_tests.php
 *
 * MySQL ile (yalnızca adı "_test" ile biten BOŞ bir veritabanında çalışır):
 *   SERVIS_TEST_DB=mysql SERVIS_DB_HOST=127.0.0.1 SERVIS_DB_NAME=servis_test \
 *   SERVIS_DB_USER=... SERVIS_DB_PASS=... php tests/run_tests.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Bu test paketi yalnızca CLI üzerinden çalıştırılabilir.\n");
}

$kokDizin = dirname(__DIR__);
$tmpDizin = rtrim(sys_get_temp_dir(), '/\\') . '/servis_qa_' . bin2hex(random_bytes(6));
if (!mkdir($tmpDizin, 0700, true) && !is_dir($tmpDizin)) {
    fwrite(STDERR, "Geçici test klasörü oluşturulamadı: {$tmpDizin}\n");
    exit(1);
}

$sessionDizin = $tmpDizin . '/sessions';
mkdir($sessionDizin, 0700, true);
ini_set('session.save_path', $sessionDizin);

$sqliteYol = $tmpDizin . '/test.sqlite';
$testSurucu = getenv('SERVIS_TEST_DB') === 'mysql' ? 'mysql' : 'sqlite';
if ($testSurucu === 'mysql' && !str_ends_with((string)getenv('SERVIS_DB_NAME'), '_test')) {
    fwrite(STDERR, "MySQL testleri yalnızca adı \"_test\" ile biten bir veritabanında çalışır (SERVIS_DB_NAME).\n");
    exit(1);
}
putenv('SERVIS_DB_DRIVER=' . $testSurucu);
putenv('SERVIS_SQLITE_PATH=' . $sqliteYol);
putenv('SERVIS_APP_DEBUG=1');
$_ENV['SERVIS_DB_DRIVER'] = $testSurucu;
$_ENV['SERVIS_SQLITE_PATH'] = $sqliteYol;
$_ENV['SERVIS_APP_DEBUG'] = '1';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

$sunucuProc = null;
$rateLimitTemizlenecekler = [];

$klasorSil = static function (string $dir): void {
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    if ($items === false) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            $sub = scandir($path);
            if ($sub !== false) {
                foreach ($sub as $s) {
                    if ($s !== '.' && $s !== '..') {
                        @unlink($path . '/' . $s);
                    }
                }
            }
            @rmdir($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
};

register_shutdown_function(static function () use (&$sunucuProc, &$rateLimitTemizlenecekler, $tmpDizin, $klasorSil): void {
    if (is_resource($sunucuProc)) {
        @proc_terminate($sunucuProc);
        @proc_close($sunucuProc);
        $sunucuProc = null;
    }
    if (function_exists('db_sifirla')) {
        db_sifirla();
    }
    if (function_exists('giris_limit_temizle')) {
        foreach (array_unique($rateLimitTemizlenecekler) as $kul) {
            @giris_limit_temizle((string)$kul);
        }
    }
    $klasorSil($tmpDizin);
});

ob_start();
define('SERVIS_BOOTSTRAP_MINIMAL', true);
require_once $kokDizin . '/includes/bootstrap.php';

// Test Assertion Yardımcıları
$testSayac = ['toplam' => 0, 'basarili' => 0, 'basarisiz' => 0];
$hatalar = [];

function test_etiket(string $baslik): void
{
    echo "\n=== {$baslik} ===\n";
}

function assert_true(bool $kosul, string $mesaj): void
{
    global $testSayac, $hatalar;
    $testSayac['toplam']++;
    if ($kosul) {
        $testSayac['basarili']++;
        echo "  [OK] {$mesaj}\n";
    } else {
        $testSayac['basarisiz']++;
        $hatalar[] = $mesaj;
        echo "  [FAIL] {$mesaj}\n";
    }
}

function assert_same(mixed $beklenen, mixed $gercek, string $mesaj): void
{
    $esit = $beklenen === $gercek;
    if (!$esit) {
        $bStr = var_export($beklenen, true);
        $gStr = var_export($gercek, true);
        assert_true(false, "{$mesaj} (Beklenen: {$bStr}, Gerçek: {$gStr})");
        return;
    }
    assert_true(true, $mesaj);
}

function assert_kurus(float|int|string $beklenenTl, float|int|string $gercekTl, string $mesaj): void
{
    $bK = kurus_yap($beklenenTl);
    $gK = kurus_yap($gercekTl);
    if ($bK !== $gK) {
        assert_true(false, "{$mesaj} (Beklenen kuruş: {$bK}, Gerçek kuruş: {$gK})");
        return;
    }
    assert_true(true, $mesaj);
}

function assert_throws(callable $fn, string $beklenenSinif, string $mesaj, ?int $beklenenKod = null): void
{
    try {
        $fn();
        assert_true(false, "{$mesaj} (İstisna bekleniyordu, fırlatılmadı)");
    } catch (Throwable $e) {
        $sinifOk = $e instanceof $beklenenSinif;
        $kodOk = $beklenenKod === null || (int)$e->getCode() === $beklenenKod;
        assert_true(
            $sinifOk && $kodOk,
            "{$mesaj} (Alınan: " . get_class($e) . " [{$e->getCode()}]: {$e->getMessage()})"
        );
    }
}

// HTTP İstemci Yardımcıları (php -S için)
function bos_port_bul(): int
{
    $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if ($sock === false) {
        throw new RuntimeException("Boş port bulunamadı: {$errstr}");
    }
    $name = stream_socket_get_name($sock, false);
    fclose($sock);
    $parts = explode(':', (string)$name);
    return (int)end($parts);
}

function php_sunucusu_baslat(string $kokDizin, string $sqliteYol, int $port): mixed
{
    $cmd = sprintf(
        'php -S 127.0.0.1:%d -t %s',
        $port,
        escapeshellarg($kokDizin)
    );
    $env = array_merge(getenv(), $_ENV, [
        'PATH' => getenv('PATH') ?: '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin',
        'SERVIS_DB_DRIVER' => (string)getenv('SERVIS_DB_DRIVER'),
        'SERVIS_SQLITE_PATH' => $sqliteYol,
        'SERVIS_APP_DEBUG' => '1',
    ]);
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', '/dev/null', 'w'],
        2 => ['file', '/dev/null', 'w'],
    ];
    $proc = proc_open($cmd, $descriptors, $pipes, $kokDizin, $env);
    if (!is_resource($proc)) {
        throw new RuntimeException('PHP test sunucusu başlatılamadı.');
    }
    fclose($pipes[0]);

    // Sunucu hazır olana kadar bekle
    $baslangic = microtime(true);
    while (microtime(true) - $baslangic < 5.0) {
        $conn = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        if ($conn !== false) {
            fclose($conn);
            return $proc;
        }
        usleep(50000);
    }
    throw new RuntimeException('PHP test sunucusu 5 saniye içinde yanıt vermedi.');
}

function http_istek(
    string $baseUrl,
    string $yol,
    string $metot = 'GET',
    array|string|null $veri = null,
    ?string $cookieJar = null,
    array $headers = [],
    bool $jsonMod = false
): array {
    $ch = curl_init($baseUrl . '/' . ltrim($yol, '/'));
    $hdrs = $headers;
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);

    if ($cookieJar !== null) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieJar);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieJar);
    }

    $metot = strtoupper($metot);
    if ($metot === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($jsonMod) {
            $body = is_string($veri) ? $veri : json_encode($veri ?? [], JSON_UNESCAPED_UNICODE);
            $hdrs[] = 'Content-Type: application/json; charset=UTF-8';
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        } else {
            $body = is_array($veri) ? http_build_query($veri) : (string)($veri ?? '');
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
    }

    if (!empty($hdrs)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $hdrs);
    }

    $resp = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($resp === false) {
        throw new RuntimeException("HTTP isteği başarısız ({$yol}): {$err}");
    }

    $json = json_decode($resp, true);
    return [
        'status' => $status,
        'body' => $resp,
        'json' => is_array($json) ? $json : null,
    ];
}

function html_csrf_ayikla(string $html): string
{
    if (preg_match('/name="csrf_token"\s+value="([a-f0-9]+)"/i', $html, $m)) {
        return $m[1];
    }
    if (preg_match('/<meta\s+name="csrf-token"\s+content="([a-f0-9]+)"/i', $html, $m)) {
        return $m[1];
    }
    return '';
}

function http_giris_yap(string $baseUrl, string $cookieJar, string $kullaniciAdi, string $sifre): string
{
    $get = http_istek($baseUrl, 'login.php', 'GET', null, $cookieJar);
    $csrf = html_csrf_ayikla($get['body']);
    if ($csrf === '') {
        throw new RuntimeException('login.php üzerinden CSRF token alınamadı.');
    }
    $post = http_istek($baseUrl, 'login.php', 'POST', [
        'csrf_token' => $csrf,
        'kullanici_adi' => $kullaniciAdi,
        'sifre' => $sifre,
    ], $cookieJar);

    if ($post['status'] !== 302) {
        throw new RuntimeException("HTTP giriş başarısız ({$kullaniciAdi}), durum: {$post['status']}");
    }

    $home = http_istek($baseUrl, 'index.php', 'GET', null, $cookieJar);
    $yeniCsrf = html_csrf_ayikla($home['body']);
    if ($yeniCsrf === '') {
        throw new RuntimeException("Giriş sonrası CSRF token alınamadı ({$kullaniciAdi}).");
    }
    return $yeniCsrf;
}

function cli_oturum_ayarla(int $kullaniciId, ?int $seciliIsletmeId = null): void
{
    oturum_baslat();
    $_SESSION['kullanici_id'] = $kullaniciId;
    oturum_sifre_izi_yaz($kullaniciId);
    if ($seciliIsletmeId !== null && $seciliIsletmeId > 0) {
        $_SESSION['secili_isletme_id'] = $seciliIsletmeId;
    } else {
        unset($_SESSION['secili_isletme_id']);
    }
    aktif_kullanici(true);
}

try {
    // =========================================================================
    // 1. ŞEMA GÖÇÜ, TEKRAR ÇALIŞTIRILABİLİRLİK (IDEMPOTENCY) VE BAŞLANGIÇ VERİLERİ
    // =========================================================================
    test_etiket('1. Şema Göçü (goc_calistir), Idempotency ve Başlangıç Tanımları');

    assert_same($testSurucu === 'sqlite', db_is_sqlite(), "Test ortamı seçilen sürücüyü kullanıyor: {$testSurucu}");
    if (!db_is_sqlite() && db()->query('SHOW TABLES')->fetch()) {
        throw new RuntimeException('Test veritabanı boş değil; mevcut verilere dokunulmadı.');
    }
    assert_true(goc_gerekli_mi(), 'Başlangıçta şema göçü gerekli');
    assert_true(kurulum_gerekli_mi(), 'Başlangıçta kurulum gerekli (sıfır kullanıcı)');

    $goc1 = goc_calistir();
    assert_same(['001_ilk_sema', '002_baslangic_tanimlari', '003_makbuz_sayaclari', '004_borc_isaretleri', '005_tahsilat_istek_anahtari'], $goc1['uygulanan'], 'İlk göçte tüm sürümler uygulandı');
    assert_same([], $goc1['hatalar'], 'İlk göç hatasız tamamlandı');
    assert_true(!goc_gerekli_mi(), 'Göç sonrası goc_gerekli_mi() false döner');

    $goc2 = goc_calistir();
    assert_same([], $goc2['uygulanan'], 'İkinci goc_calistir() çağrısında yeni göç uygulanmadı (idempotent)');
    assert_same(['001_ilk_sema', '002_baslangic_tanimlari', '003_makbuz_sayaclari', '004_borc_isaretleri', '005_tahsilat_istek_anahtari'], $goc2['atlanan'], 'İkinci çağrıda tüm göçler atlandı');

    $pdo = db();
    $beklenenTablolar = [
        'isletmeler', 'roller', 'kullanicilar', 'tanimlar', 'sistem_ayarlari',
        'ogrenciler', 'ogrenci_aylik_borclar', 'tahsilatlar', 'tahsilat_kalemleri',
        'denetim_kayitlari', 'semalar_goc',
    ];
    foreach ($beklenenTablolar as $tablo) {
        assert_true(db_tablo_var_mi($tablo), "Tablo mevcut: {$tablo}");
    }

    assert_same(0, (int)$pdo->query('SELECT COUNT(*) FROM kullanicilar')->fetchColumn(), 'Varsayılan kullanıcı oluşturulmadı (0 kayıt)');
    assert_same(0, (int)$pdo->query('SELECT COUNT(*) FROM isletmeler')->fetchColumn(), 'Varsayılan işletme oluşturulmadı (0 kayıt)');

    $roller = rol_listele(false);
    $rolKodlari = array_column($roller, 'kod');
    assert_same(['super_admin', 'isletme_yoneticisi', 'muhasebe', 'sofor'], $rolKodlari, '4 dinamik başlangıç rolü oluşturuldu');

    $odemeYontemleri = tanim_listele('odeme_yontemi', 0, false);
    assert_same(['nakit', 'havale_eft', 'kredi_karti'], array_column($odemeYontemleri, 'kod'), 'Başlangıç ödeme yöntemleri eklendi');

    $donemSablonlari = tanim_listele('donem_sablonu', 0, false);
    assert_same(2, count($donemSablonlari), '2 başlangıç dönem şablonu eklendi');

    assert_same('Servis Takip', ayar_getir('uygulama_adi'), 'Varsayılan uygulama_adi ayarı yüklendi');
    assert_same('2026-09-01', ayar_getir('varsayilan_donem_baslangic'), 'Varsayılan dönem başlangıç ayarı yüklendi');
    assert_same('2027-06-30', ayar_getir('varsayilan_donem_bitis'), 'Varsayılan dönem bitiş ayarı yüklendi');
    assert_same('₺', ayar_getir('varsayilan_para_birimi'), 'Varsayılan para birimi ayarı yüklendi');

    // =========================================================================
    // 2. İLK KURULUM (SUPER ADMIN), GİRİŞ, HATALI ŞİFRE VE RATE LIMITING
    // =========================================================================
    test_etiket('2. İlk Kurulum (kurulum.php), Giriş, Hatalı Şifre ve Hız Sınırı (Rate Limiting)');

    $port = bos_port_bul();
    $baseUrl = "http://127.0.0.1:{$port}";
    $sunucuProc = php_sunucusu_baslat($kokDizin, $sqliteYol, $port);

    $superCookie = $tmpDizin . '/cookie_super.txt';
    $preApi = http_istek($baseUrl, 'api/ozet.php', 'GET', null, $superCookie);
    assert_same(503, $preApi['status'], 'Kurulum öncesi API isteği 503 döndürdü');

    $kurulumGet = http_istek($baseUrl, 'kurulum.php', 'GET', null, $superCookie);
    assert_same(200, $kurulumGet['status'], 'kurulum.php açıldı (HTTP 200)');
    $kurulumCsrf = html_csrf_ayikla($kurulumGet['body']);
    assert_true($kurulumCsrf !== '', 'kurulum.php geçerli CSRF token üretti');

    $kurulumPost = http_istek($baseUrl, 'kurulum.php', 'POST', [
        'csrf_token' => $kurulumCsrf,
        'isletme_adi' => 'Yıldız Servis A.Ş.',
        'ad_soyad' => 'Sebahattin Yönetici',
        'kullanici_adi' => 'sebahattin',
        'telefon' => '0532 111 22 33',
        'sifre' => 'Admin1234!',
        'sifre_tekrar' => 'Admin1234!',
    ], $superCookie);
    assert_same(302, $kurulumPost['status'], 'kurulum.php ilk Süper Yönetici ve İşletme A kurulumu 302 ile tamamlandı');
    assert_true(!kurulum_gerekli_mi(), 'Kurulum sonrası kurulum_gerekli_mi() false döner');

    $kurulumKilitPost = http_istek($baseUrl, 'kurulum.php', 'POST', [
        'csrf_token' => $kurulumCsrf,
        'isletme_adi' => 'Saldırgan İşletme',
        'ad_soyad' => 'Saldırgan',
        'kullanici_adi' => 'hacker',
        'sifre' => 'Hacker123!',
        'sifre_tekrar' => 'Hacker123!',
    ], $tmpDizin . '/cookie_anon.txt');
    assert_same(403, $kurulumKilitPost['status'], 'Kurulum sonrası kurulum.php POST isteği 403 ile kalıcı kilitli');
    assert_same(1, (int)$pdo->query('SELECT COUNT(*) FROM kullanicilar')->fetchColumn(), 'Kilitli kurulum ek kullanıcı oluşturmadı');

    $isletmeAId = (int)$pdo->query('SELECT id FROM isletmeler ORDER BY id ASC LIMIT 1')->fetchColumn();
    $superAdminId = (int)$pdo->query("SELECT id FROM kullanicilar WHERE kullanici_adi = 'sebahattin'")->fetchColumn();
    assert_true($isletmeAId > 0 && $superAdminId > 0, 'İşletme A ve Süper Yönetici veritabanında kayıtlı');

    // Hatalı şifre ve doğru şifre ile giriş testi (CLI + HTTP)
    $rateLimitTemizlenecekler[] = 'sebahattin';
    $yanlis = giris_yap('sebahattin', 'YanlisSifre123');
    assert_true($yanlis['ok'] === false, 'Hatalı şifre ile giriş reddedildi');

    $dogru = giris_yap('sebahattin', 'Admin1234!');
    assert_true($dogru['ok'] === true, 'Doğru kullanıcı_adi ve şifre ile giriş başarılı');
    assert_true(super_admin_mi($dogru['kullanici']), 'Giriş yapan kullanıcı super_admin olarak tanındı');

    // Rate limiting testi (7 hatalı deneme -> 8. engellenir)
    $rateUser = 'rate_test_user';
    $rateLimitTemizlenecekler[] = $rateUser;
    giris_limit_temizle($rateUser);
    for ($i = 1; $i <= 7; $i++) {
        $deneme = giris_yap($rateUser, 'Hatali123!');
        assert_true($deneme['ok'] === false, "Rate limit hatalı deneme {$i}/7 reddedildi");
    }
    $engelli = giris_yap($rateUser, 'Hatali123!');
    assert_true(
        $engelli['ok'] === false && str_contains((string)$engelli['mesaj'], 'Çok fazla başarısız deneme'),
        '7 hatalı denemeden sonra 8. deneme hız sınırı ile engellendi'
    );
    giris_limit_temizle($rateUser);

    // HTTP üzerinden Super Admin CSRF token al
    $superHome = http_istek($baseUrl, 'index.php', 'GET', null, $superCookie);
    assert_same(200, $superHome['status'], 'Süper Yönetici oturumu ile index.php açıldı');
    $superCsrf = html_csrf_ayikla($superHome['body']);
    assert_true($superCsrf !== '', 'Süper Yönetici CSRF token alındı');

    // =========================================================================
    // 3. ÇOKLU İŞLETME (TENANT) İZOLASYONU VE RBAC YETKİ TESTLERİ
    // =========================================================================
    test_etiket('3. Çoklu İşletme (Tenant) İzolasyonu ve RBAC Yetki Sınırları');

    // İşletme B oluştur
    $islBYanit = http_istek($baseUrl, 'api/tanimlamalar.php?islem=isletme_kaydet', 'POST', [
        'ad' => 'Güneş Turizm Ltd.',
        'yetkili_ad' => 'Mehmet Güneş',
        'telefon' => '0533 222 33 44',
        'dekont_onek' => 'GUN',
        'para_birimi' => '₺',
    ], $superCookie, ['X-CSRF-Token: ' . $superCsrf], true);
    assert_same(200, $islBYanit['status'], 'Süper Yönetici İşletme B oluşturdu');
    assert_true(($islBYanit['json']['ok'] ?? false) === true, 'İşletme B oluşturma JSON ok=true');
    $isletmeBId = (int)$islBYanit['json']['veri']['id'];
    assert_true($isletmeBId > $isletmeAId, 'İşletme B ID geçerli');

    // Rol ID'lerini çek
    $rolHarita = [];
    foreach (rol_listele(false) as $r) {
        $rolHarita[$r['kod']] = (int)$r['id'];
    }

    // İşletme A için Şoför A (sofor)
    $soforAYanit = http_istek($baseUrl, 'api/tanimlamalar.php?islem=kullanici_kaydet', 'POST', [
        'isletme_id' => $isletmeAId,
        'rol_id' => $rolHarita['sofor'],
        'kullanici_adi' => 'sofor_a',
        'ad_soyad' => 'Ahmet Şoför A',
        'telefon' => '0535 100 00 01',
        'sifre' => 'Sofor1234!',
        'sifre_tekrar' => 'Sofor1234!',
        'aktif' => 1,
    ], $superCookie, ['X-CSRF-Token: ' . $superCsrf], true);
    assert_same(200, $soforAYanit['status'], 'Şoför A (sofor, İşletme A) oluşturuldu');
    $soforAId = (int)$soforAYanit['json']['veri']['id'];

    // İşletme B için Yönetici B (isletme_yoneticisi)
    $yonBYanit = http_istek($baseUrl, 'api/tanimlamalar.php?islem=kullanici_kaydet', 'POST', [
        'isletme_id' => $isletmeBId,
        'rol_id' => $rolHarita['isletme_yoneticisi'],
        'kullanici_adi' => 'yonetici_b',
        'ad_soyad' => 'Ayşe Yönetici B',
        'telefon' => '0535 200 00 02',
        'sifre' => 'Yonetici123!',
        'sifre_tekrar' => 'Yonetici123!',
        'aktif' => 1,
    ], $superCookie, ['X-CSRF-Token: ' . $superCsrf], true);
    assert_same(200, $yonBYanit['status'], 'Yönetici B (isletme_yoneticisi, İşletme B) oluşturuldu');
    $yonBId = (int)$yonBYanit['json']['veri']['id'];

    // İşletme A'ya bir öğrenci (A1) ve İşletme B'ye bir öğrenci (B1) ekle (Super Admin olarak)
    cli_oturum_ayarla($superAdminId, null);
    $ogrenciA1Id = ogrenci_kaydet([
        'isletme_id' => $isletmeAId,
        'ad_soyad' => 'Öğrenci A1',
        'veli_ad_soyad' => 'Veli A1',
        'veli_telefon' => '0541 111 11 11',
        'aylik_ucret' => 2000,
        'donem_baslangic' => '2026-09-01',
        'donem_bitis' => '2026-11-30',
    ]);
    $ogrenciA1 = ogrenci_getir($ogrenciA1Id);
    $borcA1IlkId = (int)$ogrenciA1['borclar'][0]['id'];

    // Yönetici B HTTP girişi + İşletme B öğrencisi (B1) oluşturma
    $yonBCookie = $tmpDizin . '/cookie_yonb.txt';
    $yonBCsrf = http_giris_yap($baseUrl, $yonBCookie, 'yonetici_b', 'Yonetici123!');
    $ogrBYanit = http_istek($baseUrl, 'api/ogrenciler.php?islem=kaydet', 'POST', [
        'ad_soyad' => 'Öğrenci B1',
        'veli_ad_soyad' => 'Veli B1',
        'veli_telefon' => '0542 222 22 22',
        'aylik_ucret' => 3000,
        'donem_baslangic' => '2026-09-01',
        'donem_bitis' => '2026-11-30',
    ], $yonBCookie, ['X-CSRF-Token: ' . $yonBCsrf], true);
    assert_same(200, $ogrBYanit['status'], 'Yönetici B kendi işletmesine Öğrenci B1 ekledi');
    $ogrenciB1Id = (int)$ogrBYanit['json']['veri']['id'];
    $borcB1IlkId = (int)$ogrBYanit['json']['veri']['borclar'][0]['id'];

    // Şoför A HTTP girişi ve yetki + izolasyon testleri
    $soforACookie = $tmpDizin . '/cookie_sofora.txt';
    $soforACsrf = http_giris_yap($baseUrl, $soforACookie, 'sofor_a', 'Sofor1234!');

    $sList = http_istek($baseUrl, 'api/ogrenciler.php?islem=liste', 'GET', null, $soforACookie);
    assert_same(200, $sList['status'], 'Şoför A kendi öğrenci listesini görebilir');
    $sListIds = array_column($sList['json']['veri']['liste'] ?? [], 'id');
    assert_true(in_array($ogrenciA1Id, $sListIds, true), 'Şoför A listesinde Öğrenci A1 var');
    assert_true(!in_array($ogrenciB1Id, $sListIds, true), 'Şoför A listesinde İşletme B öğrencisi (B1) YOK');

    $sDetayB = http_istek($baseUrl, "api/ogrenciler.php?islem=detay&id={$ogrenciB1Id}", 'GET', null, $soforACookie);
    assert_same(404, $sDetayB['status'], 'Şoför A Öğrenci B1 detayını okuyamaz (404)');

    $sOgrEkle = http_istek($baseUrl, 'api/ogrenciler.php?islem=kaydet', 'POST', [
        'ad_soyad' => 'Yetkisiz Öğrenci',
        'aylik_ucret' => 1500,
    ], $soforACookie, ['X-CSRF-Token: ' . $soforACsrf], true);
    assert_same(403, $sOgrEkle['status'], 'Şoför A öğrenci ekleyemez (403)');

    $sOgrDuzenle = http_istek($baseUrl, 'api/ogrenciler.php?islem=kaydet', 'POST', [
        'id' => $ogrenciA1Id,
        'ad_soyad' => 'Değiştirilmiş A1',
        'aylik_ucret' => 100,
    ], $soforACookie, ['X-CSRF-Token: ' . $soforACsrf], true);
    assert_same(403, $sOgrDuzenle['status'], 'Şoför A öğrenci düzenleyemez (403)');

    $sTahsilatB = http_istek($baseUrl, 'api/tahsilat.php?islem=kaydet', 'POST', [
        'ogrenci_id' => $ogrenciB1Id,
        'odeme_tarihi' => db_today(),
        'kalemler' => [['borc_id' => $borcB1IlkId, 'tutar' => 500]],
    ], $soforACookie, ['X-CSRF-Token: ' . $soforACsrf], true);
    assert_same(403, $sTahsilatB['status'], 'Şoför A İşletme B öğrencisi için tahsilat alamaz (403)');

    $sTahsilatA = http_istek($baseUrl, 'api/tahsilat.php?islem=kaydet', 'POST', [
        'ogrenci_id' => $ogrenciA1Id,
        'odeme_tarihi' => db_today(),
        'odeme_yontemi_ad' => 'Nakit',
        'kalemler' => [['borc_id' => $borcA1IlkId, 'tutar' => 500]],
    ], $soforACookie, ['X-CSRF-Token: ' . $soforACsrf], true);
    assert_same(200, $sTahsilatA['status'], 'Şoför A kendi öğrencisi (A1) için tahsilat alabilir');
    $tahsilatA1Id = (int)$sTahsilatA['json']['veri']['id'];

    $sIptalA = http_istek($baseUrl, 'api/tahsilat.php?islem=iptal', 'POST', [
        'id' => $tahsilatA1Id,
        'neden' => 'Deneme',
    ], $soforACookie, ['X-CSRF-Token: ' . $soforACsrf], true);
    assert_same(403, $sIptalA['status'], 'Şoför A tahsilat iptal edemez (403)');

    $sBorcDuz = http_istek($baseUrl, 'api/tahsilat.php?islem=borc_duzenle', 'POST', [
        'borc_id' => $borcA1IlkId,
        'indirim' => 500,
    ], $soforACookie, ['X-CSRF-Token: ' . $soforACsrf], true);
    assert_same(403, $sBorcDuz['status'], 'Şoför A borç/indirim düzenleyemez (403)');

    assert_same(403, http_istek($baseUrl, 'api/ozet.php', 'GET', null, $soforACookie)['status'], 'Şoför A özet API erişimi reddedilir (403)');
    assert_same(403, http_istek($baseUrl, 'api/raporlar.php?islem=alacak', 'GET', null, $soforACookie)['status'], 'Şoför A alacak raporu erişimi reddedilir (403)');
    assert_same(403, http_istek($baseUrl, "api/raporlar.php?islem=ogrenci_alacak&ogrenci_id={$ogrenciA1Id}", 'GET', null, $soforACookie)['status'], 'Şoför A öğrenci alacak raporu erişimi reddedilir (403)');
    assert_same(403, http_istek($baseUrl, 'api/tanimlamalar.php?islem=ozet_veri', 'GET', null, $soforACookie)['status'], 'Şoför A tanımlamalar ekranı verilerine erişemez (403)');
    assert_same(403, http_istek($baseUrl, 'api/tanimlamalar.php?islem=kullanici_kaydet', 'POST', ['kullanici_adi' => 'x'], $soforACookie, ['X-CSRF-Token: ' . $soforACsrf], true)['status'], 'Şoför A kullanıcı oluşturamaz (403)');

    // Yönetici B izolasyon & yetki yükseltme engelleme testleri
    $ybList = http_istek($baseUrl, 'api/ogrenciler.php?islem=liste', 'GET', null, $yonBCookie);
    $ybListIds = array_column($ybList['json']['veri']['liste'] ?? [], 'id');
    assert_true(in_array($ogrenciB1Id, $ybListIds, true), 'Yönetici B listesinde Öğrenci B1 var');
    assert_true(!in_array($ogrenciA1Id, $ybListIds, true), 'Yönetici B listesinde İşletme A öğrencisi (A1) YOK');

    assert_same(404, http_istek($baseUrl, "api/ogrenciler.php?islem=detay&id={$ogrenciA1Id}", 'GET', null, $yonBCookie)['status'], 'Yönetici B Öğrenci A1 detayını okuyamaz (404)');
    assert_same(403, http_istek($baseUrl, 'api/ogrenciler.php?islem=kaydet', 'POST', ['id' => $ogrenciA1Id, 'ad_soyad' => 'Hack'], $yonBCookie, ['X-CSRF-Token: ' . $yonBCsrf], true)['status'], 'Yönetici B Öğrenci A1 kaydını düzenleyemez (403)');
    assert_same(403, http_istek($baseUrl, 'api/tahsilat.php?islem=kaydet', 'POST', ['ogrenci_id' => $ogrenciA1Id, 'kalemler' => [['borc_id' => $borcA1IlkId, 'tutar' => 100]]], $yonBCookie, ['X-CSRF-Token: ' . $yonBCsrf], true)['status'], 'Yönetici B Öğrenci A1 için tahsilat alamaz (403)');

    // Tekrarlanan istek, benzer tahsilat ve işletme ayarları (HTTP üzerinden)
    $odeA = static fn(array $ek): array => http_istek($baseUrl, 'api/tahsilat.php?islem=kaydet', 'POST', array_merge([
        'ogrenci_id' => $ogrenciA1Id, 'odeme_tarihi' => db_today(), 'odeme_yontemi_ad' => 'Nakit',
        'kalemler' => [['borc_id' => $borcA1IlkId, 'tutar' => 7]],
    ], $ek), $soforACookie, ['X-CSRF-Token: ' . $soforACsrf], true);
    $ode1 = $odeA(['istek_anahtari' => 'aaaaaaaa1111']);
    $ode2 = $odeA(['istek_anahtari' => 'aaaaaaaa1111']);
    assert_same($ode1['json']['veri']['makbuz_no'], $ode2['json']['veri']['makbuz_no'], 'Aynı isteğin tekrarı ikinci makbuz kesmedi');
    $ode3 = $odeA(['istek_anahtari' => 'bbbbbbbb2222']);
    assert_same(428, $ode3['status'], 'Az önceyle aynı tutarda ikinci tahsilat onay istedi');
    $ode4 = $odeA(['istek_anahtari' => 'bbbbbbbb2222', 'tekrar_onay' => 1]);
    assert_same(200, $ode4['status'], 'Onaylanınca ikinci tahsilat kaydedildi');
    foreach ([$ode1, $ode4] as $o) {
        tahsilat_iptal((int)$o['json']['veri']['id'], 'test');
    }

    $ayarB = static fn(array $a): array => http_istek($baseUrl, 'api/tanimlamalar.php?islem=ayar_kaydet', 'POST', ['ayarlar' => $a], $yonBCookie, ['X-CSRF-Token: ' . $yonBCsrf], true);
    $eskiAd = ayar_getir('uygulama_adi', 'Servis Takip');
    $a1 = $ayarB(['dekont_onek' => 'yeni-önek12345', 'para_birimi' => '€', 'uygulama_adi' => 'Ele Geçti']);
    assert_same(200, $a1['status'], 'İşletme yöneticisi ayarlarını kaydetti');
    $islB = $pdo->query("SELECT i.dekont_onek, i.para_birimi FROM isletmeler i JOIN ogrenciler o ON o.isletme_id = i.id WHERE o.id = {$ogrenciB1Id}")->fetch();
    assert_same(['dekont_onek' => 'YENINEK1', 'para_birimi' => '€'], $islB, 'Makbuz öneki ve para birimi işletmeye gerçekten uygulandı');
    assert_same(['YENINEK1', '€'], [$a1['json']['veri']['ayarlar']['dekont_onek'], $a1['json']['veri']['ayarlar']['para_birimi']], 'Ayar formu geçerli değerleri gösteriyor');
    assert_same($eskiAd, ayar_getir('uygulama_adi', 'Servis Takip'), 'İşletme yöneticisi uygulama adını değiştiremedi');
    $a2 = $ayarB(['whatsapp_borc_sablon' => 'Merhaba {velii}']);
    assert_same(400, $a2['status'], 'Şablondaki yanlış yazılmış alan reddedildi');
    $ayarB(['para_birimi' => '₺']);
    assert_same(403, http_istek($baseUrl, 'api/tahsilat.php?islem=iptal', 'POST', ['id' => $tahsilatA1Id, 'neden' => 'Hack'], $yonBCookie, ['X-CSRF-Token: ' . $yonBCsrf], true)['status'], 'Yönetici B İşletme A makbuzunu iptal edemez (403)');
    assert_same(404, http_istek($baseUrl, "api/raporlar.php?islem=ogrenci_alacak&ogrenci_id={$ogrenciA1Id}", 'GET', null, $yonBCookie)['status'], 'Yönetici B Öğrenci A1 alacak raporunu göremez (404)');

    $ybAlacak = http_istek($baseUrl, 'api/raporlar.php?islem=alacak', 'GET', null, $yonBCookie);
    $ybAlacakOgrIds = array_column($ybAlacak['json']['veri']['satirlar'] ?? [], 'ogrenci_id');
    assert_true(!in_array($ogrenciA1Id, $ybAlacakOgrIds, true), 'Yönetici B genel alacak raporunda İşletme A öğrencisi görünmez');

    $ybOzet = http_istek($baseUrl, 'api/ozet.php', 'GET', null, $yonBCookie);
    assert_same(0, (int)($ybOzet['json']['veri']['toplam_makbuz_sayisi'] ?? -1), 'Yönetici B özetinde İşletme A tahsilatları görünmez');

    // Yönetici B -> super_admin yetki yükseltme engelleri
    assert_same(403, http_istek($baseUrl, 'api/tanimlamalar.php?islem=isletme_sec', 'POST', ['isletme_id' => $isletmeAId], $yonBCookie, ['X-CSRF-Token: ' . $yonBCsrf], true)['status'], 'Yönetici B işletme değiştiremez (403)');
    assert_same(403, http_istek($baseUrl, 'api/tanimlamalar.php?islem=isletme_kaydet', 'POST', ['ad' => 'Yeni İşletme'], $yonBCookie, ['X-CSRF-Token: ' . $yonBCsrf], true)['status'], 'Yönetici B yeni işletme oluşturamaz (403)');
    assert_same(403, http_istek($baseUrl, 'api/tanimlamalar.php?islem=kullanici_kaydet', 'POST', [
        'rol_id' => $rolHarita['super_admin'],
        'kullanici_adi' => 'sahte_admin',
        'ad_soyad' => 'Sahte Admin',
        'sifre' => 'Admin1234!',
    ], $yonBCookie, ['X-CSRF-Token: ' . $yonBCsrf], true)['status'], 'Yönetici B super_admin rolünde kullanıcı oluşturamaz (403)');
    assert_same(403, http_istek($baseUrl, 'api/tanimlamalar.php?islem=kullanici_kaydet', 'POST', [
        'isletme_id' => $isletmeAId,
        'rol_id' => $rolHarita['sofor'],
        'kullanici_adi' => 'capraz_kul',
        'ad_soyad' => 'Çapraz Kullanıcı',
        'sifre' => 'Sofor1234!',
    ], $yonBCookie, ['X-CSRF-Token: ' . $yonBCsrf], true)['status'], 'Yönetici B İşletme A için kullanıcı oluşturamaz (403)');
    assert_same(403, http_istek($baseUrl, 'api/tanimlamalar.php?islem=kullanici_sifre_sifirla', 'POST', [
        'id' => $superAdminId,
        'yeni_sifre' => 'Hack1234!',
    ], $yonBCookie, ['X-CSRF-Token: ' . $yonBCsrf], true)['status'], 'Yönetici B Süper Yönetici şifresini sıfırlayamaz (403)');
    assert_same(403, http_istek($baseUrl, 'api/tanimlamalar.php?islem=rol_kaydet', 'POST', [
        'ad' => 'Sahte Süper Rol',
        'tum_isletmeler' => 1,
        'yetkiler' => ['ogrenci_gor'],
    ], $yonBCookie, ['X-CSRF-Token: ' . $yonBCsrf], true)['status'], 'Yönetici B tum_isletmeler=1 rolü oluşturamaz (403)');
    assert_same(403, http_istek($baseUrl, 'api/tanimlamalar.php?islem=rol_kaydet', 'POST', [
        'id' => $rolHarita['super_admin'],
        'ad' => 'Değişen Süper',
        'yetkiler' => ['ogrenci_gor'],
    ], $yonBCookie, ['X-CSRF-Token: ' . $yonBCsrf], true)['status'], 'Yönetici B super_admin sistem rolünü düzenleyemez (403)');

    // Yönetici B genel/İşletme A tanımını düzenleyemez
    $globalOdemeId = (int)$odemeYontemleri[0]['id'];
    assert_same(403, http_istek($baseUrl, 'api/tanimlamalar.php?islem=tanim_kaydet', 'POST', [
        'id' => $globalOdemeId,
        'tip' => 'odeme_yontemi',
        'ad' => 'Değiştirilmiş Nakit',
    ], $yonBCookie, ['X-CSRF-Token: ' . $yonBCsrf], true)['status'], 'Yönetici B genel (isletme_id=0) tanımı düzenleyemez (403)');

    // Yönetici B denetim kayıtlarında İşletme A'yı göremez
    $ybDenetim = http_istek($baseUrl, 'api/tanimlamalar.php?islem=denetim&limit=200', 'GET', null, $yonBCookie);
    assert_same(200, $ybDenetim['status'], 'Yönetici B kendi denetim kayıtlarını görebilir');
    $ybDenetimIslIds = array_unique(array_map(static fn($d) => (int)($d['isletme_id'] ?? 0), $ybDenetim['json']['veri']['liste'] ?? []));
    foreach ($ybDenetimIslIds as $di) {
        assert_same($isletmeBId, $di, 'Yönetici B denetim kaydı yalnızca İşletme B’ye aittir');
    }

    // =========================================================================
    // 4. ÖĞRENCİ OLUŞTURMA VE AYLIK BORÇ PLANI ÜRETİMİ
    // =========================================================================
    test_etiket('4. Öğrenci Kaydı (ogrenci_kaydet) ve 10 Aylık Otomatik Borç Üretimi');

    // İzole ve temiz finansal doğrulama için Yönetici B bağlamında İşletme B'ye yeni öğrenci (Öğrenci B2) veya
    // temiz İşletme C açarak tüm matematiksel rapor testlerini sıfırdan kesin kuruşlarla doğrulayalım.
    cli_oturum_ayarla($superAdminId, null);
    $pdo->prepare(
        "INSERT INTO isletmeler (ad, yetkili_ad, telefon, dekont_baslik, dekont_alt_not, dekont_onek, para_birimi, aktif, olusturma_tarihi, guncelleme_tarihi)
         VALUES (?, ?, ?, ?, ?, ?, '₺', 1, ?, ?)"
    )->execute(['Anadolu Servis (Test C)', 'Kemal Test', '0530 000 00 00', 'Anadolu Servis', 'Teşekkürler', 'AND', db_now(), db_now()]);
    $isletmeCId = (int)$pdo->lastInsertId();
    cli_oturum_ayarla($superAdminId, $isletmeCId);

    $ogrenciId = ogrenci_kaydet([
        'isletme_id' => $isletmeCId,
        'ad_soyad' => 'Elif Yılmaz',
        'telefon' => '0555 123 45 67',
        'aylik_ucret' => 2500,
        'donem_baslangic' => '2026-09-01',
        'donem_bitis' => '2027-06-30',
        'veli_ad_soyad' => 'Fatma Yılmaz',
        'veli_telefon' => '0532 987 65 43',
    ]);
    assert_true($ogrenciId > 0, 'Öğrenci kaydedildi (Elif Yılmaz)');

    $ogrenci = ogrenci_getir($ogrenciId);
    assert_true($ogrenci !== null, 'ogrenci_getir() öğrenci detayını döndürdü');
    assert_same(10, count($ogrenci['borclar']), '10 aylık borç satırı otomatik üretildi (2026-09 .. 2027-06)');
    assert_same('2026-09', $ogrenci['borclar'][0]['donem_ay'], 'İlk borç ayı 2026-09');
    assert_same('2027-06', $ogrenci['borclar'][9]['donem_ay'], 'Son borç ayı 2027-06');
    assert_kurus(25000.00, $ogrenci['toplam_tutar'], 'Toplam borç tutarı 25.000,00 TL');
    assert_kurus(25000.00, $ogrenci['toplam_borc'], 'Toplam net borç 25.000,00 TL');
    assert_kurus(25000.00, $ogrenci['kalan_borc'], 'Kalan borç 25.000,00 TL');

    $borclar = $ogrenci['borclar'];
    $ay1Id = (int)$borclar[0]['id']; // 2026-09
    $ay2Id = (int)$borclar[1]['id']; // 2026-10
    $ay3Id = (int)$borclar[2]['id']; // 2026-11
    $ay4Id = (int)$borclar[3]['id']; // 2026-12
    $ay5Id = (int)$borclar[4]['id']; // 2027-01
    $ay6Id = (int)$borclar[5]['id']; // 2027-02

    // =========================================================================
    // 5. TAHSİLAT ALMA (PARÇALI & TAM ÖDEME, MAKBUZ BENZERSİZLİĞİ)
    // =========================================================================
    test_etiket('5. Tahsilat Alma (tahsilat_kaydet) — Parçalı, Tam Ödeme ve Makbuz Benzersizliği');

    $nakitId = (int)$odemeYontemleri[0]['id'];
    $havaleId = (int)$odemeYontemleri[1]['id'];

    // Ay 1'e 1.000 TL parçalı ödeme
    $makbuz1 = tahsilat_kaydet([
        'ogrenci_id' => $ogrenciId,
        'odeme_tarihi' => db_today(),
        'odeme_yontemi_id' => $nakitId,
        'aciklama' => 'Eylül parçalı ödeme',
        'kalemler' => [
            ['borc_id' => $ay1Id, 'tutar' => 1000],
        ],
    ]);
    assert_true(!empty($makbuz1['id']) && !empty($makbuz1['makbuz_no']), 'Makbuz 1 oluşturuldu: ' . ($makbuz1['makbuz_no'] ?? ''));
    assert_kurus(1000.00, $makbuz1['toplam_tutar'], 'Makbuz 1 toplamı 1.000,00 TL');

    // Ay 2'ye 2.500 TL tam ödeme
    $makbuz2 = tahsilat_kaydet([
        'ogrenci_id' => $ogrenciId,
        'odeme_tarihi' => db_today(),
        'odeme_yontemi_id' => $havaleId,
        'aciklama' => 'Ekim tam ödeme',
        'kalemler' => [
            ['borc_id' => $ay2Id, 'tutar' => 2500],
        ],
    ]);
    assert_true($makbuz1['makbuz_no'] !== $makbuz2['makbuz_no'], 'Makbuz numaraları benzersiz (' . $makbuz1['makbuz_no'] . ' != ' . $makbuz2['makbuz_no'] . ')');

    $ogrenci = ogrenci_getir($ogrenciId);
    assert_same('kismi', $ogrenci['borclar'][0]['durum'], 'Ay 1 durumu: kismi');
    assert_kurus(1000.00, $ogrenci['borclar'][0]['odenen'], 'Ay 1 ödenen: 1.000,00 TL');
    assert_kurus(1500.00, $ogrenci['borclar'][0]['kalan_tutar'], 'Ay 1 kalan: 1.500,00 TL');

    assert_same('odendi', $ogrenci['borclar'][1]['durum'], 'Ay 2 durumu: odendi');
    assert_kurus(2500.00, $ogrenci['borclar'][1]['odenen'], 'Ay 2 ödenen: 2.500,00 TL');
    assert_kurus(0.00, $ogrenci['borclar'][1]['kalan_tutar'], 'Ay 2 kalan: 0,00 TL');

    assert_kurus(3500.00, $ogrenci['toplam_odenen'], 'Öğrenci toplam ödenen: 3.500,00 TL');
    assert_kurus(21500.00, $ogrenci['kalan_borc'], 'Öğrenci kalan borç: 21.500,00 TL');

    // =========================================================================
    // 6. İNDİRİM, PASİF AY VE HATALI/FAZLA ÖDEME REDDİ
    // =========================================================================
    test_etiket('6. İndirim, Pasif Ay (borc_guncelle) ve Fazla / Pasif Ödeme Reddi');

    // Ay 3'e 500 TL indirim
    $guncelAy3 = borc_guncelle($ay3Id, ['indirim' => 500, 'aciklama' => 'Kardeş indirimi']);
    assert_kurus(500.00, $guncelAy3['indirim'], 'Ay 3 indirimi 500,00 TL olarak güncellendi');
    assert_kurus(2000.00, $guncelAy3['net_tutar'], 'Ay 3 net borç 2.000,00 TL oldu');
    assert_same('bekliyor', $guncelAy3['durum'], 'Ay 3 durumu bekliyor');

    // Ay 4'ü pasife al
    $guncelAy4 = borc_guncelle($ay4Id, ['durum' => 'pasif', 'aciklama' => 'Ara tatil / servis yok']);
    assert_same('pasif', $guncelAy4['durum'], 'Ay 4 pasif duruma alındı');

    $ogrenci = ogrenci_getir($ogrenciId);
    assert_same(9, $ogrenci['toplam_ay_sayisi'], 'Pasif ay sonrası aktif dönem ay sayısı: 9');
    assert_kurus(22500.00, $ogrenci['toplam_tutar'], 'Pasif ay hariç toplam brüt tutar: 22.500,00 TL');
    assert_kurus(500.00, $ogrenci['toplam_indirim'], 'Toplam indirim: 500,00 TL');
    assert_kurus(22000.00, $ogrenci['toplam_borc'], 'Toplam net borç: 22.000,00 TL');
    assert_kurus(3500.00, $ogrenci['toplam_odenen'], 'Toplam ödenen: 3.500,00 TL');
    assert_kurus(18500.00, $ogrenci['kalan_borc'], 'Güncel kalan borç: 18.500,00 TL');

    // Fazla ödeme reddi (Ay 1 kalan 1500 iken 1500.01)
    assert_throws(static function () use ($ogrenciId, $ay1Id, $nakitId): void {
        tahsilat_kaydet([
            'ogrenci_id' => $ogrenciId,
            'odeme_tarihi' => db_today(),
            'odeme_yontemi_id' => $nakitId,
            'kalemler' => [['borc_id' => $ay1Id, 'tutar' => 1500.01]],
        ]);
    }, InvalidArgumentException::class, 'Kalan borçtan fazla ödeme (overpayment) reddedildi', 400);

    // Pasif aya ödeme reddi
    assert_throws(static function () use ($ogrenciId, $ay4Id, $nakitId): void {
        tahsilat_kaydet([
            'ogrenci_id' => $ogrenciId,
            'odeme_tarihi' => db_today(),
            'odeme_yontemi_id' => $nakitId,
            'kalemler' => [['borc_id' => $ay4Id, 'tutar' => 100]],
        ]);
    }, InvalidArgumentException::class, 'Pasif aya tahsilat girişi reddedildi', 400);

    // Ödemesi olan ayı pasife alma reddi
    assert_throws(static function () use ($ay2Id): void {
        borc_guncelle($ay2Id, ['durum' => 'pasif']);
    }, InvalidArgumentException::class, 'Ödeme yapılmış ayı pasife alma reddedildi', 400);

    // İndirim tutardan büyük olamaz
    assert_throws(static function () use ($ay3Id): void {
        borc_guncelle($ay3Id, ['indirim' => 3000]);
    }, InvalidArgumentException::class, 'Aylık tutardan büyük indirim reddedildi', 400);

    // =========================================================================
    // 7. MAKBUZ İPTALİ (tahsilat_iptal)
    // =========================================================================
    test_etiket('7. Makbuz İptali (tahsilat_iptal) ve Borç Durumunun Geri Dönmesi');

    $iptalEdilen = tahsilat_iptal((int)$makbuz1['id'], 'Yanlış tutar girildi');
    assert_same(1, $iptalEdilen['iptal'], 'Makbuz 1 iptal=1 olarak işaretlendi');
    assert_same('Yanlış tutar girildi', $iptalEdilen['iptal_nedeni'], 'İptal nedeni kaydedildi');

    $ogrenci = ogrenci_getir($ogrenciId);
    assert_kurus(0.00, $ogrenci['borclar'][0]['odenen'], 'Makbuz 1 iptali sonrası Ay 1 ödenen 0,00 TL’ye döndü');
    assert_same('bekliyor', $ogrenci['borclar'][0]['durum'], 'Makbuz 1 iptali sonrası Ay 1 durumu bekliyor oldu');
    assert_kurus(2500.00, $ogrenci['toplam_odenen'], 'Öğrenci toplam ödenen 2.500,00 TL oldu');
    assert_kurus(19500.00, $ogrenci['kalan_borc'], 'Öğrenci kalan borç 19.500,00 TL oldu');

    assert_throws(static function () use ($makbuz1): void {
        tahsilat_iptal((int)$makbuz1['id'], 'Tekrar iptal');
    }, RuntimeException::class, 'Zaten iptal edilmiş makbuzun tekrar iptali reddedildi', 400);

    // =========================================================================
    // 8. DÖNEM DÜZENLEME SENKRONİZASYONU VE ÇOKLU AY TEK MAKBUZ TAHSİLATI
    // =========================================================================
    test_etiket('8. Dönem Düzenleme Senkronizasyonu ve Çoklu Ay Tek Makbuz Ödemesi');

    // Dönemi 2026-11-01 .. 2027-04-30 aralığına daralt:
    // - 2026-10 (ödenmiş) -> KORUNMALI
    // - 2026-09 (iptal makbuz kalemi var, ödenen=0) -> PASİF yapılmalı (FK hatası olmadan)
    // - 2027-05, 2027-06 (ödenmemiş ve kalemsiz) -> SİLİNMELİ
    ogrenci_kaydet([
        'donem_baslangic' => '2026-11-01',
        'donem_bitis' => '2027-04-30',
    ], $ogrenciId);

    $ogrenci = ogrenci_getir($ogrenciId);
    $borcByYm = [];
    foreach ($ogrenci['borclar'] as $b) {
        $borcByYm[$b['donem_ay']] = $b;
    }

    assert_true(isset($borcByYm['2026-10']), 'Dönem daraltmada ödenmiş 2026-10 ayı korundu');
    assert_same('odendi', $borcByYm['2026-10']['durum'], 'Korunan 2026-10 ayı odendi durumunda');
    assert_kurus(2500.00, $borcByYm['2026-10']['odenen'], 'Korunan 2026-10 ödeneni 2.500,00 TL');

    assert_true(isset($borcByYm['2026-09']) && $borcByYm['2026-09']['durum'] === 'pasif', 'İptal geçmişi olan dönem dışı 2026-09 pasife alındı');
    assert_true(!isset($borcByYm['2027-05']), 'Ödemesiz dönem dışı 2027-05 silindi');
    assert_true(!isset($borcByYm['2027-06']), 'Ödemesiz dönem dışı 2027-06 silindi');
    assert_same('bekliyor', $borcByYm['2026-11']['durum'], '2026-11 ayı dönem içinde ve bekliyor');
    assert_kurus(500.00, $borcByYm['2026-11']['indirim'], '2026-11 indirimi (500,00 TL) korundu');
    assert_same('pasif', $borcByYm['2026-12']['durum'], '2026-12 pasif durumu korundu');

    // Çoklu ay tek makbuz tahsilatı: 2027-01 (1.000 TL parçalı) + 2027-02 (2.500 TL tam) = 3.500 TL
    $cokluMakbuz = tahsilat_kaydet([
        'ogrenci_id' => $ogrenciId,
        'odeme_tarihi' => db_today(),
        'odeme_yontemi_id' => $nakitId,
        'aciklama' => 'Ocak parçalı + Şubat tam',
        'kalemler' => [
            ['borc_id' => $ay5Id, 'tutar' => 1000],
            ['borc_id' => $ay6Id, 'tutar' => 2500],
        ],
    ]);
    assert_kurus(3500.00, $cokluMakbuz['toplam_tutar'], 'Çoklu ay tek makbuz toplamı: 3.500,00 TL');
    assert_same(2, count($cokluMakbuz['kalemler']), 'Makbuzda 2 tahsilat kalemi var');

    // Güncel aktif dönem ayları: 2026-10 (2500, ödenen 2500), 2026-11 (2500-500=2000, ödenen 0),
    // 2026-12 (pasif), 2027-01 (2500, ödenen 1000), 2027-02 (2500, ödenen 2500), 2027-03 (2500, ödenen 0), 2027-04 (2500, ödenen 0)
    // Toplam aktif ay = 6 | Brüt = 15.000 | İndirim = 500 | Net = 14.500 | Ödenen = 6.000 | Kalan = 8.500
    $ogrenci = ogrenci_getir($ogrenciId);
    assert_same(6, $ogrenci['toplam_ay_sayisi'], 'Aktif ay sayısı: 6');
    assert_kurus(15000.00, $ogrenci['toplam_tutar'], 'Toplam brüt tutar: 15.000,00 TL');
    assert_kurus(500.00, $ogrenci['toplam_indirim'], 'Toplam indirim: 500,00 TL');
    assert_kurus(14500.00, $ogrenci['toplam_borc'], 'Toplam net borç: 14.500,00 TL');
    assert_kurus(6000.00, $ogrenci['toplam_odenen'], 'Toplam ödenen: 6.000,00 TL');
    assert_kurus(8500.00, $ogrenci['kalan_borc'], 'Kalan borç: 8.500,00 TL');

    // =========================================================================
    // 9. RAPORLAR VE ÖZET HESAPLAMALARI (KURUŞ HASSASİYETİ)
    // =========================================================================
    test_etiket('9. Raporlar ve Özet (ozet_verileri, alacak_raporu, ogrenci_alacak_raporu)');

    $referansAy = '2027-02';
    // 2027-02 (bu ay) beklenen: 2.500, ödenen: 2.500, kalan: 0
    $ozet = ozet_verileri($isletmeCId, $referansAy);
    assert_same(1, $ozet['toplam_ogrenci_sayisi'], 'Özet öğrenci sayısı: 1');
    assert_same(1, $ozet['borclu_ogrenci_sayisi'], 'Borçlu öğrenci sayısı: 1');
    assert_kurus(15000.00, $ozet['toplam_tutar'], 'Özet toplam brüt: 15.000,00 TL');
    assert_kurus(500.00, $ozet['toplam_indirim'], 'Özet toplam indirim: 500,00 TL');
    assert_kurus(14500.00, $ozet['toplam_beklenen'], 'Özet toplam beklenen net: 14.500,00 TL');
    assert_kurus(6000.00, $ozet['toplam_odenen'], 'Özet toplam ödenen: 6.000,00 TL');
    assert_kurus(6000.00, $ozet['toplam_tahsilat'], 'Özet toplam kasa tahsilatı (iptaller hariç): 6.000,00 TL');
    assert_same(2, $ozet['toplam_makbuz_sayisi'], 'Aktif makbuz sayısı: 2 (iptal edilen 1 makbuz hariç)');
    assert_kurus(8500.00, $ozet['toplam_kalan'], 'Özet toplam kalan: 8.500,00 TL');
    assert_kurus(
        array_sum(array_column(ogrenci_listele(['isletme_id' => $isletmeCId]), 'geciken_borc')),
        $ozet['toplam_geciken'],
        'Geciken alacak seçilen aya göre değil bugüne göre: öğrenci listesiyle aynı'
    );
    assert_kurus($ozet['toplam_geciken'], ozet_verileri($isletmeCId, '2027-06')['toplam_geciken'], 'İleri ay seçmek geciken alacağı değiştirmedi');
    assert_kurus(2500.00, $ozet['bu_ay']['beklenen'], 'Seçili ay (2027-02) beklenen: 2.500,00 TL');
    assert_kurus(2500.00, $ozet['bu_ay']['odenen'], 'Seçili ay (2027-02) ödenen: 2.500,00 TL');
    assert_kurus(0.00, $ozet['bu_ay']['kalan'], 'Seçili ay (2027-02) kalan: 0,00 TL');

    $grafikBeklenenK = array_sum(array_map(static fn($g) => kurus_yap($g['beklenen']), $ozet['aylik_grafik']));
    $grafikKalanK = array_sum(array_map(static fn($g) => kurus_yap($g['kalan']), $ozet['aylik_grafik']));
    assert_same(kurus_yap(14500.00), $grafikBeklenenK, 'Aylık grafik beklenen toplamı kuruşu kuruşuna eşit');
    assert_same(kurus_yap(8500.00), $grafikKalanK, 'Aylık grafik kalan toplamı kuruşu kuruşuna eşit');

    $alacakRapor = alacak_raporu(['isletme_id' => $isletmeCId]);
    assert_same(1, $alacakRapor['toplamlar']['ogrenci_sayisi'], 'Alacak raporu öğrenci sayısı: 1');
    assert_kurus(14500.00, $alacakRapor['toplamlar']['toplam_borc'], 'Alacak raporu toplam borç: 14.500,00 TL');
    assert_kurus(500.00, $alacakRapor['toplamlar']['toplam_indirim'], 'Alacak raporu toplam indirim: 500,00 TL');
    assert_kurus(6000.00, $alacakRapor['toplamlar']['toplam_odenen'], 'Alacak raporu toplam ödenen: 6.000,00 TL');
    assert_kurus(8500.00, $alacakRapor['toplamlar']['kalan_borc'], 'Alacak raporu kalan borç: 8.500,00 TL');

    $alacakTekAy = alacak_raporu(['isletme_id' => $isletmeCId, 'ay' => '2026-11']);
    assert_kurus(2000.00, $alacakTekAy['toplamlar']['kalan_borc'], 'Alacak raporu 2026-11 ay filtresi kalan borç: 2.000,00 TL');

    $ogrRapor = ogrenci_alacak_raporu($ogrenciId);
    assert_true($ogrRapor !== null, 'ogrenci_alacak_raporu() başarıyla üretildi');
    assert_kurus(8500.00, $ogrRapor['ozet']['kalan_borc'], 'Öğrenci alacak raporu kalan borç: 8.500,00 TL');
    assert_true(str_contains($ogrRapor['whatsapp_mesaj'], 'Elif Yılmaz'), 'WhatsApp rapor mesajı öğrenci adını içeriyor');
    assert_true(str_contains($ogrRapor['hatirlatma_mesaj'], '8.500,00'), 'WhatsApp hatırlatma mesajı kalan tutarı içeriyor');

    // =========================================================================
    // 10. SÜPER YÖNETİCİ DİNAMİK TANIMLARI VE DENETİM GÜNLÜĞÜ
    // =========================================================================
    test_etiket('10. Dinamik Tanımlar (tanim_kaydet, rol_kaydet, ayar_kaydet) ve Denetim Günlüğü');

    cli_oturum_ayarla($superAdminId, null);

    $okulId = tanim_kaydet([
        'isletme_id' => $isletmeCId,
        'tip' => 'okul',
        'ad' => 'Atatürk İlkokulu',
        'deger' => ['adres' => 'Merkez Mah.', 'telefon' => '0212 555 00 00'],
        'sira' => 1,
    ]);
    $guzergahId = tanim_kaydet([
        'isletme_id' => $isletmeCId,
        'tip' => 'guzergah',
        'ad' => 'Batı Hattı',
        'deger' => ['ucret' => 2750, 'aciklama' => 'Sabah/Akşam'],
    ]);
    $aracId = tanim_kaydet([
        'isletme_id' => $isletmeCId,
        'tip' => 'arac_plaka',
        'ad' => '34 ABC 123',
        'deger' => ['kapasite' => 16, 'sofor' => 'Ali Usta'],
    ]);
    $yeniOdemeId = tanim_kaydet([
        'isletme_id' => 0,
        'tip' => 'odeme_yontemi',
        'ad' => 'Fast / Karekod',
    ]);
    $donemId = tanim_kaydet([
        'isletme_id' => 0,
        'tip' => 'donem_sablonu',
        'ad' => '2027-2028 Eğitim Dönemi',
        'deger' => ['baslangic' => '2027-09-01', 'bitis' => '2028-06-30'],
    ]);

    $okulDetay = tanim_getir($okulId);
    assert_same('Atatürk İlkokulu', $okulDetay['ad'] ?? '', 'Okul tanımı kaydedildi');
    assert_same('Merkez Mah.', $okulDetay['deger']['adres'] ?? '', 'Okul JSON detayı çözümlendi');
    assert_true($guzergahId > 0 && $aracId > 0 && $yeniOdemeId > 0 && $donemId > 0, 'Tüm dinamik tanım tipleri kaydedildi');

    // Kullanılan tanım silinememeli (409), kullanılmayan silinebilmeli
    ogrenci_kaydet(['okul_id' => $okulId], $ogrenciId);
    assert_throws(static function () use ($okulId): void {
        tanim_sil($okulId);
    }, RuntimeException::class, 'Öğrencide kullanılan okul tanımı silinemez', 409);

    $silinecekTanimId = tanim_kaydet(['isletme_id' => $isletmeCId, 'tip' => 'okul', 'ad' => 'Silinecek Okul']);
    tanim_sil($silinecekTanimId);
    assert_same(null, tanim_getir($silinecekTanimId), 'Kullanılmayan tanım başarıyla silindi');

    // Dinamik rol ekleme, güncelleme, silme ve sistem rolü koruma
    $ozelRolId = rol_kaydet([
        'ad' => 'Gözlemci',
        'aciklama' => 'Salt okunur rapor gözlemcisi',
        'yetkiler' => ['ogrenci_gor', 'ozet_gor', 'rapor_gor'],
        'sira' => 10,
    ]);
    $ozelRol = rol_getir($ozelRolId);
    assert_same('gozlemci', $ozelRol['kod'] ?? '', 'Özel rol slug kodu otomatik üretildi');
    assert_same(['ogrenci_gor', 'ozet_gor', 'rapor_gor'], $ozelRol['yetkiler'] ?? [], 'Özel rol yetkileri kaydedildi');

    rol_kaydet([
        'ad' => 'Gözlemci Güncel',
        'yetkiler' => ['ogrenci_gor', 'ozet_gor', 'rapor_gor', 'denetim_gor'],
    ], $ozelRolId);
    assert_true(in_array('denetim_gor', rol_getir($ozelRolId)['yetkiler'], true), 'Özel rol yetkileri güncellendi');

    rol_sil($ozelRolId);
    assert_same(null, rol_getir($ozelRolId), 'Özel rol silindi');

    assert_throws(static function () use ($rolHarita): void {
        rol_sil($rolHarita['super_admin']);
    }, RuntimeException::class, 'Sistem rolü (super_admin) silinemez', 400);

    // Sistem ve işletme ayarları hiyerarşisi
    ayar_kaydet('uygulama_adi', 'Servis Takip Pro', 0, 'Başlık');
    ayar_kaydet('uygulama_adi', 'Anadolu Özel Başlık', $isletmeCId, 'İşletme C Başlık');
    assert_same('Servis Takip Pro', ayar_getir('uygulama_adi', '', 0), 'Genel sistem ayarı güncellendi');
    assert_same('Anadolu Özel Başlık', ayar_getir('uygulama_adi', '', $isletmeCId), 'İşletme bazlı ayar genel ayarı geçersiz kılar');

    // Denetim günlüğü ve hassas alan maskeleme
    denetim_yaz('test_maskeleme', 'kullanicilar', $superAdminId, [
        'sifre' => 'CokGizli123!',
        'csrf_token' => 'secret-token',
        'normal' => 'gorunur_deger',
    ], $isletmeCId);

    $denetimler = denetim_listele(['limit' => 200]);
    $islemler = array_column($denetimler, 'islem');
    foreach ([
        'ilk_kurulum', 'giris', 'giris_basarisiz', 'giris_engellendi',
        'isletme_ekle', 'kullanici_ekle', 'ogrenci_ekle', 'ogrenci_guncelle',
        'tahsilat_ekle', 'tahsilat_iptal', 'borc_duzenle',
        'tanim_ekle', 'tanim_sil', 'rol_ekle', 'rol_guncelle', 'rol_sil', 'ayar_kaydet',
    ] as $beklenenIslem) {
        assert_true(in_array($beklenenIslem, $islemler, true), "Denetim günlüğünde kayıtlı işlem: {$beklenenIslem}");
    }

    $maskeliKayit = denetim_listele(['islem' => 'test_maskeleme', 'limit' => 1])[0] ?? null;
    assert_true($maskeliKayit !== null, 'Maskeleme denetim kaydı bulundu');
    assert_same('[GİZLİ]', $maskeliKayit['detay']['sifre'] ?? '', 'Denetim günlüğü sifre alanını [GİZLİ] olarak maskeledi');
    assert_same('[GİZLİ]', $maskeliKayit['detay']['csrf_token'] ?? '', 'Denetim günlüğü csrf_token alanını [GİZLİ] olarak maskeledi');
    assert_same('gorunur_deger', $maskeliKayit['detay']['normal'] ?? '', 'Denetim günlüğü normal alanları korudu');


    // =========================================================================
    // 11. TUTAR GİRİŞİ, MAKBUZ SAYACI, ORTAK ROLLER VE OTURUM GEÇERSİZLEŞTİRME
    // =========================================================================
    test_etiket('11. Tutar Girişi, Makbuz Sayacı, Ortak Roller ve Oturum Geçersizleştirme');

    foreach ([
        ['2500', 2500.0], ['2.500', 2500.0], ['2500,5', 2500.5], ['2500.50', 2500.5],
        ['2.500,50', 2500.5], ['2,500.50', 2500.5], ['1.250.000', 1250000.0], ['₺ 2.500 TL', 2500.0],
        ['0', 0.0], ['0,50', 0.5], [1500, 1500.0], ['', null], ['abc', null], ['12abc', null],
        ['1.2.3', null], ['2.5000', null], ['0.500', null], ['1e5', null], [null, null], [[], null],
    ] as [$girdi, $beklenen]) {
        assert_same($beklenen, tutar_coz($girdi), 'tutar_coz(' . json_encode($girdi, JSON_UNESCAPED_UNICODE) . ')');
    }

    cli_oturum_ayarla($superAdminId);
    $t11 = [
        'isletme_id' => $isletmeCId, 'ad_soyad' => 'Tutar Testi',
        'donem_baslangic' => '2026-09-01', 'donem_bitis' => '2026-10-31',
    ];
    foreach (['', 'abc', null, '-5', '99999999999'] as $hatali) {
        assert_throws(static function () use ($t11, $hatali): void {
            ogrenci_kaydet($t11 + ['aylik_ucret' => $hatali]);
        }, InvalidArgumentException::class, 'Hatalı aylık ücret reddedildi: ' . json_encode($hatali), 400);
    }
    assert_throws(static function () use ($t11): void {
        ogrenci_kaydet($t11);
    }, InvalidArgumentException::class, 'Ücret hiç gönderilmezse yeni kayıt reddedildi', 400);

    $t11Id = ogrenci_kaydet($t11 + ['aylik_ucret' => '2.500']);
    $t11Ogr = ogrenci_getir($t11Id);
    assert_kurus(5000, $t11Ogr['kalan_borc'], '"2.500" ücret 2 ay için 5.000,00 TL borç üretti');

    $t11Borc = (int)$t11Ogr['borclar'][0]['id'];
    $t11Ode = static fn(mixed $tutar): array => tahsilat_kaydet([
        'odeme_yontemi_ad' => 'Nakit',
        'ogrenci_id' => $t11Id, 'odeme_tarihi' => db_today(),
        'kalemler' => [['borc_id' => $t11Borc, 'tutar' => $tutar]],
    ]);
    assert_throws(static function () use ($t11Ode): void {
        $t11Ode('abc');
    }, InvalidArgumentException::class, 'Anlaşılmayan tahsilat tutarı reddedildi', 400);
    $m1 = $t11Ode('1.000');
    assert_kurus(1000, $m1['toplam_tutar'], '"1.000" tahsilat 1.000,00 TL kaydedildi');
    $sira = static fn(string $no): int => (int)substr($no, strrpos($no, '-') + 1);
    $m2 = $t11Ode(10);
    assert_same($sira($m1['makbuz_no']) + 1, $sira($m2['makbuz_no']), 'Makbuz numarası sırayla arttı');

    // Sayaç yokken mevcut en büyük numaradan devam eder; 9999 sonrasında da çalışır
    $seri = substr($m2['makbuz_no'], 0, (int)strrpos($m2['makbuz_no'], '-'));
    $pdo->prepare('UPDATE tahsilatlar SET makbuz_no = ? WHERE id = ?')->execute([$seri . '-10000', $m2['id']]);
    $pdo->exec('DELETE FROM makbuz_sayaclari');
    $m3 = $t11Ode(10);
    assert_same($seri . '-10001', $m3['makbuz_no'], 'Sayaç mevcut en büyük makbuzdan devam etti (10000 -> 10001)');

    foreach ([$m1, $m2, $m3] as $m) {
        tahsilat_iptal((int)$m['id'], 'test');
    }
    assert_kurus(5000, ogrenci_getir($t11Id)['kalan_borc'], 'Tüm makbuzlar iptal edilince borç tam geri döndü');

    // İşletme yöneticisi ortak rolleri değiştiremez
    foreach (['sofor', 'muhasebe'] as $kod) {
        assert_same(403, http_istek($baseUrl, 'api/tanimlamalar.php?islem=rol_kaydet', 'POST', [
            'id' => $rolHarita[$kod], 'ad' => 'Ele Geçirildi', 'aktif' => 0, 'yetkiler' => [],
        ], $yonBCookie, ['X-CSRF-Token: ' . $yonBCsrf], true)['status'], "İşletme yöneticisi ortak '{$kod}' rolünü değiştiremez (403)");
    }
    assert_same(403, http_istek($baseUrl, 'api/tanimlamalar.php?islem=rol_kaydet', 'POST', [
        'ad' => 'Yeni Ortak Rol', 'yetkiler' => [],
    ], $yonBCookie, ['X-CSRF-Token: ' . $yonBCsrf], true)['status'], 'İşletme yöneticisi yeni ortak rol ekleyemez (403)');

    // Şifre değişince hesabın açık oturumları kapanır
    assert_same(200, http_istek($baseUrl, 'api/ogrenciler.php?islem=liste', 'GET', null, $yonBCookie)['status'], 'Şifre değişmeden önce oturum açık');
    $pdo->prepare('UPDATE kullanicilar SET sifre_hash = ? WHERE id = ?')
        ->execute([password_hash('YeniSifre123', PASSWORD_DEFAULT), $yonBId]);
    assert_same(401, http_istek($baseUrl, 'api/ogrenciler.php?islem=liste', 'GET', null, $yonBCookie)['status'], 'Şifre değişince eski oturum kapandı (401)');
    cli_oturum_ayarla($yonBId);
    assert_same(true, sifre_degistir($yonBId, 'YeniSifre123', 'DahaYeni123')['ok'], 'Kullanıcı kendi şifresini değiştirdi');
    assert_same($yonBId, aktif_kullanici(true)['id'] ?? null, 'Şifresini değiştiren kişinin kendi oturumu açık kaldı');
    assert_true(!array_key_exists('sifre_hash', aktif_kullanici()), 'Şifre hash bilgisi kullanıcı verisinde taşınmıyor');


    // =========================================================================
    // 12. VERİ KONTROLÜ (SALT OKUNUR)
    // =========================================================================
    test_etiket('12. Veri Kontrolü (veri_kontrol.php) — yalnızca listeler');
    require_once $kokDizin . '/includes/veri_kontrol_servis.php';
    cli_oturum_ayarla($superAdminId);

    $vk = static function (): array {
        $harita = [];
        foreach (veri_kontrol_calistir() as $k) {
            $harita[$k['kod']] = $k['satirlar'];
        }
        return $harita;
    };
    $vkVar = static function (array $satirlar, string ...$aranan): bool {
        foreach ($satirlar as $s) {
            $metin = implode(' | ', $s);
            if (array_filter($aranan, static fn(string $a): bool => !str_contains($metin, $a)) === []) {
                return true;
            }
        }
        return false;
    };
    $temiz = $vk();
    assert_same([], $temiz['bakiye'], 'Sağlam veride bozuk bakiye bulunmadı');
    assert_same([], $temiz['makbuz_toplam'], 'Sağlam veride hatalı makbuz toplamı bulunmadı');
    assert_same([], $temiz['borc_durum'], 'Sağlam veride tutarsız ay bulunmadı');

    $vkOgr = static fn(string $ad, mixed $ucret, string $bas = '2026-09-01', string $bit = '2027-06-30'): int => ogrenci_kaydet([
        'isletme_id' => $isletmeCId, 'ad_soyad' => $ad, 'aylik_ucret' => $ucret, 'donem_baslangic' => $bas, 'donem_bitis' => $bit,
    ]);
    $bozuk = $vkOgr('VK Bozuk', 2500);
    $borcId = (int)ogrenci_getir($bozuk)['borclar'][0]['id'];
    $vkM = tahsilat_kaydet(['ogrenci_id' => $bozuk, 'odeme_tarihi' => db_today(), 'odeme_yontemi_ad' => 'Nakit', 'kalemler' => [['borc_id' => $borcId, 'tutar' => 1.5]]]);
    $pdo->prepare('UPDATE tahsilatlar SET odeme_tarihi = ?, odeme_yontemi_ad = \'\' WHERE id = ?')->execute(['2099-01-01', $vkM['id']]); // ileri tarihli, yöntemsiz eski kayıt
    $vkM2 = tahsilat_kaydet(['ogrenci_id' => $bozuk, 'odeme_tarihi' => db_today(), 'odeme_yontemi_ad' => 'Nakit', 'kalemler' => [['borc_id' => $borcId, 'tutar' => 1.5]]]);
    $pdo->exec("UPDATE ogrenci_aylik_borclar SET odenen = 100 WHERE id = {$borcId}");
    $pdo->exec("UPDATE tahsilatlar SET toplam_tutar = 7 WHERE id = {$vkM2['id']}");
    $vkOgr('VK Ucuz', 2.5);
    $vkOgr('VK Pahali', 250050);

    $pasif = $vkOgr('VK Pasif', 1000, '2020-01-01', '2020-02-29');
    ogrenci_durum_degistir($pasif, false);

    $zam = $vkOgr('VK Zam', 2000, '2020-01-01', '2020-03-31');
    borc_guncelle((int)ogrenci_getir($zam)['borclar'][1]['id'], ['tutar' => 1500]);
    $pdo->exec("UPDATE ogrenci_aylik_borclar SET olusturma_tarihi = '2020-01-01 00:00:00' WHERE ogrenci_id = {$zam}");
    // 1. aşama öncesi davranışı taklit et: ücret değişikliği tüm ayları ezmiş, günlükte başlangıç ayı yok
    $pdo->exec("UPDATE ogrenci_aylik_borclar SET tutar = 3000, ozel_tutar = 0 WHERE ogrenci_id = {$zam}");
    $pdo->exec("UPDATE ogrenciler SET aylik_ucret = 3000 WHERE id = {$zam}");
    denetim_yaz('ogrenci_guncelle', 'ogrenciler', $zam, ['ad_soyad' => 'VK Zam', 'aylik_ucret' => 3000]);

    $uzat = $vkOgr('VK Uzat', 1000, '2026-09-01', '2026-10-31');
    ogrenci_kaydet(['donem_bitis' => '2026-11-30'], $uzat);
    $pdo->exec("UPDATE ogrenci_aylik_borclar SET durum = 'pasif' WHERE ogrenci_id = {$uzat} AND donem_ay = '2026-11'");
    borc_guncelle((int)ogrenci_getir($uzat)['borclar'][0]['id'], ['durum' => 'pasif']);

    cli_oturum_ayarla($yonBId);
    denetim_yaz('rol_guncelle', 'roller', (int)$rolHarita['sofor'], ['kod' => 'sofor', 'ad' => 'Şoför']);
    cli_oturum_ayarla($superAdminId);

    $ozetCek = static fn(): string => md5(json_encode(array_map(
        static fn(string $t): array => $pdo->query("SELECT * FROM {$t}")->fetchAll(),
        ['ogrenciler', 'ogrenci_aylik_borclar', 'tahsilatlar', 'tahsilat_kalemleri', 'roller', 'denetim_kayitlari']
    )));
    $once = $ozetCek();
    $b = $vk();
    assert_same($once, $ozetCek(), 'Kontrol hiçbir kaydı değiştirmedi');
    assert_same(1, count($b['bakiye']), 'Yalnızca bozulan bakiye listelendi');
    assert_true($vkVar($b['bakiye'], 'VK Bozuk', '100,00', '3,00', '97,00'), 'Bozuk bakiye doğru tutarlarla listelendi');
    assert_same(1, count($b['makbuz_toplam']), 'Toplamı tutmayan makbuz bulundu');
    assert_true($vkVar($b['ucret'], 'VK Ucuz', '2.500,00'), 'Çok düşük ücret bulundu (2,50 -> 2.500)');
    assert_true($vkVar($b['ucret'], 'VK Pahali', '2.500,50'), 'Çok yüksek ücret bulundu (250.050 -> 2.500,50)');
    assert_true($vkVar($b['kucuk_tahsilat'], 'VK Bozuk', '1,50', '1.500,00'), 'Çok küçük tahsilat bulundu');
    assert_true($vkVar($b['tahsilat_bilgi'], 'VK Bozuk', 'ileride', 'boş'), 'İleri tarihli ve yöntemsiz tahsilat bulundu');
    assert_true($vkVar($b['pasif_ogrenci'], 'VK Pasif', '2.000,00'), 'Borcu süren pasif öğrenci bulundu');
    assert_true($vkVar($b['ucret_degisikligi'], 'VK Zam', 'Ocak 2020, Mart 2020', 'Şubat 2020 (1.500,00 idi)'), 'Geçmişe işleyen ücret değişikliği ve silinen özel tutar bulundu');
    assert_true($vkVar($b['aktif_pasif_ay'], 'VK Uzat | Kasım 2026 |'), 'Aktif öğrencide borçlanmamış ay bulundu, elle pasif yapılan ay listelenmedi');
    assert_true($vkVar($b['roller'], 'Şoför', 'yonetici_b'), 'Yetkisiz rol değişikliği bulundu');
    $pdo->exec("UPDATE tahsilatlar SET toplam_tutar = 1.5 WHERE id = {$vkM2['id']}");
    assert_true($vkVar($vk()['cift_tahsilat'], $vkM['makbuz_no'], $vkM2['makbuz_no']), 'Çift tahsilat bulundu');

    $sayfa = http_istek($baseUrl, 'veri_kontrol.php', 'GET', null, $superCookie);
    assert_true($sayfa['status'] === 200 && str_contains($sayfa['body'], 'VK Bozuk'), 'Süper Yönetici veri kontrol sayfasını açtı');
    $vkCookie = $tmpDizin . '/cookie_vk.txt';
    http_giris_yap($baseUrl, $vkCookie, 'yonetici_b', 'DahaYeni123');
    $yasak = http_istek($baseUrl, 'veri_kontrol.php', 'GET', null, $vkCookie);
    assert_true($yasak['status'] === 403 && !str_contains($yasak['body'], 'VK Bozuk'), 'İşletme yöneticisi veri kontrol sayfasını açamaz (403)');


    // =========================================================================
    // 13. BORÇ KURALLARI: PASİFE ALMA VE ÜCRET DEĞİŞİKLİĞİ
    // =========================================================================
    test_etiket('13. Borç Kuralları — Pasife Alma ve Ücret Değişikliği');
    cli_oturum_ayarla($superAdminId);

    // Testler hangi ay çalışırsa çalışsın geçerli: dönem = 2 ay önce .. 3 ay sonra (6 ay)
    $ayFark = static fn(int $n): string => (new DateTimeImmutable('first day of this month'))->modify("{$n} month")->format('Y-m');
    $bkOgr = static fn(string $ad, mixed $ucret = 1000): int => ogrenci_kaydet([
        'isletme_id' => $isletmeCId, 'ad_soyad' => $ad, 'aylik_ucret' => $ucret,
        'donem_baslangic' => $ayFark(-2) . '-01', 'donem_bitis' => $ayFark(3) . '-28',
    ]);
    $bkAy = static function (int $id, int $fark) use ($ayFark): array {
        foreach (ogrenci_getir($id)['borclar'] as $b) {
            if ($b['donem_ay'] === $ayFark($fark)) {
                return $b;
            }
        }
        return [];
    };
    $bkTutarlar = static fn(int $id): array => array_map(static fn(array $b): float => (float)$b['tutar'], ogrenci_getir($id)['borclar']);

    // Pasife alma
    $bk1 = $bkOgr('BK Pasif');
    borc_guncelle((int)$bkAy($bk1, 1)['id'], ['durum' => 'pasif']);
    tahsilat_kaydet(['ogrenci_id' => $bk1, 'odeme_tarihi' => db_today(), 'odeme_yontemi_ad' => 'Nakit', 'kalemler' => [['borc_id' => (int)$bkAy($bk1, 2)['id'], 'tutar' => 400]]]);
    $d = ogrenci_durum_degistir($bk1, false, $bkSenkron);
    assert_same([$ayFark(3)], $bkSenkron['kapatilan_aylar'], 'Pasife almada yalnızca ödemesiz gelecek ay kapandı');
    assert_kurus(3600, $d['kalan_borc'], 'Geçmiş ve bu ayın borcu ile ödeme alınmış ayın kalanı korundu (3.000 + 600)');
    $d = ogrenci_durum_degistir($bk1, true, $bkSenkron);
    assert_same([$ayFark(3)], $bkSenkron['acilan_aylar'], 'Yeniden aktif olunca sistemin kapattığı ay açıldı');
    assert_same('pasif', $bkAy($bk1, 1)['durum'], 'Elle pasif yapılan ay kapalı kaldı');
    assert_kurus(4600, $d['kalan_borc'], 'Yeniden aktif öğrencinin borcu eski hâline döndü');

    // Formdan pasife alma + pasifken dönem uzatma + aktif yapma
    $bk2 = $bkOgr('BK Form');
    ogrenci_kaydet(['aktif' => 0], $bk2, $bkSenkron);
    assert_same(3, count($bkSenkron['kapatilan_aylar']), 'Formdan pasife almada da 3 gelecek ay kapandı');
    ogrenci_kaydet(['donem_bitis' => $ayFark(5) . '-28', 'aylik_ucret' => 1200, 'ucret_gecerli_ay' => $ayFark(1)], $bk2);
    assert_kurus(3000, ogrenci_getir($bk2)['kalan_borc'], 'Pasifken uzatılan dönem borç eklemedi');
    $d = ogrenci_kaydet(['aktif' => 1], $bk2, $bkSenkron);
    $d = ogrenci_getir($bk2);
    assert_same(8, $d['toplam_ay_sayisi'], 'Aktif olunca uzatılan aylar dahil 8 ay borçlandı');
    assert_kurus(3 * 1000 + 5 * 1200, $d['kalan_borc'], 'Pasifken değişen ücret açılan aylara yansıdı');

    // Ücret değişikliği
    $bk3 = $bkOgr('BK Ücret');
    borc_guncelle((int)$bkAy($bk3, 2)['id'], ['tutar' => 700]);
    tahsilat_kaydet(['ogrenci_id' => $bk3, 'odeme_tarihi' => db_today(), 'odeme_yontemi_ad' => 'Nakit', 'kalemler' => [['borc_id' => (int)$bkAy($bk3, 1)['id'], 'tutar' => 10]]]);
    ogrenci_kaydet(['aylik_ucret' => 1500], $bk3);
    assert_same([1000.0, 1000.0, 1500.0, 1000.0, 700.0, 1500.0], $bkTutarlar($bk3), 'Varsayılan: yeni ücret bu aydan başladı; geçmiş, ödemeli ve özel aylar korundu');
    ogrenci_kaydet(['aylik_ucret' => 1800, 'ucret_gecerli_ay' => $ayFark(-1)], $bk3);
    assert_same([1000.0, 1800.0, 1800.0, 1000.0, 700.0, 1800.0], $bkTutarlar($bk3), 'Seçilen geçmiş aydan itibaren uygulandı');
    ogrenci_kaydet(['ad_soyad' => 'BK Ücret 2', 'ucret_gecerli_ay' => $ayFark(-2)], $bk3);
    assert_same([1000.0, 1800.0, 1800.0, 1000.0, 700.0, 1800.0], $bkTutarlar($bk3), 'Ücret değişmeyince hiçbir ay değişmedi');
    borc_guncelle((int)$bkAy($bk3, 2)['id'], ['tutar' => 1800]);
    ogrenci_kaydet(['aylik_ucret' => 2000, 'ucret_gecerli_ay' => $ayFark(2)], $bk3);
    assert_same([1000.0, 1800.0, 1800.0, 1000.0, 2000.0, 2000.0], $bkTutarlar($bk3), 'Öğrenci ücretine geri çekilen ay artık özel sayılmadı');
    assert_throws(static function () use ($bk3): void {
        ogrenci_kaydet(['aylik_ucret' => 2100, 'ucret_gecerli_ay' => '2026-13'], $bk3);
    }, InvalidArgumentException::class, 'Geçersiz başlangıç ayı reddedildi', 400);
    assert_same([], array_filter($vk()['ucret_degisikligi'], static fn(array $s): bool => str_starts_with($s[1], 'BK')), 'Bilinçli ücret değişikliği veri kontrolünde uyarı üretmedi');

    // Göç 004: eski kayıtlardaki farklı tutarlar özel sayılır
    $pdo->exec('UPDATE ogrenci_aylik_borclar SET ozel_tutar = 0');
    $pdo->exec('ALTER TABLE ogrenci_aylik_borclar DROP COLUMN ozel_tutar');
    goc_004_borc_isaretleri($pdo);
    goc_004_borc_isaretleri($pdo);
    ogrenci_kaydet(['aylik_ucret' => 2500, 'ucret_gecerli_ay' => $ayFark(-2)], $bk3);
    assert_same([1000.0, 1800.0, 1800.0, 1000.0, 2500.0, 2500.0], $bkTutarlar($bk3), 'Göç öncesi farklı tutarlı aylar korundu');

    // =========================================================================
    test_etiket('14. Diğer Hatalar: Şablon Alanları, Tarih, Yöntem, Uzunluk, Dönem ve Giriş');
    $dh = $bkOgr('DH Öğrenci');
    $dhIsl = (int)ogrenci_getir($dh)['isletme_id'];
    $pdo->prepare('UPDATE isletmeler SET iban = ? WHERE id = ?')->execute(['TR12 3456', $dhIsl]);
    $tumAlanlar = '{' . implode('}|{', sablon_alanlari()) . '}';
    foreach (['whatsapp_dekont_sablon', 'whatsapp_hatirlatma_sablon', 'whatsapp_rapor_sablon'] as $anahtar) {
        ayar_kaydet($anahtar, $tumAlanlar, $dhIsl);
    }
    $rap = ogrenci_alacak_raporu($dh);
    assert_true(!str_contains($rap['hatirlatma_mesaj'], '{') && str_contains($rap['hatirlatma_mesaj'], 'DH Öğrenci') && str_contains($rap['hatirlatma_mesaj'], 'TR12 3456'), 'Hatırlatma mesajında tüm alanlar dolduruldu');
    assert_true(str_contains($rap['whatsapp_mesaj'], '|-|-|-|'), 'Ödemesi olmayan öğrencide makbuz alanları "-" oldu');
    $dhBorc = (int)$bkAy($dh, 0)['id'];
    $dhOde = static fn(array $ek): array => tahsilat_kaydet(array_merge(['ogrenci_id' => $dh, 'odeme_tarihi' => db_today(), 'odeme_yontemi_ad' => 'Nakit', 'kalemler' => [['borc_id' => $dhBorc, 'tutar' => 5]]], $ek));
    $dhM = $dhOde([]);
    assert_true(!str_contains($dhM['whatsapp_mesaj'], '{') && str_contains($dhM['whatsapp_mesaj'], 'TR12 3456') && str_contains($dhM['whatsapp_mesaj'], $dhM['makbuz_no']), 'Dekont mesajında tüm alanlar dolduruldu');
    assert_true(str_contains(ogrenci_alacak_raporu($dh)['whatsapp_mesaj'], $dhM['makbuz_no']), 'Rapor mesajı son makbuzu yazdı');

    assert_throws(static fn() => $dhOde(['odeme_tarihi' => date('Y-m-d', strtotime('+1 day'))]), InvalidArgumentException::class, 'İleri tarihli tahsilat reddedildi', 400);
    assert_throws(static fn() => $dhOde(['odeme_yontemi_ad' => '']), InvalidArgumentException::class, 'Ödeme yöntemi boş tahsilat reddedildi', 400);
    assert_throws(static fn() => ogrenci_kaydet(['ad_soyad' => str_repeat('a', 151)], $dh), InvalidArgumentException::class, 'Çok uzun ad anlaşılır hatayla reddedildi', 400);
    assert_throws(static fn() => tanim_kaydet(['tip' => 'okul', 'ad' => str_repeat('a', 151)]), InvalidArgumentException::class, 'Çok uzun tanım adı reddedildi', 400);
    assert_throws(static fn() => ogrenci_kaydet(['donem_baslangic' => '2026-01-01', 'donem_bitis' => '2031-01-31'], $dh), InvalidArgumentException::class, '61 aylık dönem reddedildi', 400);
    assert_same(60, ay_sayisi('2026-01-01', '2030-12-31'), '60 aylık dönem sınırın içinde');
    $pdo->prepare('UPDATE ogrenciler SET donem_bitis = ? WHERE id = ?')->execute(['2040-01-01', $dh]);
    assert_same($dh, ogrenci_kaydet(['telefon' => '05551112233'], $dh), 'Eski uzun dönemli öğrencinin diğer bilgileri düzenlenebiliyor');
    assert_same(['ilker', 'ilker', 'ilker'], array_map('kullanici_adi_duzelt', ['ILKER', 'İLKER', ' ılker ']), 'Büyük I/İ ile yazılan kullanıcı adı aynı');

    // =========================================================================
    test_etiket('15. Özel Rol Yetkileri, Pasif İşletme, Şifre Tekrarı, Kullanıcı Adı ve Çıkış');
    $dnS = $tmpDizin . '/cookie_dn_super.txt';
    $dnSB = ['X-CSRF-Token: ' . http_giris_yap($baseUrl, $dnS, 'sebahattin', 'Admin1234!')];
    $dnApi = static fn(string $islem, array $veri): array => http_istek($baseUrl, 'api/tanimlamalar.php?islem=' . $islem, 'POST', $veri, $dnS, $dnSB, true);
    cli_oturum_ayarla($superAdminId, null);
    $dnIsl = (int)$dnApi('isletme_kaydet', ['ad' => 'DN İşletme', 'dekont_onek' => 'DNX', 'aktif' => 1])['json']['veri']['id'];
    $dnOgr = ogrenci_kaydet(['isletme_id' => $dnIsl, 'ad_soyad' => 'DN Öğrenci', 'aylik_ucret' => 100, 'adres' => 'Gizli Sokak', 'notlar' => 'Gizli not', 'donem_baslangic' => '2026-01-01', 'donem_bitis' => '2026-02-28']);
    $dnBorc = (int)$pdo->query("SELECT id FROM ogrenci_aylik_borclar WHERE ogrenci_id = {$dnOgr} ORDER BY id LIMIT 1")->fetchColumn();
    $dnMakbuz = (int)tahsilat_kaydet(['ogrenci_id' => $dnOgr, 'odeme_tarihi' => db_today(), 'odeme_yontemi_ad' => 'Nakit', 'kalemler' => [['borc_id' => $dnBorc, 'tutar' => 10]]])['id'];
    $dnUclar = ['liste' => 'api/ogrenciler.php?islem=liste', 'detay' => "api/ogrenciler.php?islem=detay&id={$dnOgr}", 'makbuz' => "api/tahsilat.php?islem=makbuz&id={$dnMakbuz}", 'son' => 'api/tahsilat.php?islem=son'];
    foreach ([
        [['tahsilat_ekle'], ['liste' => 200, 'detay' => 200, 'makbuz' => 403, 'son' => 403]],
        [['rapor_gor'], ['liste' => 200, 'detay' => 403, 'makbuz' => 200, 'son' => 403]],
        [['ozet_gor'], ['liste' => 403, 'detay' => 403, 'makbuz' => 200, 'son' => 403]],
        [['ozet_gor', 'whatsapp_paylas'], ['liste' => 403, 'detay' => 200, 'makbuz' => 200, 'son' => 403]],
        [['denetim_gor'], ['liste' => 403, 'detay' => 403, 'makbuz' => 403, 'son' => 403]],
        [['ogrenci_gor'], ['liste' => 200, 'detay' => 200, 'makbuz' => 403, 'son' => 403]],
    ] as $i => [$dnYetki, $beklenen]) {
        $dnRol = rol_kaydet(['ad' => "DN Rol {$i}", 'yetkiler' => $dnYetki]);
        $dnAd = "dn-kul.{$i}";
        $rateLimitTemizlenecekler[] = $dnAd;
        $dnK = $dnApi('kullanici_kaydet', ['isletme_id' => $dnIsl, 'rol_id' => $dnRol, 'kullanici_adi' => $dnAd, 'ad_soyad' => 'DN', 'sifre' => 'Deneme1234!', 'sifre_tekrar' => 'Deneme1234!', 'aktif' => 1]);
        assert_same(200, $dnK['status'], "Tireli kullanıcı adı kabul edildi ({$dnAd})");
        $dnKulId = (int)$dnK['json']['veri']['id'];
        $dnC = $tmpDizin . "/cookie_dn_{$i}.txt";
        http_giris_yap($baseUrl, $dnC, $dnAd, 'Deneme1234!');
        $dnY = array_map(static fn(string $u): array => http_istek($baseUrl, $u, 'GET', null, $dnC), $dnUclar);
        assert_same($beklenen, array_column(array_map(static fn($k, $y) => [$k, $y['status']], array_keys($dnY), $dnY), 1, 0), 'Uç yetkileri: ' . implode('+', $dnYetki));
        if ($beklenen['detay'] === 200) {
            assert_same($dnYetki === ['ogrenci_gor'], array_key_exists('adres', $dnY['detay']['json']['veri']) && array_key_exists('notlar', $dnY['detay']['json']['veri']), 'Adres ve notlar yalnızca öğrenci görme yetkisiyle gelir: ' . implode('+', $dnYetki));
        }
    }

    // Şifre tekrarı boş veya eksikse şifre değişmez
    $dnHash = static fn(): string => (string)$pdo->query("SELECT sifre_hash FROM kullanicilar WHERE id = {$dnKulId}")->fetchColumn();
    $dnEski = $dnHash();
    $dnKul = ['id' => $dnKulId, 'sifre' => 'YeniSifre123!'];
    assert_same(400, $dnApi('kullanici_kaydet', $dnKul + ['sifre_tekrar' => ''])['status'], 'Düzenlemede boş şifre tekrarı reddedildi');
    assert_same(400, $dnApi('kullanici_kaydet', $dnKul)['status'], 'Düzenlemede eksik şifre tekrarı reddedildi');
    assert_same(400, $dnApi('kullanici_sifre_sifirla', ['id' => $dnKulId, 'yeni_sifre' => 'YeniSifre123!', 'yeni_sifre_tekrar' => ''])['status'], 'Sıfırlamada boş şifre tekrarı reddedildi');
    assert_same($dnEski, $dnHash(), 'Reddedilen isteklerde şifre değişmedi');
    assert_same(200, $dnApi('kullanici_kaydet', ['id' => $dnKulId, 'ad_soyad' => 'DN 2'])['status'], 'Şifresiz düzenleme çalışıyor');
    assert_same(200, $dnApi('kullanici_sifre_sifirla', ['id' => $dnKulId, 'yeni_sifre' => 'YeniSifre123!', 'yeni_sifre_tekrar' => 'YeniSifre123!'])['status'], 'Eşleşen tekrar ile şifre sıfırlandı');
    assert_same([true, false, false, false], array_map('kullanici_adi_gecerli_mi', ['ali-veli_1.a', 'ab', 'Ali', "ali\n"]), 'Kullanıcı adı kuralı tek yerde');

    // Pasif işletmenin öğrencisi kendi işletmesiyle açılır
    $dnApi('isletme_durum', ['id' => $dnIsl, 'aktif' => 0]);
    // Üst çubuktaki işletme seçici sayılmasın diye yalnızca form bölümüne bakılır
    $dnFormAl = static fn(string $u): string => (string)strstr(http_istek($baseUrl, $u, 'GET', null, $dnS)['body'], 'id="ogrenciForm"');
    $dnForm = $dnFormAl("ogrenci_kayit.php?id={$dnOgr}");
    assert_true(preg_match('/<option value="' . $dnIsl . '" selected>\s*DN İşletme \(Pasif\)/u', $dnForm) === 1, 'Pasif işletme formda seçili geliyor');
    assert_same(1, substr_count($dnForm, 'name="isletme_id"'), 'Formda tek isletme_id alanı var');
    $dnYeni = $dnFormAl('ogrenci_kayit.php');
    assert_true($dnYeni !== '' && !str_contains($dnYeni, 'DN İşletme'), 'Yeni kayıtta pasif işletme sunulmuyor');

    // Çıkış yalnızca CSRF anahtarlı POST ile
    $dnCikis = static fn(string $metot, ?array $veri): array => http_istek($baseUrl, 'logout.php', $metot, $veri, $dnS);
    $dnAcik = static fn(): bool => http_istek($baseUrl, 'api/ozet.php', 'GET', null, $dnS)['status'] === 200;
    assert_true($dnCikis('GET', null)['status'] === 302 && $dnAcik(), 'GET ile çıkış yapılmadı');
    assert_true($dnCikis('POST', ['csrf_token' => 'yanlis'])['status'] === 403 && $dnAcik(), 'Yanlış anahtarla çıkış yapılmadı');
    $dnTok = html_csrf_ayikla(http_istek($baseUrl, 'index.php', 'GET', null, $dnS)['body']);
    assert_true($dnCikis('POST', ['csrf_token' => $dnTok])['status'] === 302 && !$dnAcik(), 'Doğru anahtarla çıkış yapıldı');
    assert_same(302, $dnCikis('POST', ['csrf_token' => $dnTok])['status'], 'Oturum bitmişken çıkış girişe yönlendirdi');

} catch (Throwable $e) {
    $testSayac['toplam']++;
    $testSayac['basarisiz']++;
    $hatalar[] = 'Beklenmeyen test hatası: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine();
    echo "\n[CRITICAL FAIL] {$e->getMessage()} ({$e->getFile()}:{$e->getLine()})\n";
}

echo "\n==================================================\n";
echo "Toplam Assertion : {$testSayac['toplam']}\n";
echo "Başarılı         : {$testSayac['basarili']}\n";
echo "Başarısız        : {$testSayac['basarisiz']}\n";
echo "==================================================\n";

$cikti = ob_get_clean();
echo $cikti;

if ($testSayac['basarisiz'] > 0) {
    exit(1);
}
exit(0);
