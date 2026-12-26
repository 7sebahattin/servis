<?php
declare(strict_types=1);

/**
 * Self-servis üye kaydı ekranı.
 * Her yeni kullanıcı kendi izole servis işletmesiyle sisteme dahil olur.
 */

require_once __DIR__ . '/includes/bootstrap.php';

if (aktif_kullanici() !== null) {
    header('Location: index.php');
    exit;
}

$kayitAcik = uye_kayit_acik_mi();
$uygulamaAdi = ayar_getir('uygulama_adi', 'Servis Takip');
$hata = '';
$form = [
    'isletme_adi' => '',
    'ad_soyad' => '',
    'kullanici_adi' => '',
    'telefon' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_zorunlu(false);
    $form['isletme_adi'] = trim((string)($_POST['isletme_adi'] ?? ''));
    $form['ad_soyad'] = trim((string)($_POST['ad_soyad'] ?? ''));
    $form['kullanici_adi'] = kullanici_adi_duzelt((string)($_POST['kullanici_adi'] ?? ''));
    $form['telefon'] = trim((string)($_POST['telefon'] ?? ''));

    $sonuc = uye_kayit_yap([
        'isletme_adi' => $form['isletme_adi'],
        'ad_soyad' => $form['ad_soyad'],
        'kullanici_adi' => $form['kullanici_adi'],
        'telefon' => $form['telefon'],
        'sifre' => (string)($_POST['sifre'] ?? ''),
        'sifre_tekrar' => (string)($_POST['sifre_tekrar'] ?? ''),
    ]);

    if ($sonuc['ok']) {
        if (!empty($sonuc['onay_bekliyor'])) {
            flash_ekle('basari', (string)$sonuc['mesaj']);
            header('Location: login.php');
            exit;
        }
        flash_ekle('basari', (string)$sonuc['mesaj']);
        header('Location: index.php');
        exit;
    }

    $hata = (string)$sonuc['mesaj'];
}
?>
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#13233A">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="<?= e($uygulamaAdi) ?>">
    <title>Üye Ol — <?= e($uygulamaAdi) ?></title>
    <link rel="manifest" href="manifest.json">
    <link rel="icon" type="image/png" href="assets/icons/icon-192.png">
    <link rel="apple-touch-icon" href="assets/icons/icon-192.png">
    <link rel="stylesheet" href="assets/css/app.css?v=2">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: radial-gradient(circle at top, #dbeafe 0%, #f5f7fb 52%, #e2e8f0 100%);
            color: #13233A;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px 14px 32px;
        }
        .reg-card {
            width: 100%;
            max-width: 430px;
            background: #ffffff;
            border-radius: 26px;
            padding: 28px 22px 24px;
            box-shadow: 0 22px 54px rgba(15, 23, 42, .12);
            border: 1px solid rgba(255, 255, 255, .95);
        }
        .reg-brand { text-align: center; margin-bottom: 20px; }
        .reg-logo {
            width: 72px;
            height: 72px;
            object-fit: contain;
            border-radius: 20px;
            background: #eff6ff;
            padding: 6px;
            box-shadow: 0 10px 24px rgba(19, 35, 58, .16);
            display: block;
            margin: 0 auto 10px;
        }
        .reg-badge {
            display: inline-block;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: .06em;
            text-transform: uppercase;
            background: #FEF3C7;
            color: #92400E;
            padding: 4px 10px;
            border-radius: 999px;
            margin-bottom: 8px;
        }
        .reg-brand h1 { font-size: 22px; margin: 0 0 4px; letter-spacing: -.02em; }
        .reg-brand p { margin: 0; font-size: 13.5px; color: #5B6B82; line-height: 1.45; }
        .reg-alert {
            padding: 12px 14px;
            border-radius: 12px;
            font-size: 13.5px;
            line-height: 1.45;
            margin-bottom: 16px;
            background: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }
        .reg-alert.info {
            background: #eff6ff;
            color: #1e40af;
            border-color: #bfdbfe;
        }
        .reg-field { margin-bottom: 14px; }
        .reg-field label {
            display: block;
            font-size: 13px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 5px;
        }
        .reg-field .req { color: #dc2626; }
        .reg-field input {
            width: 100%;
            height: 46px;
            padding: 0 14px;
            border: 1.5px solid #cbd5e1;
            border-radius: 13px;
            font-size: 15px;
            color: #0f172a;
            background: #f8fafc;
            transition: border-color .15s, box-shadow .15s, background .15s;
        }
        .reg-field input:focus {
            outline: none;
            background: #fff;
            border-color: #13233A;
            box-shadow: 0 0 0 4px rgba(19, 35, 58, .12);
        }
        .reg-hint { font-size: 11.5px; color: #64748b; margin-top: 4px; }
        .reg-btn {
            width: 100%;
            height: 50px;
            border: 0;
            border-radius: 14px;
            background: linear-gradient(135deg, #13233A, #1e3a5f);
            color: #fff;
            font-size: 15.5px;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 12px 24px rgba(19, 35, 58, .24);
            margin-top: 4px;
        }
        .reg-btn:hover { background: linear-gradient(135deg, #1e3a5f, #13233A); }
        .reg-links {
            margin-top: 16px;
            display: flex;
            flex-direction: column;
            gap: 10px;
            text-align: center;
        }
        .reg-login-link {
            font-size: 13.5px;
            color: #5B6B82;
        }
        .reg-login-link a {
            color: #1d4ed8;
            font-weight: 700;
            text-decoration: none;
        }
        .pwa-auth-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            height: 44px;
            border-radius: 12px;
            border: 1.5px solid #E4EAF2;
            background: #F8FAFD;
            color: #13233A;
            font-size: 13.5px;
            font-weight: 700;
            cursor: pointer;
        }
        .pwa-auth-btn:hover { background: #FEF3C7; border-color: #FCD34D; }
    </style>
</head>
<body>
<main class="reg-card">
    <div class="reg-brand">
        <img class="reg-logo" src="assets/icons/logo.png" alt="<?= e($uygulamaAdi) ?>">
        <div class="reg-badge">Ücretsiz Üyelik</div>
        <h1>Yeni Hesap Oluştur</h1>
        <p>Kendi okul servisi takip panelinizi saniyeler içinde açın.</p>
    </div>

    <?php if (!$kayitAcik): ?>
        <div class="reg-alert info" role="alert">
            Yeni üye kaydı şu anda yönetici tarafından kapatılmıştır. Hesap açtırmak için sistem yöneticisi ile iletişime geçebilirsiniz.
        </div>
        <div class="reg-links">
            <a class="reg-btn" href="login.php" style="display:flex;align-items:center;justify-content:center;text-decoration:none;">Giriş Ekranına Dön</a>
        </div>
    <?php else: ?>
        <?php if ($hata !== ''): ?>
            <div class="reg-alert" role="alert"><?= e($hata) ?></div>
        <?php endif; ?>

        <form method="post" action="kayit.php" novalidate>
            <?= csrf_input() ?>

            <div class="reg-field">
                <label for="isletme_adi">Servis / İşletme Adı <span class="req">*</span></label>
                <input id="isletme_adi" name="isletme_adi" type="text" required maxlength="150"
                       placeholder="Örn: Yıldız Okul Servisi"
                       value="<?= e($form['isletme_adi']) ?>">
            </div>

            <div class="reg-field">
                <label for="ad_soyad">Ad Soyad <span class="req">*</span></label>
                <input id="ad_soyad" name="ad_soyad" type="text" required maxlength="120"
                       autocomplete="name" placeholder="Adınız Soyadınız"
                       value="<?= e($form['ad_soyad']) ?>">
            </div>

            <div class="reg-field">
                <label for="kullanici_adi">Kullanıcı Adı <span class="req">*</span></label>
                <input id="kullanici_adi" name="kullanici_adi" type="text" required maxlength="60"
                       autocomplete="username" autocapitalize="none" spellcheck="false"
                       placeholder="Örn: ahmet.servis"
                       value="<?= e($form['kullanici_adi']) ?>">
                <div class="reg-hint">Sisteme bu kullanıcı adıyla giriş yapacaksınız (küçük harf, rakam, nokta).</div>
            </div>

            <div class="reg-field">
                <label for="telefon">Telefon</label>
                <input id="telefon" name="telefon" type="tel" maxlength="30"
                       autocomplete="tel" placeholder="05xx xxx xx xx"
                       value="<?= e($form['telefon']) ?>">
            </div>

            <div class="reg-field">
                <label for="sifre">Şifre <span class="req">*</span></label>
                <input id="sifre" name="sifre" type="password" required autocomplete="new-password"
                       placeholder="En az 8 karakter (harf + rakam)">
            </div>

            <div class="reg-field">
                <label for="sifre_tekrar">Şifre Tekrar <span class="req">*</span></label>
                <input id="sifre_tekrar" name="sifre_tekrar" type="password" required autocomplete="new-password"
                       placeholder="Şifrenizi tekrar yazın">
            </div>

            <button class="reg-btn" type="submit">Üye Ol ve Başla</button>
        </form>

        <div class="reg-links">
            <div class="reg-login-link">
                Zaten hesabınız var mı? <a href="login.php">Giriş Yap</a>
            </div>
            <button type="button" class="pwa-auth-btn" data-pwa-install>
                📲 Mobil Uygulamayı İndir
            </button>
        </div>
    <?php endif; ?>
</main>

<?php require __DIR__ . '/includes/pwa_modal.php'; ?>
<script src="assets/js/app.js?v=3"></script>
<script>
if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
        navigator.serviceWorker.register('sw.js').catch(function () {});
    });
}
</script>
</body>
</html>
