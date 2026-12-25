<?php
declare(strict_types=1);

/**
 * Özet Görünüm — KPI Kartları, Aylık Tahakkuk/Tahsilat Grafiği, Ödeme Yöntemleri & Gecikenler
 */

require_once __DIR__ . '/includes/bootstrap.php';

$kullanici = giris_zorunlu(false);
yetki_zorunlu('ozet_gor', false);

$seciliAy = trim((string)($_GET['ay'] ?? date('Y-m')));
if (!gecerli_ay_mi($seciliAy)) {
    $seciliAy = date('Y-m');
}
$aktifIsletmeId = aktif_isletme_id();
$ilkOzet = ozet_verileri($aktifIsletmeId, $seciliAy);

$whatsappYetki = yetki_var_mi('whatsapp_paylas', $kullanici);
$tahsilatEkleYetki = yetki_var_mi('tahsilat_ekle', $kullanici);

$sayfaBaslik = 'Özet Görünüm';
$aktifMenu = 'ozet';
require __DIR__ . '/includes/layout_ust.php';
?>

<div class="page-head">
    <div class="page-head-left">
        <a href="index.php" class="back-btn" aria-label="Ana Sayfa">←</a>
        <img class="page-head-icon icon-3d" src="assets/icons/ozet.png" alt="">
        <div>
            <h1 class="page-title">Özet Görünüm</h1>
            <p id="ozetAltBaslik" class="page-subtitle"><?= e((string)$ilkOzet['secili_ay_adi']) ?> · <?= e((string)($ilkOzet['isletme']['ad'] ?? '')) ?></p>
        </div>
    </div>
    <div class="page-head-actions">
        <button type="button" id="ayOncekiBtn" class="btn btn-ghost btn-sm" aria-label="Önceki Ay">‹</button>
        <input id="ozetAySec" type="month" class="form-control" style="min-height:38px;width:auto;padding:4px 10px;font-size:13.5px;" value="<?= e($seciliAy) ?>">
        <button type="button" id="aySonrakiBtn" class="btn btn-ghost btn-sm" aria-label="Sonraki Ay">›</button>
    </div>
</div>

<!-- 4 KPI Kartı -->
<section id="kpiGrid" class="grid-4 mb-3"></section>

<!-- 12 Aylık Tahakkuk vs Tahsilat Grafiği -->
<section class="card">
    <div class="card-header">
        <h2 class="card-title">Aylık Tahakkuk & Tahsilat Grafiği</h2>
        <div class="row" style="gap:10px;font-size:12px;font-weight:700;color:var(--muted);">
            <span class="row" style="gap:5px;"><span style="width:10px;height:10px;border-radius:3px;background:#CBD5E1;display:inline-block;"></span>Tahakkuk</span>
            <span class="row" style="gap:5px;"><span style="width:10px;height:10px;border-radius:3px;background:#0E9F6E;display:inline-block;"></span>Tahsilat</span>
        </div>
    </div>
    <div class="card-body">
        <div id="aylikGrafikWrap" class="chart-scroll"></div>
    </div>
</section>

<div class="grid-2 mt-2">
    <!-- Ödeme Yöntemi Dağılımı -->
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Ödeme Yöntemi Dağılımı</h2>
        </div>
        <div id="yontemDagilimWrap" class="card-body"></div>
    </section>

    <!-- Süper Yönetici İşletme Dağılımı -->
    <section id="isletmeDagilimCard" class="card" style="display:none;">
        <div class="card-header">
            <h2 class="card-title">İşletme Bazlı Özet</h2>
        </div>
        <div id="isletmeDagilimWrap" class="card-body"></div>
    </section>
</div>

<!-- En Çok Geciken Öğrenciler -->
<section class="card mt-2">
    <div class="card-header">
        <h2 class="card-title">En Çok Geciken Öğrenciler</h2>
        <a href="raporlar.php" class="btn btn-sm btn-ghost">Tüm Alacaklar →</a>
    </div>
    <div id="gecikenListeWrap" class="tx-list"></div>
</section>

<!-- Son Tahsilatlar -->
<section class="card mt-2">
    <div class="card-header">
        <h2 class="card-title">Son Tahsilatlar</h2>
        <?php if ($tahsilatEkleYetki): ?>
            <a href="tahsilat.php" class="btn btn-sm btn-success">+ Tahsilat Al</a>
        <?php endif; ?>
    </div>
    <div id="sonTahsilatWrap" class="tx-list"></div>
</section>

<?php
$ilkOzetJson = json_encode($ilkOzet, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$waJs = $whatsappYetki ? 'true' : 'false';
$tahJs = $tahsilatEkleYetki ? 'true' : 'false';
$ekScript = <<<HTML
<script>
(function () {
    var WA_YETKI = {$waJs};
    var TAH_YETKI = {$tahJs};
    var ayInput = document.getElementById('ozetAySec');
    var ayKisalt = { '01':'Oca','02':'Şub','03':'Mar','04':'Nis','05':'May','06':'Haz','07':'Tem','08':'Ağu','09':'Eyl','10':'Eki','11':'Kas','12':'Ara' };

    function render(data) {
        if (!data) return;
        var birim = data.para_birimi || '₺';
        var buAy = data.bu_ay || {};
        document.getElementById('ozetAltBaslik').textContent = (data.secili_ay_adi || '') + ' · ' + ((data.isletme && data.isletme.ad) || '');

        document.getElementById('kpiGrid').innerHTML = ''
            + '<div class="stat-card navy">'
            + '<div class="stat-label">Aktif Öğrenci</div>'
            + '<div class="stat-value">' + (data.aktif_ogrenci_sayisi || 0) + '</div>'
            + '<div class="stat-sub">Toplam: ' + (data.toplam_ogrenci_sayisi || 0) + ' · Pasif: ' + (data.pasif_ogrenci_sayisi || 0) + '</div>'
            + '</div>'
            + '<div class="stat-card success">'
            + '<div class="stat-label">Bu Ay Tahsilat</div>'
            + '<div class="stat-value">' + ServisApp.para(buAy.tahsilat_kasa || 0, birim) + '</div>'
            + '<div class="stat-sub">Dönem oranı: %' + Number(buAy.tahsilat_orani || 0).toFixed(1).replace('.', ',') + ' · ' + (buAy.makbuz_sayisi || 0) + ' makbuz</div>'
            + '</div>'
            + '<div class="stat-card warning">'
            + '<div class="stat-label">Toplam Alacak</div>'
            + '<div class="stat-value">' + ServisApp.para(data.toplam_kalan || 0, birim) + '</div>'
            + '<div class="stat-sub">' + (data.borclu_ogrenci_sayisi || 0) + ' borçlu öğrenci</div>'
            + '</div>'
            + '<div class="stat-card danger">'
            + '<div class="stat-label">Geciken Alacak</div>'
            + '<div class="stat-value">' + ServisApp.para(data.toplam_geciken || 0, birim) + '</div>'
            + '<div class="stat-sub">' + (data.geciken_ogrenci_sayisi || 0) + ' geciken öğrenci</div>'
            + '</div>';

        // 12 Aylık grafik
        var grafik = Array.isArray(data.aylik_grafik) ? data.aylik_grafik : [];
        var gWrap = document.getElementById('aylikGrafikWrap');
        if (!grafik.length) {
            gWrap.innerHTML = '<div class="empty-state" style="padding:20px;"><p style="margin:0;">Grafik için henüz aylık borç verisi yok.</p></div>';
        } else {
            var maxVal = grafik.reduce(function (m, a) {
                return Math.max(m, Number(a.beklenen || 0), Number(a.odenen || 0));
            }, 1);
            gWrap.innerHTML = '<div class="bar-chart">' + grafik.map(function (a) {
                var bh = Math.max(3, Math.round((Number(a.beklenen || 0) / maxVal) * 100));
                var oh = Math.max(Number(a.odenen) > 0 ? 3 : 0, Math.round((Number(a.odenen || 0) / maxVal) * 100));
                var parts = String(a.donem_ay || '').split('-');
                var lbl = (ayKisalt[parts[1]] || parts[1]) + ' ' + (parts[0] ? parts[0].slice(2) : '');
                var title = a.ay_adi + ' — Tahakkuk: ' + ServisApp.para(a.beklenen, birim) + ' | Tahsilat: ' + ServisApp.para(a.odenen, birim);
                return '<div class="bar-col" title="' + ServisApp.esc(title) + '">'
                    + '<div class="bar-pct">%' + Math.round(Number(a.oran || 0)) + '</div>'
                    + '<div class="bar-pair">'
                    + '<div class="bar-fill beklenen" style="height:' + bh + '%;"></div>'
                    + '<div class="bar-fill odenen" style="height:' + oh + '%;"></div>'
                    + '</div>'
                    + '<div class="bar-label">' + ServisApp.esc(lbl) + '</div>'
                    + '</div>';
            }).join('') + '</div>';
        }

        // Ödeme yöntemi dağılımı
        var yontemler = Array.isArray(data.odeme_yontemi_dagilimi) ? data.odeme_yontemi_dagilimi : [];
        var yWrap = document.getElementById('yontemDagilimWrap');
        if (!yontemler.length) {
            yWrap.innerHTML = '<div class="text-sm text-muted">Henüz tahsilat kaydı bulunmuyor.</div>';
        } else {
            var yTop = yontemler.reduce(function (s, x) { return s + Number(x.toplam || 0); }, 0) || 1;
            yWrap.innerHTML = yontemler.map(function (y) {
                var pct = Math.round((Number(y.toplam || 0) / yTop) * 100);
                return '<div class="progress-row">'
                    + '<div class="row-between text-sm"><strong>' + ServisApp.esc(y.ad) + ' (' + y.adet + ')</strong>'
                    + '<span class="fw-extra tabular">' + ServisApp.para(y.toplam, birim) + ' · %' + pct + '</span></div>'
                    + '<div class="progress-track"><div class="progress-fill success" style="width:' + pct + '%;"></div></div>'
                    + '</div>';
            }).join('');
        }

        // İşletme dağılımı
        var islDag = Array.isArray(data.isletme_dagilimi) ? data.isletme_dagilimi : [];
        var islCard = document.getElementById('isletmeDagilimCard');
        var islWrap = document.getElementById('isletmeDagilimWrap');
        if (islDag.length > 0) {
            islCard.style.display = 'block';
            islWrap.innerHTML = islDag.map(function (i) {
                var pct = Math.round(Number(i.tahsilat_orani || 0));
                return '<div class="progress-row">'
                    + '<div class="row-between text-sm"><strong>' + ServisApp.esc(i.ad) + ' (' + i.ogrenci_sayisi + ' öğr)</strong>'
                    + '<span class="fw-extra tabular text-danger">' + ServisApp.para(i.kalan_borc, i.para_birimi) + '</span></div>'
                    + '<div class="progress-track"><div class="progress-fill" style="width:' + pct + '%;"></div></div>'
                    + '<div class="text-xs text-muted">Tahsilat oranı: %' + pct + ' · Ödenen: ' + ServisApp.para(i.toplam_odenen, i.para_birimi) + '</div>'
                    + '</div>';
            }).join('');
        } else {
            islCard.style.display = 'none';
        }

        // Gecikenler
        var geciken = Array.isArray(data.en_cok_geciken) ? data.en_cok_geciken : [];
        var gecWrap = document.getElementById('gecikenListeWrap');
        if (!geciken.length) {
            gecWrap.innerHTML = '<div class="empty-state" style="padding:26px;"><div class="empty-state-ico">🎉</div><h3>Geciken ödeme yok</h3><p style="margin:0;">Tüm öğrencilerin vadesi geçmiş ödemeleri tamamlanmış.</p></div>';
        } else {
            gecWrap.innerHTML = geciken.map(function (o) {
                return '<div class="tx-item" style="cursor:default;flex-wrap:wrap;gap:10px;">'
                    + '<div class="tx-main">'
                    + '<div class="tx-title">' + ServisApp.esc(o.ad_soyad) + '</div>'
                    + '<div class="tx-sub">' + o.geciken_ay_sayisi + ' ay gecikmeli · Veli: ' + ServisApp.esc(o.veli_ad_soyad || '-') + '</div>'
                    + '</div>'
                    + '<div class="row" style="gap:7px;flex-wrap:wrap;">'
                    + '<strong class="tabular text-danger" style="font-size:14.5px;">' + ServisApp.para(o.geciken_borc, o.para_birimi || birim) + '</strong>'
                    + (WA_YETKI ? '<button type="button" class="btn btn-sm btn-whatsapp js-ozet-borc" data-oid="' + o.id + '">Borç Kartı</button>' : '')
                    + (TAH_YETKI ? '<a href="tahsilat.php?ogrenci_id=' + o.id + '" class="btn btn-sm btn-primary">Tahsilat</a>' : '')
                    + '</div></div>';
            }).join('');
            gecWrap.querySelectorAll('.js-ozet-borc').forEach(function (btn) {
                btn.addEventListener('click', async function () {
                    var oid = btn.getAttribute('data-oid');
                    try {
                        var res = await ServisApp.api('api/ogrenciler.php?islem=detay&id=' + encodeURIComponent(oid));
                        if (res.veri) await ServisPaylas.borcSorguPaylas(res.veri);
                    } catch (e) {}
                });
            });
        }

        // Son tahsilatlar
        var sonlar = Array.isArray(data.son_tahsilatlar) ? data.son_tahsilatlar : [];
        var sonWrap = document.getElementById('sonTahsilatWrap');
        if (!sonlar.length) {
            sonWrap.innerHTML = '<div class="empty-state" style="padding:24px;"><p style="margin:0;">Henüz tahsilat kaydı bulunmuyor.</p></div>';
        } else {
            sonWrap.innerHTML = sonlar.map(function (t) {
                return '<button type="button" class="tx-item js-ozet-dekont" data-tid="' + t.id + '">'
                    + '<div class="tx-main">'
                    + '<div class="tx-title">' + ServisApp.esc(t.ogrenci_ad_soyad) + '</div>'
                    + '<div class="tx-sub">' + ServisApp.esc(t.makbuz_no) + ' · ' + ServisApp.esc(t.odeme_tarihi_tr || ServisApp.tarih(t.odeme_tarihi)) + (t.odeme_yontemi_ad ? ' · ' + ServisApp.esc(t.odeme_yontemi_ad) : '') + '</div>'
                    + '</div>'
                    + '<div class="tx-right">'
                    + '<div class="tx-amount">' + ServisApp.para(t.toplam_tutar, t.para_birimi || birim) + '</div>'
                    + '<div class="text-xs text-muted">Dekont ↗</div>'
                    + '</div></button>';
            }).join('');
            sonWrap.querySelectorAll('.js-ozet-dekont').forEach(function (btn) {
                btn.addEventListener('click', async function () {
                    var tid = btn.getAttribute('data-tid');
                    try {
                        var res = await ServisApp.api('api/tahsilat.php?islem=makbuz&id=' + encodeURIComponent(tid));
                        if (res.veri) await ServisPaylas.dekontPaylas(res.veri);
                    } catch (e) {}
                });
            });
        }
    }

    async function yukleAy(ay) {
        if (!ay) return;
        try {
            var res = await ServisApp.api('api/ozet.php?ay=' + encodeURIComponent(ay));
            if (res.veri) {
                render(res.veri);
                try {
                    var url = new URL(window.location.href);
                    url.searchParams.set('ay', ay);
                    window.history.replaceState({}, '', url.toString());
                } catch (e) {}
            }
        } catch (e) {}
    }

    ayInput.addEventListener('change', function () { yukleAy(ayInput.value); });
    document.getElementById('ayOncekiBtn').addEventListener('click', function () {
        var yeni = ServisApp.ayFarkEkle(ayInput.value, -1);
        ayInput.value = yeni;
        yukleAy(yeni);
    });
    document.getElementById('aySonrakiBtn').addEventListener('click', function () {
        var yeni = ServisApp.ayFarkEkle(ayInput.value, 1);
        ayInput.value = yeni;
        yukleAy(yeni);
    });

    render({$ilkOzetJson});
})();
</script>
HTML;
require __DIR__ . '/includes/layout_alt.php';
