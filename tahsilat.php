<?php
declare(strict_types=1);

/**
 * Hızlı Tahsilat Ekranı — Çoklu / Parçalı Ödeme, İndirim Düzenleme & Anında Dekont Paylaşımı
 */

require_once __DIR__ . '/includes/bootstrap.php';

$kullanici = giris_zorunlu(false);
yetki_zorunlu('tahsilat_ekle', false);

$seciliOgrenciId = isset($_GET['ogrenci_id']) ? (int)$_GET['ogrenci_id'] : 0;
$aktifIsletmeId = aktif_isletme_id();
$odemeYontemleri = tanim_listele('odeme_yontemi', $aktifIsletmeId);
$borcDuzenleYetki = yetki_var_mi('borc_duzenle', $kullanici);
$bugun = date('Y-m-d');

$sayfaBaslik = 'Tahsilat';
$aktifMenu = 'tahsilat';
$bodyClass = 'has-pay-bar';
require __DIR__ . '/includes/layout_ust.php';
?>

<div class="page-head">
    <div class="page-head-left">
        <a href="index.php" class="back-btn" aria-label="Ana Sayfa">←</a>
        <img class="page-head-icon icon-3d" src="assets/icons/tahsilat.png" alt="">
        <div>
            <h1 class="page-title">Hızlı Tahsilat</h1>
            <p class="page-subtitle">Tek veya çoklu ay seçin, kısmi ödeme alın, dekontu WhatsApp'ta paylaşın.</p>
        </div>
    </div>
</div>

<!-- ADIM 1: Öğrenci Seçici -->
<section id="ogrenciSecimBolumu">
    <div class="card">
        <div class="card-body">
            <label class="form-label" for="tahOgrenciAra">1. Öğrenci Seçin</label>
            <div class="search-box">
                <span class="search-box-icon" aria-hidden="true">🔍</span>
                <input id="tahOgrenciAra" type="search" class="form-control" placeholder="Ad, veli veya telefon ara…" autocomplete="off">
                <button type="button" class="search-clear" aria-label="Temizle">&times;</button>
            </div>
            <div class="text-xs text-muted mt-1">Borçlu ve gecikmeli öğrenciler önce listelenir.</div>
        </div>
    </div>
    <div id="tahOgrenciListe" class="student-list mt-2">
        <div class="skeleton"></div>
        <div class="skeleton"></div>
        <div class="skeleton"></div>
    </div>
</section>

<!-- ADIM 2-4: Seçili Öğrenci & Tahsilat Formu -->
<section id="tahsilatPaneli" style="display:none;">
    <div id="seciliOgrenciKart" class="card mb-2"></div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">2. Ödenecek Aylar</h2>
            <div class="row-wrap">
                <button type="button" id="secGecikenBtn" class="btn btn-sm btn-danger-soft">Gecikenleri Seç</button>
                <button type="button" id="secTumunuBtn" class="btn btn-sm btn-ghost">Tümünü Seç</button>
                <button type="button" id="secTemizleBtn" class="btn btn-sm btn-ghost">Temizle</button>
            </div>
        </div>
        <div class="card-body">
            <div id="aylikBorcListesi" class="month-grid"></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">3. Ödeme Bilgileri</h2>
        </div>
        <div class="card-body">
            <div class="form-group">
                <div class="form-label">Ödeme Yöntemi</div>
                <?php if (empty($odemeYontemleri)): ?>
                    <div class="alert alert-warning" style="margin-bottom:0;">
                        Tanımlı ödeme yöntemi bulunamadı. Lütfen Tanımlamalar ekranından ekleyin.
                    </div>
                <?php else: ?>
                    <div id="yontemPillRow" class="pill-row wrap">
                        <?php foreach ($odemeYontemleri as $idx => $y): ?>
                            <button type="button"
                                    class="pill method-pill js-yontem-pill <?= $idx === 0 ? 'active' : '' ?>"
                                    data-id="<?= (int)$y['id'] ?>"
                                    data-isletme="<?= (int)$y['isletme_id'] ?>">
                                <?= e((string)$y['ad']) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <div id="yontemYokUyari" class="alert alert-warning" style="display:none;margin-bottom:0;">
                        Bu öğrencinin işletmesi için ödeme yöntemi tanımlı değil. Lütfen Tanımlamalar ekranından ekleyin.
                    </div>
                <?php endif; ?>
            </div>

            <div class="grid-2">
                <div class="form-group">
                    <label class="form-label" for="odeme_tarihi">Ödeme Tarihi</label>
                    <input id="odeme_tarihi" type="date" class="form-control" value="<?= e($bugun) ?>" max="<?= e($bugun) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="odeme_aciklama">Açıklama (İsteğe Bağlı)</label>
                    <input id="odeme_aciklama" type="text" class="form-control" maxlength="255" placeholder="Örn: Elden teslim alındı">
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Sticky Alt Kaydetme Çubuğu -->
<div id="stickyPayBar" class="sticky-pay-bar" style="display:none;">
    <div class="sticky-pay-inner">
        <div class="sticky-pay-meta">
            <div id="payBarMeta" class="sticky-pay-label">0 ay seçildi</div>
            <div id="payBarTotal" class="sticky-pay-total">0,00 ₺</div>
        </div>
        <button type="button" id="tahsilatKaydetBtn" class="btn btn-warning btn-lg" disabled>
            Tahsilatı Kaydet
        </button>
    </div>
</div>

<!-- Borç / İndirim Düzenleme Bottom Sheet -->
<?php if ($borcDuzenleYetki): ?>
<div id="borcDuzenleSheet" class="sheet-backdrop" aria-hidden="true" role="dialog" aria-modal="true">
    <div class="sheet-panel">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 id="borcSheetTitle" class="sheet-title">Aylık Borç Düzenle</h3>
            <button type="button" class="sheet-close" data-close-overlay="borcDuzenleSheet" aria-label="Kapat">&times;</button>
        </div>
        <div class="sheet-body">
            <form id="borcDuzenleForm">
                <input type="hidden" id="bd_borc_id">
                <div class="grid-2">
                    <div class="form-group">
                        <label class="form-label" for="bd_tutar">Aylık Tutar</label>
                        <input id="bd_tutar" type="text" inputmode="decimal" class="form-control tabular" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="bd_indirim">İndirim Tutarı</label>
                        <input id="bd_indirim" type="text" inputmode="decimal" class="form-control tabular" required>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="bd_durum">Durum</label>
                    <select id="bd_durum" class="form-control">
                        <option value="bekliyor">Aktif (Borçlandırılmış)</option>
                        <option value="pasif">Pasif (Bu ay alınmayacak)</option>
                    </select>
                    <div id="bdDurumHint" class="form-hint"></div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="bd_aciklama">Açıklama</label>
                    <input id="bd_aciklama" type="text" class="form-control" maxlength="255" placeholder="Örn: Kardeş indirimi / ara tatil">
                </div>
                <button type="submit" id="bdKaydetBtn" class="btn btn-primary btn-block btn-lg">Güncelle</button>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Tahsilat Başarı & Dekont Paylaş Modalı -->
<div id="tahsilatBasariModal" class="modal-backdrop" aria-hidden="true" role="dialog" aria-modal="true">
    <div class="modal-box">
        <div class="modal-header">
            <h3>🎉 Tahsilat Kaydedildi</h3>
            <button type="button" class="sheet-close" data-close-overlay="tahsilatBasariModal" aria-label="Kapat">&times;</button>
        </div>
        <div class="modal-body">
            <div style="background:var(--success-soft);border:1.5px solid var(--success-border);border-radius:16px;padding:16px;text-align:center;margin-bottom:14px;">
                <div class="text-xs fw-bold" style="color:var(--success-dark);">TAHSİL EDİLEN TUTAR</div>
                <div id="bsTutar" style="font-size:28px;font-weight:800;color:var(--success-dark);margin:2px 0;" class="tabular"></div>
                <div id="bsMakbuz" class="text-sm fw-bold" style="color:#065F46;"></div>
            </div>
            <div class="summary-strip" style="margin-bottom:14px;">
                <span>Kalan Toplam Borç</span>
                <strong id="bsKalan" class="tabular"></strong>
            </div>
            <div class="stack-sm">
                <button type="button" id="bsDekontPaylasBtn" class="btn btn-whatsapp btn-lg btn-block">
                    📲 WhatsApp Dekont Paylaş (Görsel)
                </button>
                <div class="grid-2" style="gap:9px;">
                    <button type="button" id="bsAyniOgrenciBtn" class="btn btn-ghost btn-block">Aynı Öğrenciye Devam</button>
                    <button type="button" id="bsYeniOgrenciBtn" class="btn btn-primary btn-block">Yeni Tahsilat</button>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$borcYetkiJs = $borcDuzenleYetki ? 'true' : 'false';
$initialIdJs = $seciliOgrenciId;
$ilkYontemId = !empty($odemeYontemleri) ? (int)$odemeYontemleri[0]['id'] : 0;
$ekScript = <<<HTML
<script>
(function () {
    var INITIAL_ID = {$initialIdJs};
    var BORC_DUZENLE = {$borcYetkiJs};
    var seciliYontemId = {$ilkYontemId};
    var tumOgrenciler = [];
    var aktifOgrenci = null;
    var secimler = {}; // borc_id -> number (odenecek tutar)
    var sonMakbuz = null;
    var bekleyenIstek = null; // yanıtı alınamamış tahsilat; aynen tekrarlanırsa ikinci makbuz kesilmez

    function istekAnahtari(govde) {
        var ozet = JSON.stringify(govde);
        if (!bekleyenIstek || bekleyenIstek.ozet !== ozet) {
            var b = crypto.getRandomValues(new Uint8Array(16));
            bekleyenIstek = {
                ozet: ozet,
                anahtar: Array.from(b, function (x) { return x.toString(16).padStart(2, '0'); }).join('')
            };
        }
        return bekleyenIstek.anahtar;
    }

    async function tahsilatGonder(govde) {
        var anahtar = istekAnahtari(govde);
        var gonder = function (ek) {
            return ServisApp.api('api/tahsilat.php', {
                method: 'POST', sessiz: true, body: Object.assign({ istek_anahtari: anahtar }, govde, ek)
            });
        };
        try {
            return await gonder({});
        } catch (err) {
            if (err.status !== 428) throw err;
            if (!window.confirm(err.message + '\\n\\nYine de ikinci bir tahsilat kaydedilsin mi?')) {
                err.vazgecildi = true;
                throw err;
            }
            return await gonder({ tekrar_onay: 1 });
        }
    }

    var secimBolumu = document.getElementById('ogrenciSecimBolumu');
    var tahPaneli = document.getElementById('tahsilatPaneli');
    var payBar = document.getElementById('stickyPayBar');
    var ogrAraInp = document.getElementById('tahOgrenciAra');
    var ogrListeEl = document.getElementById('tahOgrenciListe');
    var seciliKartEl = document.getElementById('seciliOgrenciKart');
    var borcListeEl = document.getElementById('aylikBorcListesi');
    var kaydetBtn = document.getElementById('tahsilatKaydetBtn');

    // Ödeme yöntemi pill seçimi & işletme bazlı filtre
    function yontemleriFiltrele(isletmeId) {
        var ilkGorunur = null;
        var aktifGorunur = false;
        document.querySelectorAll('.js-yontem-pill').forEach(function (b) {
            var bIsl = parseInt(b.getAttribute('data-isletme') || '0', 10) || 0;
            var uyumlu = (bIsl === 0 || !isletmeId || bIsl === isletmeId);
            b.style.display = uyumlu ? '' : 'none';
            if (uyumlu && !ilkGorunur) ilkGorunur = b;
            if (uyumlu && b.classList.contains('active')) aktifGorunur = true;
            if (!uyumlu) b.classList.remove('active');
        });
        if (!aktifGorunur && ilkGorunur) {
            ilkGorunur.classList.add('active');
            seciliYontemId = parseInt(ilkGorunur.getAttribute('data-id') || '0', 10) || 0;
        }
        if (!ilkGorunur) seciliYontemId = 0;
        var uyari = document.getElementById('yontemYokUyari');
        if (uyari) uyari.style.display = ilkGorunur ? 'none' : '';
    }

    document.querySelectorAll('.js-yontem-pill').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.querySelectorAll('.js-yontem-pill').forEach(function (b) { b.classList.remove('active'); });
            btn.classList.add('active');
            seciliYontemId = parseInt(btn.getAttribute('data-id') || '0', 10) || 0;
        });
    });

    async function ogrencileriYukle(q) {
        try {
            var res = await ServisApp.api('api/ogrenciler.php?islem=liste&q=' + encodeURIComponent(q || ''));
            var liste = (res.veri && res.veri.liste) ? res.veri.liste : [];
            // Borcu ve gecikmesi olanlar önce
            liste.sort(function (a, b) {
                var ag = Number(a.geciken_borc) > 0 ? 1 : 0;
                var bg = Number(b.geciken_borc) > 0 ? 1 : 0;
                if (bg !== ag) return bg - ag;
                var ak = Number(a.kalan_borc) > 0 ? 1 : 0;
                var bk = Number(b.kalan_borc) > 0 ? 1 : 0;
                if (bk !== ak) return bk - ak;
                return Number(b.kalan_borc) - Number(a.kalan_borc);
            });
            tumOgrenciler = liste;
            cizOgrenciListe();
        } catch (e) {
            ogrListeEl.innerHTML = '<div class="card"><div class="empty-state"><h3>Liste yüklenemedi</h3><p>Lütfen sayfayı yenileyin.</p></div></div>';
        }
    }

    function cizOgrenciListe() {
        if (!tumOgrenciler.length) {
            ogrListeEl.innerHTML = '<div class="card"><div class="empty-state"><div class="empty-state-ico">👤</div><h3>Öğrenci bulunamadı</h3><p>Arama kriterinizi değiştirin veya yeni öğrenci ekleyin.</p></div></div>';
            return;
        }
        ogrListeEl.innerHTML = tumOgrenciler.map(function (o) {
            var kalan = Number(o.kalan_borc || 0);
            var gec = Number(o.geciken_borc || 0);
            var durumCls = o.odeme_durumu || 'bekliyor';
            var tutarCls = gec > 0 ? 'danger' : (kalan <= 0 ? 'success' : '');
            return '<button type="button" class="student-card ' + (o.aktif ? '' : 'is-pasif') + '" data-oid="' + o.id + '">'
                + '<div class="student-avatar ' + ServisApp.esc(durumCls) + '">' + ServisApp.esc(ServisApp.initials(o.ad_soyad)) + '</div>'
                + '<div class="student-main">'
                + '<div class="student-name">' + ServisApp.esc(o.ad_soyad) + '</div>'
                + '<div class="student-meta">' + ServisApp.esc([o.veli_ad_soyad, o.okul_adi].filter(Boolean).join(' · ') || 'Veli bilgisi yok') + '</div>'
                + '<div class="student-tags">'
                + (gec > 0 ? '<span class="badge badge-danger">' + o.geciken_ay_sayisi + ' ay gecikmeli</span>' : '')
                + (kalan <= 0 ? '<span class="badge badge-success">Borcu Yok</span>' : '<span class="badge badge-muted">' + o.odenen_ay_sayisi + '/' + o.toplam_ay_sayisi + ' ödendi</span>')
                + '</div></div>'
                + '<div class="student-right">'
                + '<div class="student-amount ' + tutarCls + '">' + ServisApp.para(kalan, o.para_birimi) + '</div>'
                + '<div class="text-xs text-muted">Seç →</div>'
                + '</div></button>';
        }).join('');
        ogrListeEl.querySelectorAll('[data-oid]').forEach(function (el) {
            el.addEventListener('click', function () {
                ogrenciSec(parseInt(el.getAttribute('data-oid'), 10));
            });
        });
    }

    async function ogrenciSec(id) {
        if (!id) return;
        try {
            var res = await ServisApp.api('api/ogrenciler.php?islem=detay&id=' + encodeURIComponent(id));
            if (!res.veri) return;
            aktifOgrenci = res.veri;
            secimler = {};
            yontemleriFiltrele(Number(aktifOgrenci.isletme_id || 0));
            secimBolumu.style.display = 'none';
            tahPaneli.style.display = 'block';
            payBar.style.display = 'block';
            cizSeciliKart();
            cizBorclar();
            guncelleAltBar();
            try {
                var url = new URL(window.location.href);
                url.searchParams.set('ogrenci_id', String(id));
                window.history.replaceState({}, '', url.toString());
            } catch (e) {}
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } catch (e) {}
    }

    function seciciyeDon() {
        aktifOgrenci = null;
        secimler = {};
        tahPaneli.style.display = 'none';
        payBar.style.display = 'none';
        secimBolumu.style.display = 'block';
        try {
            var url = new URL(window.location.href);
            url.searchParams.delete('ogrenci_id');
            window.history.replaceState({}, '', url.toString());
        } catch (e) {}
        if (!tumOgrenciler.length) ogrencileriYukle('');
    }

    function cizSeciliKart() {
        var o = aktifOgrenci;
        var birim = o.para_birimi || '₺';
        var gec = Number(o.geciken_borc || 0);
        var kalan = Number(o.kalan_borc || 0);
        seciliKartEl.innerHTML = '<div class="card-body">'
            + '<div class="row-between" style="align-items:flex-start;flex-wrap:wrap;gap:12px;">'
            + '<div class="row" style="gap:12px;min-width:0;flex:1;">'
            + '<div class="student-avatar ' + ServisApp.esc(o.odeme_durumu) + '">' + ServisApp.esc(ServisApp.initials(o.ad_soyad)) + '</div>'
            + '<div style="min-width:0;">'
            + '<div style="font-size:18px;font-weight:800;color:var(--navy);">' + ServisApp.esc(o.ad_soyad) + '</div>'
            + '<div class="text-sm text-muted">' + ServisApp.esc([o.veli_ad_soyad, o.veli_telefon].filter(Boolean).join(' · ') || 'Veli bilgisi yok') + '</div>'
            + '<div class="row-wrap mt-1">'
            + '<span class="badge badge-navy">Kalan: ' + ServisApp.para(kalan, birim) + '</span>'
            + (gec > 0 ? '<span class="badge badge-danger">Geciken: ' + ServisApp.para(gec, birim) + '</span>' : '<span class="badge badge-success">Gecikme Yok</span>')
            + '</div></div></div>'
            + '<button type="button" id="ogrenciDegistirBtn" class="btn btn-sm btn-ghost">Değiştir</button>'
            + '</div></div>';
        document.getElementById('ogrenciDegistirBtn').addEventListener('click', seciciyeDon);
    }

    function cizBorclar() {
        var o = aktifOgrenci;
        var birim = o.para_birimi || '₺';
        var borclar = Array.isArray(o.borclar) ? o.borclar : [];
        if (!borclar.length) {
            borcListeEl.innerHTML = '<div class="empty-state"><h3>Borç planı bulunamadı</h3></div>';
            return;
        }
        borcListeEl.innerHTML = borclar.map(function (b) {
            var pasif = b.durum === 'pasif';
            var kalan = Number(b.kalan_tutar || 0);
            var odenen = Number(b.odenen || 0);
            var indirim = Number(b.indirim || 0);
            var gec = Number(b.gecikti_mi) === 1;
            var odendi = !pasif && kalan <= 0;
            var kismi = !pasif && !odendi && odenen > 0;
            var secilebilir = !pasif && kalan > 0;
            var secili = secimler.hasOwnProperty(b.id);
            var girilen = secili ? secimler[b.id] : kalan;

            var cardCls = pasif ? 'pasif' : (odendi ? 'odendi' : (gec ? 'geciken' : (kismi ? 'kismi' : '')));
            if (secili) cardCls += ' selected';

            var rozet = pasif ? '<span class="badge badge-muted">Pasif</span>'
                : (odendi ? '<span class="badge badge-success">✓ Ödendi</span>'
                : (gec ? '<span class="badge badge-danger">Geciken</span>'
                : (kismi ? '<span class="badge badge-warning">Kısmi</span>'
                : '<span class="badge badge-muted">Bekliyor</span>')));

            return '<div class="month-card ' + cardCls + '" data-bid="' + b.id + '">'
                + '<div class="month-card-top">'
                + (secilebilir
                    ? '<label class="month-check-label">'
                      + '<input type="checkbox" class="js-borc-cb" data-bid="' + b.id + '" ' + (secili ? 'checked' : '') + '>'
                      + '<div><div class="month-title">' + ServisApp.esc(b.ay_adi) + ' ' + rozet + '</div>'
                      + '<div class="month-nums">'
                      + '<span>Tutar: <strong>' + ServisApp.para(b.tutar, birim) + '</strong></span>'
                      + (indirim > 0 ? '<span class="text-amber">İnd: -' + ServisApp.para(indirim, birim) + '</span>' : '')
                      + (odenen > 0 ? '<span class="text-success">Ödenen: ' + ServisApp.para(odenen, birim) + '</span>' : '')
                      + '<span class="' + (gec ? 'text-danger' : '') + '">Kalan: <strong>' + ServisApp.para(kalan, birim) + '</strong></span>'
                      + '</div></div></label>'
                    : '<div class="month-check-label" style="cursor:default;">'
                      + '<span style="font-size:20px;line-height:1.1;width:24px;text-align:center;">' + (odendi ? '✅' : '⏸️') + '</span>'
                      + '<div><div class="month-title">' + ServisApp.esc(b.ay_adi) + ' ' + rozet + '</div>'
                      + '<div class="month-nums">'
                      + '<span>Tutar: <strong>' + ServisApp.para(b.tutar, birim) + '</strong></span>'
                      + (indirim > 0 ? '<span class="text-amber">İnd: -' + ServisApp.para(indirim, birim) + '</span>' : '')
                      + (odenen > 0 ? '<span class="text-success">Ödenen: ' + ServisApp.para(odenen, birim) + '</span>' : '')
                      + '</div></div></div>')
                + (BORC_DUZENLE ? '<button type="button" class="btn btn-sm btn-ghost js-borc-duzenle" data-bid="' + b.id + '" style="flex-shrink:0;">Düzenle</button>' : '')
                + '</div>'
                + (b.aciklama ? '<div class="text-xs text-muted mt-1" style="padding-left:35px;">📝 ' + ServisApp.esc(b.aciklama) + '</div>' : '')
                + (secilebilir && secili
                    ? '<div class="month-pay-row">'
                      + '<label for="payInp_' + b.id + '">Alınacak Tutar (' + ServisApp.esc(birim) + ')</label>'
                      + '<input id="payInp_' + b.id + '" type="text" inputmode="decimal" '
                      + 'class="form-control month-pay-input js-pay-inp" data-bid="' + b.id + '" value="' + ServisApp.tutarYaz(girilen) + '">'
                      + '</div>'
                    : '')
                + '</div>';
        }).join('');

        borcListeEl.querySelectorAll('.js-borc-cb').forEach(function (cb) {
            cb.addEventListener('change', function () {
                var bid = parseInt(cb.getAttribute('data-bid'), 10);
                var borc = borclar.find(function (x) { return x.id === bid; });
                if (!borc) return;
                if (cb.checked) secimler[bid] = Number(borc.kalan_tutar);
                else delete secimler[bid];
                cizBorclar();
                guncelleAltBar();
            });
        });

        borcListeEl.querySelectorAll('.js-pay-inp').forEach(function (inp) {
            inp.addEventListener('input', function () {
                var bid = parseInt(inp.getAttribute('data-bid'), 10);
                var borc = borclar.find(function (x) { return x.id === bid; });
                if (!borc) return;
                var val = ServisApp.tutarCoz(inp.value);
                if (val > Number(borc.kalan_tutar)) val = Number(borc.kalan_tutar);
                secimler[bid] = val === null ? 0 : val;
                guncelleAltBar();
            });
            // Kutudan çıkınca gerçekten kaydedilecek tutarı göster
            inp.addEventListener('change', function () {
                var bid = parseInt(inp.getAttribute('data-bid'), 10);
                var borc = borclar.find(function (x) { return x.id === bid; });
                var val = ServisApp.tutarCoz(inp.value);
                if (!borc || val === null) return;
                if (val > Number(borc.kalan_tutar)) {
                    ServisApp.toast(borc.ay_adi + ' için tutar kalan borca düşürüldü.', 'warning');
                }
                inp.value = ServisApp.tutarYaz(secimler[bid]);
            });
        });

        borcListeEl.querySelectorAll('.js-borc-duzenle').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var bid = parseInt(btn.getAttribute('data-bid'), 10);
                var borc = borclar.find(function (x) { return x.id === bid; });
                if (borc) acBorcSheet(borc);
            });
        });
    }

    function guncelleAltBar() {
        var birim = (aktifOgrenci && aktifOgrenci.para_birimi) || '₺';
        var keys = Object.keys(secimler);
        var toplam = 0;
        var adet = 0;
        keys.forEach(function (k) {
            var v = Number(secimler[k] || 0);
            if (v > 0) {
                toplam += v;
                adet++;
            }
        });
        document.getElementById('payBarMeta').textContent = adet + ' ay seçildi';
        document.getElementById('payBarTotal').textContent = ServisApp.para(toplam, birim);
        kaydetBtn.disabled = adet === 0 || toplam <= 0;
    }

    document.getElementById('secGecikenBtn').addEventListener('click', function () {
        if (!aktifOgrenci) return;
        secimler = {};
        (aktifOgrenci.borclar || []).forEach(function (b) {
            if (b.durum !== 'pasif' && Number(b.kalan_tutar) > 0 && Number(b.gecikti_mi) === 1) {
                secimler[b.id] = Number(b.kalan_tutar);
            }
        });
        if (!Object.keys(secimler).length) ServisApp.toast('Geciken ay bulunmuyor.', 'info');
        cizBorclar();
        guncelleAltBar();
    });

    document.getElementById('secTumunuBtn').addEventListener('click', function () {
        if (!aktifOgrenci) return;
        secimler = {};
        (aktifOgrenci.borclar || []).forEach(function (b) {
            if (b.durum !== 'pasif' && Number(b.kalan_tutar) > 0) {
                secimler[b.id] = Number(b.kalan_tutar);
            }
        });
        cizBorclar();
        guncelleAltBar();
    });

    document.getElementById('secTemizleBtn').addEventListener('click', function () {
        secimler = {};
        cizBorclar();
        guncelleAltBar();
    });

    kaydetBtn.addEventListener('click', async function () {
        if (!aktifOgrenci) return;
        var kalemler = [];
        Object.keys(secimler).forEach(function (bid) {
            var tutar = Number(secimler[bid] || 0);
            if (tutar > 0) kalemler.push({ borc_id: parseInt(bid, 10), tutar: Math.round(tutar * 100) / 100 });
        });
        if (kalemler.length !== Object.keys(secimler).length) {
            ServisApp.toast('Seçili aylardan birinin tutarı boş veya hatalı. Örnek: 2500 veya 2.500,50', 'warning');
            return;
        }
        if (!kalemler.length) {
            ServisApp.toast('Lütfen en az bir ay seçin ve tutar girin.', 'warning');
            return;
        }
        if (!seciliYontemId) {
            ServisApp.toast('Bu işletme için ödeme yöntemi tanımlı değil. Tanımlamalar ekranından ekleyin.', 'warning');
            return;
        }

        kaydetBtn.disabled = true;
        var eski = kaydetBtn.textContent;
        kaydetBtn.textContent = 'Kaydediliyor…';
        try {
            var res = await tahsilatGonder({
                islem: 'kaydet',
                ogrenci_id: aktifOgrenci.id,
                odeme_tarihi: document.getElementById('odeme_tarihi').value,
                odeme_yontemi_id: seciliYontemId || '',
                aciklama: document.getElementById('odeme_aciklama').value.trim(),
                kalemler: kalemler
            });
            bekleyenIstek = null;
            sonMakbuz = res.veri;
            var birim = (sonMakbuz && sonMakbuz.para_birimi) || aktifOgrenci.para_birimi || '₺';
            document.getElementById('bsTutar').textContent = ServisApp.para(sonMakbuz.toplam_tutar, birim);
            document.getElementById('bsMakbuz').textContent = 'Makbuz No: ' + (sonMakbuz.makbuz_no || '-');
            document.getElementById('bsKalan').textContent = Number(sonMakbuz.ogrenci_kalan_borc) > 0
                ? ServisApp.para(sonMakbuz.ogrenci_kalan_borc, birim)
                : 'Borcu Yok 🎉';
            document.getElementById('odeme_aciklama').value = '';
            ServisApp.toast('Tahsilat başarıyla kaydedildi!', 'success');
            await ogrenciSec(aktifOgrenci.id);
            ServisApp.modalAc('tahsilatBasariModal');
        } catch (err) {
            if (!err.vazgecildi) ServisApp.toast(err.message, 'danger');
            kaydetBtn.disabled = false;
        } finally {
            kaydetBtn.textContent = eski;
            guncelleAltBar();
        }
    });

    document.getElementById('bsDekontPaylasBtn').addEventListener('click', function () {
        if (!sonMakbuz) return;
        ServisApp.modalKapat('tahsilatBasariModal');
        ServisPaylas.dekontPaylas(sonMakbuz);
    });
    document.getElementById('bsAyniOgrenciBtn').addEventListener('click', function () {
        ServisApp.modalKapat('tahsilatBasariModal');
    });
    document.getElementById('bsYeniOgrenciBtn').addEventListener('click', function () {
        ServisApp.modalKapat('tahsilatBasariModal');
        seciciyeDon();
    });

    // Borç düzenleme sheet
    function acBorcSheet(borc) {
        var sheet = document.getElementById('borcDuzenleSheet');
        if (!sheet) return;
        document.getElementById('borcSheetTitle').textContent = borc.ay_adi + ' — Borç Düzenle';
        document.getElementById('bd_borc_id').value = borc.id;
        document.getElementById('bd_tutar').value = ServisApp.tutarYaz(borc.tutar);
        document.getElementById('bd_indirim').value = ServisApp.tutarYaz(borc.indirim);
        document.getElementById('bd_durum').value = borc.durum === 'pasif' ? 'pasif' : 'bekliyor';
        document.getElementById('bd_aciklama').value = borc.aciklama || '';
        var odenen = Number(borc.odenen || 0);
        var durumSel = document.getElementById('bd_durum');
        var hint = document.getElementById('bdDurumHint');
        if (odenen > 0) {
            durumSel.disabled = true;
            hint.textContent = 'Ödeme yapılmış (' + ServisApp.para(odenen, aktifOgrenci.para_birimi) + ') aylar pasife alınamaz.';
        } else {
            durumSel.disabled = false;
            hint.textContent = 'Pasif yapılan ay toplam borçtan düşer.';
        }
        ServisApp.sheetAc(sheet);
    }

    var bdForm = document.getElementById('borcDuzenleForm');
    if (bdForm) {
        bdForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            var btn = document.getElementById('bdKaydetBtn');
            btn.disabled = true;
            try {
                var res = await ServisApp.api('api/tahsilat.php', {
                    method: 'POST',
                    body: {
                        islem: 'borc_duzenle',
                        borc_id: parseInt(document.getElementById('bd_borc_id').value, 10),
                        tutar: document.getElementById('bd_tutar').value,
                        indirim: document.getElementById('bd_indirim').value,
                        durum: document.getElementById('bd_durum').value,
                        aciklama: document.getElementById('bd_aciklama').value.trim()
                    }
                });
                ServisApp.toast(res.mesaj || 'Borç satırı güncellendi.', 'success');
                ServisApp.sheetKapat('borcDuzenleSheet');
                if (res.veri && res.veri.ogrenci) {
                    aktifOgrenci = res.veri.ogrenci;
                    secimler = {};
                    cizSeciliKart();
                    cizBorclar();
                    guncelleAltBar();
                } else if (aktifOgrenci) {
                    await ogrenciSec(aktifOgrenci.id);
                }
            } catch (err) {}
            finally {
                btn.disabled = false;
            }
        });
    }

    ogrAraInp.addEventListener('input', ServisApp.debounce(function () {
        ogrencileriYukle(ogrAraInp.value.trim());
    }, 240));

    if (INITIAL_ID > 0) {
        ogrenciSec(INITIAL_ID);
    } else {
        ogrencileriYukle('');
    }
})();
</script>
HTML;
require __DIR__ . '/includes/layout_alt.php';
