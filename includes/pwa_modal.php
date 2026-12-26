<?php
declare(strict_types=1);

/**
 * Ortak PWA "Uygulamayı İndir / Telefona Kur" kurulum rehberi modalı.
 * Hem oturum açık sayfalarda (layout_alt.php) hem de login.php / kayit.php içinde kullanılır.
 */
$pwaAppAdi = function_exists('ayar_getir') ? ayar_getir('uygulama_adi', 'Servis Takip') : 'Servis Takip';
?>
<div id="uygulamaIndirModal" class="sheet-backdrop" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="uygulamaIndirTitle">
    <div class="sheet-panel">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 id="uygulamaIndirTitle" class="sheet-title">📲 Uygulamayı İndir</h3>
            <button type="button" class="sheet-close" data-close-overlay="uygulamaIndirModal" aria-label="Kapat">&times;</button>
        </div>
        <div class="sheet-body">
            <div style="display:flex;align-items:center;gap:14px;padding:12px 14px;background:#F8FAFD;border:1px solid #E4EAF2;border-radius:16px;margin-bottom:14px;">
                <img src="assets/icons/logo.png" alt="<?= e($pwaAppAdi) ?>" width="54" height="54" style="border-radius:14px;flex-shrink:0;">
                <div>
                    <strong style="display:block;font-size:15.5px;color:#13233A;"><?= e($pwaAppAdi) ?></strong>
                    <span style="font-size:12.5px;color:#5B6B82;">Ana ekranınıza ekleyin, mobil uygulama gibi tam ekran ve hızlı kullanın.</span>
                </div>
            </div>

            <div id="pwaDirectWrap" style="display:none;margin-bottom:14px;">
                <button type="button" id="pwaDirectInstallBtn" class="btn btn-success btn-lg btn-block">
                    ⬇️ Şimdi Telefona Yükle
                </button>
            </div>

            <div id="pwaInstalledBox" class="alert alert-success" style="display:none;margin-bottom:14px;">
                ✅ Uygulama cihazınızda zaten kurulu görünüyor.
            </div>

            <div id="pwaIosGuide" style="padding:14px;border-radius:14px;border:1px solid #E4EAF2;background:#FFFFFF;margin-bottom:10px;">
                <strong style="display:block;font-size:14px;color:#13233A;margin-bottom:8px;">🍎 iPhone / iPad (Safari)</strong>
                <ol style="margin:0;padding-left:20px;font-size:13px;color:#334155;line-height:1.65;">
                    <li>Safari alt menüsündeki <strong>Paylaş (⬆️)</strong> simgesine dokunun.</li>
                    <li>Aşağı kaydırıp <strong>“Ana Ekrana Ekle”</strong> seçeneğine dokunun.</li>
                    <li>Sağ üstteki <strong>“Ekle”</strong> butonuna basın.</li>
                </ol>
            </div>

            <div id="pwaAndroidGuide" style="padding:14px;border-radius:14px;border:1px solid #E4EAF2;background:#FFFFFF;margin-bottom:10px;">
                <strong style="display:block;font-size:14px;color:#13233A;margin-bottom:8px;">🤖 Android (Chrome)</strong>
                <ol style="margin:0;padding-left:20px;font-size:13px;color:#334155;line-height:1.65;">
                    <li>Sağ üstteki <strong>üç nokta (⋮)</strong> menüsüne dokunun.</li>
                    <li><strong>“Uygulamayı yükle”</strong> veya <strong>“Ana ekrana ekle”</strong> seçeneğine dokunun.</li>
                    <li>Açılan pencerede <strong>“Yükle”</strong> butonunu onaylayın.</li>
                </ol>
            </div>

            <div id="pwaDesktopGuide" style="padding:14px;border-radius:14px;border:1px solid #E4EAF2;background:#FFFFFF;">
                <strong style="display:block;font-size:14px;color:#13233A;margin-bottom:8px;">💻 Bilgisayar (Chrome / Edge)</strong>
                <p style="margin:0;font-size:13px;color:#334155;line-height:1.55;">
                    Adres çubuğunun sağındaki <strong>Yükle (⊕)</strong> simgesine tıklayarak masaüstü uygulaması olarak kurabilirsiniz.
                </p>
            </div>
        </div>
    </div>
</div>
