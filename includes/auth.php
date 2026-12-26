<?php
declare(strict_types=1);

/**
 * Kimlik doğrulama, oturum güvenliği, kurulum durumu ve işletme (tenant) izolasyonu.
 */

function kurulum_gerekli_mi(): bool
{
    try {
        if (!db_tablo_var_mi('kullanicilar')) {
            return true;
        }
        $sayi = (int)db()->query('SELECT COUNT(*) FROM kullanicilar')->fetchColumn();
        return $sayi === 0;
    } catch (Throwable) {
        return true;
    }
}

function sifre_guclu_mu(string $sifre): ?string
{
    if (mb_strlen($sifre, 'UTF-8') < 8) {
        return 'Şifre en az 8 karakter olmalıdır.';
    }
    if (!preg_match('/[a-zA-ZçğıöşüÇĞİÖŞÜ]/u', $sifre)) {
        return 'Şifre en az bir harf içermelidir.';
    }
    if (!preg_match('/\d/', $sifre)) {
        return 'Şifre en az bir rakam içermelidir.';
    }
    return null;
}

/** Oturumu, açıldığı andaki şifreye bağlayan iz (hash'in kendisi oturuma yazılmaz). */
function sifre_izi(string $sifreHash): string
{
    return hash('sha256', $sifreHash);
}

/**
 * Oturumdaki kullanıcı kendi şifresini değiştirdiyse bu oturumu açık tutar;
 * aynı hesabın diğer oturumları kapanır.
 */
function oturum_sifre_izi_yaz(int $kullaniciId): void
{
    if ((int)($_SESSION['kullanici_id'] ?? 0) !== $kullaniciId) {
        return;
    }
    $stmt = db()->prepare('SELECT sifre_hash FROM kullanicilar WHERE id = ? LIMIT 1');
    $stmt->execute([$kullaniciId]);
    $_SESSION['sifre_izi'] = sifre_izi((string)$stmt->fetchColumn());
}

function aktif_kullanici(bool $yenile = false): ?array
{
    static $yuklendi = false;
    static $cacheId = null;
    static $cacheVeri = null;

    oturum_baslat();
    $kulId = isset($_SESSION['kullanici_id']) ? (int)$_SESSION['kullanici_id'] : 0;
    if ($kulId <= 0) {
        $yuklendi = false;
        $cacheId = null;
        $cacheVeri = null;
        return null;
    }

    if (!$yenile && $yuklendi && $cacheId === $kulId) {
        return $cacheVeri;
    }

    $stmt = db()->prepare(
        'SELECT k.id, k.isletme_id, k.rol_id, k.kullanici_adi, k.sifre_hash, k.ad_soyad, k.telefon,
                k.aktif, k.son_giris_tarihi, k.son_giris_ip,
                r.kod AS rol_kod, r.ad AS rol_ad, r.tum_isletmeler, r.yetkiler_json, r.aktif AS rol_aktif,
                i.ad AS isletme_adi, i.para_birimi, i.aktif AS isletme_aktif
         FROM kullanicilar k
         INNER JOIN roller r ON r.id = k.rol_id
         LEFT JOIN isletmeler i ON i.id = k.isletme_id
         WHERE k.id = ?
         LIMIT 1'
    );
    $stmt->execute([$kulId]);
    $satir = $stmt->fetch();

    if (!$satir || (int)$satir['aktif'] !== 1 || (int)$satir['rol_aktif'] !== 1) {
        unset($_SESSION['kullanici_id'], $_SESSION['secili_isletme_id']);
        $yuklendi = true;
        $cacheId = null;
        $cacheVeri = null;
        return null;
    }

    // Şifre oturum açıldıktan sonra değiştiyse bu oturum artık geçersizdir
    $oturumIzi = $_SESSION['sifre_izi'] ?? null;
    if (!is_string($oturumIzi) || !hash_equals(sifre_izi((string)$satir['sifre_hash']), $oturumIzi)) {
        unset($_SESSION['kullanici_id'], $_SESSION['sifre_izi'], $_SESSION['secili_isletme_id']);
        $yuklendi = true;
        $cacheId = null;
        $cacheVeri = null;
        return null;
    }
    unset($satir['sifre_hash']);

    // Normal kullanıcı bağlı olduğu işletme pasife alınmışsa girişe devam edemesin
    if ((int)$satir['tum_isletmeler'] !== 1 && ($satir['isletme_id'] === null || (int)($satir['isletme_aktif'] ?? 0) !== 1)) {
        unset($_SESSION['kullanici_id'], $_SESSION['secili_isletme_id']);
        $yuklendi = true;
        $cacheId = null;
        $cacheVeri = null;
        return null;
    }

    $decoded = json_decode((string)($satir['yetkiler_json'] ?? '[]'), true);
    $satir['id'] = (int)$satir['id'];
    $satir['isletme_id'] = $satir['isletme_id'] !== null ? (int)$satir['isletme_id'] : null;
    $satir['rol_id'] = (int)$satir['rol_id'];
    $satir['tum_isletmeler'] = (int)$satir['tum_isletmeler'];
    $satir['aktif'] = (int)$satir['aktif'];
    $satir['yetkiler'] = is_array($decoded) ? array_values($decoded) : [];
    $satir['isletme_adi'] = (string)($satir['isletme_adi'] ?? '');
    $satir['para_birimi'] = (string)($satir['para_birimi'] ?? '₺');

    $yuklendi = true;
    $cacheId = $kulId;
    $cacheVeri = $satir;

    return $cacheVeri;
}

function super_admin_mi(?array $kullanici = null): bool
{
    if ($kullanici === null) {
        $kullanici = aktif_kullanici();
    }
    if (!$kullanici) {
        return false;
    }
    return (int)($kullanici['tum_isletmeler'] ?? 0) === 1;
}

function giris_zorunlu(bool $api = false): array
{
    $kullanici = aktif_kullanici();
    if ($kullanici !== null) {
        return $kullanici;
    }

    if ($api) {
        json_yanit(false, 'Oturum süreniz doldu veya giriş yapılmadı. Lütfen tekrar giriş yapın.', [], 401);
    }

    $istekUri = (string)($_SERVER['REQUEST_URI'] ?? 'index.php');
    $donus = ltrim(basename($istekUri), '/');
    if ($donus === '' || str_starts_with($donus, 'login.php') || str_starts_with($donus, 'logout.php')) {
        $donus = 'index.php';
    }
    header('Location: ' . url_olustur('login.php', ['donus' => $donus]));
    exit;
}

/**
 * Aktif işletme filtresi:
 * - Super Admin (tum_isletmeler=1): $_SESSION['secili_isletme_id'] ?? null (null = tüm işletmeler)
 * - Normal kullanıcı: zorunlu olarak kendi isletme_id'si (yoksa -1 döner, hiçbir kayıt görünmez)
 */
function aktif_isletme_id(): ?int
{
    $kullanici = aktif_kullanici();
    if (!$kullanici) {
        return null;
    }

    if (super_admin_mi($kullanici)) {
        oturum_baslat();
        $secili = $_SESSION['secili_isletme_id'] ?? null;
        if ($secili === null || $secili === '' || (int)$secili <= 0) {
            return null;
        }
        return (int)$secili;
    }

    $isletmeId = (int)($kullanici['isletme_id'] ?? 0);
    return $isletmeId > 0 ? $isletmeId : -1;
}

function aktif_isletme_degistir(?int $isletmeId): void
{
    $kullanici = aktif_kullanici();
    if (!$kullanici || !super_admin_mi($kullanici)) {
        throw new RuntimeException('İşletme değiştirme yetkiniz yok.', 403);
    }

    oturum_baslat();
    if ($isletmeId === null || $isletmeId <= 0) {
        unset($_SESSION['secili_isletme_id']);
        denetim_yaz('isletme_filtre_degistir', 'isletmeler', null, ['secim' => 'tum_isletmeler']);
        return;
    }

    $stmt = db()->prepare('SELECT id, ad FROM isletmeler WHERE id = ? LIMIT 1');
    $stmt->execute([$isletmeId]);
    $row = $stmt->fetch();
    if (!$row) {
        throw new RuntimeException('Seçilen işletme bulunamadı.', 404);
    }

    $_SESSION['secili_isletme_id'] = (int)$row['id'];
    denetim_yaz('isletme_filtre_degistir', 'isletmeler', (int)$row['id'], ['ad' => $row['ad']], (int)$row['id']);
}

function hedef_isletme_id_coz(?int $istenenId = null): int
{
    $kullanici = aktif_kullanici();
    if ($kullanici !== null && !super_admin_mi($kullanici)) {
        $kendiId = (int)($kullanici['isletme_id'] ?? 0);
        if ($kendiId <= 0) {
            throw new RuntimeException('Kullanıcınıza tanımlı bir işletme bulunamadı.', 403);
        }
        return $kendiId;
    }

    if ($istenenId !== null && $istenenId > 0) {
        $stmt = db()->prepare('SELECT id FROM isletmeler WHERE id = ? LIMIT 1');
        $stmt->execute([$istenenId]);
        if (!$stmt->fetchColumn()) {
            throw new InvalidArgumentException('Geçersiz işletme seçimi.', 400);
        }
        return $istenenId;
    }

    $secili = aktif_isletme_id();
    if ($secili !== null && $secili > 0) {
        return $secili;
    }

    $aktifler = db()->query('SELECT id FROM isletmeler WHERE aktif = 1 ORDER BY id ASC LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
    if (count($aktifler) === 1) {
        return (int)$aktifler[0];
    }

    throw new InvalidArgumentException('Lütfen kayıt için bir işletme seçin.', 400);
}

function isletme_listele(bool $sadeceAktif = false): array
{
    $kullanici = aktif_kullanici();
    $kosullar = [];
    $params = [];

    if ($kullanici !== null && !super_admin_mi($kullanici)) {
        $kosullar[] = 'id = ?';
        $params[] = (int)($kullanici['isletme_id'] ?? -1);
    }
    if ($sadeceAktif) {
        $kosullar[] = 'aktif = 1';
    }

    $where = $kosullar ? ('WHERE ' . implode(' AND ', $kosullar)) : '';
    $stmt = db()->prepare("SELECT * FROM isletmeler {$where} ORDER BY aktif DESC, ad ASC, id ASC");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['aktif'] = (int)$r['aktif'];
    }
    unset($r);

    return $rows;
}

function isletme_bilgisi(?int $isletmeId = null): array
{
    if ($isletmeId === null) {
        $isletmeId = aktif_isletme_id();
    }

    $kullanici = aktif_kullanici();
    if ($kullanici !== null && !super_admin_mi($kullanici)) {
        $isletmeId = (int)($kullanici['isletme_id'] ?? -1);
    }

    if ($isletmeId !== null && $isletmeId > 0) {
        $stmt = db()->prepare('SELECT * FROM isletmeler WHERE id = ? LIMIT 1');
        $stmt->execute([$isletmeId]);
        $row = $stmt->fetch();
        if ($row) {
            $row['id'] = (int)$row['id'];
            $row['aktif'] = (int)$row['aktif'];
            if (trim((string)$row['dekont_baslik']) === '') {
                $row['dekont_baslik'] = (string)$row['ad'];
            }
            if (trim((string)$row['para_birimi']) === '') {
                $row['para_birimi'] = '₺';
            }
            if (trim((string)$row['dekont_onek']) === '') {
                $row['dekont_onek'] = 'SRV';
            }
            return $row;
        }
    }

    $uygulamaAdi = function_exists('ayar_getir') ? ayar_getir('uygulama_adi', 'Servis Takip') : 'Servis Takip';
    $paraBirimi = function_exists('ayar_getir') ? ayar_getir('varsayilan_para_birimi', '₺') : '₺';

    return [
        'id' => 0,
        'ad' => $uygulamaAdi . ' (Tüm İşletmeler)',
        'yetkili_ad' => '',
        'telefon' => '',
        'iban' => '',
        'banka_adi' => '',
        'dekont_baslik' => $uygulamaAdi,
        'dekont_alt_not' => 'Ödemeniz için teşekkür ederiz.',
        'dekont_onek' => 'SRV',
        'para_birimi' => $paraBirimi,
        'aktif' => 1,
    ];
}

function giris_deneme_dosyasi(string $kullaniciAdi): string
{
    $dizin = dirname(__DIR__) . '/storage/logs/rate_limit';
    if (!is_dir($dizin)) {
        @mkdir($dizin, 0750, true);
    }
    if (!is_dir($dizin) || !is_writable($dizin)) {
        $dizin = rtrim(sys_get_temp_dir(), '/\\') . '/servis_rate_limit';
        if (!is_dir($dizin)) {
            @mkdir($dizin, 0700, true);
        }
    }

    $anahtar = hash('sha256', istemci_ip() . '|' . kullanici_adi_duzelt($kullaniciAdi));
    return $dizin . '/' . $anahtar . '.json';
}

function giris_limit_kontrol(string $kullaniciAdi): ?int
{
    $dosya = giris_deneme_dosyasi($kullaniciAdi);
    if (!is_file($dosya)) {
        return null;
    }

    $veri = json_decode((string)@file_get_contents($dosya), true);
    if (!is_array($veri)) {
        return null;
    }

    $pencere = 900; // 15 dakika
    $simdi = time();
    $denemeler = array_values(array_filter(
        $veri['denemeler'] ?? [],
        static fn($ts) => is_int($ts) && ($simdi - $ts) < $pencere
    ));

    if (count($denemeler) >= 7) {
        $ilkGecerli = min($denemeler);
        return max(1, (int)ceil(($ilkGecerli + $pencere - $simdi) / 60));
    }

    return null;
}

function giris_hatali_kaydet(string $kullaniciAdi): void
{
    $dosya = giris_deneme_dosyasi($kullaniciAdi);
    $simdi = time();
    $pencere = 900;
    $mevcut = [];
    if (is_file($dosya)) {
        $veri = json_decode((string)@file_get_contents($dosya), true);
        if (is_array($veri)) {
            $mevcut = array_values(array_filter(
                $veri['denemeler'] ?? [],
                static fn($ts) => is_int($ts) && ($simdi - $ts) < $pencere
            ));
        }
    }
    $mevcut[] = $simdi;
    @file_put_contents($dosya, json_encode(['denemeler' => $mevcut]), LOCK_EX);
}

function giris_limit_temizle(string $kullaniciAdi): void
{
    $dosya = giris_deneme_dosyasi($kullaniciAdi);
    if (is_file($dosya)) {
        @unlink($dosya);
    }
}

function kullanici_oturum_ac(int $kullaniciId): void
{
    oturum_baslat();
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_regenerate_id(true);
    }
    $_SESSION['kullanici_id'] = $kullaniciId;
    oturum_sifre_izi_yaz($kullaniciId);
    $_SESSION['giris_zamani'] = time();
    unset($_SESSION['secili_isletme_id']);
    // Yeni CSRF token üret
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    aktif_kullanici(true);
}

function giris_yap(string $kullaniciAdi, string $sifre): array
{
    $hamKullaniciAdi = trim($kullaniciAdi);
    $kullaniciAdi = kullanici_adi_duzelt($kullaniciAdi);
    if ($kullaniciAdi === '' || $sifre === '') {
        return ['ok' => false, 'mesaj' => 'Kullanıcı adı ve şifre zorunludur.', 'kullanici' => null];
    }

    $beklemeDk = giris_limit_kontrol($kullaniciAdi);
    if ($beklemeDk !== null) {
        denetim_yaz('giris_engellendi', 'kullanicilar', null, ['kullanici_adi' => $kullaniciAdi]);
        return [
            'ok' => false,
            'mesaj' => "Çok fazla başarısız deneme yapıldı. Lütfen {$beklemeDk} dakika sonra tekrar deneyin.",
            'kullanici' => null,
        ];
    }

    $stmt = db()->prepare(
        'SELECT k.*, r.kod AS rol_kod, r.tum_isletmeler, r.aktif AS rol_aktif, i.aktif AS isletme_aktif
         FROM kullanicilar k
         INNER JOIN roller r ON r.id = k.rol_id
         LEFT JOIN isletmeler i ON i.id = k.isletme_id
         WHERE k.kullanici_adi IN (?, ?) OR LOWER(k.kullanici_adi) = LOWER(?)
         ORDER BY CASE WHEN k.kullanici_adi = ? THEN 0 ELSE 1 END, k.id
         LIMIT 1'
    );
    // Eski kurulumlarda büyük harfle kaydedilmiş ad da yazıldığı gibi bulunsun
    $stmt->execute([$kullaniciAdi, $hamKullaniciAdi, $hamKullaniciAdi, $hamKullaniciAdi]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($sifre, (string)$row['sifre_hash'])) {
        giris_hatali_kaydet($kullaniciAdi);
        denetim_yaz(
            'giris_basarisiz',
            'kullanicilar',
            $row ? (int)$row['id'] : null,
            ['kullanici_adi' => $kullaniciAdi],
            $row && $row['isletme_id'] !== null ? (int)$row['isletme_id'] : null
        );
        return ['ok' => false, 'mesaj' => 'Kullanıcı adı veya şifre hatalı.', 'kullanici' => null];
    }

    if ((int)$row['aktif'] !== 1 || (int)$row['rol_aktif'] !== 1) {
        return ['ok' => false, 'mesaj' => 'Hesabınız veya rolünüz pasif durumdadır. Yönetici ile iletişime geçin.', 'kullanici' => null];
    }

    if ((int)$row['tum_isletmeler'] !== 1 && ($row['isletme_id'] === null || (int)($row['isletme_aktif'] ?? 0) !== 1)) {
        return ['ok' => false, 'mesaj' => 'Bağlı olduğunuz işletme pasif durumdadır. Yönetici ile iletişime geçin.', 'kullanici' => null];
    }

    giris_limit_temizle($kullaniciAdi);

    // Gerekirse şifre hash algoritmasını güncel tut
    if (password_needs_rehash((string)$row['sifre_hash'], PASSWORD_DEFAULT)) {
        $yeniHash = password_hash($sifre, PASSWORD_DEFAULT);
        db()->prepare('UPDATE kullanicilar SET sifre_hash = ? WHERE id = ?')->execute([$yeniHash, (int)$row['id']]);
    }

    db()->prepare('UPDATE kullanicilar SET son_giris_tarihi = ?, son_giris_ip = ? WHERE id = ?')
        ->execute([db_now(), istemci_ip(), (int)$row['id']]);

    kullanici_oturum_ac((int)$row['id']);
    $kullanici = aktif_kullanici(true);

    denetim_yaz(
        'giris',
        'kullanicilar',
        (int)$row['id'],
        ['kullanici_adi' => $row['kullanici_adi']],
        $row['isletme_id'] !== null ? (int)$row['isletme_id'] : null
    );

    return ['ok' => true, 'mesaj' => 'Giriş başarılı.', 'kullanici' => $kullanici];
}

function cikis_yap(): void
{
    oturum_baslat();
    $kullanici = aktif_kullanici();
    if ($kullanici !== null) {
        denetim_yaz('cikis', 'kullanicilar', (int)$kullanici['id'], ['kullanici_adi' => $kullanici['kullanici_adi']]);
    }

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool)$params['secure'],
            (bool)$params['httponly']
        );
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function sifre_degistir(int $kullaniciId, string $mevcutSifre, string $yeniSifre): array
{
    $stmt = db()->prepare('SELECT id, kullanici_adi, sifre_hash, isletme_id FROM kullanicilar WHERE id = ? LIMIT 1');
    $stmt->execute([$kullaniciId]);
    $row = $stmt->fetch();
    if (!$row) {
        return ['ok' => false, 'mesaj' => 'Kullanıcı bulunamadı.'];
    }

    if (!password_verify($mevcutSifre, (string)$row['sifre_hash'])) {
        return ['ok' => false, 'mesaj' => 'Mevcut şifreniz hatalı.'];
    }

    $gucHata = sifre_guclu_mu($yeniSifre);
    if ($gucHata !== null) {
        return ['ok' => false, 'mesaj' => $gucHata];
    }

    if (password_verify($yeniSifre, (string)$row['sifre_hash'])) {
        return ['ok' => false, 'mesaj' => 'Yeni şifre mevcut şifrenizden farklı olmalıdır.'];
    }

    $hash = password_hash($yeniSifre, PASSWORD_DEFAULT);
    db()->prepare('UPDATE kullanicilar SET sifre_hash = ?, guncelleme_tarihi = ? WHERE id = ?')
        ->execute([$hash, db_now(), $kullaniciId]);
    oturum_sifre_izi_yaz($kullaniciId);

    denetim_yaz(
        'sifre_degistir',
        'kullanicilar',
        $kullaniciId,
        ['kullanici_adi' => $row['kullanici_adi']],
        $row['isletme_id'] !== null ? (int)$row['isletme_id'] : null
    );

    return ['ok' => true, 'mesaj' => 'Şifreniz başarıyla güncellendi.'];
}

function uye_kayit_acik_mi(): bool
{
    return ayar_getir('kayit_acik', '1', 0) === '1';
}

function uye_kayit_limit_kontrol(): ?string
{
    $dosya = giris_deneme_dosyasi('__uye_kayit__');
    $simdi = time();
    $pencere = 1800; // 30 dakika
    $maks = 5;

    if (!is_file($dosya)) {
        return null;
    }

    $icerik = @file_get_contents($dosya);
    $kayitlar = is_string($icerik) ? json_decode($icerik, true) : null;
    if (!is_array($kayitlar)) {
        return null;
    }

    $kayitlar = array_values(array_filter($kayitlar, static fn ($t): bool => is_int($t) && ($simdi - $t) < $pencere));
    if (count($kayitlar) >= $maks) {
        return 'Kısa sürede çok fazla kayıt denemesi yapıldı. Lütfen daha sonra tekrar deneyin.';
    }
    return null;
}

function uye_kayit_limit_ekle(): void
{
    $dosya = giris_deneme_dosyasi('__uye_kayit__');
    $simdi = time();
    $pencere = 1800;
    $kayitlar = [];

    if (is_file($dosya)) {
        $icerik = @file_get_contents($dosya);
        $cozulen = is_string($icerik) ? json_decode($icerik, true) : null;
        if (is_array($cozulen)) {
            $kayitlar = array_values(array_filter($cozulen, static fn ($t): bool => is_int($t) && ($simdi - $t) < $pencere));
        }
    }

    $kayitlar[] = $simdi;
    @file_put_contents($dosya, json_encode($kayitlar), LOCK_EX);
}

/**
 * Self-servis üye kaydı: her yeni üye kendi izole işletmesiyle sisteme dahil olur.
 * Süper Yönetici, Tanımlamalar > Sistem & WhatsApp altından kayıt açma/kapama,
 * onay gereksinimi ve varsayılan rolü dinamik olarak yönetebilir.
 */
function uye_kayit_yap(array $veri): array
{
    if (!uye_kayit_acik_mi()) {
        return ['ok' => false, 'mesaj' => 'Yeni üye kaydı şu anda yönetici tarafından kapatılmıştır.', 'onay_bekliyor' => false];
    }

    $limitHata = uye_kayit_limit_kontrol();
    if ($limitHata !== null) {
        return ['ok' => false, 'mesaj' => $limitHata, 'onay_bekliyor' => false];
    }

    $isletmeAdi = trim((string)($veri['isletme_adi'] ?? ''));
    $adSoyad = trim((string)($veri['ad_soyad'] ?? ''));
    $kullaniciAdi = kullanici_adi_duzelt((string)($veri['kullanici_adi'] ?? ''));
    $telefon = telefon_temizle((string)($veri['telefon'] ?? ''));
    $sifre = (string)($veri['sifre'] ?? '');
    $sifreTekrar = (string)($veri['sifre_tekrar'] ?? '');

    if ($isletmeAdi === '' || mb_strlen($isletmeAdi, 'UTF-8') < 2) {
        return ['ok' => false, 'mesaj' => 'Servis / İşletme adı en az 2 karakter olmalıdır.', 'onay_bekliyor' => false];
    }
    if ($adSoyad === '' || mb_strlen($adSoyad, 'UTF-8') < 2) {
        return ['ok' => false, 'mesaj' => 'Ad Soyad en az 2 karakter olmalıdır.', 'onay_bekliyor' => false];
    }
    if (!preg_match('/^[a-z0-9._]{3,60}$/', $kullaniciAdi)) {
        return ['ok' => false, 'mesaj' => 'Kullanıcı adı 3-60 karakter olmalı; yalnızca küçük harf, rakam, nokta ve alt çizgi içerebilir.', 'onay_bekliyor' => false];
    }
    if ($sifre !== $sifreTekrar) {
        return ['ok' => false, 'mesaj' => 'Şifreler birbiriyle uyuşmuyor.', 'onay_bekliyor' => false];
    }
    $gucHata = sifre_guclu_mu($sifre);
    if ($gucHata !== null) {
        return ['ok' => false, 'mesaj' => $gucHata, 'onay_bekliyor' => false];
    }

    $pdo = db();

    // Kullanıcı adı benzersizlik kontrolü
    $chk = $pdo->prepare('SELECT id FROM kullanicilar WHERE LOWER(kullanici_adi) = LOWER(?) LIMIT 1');
    $chk->execute([$kullaniciAdi]);
    if ($chk->fetchColumn()) {
        return ['ok' => false, 'mesaj' => 'Bu kullanıcı adı zaten kullanılıyor. Lütfen başka bir kullanıcı adı seçin.', 'onay_bekliyor' => false];
    }

    // Varsayılan rol (asla tum_isletmeler=1 olan bir rol atanamaz)
    $varsayilanRolKod = trim(ayar_getir('kayit_varsayilan_rol', 'isletme_yoneticisi', 0));
    $rolStmt = $pdo->prepare(
        'SELECT id, kod FROM roller WHERE kod = ? AND aktif = 1 AND tum_isletmeler = 0 LIMIT 1'
    );
    $rolStmt->execute([$varsayilanRolKod !== '' ? $varsayilanRolKod : 'isletme_yoneticisi']);
    $rol = $rolStmt->fetch();
    if (!$rol) {
        $rol = $pdo->query(
            'SELECT id, kod FROM roller WHERE aktif = 1 AND tum_isletmeler = 0 ORDER BY sira ASC, id ASC LIMIT 1'
        )->fetch();
    }
    if (!$rol) {
        return ['ok' => false, 'mesaj' => 'Kayıt için uygun bir kullanıcı rolü tanımlı değil. Lütfen yönetici ile iletişime geçin.', 'onay_bekliyor' => false];
    }

    $onayGerekli = ayar_getir('kayit_onay_gerekli', '0', 0) === '1';
    $kullaniciAktif = $onayGerekli ? 0 : 1;

    $trMap = [
        'Ç' => 'C', 'ç' => 'c', 'Ğ' => 'G', 'ğ' => 'g', 'İ' => 'I', 'ı' => 'i',
        'Ö' => 'O', 'ö' => 'o', 'Ş' => 'S', 'ş' => 's', 'Ü' => 'U', 'ü' => 'u',
    ];
    $asciiAd = strtr($isletmeAdi, $trMap);
    $temizOnek = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $asciiAd) ?? '');
    $dekontOnek = substr($temizOnek, 0, 3);
    if (strlen($dekontOnek) < 2) {
        $dekontOnek = makbuz_onek_duzelt(ayar_getir('dekont_onek', 'SRV', 0));
    }
    $paraBirimi = ayar_getir('para_birimi', '₺', 0);
    if ($paraBirimi === '') {
        $paraBirimi = '₺';
    }

    $simdi = db_now();
    $hash = password_hash($sifre, PASSWORD_DEFAULT);

    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            'INSERT INTO isletmeler
                (ad, yetkili_ad, telefon, dekont_baslik, dekont_alt_not, dekont_onek, para_birimi, aktif, olusturma_tarihi, guncelleme_tarihi)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)'
        )->execute([
            mb_substr($isletmeAdi, 0, 150, 'UTF-8'),
            mb_substr($adSoyad, 0, 120, 'UTF-8'),
            $telefon,
            mb_substr($isletmeAdi, 0, 150, 'UTF-8'),
            'Ödemeniz için teşekkür ederiz.',
            $dekontOnek,
            $paraBirimi,
            $simdi,
            $simdi,
        ]);
        $isletmeId = (int)$pdo->lastInsertId();

        $pdo->prepare(
            'INSERT INTO kullanicilar
                (isletme_id, rol_id, kullanici_adi, sifre_hash, ad_soyad, telefon, aktif, son_giris_tarihi, son_giris_ip, olusturma_tarihi, guncelleme_tarihi)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $isletmeId,
            (int)$rol['id'],
            $kullaniciAdi,
            $hash,
            mb_substr($adSoyad, 0, 120, 'UTF-8'),
            $telefon,
            $kullaniciAktif,
            $onayGerekli ? null : $simdi,
            $onayGerekli ? '' : istemci_ip(),
            $simdi,
            $simdi,
        ]);
        $kullaniciId = (int)$pdo->lastInsertId();

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[uye_kayit_yap] ' . $e->getMessage());
        return ['ok' => false, 'mesaj' => 'Kayıt işlemi tamamlanamadı. Lütfen bilgilerinizi kontrol edip tekrar deneyin.', 'onay_bekliyor' => false];
    }

    uye_kayit_limit_ekle();

    denetim_yaz(
        $onayGerekli ? 'uye_kayit_onay_bekliyor' : 'uye_kayit',
        'kullanicilar',
        $kullaniciId,
        [
            'kullanici_adi' => $kullaniciAdi,
            'ad_soyad' => $adSoyad,
            'isletme_adi' => $isletmeAdi,
            'rol_kod' => $rol['kod'],
            'onay_gerekli' => $onayGerekli,
        ],
        $isletmeId
    );

    if (!$onayGerekli) {
        kullanici_oturum_ac($kullaniciId);
        aktif_kullanici(true);
        return [
            'ok' => true,
            'mesaj' => 'Hoş geldiniz! Hesabınız ve servis paneliniz oluşturuldu.',
            'onay_bekliyor' => false,
            'kullanici_id' => $kullaniciId,
            'isletme_id' => $isletmeId,
        ];
    }

    return [
        'ok' => true,
        'mesaj' => 'Kaydınız başarıyla alındı. Süper Yönetici onayının ardından kullanıcı adınızla giriş yapabilirsiniz.',
        'onay_bekliyor' => true,
        'kullanici_id' => $kullaniciId,
        'isletme_id' => $isletmeId,
    ];
}

