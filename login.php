<?php
declare(strict_types=1);

/**
 * Kullanıcı Adı + Şifre ile güvenli giriş ekranı.
 */

require_once __DIR__ . '/includes/bootstrap.php';

$donus = guvenli_donus_url($_GET['donus'] ?? $_POST['donus'] ?? 'index.php');

if (aktif_kullanici() !== null) {
    header('Location: ' . $donus);
    exit;
}

$hata = '';
$kullaniciAdi = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_zorunlu(false);
    $kullaniciAdi = trim((string)($_POST['kullanici_adi'] ?? ''));
    $sifre = (string)($_POST['sifre'] ?? '');

    $sonuc = giris_yap($kullaniciAdi, $sifre);
    if ($sonuc['ok']) {
        header('Location: ' . $donus);
        exit;
    }
    $hata = (string)$sonuc['mesaj'];
}

$uygulamaAdi = ayar_getir('uygulama_adi', 'Servis Takip');
$flashlar = flash_al();
?>
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#1e3a8a">
    <title>Giriş Yap — <?= e($uygulamaAdi) ?></title>
    <link rel="manifest" href="manifest.json">
    <link rel="stylesheet" href="assets/css/app.css">
    <style>
        :root {
            --lg-primary: #1d4ed8;
            --lg-primary-dark: #1e3a8a;
            --lg-text: #0f172a;
            --lg-muted: #64748b;
            --lg-border: #cbd5e1;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: radial-gradient(circle at top, #dbeafe 0%, #f1f5f9 55%, #e2e8f0 100%);
            color: var(--lg-text);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px 16px;
        }
        .login-card {
            width: 100%;
            max-width: 400px;
            background: #ffffff;
            border-radius: 26px;
            padding: 32px 24px 28px;
            box-shadow: 0 22px 54px rgba(15, 23, 42, .12);
            border: 1px solid rgba(255, 255, 255, .95);
        }
        .login-brand { text-align: center; margin-bottom: 24px; }
        .login-logo {
            display: block;
            width: 84px;
            height: 84px;
            object-fit: contain;
            border-radius: 22px;
            background: #eff6ff;
            padding: 8px;
            box-shadow: 0 10px 24px rgba(29, 78, 216, .18);
            margin: 0 auto 14px;
        }
        .login-logo-fallback {
            width: 76px;
            height: 76px;
            margin: 0 auto 14px;
            border-radius: 22px;
            background: linear-gradient(135deg, #2563eb, #1e3a8a);
            color: #fff;
            display: none;
            align-items: center;
            justify-content: center;
            font-size: 36px;
            box-shadow: 0 10px 24px rgba(29, 78, 216, .25);
        }
        .login-brand h1 { font-size: 23px; margin: 0 0 4px; letter-spacing: -.02em; }
        .login-brand p { margin: 0; font-size: 13.5px; color: var(--lg-muted); }
        .login-alert {
            padding: 12px 14px;
            border-radius: 12px;
            font-size: 13.5px;
            line-height: 1.45;
            margin-bottom: 16px;
            background: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }
        .login-alert.basari {
            background: #f0fdf4;
            color: #166534;
            border-color: #bbf7d0;
        }
        .login-field { margin-bottom: 16px; }
        .login-field label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 6px;
        }
        .input-wrap { position: relative; }
        .login-field input {
            width: 100%;
            height: 48px;
            padding: 0 14px;
            border: 1.5px solid var(--lg-border);
            border-radius: 13px;
            font-size: 15.5px;
            color: var(--lg-text);
            background: #f8fafc;
            transition: border-color .15s, box-shadow .15s, background .15s;
        }
        .login-field input[type="password"],
        .login-field input.pw-input { padding-right: 48px; }
        .login-field input:focus {
            outline: none;
            background: #fff;
            border-color: var(--lg-primary);
            box-shadow: 0 0 0 4px rgba(37, 99, 235, .14);
        }
        .pw-toggle {
            position: absolute;
            right: 8px;
            top: 50%;
            transform: translateY(-50%);
            border: 0;
            background: transparent;
            color: #64748b;
            font-size: 13px;
            font-weight: 600;
            padding: 6px 8px;
            cursor: pointer;
            border-radius: 8px;
        }
        .pw-toggle:hover { color: var(--lg-primary); background: #eff6ff; }
        .login-btn {
            width: 100%;
            height: 50px;
            border: 0;
            border-radius: 14px;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #fff;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 12px 24px rgba(29, 78, 216, .28);
            margin-top: 6px;
            transition: transform .1s, background .15s;
        }
        .login-btn:hover { background: linear-gradient(135deg, #1d4ed8, #1e3a8a); }
        .login-btn:active { transform: translateY(1px); }
        .login-footer {
            margin-top: 20px;
            text-align: center;
            font-size: 12px;
            color: var(--lg-muted);
        }
    </style>
</head>
<body>
<main class="login-card">
    <div class="login-brand">
        <img class="login-logo" src="assets/icons/logo.png" alt="<?= e($uygulamaAdi) ?>"
             onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
        <div class="login-logo-fallback" aria-hidden="true">🚌</div>
        <h1><?= e($uygulamaAdi) ?></h1>
        <p>Öğrenci ve Tahsilat Takip Sistemi</p>
    </div>

    <?php foreach ($flashlar as $fl): ?>
        <div class="login-alert <?= e((string)$fl['tur']) ?>"><?= e((string)$fl['mesaj']) ?></div>
    <?php endforeach; ?>

    <?php if ($hata !== ''): ?>
        <div class="login-alert" role="alert"><?= e($hata) ?></div>
    <?php endif; ?>

    <form method="post" action="login.php" novalidate>
        <?= csrf_input() ?>
        <input type="hidden" name="donus" value="<?= e($donus) ?>">

        <div class="login-field">
            <label for="kullanici_adi">Kullanıcı Adı</label>
            <input id="kullanici_adi" name="kullanici_adi" type="text" required
                   autocomplete="username" autocapitalize="none" spellcheck="false" autofocus
                   placeholder="Kullanıcı adınız"
                   value="<?= e($kullaniciAdi) ?>">
        </div>

        <div class="login-field">
            <label for="sifre">Şifre</label>
            <div class="input-wrap">
                <input id="sifre" class="pw-input" name="sifre" type="password" required
                       autocomplete="current-password"
                       placeholder="Şifreniz">
                <button type="button" class="pw-toggle" id="pwToggle" aria-label="Şifreyi göster">Göster</button>
            </div>
        </div>

        <button class="login-btn" type="submit">Giriş Yap</button>
    </form>

    <?php if (uye_kayit_acik_mi()): ?>
        <div style="margin-top:14px;text-align:center;">
            <a href="kayit.php" style="display:flex;align-items:center;justify-content:center;gap:6px;width:100%;height:46px;border-radius:13px;border:1.5px solid #cbd5e1;background:#ffffff;color:#13233A;font-size:14.5px;font-weight:700;text-decoration:none;">
                ✨ Hesabın yok mu? Ücretsiz Üye Ol
            </a>
        </div>
    <?php endif; ?>

    <div style="margin-top:10px;">
        <button type="button" data-pwa-install style="display:flex;align-items:center;justify-content:center;gap:8px;width:100%;height:44px;border-radius:12px;border:1.5px solid #FCD34D;background:#FEF3C7;color:#78350F;font-size:13.5px;font-weight:700;cursor:pointer;">
            📲 Mobil Uygulamayı İndir
        </button>
    </div>

    <div class="login-footer">servis.scai.tr · Güvenli Oturum</div>
</main>
<?php require __DIR__ . '/includes/pwa_modal.php'; ?>
<script src="assets/js/app.js?v=3"></script>
<script>
(function () {
    var btn = document.getElementById('pwToggle');
    var inp = document.getElementById('sifre');
    if (btn && inp) {
        btn.addEventListener('click', function () {
            var gizli = inp.type === 'password';
            inp.type = gizli ? 'text' : 'password';
            btn.textContent = gizli ? 'Gizle' : 'Göster';
            btn.setAttribute('aria-label', gizli ? 'Şifreyi gizle' : 'Şifreyi göster');
        });
    }
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('sw.js').catch(function () {});
        });
    }
})();
</script>
</body>
</html>

