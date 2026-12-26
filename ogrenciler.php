<?php
declare(strict_types=1);

/**
 * Öğrenci Listesi & Mobil Hızlı İşlem Çekmecesi (#ogrenciSheet)
 */

require_once __DIR__ . '/includes/bootstrap.php';

$kullanici = giris_zorunlu(false);
yetki_zorunlu('ogrenci_gor', false);

$aktifIsletmeId = aktif_isletme_id();
$okullar = tanim_listele('okul', $aktifIsletmeId);
$guzergahlar = tanim_listele('guzergah', $aktifIsletmeId);

$initialQ = trim((string)($_GET['q'] ?? ''));

$izin = [
    'ekle' => yetki_var_mi('ogrenci_ekle', $kullanici),
    'duzenle' => yetki_var_mi('ogrenci_duzenle', $kullanici),
    'sil' => yetki_var_mi('ogrenci_sil', $kullanici),
    'tahsilat_ekle' => yetki_var_mi('tahsilat_ekle', $kullanici),
    'tahsilat_gor' => yetki_var_mi('tahsilat_gor', $kullanici),
    'tahsilat_iptal' => yetki_var_mi('tahsilat_iptal', $kullanici),
    'rapor_gor' => yetki_var_mi('rapor_gor', $kullanici),
    'whatsapp' => yetki_var_mi('whatsapp_paylas', $kullanici),
];

$sayfaBaslik = 'Öğrenci Listesi';
$aktifMenu = 'liste';
require __DIR__ . '/includes/layout_ust.php';
?>

<div class="page-head">
    <div class="page-head-left">
        <a href="index.php" class="back-btn" aria-label="Ana Sayfa">←</a>
        <img class="page-head-icon icon-3d" src="assets/icons/liste.png" alt="">
        <div>
            <h1 class="page-title">Öğrenci Listesi</h1>
            <p class="page-subtitle">İşlem yapmak için bir öğrenci kartına dokunun.</p>
        </div>
    </div>
    <?php if ($izin['ekle']): ?>
        <div class="page-head-actions">
            <a href="ogrenci_kayit.php" class="btn btn-primary btn-sm">+ Yeni Öğrenci</a>
        </div>
    <?php endif; ?>
</div>

<div class="sticky-toolbar">
    <div class="row" style="gap:8px;margin-bottom:8px;">
        <div class="search-box" style="flex:1;">
            <span class="search-box-icon" aria-hidden="true">🔍</span>
            <input id="listeAra" type="search" class="form-control" placeholder="Öğrenci, veli, okul veya telefon…"
                   autocomplete="off" value="<?= e($initialQ) ?>">
            <button type="button" class="search-clear" aria-label="Temizle">&times;</button>
        </div>
        <button type="button" id="filtreToggleBtn" class="btn btn-ghost" style="min-height:46px;padding:0 13px;flex-shrink:0;" aria-expanded="false">
            ⚙️ Filtre
        </button>
    </div>

    <div class="pill-row" role="tablist" aria-label="Durum filtreleri">
        <button type="button" class="pill active js-durum-pill" data-durum="">Tümü</button>
        <button type="button" class="pill js-durum-pill" data-durum="borclu">Borçlu</button>
        <button type="button" class="pill js-durum-pill" data-durum="geciken">Gecikmeli</button>
        <button type="button" class="pill js-durum-pill" data-durum="odendi">Borçsuz</button>
        <button type="button" class="pill js-durum-pill" data-durum="pasif">Pasif</button>
    </div>

    <div id="ekFiltreKutu" class="collapse-box">
        <div class="grid-2" style="gap:10px;">
            <div class="form-group" style="margin:0;">
                <label class="form-label" for="filtreOkul">Okul</label>
                <select id="filtreOkul" class="form-control">
                    <option value="">Tüm Okullar</option>
                    <?php foreach ($okullar as $ok): ?>
                        <option value="<?= (int)$ok['id'] ?>"><?= e((string)$ok['ad']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin:0;">
                <label class="form-label" for="filtreGuzergah">Güzergâh</label>
                <select id="filtreGuzergah" class="form-control">
                    <option value="">Tüm Güzergâhlar</option>
                    <?php foreach ($guzergahlar as $gz): ?>
                        <option value="<?= (int)$gz['id'] ?>"><?= e((string)$gz['ad']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </div>
</div>

<div id="ozetSerit" class="summary-strip">
    <span>Toplam: <strong id="ozetAdet">0</strong> öğrenci</span>
    <span>Toplam Alacak: <strong id="ozetAlacak" class="tabular text-danger">0,00 ₺</strong></span>
</div>

<div id="ogrenciListeWrap" class="student-list">
    <div class="skeleton"></div>
    <div class="skeleton"></div>
    <div class="skeleton"></div>
</div>

<!-- Öğrenci Hızlı İşlem Bottom Sheet -->
<div id="ogrenciSheet" class="sheet-backdrop" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="sheetOgrAd">
    <div class="sheet-panel">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <div style="min-width:0;">
                <h3 id="sheetOgrAd" class="sheet-title" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">Öğrenci</h3>
                <div id="sheetOgrAlt" class="text-xs text-muted"></div>
            </div>
            <button type="button" class="sheet-close" data-close-overlay="ogrenciSheet" aria-label="Kapat">&times;</button>
        </div>
        <div id="sheetIcerik" class="sheet-body">
            <div class="skeleton" style="height:120px;"></div>
        </div>
    </div>
</div>

<?php
$izinJs = json_encode($izin, JSON_UNESCAPED_UNICODE);
$ekScript = <<<HTML
<script>
(function () {
    var IZIN = {$izinJs};
    var aktifDurum = '';
    var aktifDetay = null;
    var dekontPanelAcik = false;

    var araEl = document.getElementById('listeAra');
    var okulEl = document.getElementById('filtreOkul');
    var guzEl = document.getElementById('filtreGuzergah');
    var listeEl = document.getElementById('ogrenciListeWrap');
    var adetEl = document.getElementById('ozetAdet');
    var alacakEl = document.getElementById('ozetAlacak');
    var sheetEl = document.getElementById('ogrenciSheet');
    var sheetBody = document.getElementById('sheetIcerik');

    document.getElementById('filtreToggleBtn').addEventListener('click', function () {
        var box = document.getElementById('ekFiltreKutu');
        var open = box.classList.toggle('open');
        this.setAttribute('aria-expanded', open ? 'true' : 'false');
    });

    document.querySelectorAll('.js-durum-pill').forEach(function (pill) {
        pill.addEventListener('click', function () {
            document.querySelectorAll('.js-durum-pill').forEach(function (p) { p.classList.remove('active'); });
            pill.classList.add('active');
            aktifDurum = pill.getAttribute('data-durum') || '';
            yukle();
        });
    });

    async function yukle() {
        var params = new URLSearchParams({
            islem: 'liste',
            q: araEl.value.trim(),
            durum: aktifDurum,
            okul_id: okulEl.value,
            guzergah_id: guzEl.value
        });
        try {
            var res = await ServisApp.api('api/ogrenciler.php?' + params.toString());
            var veri = res.veri || {};
            var liste = veri.liste || [];
            var birim = (liste[0] && liste[0].para_birimi) || '₺';
            adetEl.textContent = String(veri.adet || liste.length);
            alacakEl.textContent = ServisApp.para(veri.toplam_kalan || 0, birim);

            if (!liste.length) {
                listeEl.innerHTML = '<div class="card"><div class="empty-state">'
                    + '<div class="empty-state-ico">🎒</div>'
                    + '<h3>Kayıtlı öğrenci bulunamadı</h3>'
                    + '<p>Filtreleri temizleyin veya yeni bir öğrenci kaydı oluşturun.</p>'
                    + (IZIN.ekle ? '<a href="ogrenci_kayit.php" class="btn btn-primary btn-sm">+ Yeni Öğrenci Ekle</a>' : '')
                    + '</div></div>';
                return;
            }

            listeEl.innerHTML = liste.map(function (o) {
                var kalan = Number(o.kalan_borc || 0);
                var gec = Number(o.geciken_borc || 0);
                var birimO = o.para_birimi || '₺';
                var tutarCls = gec > 0 ? 'danger' : (kalan <= 0 ? 'success' : '');
                var taglar = [];
                if (o.okul_adi) taglar.push('<span class="badge badge-navy">' + ServisApp.esc(o.okul_adi) + '</span>');
                if (o.guzergah_adi) taglar.push('<span class="badge badge-muted">' + ServisApp.esc(o.guzergah_adi) + '</span>');
                taglar.push('<span class="badge ' + (o.odenen_ay_sayisi >= o.toplam_ay_sayisi && o.toplam_ay_sayisi > 0 ? 'badge-success' : 'badge-muted') + '">'
                    + o.odenen_ay_sayisi + '/' + o.toplam_ay_sayisi + ' ay</span>');
                if (gec > 0) taglar.push('<span class="badge badge-danger">Geciken: ' + ServisApp.para(gec, birimO) + '</span>');
                if (!o.aktif) taglar.push('<span class="badge badge-muted">Pasif</span>');

                return '<button type="button" class="student-card ' + (o.aktif ? '' : 'is-pasif') + '" data-oid="' + o.id + '">'
                    + '<div class="student-avatar ' + ServisApp.esc(o.odeme_durumu) + '">' + ServisApp.esc(ServisApp.initials(o.ad_soyad)) + '</div>'
                    + '<div class="student-main">'
                    + '<div class="student-name">' + ServisApp.esc(o.ad_soyad) + '</div>'
                    + '<div class="student-meta">'
                    + ServisApp.esc(o.veli_ad_soyad ? ('Veli: ' + o.veli_ad_soyad) : 'Veli belirtilmemiş')
                    + ' · Aylık ' + ServisApp.para(o.aylik_ucret, birimO)
                    + '</div>'
                    + '<div class="student-tags">' + taglar.join('') + '</div>'
                    + '</div>'
                    + '<div class="student-right">'
                    + '<div class="student-amount ' + tutarCls + '">' + (kalan > 0 ? ServisApp.para(kalan, birimO) : 'Borcu Yok') + '</div>'
                    + '<div class="text-xs text-muted">' + (kalan > 0 ? 'Kalan' : 'Tamam ✓') + '</div>'
                    + '</div>'
                    + '</button>';
            }).join('');

            listeEl.querySelectorAll('[data-oid]').forEach(function (card) {
                card.addEventListener('click', function () {
                    sheetAc(parseInt(card.getAttribute('data-oid'), 10));
                });
            });
        } catch (e) {
            listeEl.innerHTML = '<div class="card"><div class="empty-state"><h3>Liste yüklenemedi</h3><p>Lütfen tekrar deneyin.</p></div></div>';
        }
    }

    async function sheetAc(id) {
        dekontPanelAcik = false;
        document.getElementById('sheetOgrAd').textContent = 'Yükleniyor…';
        document.getElementById('sheetOgrAlt').textContent = '';
        sheetBody.innerHTML = '<div class="skeleton" style="height:120px;"></div>';
        ServisApp.sheetAc(sheetEl);
        try {
            var res = await ServisApp.api('api/ogrenciler.php?islem=detay&id=' + encodeURIComponent(id));
            aktifDetay = res.veri;
            cizSheet();
        } catch (e) {
            ServisApp.sheetKapat(sheetEl);
        }
    }

    function telBtn(etiket, numara, wa) {
        var temiz = String(numara || '').replace(/\D+/g, '');
        if (!temiz) return '';
        var waNum = ServisApp.waTel(numara);
        return '<div class="row-between" style="padding:8px 10px;background:var(--surface-soft);border:1px solid var(--border);border-radius:12px;">'
            + '<div style="min-width:0;"><div class="text-xs text-muted fw-bold">' + ServisApp.esc(etiket) + '</div>'
            + '<div class="text-sm fw-bold">' + ServisApp.esc(numara) + '</div></div>'
            + '<div class="row" style="gap:6px;">'
            + '<a class="btn btn-sm btn-ghost" href="tel:' + ServisApp.esc(temiz) + '">📞 Ara</a>'
            + (wa && waNum ? '<a class="btn btn-sm btn-whatsapp" href="https://wa.me/' + ServisApp.esc(waNum) + '" target="_blank" rel="noopener">💬 WA</a>' : '')
            + '</div></div>';
    }

    function cizSheet() {
        var d = aktifDetay;
        if (!d) return;
        var birim = d.para_birimi || '₺';
        document.getElementById('sheetOgrAd').textContent = d.ad_soyad;
        document.getElementById('sheetOgrAlt').textContent = [d.okul_adi, d.guzergah_adi, d.arac_adi].filter(Boolean).join(' · ') || (d.isletme_adi || '');

        var iletisim = [
            telBtn('Veli · ' + (d.veli_ad_soyad || 'Telefon'), d.veli_telefon, true),
            telBtn('Öğrenci Telefonu', d.telefon, true)
        ].filter(Boolean).join('');

        var tahsilatlar = Array.isArray(d.tahsilatlar) ? d.tahsilatlar : [];
        var makbuzHtml = '';
        if (dekontPanelAcik) {
            if (!tahsilatlar.length) {
                makbuzHtml = '<div class="alert alert-info mt-2">Bu öğrenciye ait henüz tahsilat makbuzu bulunmuyor.</div>';
            } else {
                makbuzHtml = '<div class="card mt-2" style="box-shadow:none;border-color:var(--border);">'
                    + '<div class="card-header" style="padding:10px 12px;"><strong class="text-sm">Makbuzlar (' + tahsilatlar.length + ')</strong></div>'
                    + '<div class="tx-list">'
                    + tahsilatlar.map(function (t) {
                        var iptal = Number(t.iptal) === 1;
                        return '<div class="tx-item ' + (iptal ? 'is-iptal' : '') + '" style="cursor:default;flex-wrap:wrap;gap:8px;padding:10px 12px;">'
                            + '<div class="tx-main">'
                            + '<div class="tx-title" style="font-size:13.5px;">' + ServisApp.esc(t.makbuz_no) + (iptal ? ' <span class="badge badge-danger">İptal</span>' : '') + '</div>'
                            + '<div class="tx-sub">' + ServisApp.tarih(t.odeme_tarihi) + ' · ' + ServisApp.esc(t.odeme_yontemi_ad || '-') + (t.aylar_ozet ? ' · ' + ServisApp.esc(t.aylar_ozet) : '') + '</div>'
                            + '</div>'
                            + '<div class="row" style="gap:6px;">'
                            + '<span class="tx-amount" style="font-size:13.5px;">' + ServisApp.para(t.toplam_tutar, birim) + '</span>'
                            + (IZIN.whatsapp ? '<button type="button" class="btn btn-sm btn-whatsapp js-sheet-dekont" data-tid="' + t.id + '">Dekont</button>' : '')
                            + (!iptal && IZIN.tahsilat_iptal ? '<button type="button" class="btn btn-sm btn-danger-soft js-sheet-iptal" data-tid="' + t.id + '">İptal</button>' : '')
                            + '</div></div>';
                    }).join('')
                    + '</div></div>';
            }
        }

        sheetBody.innerHTML = ''
            + '<div class="grid-3" style="grid-template-columns:repeat(3,1fr);gap:8px;margin-bottom:12px;">'
            + '<div style="background:var(--surface-soft);border:1px solid var(--border);border-radius:12px;padding:10px;text-align:center;">'
            + '<div class="text-xs text-muted fw-bold">Aylık</div><div class="text-sm fw-extra tabular">' + ServisApp.para(d.aylik_ucret, birim) + '</div></div>'
            + '<div style="background:var(--success-soft);border:1px solid var(--success-border);border-radius:12px;padding:10px;text-align:center;">'
            + '<div class="text-xs fw-bold" style="color:var(--success-dark);">Ödenen</div><div class="text-sm fw-extra tabular" style="color:var(--success-dark);">' + ServisApp.para(d.toplam_odenen, birim) + '</div></div>'
            + '<div style="background:' + (Number(d.kalan_borc) > 0 ? 'var(--danger-soft)' : 'var(--surface-soft)') + ';border:1px solid ' + (Number(d.kalan_borc) > 0 ? 'var(--danger-border)' : 'var(--border)') + ';border-radius:12px;padding:10px;text-align:center;">'
            + '<div class="text-xs fw-bold" style="color:' + (Number(d.kalan_borc) > 0 ? 'var(--danger-dark)' : 'var(--muted)') + ';">Kalan</div><div class="text-sm fw-extra tabular" style="color:' + (Number(d.kalan_borc) > 0 ? 'var(--danger-dark)' : 'var(--navy)') + ';">' + ServisApp.para(d.kalan_borc, birim) + '</div></div>'
            + '</div>'
            + (iletisim ? '<div class="stack-sm mb-2">' + iletisim + '</div>' : '')
            + '<div class="action-grid">'
            + (IZIN.tahsilat_ekle ? '<a href="tahsilat.php?ogrenci_id=' + d.id + '" class="action-tile primary"><span class="action-tile-ico">💰</span><span>Ödeme Girişi</span></a>' : '')
            + (IZIN.duzenle ? '<a href="ogrenci_kayit.php?id=' + d.id + '" class="action-tile"><span class="action-tile-ico">✏️</span><span>Kartı Düzenle</span></a>' : '')
            + (IZIN.whatsapp ? '<button type="button" id="actBorcSorgu" class="action-tile wa"><span class="action-tile-ico">📋</span><span>Borç Sorgula (WA)</span></button>' : '')
            + (IZIN.tahsilat_gor ? '<button type="button" id="actDekontListe" class="action-tile wa"><span class="action-tile-ico">🧾</span><span>Dekont Gönder</span></button>' : '')
            + (IZIN.rapor_gor && IZIN.whatsapp ? '<button type="button" id="actRaporGonder" class="action-tile wa"><span class="action-tile-ico">📊</span><span>Rapor Gönder (WA)</span></button>' : '')
            + (IZIN.rapor_gor ? '<a href="raporlar.php?ogrenci_id=' + d.id + '" class="action-tile"><span class="action-tile-ico">🔎</span><span>Detaylı Döküm</span></a>' : '')
            + (IZIN.duzenle ? '<button type="button" id="actDurumToggle" class="action-tile"><span class="action-tile-ico">' + (d.aktif ? '⏸️' : '▶️') + '</span><span>' + (d.aktif ? 'Pasife Al' : 'Aktif Yap') + '</span></button>' : '')
            + (IZIN.sil ? '<button type="button" id="actSil" class="action-tile danger"><span class="action-tile-ico">🗑️</span><span>Öğrenciyi Sil</span></button>' : '')
            + '</div>'
            + makbuzHtml;

        var borcBtn = document.getElementById('actBorcSorgu');
        if (borcBtn) {
            borcBtn.addEventListener('click', function () {
                ServisPaylas.borcSorguPaylas(d);
            });
        }

        var dekBtn = document.getElementById('actDekontListe');
        if (dekBtn) {
            dekBtn.addEventListener('click', function () {
                dekontPanelAcik = !dekontPanelAcik;
                cizSheet();
            });
        }

        var rapBtn = document.getElementById('actRaporGonder');
        if (rapBtn) {
            rapBtn.addEventListener('click', async function () {
                try {
                    var res = await ServisApp.api('api/raporlar.php?islem=ogrenci_alacak&ogrenci_id=' + encodeURIComponent(d.id));
                    if (res.veri) await ServisPaylas.ogrenciRaporPaylas(res.veri);
                } catch (e) {}
            });
        }

        var durBtn = document.getElementById('actDurumToggle');
        if (durBtn) {
            durBtn.addEventListener('click', async function () {
                var hedefAktif = d.aktif ? 0 : 1;
                var onayMetin = hedefAktif === 0
                    ? d.ad_soyad + ' isimli öğrenci pasife alınsın mı?\\n\\nGelecek ayların ödenmemiş borcu kapanır. Bu aya kadar olan borç kalır.'
                    : d.ad_soyad + ' isimli öğrenci tekrar aktif yapılsın mı?\\n\\nPasife alınırken kapanan aylar yeniden borçlandırılır.';
                if (!confirm(onayMetin)) return;
                try {
                    var res = await ServisApp.api('api/ogrenciler.php', {
                        method: 'POST',
                        body: { islem: 'durum_degistir', id: d.id, aktif: hedefAktif }
                    });
                    ServisApp.toast(res.mesaj || 'Durum güncellendi.', 'success');
                    aktifDetay = res.veri;
                    cizSheet();
                    yukle();
                } catch (e) {}
            });
        }

        var silBtn = document.getElementById('actSil');
        if (silBtn) {
            silBtn.addEventListener('click', async function () {
                if (!confirm(d.ad_soyad + ' kaydını kalıcı olarak silmek istediğinize emin misiniz?\\n(Tahsilatı bulunan öğrenciler silinemez.)')) return;
                try {
                    var res = await ServisApp.api('api/ogrenciler.php', {
                        method: 'POST',
                        body: { islem: 'sil', id: d.id }
                    });
                    ServisApp.toast(res.mesaj || 'Öğrenci silindi.', 'success');
                    ServisApp.sheetKapat(sheetEl);
                    yukle();
                } catch (e) {}
            });
        }

        sheetBody.querySelectorAll('.js-sheet-dekont').forEach(function (b) {
            b.addEventListener('click', async function () {
                var tid = b.getAttribute('data-tid');
                try {
                    var res = await ServisApp.api('api/tahsilat.php?islem=makbuz&id=' + encodeURIComponent(tid));
                    if (res.veri) await ServisPaylas.dekontPaylas(res.veri);
                } catch (e) {}
            });
        });

        sheetBody.querySelectorAll('.js-sheet-iptal').forEach(function (b) {
            b.addEventListener('click', async function () {
                var tid = parseInt(b.getAttribute('data-tid'), 10);
                var neden = prompt('Makbuz iptal nedenini yazın (isteğe bağlı):', 'Hatalı giriş');
                if (neden === null) return;
                try {
                    var res = await ServisApp.api('api/tahsilat.php', {
                        method: 'POST',
                        body: { islem: 'iptal', id: tid, neden: neden }
                    });
                    ServisApp.toast(res.mesaj || 'Makbuz iptal edildi.', 'success');
                    await sheetAc(d.id);
                    dekontPanelAcik = true;
                    cizSheet();
                    yukle();
                } catch (e) {}
            });
        });
    }

    araEl.addEventListener('input', ServisApp.debounce(yukle, 230));
    okulEl.addEventListener('change', yukle);
    guzEl.addEventListener('change', yukle);
    yukle();
})();
</script>
HTML;
require __DIR__ . '/includes/layout_alt.php';
