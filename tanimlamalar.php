<?php
declare(strict_types=1);

/**
 * Süper Yönetici & Dinamik Tanımlamalar Paneli.
 * İşletmeler, Kullanıcılar, Roller & Granüler Yetkiler, Dinamik Sözlükler,
 * Sistem & WhatsApp Ayarları ve Canlı Denetim Günlüğü (Audit Log).
 *
 * Hiçbir liste, rol veya yetki sabit kodlanmaz; tümü veritabanından dinamik yönetilir.
 */

require_once __DIR__ . '/includes/bootstrap.php';

$aktifKullanici = giris_zorunlu();
$superAdmin = super_admin_mi($aktifKullanici);
$yetkiTanim = yetki_var_mi('tanim_yonet', $aktifKullanici);
$yetkiKullanici = yetki_var_mi('kullanici_yonet', $aktifKullanici);
$yetkiIsletme = yetki_var_mi('isletme_yonet', $aktifKullanici);
$yetkiDenetim = yetki_var_mi('denetim_gor', $aktifKullanici);
$yetkiRolGor = $superAdmin || $yetkiKullanici;
$yetkiRolYonet = $superAdmin;
$erisimVar = $superAdmin || $yetkiTanim || $yetkiKullanici || $yetkiIsletme || $yetkiDenetim;

$sayfaBaslik = 'Tanımlamalar & Yönetim';
$aktifMenu = 'tanimlamalar';

$sekmeler = [];
if ($yetkiTanim) {
    $sekmeler[] = ['id' => 'sozluk', 'etiket' => 'Sözlükler', 'ikon' => '📚'];
}
if ($yetkiKullanici) {
    $sekmeler[] = ['id' => 'kullanicilar', 'etiket' => 'Kullanıcılar', 'ikon' => '👥'];
}
if ($yetkiRolGor) {
    $sekmeler[] = ['id' => 'roller', 'etiket' => 'Roller & Yetkiler', 'ikon' => '🛡️'];
}
if ($yetkiIsletme || $superAdmin) {
    $sekmeler[] = ['id' => 'isletmeler', 'etiket' => 'İşletmeler', 'ikon' => '🏢'];
}
if ($yetkiTanim) {
    $sekmeler[] = ['id' => 'ayarlar', 'etiket' => 'Sistem & WhatsApp', 'ikon' => '⚙️'];
}
if ($yetkiDenetim) {
    $sekmeler[] = ['id' => 'denetim', 'etiket' => 'Kullanıcı Takibi / Log', 'ikon' => '📜'];
}

$istenenSekme = trim((string)($_GET['sekme'] ?? ''));
$izinliSekmeIds = array_column($sekmeler, 'id');
$aktifSekme = in_array($istenenSekme, $izinliSekmeIds, true)
    ? $istenenSekme
    : ($izinliSekmeIds[0] ?? '');

$jsAyar = [
    'csrf' => csrf_token(),
    'superAdmin' => $superAdmin,
    'aktifKullaniciId' => (int)$aktifKullanici['id'],
    'kendiIsletmeId' => $aktifKullanici['isletme_id'],
    'seciliIsletmeId' => aktif_isletme_id(),
    'yetkiler' => [
        'tanim_yonet' => $yetkiTanim,
        'kullanici_yonet' => $yetkiKullanici,
        'isletme_yonet' => $yetkiIsletme || $superAdmin,
        'denetim_gor' => $yetkiDenetim,
        'rol_gor' => $yetkiRolGor,
        'rol_yonet' => $yetkiRolYonet,
    ],
    'aktifSekme' => $aktifSekme,
];

if (!$erisimVar) {
    http_response_code(403);
}

require __DIR__ . '/includes/layout_ust.php';
?>
<style>
/* ============================================================================
   Tanımlamalar & Süper Yönetici Paneli — Sayfaya Özel Tamamlayıcı Stiller
   (app.css tasarım sistemi değişkenleriyle tam uyumlu)
   ============================================================================ */
.adm-scope-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: var(--radius-pill, 999px);
    background: var(--amber-soft, #FEF3C7);
    border: 1.5px solid var(--amber-border, #FCD34D);
    color: #78350F;
    font-size: 12.5px;
    font-weight: 700;
}
.adm-scope-pill button {
    border: 0;
    background: rgba(120, 53, 15, 0.14);
    color: #78350F;
    border-radius: 999px;
    padding: 2px 8px;
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
}
.adm-scope-pill button:hover {
    background: rgba(120, 53, 15, 0.24);
}
.adm-kpi-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 10px;
    margin-bottom: 16px;
}
@media (min-width: 900px) {
    .adm-kpi-grid {
        grid-template-columns: repeat(4, 1fr);
        gap: 12px;
    }
}
.adm-toolbar {
    display: flex;
    flex-direction: column;
    gap: 10px;
    margin-bottom: 14px;
}
@media (min-width: 720px) {
    .adm-toolbar {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
    }
    .adm-toolbar .search-box {
        max-width: 340px;
    }
}
.adm-filter-row {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
}
.adm-filter-select {
    min-height: 44px;
    padding: 8px 34px 8px 12px;
    font-size: 13.5px;
    width: auto;
    min-width: 145px;
    flex: 1 1 140px;
    background-color: var(--surface, #fff);
}
.adm-card-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 12px;
}
@media (min-width: 700px) {
    .adm-card-grid.cols-2 {
        grid-template-columns: repeat(2, 1fr);
    }
}
@media (min-width: 1020px) {
    .adm-card-grid.cols-3 {
        grid-template-columns: repeat(3, 1fr);
    }
}
.adm-item-card {
    background: var(--surface, #fff);
    border: 1px solid rgba(228, 234, 242, 0.95);
    border-radius: var(--radius-lg, 18px);
    padding: 15px 16px;
    box-shadow: var(--shadow-card, 0 8px 24px -10px rgba(15, 29, 54, 0.1));
    display: flex;
    flex-direction: column;
    gap: 10px;
    transition: border-color 0.16s ease, box-shadow 0.16s ease;
}
.adm-item-card:hover {
    border-color: var(--border-strong, #CDD7E5);
}
.adm-item-card.is-pasif {
    opacity: 0.72;
    background: var(--surface-soft, #F8FAFD);
}
.adm-item-card.is-watching {
    border: 2px solid var(--amber, #F59E0B);
    background: linear-gradient(180deg, #FFFDF5 0%, #FFFFFF 42%);
}
.adm-item-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 10px;
}
.adm-item-title-wrap {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 0;
    flex: 1;
}
.adm-avatar {
    width: 44px;
    height: 44px;
    border-radius: 14px;
    background: var(--navy-soft, #E9EEF6);
    color: var(--navy, #13233A);
    font-size: 15px;
    font-weight: 800;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}
.adm-avatar.super {
    background: linear-gradient(135deg, var(--navy, #13233A), var(--navy-2, #1D3557));
    color: var(--amber, #F59E0B);
}
.adm-avatar.biz {
    background: var(--amber-soft, #FEF3C7);
    color: #92400E;
    font-size: 20px;
}
.adm-avatar.role {
    background: var(--info-soft, #EFF6FF);
    color: var(--info, #2563EB);
    font-size: 20px;
}
.adm-avatar.pasif {
    background: #E2E8F0;
    color: var(--muted, #5B6B82);
}
.adm-item-title {
    margin: 0;
    font-size: 15.5px;
    font-weight: 800;
    color: var(--navy, #13233A);
    line-height: 1.25;
    word-break: break-word;
}
.adm-item-sub {
    font-size: 12.5px;
    font-weight: 600;
    color: var(--muted, #5B6B82);
    margin-top: 2px;
    word-break: break-word;
}
.adm-meta-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}
.adm-chip {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 4px 9px;
    border-radius: 10px;
    background: var(--surface-soft, #F8FAFD);
    border: 1px solid var(--border, #E4EAF2);
    color: var(--text-2, #33455E);
    font-size: 12px;
    font-weight: 600;
}
.adm-chip code {
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 11.5px;
    color: var(--navy, #13233A);
}
.adm-chip-copy {
    cursor: pointer;
}
.adm-chip-copy:hover {
    background: var(--amber-soft, #FEF3C7);
    border-color: var(--amber-border, #FCD34D);
}
.adm-login-box {
    background: var(--surface-soft, #F8FAFD);
    border: 1px solid var(--border, #E4EAF2);
    border-radius: 12px;
    padding: 9px 12px;
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
    font-size: 12px;
}
.adm-login-box span {
    display: block;
    color: var(--muted, #5B6B82);
    font-weight: 600;
    font-size: 11px;
    margin-bottom: 1px;
}
.adm-login-box strong {
    color: var(--navy, #13233A);
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    word-break: break-all;
}
.adm-biz-stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 8px;
}
.adm-biz-stat {
    background: var(--surface-soft, #F8FAFD);
    border: 1px solid var(--border, #E4EAF2);
    border-radius: 12px;
    padding: 9px 10px;
    text-align: center;
}
.adm-biz-stat span {
    display: block;
    font-size: 11px;
    font-weight: 700;
    color: var(--muted, #5B6B82);
}
.adm-biz-stat strong {
    display: block;
    margin-top: 2px;
    font-size: 14.5px;
    font-weight: 800;
    color: var(--navy, #13233A);
    font-variant-numeric: tabular-nums;
}
.adm-biz-stat.money strong {
    color: var(--success-dark, #0A7B55);
}
.adm-card-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
    padding-top: 8px;
    border-top: 1px solid var(--border, #E4EAF2);
    margin-top: auto;
}
.adm-card-actions .btn-sm {
    flex: 1 1 auto;
}

/* Anahtar (Toggle Switch) */
.adm-switch {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    cursor: pointer;
    min-height: 40px;
    font-size: 14px;
    font-weight: 700;
    color: var(--text-2, #33455E);
    user-select: none;
}
.adm-switch input {
    appearance: none;
    -webkit-appearance: none;
    width: 46px;
    height: 26px;
    border-radius: 999px;
    background: #CBD5E1;
    position: relative;
    cursor: pointer;
    transition: background 0.18s ease;
    flex-shrink: 0;
}
.adm-switch input::after {
    content: "";
    position: absolute;
    width: 20px;
    height: 20px;
    border-radius: 50%;
    background: #FFFFFF;
    top: 3px;
    left: 3px;
    box-shadow: 0 2px 5px rgba(15, 29, 54, 0.22);
    transition: transform 0.18s ease;
}
.adm-switch input:checked {
    background: var(--success, #0E9F6E);
}
.adm-switch input:checked::after {
    transform: translateX(20px);
}
.adm-switch input:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

/* İzin Matrisi (Rol Modalı) */
.modal-box.wide {
    max-width: 720px;
}
.perm-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 12px;
    padding: 10px 12px;
    border-radius: 12px;
    background: var(--surface-soft, #F8FAFD);
    border: 1px solid var(--border, #E4EAF2);
}
.perm-group {
    border: 1px solid var(--border, #E4EAF2);
    border-radius: 14px;
    overflow: hidden;
    margin-bottom: 12px;
    background: var(--surface, #fff);
}
.perm-group-head {
    padding: 10px 14px;
    background: var(--navy-soft, #E9EEF6);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}
.perm-group-head strong {
    font-size: 13.5px;
    font-weight: 800;
    color: var(--navy, #13233A);
}
.perm-group-actions {
    display: flex;
    gap: 6px;
}
.perm-mini-btn {
    border: 1px solid var(--border-strong, #CDD7E5);
    background: var(--surface, #fff);
    color: var(--navy, #13233A);
    border-radius: 8px;
    padding: 4px 9px;
    font-size: 11.5px;
    font-weight: 700;
    cursor: pointer;
}
.perm-mini-btn:hover {
    background: var(--amber-soft, #FEF3C7);
    border-color: var(--amber-border, #FCD34D);
}
.perm-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 1px;
    background: var(--border, #E4EAF2);
}
@media (min-width: 600px) {
    .perm-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}
.perm-item {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 11px 13px;
    background: var(--surface, #fff);
    cursor: pointer;
    transition: background 0.14s ease;
}
.perm-item:hover {
    background: var(--surface-soft, #F8FAFD);
}
.perm-item.checked {
    background: #F4FCF9;
}
.perm-item input[type="checkbox"] {
    width: 20px;
    height: 20px;
    margin-top: 2px;
    accent-color: var(--navy, #13233A);
    flex-shrink: 0;
    cursor: pointer;
}
.perm-item-text strong {
    display: block;
    font-size: 13.5px;
    font-weight: 700;
    color: var(--navy, #13233A);
    line-height: 1.25;
}
.perm-item-text small {
    display: block;
    margin-top: 2px;
    font-size: 11.5px;
    color: var(--muted, #5B6B82);
    line-height: 1.35;
}

/* Şablon Değişken Çipleri */
.tpl-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-bottom: 12px;
}
.tpl-chip {
    border: 1px solid var(--amber-border, #FCD34D);
    background: var(--amber-soft, #FEF3C7);
    color: #78350F;
    border-radius: 999px;
    padding: 5px 10px;
    font-size: 12px;
    font-weight: 700;
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    cursor: pointer;
    transition: transform 0.1s ease, background 0.14s ease;
}
.tpl-chip:hover {
    background: #FDE68A;
}
.tpl-chip:active {
    transform: scale(0.96);
}
.tpl-chip.alt {
    border-color: var(--border-strong, #CDD7E5);
    background: var(--surface-soft, #F8FAFD);
    color: var(--navy, #13233A);
}
.tpl-chip.alt:hover {
    background: var(--navy-soft, #E9EEF6);
}

/* Denetim Günlüğü Zaman Çizelgesi */
.audit-timeline {
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.audit-row {
    position: relative;
    background: var(--surface, #fff);
    border: 1px solid rgba(228, 234, 242, 0.95);
    border-radius: 16px;
    padding: 13px 15px 13px 18px;
    box-shadow: var(--shadow-xs, 0 2px 6px rgba(15, 29, 54, 0.05));
    display: flex;
    flex-direction: column;
    gap: 7px;
}
.audit-row::before {
    content: "";
    position: absolute;
    left: 0;
    top: 12px;
    bottom: 12px;
    width: 4px;
    border-radius: 0 4px 4px 0;
    background: var(--audit-color, var(--navy, #13233A));
}
.audit-row.ok { --audit-color: var(--success, #0E9F6E); }
.audit-row.warn { --audit-color: var(--amber, #F59E0B); }
.audit-row.err { --audit-color: var(--danger, #DC2626); }
.audit-row.info { --audit-color: var(--info, #2563EB); }
.audit-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 6px;
}
.audit-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    font-size: 12.5px;
    color: var(--muted, #5B6B82);
    font-weight: 600;
}
.audit-meta strong {
    color: var(--navy, #13233A);
}
.audit-time {
    font-size: 12px;
    font-weight: 700;
    color: var(--muted, #5B6B82);
    font-variant-numeric: tabular-nums;
}
.audit-details {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
}
.pw-wrap {
    position: relative;
}
.pw-wrap .form-control {
    padding-right: 70px;
}
.pw-eye {
    position: absolute;
    right: 8px;
    top: 50%;
    transform: translateY(-50%);
    border: 0;
    background: var(--navy-soft, #E9EEF6);
    color: var(--navy, #13233A);
    border-radius: 9px;
    padding: 6px 10px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
}
.pw-strength {
    height: 6px;
    border-radius: 999px;
    background: #E2E8F0;
    overflow: hidden;
    margin-top: 6px;
}
.pw-strength > div {
    height: 100%;
    width: 0;
    border-radius: 999px;
    transition: width 0.2s ease, background 0.2s ease;
}
.adm-pill-count {
    display: inline-grid;
    place-items: center;
    min-width: 20px;
    height: 20px;
    padding: 0 6px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 800;
    background: rgba(19, 35, 58, 0.10);
    color: inherit;
}
.pill.active .adm-pill-count {
    background: rgba(255, 255, 255, 0.22);
    color: #FFFFFF;
}
.adm-pager {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-top: 14px;
    padding: 10px 12px;
    background: var(--surface, #fff);
    border-radius: var(--radius-md, 14px);
    border: 1px solid var(--border, #E4EAF2);
}
.adm-tabs-sticky {
    position: sticky;
    top: calc(var(--topbar-h, 64px) + env(safe-area-inset-top, 0px));
    z-index: 24;
    background: rgba(245, 247, 251, 0.94);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    padding: 6px 0 4px;
    margin-bottom: 12px;
}
.adm-tabs-sticky .tabs-bar {
    margin-bottom: 0;
}
.adm-icon-fallback {
    width: 44px;
    height: 44px;
    border-radius: 13px;
    background: var(--amber-soft, #FEF3C7);
    display: none;
    place-items: center;
    font-size: 22px;
    flex-shrink: 0;
}
</style>

<div class="page-head">
    <div class="page-head-left">
        <a href="index.php" class="back-btn" aria-label="Ana Sayfaya Dön" title="Ana Sayfa">‹</a>
        <img src="assets/icons/tanimlamalar.png" alt="Tanımlamalar" class="page-head-icon icon-3d"
             onerror="this.style.display='none';this.nextElementSibling.style.display='grid';">
        <div class="adm-icon-fallback" aria-hidden="true">⚙️</div>
        <div>
            <h1 class="page-title">Tanımlamalar &amp; Yönetim</h1>
            <p class="page-subtitle">
                <?= $superAdmin ? 'Süper Yönetici kontrol merkezi — tüm işletmeler, yetkiler ve canlı takip' : 'Dinamik sözlükler, kullanıcılar ve sistem ayarları' ?>
            </p>
        </div>
    </div>
    <div class="page-head-actions">
        <?php if ($superAdmin): ?>
            <span class="adm-scope-pill" id="scopePill">
                <span id="scopePillText">İzleme: Tüm İşletmeler</span>
                <button type="button" id="scopeResetBtn" style="display:none;">Tümüne Dön</button>
            </span>
        <?php endif; ?>
        <?php if ($erisimVar): ?>
            <button type="button" class="btn btn-ghost btn-sm" id="btnGenelYenile">↻ Yenile</button>
        <?php endif; ?>
    </div>
</div>

<?php if (!$erisimVar): ?>
    <div class="card">
        <div class="card-body">
            <div class="empty-state">
                <div class="empty-state-ico">🔒</div>
                <h3>Erişim Yetkiniz Bulunmuyor</h3>
                <p>Tanımlamalar ve yönetim ekranını görüntülemek için ilgili yönetim yetkilerinden en az birine sahip olmanız gerekir.</p>
                <a href="index.php" class="btn btn-primary">Ana Sayfaya Dön</a>
            </div>
        </div>
    </div>
<?php else: ?>

<!-- Dinamik KPI Özeti -->
<div class="adm-kpi-grid" id="admKpiGrid">
    <?php if ($yetkiIsletme || $superAdmin): ?>
        <div class="stat-card navy">
            <div class="stat-label">İşletmeler</div>
            <div class="stat-value" id="kpiIsletme">-</div>
            <div class="stat-sub" id="kpiIsletmeAlt">Aktif kayıtlar</div>
        </div>
    <?php endif; ?>
    <?php if ($yetkiKullanici): ?>
        <div class="stat-card success">
            <div class="stat-label">Kullanıcılar</div>
            <div class="stat-value" id="kpiKullanici">-</div>
            <div class="stat-sub" id="kpiKullaniciAlt">Aktif hesaplar</div>
        </div>
    <?php endif; ?>
    <?php if ($yetkiRolGor): ?>
        <div class="stat-card warning">
            <div class="stat-label">Roller</div>
            <div class="stat-value" id="kpiRol">-</div>
            <div class="stat-sub" id="kpiRolAlt">Yetki şablonu</div>
        </div>
    <?php endif; ?>
    <?php if ($yetkiTanim): ?>
        <div class="stat-card navy">
            <div class="stat-label">Sözlük Öğeleri</div>
            <div class="stat-value" id="kpiTanim">-</div>
            <div class="stat-sub">5 dinamik kategori</div>
        </div>
    <?php elseif ($yetkiDenetim): ?>
        <div class="stat-card danger">
            <div class="stat-label">Son Log</div>
            <div class="stat-value" id="kpiDenetim">-</div>
            <div class="stat-sub">Denetim kaydı</div>
        </div>
    <?php endif; ?>
</div>

<!-- 6 Yatay Kaydırılabilir Yönetim Sekmesi -->
<div class="adm-tabs-sticky">
    <div class="tabs-bar" role="tablist" aria-label="Yönetim Sekmeleri" id="admTabsBar">
        <?php foreach ($sekmeler as $s): ?>
            <button type="button"
                    class="tab-btn <?= $s['id'] === $aktifSekme ? 'active' : '' ?>"
                    role="tab"
                    aria-selected="<?= $s['id'] === $aktifSekme ? 'true' : 'false' ?>"
                    data-tab="<?= e($s['id']) ?>">
                <?= e($s['ikon']) ?> <?= e($s['etiket']) ?>
            </button>
        <?php endforeach; ?>
    </div>
</div>

<div id="admLoading" class="stack-md">
    <div class="skeleton"></div>
    <div class="skeleton"></div>
    <div class="skeleton"></div>
</div>

<div id="admContent" style="display:none;">

    <!-- ================= SEKME 1: DİNAMİK SÖZLÜKLER ================= -->
    <?php if ($yetkiTanim): ?>
    <section class="tab-panel <?= $aktifSekme === 'sozluk' ? 'active' : '' ?>" id="panel-sozluk" data-panel="sozluk">
        <div class="pill-row mb-2" id="tanimTipPills"></div>

        <div class="adm-toolbar">
            <div class="adm-filter-row" style="flex:1;">
                <div class="search-box">
                    <span class="search-box-icon">🔍</span>
                    <input type="search" class="form-control" id="tanimAra" placeholder="Ad, kod, şoför veya açıklama ara...">
                    <button type="button" class="search-clear" data-clear="tanimAra" aria-label="Temizle">×</button>
                </div>
                <?php if ($superAdmin): ?>
                    <select class="form-control adm-filter-select" id="tanimKapsamFiltre" aria-label="İşletme filtresi">
                        <option value="">Tüm Kapsamlar</option>
                        <option value="0">Sadece Genel (Tümü)</option>
                    </select>
                <?php endif; ?>
            </div>
            <button type="button" class="btn btn-primary" id="btnTanimEkle">+ Yeni Tanım</button>
        </div>

        <div id="tanimListe" class="adm-card-grid cols-2"></div>
    </section>
    <?php endif; ?>

    <!-- ================= SEKME 2: KULLANICILAR ================= -->
    <?php if ($yetkiKullanici): ?>
    <section class="tab-panel <?= $aktifSekme === 'kullanicilar' ? 'active' : '' ?>" id="panel-kullanicilar" data-panel="kullanicilar">
        <div class="adm-toolbar">
            <div class="adm-filter-row" style="flex:1;">
                <div class="search-box">
                    <span class="search-box-icon">🔍</span>
                    <input type="search" class="form-control" id="kulAra" placeholder="Ad, @kullanıcı adı veya telefon ara...">
                    <button type="button" class="search-clear" data-clear="kulAra" aria-label="Temizle">×</button>
                </div>
                <select class="form-control adm-filter-select" id="kulRolFiltre" aria-label="Rol filtresi">
                    <option value="">Tüm Roller</option>
                </select>
                <?php if ($superAdmin): ?>
                    <select class="form-control adm-filter-select" id="kulIsletmeFiltre" aria-label="İşletme filtresi">
                        <option value="">Tüm İşletmeler</option>
                    </select>
                <?php endif; ?>
                <select class="form-control adm-filter-select" id="kulDurumFiltre" aria-label="Durum filtresi" style="max-width:130px;">
                    <option value="">Tüm Durumlar</option>
                    <option value="1">Aktif</option>
                    <option value="0">Pasif</option>
                </select>
            </div>
            <button type="button" class="btn btn-primary" id="btnKullaniciEkle">+ Yeni Kullanıcı</button>
        </div>

        <div id="kullaniciListe" class="adm-card-grid cols-2"></div>
    </section>
    <?php endif; ?>

    <!-- ================= SEKME 3: ROLLER & YETKİLER ================= -->
    <?php if ($yetkiRolGor): ?>
    <section class="tab-panel <?= $aktifSekme === 'roller' ? 'active' : '' ?>" id="panel-roller" data-panel="roller">
        <div class="alert alert-info">
            <span>🛡️</span>
            <div><?= $yetkiRolYonet
                ? 'Tüm roller ve granüler yetkiler veritabanından yönetilir. Yeni rol tanımlayıp dilediğiniz modül izinlerini tek tek açıp kapatabilirsiniz.'
                : 'Roller tüm işletmelerde ortaktır ve yalnızca Süper Yönetici tarafından değiştirilir. Kullanıcılarınıza uygun rolü Kullanıcılar sekmesinden atayabilirsiniz.' ?></div>
        </div>
        <div class="row-between mb-2" style="flex-wrap:wrap;">
            <span class="text-sm text-muted fw-bold" id="rolOzetSayi">0 rol tanımlı</span>
            <?php if ($yetkiRolYonet): ?>
                <button type="button" class="btn btn-primary" id="btnRolEkle">+ Yeni Rol Oluştur</button>
            <?php endif; ?>
        </div>
        <div id="rolListe" class="adm-card-grid cols-2"></div>
    </section>
    <?php endif; ?>

    <!-- ================= SEKME 4: İŞLETMELER ================= -->
    <?php if ($yetkiIsletme || $superAdmin): ?>
    <section class="tab-panel <?= $aktifSekme === 'isletmeler' ? 'active' : '' ?>" id="panel-isletmeler" data-panel="isletmeler">
        <div class="adm-toolbar">
            <div class="search-box">
                <span class="search-box-icon">🔍</span>
                <input type="search" class="form-control" id="islAra" placeholder="İşletme adı, yetkili veya IBAN ara...">
                <button type="button" class="search-clear" data-clear="islAra" aria-label="Temizle">×</button>
            </div>
            <?php if ($superAdmin): ?>
                <button type="button" class="btn btn-primary" id="btnIsletmeEkle">+ Yeni İşletme</button>
            <?php endif; ?>
        </div>
        <div id="isletmeListe" class="adm-card-grid cols-2"></div>
    </section>
    <?php endif; ?>

    <!-- ================= SEKME 5: SİSTEM & WHATSAPP AYARLARI ================= -->
    <?php if ($yetkiTanim): ?>
    <section class="tab-panel <?= $aktifSekme === 'ayarlar' ? 'active' : '' ?>" id="panel-ayarlar" data-panel="ayarlar">
        <form id="formAyarlar" class="stack-lg">
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">⚙️ Genel Sistem &amp; Dönem Varsayılanları</h2>
                    <span class="badge <?= $superAdmin ? 'badge-warning' : 'badge-navy' ?>">
                        <?= $superAdmin ? 'Tüm İşletmeler (Genel)' : 'Kendi İşletmeniz' ?>
                    </span>
                </div>
                <div class="card-body">
                    <div class="grid-2">
                        <?php if ($superAdmin): ?>
                        <div class="form-group">
                            <label class="form-label" for="ayar_uygulama_adi">Uygulama Adı</label>
                            <input type="text" class="form-control" id="ayar_uygulama_adi" name="uygulama_adi" placeholder="Servis Takip">
                        </div>
                        <?php endif; ?>
                        <div class="form-group">
                            <label class="form-label" for="ayar_dekont_onek"><?= $superAdmin ? 'Yeni İşletmeler İçin Makbuz Öneki' : 'Makbuz Öneki' ?></label>
                            <input type="text" class="form-control" id="ayar_dekont_onek" name="dekont_onek" maxlength="8" placeholder="SRV" style="text-transform:uppercase;">
                            <div class="form-hint">Örn: SRV → SRV-202609-0001</div>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="ayar_donem_bas">Varsayılan Dönem Başlangıcı</label>
                            <input type="date" class="form-control" id="ayar_donem_bas" name="varsayilan_donem_baslangic">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="ayar_donem_bit">Varsayılan Dönem Bitişi</label>
                            <input type="date" class="form-control" id="ayar_donem_bit" name="varsayilan_donem_bitis">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="ayar_aylik_ucret">Varsayılan Aylık Ücret</label>
                            <input type="text" inputmode="decimal" class="form-control tabular" id="ayar_aylik_ucret" name="varsayilan_aylik_ucret" placeholder="0,00">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="ayar_para_birimi"><?= $superAdmin ? 'Yeni İşletmeler İçin Para Birimi' : 'Para Birimi Simgesi' ?></label>
                            <input type="text" class="form-control" id="ayar_para_birimi" name="para_birimi" maxlength="10" placeholder="₺">
                        </div>
                    </div>
                </div>
            </div>

            <?php if ($superAdmin): ?>
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">👥 Üye Kaydı Ayarları (Self-Servis)</h2>
                    <span class="badge badge-success">Süper Yönetici</span>
                </div>
                <div class="card-body">
                    <div class="grid-3">
                        <div class="form-group">
                            <label class="form-label" for="ayar_kayit_acik">Yeni Üye Kaydı</label>
                            <select class="form-control" id="ayar_kayit_acik" name="kayit_acik">
                                <option value="1">Açık (Herkes üye olabilir)</option>
                                <option value="0">Kapalı (Sadece yönetici ekler)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="ayar_kayit_onay">Kayıt Onay Modu</label>
                            <select class="form-control" id="ayar_kayit_onay" name="kayit_onay_gerekli">
                                <option value="0">Hemen Aktif (Onaysız giriş)</option>
                                <option value="1">Süper Yönetici Onayı Gerekli</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="ayar_kayit_rol">Yeni Üye Varsayılan Rolü</label>
                            <select class="form-control" id="ayar_kayit_rol" name="kayit_varsayilan_rol">
                                <option value="isletme_yoneticisi">İşletme Yöneticisi</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-hint">Üye olan her kullanıcı kendi izole işletmesiyle başlar; tüm işletmeleri ve kullanıcıları bu panelden takip edebilirsiniz.</div>
                </div>
            </div>
            <?php endif; ?>

            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">💬 WhatsApp Mesaj Şablonları</h2>
                    <span class="badge badge-success">Otomatik Değişkenler</span>
                </div>
                <div class="card-body">
                    <p class="text-sm text-muted mb-1">Metin kutusuna tıklayıp aşağıdaki değişken çiplerine dokunarak imleç konumuna ekleyebilirsiniz:</p>
                    <div class="tpl-chips" id="tplChips">
                        <button type="button" class="tpl-chip" data-var="{ogrenci}">{ogrenci}</button>
                        <button type="button" class="tpl-chip" data-var="{tutar}">{tutar}</button>
                        <button type="button" class="tpl-chip" data-var="{makbuz_no}">{makbuz_no}</button>
                        <button type="button" class="tpl-chip" data-var="{kalan_borc}">{kalan_borc}</button>
                        <button type="button" class="tpl-chip" data-var="{aylar}">{aylar}</button>
                        <button type="button" class="tpl-chip" data-var="{iban}">{iban}</button>
                        <button type="button" class="tpl-chip" data-var="{isletme}">{isletme}</button>
                        <button type="button" class="tpl-chip alt" data-var="{veli_ad}">{veli_ad}</button>
                        <button type="button" class="tpl-chip alt" data-var="{ogrenci_ad}">{ogrenci_ad}</button>
                        <button type="button" class="tpl-chip alt" data-var="{toplam_borc}">{toplam_borc}</button>
                        <button type="button" class="tpl-chip alt" data-var="{toplam_odenen}">{toplam_odenen}</button>
                        <button type="button" class="tpl-chip alt" data-var="{geciken_borc}">{geciken_borc}</button>
                        <button type="button" class="tpl-chip alt" data-var="{odeme_tarihi}">{odeme_tarihi}</button>
                        <button type="button" class="tpl-chip alt" data-var="{odeme_yontemi}">{odeme_yontemi}</button>
                        <button type="button" class="tpl-chip alt" data-var="{isletme_ad}">{isletme_ad}</button>
                    </div>
                    <div class="form-hint mb-2">Tüm alanlar üç şablonda da çalışır. Borç ve rapor mesajlarında {tutar} kalan borcu, {aylar} ödenmemiş ayları, makbuz alanları son ödemeyi yazar. Bilgi yoksa “-” görünür.</div>

                    <div class="form-group">
                        <label class="form-label" for="ayar_wa_dekont">Tahsilat Dekont Mesaj Şablonu</label>
                        <textarea class="form-control tpl-target" id="ayar_wa_dekont" name="whatsapp_dekont_sablon" rows="4" placeholder="Tahsilat sonrası paylaşılacak mesaj..."></textarea>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="ayar_wa_borc">Borç Hatırlatma Mesaj Şablonu</label>
                        <textarea class="form-control tpl-target" id="ayar_wa_borc" name="whatsapp_borc_sablon" rows="4" placeholder="Veliye gönderilecek borç hatırlatma mesajı..."></textarea>
                    </div>
                    <div class="form-group mb-1">
                        <label class="form-label" for="ayar_wa_rapor">Öğrenci Alacak Raporu Mesaj Şablonu</label>
                        <textarea class="form-control tpl-target" id="ayar_wa_rapor" name="whatsapp_rapor_sablon" rows="4" placeholder="Alacak dökümü ekinde gönderilecek mesaj..."></textarea>
                    </div>
                </div>
                <div class="card-footer row-between" style="flex-wrap:wrap;">
                    <span class="text-xs text-muted">Değişiklikler kaydedildiğinde denetim günlüğüne işlenir.</span>
                    <button type="submit" class="btn btn-success btn-lg" id="btnAyarKaydet">✓ Ayarları Kaydet</button>
                </div>
            </div>
        </form>
    </section>
    <?php endif; ?>

    <!-- ================= SEKME 6: DENETİM KAYITLARI (LOG) ================= -->
    <?php if ($yetkiDenetim): ?>
    <section class="tab-panel <?= $aktifSekme === 'denetim' ? 'active' : '' ?>" id="panel-denetim" data-panel="denetim">
        <?php if ($superAdmin): ?>
            <div class="row-between mb-2" style="flex-wrap:wrap;">
                <span class="text-sm text-muted">Bozuk bakiye, şüpheli ücret ve benzeri kayıtları listeler; hiçbir şeyi değiştirmez.</span>
                <a class="btn btn-ghost" href="veri_kontrol.php">Veri Kontrolü</a>
            </div>
        <?php endif; ?>
        <div class="card mb-2">
            <div class="card-body">
                <div class="grid-2 mb-2">
                    <div class="search-box">
                        <span class="search-box-icon">🔍</span>
                        <input type="search" class="form-control" id="logAra" placeholder="Kullanıcı, işlem, öğrenci, makbuz veya IP ara...">
                        <button type="button" class="search-clear" data-clear="logAra" aria-label="Temizle">×</button>
                    </div>
                    <div class="adm-filter-row">
                        <select class="form-control adm-filter-select" id="logIslemFiltre" aria-label="İşlem türü">
                            <option value="">Tüm İşlemler</option>
                        </select>
                        <?php if ($superAdmin): ?>
                            <select class="form-control adm-filter-select" id="logIsletmeFiltre" aria-label="İşletme">
                                <option value="">Tüm İşletmeler</option>
                            </select>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="adm-filter-row">
                    <input type="date" class="form-control adm-filter-select" id="logBasTarih" aria-label="Başlangıç tarihi">
                    <input type="date" class="form-control adm-filter-select" id="logBitTarih" aria-label="Bitiş tarihi">
                    <button type="button" class="btn btn-primary btn-sm" id="btnLogFiltrele">Filtrele</button>
                    <button type="button" class="btn btn-ghost btn-sm" id="btnLogTemizle">Sıfırla</button>
                </div>
            </div>
        </div>

        <div id="denetimListe" class="audit-timeline"></div>

        <div class="adm-pager" id="denetimPager">
            <button type="button" class="btn btn-ghost btn-sm" id="btnLogOnceki">‹ Önceki</button>
            <span class="text-sm fw-bold text-muted" id="logSayfaBilgi">Sayfa 1</span>
            <button type="button" class="btn btn-ghost btn-sm" id="btnLogSonraki">Sonraki ›</button>
        </div>
    </section>
    <?php endif; ?>

</div>

<!-- ============================ MODALLAR ============================ -->

<!-- Dinamik Tanım (Sözlük) Modalı -->
<div class="modal-backdrop" id="modalTanim" role="dialog" aria-modal="true" aria-labelledby="modalTanimBaslik">
    <div class="modal-box">
        <div class="modal-header">
            <h3 id="modalTanimBaslik">Tanım Ekle</h3>
            <button type="button" class="sheet-close" data-close="modalTanim" aria-label="Kapat">×</button>
        </div>
        <form id="formTanim" class="modal-body">
            <input type="hidden" id="tanim_id" name="id">
            <input type="hidden" id="tanim_tip" name="tip">

            <div class="form-group">
                <label class="form-label" for="tanim_ad">Ad / Etiket <span class="req">*</span></label>
                <input type="text" class="form-control" id="tanim_ad" name="ad" required maxlength="150">
            </div>

            <div class="grid-2">
                <div class="form-group">
                    <label class="form-label" for="tanim_kod">Kısa Kod (Opsiyonel)</label>
                    <input type="text" class="form-control" id="tanim_kod" name="kod" maxlength="60" placeholder="Otomatik üretilir">
                </div>
                <div class="form-group">
                    <label class="form-label" for="tanim_sira">Sıra No</label>
                    <input type="number" class="form-control" id="tanim_sira" name="sira" value="0" min="0">
                </div>
            </div>

            <?php if ($superAdmin): ?>
            <div class="form-group">
                <label class="form-label" for="tanim_isletme_id">Kapsam</label>
                <select class="form-control" id="tanim_isletme_id" name="isletme_id">
                    <option value="0">Genel (Tüm İşletmeler Kullanır)</option>
                </select>
            </div>
            <?php endif; ?>

            <!-- Tip bazlı dinamik alanlar -->
            <div id="tanimDinamikAlanlar"></div>

            <label class="adm-switch">
                <input type="checkbox" id="tanim_aktif" name="aktif" checked>
                <span>Aktif (Formlarda listelensin)</span>
            </label>
        </form>
        <div class="modal-footer">
            <button type="button" class="btn btn-ghost" data-close="modalTanim">İptal</button>
            <button type="submit" form="formTanim" class="btn btn-primary" id="btnTanimKaydet">Kaydet</button>
        </div>
    </div>
</div>

<!-- Kullanıcı Ekle/Düzenle Modalı -->
<div class="modal-backdrop" id="modalKullanici" role="dialog" aria-modal="true" aria-labelledby="modalKullaniciBaslik">
    <div class="modal-box">
        <div class="modal-header">
            <h3 id="modalKullaniciBaslik">Yeni Kullanıcı</h3>
            <button type="button" class="sheet-close" data-close="modalKullanici" aria-label="Kapat">×</button>
        </div>
        <form id="formKullanici" class="modal-body" autocomplete="off">
            <input type="hidden" id="kul_id" name="id">

            <div class="form-group">
                <label class="form-label" for="kul_ad_soyad">Ad Soyad <span class="req">*</span></label>
                <input type="text" class="form-control" id="kul_ad_soyad" name="ad_soyad" required maxlength="120" placeholder="Örn: Ahmet Yılmaz">
            </div>

            <div class="grid-2">
                <div class="form-group">
                    <label class="form-label" for="kul_kullanici_adi">Kullanıcı Adı <span class="req">*</span></label>
                    <input type="text" class="form-control" id="kul_kullanici_adi" name="kullanici_adi" required maxlength="60" autocapitalize="none" spellcheck="false" placeholder="ahmet.yilmaz">
                    <div class="form-hint">Küçük harf, rakam, nokta (.) veya alt çizgi (_)</div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="kul_telefon">Telefon</label>
                    <input type="tel" class="form-control" id="kul_telefon" name="telefon" inputmode="tel" maxlength="30" placeholder="05xx xxx xx xx">
                </div>
            </div>

            <div class="grid-2">
                <div class="form-group">
                    <label class="form-label" for="kul_rol_id">Rol <span class="req">*</span></label>
                    <select class="form-control" id="kul_rol_id" name="rol_id" required></select>
                </div>
                <?php if ($superAdmin): ?>
                <div class="form-group">
                    <label class="form-label" for="kul_isletme_id">İşletme</label>
                    <select class="form-control" id="kul_isletme_id" name="isletme_id"></select>
                </div>
                <?php endif; ?>
            </div>

            <div id="kulSifreBlok">
                <div class="grid-2">
                    <div class="form-group">
                        <label class="form-label" for="kul_sifre" id="kulSifreLabel">Şifre <span class="req">*</span></label>
                        <div class="pw-wrap">
                            <input type="password" class="form-control" id="kul_sifre" name="sifre" autocomplete="new-password" placeholder="En az 8 karakter (harf + rakam)">
                            <button type="button" class="pw-eye" data-pw="kul_sifre">Göster</button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="kul_sifre_tekrar" id="kulSifreTekrarLabel">Şifre Tekrar <span class="req">*</span></label>
                        <div class="pw-wrap">
                            <input type="password" class="form-control" id="kul_sifre_tekrar" name="sifre_tekrar" autocomplete="new-password" placeholder="Şifreyi tekrarlayın">
                            <button type="button" class="pw-eye" data-pw="kul_sifre_tekrar">Göster</button>
                        </div>
                    </div>
                </div>
                <div class="form-hint mb-2" id="kulSifreIpucu">Düzenleme sırasında boş bırakılırsa mevcut şifre korunur.</div>
            </div>

            <label class="adm-switch">
                <input type="checkbox" id="kul_aktif" name="aktif" checked>
                <span>Hesap Aktif (Giriş yapabilir)</span>
            </label>
        </form>
        <div class="modal-footer">
            <button type="button" class="btn btn-ghost" data-close="modalKullanici">İptal</button>
            <button type="submit" form="formKullanici" class="btn btn-primary" id="btnKullaniciKaydet">Kaydet</button>
        </div>
    </div>
</div>

<!-- Şifre Sıfırlama Modalı -->
<div class="modal-backdrop" id="modalSifre" role="dialog" aria-modal="true" aria-labelledby="modalSifreBaslik">
    <div class="modal-box">
        <div class="modal-header">
            <h3 id="modalSifreBaslik">Şifre Sıfırla</h3>
            <button type="button" class="sheet-close" data-close="modalSifre" aria-label="Kapat">×</button>
        </div>
        <form id="formSifre" class="modal-body" autocomplete="off">
            <input type="hidden" id="sifre_kul_id" name="id">
            <div class="alert alert-warning mb-2">
                <span>🔑</span>
                <div><strong id="sifreKulBilgi"></strong> hesabı için yeni bir güçlü şifre belirleyin.</div>
            </div>

            <div class="form-group">
                <div class="row-between mb-1">
                    <label class="form-label mb-0" for="yeni_sifre">Yeni Şifre <span class="req">*</span></label>
                    <button type="button" class="perm-mini-btn" id="btnGucluSifreUret">⚡ Rastgele Üret</button>
                </div>
                <div class="pw-wrap">
                    <input type="password" class="form-control" id="yeni_sifre" name="yeni_sifre" required autocomplete="new-password" minlength="8" placeholder="En az 8 karakter, harf + rakam">
                    <button type="button" class="pw-eye" data-pw="yeni_sifre">Göster</button>
                </div>
                <div class="pw-strength"><div id="pwStrengthBar"></div></div>
                <div class="form-hint" id="pwStrengthText">En az 8 karakter, en az bir harf ve bir rakam.</div>
            </div>

            <div class="form-group mb-1">
                <label class="form-label" for="yeni_sifre_tekrar">Yeni Şifre Tekrar <span class="req">*</span></label>
                <div class="pw-wrap">
                    <input type="password" class="form-control" id="yeni_sifre_tekrar" name="yeni_sifre_tekrar" required autocomplete="new-password" minlength="8" placeholder="Yeni şifreyi tekrar yazın">
                    <button type="button" class="pw-eye" data-pw="yeni_sifre_tekrar">Göster</button>
                </div>
            </div>
        </form>
        <div class="modal-footer">
            <button type="button" class="btn btn-ghost" data-close="modalSifre">İptal</button>
            <button type="submit" form="formSifre" class="btn btn-warning" id="btnSifreKaydet">Şifreyi Güncelle</button>
        </div>
    </div>
</div>

<!-- Rol & Yetki Matrisi Modalı -->
<div class="modal-backdrop" id="modalRol" role="dialog" aria-modal="true" aria-labelledby="modalRolBaslik">
    <div class="modal-box wide">
        <div class="modal-header">
            <h3 id="modalRolBaslik">Rol &amp; Yetkiler</h3>
            <button type="button" class="sheet-close" data-close="modalRol" aria-label="Kapat">×</button>
        </div>
        <form id="formRol" class="modal-body">
            <input type="hidden" id="rol_id" name="id">
            <div id="rolKilitUyari" class="alert alert-info mb-2" style="display:none;"></div>

            <div class="grid-2">
                <div class="form-group">
                    <label class="form-label" for="rol_ad">Rol Adı <span class="req">*</span></label>
                    <input type="text" class="form-control" id="rol_ad" name="ad" required maxlength="100" placeholder="Örn: Saha Görevlisi">
                </div>
                <div class="form-group">
                    <label class="form-label" for="rol_kod">Rol Kodu (Opsiyonel)</label>
                    <input type="text" class="form-control" id="rol_kod" name="kod" maxlength="50" autocapitalize="none" placeholder="Otomatik oluşturulur">
                </div>
            </div>

            <div class="grid-2">
                <div class="form-group">
                    <label class="form-label" for="rol_aciklama">Açıklama</label>
                    <input type="text" class="form-control" id="rol_aciklama" name="aciklama" maxlength="255" placeholder="Bu rolün görev kapsamı">
                </div>
                <div class="form-group">
                    <label class="form-label" for="rol_sira">Sıra</label>
                    <input type="number" class="form-control" id="rol_sira" name="sira" value="10" min="0">
                </div>
            </div>

            <div class="row-wrap mb-2" style="gap:18px;">
                <label class="adm-switch">
                    <input type="checkbox" id="rol_aktif" name="aktif" checked>
                    <span>Rol Aktif</span>
                </label>
                <?php if ($superAdmin): ?>
                <label class="adm-switch">
                    <input type="checkbox" id="rol_tum_isletmeler" name="tum_isletmeler">
                    <span>Tüm İşletmelere Erişim (Süper Kapsam)</span>
                </label>
                <?php endif; ?>
            </div>

            <div class="perm-toolbar">
                <span class="text-sm fw-bold" id="rolSeciliSayi">0 / 0 yetki seçili</span>
                <div class="row" id="rolTopluBtnlar">
                    <button type="button" class="perm-mini-btn" id="btnRolTumSec">Tümünü Seç</button>
                    <button type="button" class="perm-mini-btn" id="btnRolHicSec">Tümünü Temizle</button>
                </div>
            </div>

            <div id="rolYetkiGruplari"></div>
        </form>
        <div class="modal-footer">
            <button type="button" class="btn btn-ghost" data-close="modalRol">Kapat</button>
            <button type="submit" form="formRol" class="btn btn-primary" id="btnRolKaydet">Rolü Kaydet</button>
        </div>
    </div>
</div>

<!-- İşletme Ekle/Düzenle Modalı -->
<div class="modal-backdrop" id="modalIsletme" role="dialog" aria-modal="true" aria-labelledby="modalIsletmeBaslik">
    <div class="modal-box wide">
        <div class="modal-header">
            <h3 id="modalIsletmeBaslik">İşletme Bilgileri</h3>
            <button type="button" class="sheet-close" data-close="modalIsletme" aria-label="Kapat">×</button>
        </div>
        <form id="formIsletme" class="modal-body">
            <input type="hidden" id="isl_id" name="id">

            <div class="grid-2">
                <div class="form-group">
                    <label class="form-label" for="isl_ad">İşletme Adı <span class="req">*</span></label>
                    <input type="text" class="form-control" id="isl_ad" name="ad" required maxlength="150" placeholder="Örn: Yıldız Okul Servisleri">
                </div>
                <div class="form-group">
                    <label class="form-label" for="isl_yetkili">Yetkili Adı Soyadı</label>
                    <input type="text" class="form-control" id="isl_yetkili" name="yetkili_ad" maxlength="120" placeholder="Yetkili kişi">
                </div>
                <div class="form-group">
                    <label class="form-label" for="isl_telefon">Telefon</label>
                    <input type="tel" class="form-control" id="isl_telefon" name="telefon" inputmode="tel" maxlength="30" placeholder="05xx xxx xx xx">
                </div>
                <div class="form-group">
                    <label class="form-label" for="isl_banka">Banka Adı</label>
                    <input type="text" class="form-control" id="isl_banka" name="banka_adi" maxlength="100" placeholder="Örn: Ziraat Bankası">
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="isl_iban">IBAN</label>
                <input type="text" class="form-control" id="isl_iban" name="iban" maxlength="50" placeholder="TR00 0000 0000 0000 0000 0000 00" style="text-transform:uppercase;">
            </div>

            <div class="grid-3">
                <div class="form-group">
                    <label class="form-label" for="isl_dekont_baslik">Dekont Başlığı</label>
                    <input type="text" class="form-control" id="isl_dekont_baslik" name="dekont_baslik" maxlength="150" placeholder="Boşsa işletme adı">
                </div>
                <div class="form-group">
                    <label class="form-label" for="isl_dekont_onek">Makbuz Öneki</label>
                    <input type="text" class="form-control" id="isl_dekont_onek" name="dekont_onek" maxlength="8" placeholder="SRV" style="text-transform:uppercase;">
                </div>
                <div class="form-group">
                    <label class="form-label" for="isl_para_birimi">Para Birimi</label>
                    <input type="text" class="form-control" id="isl_para_birimi" name="para_birimi" maxlength="10" value="₺">
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="isl_dekont_alt_not">Dekont Alt Notu</label>
                <input type="text" class="form-control" id="isl_dekont_alt_not" name="dekont_alt_not" maxlength="255" placeholder="Ödemeniz için teşekkür ederiz.">
            </div>

            <?php if ($superAdmin): ?>
            <label class="adm-switch">
                <input type="checkbox" id="isl_aktif" name="aktif" checked>
                <span>İşletme Aktif</span>
            </label>
            <?php endif; ?>
        </form>
        <div class="modal-footer">
            <button type="button" class="btn btn-ghost" data-close="modalIsletme">İptal</button>
            <button type="submit" form="formIsletme" class="btn btn-primary" id="btnIsletmeKaydet">Kaydet</button>
        </div>
    </div>
</div>

<!-- Onay Modalı (Silme / Kritik İşlemler) -->
<div class="modal-backdrop" id="modalOnay" role="dialog" aria-modal="true" aria-labelledby="modalOnayBaslik">
    <div class="modal-box" style="max-width:420px;">
        <div class="modal-header">
            <h3 id="modalOnayBaslik">İşlemi Onayla</h3>
            <button type="button" class="sheet-close" data-close="modalOnay" aria-label="Kapat">×</button>
        </div>
        <div class="modal-body">
            <p id="modalOnayMesaj" class="text-sm" style="margin:0;line-height:1.55;color:var(--text-2,#33455E);"></p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-ghost" data-close="modalOnay">Vazgeç</button>
            <button type="button" class="btn btn-danger" id="btnOnayDevam">Onayla</button>
        </div>
    </div>
</div>

<?php ob_start(); ?>
<script>
(() => {
    'use strict';

    const CFG = <?= json_encode($jsAyar, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    const state = {
        data: null,
        aktifSekme: CFG.aktifSekme,
        aktifTanimTip: 'odeme_yontemi',
        logSayfa: 1,
        sonOdakTextarea: null,
        onayCallback: null,
    };

    const $ = (id) => document.getElementById(id);

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, (ch) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[ch]));
    }

    function getCsrf() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return (meta && meta.content) ? meta.content : (CFG.csrf || '');
    }

    function paraFmt(tutar, birim) {
        const n = Number(tutar || 0);
        return n.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ' + (birim || '₺');
    }

    function tarihTr(tarih) {
        if (!tarih) return '-';
        const m = String(tarih).match(/^(\d{4})-(\d{2})-(\d{2})/);
        return m ? `${m[3]}.${m[2]}.${m[1]}` : String(tarih);
    }

    function basHarfler(ad) {
        const parcalar = String(ad || '').trim().split(/\s+/).filter(Boolean);
        if (!parcalar.length) return '?';
        return (parcalar[0][0] + (parcalar[1] ? parcalar[1][0] : '')).toLocaleUpperCase('tr-TR');
    }

    function toast(mesaj, tur = 'info') {
        if (window.ServisApp && typeof window.ServisApp.toast === 'function') {
            window.ServisApp.toast(mesaj, tur);
            return;
        }
        const wrap = document.getElementById('toastContainer');
        if (!wrap) return;
        const el = document.createElement('div');
        el.className = 'toast ' + (tur === 'success' ? 'success' : tur === 'danger' ? 'danger' : tur === 'warning' ? 'warning' : '');
        el.innerHTML = `<span>${esc(mesaj)}</span><button type="button" class="toast-close" aria-label="Kapat">×</button>`;
        el.querySelector('.toast-close').addEventListener('click', () => el.remove());
        wrap.appendChild(el);
        setTimeout(() => { if (el.parentNode) el.remove(); }, 3800);
    }

    async function apiGet(params) {
        const qs = new URLSearchParams(params).toString();
        const url = 'api/tanimlamalar.php?' + qs;
        if (window.ServisApp && typeof window.ServisApp.api === 'function') {
            return window.ServisApp.api(url, { method: 'GET', sessiz: true });
        }
        const res = await fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
        });
        const json = await res.json().catch(() => ({ ok: false, mesaj: 'Sunucudan geçersiz yanıt alındı.' }));
        if (!res.ok || !json.ok) {
            throw new Error(json.mesaj || 'İşlem başarısız oldu.');
        }
        return json;
    }

    async function apiPost(islem, payload = {}) {
        const csrf = getCsrf();
        const govde = { ...payload, islem, csrf_token: csrf };
        if (window.ServisApp && typeof window.ServisApp.api === 'function') {
            return window.ServisApp.api('api/tanimlamalar.php', {
                method: 'POST',
                headers: { 'X-CSRF-Token': csrf },
                body: govde,
                sessiz: true,
            });
        }
        const res = await fetch('api/tanimlamalar.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': csrf,
            },
            body: JSON.stringify(govde),
        });
        const json = await res.json().catch(() => ({ ok: false, mesaj: 'Sunucudan geçersiz yanıt alındı.' }));
        if (!res.ok || !json.ok) {
            throw new Error(json.mesaj || 'İşlem başarısız oldu.');
        }
        return json;
    }

    function openModal(id) {
        if (window.ServisApp && typeof window.ServisApp.modalAc === 'function') {
            window.ServisApp.modalAc(id);
            return;
        }
        const el = $(id);
        if (!el) return;
        el.classList.add('open');
        el.setAttribute('aria-hidden', 'false');
        document.body.classList.add('no-scroll');
    }

    function closeModal(id) {
        if (window.ServisApp && typeof window.ServisApp.modalKapat === 'function') {
            window.ServisApp.modalKapat(id);
            return;
        }
        const el = $(id);
        if (!el) return;
        el.classList.remove('open');
        el.setAttribute('aria-hidden', 'true');
        if (!document.querySelector('.sheet-backdrop.open, .modal-backdrop.open')) {
            document.body.classList.remove('no-scroll');
        }
    }

    function onayIste(baslik, mesaj, butonMetni, butonSinif, callback) {
        $('modalOnayBaslik').textContent = baslik;
        $('modalOnayMesaj').textContent = mesaj;
        const btn = $('btnOnayDevam');
        btn.textContent = butonMetni || 'Onayla';
        btn.className = 'btn ' + (butonSinif || 'btn-danger');
        state.onayCallback = callback;
        openModal('modalOnay');
    }

    function secenekleriDoldur(selectEl, ogeler, bosEtiket, seciliDeger = '') {
        if (!selectEl) return;
        let html = bosEtiket !== null ? `<option value="">${esc(bosEtiket)}</option>` : '';
        for (const o of ogeler) {
            const sel = String(o.val) === String(seciliDeger) ? ' selected' : '';
            html += `<option value="${esc(o.val)}"${sel}>${esc(o.label)}</option>`;
        }
        selectEl.innerHTML = html;
    }

    function aramaTemizlemeBagla() {
        document.querySelectorAll('.search-clear').forEach((btn) => {
            const inp = $(btn.dataset.clear);
            if (!inp) return;
            const guncelle = () => btn.classList.toggle('visible', inp.value.length > 0);
            inp.addEventListener('input', guncelle);
            btn.addEventListener('click', () => {
                inp.value = '';
                guncelle();
                inp.dispatchEvent(new Event('input'));
                inp.focus();
            });
            guncelle();
        });
    }

    function tabDegistir(tabId) {
        const targetBtn = document.querySelector(`.tab-btn[data-tab="${tabId}"]`);
        const targetPanel = $(`panel-${tabId}`);
        if (!targetBtn || !targetPanel) return;

        state.aktifSekme = tabId;
        document.querySelectorAll('.tab-btn').forEach((b) => {
            const a = b.dataset.tab === tabId;
            b.classList.toggle('active', a);
            b.setAttribute('aria-selected', a ? 'true' : 'false');
        });
        document.querySelectorAll('.tab-panel').forEach((p) => {
            p.classList.toggle('active', p.dataset.panel === tabId);
        });
        try {
            const u = new URL(window.location.href);
            u.searchParams.set('sekme', tabId);
            window.history.replaceState({}, '', u.toString());
        } catch (_) {}
    }

    function ustKapsamRozetiGuncelle() {
        if (!CFG.superAdmin || !$('scopePillText')) return;
        const seciliId = state.data?.yetkiler?.secili_isletme_id ?? CFG.seciliIsletmeId;
        const resetBtn = $('scopeResetBtn');
        if (!seciliId) {
            $('scopePillText').textContent = 'İzleme: Tüm İşletmeler';
            resetBtn.style.display = 'none';
            return;
        }
        const liste = state.data?.isletmeler || state.data?.isletme_secenekleri || [];
        const isl = liste.find((x) => Number(x.id) === Number(seciliId));
        $('scopePillText').textContent = 'İzlenen: ' + (isl ? isl.ad : ('İşletme #' + seciliId));
        resetBtn.style.display = 'inline-block';
    }

    function kpiGuncelle() {
        if (!state.data) return;
        if ($('kpiIsletme') && Array.isArray(state.data.isletmeler)) {
            const isl = state.data.isletmeler;
            const aktif = isl.filter((x) => Number(x.aktif) === 1).length;
            $('kpiIsletme').textContent = isl.length;
            $('kpiIsletmeAlt').textContent = `${aktif} aktif işletme`;
        }
        if ($('kpiKullanici') && Array.isArray(state.data.kullanicilar)) {
            const kul = state.data.kullanicilar;
            const aktif = kul.filter((x) => Number(x.aktif) === 1).length;
            $('kpiKullanici').textContent = kul.length;
            $('kpiKullaniciAlt').textContent = `${aktif} aktif hesap`;
        }
        if ($('kpiRol') && Array.isArray(state.data.roller)) {
            const rol = state.data.roller;
            $('kpiRol').textContent = rol.length;
            $('kpiRolAlt').textContent = `${Object.values(state.data.yetki_katalogu_gruplu || {}).reduce((a, g) => a + Object.keys(g).length, 0)} yetki tanımı`;
        }
        if ($('kpiTanim') && state.data.tanimlar) {
            let top = 0;
            for (const arr of Object.values(state.data.tanimlar)) {
                top += Array.isArray(arr) ? arr.length : 0;
            }
            $('kpiTanim').textContent = top;
        }
        if ($('kpiDenetim') && Array.isArray(state.data.denetim)) {
            $('kpiDenetim').textContent = state.data.denetim.length;
        }
    }

    function filtreSelectleriniGuncelle() {
        const islListe = state.data?.isletme_secenekleri || state.data?.isletmeler || [];
        const islOps = islListe.map((i) => ({ val: i.id, label: i.ad + (Number(i.aktif) === 1 ? '' : ' (Pasif)') }));

        if ($('tanimKapsamFiltre')) {
            const eski = $('tanimKapsamFiltre').value;
            let h = '<option value="">Tüm Kapsamlar</option><option value="0">Sadece Genel (Tümü)</option>';
            for (const o of islOps) h += `<option value="${esc(o.val)}">${esc(o.label)}</option>`;
            $('tanimKapsamFiltre').innerHTML = h;
            $('tanimKapsamFiltre').value = eski;
        }
        if ($('tanim_isletme_id')) {
            const eski = $('tanim_isletme_id').value || '0';
            let h = '<option value="0">Genel (Tüm İşletmeler Kullanır)</option>';
            for (const o of islOps) h += `<option value="${esc(o.val)}">${esc(o.label)}</option>`;
            $('tanim_isletme_id').innerHTML = h;
            $('tanim_isletme_id').value = eski;
        }
        if ($('kulIsletmeFiltre')) {
            const eski = $('kulIsletmeFiltre').value;
            secenekleriDoldur($('kulIsletmeFiltre'), islOps, 'Tüm İşletmeler', eski);
        }
        if ($('kulRolFiltre') && Array.isArray(state.data?.roller)) {
            const eski = $('kulRolFiltre').value;
            secenekleriDoldur($('kulRolFiltre'), state.data.roller.map((r) => ({ val: r.id, label: r.ad })), 'Tüm Roller', eski);
        }
        if ($('logIsletmeFiltre')) {
            const eski = $('logIsletmeFiltre').value;
            secenekleriDoldur($('logIsletmeFiltre'), islOps, 'Tüm İşletmeler', eski);
        }
        if ($('logIslemFiltre') && Array.isArray(state.data?.denetim_islem_turleri)) {
            const eski = $('logIslemFiltre').value;
            secenekleriDoldur(
                $('logIslemFiltre'),
                state.data.denetim_islem_turleri.map((k) => ({ val: k, label: islemEtiketi(k).etiket + ' (' + k + ')' })),
                'Tüm İşlemler',
                eski
            );
        }
    }

    async function verileriYukle(sessiz = false) {
        if (!sessiz) {
            $('admLoading').style.display = 'flex';
            $('admContent').style.display = 'none';
        }
        try {
            const yanit = await apiGet({ islem: 'ozet_veri' });
            state.data = yanit.veri || {};
            if (state.data.tanim_tipleri && !state.data.tanim_tipleri[state.aktifTanimTip]) {
                state.aktifTanimTip = Object.keys(state.data.tanim_tipleri)[0] || 'odeme_yontemi';
            }

            ustKapsamRozetiGuncelle();
            kpiGuncelle();
            filtreSelectleriniGuncelle();

            if (CFG.yetkiler.tanim_yonet) {
                tanimTipPilleriCiz();
                tanimlariCiz();
                ayarlariFormaYukle();
            }
            if (CFG.yetkiler.kullanici_yonet) {
                kullanicilariCiz();
            }
            if (CFG.yetkiler.rol_gor) {
                rolleriCiz();
            }
            if (CFG.yetkiler.isletme_yonet) {
                isletmeleriCiz();
            }
            if (CFG.yetkiler.denetim_gor) {
                denetimCiz(state.data.denetim || [], false);
            }

            $('admLoading').style.display = 'none';
            $('admContent').style.display = 'block';
        } catch (err) {
            $('admLoading').style.display = 'none';
            toast(err.message || 'Veriler yüklenemedi.', 'danger');
        }
    }

    /* ========================================================================
       1. DİNAMİK SÖZLÜKLER
       ======================================================================== */
    const TIP_IKON = {
        odeme_yontemi: '💳',
        okul: '🏫',
        guzergah: '🗺️',
        arac_plaka: '🚌',
        donem_sablonu: '📅',
    };

    function tanimTipPilleriCiz() {
        const container = $('tanimTipPills');
        if (!container || !state.data?.tanim_tipleri) return;
        const tipler = state.data.tanim_tipleri;
        const tanimlar = state.data.tanimlar || {};
        container.innerHTML = Object.entries(tipler).map(([tip, ad]) => {
            const adet = (tanimlar[tip] || []).length;
            const aktif = tip === state.aktifTanimTip ? ' active' : '';
            return `<button type="button" class="pill${aktif}" data-tanim-tip="${esc(tip)}">
                ${esc(TIP_IKON[tip] || '📌')} ${esc(ad)} <span class="adm-pill-count">${adet}</span>
            </button>`;
        }).join('');

        container.querySelectorAll('[data-tanim-tip]').forEach((btn) => {
            btn.addEventListener('click', () => {
                state.aktifTanimTip = btn.dataset.tanimTip;
                tanimTipPilleriCiz();
                tanimlariCiz();
            });
        });

        const aktifAd = tipler[state.aktifTanimTip] || 'Tanım';
        $('btnTanimEkle').textContent = `+ Yeni ${aktifAd}`;
    }

    function tanimlariCiz() {
        const wrap = $('tanimListe');
        if (!wrap) return;
        const tumu = (state.data?.tanimlar?.[state.aktifTanimTip]) || [];
        const q = ($('tanimAra')?.value || '').trim().toLocaleLowerCase('tr-TR');
        const kapsam = $('tanimKapsamFiltre')?.value ?? '';

        const liste = tumu.filter((item) => {
            if (kapsam !== '' && String(item.isletme_id) !== String(kapsam)) return false;
            if (q) {
                const metin = [
                    item.ad, item.kod, item.isletme_adi || '',
                    item.deger ? JSON.stringify(item.deger) : ''
                ].join(' ').toLocaleLowerCase('tr-TR');
                if (!metin.includes(q)) return false;
            }
            return true;
        });

        if (!liste.length) {
            wrap.innerHTML = `<div class="card" style="grid-column:1/-1;"><div class="empty-state">
                <div class="empty-state-ico">${esc(TIP_IKON[state.aktifTanimTip] || '📚')}</div>
                <h3>Kayıt Bulunamadı</h3>
                <p>Bu kategoride henüz eşleşen tanım yok. Yeni tanım ekleyerek dinamik listeyi genişletebilirsiniz.</p>
            </div></div>`;
            return;
        }

        wrap.innerHTML = liste.map((t) => {
            const pasifCls = Number(t.aktif) === 1 ? '' : ' is-pasif';
            const genelMi = Number(t.isletme_id) === 0;
            const duzenleyebilir = CFG.superAdmin || !genelMi;
            const d = t.deger && typeof t.deger === 'object' ? t.deger : {};

            const ekstra = [];
            if (t.tip === 'donem_sablonu' && d.baslangic && d.bitis) {
                ekstra.push(`<span class="adm-chip">📅 ${esc(tarihTr(d.baslangic))} → ${esc(tarihTr(d.bitis))}</span>`);
            }
            if (t.tip === 'arac_plaka') {
                if (d.kapasite !== undefined && d.kapasite !== '') ekstra.push(`<span class="adm-chip">💺 ${esc(d.kapasite)} Kişilik</span>`);
                if (d.sofor) ekstra.push(`<span class="adm-chip">🧑 ${esc(d.sofor)}</span>`);
                if (d.sofor_telefon) ekstra.push(`<span class="adm-chip">📞 ${esc(d.sofor_telefon)}</span>`);
            }
            if (t.tip === 'okul') {
                if (d.adres) ekstra.push(`<span class="adm-chip">📍 ${esc(d.adres)}</span>`);
                if (d.telefon) ekstra.push(`<span class="adm-chip">📞 ${esc(d.telefon)}</span>`);
            }
            if (t.tip === 'guzergah') {
                if (d.ucret !== undefined && d.ucret !== '') ekstra.push(`<span class="adm-chip">💰 ${esc(paraFmt(d.ucret))}</span>`);
                if (d.aciklama) ekstra.push(`<span class="adm-chip">📝 ${esc(d.aciklama)}</span>`);
            }
            if (t.tip === 'odeme_yontemi' && d.aciklama) {
                ekstra.push(`<span class="adm-chip">📝 ${esc(d.aciklama)}</span>`);
            }

            return `<article class="adm-item-card${pasifCls}">
                <div class="adm-item-head">
                    <div class="adm-item-title-wrap">
                        <div class="adm-avatar">${esc(TIP_IKON[t.tip] || '📌')}</div>
                        <div style="min-width:0;">
                            <h3 class="adm-item-title">${esc(t.ad)}</h3>
                            <div class="adm-item-sub">Kod: <code>${esc(t.kod || '-')}</code> · Sıra: ${esc(t.sira)}</div>
                        </div>
                    </div>
                    <span class="badge ${Number(t.aktif) === 1 ? 'badge-success' : 'badge-muted'}">
                        ${Number(t.aktif) === 1 ? 'Aktif' : 'Pasif'}
                    </span>
                </div>
                <div class="adm-meta-chips">
                    <span class="badge ${genelMi ? 'badge-warning' : 'badge-navy'}">
                        ${genelMi ? 'Genel (Tüm İşletmeler)' : esc(t.isletme_adi || ('İşletme #' + t.isletme_id))}
                    </span>
                    ${ekstra.join('')}
                </div>
                <div class="adm-card-actions">
                    ${duzenleyebilir
                        ? `<button type="button" class="btn btn-ghost btn-sm" data-tanim-edit="${t.id}">✎ Düzenle</button>
                           <button type="button" class="btn btn-danger-soft btn-sm" data-tanim-del="${t.id}">🗑 Sil</button>`
                        : `<span class="text-xs text-muted fw-bold">Genel tanım (salt okunur)</span>`
                    }
                </div>
            </article>`;
        }).join('');

        wrap.querySelectorAll('[data-tanim-edit]').forEach((b) => {
            b.addEventListener('click', () => {
                const item = tumu.find((x) => Number(x.id) === Number(b.dataset.tanimEdit));
                if (item) tanimModalAc(item.tip, item);
            });
        });
        wrap.querySelectorAll('[data-tanim-del]').forEach((b) => {
            b.addEventListener('click', () => {
                const item = tumu.find((x) => Number(x.id) === Number(b.dataset.tanimDel));
                if (!item) return;
                onayIste(
                    'Tanımı Sil',
                    `"${item.ad}" tanımını kalıcı olarak silmek istiyor musunuz? Mevcut kayıtlarda kullanılıyorsa bunun yerine pasife alabilirsiniz.`,
                    'Evet, Sil',
                    'btn-danger',
                    async () => {
                        const y = await apiPost('tanim_sil', { id: item.id });
                        state.data.tanimlar = y.veri.tanimlar;
                        tanimTipPilleriCiz();
                        tanimlariCiz();
                        kpiGuncelle();
                        toast(y.mesaj, 'success');
                    }
                );
            });
        });
    }

    function tanimDinamikAlanlariCiz(tip, deger = {}) {
        const box = $('tanimDinamikAlanlar');
        const d = deger && typeof deger === 'object' ? deger : {};
        let html = '';

        if (tip === 'donem_sablonu') {
            html = `<div class="grid-2">
                <div class="form-group">
                    <label class="form-label" for="td_baslangic">Başlangıç Tarihi <span class="req">*</span></label>
                    <input type="date" class="form-control" id="td_baslangic" name="baslangic" required value="${esc(d.baslangic || '')}">
                </div>
                <div class="form-group">
                    <label class="form-label" for="td_bitis">Bitiş Tarihi <span class="req">*</span></label>
                    <input type="date" class="form-control" id="td_bitis" name="bitis" required value="${esc(d.bitis || '')}">
                </div>
            </div>`;
        } else if (tip === 'arac_plaka') {
            html = `<div class="grid-2">
                <div class="form-group">
                    <label class="form-label" for="td_kapasite">Kapasite (Kişi)</label>
                    <input type="number" min="0" max="150" class="form-control" id="td_kapasite" name="kapasite" placeholder="Örn: 16" value="${esc(d.kapasite ?? '')}">
                </div>
                <div class="form-group">
                    <label class="form-label" for="td_sofor">Şoför Adı Soyadı</label>
                    <input type="text" class="form-control" id="td_sofor" name="sofor" maxlength="120" placeholder="Şoför adı" value="${esc(d.sofor || '')}">
                </div>
            </div>
            <div class="form-group">
                <label class="form-label" for="td_sofor_tel">Şoför Telefonu</label>
                <input type="tel" class="form-control" id="td_sofor_tel" name="sofor_telefon" maxlength="30" placeholder="05xx xxx xx xx" value="${esc(d.sofor_telefon || '')}">
            </div>`;
        } else if (tip === 'okul') {
            html = `<div class="form-group">
                <label class="form-label" for="td_adres">Adres / Semt</label>
                <input type="text" class="form-control" id="td_adres" name="adres" maxlength="200" placeholder="Okul adresi" value="${esc(d.adres || '')}">
            </div>
            <div class="form-group">
                <label class="form-label" for="td_telefon">Okul Telefonu</label>
                <input type="tel" class="form-control" id="td_telefon" name="telefon" maxlength="30" placeholder="02xx xxx xx xx" value="${esc(d.telefon || '')}">
            </div>`;
        } else if (tip === 'guzergah') {
            html = `<div class="grid-2">
                <div class="form-group">
                    <label class="form-label" for="td_ucret">Önerilen Aylık Ücret</label>
                    <input type="text" inputmode="decimal" class="form-control tabular" id="td_ucret" name="ucret" placeholder="Opsiyonel" value="${esc(d.ucret === undefined || d.ucret === '' ? '' : ServisApp.tutarYaz(d.ucret))}">
                </div>
                <div class="form-group">
                    <label class="form-label" for="td_aciklama">Açıklama / Duraklar</label>
                    <input type="text" class="form-control" id="td_aciklama" name="aciklama" maxlength="200" placeholder="Örn: Merkez - Cumhuriyet" value="${esc(d.aciklama || '')}">
                </div>
            </div>`;
        } else if (tip === 'odeme_yontemi') {
            html = `<div class="form-group">
                <label class="form-label" for="td_aciklama">Açıklama (Opsiyonel)</label>
                <input type="text" class="form-control" id="td_aciklama" name="aciklama" maxlength="200" placeholder="Örn: Makbuzda görünecek kısa bilgi" value="${esc(d.aciklama || '')}">
            </div>`;
        }
        box.innerHTML = html;
    }

    function tanimModalAc(tip, item = null) {
        const tipAd = state.data?.tanim_tipleri?.[tip] || 'Tanım';
        $('modalTanimBaslik').textContent = item ? `${tipAd} Düzenle` : `Yeni ${tipAd}`;
        $('tanim_id').value = item ? item.id : '';
        $('tanim_tip').value = tip;
        $('tanim_ad').value = item ? item.ad : '';
        $('tanim_kod').value = item ? (item.kod || '') : '';
        $('tanim_sira').value = item ? (item.sira ?? 0) : 0;
        $('tanim_aktif').checked = item ? Number(item.aktif) === 1 : true;
        if ($('tanim_isletme_id')) {
            const secili = item ? String(item.isletme_id) : String(state.data?.yetkiler?.secili_isletme_id || 0);
            $('tanim_isletme_id').value = secili;
        }
        tanimDinamikAlanlariCiz(tip, item?.deger || {});
        openModal('modalTanim');
        setTimeout(() => $('tanim_ad').focus(), 60);
    }

    /* ========================================================================
       2. KULLANICILAR
       ======================================================================== */
    function kullanicilariCiz() {
        const wrap = $('kullaniciListe');
        if (!wrap) return;
        const tumu = state.data?.kullanicilar || [];
        const q = ($('kulAra')?.value || '').trim().toLocaleLowerCase('tr-TR');
        const rolF = $('kulRolFiltre')?.value || '';
        const islF = $('kulIsletmeFiltre')?.value || '';
        const durF = $('kulDurumFiltre')?.value ?? '';

        const liste = tumu.filter((k) => {
            if (rolF && String(k.rol_id) !== String(rolF)) return false;
            if (islF && String(k.isletme_id ?? '') !== String(islF)) return false;
            if (durF !== '' && String(k.aktif) !== String(durF)) return false;
            if (q) {
                const m = [k.ad_soyad, k.kullanici_adi, k.telefon, k.rol_ad, k.isletme_adi].join(' ').toLocaleLowerCase('tr-TR');
                if (!m.includes(q)) return false;
            }
            return true;
        });

        if (!liste.length) {
            wrap.innerHTML = `<div class="card" style="grid-column:1/-1;"><div class="empty-state">
                <div class="empty-state-ico">👥</div>
                <h3>Kullanıcı Bulunamadı</h3>
                <p>Filtre kriterlerinize uyan kullanıcı kaydı bulunmuyor.</p>
            </div></div>`;
            return;
        }

        wrap.innerHTML = liste.map((k) => {
            const aktif = Number(k.aktif) === 1;
            const superMi = Number(k.tum_isletmeler) === 1;
            const kendisi = Number(k.kendisi_mi) === 1;
            const avatarCls = !aktif ? 'pasif' : (superMi ? 'super' : '');

            return `<article class="adm-item-card${aktif ? '' : ' is-pasif'}">
                <div class="adm-item-head">
                    <div class="adm-item-title-wrap">
                        <div class="adm-avatar ${avatarCls}">${esc(basHarfler(k.ad_soyad))}</div>
                        <div style="min-width:0;">
                            <h3 class="adm-item-title">
                                ${esc(k.ad_soyad)}
                                ${kendisi ? '<span class="badge badge-warning" style="margin-left:4px;">Siz</span>' : ''}
                            </h3>
                            <div class="adm-item-sub">@${esc(k.kullanici_adi)}</div>
                        </div>
                    </div>
                    <span class="badge ${aktif ? 'badge-success' : 'badge-danger'}">${aktif ? 'Aktif' : 'Pasif'}</span>
                </div>

                <div class="adm-meta-chips">
                    <span class="badge ${superMi ? 'badge-warning' : 'badge-navy'}">${superMi ? '⭐ ' : ''}${esc(k.rol_ad)}</span>
                    <span class="adm-chip">🏢 ${superMi && !k.isletme_adi ? 'Tüm İşletmeler' : esc(k.isletme_adi || 'Atanmamış')}</span>
                    ${k.telefon ? `<a class="adm-chip" href="tel:${esc(k.telefon)}">📞 ${esc(k.telefon)}</a>` : ''}
                </div>

                <div class="adm-login-box">
                    <div>
                        <span>Son Giriş Tarihi</span>
                        <strong>${esc(k.son_giris_tarihi_tr)}</strong>
                    </div>
                    <div>
                        <span>Son Giriş IP</span>
                        <strong>${esc(k.son_giris_ip || '-')}</strong>
                    </div>
                </div>

                <div class="adm-card-actions">
                    <button type="button" class="btn btn-ghost btn-sm" data-kul-edit="${k.id}">✎ Düzenle</button>
                    <button type="button" class="btn btn-ghost btn-sm" data-kul-pw="${k.id}">🔑 Şifre Sıfırla</button>
                    ${!kendisi
                        ? `<button type="button" class="btn ${aktif ? 'btn-danger-soft' : 'btn-success'} btn-sm" data-kul-durum="${k.id}" data-hedef="${aktif ? 0 : 1}">
                            ${aktif ? '⏸ Pasife Al' : '▶ Aktifleştir'}
                           </button>`
                        : ''
                    }
                </div>
            </article>`;
        }).join('');

        wrap.querySelectorAll('[data-kul-edit]').forEach((b) => {
            b.addEventListener('click', () => {
                const k = tumu.find((x) => Number(x.id) === Number(b.dataset.kulEdit));
                if (k) kullaniciModalAc(k);
            });
        });
        wrap.querySelectorAll('[data-kul-pw]').forEach((b) => {
            b.addEventListener('click', () => {
                const k = tumu.find((x) => Number(x.id) === Number(b.dataset.kulPw));
                if (!k) return;
                $('sifre_kul_id').value = k.id;
                $('sifreKulBilgi').textContent = `${k.ad_soyad} (@${k.kullanici_adi})`;
                $('yeni_sifre').value = '';
                $('yeni_sifre_tekrar').value = '';
                sifreGucGuncelle('');
                openModal('modalSifre');
                setTimeout(() => $('yeni_sifre').focus(), 60);
            });
        });
        wrap.querySelectorAll('[data-kul-durum]').forEach((b) => {
            b.addEventListener('click', () => {
                const k = tumu.find((x) => Number(x.id) === Number(b.dataset.kulDurum));
                if (!k) return;
                const hedef = Number(b.dataset.hedef);
                onayIste(
                    hedef === 1 ? 'Kullanıcıyı Aktifleştir' : 'Kullanıcıyı Pasife Al',
                    `${k.ad_soyad} (@${k.kullanici_adi}) hesabını ${hedef === 1 ? 'aktif hale getirmek' : 'pasife alıp girişini durdurmak'} istiyor musunuz?`,
                    hedef === 1 ? 'Aktifleştir' : 'Pasife Al',
                    hedef === 1 ? 'btn-success' : 'btn-danger',
                    async () => {
                        const y = await apiPost('kullanici_durum', { id: k.id, aktif: hedef });
                        state.data.kullanicilar = y.veri.kullanicilar;
                        kullanicilariCiz();
                        kpiGuncelle();
                        toast(y.mesaj, 'success');
                    }
                );
            });
        });
    }

    function kullaniciModalAc(k = null) {
        $('modalKullaniciBaslik').textContent = k ? 'Kullanıcıyı Düzenle' : 'Yeni Kullanıcı Oluştur';
        $('kul_id').value = k ? k.id : '';
        $('kul_ad_soyad').value = k ? k.ad_soyad : '';
        $('kul_kullanici_adi').value = k ? k.kullanici_adi : '';
        $('kul_telefon').value = k ? (k.telefon || '') : '';
        $('kul_aktif').checked = k ? Number(k.aktif) === 1 : true;
        $('kul_aktif').disabled = !!(k && Number(k.kendisi_mi) === 1);

        const roller = (state.data?.roller || []).filter((r) => {
            if (k && Number(r.id) === Number(k.rol_id)) return true;
            return Number(r.atanabilir) === 1 && Number(r.aktif) === 1;
        });
        secenekleriDoldur(
            $('kul_rol_id'),
            roller.map((r) => ({ val: r.id, label: r.ad + (Number(r.tum_isletmeler) === 1 ? ' (Tüm İşletmeler)' : '') })),
            null,
            k ? k.rol_id : (roller[0]?.id || '')
        );

        if ($('kul_isletme_id')) {
            const islListe = state.data?.isletme_secenekleri || state.data?.isletmeler || [];
            let h = '<option value="">Tüm İşletmeler / Bağımsız</option>';
            for (const i of islListe) {
                h += `<option value="${esc(i.id)}">${esc(i.ad)}${Number(i.aktif) === 1 ? '' : ' (Pasif)'}</option>`;
            }
            $('kul_isletme_id').innerHTML = h;
            $('kul_isletme_id').value = k ? (k.isletme_id ?? '') : (state.data?.yetkiler?.secili_isletme_id || islListe[0]?.id || '');
        }

        const yeniMi = !k;
        $('kul_sifre').value = '';
        $('kul_sifre_tekrar').value = '';
        $('kul_sifre').required = yeniMi;
        $('kul_sifre_tekrar').required = yeniMi;
        $('kulSifreLabel').innerHTML = yeniMi ? 'Şifre <span class="req">*</span>' : 'Yeni Şifre (Opsiyonel)';
        $('kulSifreTekrarLabel').innerHTML = yeniMi ? 'Şifre Tekrar <span class="req">*</span>' : 'Şifre Tekrar';
        $('kulSifreIpucu').textContent = yeniMi
            ? 'En az 8 karakter, en az bir harf ve bir rakam içermelidir.'
            : 'Boş bırakılırsa kullanıcının mevcut şifresi değişmez.';

        openModal('modalKullanici');
        setTimeout(() => $('kul_ad_soyad').focus(), 60);
    }

    function sifreGucGuncelle(s) {
        const bar = $('pwStrengthBar');
        const txt = $('pwStrengthText');
        if (!bar || !txt) return;
        let skor = 0;
        if (s.length >= 8) skor++;
        if (/[a-zA-ZçğıöşüÇĞİÖŞÜ]/.test(s)) skor++;
        if (/\d/.test(s)) skor++;
        if (s.length >= 12 || /[^a-zA-Z0-9çğıöşüÇĞİÖŞÜ]/.test(s)) skor++;

        const renkler = ['#E2E8F0', '#DC2626', '#F59E0B', '#0E9F6E', '#0A7B55'];
        const etiketler = [
            'En az 8 karakter, en az bir harf ve bir rakam.',
            'Zayıf — en az 8 karakter, harf ve rakam ekleyin.',
            'Orta — harf, rakam ve en az 8 karakter gerekli.',
            'Güçlü şifre — kullanıma uygun.',
            'Çok güçlü şifre — mükemmel!'
        ];
        bar.style.width = (skor * 25) + '%';
        bar.style.background = renkler[skor];
        txt.textContent = s ? etiketler[skor] : etiketler[0];
    }

    function gucluSifreUret() {
        const harf = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
        const rakam = '23456789';
        const ozel = '!@#*-_';
        const tum = harf + rakam + ozel;
        const buf = new Uint32Array(12);
        (window.crypto || window.msCrypto).getRandomValues(buf);
        const dizi = [
            harf[buf[0] % 23],
            harf[23 + (buf[1] % 23)],
            rakam[buf[2] % rakam.length],
            ozel[buf[3] % ozel.length],
        ];
        for (let i = 4; i < 12; i++) dizi.push(tum[buf[i] % tum.length]);
        for (let i = dizi.length - 1; i > 0; i--) {
            const j = buf[i] % (i + 1);
            [dizi[i], dizi[j]] = [dizi[j], dizi[i]];
        }
        return dizi.join('');
    }

    /* ========================================================================
       3. ROLLER & GRANÜLER YETKİLER
       ======================================================================== */
    function yetkiAdiBul(kod) {
        for (const grup of Object.values(state.data?.yetki_katalogu_gruplu || {})) {
            if (grup[kod]) return grup[kod].ad;
        }
        return kod;
    }

    function rolleriCiz() {
        const wrap = $('rolListe');
        if (!wrap) return;
        const roller = state.data?.roller || [];
        const toplamYetki = Object.values(state.data?.yetki_katalogu_gruplu || {})
            .reduce((acc, g) => acc + Object.keys(g).length, 0) || 1;

        $('rolOzetSayi').textContent = `${roller.length} rol · ${toplamYetki} granüler yetki anahtarı`;

        wrap.innerHTML = roller.map((r) => {
            const yetkiler = Array.isArray(r.yetkiler) ? r.yetkiler : [];
            const superRol = r.kod === 'super_admin' || Number(r.tum_isletmeler) === 1;
            const yuzde = r.kod === 'super_admin' ? 100 : Math.min(100, Math.round((yetkiler.length / toplamYetki) * 100));
            const duzenleyebilir = Number(r.duzenlenebilir) === 1;
            const silebilir = CFG.superAdmin && Number(r.sistem_rolu) !== 1 && Number(r.kullanici_sayisi) === 0;

            const cipler = r.kod === 'super_admin'
                ? '<span class="badge badge-warning">Tüm Sistem Yetkileri Aktif</span>'
                : (yetkiler.length
                    ? yetkiler.slice(0, 6).map((y) => `<span class="adm-chip">✓ ${esc(yetkiAdiBul(y))}</span>`).join('')
                      + (yetkiler.length > 6 ? `<span class="adm-chip">+${yetkiler.length - 6} yetki daha</span>` : '')
                    : '<span class="adm-chip text-danger">Hiç yetki verilmemiş</span>');

            return `<article class="adm-item-card${Number(r.aktif) === 1 ? '' : ' is-pasif'}">
                <div class="adm-item-head">
                    <div class="adm-item-title-wrap">
                        <div class="adm-avatar ${superRol ? 'super' : 'role'}">${superRol ? '👑' : '🛡️'}</div>
                        <div style="min-width:0;">
                            <h3 class="adm-item-title">${esc(r.ad)}</h3>
                            <div class="adm-item-sub"><code>${esc(r.kod)}</code> · ${esc(r.kullanici_sayisi)} kullanıcı</div>
                        </div>
                    </div>
                    <span class="badge ${Number(r.aktif) === 1 ? 'badge-success' : 'badge-muted'}">
                        ${Number(r.aktif) === 1 ? 'Aktif' : 'Pasif'}
                    </span>
                </div>

                ${r.aciklama ? `<p class="text-sm text-muted" style="margin:0;">${esc(r.aciklama)}</p>` : ''}

                <div class="adm-meta-chips">
                    <span class="badge ${Number(r.tum_isletmeler) === 1 ? 'badge-warning' : 'badge-navy'}">
                        ${Number(r.tum_isletmeler) === 1 ? 'Tüm İşletmeler' : 'Kendi İşletmesi'}
                    </span>
                    ${Number(r.sistem_rolu) === 1 ? '<span class="badge badge-muted">Sistem Rolü</span>' : '<span class="badge badge-success">Özel Rol</span>'}
                </div>

                <div class="progress-row">
                    <div class="row-between text-xs fw-bold">
                        <span class="text-muted">Yetki Kapsamı</span>
                        <span>${r.kod === 'super_admin' ? toplamYetki : yetkiler.length} / ${toplamYetki} (${yuzde}%)</span>
                    </div>
                    <div class="progress-track"><div class="progress-fill ${yuzde === 100 ? 'success' : ''}" style="width:${yuzde}%;"></div></div>
                </div>

                <div class="adm-meta-chips">${cipler}</div>

                <div class="adm-card-actions">
                    <button type="button" class="btn btn-ghost btn-sm" data-rol-edit="${r.id}">
                        ${duzenleyebilir ? '✎ Yetkileri Düzenle' : '👁 Yetkileri İncele'}
                    </button>
                    ${silebilir ? `<button type="button" class="btn btn-danger-soft btn-sm" data-rol-del="${r.id}">🗑 Sil</button>` : ''}
                </div>
            </article>`;
        }).join('');

        wrap.querySelectorAll('[data-rol-edit]').forEach((b) => {
            b.addEventListener('click', () => {
                const r = roller.find((x) => Number(x.id) === Number(b.dataset.rolEdit));
                if (r) rolModalAc(r);
            });
        });
        wrap.querySelectorAll('[data-rol-del]').forEach((b) => {
            b.addEventListener('click', () => {
                const r = roller.find((x) => Number(x.id) === Number(b.dataset.rolDel));
                if (!r) return;
                onayIste(
                    'Rolü Sil',
                    `"${r.ad}" özel rolünü kalıcı olarak silmek istiyor musunuz?`,
                    'Evet, Sil',
                    'btn-danger',
                    async () => {
                        const y = await apiPost('rol_sil', { id: r.id });
                        state.data.roller = y.veri.roller;
                        // Atanabilir/duzenlenebilir bayrakları koru
                        await verileriYukle(true);
                        toast(y.mesaj, 'success');
                    }
                );
            });
        });
    }

    function rolSayacGuncelle() {
        const tum = document.querySelectorAll('#rolYetkiGruplari input[type="checkbox"]');
        const secili = document.querySelectorAll('#rolYetkiGruplari input[type="checkbox"]:checked');
        $('rolSeciliSayi').textContent = `${secili.length} / ${tum.length} yetki seçili`;
        tum.forEach((chk) => chk.closest('.perm-item')?.classList.toggle('checked', chk.checked));
    }

    function rolModalAc(r = null) {
        const duzenlenebilir = r ? Number(r.duzenlenebilir) === 1 : CFG.yetkiler.rol_yonet;
        const kilitliSuper = !!(r && r.kod === 'super_admin');
        const seciliSet = new Set(r && Array.isArray(r.yetkiler) ? r.yetkiler : []);

        $('modalRolBaslik').textContent = r ? (duzenlenebilir ? `Rol Düzenle: ${r.ad}` : `Rol İncele: ${r.ad}`) : 'Yeni Rol Oluştur';
        $('rol_id').value = r ? r.id : '';
        $('rol_ad').value = r ? r.ad : '';
        $('rol_kod').value = r ? r.kod : '';
        $('rol_aciklama').value = r ? (r.aciklama || '') : '';
        $('rol_sira').value = r ? (r.sira ?? 10) : 10;
        $('rol_aktif').checked = r ? Number(r.aktif) === 1 : true;
        if ($('rol_tum_isletmeler')) {
            $('rol_tum_isletmeler').checked = r ? Number(r.tum_isletmeler) === 1 : false;
            $('rol_tum_isletmeler').disabled = !duzenlenebilir || kilitliSuper;
        }

        $('rol_ad').disabled = !duzenlenebilir;
        $('rol_kod').disabled = !duzenlenebilir || kilitliSuper;
        $('rol_aciklama').disabled = !duzenlenebilir;
        $('rol_sira').disabled = !duzenlenebilir;
        $('rol_aktif').disabled = !duzenlenebilir || kilitliSuper;
        $('btnRolKaydet').style.display = duzenlenebilir ? 'inline-flex' : 'none';
        $('rolTopluBtnlar').style.display = (duzenlenebilir && !kilitliSuper) ? 'flex' : 'none';

        const uyari = $('rolKilitUyari');
        if (kilitliSuper) {
            uyari.style.display = 'flex';
            uyari.innerHTML = '<span>ℹ️</span><div>Süper Yönetici sistem rolü güvenlik nedeniyle kendini kilitlemez; tüm yetkiler ve tüm işletmelere erişim her zaman açık tutulur.</div>';
        } else if (!duzenlenebilir) {
            uyari.style.display = 'flex';
            uyari.innerHTML = '<span>🔒</span><div>Bu rolü salt okunur olarak görüntülüyorsunuz.</div>';
        } else {
            uyari.style.display = 'none';
        }

        const gruplar = state.data?.yetki_katalogu_gruplu || {};
        $('rolYetkiGruplari').innerHTML = Object.entries(gruplar).map(([grupAd, yetkiHaritasi], idx) => {
            const maddeler = Object.values(yetkiHaritasi).map((y) => {
                const isaretli = kilitliSuper || seciliSet.has(y.kod);
                const disabled = (!duzenlenebilir || kilitliSuper) ? ' disabled' : '';
                return `<label class="perm-item${isaretli ? ' checked' : ''}">
                    <input type="checkbox" name="yetkiler[]" value="${esc(y.kod)}" data-grup="${idx}"${isaretli ? ' checked' : ''}${disabled}>
                    <div class="perm-item-text">
                        <strong>${esc(y.ad)}</strong>
                        <small>${esc(y.aciklama || '')}</small>
                    </div>
                </label>`;
            }).join('');

            return `<div class="perm-group">
                <div class="perm-group-head">
                    <strong>${esc(grupAd)}</strong>
                    ${duzenlenebilir && !kilitliSuper
                        ? `<div class="perm-group-actions">
                               <button type="button" class="perm-mini-btn" data-grp-all="${idx}">Tümü</button>
                               <button type="button" class="perm-mini-btn" data-grp-none="${idx}">Temizle</button>
                           </div>`
                        : ''
                    }
                </div>
                <div class="perm-grid">${maddeler}</div>
            </div>`;
        }).join('');

        $('rolYetkiGruplari').querySelectorAll('input[type="checkbox"]').forEach((c) => {
            c.addEventListener('change', rolSayacGuncelle);
        });
        $('rolYetkiGruplari').querySelectorAll('[data-grp-all]').forEach((b) => {
            b.addEventListener('click', () => {
                document.querySelectorAll(`#rolYetkiGruplari input[data-grup="${b.dataset.grpAll}"]`).forEach((c) => { c.checked = true; });
                rolSayacGuncelle();
            });
        });
        $('rolYetkiGruplari').querySelectorAll('[data-grp-none]').forEach((b) => {
            b.addEventListener('click', () => {
                document.querySelectorAll(`#rolYetkiGruplari input[data-grup="${b.dataset.grpNone}"]`).forEach((c) => { c.checked = false; });
                rolSayacGuncelle();
            });
        });

        rolSayacGuncelle();
        openModal('modalRol');
    }

    /* ========================================================================
       4. İŞLETMELER
       ======================================================================== */
    function isletmeleriCiz() {
        const wrap = $('isletmeListe');
        if (!wrap) return;
        const tumu = state.data?.isletmeler || [];
        const q = ($('islAra')?.value || '').trim().toLocaleLowerCase('tr-TR');

        const liste = tumu.filter((i) => {
            if (!q) return true;
            return [i.ad, i.yetkili_ad, i.telefon, i.iban, i.banka_adi].join(' ').toLocaleLowerCase('tr-TR').includes(q);
        });

        if (!liste.length) {
            wrap.innerHTML = `<div class="card" style="grid-column:1/-1;"><div class="empty-state">
                <div class="empty-state-ico">🏢</div>
                <h3>İşletme Bulunamadı</h3>
                <p>Eşleşen işletme kaydı bulunmuyor.</p>
            </div></div>`;
            return;
        }

        wrap.innerHTML = liste.map((i) => {
            const aktif = Number(i.aktif) === 1;
            const izleniyor = CFG.superAdmin && Number(i.secili_mi) === 1;
            return `<article class="adm-item-card${aktif ? '' : ' is-pasif'}${izleniyor ? ' is-watching' : ''}">
                <div class="adm-item-head">
                    <div class="adm-item-title-wrap">
                        <div class="adm-avatar biz">🏢</div>
                        <div style="min-width:0;">
                            <h3 class="adm-item-title">${esc(i.ad)}</h3>
                            <div class="adm-item-sub">Yetkili: ${esc(i.yetkili_ad || '-')} · Önek: <code>${esc(i.dekont_onek)}</code></div>
                        </div>
                    </div>
                    <div class="row" style="gap:5px;flex-wrap:wrap;justify-content:flex-end;">
                        ${izleniyor ? '<span class="badge badge-warning">👁 İzleniyor</span>' : ''}
                        <span class="badge ${aktif ? 'badge-success' : 'badge-danger'}">${aktif ? 'Aktif' : 'Pasif'}</span>
                    </div>
                </div>

                <div class="adm-biz-stats">
                    <div class="adm-biz-stat">
                        <span>Öğrenci</span>
                        <strong>${esc(i.ogrenci_sayisi)}</strong>
                    </div>
                    <div class="adm-biz-stat">
                        <span>Aktif Kul.</span>
                        <strong>${esc(i.aktif_kullanici_sayisi)}</strong>
                    </div>
                    <div class="adm-biz-stat money">
                        <span>Tahsilat</span>
                        <strong>${esc(paraFmt(i.toplam_tahsilat, i.para_birimi))}</strong>
                    </div>
                </div>

                <div class="adm-meta-chips">
                    ${i.telefon ? `<a class="adm-chip" href="tel:${esc(i.telefon)}">📞 ${esc(i.telefon)}</a>` : ''}
                    ${i.banka_adi ? `<span class="adm-chip">🏦 ${esc(i.banka_adi)}</span>` : ''}
                    ${i.iban ? `<button type="button" class="adm-chip adm-chip-copy" data-copy="${esc(i.iban)}" title="IBAN kopyala">📋 ${esc(i.iban)}</button>` : ''}
                </div>

                ${i.dekont_baslik || i.dekont_alt_not
                    ? `<div class="text-xs text-muted"><strong>Dekont:</strong> ${esc(i.dekont_baslik || i.ad)} — "${esc(i.dekont_alt_not || '')}"</div>`
                    : ''
                }

                <div class="adm-card-actions">
                    ${CFG.superAdmin
                        ? `<button type="button" class="btn ${izleniyor ? 'btn-warning' : 'btn-primary'} btn-sm" data-isl-sec="${izleniyor ? 0 : i.id}">
                            ${izleniyor ? '🌐 Tüm İşletmeler' : '👁 Bu İşletmeyi İzle'}
                           </button>`
                        : ''
                    }
                    <button type="button" class="btn btn-ghost btn-sm" data-isl-edit="${i.id}">✎ Düzenle</button>
                    ${CFG.superAdmin
                        ? `<button type="button" class="btn ${aktif ? 'btn-danger-soft' : 'btn-success'} btn-sm" data-isl-durum="${i.id}" data-hedef="${aktif ? 0 : 1}">
                            ${aktif ? 'Pasife Al' : 'Aktifleştir'}
                           </button>`
                        : ''
                    }
                </div>
            </article>`;
        }).join('');

        wrap.querySelectorAll('[data-copy]').forEach((b) => {
            b.addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(b.dataset.copy);
                    toast('IBAN panoya kopyalandı.', 'success');
                } catch (_) {
                    toast(b.dataset.copy, 'info');
                }
            });
        });
        wrap.querySelectorAll('[data-isl-sec]').forEach((b) => {
            b.addEventListener('click', () => isletmeSec(Number(b.dataset.islSec)));
        });
        wrap.querySelectorAll('[data-isl-edit]').forEach((b) => {
            b.addEventListener('click', () => {
                const i = tumu.find((x) => Number(x.id) === Number(b.dataset.islEdit));
                if (i) isletmeModalAc(i);
            });
        });
        wrap.querySelectorAll('[data-isl-durum]').forEach((b) => {
            b.addEventListener('click', () => {
                const i = tumu.find((x) => Number(x.id) === Number(b.dataset.islDurum));
                if (!i) return;
                const hedef = Number(b.dataset.hedef);
                onayIste(
                    hedef === 1 ? 'İşletmeyi Aktifleştir' : 'İşletmeyi Pasife Al',
                    `"${i.ad}" işletmesini ${hedef === 1 ? 'aktif hale getirmek' : 'pasife almak'} istiyor musunuz? Pasif işletmelerin normal kullanıcıları sisteme giriş yapamaz.`,
                    hedef === 1 ? 'Aktifleştir' : 'Pasife Al',
                    hedef === 1 ? 'btn-success' : 'btn-danger',
                    async () => {
                        const y = await apiPost('isletme_durum', { id: i.id, aktif: hedef });
                        state.data.isletmeler = y.veri.isletmeler;
                        state.data.isletme_secenekleri = y.veri.isletme_secenekleri;
                        filtreSelectleriniGuncelle();
                        isletmeleriCiz();
                        kpiGuncelle();
                        toast(y.mesaj, 'success');
                    }
                );
            });
        });
    }

    async function isletmeSec(isletmeId) {
        try {
            const y = await apiPost('isletme_sec', { isletme_id: isletmeId });
            toast(y.mesaj, 'success');
            await verileriYukle(true);
            // Üst bardaki layout işletme seçicisi ve alt başlığı senkronize et
            const topSel = document.getElementById('globalIsletmeSec');
            if (topSel) {
                topSel.value = y.veri.secili_isletme_id ? String(y.veri.secili_isletme_id) : '';
            }
            const brandSub = document.querySelector('.brand-sub');
            if (brandSub) {
                brandSub.textContent = y.veri.secili_isletme_id
                    ? (y.veri.isletme?.ad || '')
                    : 'Tüm İşletmeler';
            }
        } catch (err) {
            toast(err.message, 'danger');
        }
    }

    function isletmeModalAc(i = null) {
        $('modalIsletmeBaslik').textContent = i ? `İşletme Düzenle: ${i.ad}` : 'Yeni İşletme Ekle';
        $('isl_id').value = i ? i.id : '';
        $('isl_ad').value = i ? i.ad : '';
        $('isl_yetkili').value = i ? (i.yetkili_ad || '') : '';
        $('isl_telefon').value = i ? (i.telefon || '') : '';
        $('isl_banka').value = i ? (i.banka_adi || '') : '';
        $('isl_iban').value = i ? (i.iban || '') : '';
        $('isl_dekont_baslik').value = i ? (i.dekont_baslik || '') : '';
        $('isl_dekont_onek').value = i ? (i.dekont_onek || 'SRV') : (state.data?.ayarlar?.dekont_onek || 'SRV');
        $('isl_para_birimi').value = i ? (i.para_birimi || '₺') : (state.data?.ayarlar?.para_birimi || '₺');
        $('isl_dekont_alt_not').value = i ? (i.dekont_alt_not || '') : 'Ödemeniz için teşekkür ederiz.';
        if ($('isl_aktif')) $('isl_aktif').checked = i ? Number(i.aktif) === 1 : true;
        openModal('modalIsletme');
        setTimeout(() => $('isl_ad').focus(), 60);
    }

    /* ========================================================================
       5. SİSTEM & WHATSAPP AYARLARI
       ======================================================================== */
    function ayarlariFormaYukle() {
        const a = state.data?.ayarlar;
        if (!a || !$('formAyarlar')) return;
        if ($('ayar_uygulama_adi')) $('ayar_uygulama_adi').value = a.uygulama_adi || '';
        $('ayar_dekont_onek').value = a.dekont_onek || 'SRV';
        $('ayar_donem_bas').value = a.varsayilan_donem_baslangic || '';
        $('ayar_donem_bit').value = a.varsayilan_donem_bitis || '';
        $('ayar_aylik_ucret').value = ServisApp.tutarYaz(a.varsayilan_aylik_ucret || 0);
        $('ayar_para_birimi').value = a.para_birimi || a.varsayilan_para_birimi || '₺';
        $('ayar_wa_dekont').value = a.whatsapp_dekont_sablon || '';
        $('ayar_wa_borc').value = a.whatsapp_borc_sablon || a.whatsapp_hatirlatma_sablon || '';
        $('ayar_wa_rapor').value = a.whatsapp_rapor_sablon || '';

        if ($('ayar_kayit_acik')) {
            $('ayar_kayit_acik').value = (String(a.kayit_acik ?? '1') === '0') ? '0' : '1';
        }
        if ($('ayar_kayit_onay')) {
            $('ayar_kayit_onay').value = (String(a.kayit_onay_gerekli ?? '0') === '1') ? '1' : '0';
        }
        if ($('ayar_kayit_rol')) {
            const sel = $('ayar_kayit_rol');
            const roller = (state.data?.roller || []).filter((r) => Number(r.aktif) === 1 && Number(r.tum_isletmeler) !== 1);
            if (roller.length) {
                sel.innerHTML = roller.map((r) => `<option value="${esc(r.kod)}">${esc(r.ad)}</option>`).join('');
            }
            const hedef = a.kayit_varsayilan_rol || 'isletme_yoneticisi';
            if (Array.from(sel.options).some((o) => o.value === hedef)) {
                sel.value = hedef;
            }
        }
    }

    function degiskenEkle(degisken) {
        const ta = state.sonOdakTextarea || $('ayar_wa_dekont');
        if (!ta) return;
        const start = ta.selectionStart ?? ta.value.length;
        const end = ta.selectionEnd ?? ta.value.length;
        ta.value = ta.value.slice(0, start) + degisken + ta.value.slice(end);
        const pos = start + degisken.length;
        ta.focus();
        try { ta.setSelectionRange(pos, pos); } catch (_) {}
    }

    /* ========================================================================
       6. DENETİM KAYITLARI (CANLI LOG)
       ======================================================================== */
    const ISLEM_META = {
        giris: { etiket: 'Giriş Yapıldı', sinif: 'ok', badge: 'badge-success' },
        cikis: { etiket: 'Çıkış Yapıldı', sinif: 'info', badge: 'badge-navy' },
        giris_basarisiz: { etiket: 'Başarısız Giriş', sinif: 'err', badge: 'badge-danger' },
        giris_engellendi: { etiket: 'Giriş Engellendi', sinif: 'err', badge: 'badge-danger' },
        ilk_kurulum: { etiket: 'İlk Kurulum', sinif: 'ok', badge: 'badge-success' },
        uye_kayit: { etiket: 'Yeni Üye Kaydı', sinif: 'ok', badge: 'badge-success' },
        uye_kayit_onay_bekliyor: { etiket: 'Üye Kaydı (Onay Bekliyor)', sinif: 'warn', badge: 'badge-warning' },
        sifre_degistir: { etiket: 'Şifre Değiştirildi', sinif: 'warn', badge: 'badge-warning' },
        kullanici_ekle: { etiket: 'Kullanıcı Eklendi', sinif: 'ok', badge: 'badge-success' },
        kullanici_guncelle: { etiket: 'Kullanıcı Güncellendi', sinif: 'warn', badge: 'badge-warning' },
        kullanici_sifre_sifirla: { etiket: 'Şifre Sıfırlandı', sinif: 'warn', badge: 'badge-warning' },
        kullanici_durum: { etiket: 'Kullanıcı Durumu', sinif: 'warn', badge: 'badge-warning' },
        isletme_ekle: { etiket: 'İşletme Eklendi', sinif: 'ok', badge: 'badge-success' },
        isletme_guncelle: { etiket: 'İşletme Güncellendi', sinif: 'warn', badge: 'badge-warning' },
        isletme_durum: { etiket: 'İşletme Durumu', sinif: 'warn', badge: 'badge-warning' },
        isletme_filtre_degistir: { etiket: 'İşletme İzleme Değişti', sinif: 'info', badge: 'badge-navy' },
        rol_ekle: { etiket: 'Rol Oluşturuldu', sinif: 'ok', badge: 'badge-success' },
        rol_guncelle: { etiket: 'Rol Güncellendi', sinif: 'warn', badge: 'badge-warning' },
        rol_sil: { etiket: 'Rol Silindi', sinif: 'err', badge: 'badge-danger' },
        tanim_ekle: { etiket: 'Tanım Eklendi', sinif: 'ok', badge: 'badge-success' },
        tanim_guncelle: { etiket: 'Tanım Güncellendi', sinif: 'warn', badge: 'badge-warning' },
        tanim_sil: { etiket: 'Tanım Silindi', sinif: 'err', badge: 'badge-danger' },
        ayar_kaydet: { etiket: 'Ayar Kaydedildi', sinif: 'warn', badge: 'badge-warning' },
        ogrenci_ekle: { etiket: 'Öğrenci Eklendi', sinif: 'ok', badge: 'badge-success' },
        ogrenci_guncelle: { etiket: 'Öğrenci Güncellendi', sinif: 'warn', badge: 'badge-warning' },
        ogrenci_durum: { etiket: 'Öğrenci Durumu', sinif: 'warn', badge: 'badge-warning' },
        ogrenci_sil: { etiket: 'Öğrenci Silindi', sinif: 'err', badge: 'badge-danger' },
        tahsilat_ekle: { etiket: 'Tahsilat Alındı', sinif: 'ok', badge: 'badge-success' },
        tahsilat_iptal: { etiket: 'Tahsilat İptal', sinif: 'err', badge: 'badge-danger' },
        borc_duzenle: { etiket: 'Borç Düzenlendi', sinif: 'warn', badge: 'badge-warning' },
    };

    function islemEtiketi(kod) {
        if (ISLEM_META[kod]) return ISLEM_META[kod];
        if (kod.endsWith('_sil') || kod.endsWith('_iptal')) return { etiket: kod, sinif: 'err', badge: 'badge-danger' };
        if (kod.endsWith('_ekle')) return { etiket: kod, sinif: 'ok', badge: 'badge-success' };
        if (kod.endsWith('_guncelle') || kod.endsWith('_duzenle')) return { etiket: kod, sinif: 'warn', badge: 'badge-warning' };
        return { etiket: kod || 'İşlem', sinif: 'info', badge: 'badge-navy' };
    }

    function detayChipUret(detay) {
        if (!detay || typeof detay !== 'object') return '';
        const cipler = [];
        for (const [k, v] of Object.entries(detay)) {
            if (v === null || v === undefined || v === '') continue;
            const degerStr = Array.isArray(v)
                ? v.join(', ')
                : (typeof v === 'object' ? JSON.stringify(v) : String(v));
            cipler.push(`<span class="adm-chip">${esc(k)}: <strong>${esc(degerStr)}</strong></span>`);
        }
        return cipler.join('');
    }

    function denetimCiz(liste, scrollTop = false) {
        const wrap = $('denetimListe');
        if (!wrap) return;
        $('logSayfaBilgi').textContent = `Sayfa ${state.logSayfa} · ${liste.length} kayıt`;
        $('btnLogOnceki').disabled = state.logSayfa <= 1;
        $('btnLogSonraki').disabled = liste.length < 50;

        if (!liste.length) {
            wrap.innerHTML = `<div class="card"><div class="empty-state">
                <div class="empty-state-ico">📜</div>
                <h3>Kayıt Bulunamadı</h3>
                <p>Seçilen filtrelere uygun denetim kaydı yok.</p>
            </div></div>`;
            return;
        }

        wrap.innerHTML = liste.map((k) => {
            const meta = islemEtiketi(k.islem);
            const tarih = k.olusturma_tarihi_tr || k.olusturma_tarihi || '-';
            const detayHtml = detayChipUret(k.detay);
            return `<article class="audit-row ${meta.sinif}">
                <div class="audit-top">
                    <div class="row-wrap" style="gap:6px;">
                        <span class="badge ${meta.badge}">${esc(meta.etiket)}</span>
                        <span class="text-xs text-muted fw-bold">${esc(k.isletme_adi || 'Sistem / Genel')}</span>
                    </div>
                    <span class="audit-time">${esc(tarih)}</span>
                </div>
                <div class="audit-meta">
                    <span>👤 <strong>${k.kullanici_adi ? '@' + esc(k.kullanici_adi) : 'Misafir / Sistem'}</strong></span>
                    ${k.hedef_tablo ? `<span>• ${esc(k.hedef_tablo)}${k.hedef_id ? ' #' + esc(k.hedef_id) : ''}</span>` : ''}
                    ${k.ip_adresi ? `<span>• IP: <code>${esc(k.ip_adresi)}</code></span>` : ''}
                </div>
                ${detayHtml ? `<div class="audit-details">${detayHtml}</div>` : ''}
            </article>`;
        }).join('');

        if (scrollTop) {
            wrap.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    async function denetimYukle(sayfa = 1) {
        state.logSayfa = Math.max(1, sayfa);
        const params = {
            islem: 'denetim',
            q: ($('logAra')?.value || '').trim(),
            islem_tip: $('logIslemFiltre')?.value || '',
            baslangic: $('logBasTarih')?.value || '',
            bitis: $('logBitTarih')?.value || '',
            sayfa: state.logSayfa,
            limit: 50,
        };
        if ($('logIsletmeFiltre') && $('logIsletmeFiltre').value) {
            params.isletme_id = $('logIsletmeFiltre').value;
        }
        try {
            const y = await apiGet(params);
            if (Array.isArray(y.veri.islem_turleri) && $('logIslemFiltre')) {
                const eski = $('logIslemFiltre').value;
                secenekleriDoldur(
                    $('logIslemFiltre'),
                    y.veri.islem_turleri.map((k) => ({ val: k, label: islemEtiketi(k).etiket + ' (' + k + ')' })),
                    'Tüm İşlemler',
                    eski
                );
            }
            denetimCiz(y.veri.liste || [], sayfa > 1);
        } catch (err) {
            toast(err.message, 'danger');
        }
    }

    /* ========================================================================
       OLAY DİNLEYİCİLERİ
       ======================================================================== */
    document.querySelectorAll('.tab-btn').forEach((btn) => {
        btn.addEventListener('click', () => tabDegistir(btn.dataset.tab));
    });

    document.querySelectorAll('[data-close]').forEach((btn) => {
        btn.addEventListener('click', () => closeModal(btn.dataset.close));
    });
    // Backdrop ve Escape yönetimi ServisApp tarafından ortak sağlanır; yoksa yerel dinleyici devreye girer
    if (!window.ServisApp) {
        document.querySelectorAll('.modal-backdrop').forEach((bd) => {
            bd.addEventListener('click', (e) => {
                if (e.target === bd) closeModal(bd.id);
            });
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                document.querySelectorAll('.modal-backdrop.open').forEach((m) => closeModal(m.id));
            }
        });
    }

    document.querySelectorAll('.pw-eye').forEach((btn) => {
        btn.addEventListener('click', () => {
            const inp = $(btn.dataset.pw);
            if (!inp) return;
            const gizli = inp.type === 'password';
            inp.type = gizli ? 'text' : 'password';
            btn.textContent = gizli ? 'Gizle' : 'Göster';
        });
    });

    if ($('btnGenelYenile')) {
        $('btnGenelYenile').addEventListener('click', () => verileriYukle(false));
    }
    if ($('scopeResetBtn')) {
        $('scopeResetBtn').addEventListener('click', () => isletmeSec(0));
    }
    $('btnOnayDevam').addEventListener('click', async () => {
        const fn = state.onayCallback;
        closeModal('modalOnay');
        state.onayCallback = null;
        if (typeof fn === 'function') {
            try { await fn(); } catch (err) { toast(err.message, 'danger'); }
        }
    });

    // Sözlük olayları
    if ($('btnTanimEkle')) {
        $('btnTanimEkle').addEventListener('click', () => tanimModalAc(state.aktifTanimTip));
    }
    if ($('tanimAra')) $('tanimAra').addEventListener('input', tanimlariCiz);
    if ($('tanimKapsamFiltre')) $('tanimKapsamFiltre').addEventListener('change', tanimlariCiz);
    $('formTanim').addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = $('btnTanimKaydet');
        btn.disabled = true;
        try {
            const fd = new FormData(e.target);
            const payload = Object.fromEntries(fd.entries());
            payload.aktif = $('tanim_aktif').checked ? 1 : 0;
            const y = await apiPost('tanim_kaydet', payload);
            state.data.tanimlar = y.veri.tanimlar;
            tanimTipPilleriCiz();
            tanimlariCiz();
            kpiGuncelle();
            closeModal('modalTanim');
            toast(y.mesaj, 'success');
        } catch (err) {
            toast(err.message, 'danger');
        } finally {
            btn.disabled = false;
        }
    });

    // Kullanıcı olayları
    if ($('btnKullaniciEkle')) $('btnKullaniciEkle').addEventListener('click', () => kullaniciModalAc());
    ['kulAra', 'kulRolFiltre', 'kulIsletmeFiltre', 'kulDurumFiltre'].forEach((id) => {
        const el = $(id);
        if (el) el.addEventListener(id === 'kulAra' ? 'input' : 'change', kullanicilariCiz);
    });
    $('formKullanici').addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = $('btnKullaniciKaydet');
        btn.disabled = true;
        try {
            const fd = new FormData(e.target);
            const payload = Object.fromEntries(fd.entries());
            payload.aktif = $('kul_aktif').checked ? 1 : 0;
            payload.kullanici_adi = (payload.kullanici_adi || '').trim().toLowerCase();
            const y = await apiPost('kullanici_kaydet', payload);
            state.data.kullanicilar = y.veri.kullanicilar;
            kullanicilariCiz();
            kpiGuncelle();
            closeModal('modalKullanici');
            toast(y.mesaj, 'success');
        } catch (err) {
            toast(err.message, 'danger');
        } finally {
            btn.disabled = false;
        }
    });

    // Şifre sıfırlama olayları
    $('yeni_sifre').addEventListener('input', (e) => sifreGucGuncelle(e.target.value));
    $('btnGucluSifreUret').addEventListener('click', () => {
        const s = gucluSifreUret();
        $('yeni_sifre').value = s;
        $('yeni_sifre_tekrar').value = s;
        $('yeni_sifre').type = 'text';
        $('yeni_sifre_tekrar').type = 'text';
        sifreGucGuncelle(s);
        toast('Güçlü şifre oluşturuldu.', 'info');
    });
    $('formSifre').addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = $('btnSifreKaydet');
        btn.disabled = true;
        try {
            const y = await apiPost('kullanici_sifre_sifirla', {
                id: $('sifre_kul_id').value,
                yeni_sifre: $('yeni_sifre').value,
                yeni_sifre_tekrar: $('yeni_sifre_tekrar').value,
            });
            closeModal('modalSifre');
            toast(y.mesaj, 'success');
        } catch (err) {
            toast(err.message, 'danger');
        } finally {
            btn.disabled = false;
        }
    });

    // Rol olayları
    if ($('btnRolEkle')) $('btnRolEkle').addEventListener('click', () => rolModalAc());
    $('btnRolTumSec').addEventListener('click', () => {
        document.querySelectorAll('#rolYetkiGruplari input[type="checkbox"]:not(:disabled)').forEach((c) => { c.checked = true; });
        rolSayacGuncelle();
    });
    $('btnRolHicSec').addEventListener('click', () => {
        document.querySelectorAll('#rolYetkiGruplari input[type="checkbox"]:not(:disabled)').forEach((c) => { c.checked = false; });
        rolSayacGuncelle();
    });
    $('formRol').addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = $('btnRolKaydet');
        btn.disabled = true;
        try {
            const yetkiler = Array.from(document.querySelectorAll('#rolYetkiGruplari input[type="checkbox"]:checked')).map((c) => c.value);
            const payload = {
                id: $('rol_id').value,
                ad: $('rol_ad').value.trim(),
                kod: $('rol_kod').value.trim(),
                aciklama: $('rol_aciklama').value.trim(),
                sira: $('rol_sira').value,
                aktif: $('rol_aktif').checked ? 1 : 0,
                tum_isletmeler: $('rol_tum_isletmeler')?.checked ? 1 : 0,
                yetkiler,
            };
            const y = await apiPost('rol_kaydet', payload);
            state.data.roller = y.veri.roller;
            rolleriCiz();
            filtreSelectleriniGuncelle();
            kpiGuncelle();
            closeModal('modalRol');
            toast(y.mesaj, 'success');
        } catch (err) {
            toast(err.message, 'danger');
        } finally {
            btn.disabled = false;
        }
    });

    // İşletme olayları
    if ($('btnIsletmeEkle')) $('btnIsletmeEkle').addEventListener('click', () => isletmeModalAc());
    if ($('islAra')) $('islAra').addEventListener('input', isletmeleriCiz);
    $('formIsletme').addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = $('btnIsletmeKaydet');
        btn.disabled = true;
        try {
            const fd = new FormData(e.target);
            const payload = Object.fromEntries(fd.entries());
            if ($('isl_aktif')) payload.aktif = $('isl_aktif').checked ? 1 : 0;
            const y = await apiPost('isletme_kaydet', payload);
            state.data.isletmeler = y.veri.isletmeler;
            state.data.isletme_secenekleri = y.veri.isletme_secenekleri;
            ustKapsamRozetiGuncelle();
            filtreSelectleriniGuncelle();
            isletmeleriCiz();
            kpiGuncelle();
            closeModal('modalIsletme');
            toast(y.mesaj, 'success');
        } catch (err) {
            toast(err.message, 'danger');
        } finally {
            btn.disabled = false;
        }
    });

    // Ayarlar & şablon çipleri
    document.querySelectorAll('.tpl-target').forEach((ta) => {
        ta.addEventListener('focus', () => { state.sonOdakTextarea = ta; });
    });
    document.querySelectorAll('#tplChips .tpl-chip').forEach((chip) => {
        chip.addEventListener('click', () => degiskenEkle(chip.dataset.var));
    });
    if ($('formAyarlar')) {
        $('formAyarlar').addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = $('btnAyarKaydet');
            btn.disabled = true;
            try {
                const ayarlar = {
                    dekont_onek: $('ayar_dekont_onek').value.trim().toUpperCase(),
                    varsayilan_donem_baslangic: $('ayar_donem_bas').value,
                    varsayilan_donem_bitis: $('ayar_donem_bit').value,
                    varsayilan_aylik_ucret: $('ayar_aylik_ucret').value,
                    para_birimi: $('ayar_para_birimi').value.trim(),
                    whatsapp_dekont_sablon: $('ayar_wa_dekont').value,
                    whatsapp_borc_sablon: $('ayar_wa_borc').value,
                    whatsapp_rapor_sablon: $('ayar_wa_rapor').value,
                };
                if ($('ayar_uygulama_adi')) ayarlar.uygulama_adi = $('ayar_uygulama_adi').value.trim();
                if ($('ayar_kayit_acik')) {
                    ayarlar.kayit_acik = $('ayar_kayit_acik').value;
                    ayarlar.kayit_onay_gerekli = $('ayar_kayit_onay').value;
                    ayarlar.kayit_varsayilan_rol = $('ayar_kayit_rol').value;
                }
                const y = await apiPost('ayar_kaydet', { ayarlar });
                state.data.ayarlar = y.veri.ayarlar;
                ayarlariFormaYukle();
                toast(y.mesaj, 'success');
            } catch (err) {
                toast(err.message, 'danger');
            } finally {
                btn.disabled = false;
            }
        });
    }

    // Denetim (log) olayları
    if ($('btnLogFiltrele')) $('btnLogFiltrele').addEventListener('click', () => denetimYukle(1));
    if ($('btnLogTemizle')) {
        $('btnLogTemizle').addEventListener('click', () => {
            $('logAra').value = '';
            $('logIslemFiltre').value = '';
            if ($('logIsletmeFiltre')) $('logIsletmeFiltre').value = '';
            $('logBasTarih').value = '';
            $('logBitTarih').value = '';
            denetimYukle(1);
        });
    }
    if ($('logAra')) {
        $('logAra').addEventListener('keydown', (e) => {
            if (e.key === 'Enter') { e.preventDefault(); denetimYukle(1); }
        });
    }
    if ($('btnLogOnceki')) $('btnLogOnceki').addEventListener('click', () => denetimYukle(state.logSayfa - 1));
    if ($('btnLogSonraki')) $('btnLogSonraki').addEventListener('click', () => denetimYukle(state.logSayfa + 1));

    // Başlat
    if (!window.ServisApp) {
        aramaTemizlemeBagla();
    }
    verileriYukle(false);
})();
</script>
<?php $ekScript = (string)ob_get_clean(); ?>
<?php endif; ?>

<?php require __DIR__ . '/includes/layout_alt.php'; ?>
