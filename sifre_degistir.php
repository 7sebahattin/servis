<?php
declare(strict_types=1);

/**
 * Giriş yapmış kullanıcılar için şifre değiştirme sayfası.
 */

require_once __DIR__ . '/includes/bootstrap.php';

$kullanici = giris_zorunlu(false);
$uygulamaAdi = ayar_getir('uygulama_adi', 'Servis Takip');
$hata = '';
$basari = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_zorunlu(false);
    $mevcut = (string)($_POST['mevcut_sifre'] ?? '');
    $yeni = (string)($_POST['yeni_sifre'] ?? '');
    $tekrar = (string)($_POST['yeni_sifre_tekrar'] ?? '');

    if ($mevcut === '' || $yeni === '' || $tekrar === '') {
        $hata = 'Lütfen tüm şifre alanlarını doldurun.';
    } elseif (!hash_equals($yeni, $tekrar)) {
        $hata = 'Yeni şifre ve tekrarı birbiriyle eşleşmiyor.';
    } else {
        $sonuc = sifre_degistir((int)$kullanici['id'], $mevcut, $yeni);
        if ($sonuc['ok']) {
            $basari = (string)$sonuc['mesaj'];
        } else {
            $hata = (string)$sonuc['mesaj'];
        }
    }
}
?>
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#1e3a8a">
    <title>Şifre Değiştir — <?= e($uygulamaAdi) ?></title>
    <link rel="stylesheet" href="assets/css/app.css">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #f1f5f9;
            color: #0f172a;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px 16px;
        }
        .pw-card {
            width: 100%;
            max-width: 420px;
            background: #fff;
            border-radius: 22px;
            padding: 26px 22px;
            box-shadow: 0 16px 40px rgba(15, 23, 42, .08);
        }
        .pw-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 18px;
        }
        .pw-head h1 { font-size: 20px; margin: 0; }
        .pw-back {
            font-size: 13.5px;
            font-weight: 600;
            color: #1d4ed8;
            text-decoration: none;
            padding: 8px 12px;
            background: #eff6ff;
            border-radius: 10px;
        }
        .pw-user {
            font-size: 13px;
            color: #475569;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 10px 12px;
            margin-bottom: 16px;
        }
        .pw-alert {
            padding: 12px 14px;
            border-radius: 12px;
            font-size: 13.5px;
            margin-bottom: 16px;
            background: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }
        .pw-alert.ok {
            background: #f0fdf4;
            color: #166534;
            border-color: #bbf7d0;
        }
        .pw-field { margin-bottom: 14px; }
        .pw-field label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 6px;
            color: #1e293b;
        }
        .pw-field input {
            width: 100%;
            height: 46px;
            padding: 0 14px;
            border: 1.5px solid #cbd5e1;
            border-radius: 12px;
            font-size: 15px;
            background: #f8fafc;
        }
        .pw-field input:focus {
            outline: none;
            background: #fff;
            border-color: #1d4ed8;
            box-shadow: 0 0 0 4px rgba(37, 99, 235, .14);
        }
        .pw-hint { font-size: 12px; color: #64748b; margin-top: 5px; }
        .pw-btn {
            width: 100%;
            height: 48px;
            border: 0;
            border-radius: 13px;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #fff;
            font-size: 15.5px;
            font-weight: 700;
            cursor: pointer;
            margin-top: 6px;
            box-shadow: 0 10px 22px rgba(29, 78, 216, .24);
        }
    </style>
</head>
<body>
<main class="pw-card">
    <div class="pw-head">
        <h1>Şifre Değiştir</h1>
        <a class="pw-back" href="index.php">← Ana Sayfa</a>
    </div>

    <div class="pw-user">
        <strong><?= e((string)$kullanici['ad_soyad']) ?></strong> · <?= e((string)$kullanici['kullanici_adi']) ?>
        <br><span style="color:#64748b;"><?= e((string)$kullanici['rol_ad']) ?></span>
    </div>

    <?php if ($hata !== ''): ?>
        <div class="pw-alert" role="alert"><?= e($hata) ?></div>
    <?php endif; ?>

    <?php if ($basari !== ''): ?>
        <div class="pw-alert ok" role="status"><?= e($basari) ?></div>
    <?php endif; ?>

    <form method="post" action="sifre_degistir.php">
        <?= csrf_input() ?>

        <div class="pw-field">
            <label for="mevcut_sifre">Mevcut Şifre</label>
            <input id="mevcut_sifre" name="mevcut_sifre" type="password" required autocomplete="current-password">
        </div>

        <div class="pw-field">
            <label for="yeni_sifre">Yeni Şifre</label>
            <input id="yeni_sifre" name="yeni_sifre" type="password" required minlength="8" autocomplete="new-password">
            <div class="pw-hint">En az 8 karakter, en az bir harf ve bir rakam içermelidir.</div>
        </div>

        <div class="pw-field">
            <label for="yeni_sifre_tekrar">Yeni Şifre Tekrar</label>
            <input id="yeni_sifre_tekrar" name="yeni_sifre_tekrar" type="password" required minlength="8" autocomplete="new-password">
        </div>

        <button class="pw-btn" type="submit">Şifremi Güncelle</button>
    </form>
</main>
</body>
</html>
