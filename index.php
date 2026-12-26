<?php
declare(strict_types=1);

/**
 * Ana Ekran — Mobil Kumanda Merkezi
 */

require_once __DIR__ . '/includes/bootstrap.php';

$kullanici = giris_zorunlu(false);
$aktifIsletmeId = aktif_isletme_id();
$aktifIsletme = isletme_bilgisi($aktifIsletmeId);
$paraBirimi = (string)($aktifIsletme['para_birimi'] ?? '₺');

$ozetYetki = yetki_var_mi('ozet_gor', $kullanici);
$ogrenciGorYetki = yetki_var_mi('ogrenci_gor', $kullanici);
$ogrenciEkleYetki = yetki_var_mi('ogrenci_ekle', $kullanici);
$tahsilatGorYetki = yetki_var_mi('tahsilat_gor', $kullanici);
$tahsilatEkleYetki = yetki_var_mi('tahsilat_ekle', $kullanici);
$raporYetki = yetki_var_mi('rapor_gor', $kullanici);
$tanimYetki = yetki_var_mi('tanim_yonet', $kullanici)
    || yetki_var_mi('kullanici_yonet', $kullanici)
    || yetki_var_mi('isletme_yonet', $kullanici)
    || yetki_var_mi('denetim_gor', $kullanici);

$ozet = $ozetYetki ? ozet_verileri($aktifIsletmeId, date('Y-m')) : null;
$sonTahsilatlar = $tahsilatGorYetki ? son_tahsilatlar(5, $aktifIsletmeId, false) : [];

$sayfaBaslik = 'Ana Sayfa';
$aktifMenu = 'anasayfa';
require __DIR__ . '/includes/layout_ust.php';
?>

<section class="hero-card">
    <div class="hero-top">
        <div style="min-width:0;">
            <div class="hero-kicker">
                <span>🚌</span>
                <span><?= e(ay_adi_tr(date('Y-m'))) ?></span>
            </div>
            <h1 class="hero-title"><?= e((string)($aktifIsletme['ad'] ?? 'Servis Takip')) ?></h1>
        </div>
        <?php if ($ozet !== null): ?>
            <div class="hero-rate-pill">
                <strong>%<?= e(number_format((float)$ozet['bu_ay']['tahsilat_orani'], 0, ',', '.')) ?></strong>
                <span>Bu Ay Oran</span>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($ozet !== null): ?>
        <?php $oran = max(0, min(100, (float)$ozet['bu_ay']['tahsilat_orani'])); ?>
        <div class="hero-progress" aria-label="Bu ay tahsilat oranı">
            <div class="hero-progress-bar" style="width: <?= $oran ?>%;"></div>
        </div>
        <div class="hero-stats">
            <div class="hero-stat-box">
                <div class="hero-stat-label">Bu Ay Tahsilat</div>
                <div class="hero-stat-value"><?= e(para_format((float)$ozet['bu_ay']['tahsilat_kasa'], $paraBirimi)) ?></div>
            </div>
            <div class="hero-stat-box">
                <div class="hero-stat-label">Toplam Alacak</div>
                <div class="hero-stat-value amber"><?= e(para_format((float)$ozet['toplam_kalan'], $paraBirimi)) ?></div>
            </div>
            <div class="hero-stat-box desktop-only">
                <div class="hero-stat-label">Aktif Öğrenci</div>
                <div class="hero-stat-value"><?= (int)$ozet['aktif_ogrenci_sayisi'] ?></div>
            </div>
            <div class="hero-stat-box desktop-only">
                <div class="hero-stat-label">Geciken Alacak</div>
                <div class="hero-stat-value"><?= e(para_format((float)$ozet['toplam_geciken'], $paraBirimi)) ?></div>
            </div>
        </div>
    <?php else: ?>
        <p style="margin:10px 0 0;color:rgba(255,255,255,0.82);font-size:13.5px;">
            Hoş geldiniz, <strong><?= e((string)$kullanici['ad_soyad']) ?></strong>. Aşağıdaki hızlı menüden işlemlerinizi gerçekleştirebilirsiniz.
        </p>
    <?php endif; ?>
</section>

<!-- Büyük 3D İkonlu Ana Buton Izgarası -->
<section class="tile-grid" aria-label="Hızlı işlemler">
    <?php if ($ogrenciEkleYetki): ?>
        <a href="ogrenci_kayit.php" class="tile-card tile-blue">
            <span class="tile-icon-wrap">
                <img class="icon-3d" src="assets/icons/kayit.png" alt="" width="64" height="64">
            </span>
            <span class="tile-title">Öğrenci Kayıt</span>
            <span class="tile-desc">Yeni kayıt & dönem borçlandırma</span>
        </a>
    <?php endif; ?>

    <?php if ($tahsilatEkleYetki): ?>
        <a href="tahsilat.php" class="tile-card tile-green">
            <span class="tile-icon-wrap">
                <img class="icon-3d" src="assets/icons/tahsilat.png" alt="" width="64" height="64">
            </span>
            <span class="tile-title">Tahsilat</span>
            <span class="tile-desc">Hızlı ödeme al & dekont paylaş</span>
        </a>
    <?php endif; ?>

    <?php if ($ogrenciGorYetki): ?>
        <a href="ogrenciler.php" class="tile-card tile-amber">
            <span class="tile-icon-wrap">
                <img class="icon-3d" src="assets/icons/liste.png" alt="" width="64" height="64">
            </span>
            <span class="tile-title">Öğrenci Listesi</span>
            <span class="tile-desc">Ara, filtrele & WhatsApp kartı</span>
        </a>
    <?php endif; ?>

    <?php if ($ozetYetki): ?>
        <a href="ozet.php" class="tile-card tile-indigo">
            <span class="tile-icon-wrap">
                <img class="icon-3d" src="assets/icons/ozet.png" alt="" width="64" height="64">
            </span>
            <span class="tile-title">Özet Görünüm</span>
            <span class="tile-desc">Aylık grafik & gecikenler</span>
        </a>
    <?php endif; ?>

    <?php if ($raporYetki): ?>
        <a href="raporlar.php" class="tile-card tile-coral">
            <span class="tile-icon-wrap">
                <img class="icon-3d" src="assets/icons/rapor.png" alt="" width="64" height="64">
            </span>
            <span class="tile-title">Raporlar</span>
            <span class="tile-desc">Genel & öğrenci alacak dökümü</span>
        </a>
    <?php endif; ?>

    <?php if ($tanimYetki): ?>
        <a href="tanimlamalar.php" class="tile-card tile-navy">
            <span class="tile-icon-wrap">
                <img class="icon-3d" src="assets/icons/tanimlamalar.png" alt="" width="64" height="64">
            </span>
            <span class="tile-title">Tanımlamalar</span>
            <span class="tile-desc">İşletme, okul, rol & ayarlar</span>
        </a>
    <?php endif; ?>
</section>

<section id="pwaInstallBanner" class="card" style="display:none;flex-direction:row;align-items:center;justify-content:space-between;gap:12px;padding:14px 16px;background:linear-gradient(135deg,#FFFBEB,#FEF3C7);border:1px solid #FCD34D;">
    <div style="display:flex;align-items:center;gap:12px;min-width:0;">
        <img src="assets/icons/logo.png" alt="" width="44" height="44" style="border-radius:12px;flex-shrink:0;">
        <div style="min-width:0;">
            <strong style="display:block;font-size:14px;color:#13233A;">Mobil Uygulamayı İndir</strong>
            <span style="display:block;font-size:12px;color:#78350F;">Ana ekranınıza ekleyip tek dokunuşla açın.</span>
        </div>
    </div>
    <div style="display:flex;align-items:center;gap:6px;flex-shrink:0;">
        <button type="button" class="btn btn-primary btn-sm" data-pwa-install>📲 İndir</button>
        <button type="button" class="btn btn-ghost btn-sm" data-pwa-dismiss aria-label="Gizle" style="padding:0 10px;">&times;</button>
    </div>
</section>

<?php if ($ogrenciGorYetki): ?>
    <section class="card">
        <div class="card-body">
            <label class="form-label" for="hizliOgrenciAra">Hızlı Öğrenci Bul</label>
            <div class="search-box">
                <span class="search-box-icon" aria-hidden="true">🔍</span>
                <input id="hizliOgrenciAra" type="search" class="form-control" placeholder="Öğrenci, veli veya telefon yazın…" autocomplete="off">
                <button type="button" class="search-clear" aria-label="Temizle">&times;</button>
            </div>
            <div id="hizliSonuclar" class="stack-sm mt-2" style="display:none;"></div>
        </div>
    </section>
<?php endif; ?>

<?php if ($tahsilatGorYetki): ?>
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Son 5 Tahsilat</h2>
            <?php if ($tahsilatEkleYetki): ?>
                <a href="tahsilat.php" class="btn btn-sm btn-ghost">+ Yeni Tahsilat</a>
            <?php endif; ?>
        </div>
        <?php if (empty($sonTahsilatlar)): ?>
            <div class="empty-state">
                <div class="empty-state-ico">🧾</div>
                <h3>Henüz tahsilat kaydı yok</h3>
                <p>İlk ödemeyi kaydettiğinizde makbuzlar burada listelenir.</p>
                <?php if ($tahsilatEkleYetki): ?>
                    <a href="tahsilat.php" class="btn btn-primary btn-sm">Tahsilat Ekranına Git</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="tx-list">
                <?php foreach ($sonTahsilatlar as $t): ?>
                    <button type="button" class="tx-item js-dekont-ac" data-id="<?= (int)$t['id'] ?>">
                        <div class="tx-main">
                            <div class="tx-title"><?= e((string)$t['ogrenci_ad_soyad']) ?></div>
                            <div class="tx-sub">
                                <?= e((string)$t['makbuz_no']) ?> · <?= e((string)$t['odeme_tarihi_tr']) ?>
                                <?php if ($t['odeme_yontemi_ad'] !== ''): ?> · <?= e((string)$t['odeme_yontemi_ad']) ?><?php endif; ?>
                                <?php if ($t['aylar_ozet'] !== ''): ?> · <?= e((string)$t['aylar_ozet']) ?><?php endif; ?>
                            </div>
                        </div>
                        <div class="tx-right">
                            <div class="tx-amount"><?= e(para_format((float)$t['toplam_tutar'], (string)$t['para_birimi'])) ?></div>
                            <div class="text-xs text-muted">Dekont ↗</div>
                        </div>
                    </button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php
$tahsilatEkleJs = $tahsilatEkleYetki ? 'true' : 'false';
$ekScript = <<<HTML
<script>
(function () {
    var tahsilatEkleYetki = {$tahsilatEkleJs};
    var inp = document.getElementById('hizliOgrenciAra');
    var box = document.getElementById('hizliSonuclar');

    if (inp && box) {
        var ara = ServisApp.debounce(async function () {
            var q = inp.value.trim();
            if (q.length < 2) {
                box.style.display = 'none';
                box.innerHTML = '';
                return;
            }
            try {
                var res = await ServisApp.api('api/ogrenciler.php?islem=liste&q=' + encodeURIComponent(q), { sessiz: true });
                var liste = (res.veri && res.veri.liste) ? res.veri.liste.slice(0, 6) : [];
                if (!liste.length) {
                    box.innerHTML = '<div class="text-sm text-muted" style="padding:8px 4px;">Eşleşen öğrenci bulunamadı.</div>';
                    box.style.display = 'flex';
                    return;
                }
                box.innerHTML = liste.map(function (o) {
                    var hedef = tahsilatEkleYetki
                        ? 'tahsilat.php?ogrenci_id=' + o.id
                        : 'ogrenciler.php?q=' + encodeURIComponent(o.ad_soyad);
                    var kalan = Number(o.kalan_borc || 0);
                    var cls = Number(o.geciken_borc) > 0 ? 'danger' : (kalan <= 0 ? 'success' : '');
                    return '<a href="' + hedef + '" class="student-card" style="padding:11px 13px;box-shadow:none;border-color:var(--border);">'
                        + '<div class="student-avatar ' + ServisApp.esc(o.odeme_durumu) + '" style="width:38px;height:38px;font-size:13px;">' + ServisApp.esc(ServisApp.initials(o.ad_soyad)) + '</div>'
                        + '<div class="student-main">'
                        + '<div class="student-name" style="font-size:14.5px;">' + ServisApp.esc(o.ad_soyad) + '</div>'
                        + '<div class="student-meta">' + ServisApp.esc([o.veli_ad_soyad, o.okul_adi].filter(Boolean).join(' · ') || o.veli_telefon || '—') + '</div>'
                        + '</div>'
                        + '<div class="student-right">'
                        + '<div class="student-amount ' + cls + '" style="font-size:14px;">' + (kalan > 0 ? ServisApp.para(kalan, o.para_birimi) : 'Borcu Yok') + '</div>'
                        + '<div class="text-xs text-muted">' + (tahsilatEkleYetki ? 'Tahsilat →' : 'Gör →') + '</div>'
                        + '</div>'
                        + '</a>';
                }).join('');
                box.style.display = 'flex';
            } catch (e) {
                box.style.display = 'none';
            }
        }, 250);
        inp.addEventListener('input', ara);
    }

    document.querySelectorAll('.js-dekont-ac').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            var id = btn.getAttribute('data-id');
            if (!id) return;
            try {
                var res = await ServisApp.api('api/tahsilat.php?islem=makbuz&id=' + encodeURIComponent(id));
                if (res.veri) {
                    await ServisPaylas.dekontPaylas(res.veri);
                }
            } catch (e) {}
        });
    });
})();
</script>
HTML;
require __DIR__ . '/includes/layout_alt.php';
