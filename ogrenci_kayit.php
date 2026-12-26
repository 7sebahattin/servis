<?php
declare(strict_types=1);

/**
 * Öğrenci Kayıt & Düzenleme Sayfası
 */

require_once __DIR__ . '/includes/bootstrap.php';

$kullanici = giris_zorunlu(false);
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$duzenlemeModu = $id > 0;

if ($duzenlemeModu) {
    yetki_zorunlu('ogrenci_duzenle', false);
} else {
    yetki_zorunlu('ogrenci_ekle', false);
}

$ogrenci = null;
if ($duzenlemeModu) {
    $ogrenci = ogrenci_getir($id);
}

$superAdmin = super_admin_mi($kullanici);
$aktifIsletmeId = aktif_isletme_id();
$isletmeler = $superAdmin ? isletme_listele(true) : [];
// Öğrencinin işletmesi pasifse listede yoktur; eklenmezse form öğrenciyi başka işletmeye taşır
if ($superAdmin && $ogrenci && !in_array((int)$ogrenci['isletme_id'], array_column($isletmeler, 'id'), true)) {
    $ogrenciIsletme = isletme_bilgisi((int)$ogrenci['isletme_id']);
    $ogrenciIsletme['ad'] .= ' (Pasif)';
    $isletmeler[] = $ogrenciIsletme;
}
$hedefAyarIsletme = $ogrenci
    ? (int)$ogrenci['isletme_id']
    : (($aktifIsletmeId !== null && $aktifIsletmeId > 0) ? $aktifIsletmeId : 0);

$aktifIsletmeBilgi = isletme_bilgisi($hedefAyarIsletme > 0 ? $hedefAyarIsletme : null);
$paraBirimi = (string)($ogrenci['para_birimi'] ?? $aktifIsletmeBilgi['para_birimi'] ?? '₺');

$varsayilanUcret = ayar_getir('varsayilan_aylik_ucret', '', $hedefAyarIsletme);
$varsayilanBas = ayar_getir('varsayilan_donem_baslangic', '2026-09-01', $hedefAyarIsletme);
$varsayilanBit = ayar_getir('varsayilan_donem_bitis', '2027-06-30', $hedefAyarIsletme);

$donemSablonlari = tanim_listele('donem_sablonu', $hedefAyarIsletme > 0 ? $hedefAyarIsletme : null);
$okullar = tanim_listele('okul', $hedefAyarIsletme > 0 ? $hedefAyarIsletme : null);
$guzergahlar = tanim_listele('guzergah', $hedefAyarIsletme > 0 ? $hedefAyarIsletme : null);
$araclar = tanim_listele('arac_plaka', $hedefAyarIsletme > 0 ? $hedefAyarIsletme : null);

$form = [
    'id' => $ogrenci ? (int)$ogrenci['id'] : 0,
    'isletme_id' => $ogrenci ? (int)$ogrenci['isletme_id'] : (($aktifIsletmeId && $aktifIsletmeId > 0) ? $aktifIsletmeId : (count($isletmeler) === 1 ? (int)$isletmeler[0]['id'] : 0)),
    'ad_soyad' => $ogrenci ? (string)$ogrenci['ad_soyad'] : '',
    'telefon' => $ogrenci ? (string)$ogrenci['telefon'] : '',
    'aylik_ucret' => $ogrenci
        ? number_format((float)$ogrenci['aylik_ucret'], 2, ',', '')
        : (sayi_parse($varsayilanUcret) > 0 ? number_format(sayi_parse($varsayilanUcret), 2, ',', '') : ''),
    'donem_baslangic' => $ogrenci ? (string)$ogrenci['donem_baslangic'] : $varsayilanBas,
    'donem_bitis' => $ogrenci ? (string)$ogrenci['donem_bitis'] : $varsayilanBit,
    'veli_ad_soyad' => $ogrenci ? (string)$ogrenci['veli_ad_soyad'] : '',
    'veli_telefon' => $ogrenci ? (string)$ogrenci['veli_telefon'] : '',
    'okul_id' => $ogrenci && $ogrenci['okul_id'] !== null ? (int)$ogrenci['okul_id'] : 0,
    'guzergah_id' => $ogrenci && $ogrenci['guzergah_id'] !== null ? (int)$ogrenci['guzergah_id'] : 0,
    'arac_id' => $ogrenci && $ogrenci['arac_id'] !== null ? (int)$ogrenci['arac_id'] : 0,
    'adres' => $ogrenci ? (string)$ogrenci['adres'] : '',
    'notlar' => $ogrenci ? (string)($ogrenci['notlar'] ?? '') : '',
    'aktif' => $ogrenci ? (int)$ogrenci['aktif'] : 1,
];

$sayfaBaslik = $duzenlemeModu ? 'Öğrenci Düzenle' : 'Öğrenci Kayıt';
$aktifMenu = 'kayit';
require __DIR__ . '/includes/layout_ust.php';
?>

<div class="page-head">
    <div class="page-head-left">
        <a href="<?= $duzenlemeModu ? 'ogrenciler.php' : 'index.php' ?>" class="back-btn" aria-label="Geri">←</a>
        <img class="page-head-icon icon-3d" src="assets/icons/kayit.png" alt="">
        <div>
            <h1 class="page-title"><?= e($sayfaBaslik) ?></h1>
            <p class="page-subtitle"><?= $duzenlemeModu ? 'Bilgileri güncelleyin; ödenmemiş aylar otomatik eşitlenir.' : 'Dönem tarihlerine göre aylık borçlar otomatik oluşturulur.' ?></p>
        </div>
    </div>
</div>

<?php if ($duzenlemeModu && !$ogrenci): ?>
    <div class="card">
        <div class="empty-state">
            <div class="empty-state-ico">🔎</div>
            <h3>Öğrenci bulunamadı</h3>
            <p>Bu öğrenci silinmiş olabilir veya erişim yetkiniz bulunmayabilir.</p>
            <a href="ogrenciler.php" class="btn btn-primary">Öğrenci Listesine Dön</a>
        </div>
    </div>
<?php else: ?>
    <form id="ogrenciForm" novalidate>
        <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">

        <section class="card">
            <div class="card-header">
                <h2 class="card-title">Temel Öğrenci & Dönem Bilgileri</h2>
                <span class="badge badge-warning">* Zorunlu Alan</span>
            </div>
            <div class="card-body">
                <?php if ($superAdmin && count($isletmeler) > 1): ?>
                    <div class="form-group">
                        <label class="form-label" for="isletme_id">İşletme <span class="req">*</span></label>
                        <select id="isletme_id" name="isletme_id" class="form-control" required <?= ($duzenlemeModu && !empty($ogrenci['tahsilatlar'])) ? 'disabled' : '' ?>>
                            <option value="">İşletme seçiniz…</option>
                            <?php foreach ($isletmeler as $isl): ?>
                                <option value="<?= (int)$isl['id'] ?>" <?= $form['isletme_id'] === (int)$isl['id'] ? 'selected' : '' ?>>
                                    <?= e((string)$isl['ad']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($duzenlemeModu && !empty($ogrenci['tahsilatlar'])): ?>
                            <div class="form-hint">Tahsilat geçmişi bulunan öğrencinin işletmesi değiştirilemez.</div>
                        <?php endif; ?>
                    </div>
                <?php elseif ($superAdmin && count($isletmeler) === 1): ?>
                    <input type="hidden" name="isletme_id" value="<?= (int)$isletmeler[0]['id'] ?>">
                <?php endif; ?>

                <div class="grid-2">
                    <div class="form-group">
                        <label class="form-label" for="ad_soyad">Ad Soyad <span class="req">*</span></label>
                        <input id="ad_soyad" name="ad_soyad" type="text" class="form-control" required
                               placeholder="Örn: Zeynep Kaya" value="<?= e($form['ad_soyad']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="telefon">Telefon</label>
                        <input id="telefon" name="telefon" type="tel" class="form-control" inputmode="tel"
                               placeholder="05XX XXX XX XX" value="<?= e($form['telefon']) ?>">
                    </div>
                </div>

                <div class="grid-3">
                    <div class="form-group">
                        <label class="form-label" for="aylik_ucret">Aylık Ücret (<?= e($paraBirimi) ?>) <span class="req">*</span></label>
                        <input id="aylik_ucret" name="aylik_ucret" type="text" inputmode="decimal"
                               class="form-control tabular" required placeholder="2500"
                               value="<?= e($form['aylik_ucret']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="donem_baslangic">Dönem Başlangıç Tarihi <span class="req">*</span></label>
                        <input id="donem_baslangic" name="donem_baslangic" type="date" class="form-control" required
                               value="<?= e($form['donem_baslangic']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="donem_bitis">Dönem Bitiş Tarihi <span class="req">*</span></label>
                        <input id="donem_bitis" name="donem_bitis" type="date" class="form-control" required
                               value="<?= e($form['donem_bitis']) ?>">
                    </div>
                </div>

                <?php if ($duzenlemeModu): ?>
                    <div id="ucretAyKutu" class="form-group" style="display:none;">
                        <label class="form-label" for="ucret_gecerli_ay">Yeni Ücret Hangi Aydan Başlasın?</label>
                        <select id="ucret_gecerli_ay" class="form-control" data-bu-ay="<?= e(date('Y-m')) ?>"></select>
                        <div class="form-hint">Önceki aylar, tutarı elle girilmiş aylar ve ödeme alınmış aylar değişmez.</div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($donemSablonlari)): ?>
                    <div class="form-group">
                        <div class="form-label">Hızlı Dönem Şablonu</div>
                        <div class="pill-row wrap">
                            <?php foreach ($donemSablonlari as $sab): ?>
                                <?php
                                $sBas = (string)($sab['deger']['baslangic'] ?? '');
                                $sBit = (string)($sab['deger']['bitis'] ?? '');
                                if ($sBas === '' || $sBit === '') continue;
                                ?>
                                <button type="button" class="pill amber js-donem-chip"
                                        data-bas="<?= e($sBas) ?>" data-bit="<?= e($sBit) ?>">
                                    📅 <?= e((string)$sab['ad']) ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div id="canliHesapBanner" class="calc-banner" role="status" aria-live="polite">
                    <span style="font-size:20px;">🧮</span>
                    <span id="canliHesapText">Tarih aralığı ve aylık ücret girildiğinde otomatik borç özeti burada görünür.</span>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label class="form-label" for="veli_ad_soyad">Veli Adı Soyadı</label>
                        <input id="veli_ad_soyad" name="veli_ad_soyad" type="text" class="form-control"
                               placeholder="Örn: Ahmet Kaya" value="<?= e($form['veli_ad_soyad']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="veli_telefon">Veli Telefon (WhatsApp)</label>
                        <input id="veli_telefon" name="veli_telefon" type="tel" class="form-control" inputmode="tel"
                               placeholder="05XX XXX XX XX" value="<?= e($form['veli_telefon']) ?>">
                    </div>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <h2 class="card-title">Ek Bilgiler (İsteğe Bağlı)</h2>
            </div>
            <div class="card-body">
                <div class="grid-3">
                    <div class="form-group">
                        <label class="form-label" for="okul_id">Okul</label>
                        <select id="okul_id" name="okul_id" class="form-control">
                            <option value="">Seçilmedi</option>
                            <?php foreach ($okullar as $ok): ?>
                                <option value="<?= (int)$ok['id'] ?>" <?= $form['okul_id'] === (int)$ok['id'] ? 'selected' : '' ?>>
                                    <?= e((string)$ok['ad']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="guzergah_id">Güzergâh</label>
                        <select id="guzergah_id" name="guzergah_id" class="form-control">
                            <option value="">Seçilmedi</option>
                            <?php foreach ($guzergahlar as $gz): ?>
                                <option value="<?= (int)$gz['id'] ?>" <?= $form['guzergah_id'] === (int)$gz['id'] ? 'selected' : '' ?>>
                                    <?= e((string)$gz['ad']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="arac_id">Servis Aracı / Plaka</label>
                        <select id="arac_id" name="arac_id" class="form-control">
                            <option value="">Seçilmedi</option>
                            <?php foreach ($araclar as $ar): ?>
                                <option value="<?= (int)$ar['id'] ?>" <?= $form['arac_id'] === (int)$ar['id'] ? 'selected' : '' ?>>
                                    <?= e((string)$ar['ad']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="adres">Adres</label>
                    <input id="adres" name="adres" type="text" class="form-control"
                           placeholder="Mahalle, sokak, bina / durak bilgisi" value="<?= e($form['adres']) ?>">
                </div>

                <div class="form-group">
                    <label class="form-label" for="notlar">Notlar</label>
                    <textarea id="notlar" name="notlar" class="form-control" placeholder="Özel servis veya ödeme notu…"><?= e($form['notlar']) ?></textarea>
                </div>

                <?php if ($duzenlemeModu): ?>
                    <div class="form-group">
                        <label class="form-check">
                            <input type="checkbox" id="aktif" name="aktif" value="1" <?= $form['aktif'] === 1 ? 'checked' : '' ?>>
                            <span>Öğrenci Aktif</span>
                        </label>
                    </div>
                <?php endif; ?>

                <div class="row-wrap mt-2" style="gap:10px;">
                    <button type="submit" id="kaydetBtn" class="btn btn-primary btn-lg" style="flex:1;min-width:200px;">
                        <?= $duzenlemeModu ? '💾 Değişiklikleri Kaydet' : '✅ Öğrenciyi Kaydet' ?>
                    </button>
                    <a href="<?= $duzenlemeModu ? 'ogrenciler.php' : 'index.php' ?>" class="btn btn-ghost btn-lg">Vazgeç</a>
                </div>
            </div>
        </section>
    </form>

    <!-- Kayıt Başarı Modalı -->
    <div id="kayitBasariModal" class="modal-backdrop" aria-hidden="true" role="dialog" aria-modal="true">
        <div class="modal-box">
            <div class="modal-header">
                <h3>✅ İşlem Başarılı</h3>
                <button type="button" class="sheet-close" data-close-overlay="kayitBasariModal" aria-label="Kapat">&times;</button>
            </div>
            <div class="modal-body">
                <p id="kayitBasariMetin" style="margin:0 0 14px;font-size:14.5px;color:var(--text-2);"></p>
                <div class="stack-sm">
                    <?php if (yetki_var_mi('tahsilat_ekle', $kullanici)): ?>
                        <a id="basariTahsilatLink" href="tahsilat.php" class="btn btn-success btn-block">💰 Tahsilat Gir</a>
                    <?php endif; ?>
                    <a href="ogrenciler.php" class="btn btn-primary btn-block">📋 Öğrenci Listesine Git</a>
                    <a href="ogrenci_kayit.php" class="btn btn-ghost btn-block">➕ Yeni Öğrenci Ekle</a>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php
if (!$duzenlemeModu || $ogrenci):
    $paraJs = json_encode($paraBirimi, JSON_UNESCAPED_UNICODE);
    $duzenleJs = $duzenlemeModu ? 'true' : 'false';
    $ekScript = <<<HTML
<script>
(function () {
    var paraBirimi = {$paraJs};
    var duzenlemeModu = {$duzenleJs};
    var form = document.getElementById('ogrenciForm');
    if (!form) return;

    var basEl = document.getElementById('donem_baslangic');
    var bitEl = document.getElementById('donem_bitis');
    var ucretEl = document.getElementById('aylik_ucret');
    var ucretAyKutu = document.getElementById('ucretAyKutu');
    var ucretAyEl = document.getElementById('ucret_gecerli_ay');
    var ilkUcret = ServisApp.tutarCoz(ucretEl.value);

    function ucretDegistiMi() {
        var u = ServisApp.tutarCoz(ucretEl.value);
        return !!ucretAyEl && u !== null && u !== ilkUcret;
    }

    // Ücret değiştiyse yeni ücretin hangi aydan başlayacağını sor (varsayılan: bu ay)
    function guncelleUcretAy() {
        if (!ucretAyEl) return;
        ucretAyKutu.style.display = ucretDegistiMi() ? '' : 'none';
        var n = aySayisiHesapla(basEl.value, bitEl.value);
        if (n <= 0) return;
        var y = parseInt(basEl.value.slice(0, 4), 10), m = parseInt(basEl.value.slice(5, 7), 10);
        var anahtar = y + '-' + m + '-' + n;
        if (ucretAyEl.getAttribute('data-aralik') === anahtar) return;
        var secili = ucretAyEl.value || ucretAyEl.getAttribute('data-bu-ay');
        var aylar = [];
        for (var i = 0; i < n; i++) {
            var t = new Date(y, m - 1 + i, 1);
            aylar.push({
                val: t.getFullYear() + '-' + String(t.getMonth() + 1).padStart(2, '0'),
                ad: t.toLocaleDateString('tr-TR', { month: 'long', year: 'numeric' })
            });
        }
        ucretAyEl.innerHTML = aylar.map(function (a) {
            return '<option value="' + a.val + '">' + a.ad + '</option>';
        }).join('');
        var ilk = aylar[0].val, son = aylar[n - 1].val;
        ucretAyEl.value = secili < ilk ? ilk : (secili > son ? son : secili);
        ucretAyEl.setAttribute('data-aralik', anahtar);
    }
    var bannerText = document.getElementById('canliHesapText');
    var kaydetBtn = document.getElementById('kaydetBtn');

    function aySayisiHesapla(bas, bit) {
        if (!bas || !bit) return 0;
        var m1 = bas.match(/^(\d{4})-(\d{2})-/);
        var m2 = bit.match(/^(\d{4})-(\d{2})-/);
        if (!m1 || !m2) return 0;
        var a1 = parseInt(m1[1], 10) * 12 + (parseInt(m1[2], 10) - 1);
        var a2 = parseInt(m2[1], 10) * 12 + (parseInt(m2[2], 10) - 1);
        if (a2 < a1) return -1;
        return Math.min(60, a2 - a1 + 1);
    }

    function guncelleHesap() {
        guncelleUcretAy();
        var aySayisi = aySayisiHesapla(basEl.value, bitEl.value);
        var ucret = ServisApp.tutarCoz(ucretEl.value);
        if (aySayisi === -1) {
            bannerText.innerHTML = '<strong style="color:var(--danger);">Bitiş tarihi başlangıç tarihinden önce olamaz!</strong>';
            return;
        }
        if (aySayisi <= 0) {
            bannerText.textContent = 'Geçerli bir başlangıç ve bitiş tarihi seçin.';
            return;
        }
        if (ucret === null) {
            bannerText.innerHTML = '<strong>' + aySayisi + ' ay</strong> borçlandırılacak. '
                + (ucretEl.value.trim() === ''
                    ? 'Aylık ücreti girin.'
                    : '<strong style="color:var(--danger);">Aylık ücret anlaşılamadı. Örnek: 2500 veya 2.500,50</strong>');
            return;
        }
        if (ucretDegistiMi()) {
            bannerText.innerHTML = 'Yeni ücret <strong>' + ServisApp.para(ucret, paraBirimi) + '</strong>, <strong>'
                + ServisApp.esc(ucretAyEl.options[ucretAyEl.selectedIndex].text) + '</strong> ayından itibaren uygulanacak.';
            return;
        }
        var toplam = aySayisi * ucret;
        bannerText.innerHTML = 'Bu tarih aralığında <strong>' + aySayisi + ' ay</strong> otomatik borçlandırılacak '
            + '(Toplam: <strong>' + ServisApp.para(toplam, paraBirimi) + '</strong>)';
    }

    [basEl, bitEl, ucretEl].concat(ucretAyEl ? [ucretAyEl] : []).forEach(function (el) {
        el.addEventListener('input', guncelleHesap);
        el.addEventListener('change', guncelleHesap);
    });
    guncelleHesap();

    document.querySelectorAll('.js-donem-chip').forEach(function (chip) {
        chip.addEventListener('click', function () {
            basEl.value = chip.getAttribute('data-bas') || '';
            bitEl.value = chip.getAttribute('data-bit') || '';
            guncelleHesap();
            ServisApp.toast('Dönem tarihleri dolduruldu.', 'info', 2000);
        });
    });

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        var ad = form.ad_soyad.value.trim();
        if (!ad) {
            ServisApp.toast('Öğrenci adı soyadı zorunludur.', 'warning');
            form.ad_soyad.focus();
            return;
        }
        var ay = aySayisiHesapla(basEl.value, bitEl.value);
        if (ay <= 0) {
            ServisApp.toast('Lütfen geçerli bir dönem tarih aralığı seçin.', 'warning');
            return;
        }
        var ucret = ServisApp.tutarCoz(ucretEl.value);
        if (ucret === null) {
            ServisApp.toast(ucretEl.value.trim() === ''
                ? 'Aylık ücret zorunludur. Ücretsiz öğrenci için 0 yazın.'
                : 'Aylık ücret anlaşılamadı. Örnek: 2500 veya 2.500,50', 'warning');
            ucretEl.focus();
            return;
        }
        var payload = {
            islem: 'kaydet',
            id: parseInt(form.id.value || '0', 10) || 0,
            ad_soyad: ad,
            telefon: form.telefon.value.trim(),
            aylik_ucret: ucret,
            donem_baslangic: basEl.value,
            donem_bitis: bitEl.value,
            veli_ad_soyad: form.veli_ad_soyad.value.trim(),
            veli_telefon: form.veli_telefon.value.trim(),
            okul_id: form.okul_id.value,
            guzergah_id: form.guzergah_id.value,
            arac_id: form.arac_id.value,
            adres: form.adres.value.trim(),
            notlar: form.notlar.value.trim()
        };
        if (form.isletme_id) {
            payload.isletme_id = form.isletme_id.value;
        }
        if (ucretDegistiMi()) {
            payload.ucret_gecerli_ay = ucretAyEl.value;
        }
        if (duzenlemeModu && form.aktif) {
            payload.aktif = form.aktif.checked ? 1 : 0;
        }

        kaydetBtn.disabled = true;
        var eskiYazi = kaydetBtn.textContent;
        kaydetBtn.textContent = 'Kaydediliyor…';
        try {
            var res = await ServisApp.api('api/ogrenciler.php', {
                method: 'POST',
                body: payload
            });
            var ogr = res.veri || {};
            ServisApp.toast(res.mesaj || 'Öğrenci kaydedildi.', 'success');
            var metinEl = document.getElementById('kayitBasariMetin');
            if (metinEl) {
                metinEl.innerHTML = '<strong>' + ServisApp.esc(ogr.ad_soyad || ad) + '</strong> '
                    + (duzenlemeModu ? 'güncellendi.' : 'kaydedildi.')
                    + '<br>Toplam Dönem: <strong>' + (ogr.toplam_ay_sayisi || ay) + ' ay</strong> · Kalan Borç: <strong>'
                    + ServisApp.para(ogr.kalan_borc || 0, ogr.para_birimi || paraBirimi) + '</strong>';
            }
            var tLink = document.getElementById('basariTahsilatLink');
            if (tLink && ogr.id) {
                tLink.href = 'tahsilat.php?ogrenci_id=' + ogr.id;
            }
            ServisApp.modalAc('kayitBasariModal');
        } catch (err) {
            // Hata toast'u ServisApp.api içinde gösterildi
        } finally {
            kaydetBtn.disabled = false;
            kaydetBtn.textContent = eskiYazi;
        }
    });
})();
</script>
HTML;
endif;
require __DIR__ . '/includes/layout_alt.php';
