<?php
declare(strict_types=1);

/**
 * Ortak alt şablon (mobil bottom tab bar, global WhatsApp görsel paylaşım modalı,
 * toast konteyneri, scriptler ve PWA service worker kaydı).
 */

$aktifMenu = isset($aktifMenu) ? (string)$aktifMenu : 'anasayfa';
$ekScript = isset($ekScript) ? (string)$ekScript : '';
if (!isset($kullanici) || !is_array($kullanici)) {
    $kullanici = aktif_kullanici();
}
$altTanimYetkisi = yetki_var_mi('tanim_yonet', $kullanici)
    || yetki_var_mi('kullanici_yonet', $kullanici)
    || yetki_var_mi('isletme_yonet', $kullanici)
    || yetki_var_mi('denetim_gor', $kullanici);
?>
</main>

<nav class="bottom-nav" aria-label="Alt navigasyon">
    <?php if (yetki_var_mi('ozet_gor', $kullanici)): ?>
        <a href="ozet.php" class="bottom-nav-item <?= $aktifMenu === 'ozet' ? 'active' : '' ?>">
            <img src="assets/icons/ozet.png" alt="" width="28" height="28">
            <span>Özet</span>
        </a>
    <?php else: ?>
        <a href="index.php" class="bottom-nav-item <?= $aktifMenu === 'anasayfa' ? 'active' : '' ?>">
            <img src="assets/icons/logo.png" alt="" width="28" height="28">
            <span>Ana Sayfa</span>
        </a>
    <?php endif; ?>

    <?php if (yetki_var_mi('ogrenci_gor', $kullanici)): ?>
        <a href="ogrenciler.php" class="bottom-nav-item <?= $aktifMenu === 'liste' ? 'active' : '' ?>">
            <img src="assets/icons/liste.png" alt="" width="28" height="28">
            <span>Liste</span>
        </a>
    <?php endif; ?>

    <?php if (yetki_var_mi('tahsilat_ekle', $kullanici)): ?>
        <a href="tahsilat.php" class="bottom-nav-item <?= $aktifMenu === 'tahsilat' ? 'active' : '' ?>">
            <img src="assets/icons/tahsilat.png" alt="" width="28" height="28">
            <span>Tahsilat</span>
        </a>
    <?php endif; ?>

    <?php if (yetki_var_mi('rapor_gor', $kullanici)): ?>
        <a href="raporlar.php" class="bottom-nav-item <?= $aktifMenu === 'rapor' ? 'active' : '' ?>">
            <img src="assets/icons/rapor.png" alt="" width="28" height="28">
            <span>Rapor</span>
        </a>
    <?php endif; ?>

    <?php if ($altTanimYetkisi): ?>
        <a href="tanimlamalar.php" class="bottom-nav-item <?= $aktifMenu === 'tanimlamalar' ? 'active' : '' ?>">
            <img src="assets/icons/tanimlamalar.png" alt="" width="28" height="28">
            <span>Ayarlar</span>
        </a>
    <?php elseif (yetki_var_mi('ogrenci_ekle', $kullanici)): ?>
        <a href="ogrenci_kayit.php" class="bottom-nav-item <?= $aktifMenu === 'kayit' ? 'active' : '' ?>">
            <img src="assets/icons/kayit.png" alt="" width="28" height="28">
            <span>Kayıt</span>
        </a>
    <?php endif; ?>
</nav>

<!-- Global WhatsApp Görsel Paylaşım Önizleme Modalı -->
<div id="paylasModal" class="sheet-backdrop" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="paylasModalTitle">
    <div class="sheet-panel">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 id="paylasModalTitle" class="sheet-title">WhatsApp Görsel Paylaş</h3>
            <button type="button" class="sheet-close" data-close-overlay="paylasModal" aria-label="Kapat">&times;</button>
        </div>
        <div class="sheet-body">
            <div class="paylas-preview-wrap">
                <img id="paylasPreviewImg" class="paylas-preview-img" src="" alt="Görsel önizleme">
            </div>
            <div class="paylas-actions">
                <button type="button" id="paylasShareBtn" class="btn btn-whatsapp btn-lg btn-block">
                    <span>📲</span> WhatsApp'ta Resim Paylaş
                </button>
                <div class="grid-2" style="gap:9px;">
                    <button type="button" id="paylasDownloadBtn" class="btn btn-ghost btn-block">
                        <span>⬇️</span> PNG İndir
                    </button>
                    <button type="button" id="paylasWaTextBtn" class="btn btn-primary btn-block">
                        <span>💬</span> WhatsApp Metin
                    </button>
                </div>
            </div>
            <div id="paylasInfoNote" class="paylas-note" style="display:none;"></div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/pwa_modal.php'; ?>

<div id="toastContainer" class="toast-wrap" aria-live="polite"></div>

<script src="assets/js/app.js?v=3"></script>
<script src="assets/js/whatsapp_paylas.js?v=2"></script>
<?= $ekScript ?>
<script>
if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
        navigator.serviceWorker.register('sw.js').catch(function () {});
    });
}
</script>
</body>
</html>
