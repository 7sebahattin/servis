<?php
declare(strict_types=1);

/**
 * Veri Kontrolü — yanlış veya şüpheli kayıtları listeler, HİÇBİR ŞEYİ DEĞİŞTİRMEZ.
 * - Web: Süper Yönetici oturumu ile veri_kontrol.php
 * - CLI: php veri_kontrol.php   (kesin hata bulunursa çıkış kodu 2)
 */

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/veri_kontrol_servis.php';

$cli = PHP_SAPI === 'cli';
if (!$cli) {
    $kullanici = giris_zorunlu(false);
    if (!super_admin_mi($kullanici)) {
        http_response_code(403);
        exit('Bu sayfayı yalnızca Süper Yönetici açabilir.');
    }
}

$hata = null;
$kontroller = [];
try {
    $kontroller = veri_kontrol_calistir();
} catch (Throwable $e) {
    error_log('[veri_kontrol] ' . $e->getMessage());
    $hata = $cli || app_debug_mi() ? $e->getMessage() : 'Kontrol tamamlanamadı. Ayrıntı sunucu hata günlüğünde.';
}

$toplam = ['hata' => 0, 'uyari' => 0];
foreach ($kontroller as $k) {
    $toplam[$k['seviye']] += count($k['satirlar']);
}

if ($cli) {
    if ($hata !== null) {
        fwrite(STDERR, 'HATA: ' . $hata . PHP_EOL);
        exit(1);
    }
    foreach ($kontroller as $k) {
        echo PHP_EOL . ($k['satirlar'] ? ($k['seviye'] === 'hata' ? '[HATA] ' : '[KONTROL] ') : '[TEMİZ] ')
            . $k['baslik'] . ': ' . count($k['satirlar']) . PHP_EOL;
        if ($k['satirlar']) {
            echo '  ' . implode(' | ', $k['sutunlar']) . PHP_EOL;
            foreach ($k['satirlar'] as $s) {
                echo '  ' . implode(' | ', $s) . PHP_EOL;
            }
        }
    }
    echo PHP_EOL . "Kesin hata: {$toplam['hata']} · Kontrol edilecek: {$toplam['uyari']} · Hiçbir kayıt değiştirilmedi." . PHP_EOL;
    exit($toplam['hata'] > 0 ? 2 : 0);
}

$sayfaBaslik = 'Veri Kontrolü';
$aktifMenu = 'tanimlamalar';
require __DIR__ . '/includes/layout_ust.php';
?>
<div class="page-head">
    <div class="page-head-left">
        <a href="tanimlamalar.php" class="back-btn" aria-label="Tanımlamalar">←</a>
        <div>
            <h1 class="page-title">Veri Kontrolü</h1>
            <div class="text-sm text-muted">Tüm işletmeler · <?= e(vk_tarih(db_now())) ?></div>
        </div>
    </div>
    <button type="button" class="btn btn-ghost no-print" onclick="window.print()">Yazdır</button>
</div>

<?php if ($hata !== null): ?>
    <div class="alert alert-danger"><div><?= e($hata) ?></div></div>
<?php else: ?>
    <div class="alert <?= $toplam['hata'] > 0 ? 'alert-danger' : ($toplam['uyari'] > 0 ? 'alert-warning' : 'alert-success') ?>">
        <div>
            <strong><?= $toplam['hata'] ?> kesin hata, <?= $toplam['uyari'] ?> kontrol edilecek kayıt.</strong>
            Bu sayfa yalnızca listeler, hiçbir kaydı değiştirmez.
        </div>
    </div>

    <?php foreach ($kontroller as $k): $sayi = count($k['satirlar']); ?>
        <section class="card" id="kontrol-<?= e($k['kod']) ?>">
            <div class="card-header">
                <h2 class="card-title"><?= e($k['baslik']) ?></h2>
                <span class="badge <?= $sayi === 0 ? 'badge-success' : ($k['seviye'] === 'hata' ? 'badge-danger' : 'badge-warning') ?>">
                    <?= $sayi === 0 ? 'Temiz' : $sayi . ($k['seviye'] === 'hata' ? ' hata' : ' kayıt') ?>
                </span>
            </div>
            <?php if ($sayi > 0): ?>
                <div class="card-body">
                    <p class="text-sm text-muted mb-1"><?= e($k['aciklama']) ?></p>
                    <p class="text-sm mb-2"><strong>Ne yapmalı:</strong> <?= e($k['oneri']) ?></p>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead><tr><?php foreach ($k['sutunlar'] as $s): ?><th><?= e($s) ?></th><?php endforeach; ?></tr></thead>
                            <tbody>
                            <?php foreach ($k['satirlar'] as $satir): ?>
                                <tr><?php foreach ($satir as $h): ?><td><?= e((string)$h) ?></td><?php endforeach; ?></tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
<?php endif; ?>
<?php require __DIR__ . '/includes/layout_alt.php'; ?>
