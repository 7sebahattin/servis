<?php
declare(strict_types=1);

/**
 * Tek seferlik ilk kurulum ekranı.
 * Sistemde henüz hiç kullanıcı yokken ilk işletmeyi ve Süper Yönetici hesabını oluşturur.
 * İlk kullanıcı oluşturulduktan sonra kalıcı olarak kendini kilitler.
 */

require_once __DIR__ . '/includes/bootstrap.php';

$kilitli = !kurulum_gerekli_mi();
$hata = '';
$form = [
    'isletme_adi' => '',
    'ad_soyad' => '',
    'kullanici_adi' => 'sebahattin',
    'telefon' => '',
];

if ($kilitli) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        http_response_code(403);
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_zorunlu(false);

    $form['isletme_adi'] = trim((string)($_POST['isletme_adi'] ?? ''));
    $form['ad_soyad'] = trim((string)($_POST['ad_soyad'] ?? ''));
    $form['kullanici_adi'] = kullanici_adi_duzelt((string)($_POST['kullanici_adi'] ?? ''));
    $form['telefon'] = trim((string)($_POST['telefon'] ?? ''));
    $sifre = (string)($_POST['sifre'] ?? '');
    $sifreTekrar = (string)($_POST['sifre_tekrar'] ?? '');

    if ($form['isletme_adi'] === '') {
        $hata = 'Lütfen ilk işletme adını girin.';
    } elseif ($form['ad_soyad'] === '') {
        $hata = 'Lütfen ad soyad bilginizi girin.';
    } elseif (!preg_match('/^[a-zA-Z0-9._-]{3,60}$/', $form['kullanici_adi'])) {
        $hata = 'Kullanıcı adı 3-60 karakter olmalı ve yalnızca harf, rakam, nokta, tire veya alt çizgi içermelidir.';
    } elseif (($gucHata = sifre_guclu_mu($sifre)) !== null) {
        $hata = $gucHata;
    } elseif (!hash_equals($sifre, $sifreTekrar)) {
        $hata = 'Şifre ve şifre tekrarı birbiriyle eşleşmiyor.';
    } else {
        $pdo = db();
        try {
            // Güvenlik: rolleri ve başlangıç tanımlarını hazırla
            goc_calistir();

            $pdo->beginTransaction();
            // Yarış durumuna karşı işlem içinde tekrar kontrol
            $mevcutKulSayi = (int)$pdo->query('SELECT COUNT(*) FROM kullanicilar')->fetchColumn();
            if ($mevcutKulSayi > 0) {
                $pdo->rollBack();
                $kilitli = true;
            } else {
                $rolStmt = $pdo->prepare('SELECT id FROM roller WHERE kod = ? LIMIT 1');
                $rolStmt->execute(['super_admin']);
                $rolId = (int)$rolStmt->fetchColumn();
                if ($rolId <= 0) {
                    throw new RuntimeException('super_admin rolü bulunamadı. Göç dosyasını kontrol edin.');
                }

                $simdi = db_now();
                $onekHam = strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', slug_kod($form['isletme_adi'])) ?? '');
                $onek = $onekHam !== '' ? substr($onekHam, 0, 3) : 'SRV';
                if (strlen($onek) < 2) {
                    $onek = 'SRV';
                }

                $islStmt = $pdo->prepare(
                    'INSERT INTO isletmeler
                     (ad, yetkili_ad, telefon, iban, banka_adi, dekont_baslik, dekont_alt_not, dekont_onek, para_birimi, aktif, olusturma_tarihi, guncelleme_tarihi)
                     VALUES (?, ?, ?, \'\', \'\', ?, \'Ödemeniz için teşekkür ederiz.\', ?, \'₺\', 1, ?, ?)'
                );
                $islStmt->execute([
                    $form['isletme_adi'],
                    $form['ad_soyad'],
                    $form['telefon'],
                    $form['isletme_adi'],
                    $onek,
                    $simdi,
                    $simdi,
                ]);
                $isletmeId = (int)$pdo->lastInsertId();

                $hash = password_hash($sifre, PASSWORD_DEFAULT);
                $kulStmt = $pdo->prepare(
                    'INSERT INTO kullanicilar
                     (isletme_id, rol_id, kullanici_adi, sifre_hash, ad_soyad, telefon, aktif, son_giris_tarihi, son_giris_ip, olusturma_tarihi, guncelleme_tarihi)
                     VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?)'
                );
                $kulStmt->execute([
                    $isletmeId,
                    $rolId,
                    $form['kullanici_adi'],
                    $hash,
                    $form['ad_soyad'],
                    $form['telefon'],
                    $simdi,
                    istemci_ip(),
                    $simdi,
                    $simdi,
                ]);
                $kullaniciId = (int)$pdo->lastInsertId();

                $pdo->commit();

                kullanici_oturum_ac($kullaniciId);
                denetim_yaz(
                    'ilk_kurulum',
                    'kullanicilar',
                    $kullaniciId,
                    ['kullanici_adi' => $form['kullanici_adi'], 'isletme_adi' => $form['isletme_adi']],
                    $isletmeId
                );
                flash_ekle('basari', 'İlk kurulum tamamlandı. Hoş geldiniz!');
                header('Location: index.php');
                exit;
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[kurulum.php] ' . $e->getMessage());
            $hata = app_debug_mi()
                ? 'Kurulum hatası: ' . $e->getMessage()
                : 'Kurulum tamamlanamadı. Lütfen bilgileri kontrol edip tekrar deneyin.';
        }
    }
}

$uygulamaAdi = 'Servis Takip';
try {
    $uygulamaAdi = ayar_getir('uygulama_adi', 'Servis Takip');
} catch (Throwable) {
    // Varsayılan başlık korunur
}
?>
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#1e3a8a">
    <title>İlk Kurulum — <?= e($uygulamaAdi) ?></title>
    <link rel="stylesheet" href="assets/css/app.css">
    <style>
        :root {
            --kr-bg: #eef2ff;
            --kr-primary: #1d4ed8;
            --kr-primary-dark: #1e3a8a;
            --kr-text: #0f172a;
            --kr-muted: #475569;
            --kr-border: #cbd5e1;
            --kr-card: #ffffff;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: radial-gradient(circle at top, #dbeafe 0%, #f1f5f9 55%, #e2e8f0 100%);
            color: var(--kr-text);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px 16px;
        }
        .auth-shell {
            width: 100%;
            max-width: 440px;
            background: var(--kr-card);
            border-radius: 24px;
            padding: 28px 24px;
            box-shadow: 0 20px 50px rgba(15, 23, 42, .12);
            border: 1px solid rgba(255, 255, 255, .9);
        }
        .auth-brand { text-align: center; margin-bottom: 22px; }
        .auth-logo {
            width: 76px;
            height: 76px;
            object-fit: contain;
            border-radius: 20px;
            background: #eff6ff;
            padding: 8px;
            box-shadow: 0 8px 20px rgba(29, 78, 216, .18);
            margin-bottom: 12px;
        }
        .auth-logo-fallback {
            width: 72px;
            height: 72px;
            margin: 0 auto 12px;
            border-radius: 20px;
            background: linear-gradient(135deg, #2563eb, #1e3a8a);
            color: #fff;
            display: none;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            box-shadow: 0 8px 20px rgba(29, 78, 216, .25);
        }
        .auth-badge {
            display: inline-block;
            background: #dbeafe;
            color: #1e40af;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .05em;
            text-transform: uppercase;
            padding: 4px 10px;
            border-radius: 999px;
            margin-bottom: 8px;
        }
        .auth-brand h1 { font-size: 22px; margin: 0 0 6px; letter-spacing: -.02em; }
        .auth-brand p { margin: 0; font-size: 13.5px; color: var(--kr-muted); line-height: 1.5; }
        .auth-alert {
            padding: 12px 14px;
            border-radius: 12px;
            font-size: 13.5px;
            line-height: 1.45;
            margin-bottom: 16px;
            background: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }
        .auth-alert.info {
            background: #eff6ff;
            color: #1e40af;
            border-color: #bfdbfe;
        }
        .auth-field { margin-bottom: 14px; }
        .auth-field label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 6px;
        }
        .auth-field input {
            width: 100%;
            height: 46px;
            padding: 0 14px;
            border: 1.5px solid var(--kr-border);
            border-radius: 12px;
            font-size: 15px;
            color: var(--kr-text);
            background: #f8fafc;
            transition: border-color .15s, box-shadow .15s, background .15s;
        }
        .auth-field input:focus {
            outline: none;
            background: #fff;
            border-color: var(--kr-primary);
            box-shadow: 0 0 0 4px rgba(37, 99, 235, .14);
        }
        .auth-hint { font-size: 12px; color: var(--kr-muted); margin-top: 5px; }
        .auth-btn {
            width: 100%;
            height: 48px;
            border: 0;
            border-radius: 14px;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #fff;
            font-size: 15.5px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            box-shadow: 0 10px 22px rgba(29, 78, 216, .28);
            margin-top: 6px;
        }
        .auth-btn:hover { background: linear-gradient(135deg, #1d4ed8, #1e3a8a); }
        .auth-btn:active { transform: translateY(1px); }
    </style>
</head>
<body>
<main class="auth-shell">
    <div class="auth-brand">
        <img class="auth-logo" src="assets/icons/logo.png" alt="<?= e($uygulamaAdi) ?>"
             onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
        <div class="auth-logo-fallback" aria-hidden="true">🚌</div>
        <span class="auth-badge">Tek Seferlik Kurulum</span>
        <h1><?= e($uygulamaAdi) ?></h1>
        <?php if ($kilitli): ?>
            <p>Sistem kurulumu daha önce tamamlanmıştır.</p>
        <?php else: ?>
            <p>İlk işletmenizi ve Süper Yönetici hesabınızı oluşturarak sistemi güvenle başlatın.</p>
        <?php endif; ?>
    </div>

    <?php if ($kilitli): ?>
        <div class="auth-alert info">
            Güvenlik nedeniyle ilk kurulum ekranı kalıcı olarak kilitlenmiştir. Mevcut hesabınızla giriş yapabilirsiniz.
        </div>
        <a class="auth-btn" href="<?= aktif_kullanici() ? 'index.php' : 'login.php' ?>">
            <?= aktif_kullanici() ? 'Ana Sayfaya Git' : 'Giriş Sayfasına Git' ?>
        </a>
    <?php else: ?>
        <?php if ($hata !== ''): ?>
            <div class="auth-alert" role="alert"><?= e($hata) ?></div>
        <?php endif; ?>

        <form method="post" action="kurulum.php" autocomplete="off">
            <?= csrf_input() ?>

            <div class="auth-field">
                <label for="isletme_adi">İlk İşletme Adı *</label>
                <input id="isletme_adi" name="isletme_adi" type="text" required
                       placeholder="Örn: Yıldız Okul Servisleri"
                       value="<?= e($form['isletme_adi']) ?>">
            </div>

            <div class="auth-field">
                <label for="ad_soyad">Yönetici Adı Soyadı *</label>
                <input id="ad_soyad" name="ad_soyad" type="text" required
                       placeholder="Adınız Soyadınız"
                       value="<?= e($form['ad_soyad']) ?>">
            </div>

            <div class="auth-field">
                <label for="kullanici_adi">Süper Yönetici Kullanıcı Adı *</label>
                <input id="kullanici_adi" name="kullanici_adi" type="text" required
                       autocapitalize="none" spellcheck="false"
                       value="<?= e($form['kullanici_adi']) ?>">
            </div>

            <div class="auth-field">
                <label for="telefon">Telefon (İsteğe Bağlı)</label>
                <input id="telefon" name="telefon" type="tel" inputmode="tel"
                       placeholder="05xx xxx xx xx"
                       value="<?= e($form['telefon']) ?>">
            </div>

            <div class="auth-field">
                <label for="sifre">Şifre *</label>
                <input id="sifre" name="sifre" type="password" required
                       autocomplete="new-password" minlength="8"
                       placeholder="En az 8 karakter (harf + rakam)">
                <div class="auth-hint">En az 8 karakter, en az bir harf ve bir rakam içermelidir.</div>
            </div>

            <div class="auth-field">
                <label for="sifre_tekrar">Şifre Tekrar *</label>
                <input id="sifre_tekrar" name="sifre_tekrar" type="password" required
                       autocomplete="new-password" minlength="8"
                       placeholder="Şifrenizi tekrar yazın">
            </div>

            <button class="auth-btn" type="submit">Kurulumu Tamamla ve Başla</button>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
