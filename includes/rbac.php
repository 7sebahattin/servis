<?php
declare(strict_types=1);

/**
 * Rol tabanlı yetkilendirme (RBAC) kataloğu, kontrol ve rol CRUD servisi.
 */

function yetki_katalogu(): array
{
    return [
        // Öğrenci Yönetimi
        'ogrenci_gor' => [
            'kod' => 'ogrenci_gor',
            'grup' => 'Öğrenci Yönetimi',
            'ad' => 'Öğrencileri Görüntüle',
            'aciklama' => 'Öğrenci listesi, detayları ve borç planını görüntüleyebilir.',
        ],
        'ogrenci_ekle' => [
            'kod' => 'ogrenci_ekle',
            'grup' => 'Öğrenci Yönetimi',
            'ad' => 'Öğrenci Ekle',
            'aciklama' => 'Yeni öğrenci kaydı oluşturabilir ve otomatik dönem borcu üretebilir.',
        ],
        'ogrenci_duzenle' => [
            'kod' => 'ogrenci_duzenle',
            'grup' => 'Öğrenci Yönetimi',
            'ad' => 'Öğrenci Düzenle',
            'aciklama' => 'Öğrenci bilgilerini, ücretini, dönemini ve aktif/pasif durumunu güncelleyebilir.',
        ],
        'ogrenci_sil' => [
            'kod' => 'ogrenci_sil',
            'grup' => 'Öğrenci Yönetimi',
            'ad' => 'Öğrenci Sil',
            'aciklama' => 'Tahsilat geçmişi olmayan öğrenci kayıtlarını silebilir.',
        ],

        // Tahsilat ve Borç
        'tahsilat_gor' => [
            'kod' => 'tahsilat_gor',
            'grup' => 'Tahsilat & Borç',
            'ad' => 'Tahsilatları Görüntüle',
            'aciklama' => 'Son tahsilatları ve makbuz detaylarını görüntüleyebilir.',
        ],
        'tahsilat_ekle' => [
            'kod' => 'tahsilat_ekle',
            'grup' => 'Tahsilat & Borç',
            'ad' => 'Tahsilat Al',
            'aciklama' => 'Tekli, çoklu ay veya parçalı tahsilat kaydedip makbuz kesebilir.',
        ],
        'tahsilat_iptal' => [
            'kod' => 'tahsilat_iptal',
            'grup' => 'Tahsilat & Borç',
            'ad' => 'Tahsilat İptal Et',
            'aciklama' => 'Kesilmiş bir tahsilat makbuzunu gerekçe belirterek iptal edebilir.',
        ],
        'borc_duzenle' => [
            'kod' => 'borc_duzenle',
            'grup' => 'Tahsilat & Borç',
            'ad' => 'Aylık Borç / İndirim Düzenle',
            'aciklama' => 'Aylık borç tutarını, indirimi veya pasif/aktif durumunu değiştirebilir.',
        ],

        // Rapor & Paylaşım
        'ozet_gor' => [
            'kod' => 'ozet_gor',
            'grup' => 'Rapor & Paylaşım',
            'ad' => 'Özet Ekranı Görüntüle',
            'aciklama' => 'Toplam borç, tahsilat, geciken alacak ve aylık özet grafiklerini görebilir.',
        ],
        'rapor_gor' => [
            'kod' => 'rapor_gor',
            'grup' => 'Rapor & Paylaşım',
            'ad' => 'Raporları Görüntüle',
            'aciklama' => 'Genel alacak ve öğrenci bazlı alacak döküm raporlarına erişebilir.',
        ],
        'whatsapp_paylas' => [
            'kod' => 'whatsapp_paylas',
            'grup' => 'Rapor & Paylaşım',
            'ad' => 'WhatsApp Paylaşımı',
            'aciklama' => 'Görsel dekont, borç özeti ve raporları WhatsApp üzerinden paylaşabilir.',
        ],

        // Sistem & Yönetim
        'kullanici_yonet' => [
            'kod' => 'kullanici_yonet',
            'grup' => 'Sistem & Yönetim',
            'ad' => 'Kullanıcı Yönetimi',
            'aciklama' => 'Kullanıcı oluşturma, düzenleme, aktif/pasif yapma ve şifre sıfırlama.',
        ],
        'tanim_yonet' => [
            'kod' => 'tanim_yonet',
            'grup' => 'Sistem & Yönetim',
            'ad' => 'Tanımlamaları Yönet',
            'aciklama' => 'Ödeme yöntemleri, okullar, güzergâhlar, araç plakaları, dönemler ve ayarları yönetir.',
        ],
        'isletme_yonet' => [
            'kod' => 'isletme_yonet',
            'grup' => 'Sistem & Yönetim',
            'ad' => 'İşletme ve Rol Yönetimi',
            'aciklama' => 'Yeni işletme ve rol tanımlama, işletmeler arası geçiş yapma.',
        ],
        'denetim_gor' => [
            'kod' => 'denetim_gor',
            'grup' => 'Sistem & Yönetim',
            'ad' => 'Denetim Kayıtlarını Görüntüle',
            'aciklama' => 'Kim hangi işlemi ne zaman yaptı kayıtlarını inceleyebilir.',
        ],
    ];
}

function yetki_katalogu_gruplu(): array
{
    $gruplar = [];
    foreach (yetki_katalogu() as $anahtar => $bilgi) {
        $gruplar[$bilgi['grup']][$anahtar] = $bilgi;
    }
    return $gruplar;
}

function yetki_var_mi(string $yetki, ?array $kullanici = null): bool
{
    if ($kullanici === null) {
        $kullanici = function_exists('aktif_kullanici') ? aktif_kullanici() : null;
    }
    if (!$kullanici) {
        return false;
    }

    // Süper yönetici sistem rolünün kendini kilitlemesini engelle
    if (($kullanici['rol_kod'] ?? '') === 'super_admin' && (int)($kullanici['tum_isletmeler'] ?? 0) === 1) {
        return true;
    }

    $yetkiler = $kullanici['yetkiler'] ?? [];
    if (!is_array($yetkiler)) {
        $decoded = json_decode((string)($kullanici['yetkiler_json'] ?? '[]'), true);
        $yetkiler = is_array($decoded) ? $decoded : [];
    }

    return in_array($yetki, $yetkiler, true);
}

/**
 * @param string|string[] $yetki Dizi verilirse yetkilerden biri yeterlidir; hata mesajında ilki yazılır.
 */
function yetki_zorunlu(string|array $yetki, bool $api = false): void
{
    $yetkiler = (array)$yetki;
    foreach ($yetkiler as $y) {
        if (yetki_var_mi($y)) {
            return;
        }
    }
    $yetki = $yetkiler[0];

    $katalog = yetki_katalogu();
    $etiket = $katalog[$yetki]['ad'] ?? $yetki;
    $mesaj = 'Bu işlem için yetkiniz bulunmuyor: ' . $etiket . '.';

    if ($api) {
        json_yanit(false, $mesaj, [], 403);
    }

    http_response_code(403);
    echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Yetkisiz Erişim</title>'
        . '<style>body{font-family:system-ui,-apple-system,sans-serif;background:#f4f7fb;color:#1b2a41;margin:0;padding:24px;display:flex;align-items:center;justify-content:center;min-height:100vh}'
        . '.kart{background:#fff;border-radius:18px;padding:28px;max-width:420px;width:100%;text-align:center;box-shadow:0 10px 30px rgba(27,42,65,.08)}'
        . '.btn{display:inline-block;margin-top:16px;padding:12px 22px;background:#1d4ed8;color:#fff;text-decoration:none;border-radius:12px;font-weight:600}</style>'
        . '</head><body><div class="kart"><h2>Erişim Yetkiniz Yok</h2><p>' . e($mesaj) . '</p>'
        . '<a class="btn" href="index.php">Ana Sayfaya Dön</a></div></body></html>';
    exit;
}

function rol_listele(bool $sadeceAktif = false): array
{
    $where = $sadeceAktif ? 'WHERE r.aktif = 1' : '';
    $sql = "SELECT r.*,
                   (SELECT COUNT(*) FROM kullanicilar k WHERE k.rol_id = r.id) AS kullanici_sayisi
            FROM roller r
            {$where}
            ORDER BY r.sira ASC, r.id ASC";
    $satirlar = db()->query($sql)->fetchAll();

    foreach ($satirlar as &$satir) {
        $decoded = json_decode((string)($satir['yetkiler_json'] ?? '[]'), true);
        $satir['yetkiler'] = is_array($decoded) ? array_values($decoded) : [];
        $satir['tum_isletmeler'] = (int)$satir['tum_isletmeler'];
        $satir['sistem_rolu'] = (int)$satir['sistem_rolu'];
        $satir['aktif'] = (int)$satir['aktif'];
        $satir['sira'] = (int)$satir['sira'];
        $satir['kullanici_sayisi'] = (int)$satir['kullanici_sayisi'];
    }
    unset($satir);

    return $satirlar;
}

function rol_getir(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT r.*,
                (SELECT COUNT(*) FROM kullanicilar k WHERE k.rol_id = r.id) AS kullanici_sayisi
         FROM roller r
         WHERE r.id = ?
         LIMIT 1'
    );
    $stmt->execute([$id]);
    $satir = $stmt->fetch();
    if (!$satir) {
        return null;
    }

    $decoded = json_decode((string)($satir['yetkiler_json'] ?? '[]'), true);
    $satir['yetkiler'] = is_array($decoded) ? array_values($decoded) : [];
    $satir['tum_isletmeler'] = (int)$satir['tum_isletmeler'];
    $satir['sistem_rolu'] = (int)$satir['sistem_rolu'];
    $satir['aktif'] = (int)$satir['aktif'];
    $satir['sira'] = (int)$satir['sira'];
    $satir['kullanici_sayisi'] = (int)$satir['kullanici_sayisi'];

    return $satir;
}

/** Roller tüm işletmelerce ortak kullanılır; bu yüzden yalnızca Süper Yönetici değiştirebilir. */
function rol_yonetimi_zorunlu(): void
{
    $kullanici = aktif_kullanici();
    if ($kullanici !== null && !super_admin_mi($kullanici)) {
        throw new RuntimeException('Roller tüm işletmelerde ortaktır; yalnızca Süper Yönetici değiştirebilir.', 403);
    }
}

function rol_kaydet(array $veri, ?int $id = null): int
{
    rol_yonetimi_zorunlu();
    $pdo = db();
    $ad = trim((string)($veri['ad'] ?? ''));
    if ($ad === '') {
        throw new InvalidArgumentException('Rol adı zorunludur.', 400);
    }

    $mevcut = null;
    if ($id !== null && $id > 0) {
        $mevcut = rol_getir($id);
        if (!$mevcut) {
            throw new RuntimeException('Güncellenecek rol bulunamadı.', 404);
        }
    }

    $kod = trim((string)($veri['kod'] ?? ($mevcut['kod'] ?? '')));
    if ($kod === '') {
        $kod = slug_kod($ad);
    } else {
        $kod = slug_kod($kod);
    }
    if ($kod === '') {
        throw new InvalidArgumentException('Geçerli bir rol kodu girin.', 400);
    }

    // Kod benzersizlik kontrolü
    if ($mevcut) {
        $chk = $pdo->prepare('SELECT id FROM roller WHERE kod = ? AND id <> ? LIMIT 1');
        $chk->execute([$kod, $mevcut['id']]);
    } else {
        $chk = $pdo->prepare('SELECT id FROM roller WHERE kod = ? LIMIT 1');
        $chk->execute([$kod]);
    }
    if ($chk->fetchColumn()) {
        throw new InvalidArgumentException('Bu rol kodu zaten kullanılıyor.', 400);
    }

    $katalog = array_keys(yetki_katalogu());
    $gelenYetkiler = $veri['yetkiler'] ?? [];
    if (is_string($gelenYetkiler)) {
        $decoded = json_decode($gelenYetkiler, true);
        $gelenYetkiler = is_array($decoded) ? $decoded : [];
    }
    $temizYetkiler = [];
    if (is_array($gelenYetkiler)) {
        foreach ($gelenYetkiler as $y) {
            $y = trim((string)$y);
            if (in_array($y, $katalog, true) && !in_array($y, $temizYetkiler, true)) {
                $temizYetkiler[] = $y;
            }
        }
    }

    $aciklama = trim((string)($veri['aciklama'] ?? ''));
    $tumIsletmeler = !empty($veri['tum_isletmeler']) ? 1 : 0;
    $aktif = isset($veri['aktif']) ? ((int)$veri['aktif'] ? 1 : 0) : 1;
    $sira = (int)($veri['sira'] ?? ($mevcut['sira'] ?? 10));

    // Süper yönetici sistem rolü güvenlik koruması
    if ($mevcut && $mevcut['kod'] === 'super_admin') {
        $kod = 'super_admin';
        $tumIsletmeler = 1;
        $aktif = 1;
        $temizYetkiler = $katalog;
    }

    $yetkilerJson = json_encode($temizYetkiler, JSON_UNESCAPED_UNICODE);

    if ($mevcut) {
        $stmt = $pdo->prepare(
            'UPDATE roller
             SET kod = ?, ad = ?, aciklama = ?, tum_isletmeler = ?, yetkiler_json = ?, aktif = ?, sira = ?
             WHERE id = ?'
        );
        $stmt->execute([$kod, $ad, $aciklama, $tumIsletmeler, $yetkilerJson, $aktif, $sira, $mevcut['id']]);
        denetim_yaz('rol_guncelle', 'roller', (int)$mevcut['id'], ['kod' => $kod, 'ad' => $ad]);
        return (int)$mevcut['id'];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO roller (kod, ad, aciklama, tum_isletmeler, sistem_rolu, yetkiler_json, aktif, sira, olusturma_tarihi)
         VALUES (?, ?, ?, ?, 0, ?, ?, ?, ?)'
    );
    $stmt->execute([$kod, $ad, $aciklama, $tumIsletmeler, $yetkilerJson, $aktif, $sira, db_now()]);
    $yeniId = (int)$pdo->lastInsertId();
    denetim_yaz('rol_ekle', 'roller', $yeniId, ['kod' => $kod, 'ad' => $ad]);
    return $yeniId;
}

function rol_sil(int $id): void
{
    rol_yonetimi_zorunlu();
    $rol = rol_getir($id);
    if (!$rol) {
        throw new RuntimeException('Silinecek rol bulunamadı.', 404);
    }
    if ($rol['sistem_rolu'] === 1) {
        throw new RuntimeException('Sistem rolleri silinemez.', 400);
    }
    if ($rol['kullanici_sayisi'] > 0) {
        throw new RuntimeException('Bu role atanmış kullanıcılar var. Önce kullanıcıların rolünü değiştirin.', 400);
    }

    $stmt = db()->prepare('DELETE FROM roller WHERE id = ?');
    $stmt->execute([$id]);
    denetim_yaz('rol_sil', 'roller', $id, ['kod' => $rol['kod'], 'ad' => $rol['ad']]);
}
