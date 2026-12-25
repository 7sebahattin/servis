<?php
declare(strict_types=1);

/**
 * Raporlar — Genel Alacak Raporu & Öğrenci Bazlı Alacak Raporu
 * High-DPI WhatsApp görsel paylaşımı ve yazdırma desteği.
 */

require_once __DIR__ . '/includes/bootstrap.php';

$kullanici = giris_zorunlu(false);
yetki_zorunlu('rapor_gor', false);

$aktifIsletmeId = aktif_isletme_id();
$okullar = tanim_listele('okul', $aktifIsletmeId);
$guzergahlar = tanim_listele('guzergah', $aktifIsletmeId);
$initialOgrId = isset($_GET['ogrenci_id']) ? (int)$_GET['ogrenci_id'] : 0;
$whatsappYetki = yetki_var_mi('whatsapp_paylas', $kullanici);

$sayfaBaslik = 'Raporlar';
$aktifMenu = 'rapor';
require __DIR__ . '/includes/layout_ust.php';
?>

<div class="page-head">
    <div class="page-head-left">
        <a href="index.php" class="back-btn" aria-label="Ana Sayfa">←</a>
        <img class="page-head-icon icon-3d" src="assets/icons/rapor.png" alt="">
        <div>
            <h1 class="page-title">Raporlar</h1>
            <p class="page-subtitle">Genel alacak ve öğrenci bazlı dökümleri görsel olarak paylaşın veya yazdırın.</p>
        </div>
    </div>
</div>

<div class="tabs-bar" role="tablist">
    <button type="button" class="tab-btn <?= $initialOgrId > 0 ? '' : 'active' ?>" data-tab="genel" role="tab">
        📊 Genel Alacak Raporu
    </button>
    <button type="button" class="tab-btn <?= $initialOgrId > 0 ? 'active' : '' ?>" data-tab="ogrenci" role="tab">
        👤 Öğrenci Bazlı Alacak Raporu
    </button>
</div>

<!-- SEKME 1: GENEL ALACAK RAPORU -->
<section id="tab-genel" class="tab-panel <?= $initialOgrId > 0 ? '' : 'active' ?>">
    <div class="card no-print">
        <div class="card-body">
            <div class="grid-3" style="gap:10px;">
                <div class="form-group" style="margin:0;">
                    <label class="form-label" for="rapAra">Arama</label>
                    <div class="search-box">
                        <span class="search-box-icon" aria-hidden="true">🔍</span>
                        <input id="rapAra" type="search" class="form-control" placeholder="Öğrenci, veli…" autocomplete="off">
                        <button type="button" class="search-clear" aria-label="Temizle">&times;</button>
                    </div>
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label" for="rapOkul">Okul</label>
                    <select id="rapOkul" class="form-control">
                        <option value="">Tüm Okullar</option>
                        <?php foreach ($okullar as $ok): ?>
                            <option value="<?= (int)$ok['id'] ?>"><?= e((string)$ok['ad']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label" for="rapGuzergah">Güzergâh</label>
                    <select id="rapGuzergah" class="form-control">
                        <option value="">Tüm Güzergâhlar</option>
                        <?php foreach ($guzergahlar as $gz): ?>
                            <option value="<?= (int)$gz['id'] ?>"><?= e((string)$gz['ad']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="row-between mt-2" style="flex-wrap:wrap;gap:10px;">
                <label class="form-check" style="min-height:36px;">
                    <input type="checkbox" id="rapSadeceGeciken">
                    <span>Sadece Gecikenleri Göster</span>
                </label>
                <div class="row-wrap">
                    <?php if ($whatsappYetki): ?>
                        <button type="button" id="alacakPaylasBtn" class="btn btn-whatsapp btn-sm">📲 WhatsApp Resim Olarak Paylaş</button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-ghost btn-sm" onclick="window.print()">🖨️ Yazdır</button>
                </div>
            </div>
        </div>
    </div>

    <div id="alacakOzetSerit" class="grid-3 mt-2 mb-2"></div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Borçlu Öğrenciler</h2>
            <span id="alacakTarihEtiket" class="text-xs text-muted"></span>
        </div>
        <div id="alacakListeWrap">
            <div class="card-body"><div class="skeleton"></div></div>
        </div>
    </div>
</section>

<!-- SEKME 2: ÖĞRENCİ BAZLI ALACAK RAPORU -->
<section id="tab-ogrenci" class="tab-panel <?= $initialOgrId > 0 ? 'active' : '' ?>">
    <div class="card no-print">
        <div class="card-body">
            <label class="form-label" for="ogrRapAra">Öğrenci Seçin</label>
            <div class="search-box">
                <span class="search-box-icon" aria-hidden="true">🔍</span>
                <input id="ogrRapAra" type="search" class="form-control" placeholder="Öğrenci adı veya veli yazın…" autocomplete="off">
                <button type="button" class="search-clear" aria-label="Temizle">&times;</button>
            </div>
            <div id="ogrRapSecimListe" class="stack-sm mt-2" style="max-height:260px;overflow-y:auto;"></div>
        </div>
    </div>

    <div id="ogrRapSonuc" class="mt-2" style="display:none;"></div>
</section>

<?php
$waJs = $whatsappYetki ? 'true' : 'false';
$ekScript = <<<HTML
<script>
(function () {
    var INITIAL_OGR_ID = {$initialOgrId};
    var WA_YETKI = {$waJs};
    var sonAlacakRaporu = null;
    var sonOgrenciRaporu = null;

    // Sekme geçişi
    document.querySelectorAll('.tab-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var hedef = btn.getAttribute('data-tab');
            document.querySelectorAll('.tab-btn').forEach(function (b) { b.classList.remove('active'); });
            document.querySelectorAll('.tab-panel').forEach(function (p) { p.classList.remove('active'); });
            btn.classList.add('active');
            var panel = document.getElementById('tab-' + hedef);
            if (panel) panel.classList.add('active');
        });
    });

    /* --- GENEL ALACAK RAPORU --- */
    async function genelYukle() {
        var params = new URLSearchParams({
            islem: 'alacak',
            q: document.getElementById('rapAra').value.trim(),
            okul_id: document.getElementById('rapOkul').value,
            guzergah_id: document.getElementById('rapGuzergah').value,
            sadece_geciken: document.getElementById('rapSadeceGeciken').checked ? '1' : '0'
        });
        try {
            var res = await ServisApp.api('api/raporlar.php?' + params.toString());
            sonAlacakRaporu = res.veri;
            cizGenel(sonAlacakRaporu);
        } catch (e) {}
    }

    function cizGenel(r) {
        if (!r) return;
        var birim = r.para_birimi || '₺';
        var top = r.toplamlar || {};
        var satirlar = r.satirlar || [];
        document.getElementById('alacakTarihEtiket').textContent = r.olusturma_tarihi_tr || '';

        document.getElementById('alacakOzetSerit').innerHTML = ''
            + '<div class="stat-card navy"><div class="stat-label">Borçlu Öğrenci</div><div class="stat-value">' + (top.ogrenci_sayisi || 0) + '</div></div>'
            + '<div class="stat-card danger"><div class="stat-label">Geciken Toplam</div><div class="stat-value">' + ServisApp.para(top.geciken_borc || 0, birim) + '</div></div>'
            + '<div class="stat-card warning"><div class="stat-label">Genel Alacak</div><div class="stat-value">' + ServisApp.para(top.kalan_borc || 0, birim) + '</div></div>';

        var wrap = document.getElementById('alacakListeWrap');
        if (!satirlar.length) {
            wrap.innerHTML = '<div class="empty-state"><div class="empty-state-ico">🎉</div><h3>Açık alacak bulunamadı</h3><p style="margin:0;">Seçilen filtrelere göre borçlu öğrenci yok.</p></div>';
            return;
        }

        // Mobil liste
        var mobilHtml = '<div class="mobile-only tx-list">' + satirlar.map(function (s) {
            return '<button type="button" class="tx-item js-rap-ogr-ac" data-oid="' + s.ogrenci_id + '">'
                + '<div class="tx-main">'
                + '<div class="tx-title">' + ServisApp.esc(s.ad_soyad) + '</div>'
                + '<div class="tx-sub">' + ServisApp.esc([s.veli_ad_soyad, s.okul_adi || s.guzergah_adi].filter(Boolean).join(' · ') || '-') + ' · ' + s.bekleyen_ay_sayisi + ' ay</div>'
                + (Number(s.geciken_borc) > 0 ? '<div class="text-xs text-danger fw-bold mt-1">Geciken: ' + ServisApp.para(s.geciken_borc, birim) + '</div>' : '')
                + '</div>'
                + '<div class="tx-right">'
                + '<div class="tx-amount" style="color:var(--navy);">' + ServisApp.para(s.kalan_borc, birim) + '</div>'
                + '<div class="text-xs text-muted">Döküm →</div>'
                + '</div></button>';
        }).join('') + '</div>';

        // Masaüstü tablo
        var tabloHtml = '<div class="desktop-only table-wrap"><table class="data-table">'
            + '<thead><tr><th>#</th><th>Öğrenci</th><th>Veli / İletişim</th><th>Okul / Güzergâh</th><th class="text-center">Açık Ay</th><th class="text-right">Geciken</th><th class="text-right">Kalan Alacak</th><th class="text-right no-print">İşlem</th></tr></thead>'
            + '<tbody>' + satirlar.map(function (s, idx) {
                return '<tr>'
                    + '<td>' + (idx + 1) + '</td>'
                    + '<td><strong>' + ServisApp.esc(s.ad_soyad) + '</strong></td>'
                    + '<td>' + ServisApp.esc(s.veli_ad_soyad || '-') + (s.veli_telefon ? '<br><span class="text-xs text-muted">' + ServisApp.esc(s.veli_telefon) + '</span>' : '') + '</td>'
                    + '<td>' + ServisApp.esc([s.okul_adi, s.guzergah_adi].filter(Boolean).join(' · ') || '-') + '</td>'
                    + '<td class="text-center"><span class="badge ' + (Number(s.geciken_ay_sayisi) > 0 ? 'badge-danger' : 'badge-muted') + '">' + s.bekleyen_ay_sayisi + ' ay</span></td>'
                    + '<td class="text-right tabular ' + (Number(s.geciken_borc) > 0 ? 'text-danger fw-bold' : 'text-muted') + '">' + (Number(s.geciken_borc) > 0 ? ServisApp.para(s.geciken_borc, birim) : '-') + '</td>'
                    + '<td class="text-right tabular fw-extra" style="color:var(--navy);">' + ServisApp.para(s.kalan_borc, birim) + '</td>'
                    + '<td class="text-right no-print"><button type="button" class="btn btn-sm btn-ghost js-rap-ogr-ac" data-oid="' + s.ogrenci_id + '">Döküm</button></td>'
                    + '</tr>';
            }).join('') + '</tbody></table></div>';

        wrap.innerHTML = mobilHtml + tabloHtml;
        wrap.querySelectorAll('.js-rap-ogr-ac').forEach(function (el) {
            el.addEventListener('click', function () {
                var oid = parseInt(el.getAttribute('data-oid'), 10);
                document.querySelectorAll('.tab-btn').forEach(function (b) { b.classList.toggle('active', b.getAttribute('data-tab') === 'ogrenci'); });
                document.querySelectorAll('.tab-panel').forEach(function (p) { p.classList.toggle('active', p.id === 'tab-ogrenci'); });
                ogrenciRaporYukle(oid);
            });
        });
    }

    var paylasBtn = document.getElementById('alacakPaylasBtn');
    if (paylasBtn) {
        paylasBtn.addEventListener('click', function () {
            if (!sonAlacakRaporu) {
                ServisApp.toast('Önce raporun yüklenmesini bekleyin.', 'warning');
                return;
            }
            ServisPaylas.alacakRaporuPaylas(sonAlacakRaporu);
        });
    }

    document.getElementById('rapAra').addEventListener('input', ServisApp.debounce(genelYukle, 240));
    document.getElementById('rapOkul').addEventListener('change', genelYukle);
    document.getElementById('rapGuzergah').addEventListener('change', genelYukle);
    document.getElementById('rapSadeceGeciken').addEventListener('change', genelYukle);

    /* --- ÖĞRENCİ BAZLI ALACAK RAPORU --- */
    async function ogrenciAra(q) {
        var box = document.getElementById('ogrRapSecimListe');
        try {
            var res = await ServisApp.api('api/ogrenciler.php?islem=liste&q=' + encodeURIComponent(q || ''), { sessiz: true });
            var liste = (res.veri && res.veri.liste) ? res.veri.liste.slice(0, 12) : [];
            if (!liste.length) {
                box.innerHTML = '<div class="text-sm text-muted" style="padding:8px;">Öğrenci bulunamadı.</div>';
                return;
            }
            box.innerHTML = liste.map(function (o) {
                var kalan = Number(o.kalan_borc || 0);
                return '<button type="button" class="student-card js-ogr-sec" data-oid="' + o.id + '" style="padding:10px 12px;box-shadow:none;">'
                    + '<div class="student-main">'
                    + '<div class="student-name" style="font-size:14px;">' + ServisApp.esc(o.ad_soyad) + '</div>'
                    + '<div class="student-meta">' + ServisApp.esc(o.veli_ad_soyad || '-') + '</div>'
                    + '</div>'
                    + '<div class="student-right"><div class="student-amount ' + (kalan > 0 ? 'danger' : 'success') + '" style="font-size:13.5px;">'
                    + ServisApp.para(kalan, o.para_birimi) + '</div></div></button>';
            }).join('');
            box.querySelectorAll('.js-ogr-sec').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    ogrenciRaporYukle(parseInt(btn.getAttribute('data-oid'), 10));
                });
            });
        } catch (e) {}
    }

    async function ogrenciRaporYukle(oid) {
        if (!oid) return;
        var sonuc = document.getElementById('ogrRapSonuc');
        sonuc.style.display = 'block';
        sonuc.innerHTML = '<div class="card"><div class="card-body"><div class="skeleton"></div></div></div>';
        try {
            var res = await ServisApp.api('api/raporlar.php?islem=ogrenci_alacak&ogrenci_id=' + encodeURIComponent(oid));
            sonOgrenciRaporu = res.veri;
            cizOgrenciRapor(sonOgrenciRaporu);
            try {
                var url = new URL(window.location.href);
                url.searchParams.set('ogrenci_id', String(oid));
                window.history.replaceState({}, '', url.toString());
            } catch (e) {}
        } catch (e) {
            sonuc.innerHTML = '<div class="card"><div class="empty-state"><h3>Rapor alınamadı</h3></div></div>';
        }
    }

    function cizOgrenciRapor(r) {
        if (!r) return;
        var ogr = r.ogrenci || {};
        var oz = r.ozet || {};
        var birim = r.para_birimi || '₺';
        var aylar = Array.isArray(r.aylik_dokum) ? r.aylik_dokum : [];
        var tahsilatlar = Array.isArray(r.tahsilatlar) ? r.tahsilatlar : [];

        var durumBadge = function (b) {
            if (b.durum === 'pasif') return '<span class="badge badge-muted">Pasif</span>';
            if (b.durum === 'odendi' || Number(b.kalan_tutar) <= 0) return '<span class="badge badge-success">Ödendi</span>';
            if (Number(b.gecikti_mi) === 1) return '<span class="badge badge-danger">Geciken</span>';
            if (Number(b.odenen) > 0) return '<span class="badge badge-warning">Kısmi</span>';
            return '<span class="badge badge-muted">Bekliyor</span>';
        };

        var mobilAylar = '<div class="mobile-only tx-list">' + aylar.map(function (b) {
            return '<div class="tx-item" style="cursor:default;">'
                + '<div class="tx-main">'
                + '<div class="tx-title">' + ServisApp.esc(b.ay_adi) + ' ' + durumBadge(b) + '</div>'
                + '<div class="tx-sub">Tutar: ' + ServisApp.para(b.tutar, birim)
                + (Number(b.indirim) > 0 ? ' · İnd: -' + ServisApp.para(b.indirim, birim) : '')
                + ' · Ödenen: ' + ServisApp.para(b.odenen, birim) + '</div>'
                + '</div>'
                + '<div class="tx-right"><div class="tx-amount" style="color:' + (Number(b.kalan_tutar) > 0 ? 'var(--danger)' : 'var(--muted)') + ';">'
                + (b.durum === 'pasif' ? '-' : ServisApp.para(b.kalan_tutar, birim)) + '</div><div class="text-xs text-muted">Kalan</div></div>'
                + '</div>';
        }).join('') + '</div>';

        var tabloAylar = '<div class="desktop-only table-wrap"><table class="data-table">'
            + '<thead><tr><th>Dönem</th><th class="text-right">Tutar</th><th class="text-right">İndirim</th><th class="text-right">Ödenen</th><th class="text-right">Kalan</th><th class="text-center">Durum</th></tr></thead>'
            + '<tbody>' + aylar.map(function (b) {
                return '<tr>'
                    + '<td><strong>' + ServisApp.esc(b.ay_adi) + '</strong></td>'
                    + '<td class="text-right tabular">' + ServisApp.para(b.tutar, birim) + '</td>'
                    + '<td class="text-right tabular">' + (Number(b.indirim) > 0 ? '-' + ServisApp.para(b.indirim, birim) : '-') + '</td>'
                    + '<td class="text-right tabular text-success">' + ServisApp.para(b.odenen, birim) + '</td>'
                    + '<td class="text-right tabular fw-extra ' + (Number(b.kalan_tutar) > 0 && b.durum !== 'pasif' ? 'text-danger' : 'text-muted') + '">' + (b.durum === 'pasif' ? '-' : ServisApp.para(b.kalan_tutar, birim)) + '</td>'
                    + '<td class="text-center">' + durumBadge(b) + '</td>'
                    + '</tr>';
            }).join('') + '</tbody></table></div>';

        var tahHtml = !tahsilatlar.length
            ? '<div class="card-body text-sm text-muted">Henüz ödeme kaydı bulunmamaktadır.</div>'
            : '<div class="tx-list">' + tahsilatlar.map(function (t) {
                var iptal = Number(t.iptal) === 1;
                return '<div class="tx-item ' + (iptal ? 'is-iptal' : '') + '" style="cursor:default;flex-wrap:wrap;gap:8px;">'
                    + '<div class="tx-main">'
                    + '<div class="tx-title">' + ServisApp.esc(t.makbuz_no) + (iptal ? ' <span class="badge badge-danger">İptal</span>' : '') + '</div>'
                    + '<div class="tx-sub">' + ServisApp.tarih(t.odeme_tarihi) + ' · ' + ServisApp.esc(t.odeme_yontemi_ad || '-') + (t.aylar_ozet ? ' · ' + ServisApp.esc(t.aylar_ozet) : '') + '</div>'
                    + '</div>'
                    + '<div class="row" style="gap:8px;">'
                    + '<strong class="tabular ' + (iptal ? 'text-danger' : 'text-success') + '">' + ServisApp.para(t.toplam_tutar, birim) + '</strong>'
                    + (WA_YETKI ? '<button type="button" class="btn btn-sm btn-whatsapp no-print js-ogr-rap-dekont" data-tid="' + t.id + '">Dekont</button>' : '')
                    + '</div></div>';
            }).join('') + '</div>';

        var sonuc = document.getElementById('ogrRapSonuc');
        sonuc.innerHTML = ''
            + '<div class="card">'
            + '<div class="card-body">'
            + '<div class="row-between" style="flex-wrap:wrap;gap:12px;">'
            + '<div><h2 style="margin:0;font-size:20px;color:var(--navy);">' + ServisApp.esc(ogr.ad_soyad) + '</h2>'
            + '<div class="text-sm text-muted">Veli: ' + ServisApp.esc(ogr.veli_ad_soyad || '-') + (ogr.veli_telefon ? ' · ' + ServisApp.esc(ogr.veli_telefon) : '') + '</div>'
            + '<div class="text-xs text-muted mt-1">' + ServisApp.esc([ogr.okul_adi, ogr.guzergah_adi, ogr.arac_adi].filter(Boolean).join(' · ') || ('Dönem: ' + ServisApp.tarih(ogr.donem_baslangic) + ' – ' + ServisApp.tarih(ogr.donem_bitis))) + '</div>'
            + '</div>'
            + '<div class="row-wrap no-print">'
            + (WA_YETKI ? '<button type="button" id="ogrRapPaylasBtn" class="btn btn-whatsapp btn-sm">📲 WhatsApp Öğrenci Raporu Paylaş</button>' : '')
            + (WA_YETKI ? '<button type="button" id="ogrBorcKartBtn" class="btn btn-warning btn-sm">📋 Borç Kartı Paylaş</button>' : '')
            + '<button type="button" class="btn btn-ghost btn-sm" onclick="window.print()">🖨️ Yazdır</button>'
            + '</div></div></div></div>'
            + '<div class="grid-3 mt-2 mb-2">'
            + '<div class="stat-card navy"><div class="stat-label">Toplam Tahakkuk</div><div class="stat-value">' + ServisApp.para(oz.toplam_borc || 0, birim) + '</div></div>'
            + '<div class="stat-card success"><div class="stat-label">Toplam Ödenen</div><div class="stat-value">' + ServisApp.para(oz.toplam_odenen || 0, birim) + '</div></div>'
            + '<div class="stat-card danger"><div class="stat-label">Kalan Borç</div><div class="stat-value">' + ServisApp.para(oz.kalan_borc || 0, birim) + '</div></div>'
            + '</div>'
            + '<div class="card"><div class="card-header"><h3 class="card-title">Ay Ay Borç & Ödeme Dökümü</h3></div>' + mobilAylar + tabloAylar + '</div>'
            + '<div class="card mt-2"><div class="card-header"><h3 class="card-title">Tahsilat Geçmişi</h3></div>' + tahHtml + '</div>';

        var rpBtn = document.getElementById('ogrRapPaylasBtn');
        if (rpBtn) rpBtn.addEventListener('click', function () { ServisPaylas.ogrenciRaporPaylas(r); });

        var bcBtn = document.getElementById('ogrBorcKartBtn');
        if (bcBtn) bcBtn.addEventListener('click', function () { ServisPaylas.borcSorguPaylas(r); });

        sonuc.querySelectorAll('.js-ogr-rap-dekont').forEach(function (btn) {
            btn.addEventListener('click', async function () {
                var tid = btn.getAttribute('data-tid');
                try {
                    var res = await ServisApp.api('api/tahsilat.php?islem=makbuz&id=' + encodeURIComponent(tid));
                    if (res.veri) await ServisPaylas.dekontPaylas(res.veri);
                } catch (e) {}
            });
        });
    }

    document.getElementById('ogrRapAra').addEventListener('input', ServisApp.debounce(function () {
        ogrenciAra(this.value.trim());
    }, 240));

    genelYukle();
    ogrenciAra('');
    if (INITIAL_OGR_ID > 0) {
        ogrenciRaporYukle(INITIAL_OGR_ID);
    }
})();
</script>
HTML;
require __DIR__ . '/includes/layout_alt.php';
