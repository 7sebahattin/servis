<?php
declare(strict_types=1);

/**
 * Süper Yönetici & Dinamik Tanımlamalar JSON API uç noktası.
 *
 * GET  ?islem=ozet_veri
 * GET  ?islem=denetim&q=...&islem_tip=...&isletme_id=...&sayfa=1&limit=50
 * POST islem=isletme_sec             (Super Admin aktif işletme filtresi)
 * POST islem=isletme_kaydet          (İşletme ekle / düzenle)
 * POST islem=isletme_durum           (Super Admin işletme aktif/pasif)
 * POST islem=rol_kaydet              (Rol ve granüler yetkileri ekle / düzenle)
 * POST islem=rol_sil                 (Super Admin özel rol sil)
 * POST islem=kullanici_kaydet        (Kullanıcı ekle / düzenle)
 * POST islem=kullanici_sifre_sifirla (Kullanıcı şifre sıfırla)
 * POST islem=kullanici_durum         (Kullanıcı aktif/pasif)
 * POST islem=tanim_kaydet            (Dinamik sözlük ekle / düzenle)
 * POST islem=tanim_sil               (Dinamik sözlük sil)
 * POST islem=ayar_kaydet             (Sistem & WhatsApp şablon ayarlarını kaydet)
 */

define('SERVIS_API', true);
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$aktifKullanici = giris_zorunlu(true);
$metot = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$islem = trim((string)istek_param('islem', $metot === 'GET' ? 'ozet_veri' : ''));

function api_post_csrf_zorunlu(string $metot): void
{
    if ($metot !== 'POST') {
        json_yanit(false, 'Bu işlem için POST metodu kullanılmalıdır.', [], 405);
    }
    csrf_zorunlu(true);
}

function api_bool_coz(mixed $deger, bool $varsayilan = true): int
{
    if ($deger === null || $deger === '') {
        return $varsayilan ? 1 : 0;
    }
    if (is_bool($deger)) {
        return $deger ? 1 : 0;
    }
    if (is_int($deger) || is_float($deger)) {
        return ((int)$deger) !== 0 ? 1 : 0;
    }
    $metin = tr_kucult(trim((string)$deger));
    if (in_array($metin, ['1', 'true', 'evet', 'yes', 'on', 'aktif'], true)) {
        return 1;
    }
    if (in_array($metin, ['0', 'false', 'hayir', 'no', 'off', 'pasif'], true)) {
        return 0;
    }
    return $varsayilan ? 1 : 0;
}

function api_istek_verisi(): array
{
    $json = istek_json();
    return !empty($json) ? $json : $_POST;
}

function api_isletmeler_istatistikli(array $kullanici): array
{
    $pdo = db();
    $super = super_admin_mi($kullanici);
    $satirlar = isletme_listele(false);
    if (empty($satirlar)) {
        return [];
    }

    $ids = array_map(static fn(array $r): int => (int)$r['id'], $satirlar);
    $ph = implode(',', array_fill(0, count($ids), '?'));

    // Öğrenci sayıları
    $ogrMap = [];
    $stmtOgr = $pdo->prepare(
        "SELECT isletme_id,
                COUNT(*) AS toplam,
                SUM(CASE WHEN aktif = 1 THEN 1 ELSE 0 END) AS aktif
         FROM ogrenciler
         WHERE isletme_id IN ({$ph})
         GROUP BY isletme_id"
    );
    $stmtOgr->execute($ids);
    foreach ($stmtOgr->fetchAll() as $row) {
        $ogrMap[(int)$row['isletme_id']] = [
            'toplam' => (int)$row['toplam'],
            'aktif' => (int)$row['aktif'],
        ];
    }

    // Kullanıcı sayıları
    $kulMap = [];
    $stmtKul = $pdo->prepare(
        "SELECT isletme_id,
                COUNT(*) AS toplam,
                SUM(CASE WHEN aktif = 1 THEN 1 ELSE 0 END) AS aktif
         FROM kullanicilar
         WHERE isletme_id IN ({$ph})
         GROUP BY isletme_id"
    );
    $stmtKul->execute($ids);
    foreach ($stmtKul->fetchAll() as $row) {
        $kulMap[(int)$row['isletme_id']] = [
            'toplam' => (int)$row['toplam'],
            'aktif' => (int)$row['aktif'],
        ];
    }

    // Toplam tahsilat (iptal edilmemiş)
    $tahMap = [];
    $stmtTah = $pdo->prepare(
        "SELECT isletme_id, COALESCE(SUM(toplam_tutar), 0) AS toplam
         FROM tahsilatlar
         WHERE isletme_id IN ({$ph}) AND iptal = 0
         GROUP BY isletme_id"
    );
    $stmtTah->execute($ids);
    foreach ($stmtTah->fetchAll() as $row) {
        $tahMap[(int)$row['isletme_id']] = kurus_dan_tl(kurus_yap($row['toplam']));
    }

    $seciliId = $super ? aktif_isletme_id() : (int)($kullanici['isletme_id'] ?? 0);
    foreach ($satirlar as &$satir) {
        $iid = (int)$satir['id'];
        $satir['ogrenci_sayisi'] = $ogrMap[$iid]['toplam'] ?? 0;
        $satir['aktif_ogrenci_sayisi'] = $ogrMap[$iid]['aktif'] ?? 0;
        $satir['kullanici_sayisi'] = $kulMap[$iid]['toplam'] ?? 0;
        $satir['aktif_kullanici_sayisi'] = $kulMap[$iid]['aktif'] ?? 0;
        $satir['toplam_tahsilat'] = $tahMap[$iid] ?? 0.0;
        $satir['para_birimi'] = trim((string)($satir['para_birimi'] ?? '')) !== '' ? (string)$satir['para_birimi'] : '₺';
        $satir['dekont_onek'] = trim((string)($satir['dekont_onek'] ?? '')) !== '' ? (string)$satir['dekont_onek'] : 'SRV';
        $satir['secili_mi'] = ($seciliId !== null && $seciliId === $iid) ? 1 : 0;
    }
    unset($satir);

    return $satirlar;
}

function api_kullanicilar_listele(array $kullanici, ?int $filtreIsletme = null): array
{
    $kosullar = [];
    $params = [];

    if (!super_admin_mi($kullanici)) {
        $kosullar[] = 'k.isletme_id = ?';
        $params[] = (int)($kullanici['isletme_id'] ?? -1);
    } elseif ($filtreIsletme !== null && $filtreIsletme > 0) {
        $kosullar[] = 'k.isletme_id = ?';
        $params[] = $filtreIsletme;
    }

    $where = $kosullar ? ('WHERE ' . implode(' AND ', $kosullar)) : '';
    $sql = "SELECT k.id, k.isletme_id, k.rol_id, k.kullanici_adi, k.ad_soyad, k.telefon,
                   k.aktif, k.son_giris_tarihi, k.son_giris_ip, k.olusturma_tarihi, k.guncelleme_tarihi,
                   r.kod AS rol_kod, r.ad AS rol_ad, r.tum_isletmeler, r.sistem_rolu,
                   i.ad AS isletme_adi
            FROM kullanicilar k
            INNER JOIN roller r ON r.id = k.rol_id
            LEFT JOIN isletmeler i ON i.id = k.isletme_id
            {$where}
            ORDER BY k.aktif DESC, r.sira ASC, k.ad_soyad ASC, k.id ASC";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $satirlar = $stmt->fetchAll();

    foreach ($satirlar as &$s) {
        $s['id'] = (int)$s['id'];
        $s['isletme_id'] = $s['isletme_id'] !== null ? (int)$s['isletme_id'] : null;
        $s['rol_id'] = (int)$s['rol_id'];
        $s['aktif'] = (int)$s['aktif'];
        $s['tum_isletmeler'] = (int)$s['tum_isletmeler'];
        $s['sistem_rolu'] = (int)$s['sistem_rolu'];
        $s['isletme_adi'] = (string)($s['isletme_adi'] ?? '');
        $s['son_giris_tarihi_tr'] = !empty($s['son_giris_tarihi']) ? tarih_saat_format((string)$s['son_giris_tarihi']) : 'Henüz giriş yok';
        $s['olusturma_tarihi_tr'] = tarih_saat_format((string)$s['olusturma_tarihi']);
        $s['kendisi_mi'] = ($s['id'] === (int)$kullanici['id']) ? 1 : 0;
    }
    unset($s);

    return $satirlar;
}

function api_tanimlar_gruplu(array $kullanici): array
{
    $tipler = tanim_tipleri();
    $gruplar = [];
    foreach (array_keys($tipler) as $tip) {
        $gruplar[$tip] = [];
    }

    $super = super_admin_mi($kullanici);
    if ($super) {
        // Süper yönetici tüm genel ve işletme bazlı tanımları birlikte görsün
        $sql = 'SELECT t.*, i.ad AS isletme_adi
                FROM tanimlar t
                LEFT JOIN isletmeler i ON i.id = t.isletme_id
                ORDER BY t.tip ASC, t.isletme_id ASC, t.sira ASC, t.ad ASC, t.id ASC';
        $satirlar = db()->query($sql)->fetchAll();
        foreach ($satirlar as $satir) {
            $norm = tanim_satir_normalize($satir);
            $gruplar[$norm['tip']][] = $norm;
        }
    } else {
        foreach (array_keys($tipler) as $tip) {
            $gruplar[$tip] = tanim_listele($tip, (int)($kullanici['isletme_id'] ?? -1), false);
        }
    }

    return $gruplar;
}

function api_ayarlari_paketle(array $kullanici): array
{
    $hedefIsletme = super_admin_mi($kullanici) ? 0 : max(0, (int)($kullanici['isletme_id'] ?? 0));
    $ham = tum_ayarlari_getir($hedefIsletme);

    $paraBirimi = $ham['para_birimi'] ?? $ham['varsayilan_para_birimi'] ?? '₺';
    $onek = $ham['dekont_onek'] ?? 'SRV';
    if ($hedefIsletme > 0) {
        // Makbuz öneki ve para birimi işletme kaydından okunur; form da orada geçerli olanı gösterir
        $isletme = isletme_bilgisi($hedefIsletme);
        $paraBirimi = (string)$isletme['para_birimi'];
        $onek = (string)$isletme['dekont_onek'];
        $ham['uygulama_adi'] = ayar_getir('uygulama_adi', 'Servis Takip');
    }
    $borcSablon = $ham['whatsapp_borc_sablon'] ?? $ham['whatsapp_hatirlatma_sablon'] ?? '';
    $dekontSablon = $ham['whatsapp_dekont_sablon'] ?? '';
    $raporSablon = $ham['whatsapp_rapor_sablon'] ?? '';

    return array_merge($ham, [
        'uygulama_adi' => $ham['uygulama_adi'] ?? 'Servis Takip',
        'varsayilan_donem_baslangic' => $ham['varsayilan_donem_baslangic'] ?? '2026-09-01',
        'varsayilan_donem_bitis' => $ham['varsayilan_donem_bitis'] ?? '2027-06-30',
        'varsayilan_aylik_ucret' => $ham['varsayilan_aylik_ucret'] ?? '0',
        'para_birimi' => $paraBirimi !== '' ? $paraBirimi : '₺',
        'varsayilan_para_birimi' => $paraBirimi !== '' ? $paraBirimi : '₺',
        'dekont_onek' => makbuz_onek_duzelt($onek),
        'whatsapp_dekont_sablon' => $dekontSablon,
        'whatsapp_borc_sablon' => $borcSablon,
        'whatsapp_hatirlatma_sablon' => $borcSablon,
        'whatsapp_rapor_sablon' => $raporSablon,
        'kayit_acik' => $ham['kayit_acik'] ?? '1',
        'kayit_onay_gerekli' => $ham['kayit_onay_gerekli'] ?? '0',
        'kayit_varsayilan_rol' => $ham['kayit_varsayilan_rol'] ?? 'isletme_yoneticisi',
    ]);
}

function api_denetim_islem_turleri(array $kullanici): array
{
    if (super_admin_mi($kullanici)) {
        $stmt = db()->query('SELECT DISTINCT islem FROM denetim_kayitlari WHERE islem <> \'\' ORDER BY islem ASC');
        return $stmt ? array_values($stmt->fetchAll(PDO::FETCH_COLUMN)) : [];
    }

    $stmt = db()->prepare(
        'SELECT DISTINCT islem FROM denetim_kayitlari WHERE isletme_id = ? AND islem <> \'\' ORDER BY islem ASC'
    );
    $stmt->execute([(int)($kullanici['isletme_id'] ?? -1)]);
    return array_values($stmt->fetchAll(PDO::FETCH_COLUMN));
}

function api_aktif_super_admin_sayisi(?int $haricId = null): int
{
    if ($haricId !== null && $haricId > 0) {
        $stmt = db()->prepare(
            'SELECT COUNT(*)
             FROM kullanicilar k
             INNER JOIN roller r ON r.id = k.rol_id
             WHERE r.tum_isletmeler = 1 AND r.aktif = 1 AND k.aktif = 1 AND k.id <> ?'
        );
        $stmt->execute([$haricId]);
        return (int)$stmt->fetchColumn();
    }

    return (int)db()->query(
        'SELECT COUNT(*)
         FROM kullanicilar k
         INNER JOIN roller r ON r.id = k.rol_id
         WHERE r.tum_isletmeler = 1 AND r.aktif = 1 AND k.aktif = 1'
    )->fetchColumn();
}

function api_hedef_kullanici_getir_ve_kontrol(int $hedefId, array $aktifKullanici): array
{
    $stmt = db()->prepare(
        'SELECT k.*, r.kod AS rol_kod, r.ad AS rol_ad, r.tum_isletmeler
         FROM kullanicilar k
         INNER JOIN roller r ON r.id = k.rol_id
         WHERE k.id = ?
         LIMIT 1'
    );
    $stmt->execute([$hedefId]);
    $hedef = $stmt->fetch();
    if (!$hedef) {
        throw new RuntimeException('Kullanıcı bulunamadı.', 404);
    }

    if (!super_admin_mi($aktifKullanici)) {
        if ((int)$hedef['tum_isletmeler'] === 1) {
            throw new RuntimeException('Süper yönetici hesapları üzerinde işlem yapma yetkiniz yok.', 403);
        }
        if ((int)($hedef['isletme_id'] ?? -1) !== (int)($aktifKullanici['isletme_id'] ?? -2)) {
            throw new RuntimeException('Bu kullanıcı üzerinde işlem yapma yetkiniz yok.', 403);
        }
    }

    return $hedef;
}

try {
    $super = super_admin_mi($aktifKullanici);
    $yetkiIsletme = yetki_var_mi('isletme_yonet', $aktifKullanici);
    $yetkiKullanici = yetki_var_mi('kullanici_yonet', $aktifKullanici);
    $yetkiTanim = yetki_var_mi('tanim_yonet', $aktifKullanici);
    $yetkiDenetim = yetki_var_mi('denetim_gor', $aktifKullanici);

    switch ($islem) {
        case 'isletme_sec':
            api_post_csrf_zorunlu($metot);
            if (!$super) {
                json_yanit(false, 'İşletme değiştirme yetkisi yalnızca Süper Yönetici rolüne aittir.', [], 403);
            }

            $hamId = istek_param('isletme_id', istek_param('id'));
            $hedefId = ($hamId === null || $hamId === '' || (int)$hamId <= 0) ? null : (int)$hamId;
            aktif_isletme_degistir($hedefId);

            json_yanit(true, $hedefId ? 'Aktif işletme filtresi güncellendi.' : 'Tüm işletmeler görünümüne geçildi.', [
                'secili_isletme_id' => aktif_isletme_id(),
                'isletme' => isletme_bilgisi(),
            ]);

        case 'ozet_veri':
            if (!$super && !$yetkiIsletme && !$yetkiKullanici && !$yetkiTanim && !$yetkiDenetim) {
                json_yanit(false, 'Tanımlamalar ve yönetim ekranına erişim yetkiniz bulunmuyor.', [], 403);
            }

            $veri = [
                'yetkiler' => [
                    'super_admin' => $super,
                    'isletme_yonet' => $yetkiIsletme,
                    'kullanici_yonet' => $yetkiKullanici,
                    'tanim_yonet' => $yetkiTanim,
                    'denetim_gor' => $yetkiDenetim,
                    'rol_yonet' => $super || ($yetkiTanim && $yetkiKullanici),
                    'aktif_kullanici_id' => (int)$aktifKullanici['id'],
                    'kendi_isletme_id' => $aktifKullanici['isletme_id'],
                    'secili_isletme_id' => aktif_isletme_id(),
                ],
                'isletme_secenekleri' => isletme_listele(false),
            ];

            if ($yetkiIsletme || $super) {
                $veri['isletmeler'] = api_isletmeler_istatistikli($aktifKullanici);
            }

            if ($yetkiKullanici || $yetkiTanim || $yetkiIsletme || $super) {
                $roller = rol_listele(false);
                foreach ($roller as &$r) {
                    $r['atanabilir'] = ($super || (int)$r['tum_isletmeler'] !== 1) ? 1 : 0;
                    $r['duzenlenebilir'] = $super ? 1 : 0;
                }
                unset($r);
                $veri['roller'] = $roller;
                $veri['yetki_katalogu_gruplu'] = yetki_katalogu_gruplu();
            }

            if ($yetkiKullanici) {
                $veri['kullanicilar'] = api_kullanicilar_listele($aktifKullanici);
            }

            if ($yetkiTanim) {
                $veri['tanim_tipleri'] = tanim_tipleri();
                $veri['tanimlar'] = api_tanimlar_gruplu($aktifKullanici);
                $veri['ayarlar'] = api_ayarlari_paketle($aktifKullanici);
            }

            if ($yetkiDenetim) {
                $veri['denetim'] = denetim_listele(['limit' => 50]);
                $veri['denetim_islem_turleri'] = api_denetim_islem_turleri($aktifKullanici);
            }

            json_yanit(true, 'Yönetim verileri yüklendi.', $veri);

        case 'isletme_kaydet':
            api_post_csrf_zorunlu($metot);
            yetki_zorunlu('isletme_yonet', true);

            $kaynak = api_istek_verisi();
            $id = (int)($kaynak['id'] ?? 0);
            $pdo = db();

            $mevcut = null;
            if ($id > 0) {
                $stmt = $pdo->prepare('SELECT * FROM isletmeler WHERE id = ? LIMIT 1');
                $stmt->execute([$id]);
                $mevcut = $stmt->fetch();
                if (!$mevcut) {
                    throw new RuntimeException('Güncellenecek işletme bulunamadı.', 404);
                }
                if (!$super && (int)$mevcut['id'] !== (int)($aktifKullanici['isletme_id'] ?? -1)) {
                    throw new RuntimeException('Yalnızca kendi işletmenizin bilgilerini düzenleyebilirsiniz.', 403);
                }
            } elseif (!$super) {
                throw new RuntimeException('Yeni işletme oluşturma yetkisi yalnızca Süper Yönetici rolüne aittir.', 403);
            }

            $ad = mb_substr(trim((string)($kaynak['ad'] ?? ($mevcut['ad'] ?? ''))), 0, 150, 'UTF-8');
            if ($ad === '') {
                throw new InvalidArgumentException('İşletme adı zorunludur.', 400);
            }

            $yetkiliAd = mb_substr(trim((string)($kaynak['yetkili_ad'] ?? ($mevcut['yetkili_ad'] ?? ''))), 0, 120, 'UTF-8');
            $telefon = mb_substr(trim((string)($kaynak['telefon'] ?? ($mevcut['telefon'] ?? ''))), 0, 30, 'UTF-8');
            $iban = strtoupper(mb_substr(trim(preg_replace('/\s+/', ' ', (string)($kaynak['iban'] ?? ($mevcut['iban'] ?? ''))) ?? ''), 0, 50, 'UTF-8'));
            $bankaAdi = mb_substr(trim((string)($kaynak['banka_adi'] ?? ($mevcut['banka_adi'] ?? ''))), 0, 100, 'UTF-8');
            $dekontBaslik = mb_substr(trim((string)($kaynak['dekont_baslik'] ?? ($mevcut['dekont_baslik'] ?? ''))), 0, 150, 'UTF-8');
            if ($dekontBaslik === '') {
                $dekontBaslik = $ad;
            }
            $dekontAltNot = mb_substr(trim((string)($kaynak['dekont_alt_not'] ?? ($mevcut['dekont_alt_not'] ?? 'Ödemeniz için teşekkür ederiz.'))), 0, 255, 'UTF-8');

            $dekontOnek = makbuz_onek_duzelt((string)($kaynak['dekont_onek'] ?? ($mevcut['dekont_onek'] ?? ayar_getir('dekont_onek', 'SRV'))));

            $paraBirimi = mb_substr(trim((string)($kaynak['para_birimi'] ?? ($mevcut['para_birimi'] ?? ayar_getir('para_birimi', '₺')))), 0, 10, 'UTF-8');
            if ($paraBirimi === '') {
                $paraBirimi = '₺';
            }

            $aktif = ($super && array_key_exists('aktif', $kaynak))
                ? api_bool_coz($kaynak['aktif'], true)
                : ($mevcut ? (int)$mevcut['aktif'] : 1);

            $simdi = db_now();

            if ($mevcut) {
                $stmt = $pdo->prepare(
                    'UPDATE isletmeler
                     SET ad = ?, yetkili_ad = ?, telefon = ?, iban = ?, banka_adi = ?,
                         dekont_baslik = ?, dekont_alt_not = ?, dekont_onek = ?, para_birimi = ?,
                         aktif = ?, guncelleme_tarihi = ?
                     WHERE id = ?'
                );
                $stmt->execute([
                    $ad, $yetkiliAd, $telefon, $iban, $bankaAdi,
                    $dekontBaslik, $dekontAltNot, $dekontOnek, $paraBirimi,
                    $aktif, $simdi, $id,
                ]);
                denetim_yaz('isletme_guncelle', 'isletmeler', $id, ['ad' => $ad, 'aktif' => $aktif], $id);
                $mesaj = 'İşletme bilgileri güncellendi.';
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO isletmeler
                     (ad, yetkili_ad, telefon, iban, banka_adi, dekont_baslik, dekont_alt_not,
                      dekont_onek, para_birimi, aktif, olusturma_tarihi, guncelleme_tarihi)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $ad, $yetkiliAd, $telefon, $iban, $bankaAdi,
                    $dekontBaslik, $dekontAltNot, $dekontOnek, $paraBirimi,
                    $aktif, $simdi, $simdi,
                ]);
                $id = (int)$pdo->lastInsertId();
                denetim_yaz('isletme_ekle', 'isletmeler', $id, ['ad' => $ad, 'dekont_onek' => $dekontOnek], $id);
                $mesaj = 'Yeni işletme oluşturuldu.';
            }

            json_yanit(true, $mesaj, [
                'id' => $id,
                'isletmeler' => api_isletmeler_istatistikli($aktifKullanici),
                'isletme_secenekleri' => isletme_listele(false),
            ]);

        case 'isletme_durum':
            api_post_csrf_zorunlu($metot);
            if (!$super || !$yetkiIsletme) {
                json_yanit(false, 'İşletme durumunu değiştirme yetkiniz yok.', [], 403);
            }

            $id = (int)istek_param('id', 0);
            if ($id <= 0) {
                throw new InvalidArgumentException('Geçerli bir işletme ID belirtilmelidir.', 400);
            }

            $pdo = db();
            $stmt = $pdo->prepare('SELECT id, ad, aktif FROM isletmeler WHERE id = ? LIMIT 1');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) {
                throw new RuntimeException('İşletme bulunamadı.', 404);
            }

            $hamAktif = istek_param('aktif');
            $yeniAktif = $hamAktif !== null ? api_bool_coz($hamAktif, true) : ((int)$row['aktif'] === 1 ? 0 : 1);

            $pdo->prepare('UPDATE isletmeler SET aktif = ?, guncelleme_tarihi = ? WHERE id = ?')
                ->execute([$yeniAktif, db_now(), $id]);
            denetim_yaz('isletme_durum', 'isletmeler', $id, ['ad' => $row['ad'], 'aktif' => $yeniAktif], $id);

            json_yanit(true, $yeniAktif === 1 ? 'İşletme aktifleştirildi.' : 'İşletme pasife alındı.', [
                'id' => $id,
                'aktif' => $yeniAktif,
                'isletmeler' => api_isletmeler_istatistikli($aktifKullanici),
                'isletme_secenekleri' => isletme_listele(false),
            ]);

        case 'rol_kaydet':
            api_post_csrf_zorunlu($metot);
            if (!$super) {
                json_yanit(false, 'Roller tüm işletmelerde ortaktır; yalnızca Süper Yönetici değiştirebilir.', [], 403);
            }

            $kaynak = api_istek_verisi();
            $id = (int)($kaynak['id'] ?? 0);
            $kaynak['tum_isletmeler'] = api_bool_coz($kaynak['tum_isletmeler'] ?? 0, false);
            $kaynak['aktif'] = api_bool_coz($kaynak['aktif'] ?? 1, true);

            $rolId = rol_kaydet($kaynak, $id > 0 ? $id : null);
            $roller = rol_listele(false);
            foreach ($roller as &$r) {
                $r['atanabilir'] = ($super || (int)$r['tum_isletmeler'] !== 1) ? 1 : 0;
                $r['duzenlenebilir'] = $super ? 1 : 0;
            }
            unset($r);

            json_yanit(true, $id > 0 ? 'Rol ve yetkiler güncellendi.' : 'Yeni rol oluşturuldu.', [
                'id' => $rolId,
                'rol' => rol_getir($rolId),
                'roller' => $roller,
            ]);

        case 'rol_sil':
            api_post_csrf_zorunlu($metot);
            if (!$super) {
                json_yanit(false, 'Rol silme yetkisi yalnızca Süper Yönetici rolüne aittir.', [], 403);
            }

            $id = (int)istek_param('id', 0);
            if ($id <= 0) {
                throw new InvalidArgumentException('Geçerli bir rol ID belirtilmelidir.', 400);
            }

            rol_sil($id);
            $roller = rol_listele(false);
            foreach ($roller as &$r) {
                $r['atanabilir'] = 1;
                $r['duzenlenebilir'] = 1;
            }
            unset($r);
            json_yanit(true, 'Rol silindi.', [
                'id' => $id,
                'roller' => $roller,
            ]);

        case 'kullanici_kaydet':
            api_post_csrf_zorunlu($metot);
            yetki_zorunlu('kullanici_yonet', true);

            $kaynak = api_istek_verisi();
            $id = (int)($kaynak['id'] ?? 0);
            $pdo = db();

            $mevcut = null;
            if ($id > 0) {
                $mevcut = api_hedef_kullanici_getir_ve_kontrol($id, $aktifKullanici);
            }

            $kullaniciAdi = kullanici_adi_duzelt((string)($kaynak['kullanici_adi'] ?? ($mevcut['kullanici_adi'] ?? '')));
            if (!preg_match('/^[a-z0-9._]{3,60}$/', $kullaniciAdi)) {
                throw new InvalidArgumentException('Kullanıcı adı 3-60 karakter olmalı ve yalnızca küçük harf, rakam, nokta (.) veya alt çizgi (_) içermelidir.', 400);
            }

            // Kullanıcı adı benzersizlik kontrolü
            if ($mevcut) {
                $chkKul = $pdo->prepare('SELECT id FROM kullanicilar WHERE LOWER(kullanici_adi) = LOWER(?) AND id <> ? LIMIT 1');
                $chkKul->execute([$kullaniciAdi, $id]);
            } else {
                $chkKul = $pdo->prepare('SELECT id FROM kullanicilar WHERE LOWER(kullanici_adi) = LOWER(?) LIMIT 1');
                $chkKul->execute([$kullaniciAdi]);
            }
            if ($chkKul->fetchColumn()) {
                throw new InvalidArgumentException('Bu kullanıcı adı zaten başka bir kullanıcı tarafından kullanılıyor.', 400);
            }

            $adSoyad = mb_substr(trim((string)($kaynak['ad_soyad'] ?? ($mevcut['ad_soyad'] ?? ''))), 0, 120, 'UTF-8');
            if ($adSoyad === '') {
                throw new InvalidArgumentException('Ad soyad alanı zorunludur.', 400);
            }

            $telefon = mb_substr(trim((string)($kaynak['telefon'] ?? ($mevcut['telefon'] ?? ''))), 0, 30, 'UTF-8');

            $rolId = (int)($kaynak['rol_id'] ?? ($mevcut['rol_id'] ?? 0));
            $rol = $rolId > 0 ? rol_getir($rolId) : null;
            if (!$rol) {
                throw new InvalidArgumentException('Geçerli bir rol seçmelisiniz.', 400);
            }
            if ((int)$rol['aktif'] !== 1 && (!$mevcut || (int)$mevcut['rol_id'] !== $rolId)) {
                throw new InvalidArgumentException('Pasif durumdaki bir rol kullanıcıya atanamaz.', 400);
            }
            if (!$super && (int)$rol['tum_isletmeler'] === 1) {
                throw new RuntimeException('Tüm işletmelere yetkili bir rol atama yetkiniz yok.', 403);
            }

            // İşletme izolasyon kontrolü
            if (!$super) {
                $kendiIsletme = (int)($aktifKullanici['isletme_id'] ?? 0);
                if (array_key_exists('isletme_id', $kaynak) && $kaynak['isletme_id'] !== '' && $kaynak['isletme_id'] !== null) {
                    if ((int)$kaynak['isletme_id'] !== $kendiIsletme) {
                        throw new RuntimeException('Başka bir işletmeye kullanıcı atayamazsınız.', 403);
                    }
                }
                $isletmeId = $kendiIsletme;
            } else {
                $hamIsletme = $kaynak['isletme_id'] ?? ($mevcut ? $mevcut['isletme_id'] : null);
                $isletmeId = ($hamIsletme === '' || $hamIsletme === null || (int)$hamIsletme <= 0) ? null : (int)$hamIsletme;

                if ($isletmeId !== null) {
                    $chkIsl = $pdo->prepare('SELECT id FROM isletmeler WHERE id = ? LIMIT 1');
                    $chkIsl->execute([$isletmeId]);
                    if (!$chkIsl->fetchColumn()) {
                        throw new InvalidArgumentException('Seçilen işletme bulunamadı.', 400);
                    }
                } elseif ((int)$rol['tum_isletmeler'] !== 1) {
                    throw new InvalidArgumentException('İşletme bazlı roller için bir işletme seçmelisiniz.', 400);
                }
            }

            $aktif = array_key_exists('aktif', $kaynak)
                ? api_bool_coz($kaynak['aktif'], true)
                : ($mevcut ? (int)$mevcut['aktif'] : 1);

            // Kendini kilitleme ve son süper yönetici koruması
            if ($mevcut && $id === (int)$aktifKullanici['id']) {
                if ($aktif === 0) {
                    throw new InvalidArgumentException('Kendi hesabınızı pasife alamazsınız.', 400);
                }
                if ((int)$mevcut['tum_isletmeler'] === 1 && (int)$rol['tum_isletmeler'] !== 1) {
                    throw new InvalidArgumentException('Kendi süper yönetici yetkinizi kaldıramazsınız.', 400);
                }
            }
            if ($mevcut && (int)$mevcut['tum_isletmeler'] === 1 && ($aktif === 0 || (int)$rol['tum_isletmeler'] !== 1)) {
                if (api_aktif_super_admin_sayisi($id) === 0) {
                    throw new InvalidArgumentException('Sistemde en az bir aktif Süper Yönetici hesabı kalmalıdır.', 400);
                }
            }

            $sifre = (string)($kaynak['sifre'] ?? '');
            $sifreTekrar = array_key_exists('sifre_tekrar', $kaynak) ? (string)$kaynak['sifre_tekrar'] : '';

            if (!$mevcut) {
                $gucHata = sifre_guclu_mu($sifre);
                if ($gucHata !== null) {
                    throw new InvalidArgumentException($gucHata, 400);
                }
                if ($sifreTekrar !== '' && !hash_equals($sifre, $sifreTekrar)) {
                    throw new InvalidArgumentException('Şifre ve şifre tekrarı eşleşmiyor.', 400);
                }
            } elseif ($sifre !== '') {
                $gucHata = sifre_guclu_mu($sifre);
                if ($gucHata !== null) {
                    throw new InvalidArgumentException($gucHata, 400);
                }
                if ($sifreTekrar !== '' && !hash_equals($sifre, $sifreTekrar)) {
                    throw new InvalidArgumentException('Şifre ve şifre tekrarı eşleşmiyor.', 400);
                }
            }

            $simdi = db_now();

            if ($mevcut) {
                if ($sifre !== '') {
                    $stmt = $pdo->prepare(
                        'UPDATE kullanicilar
                         SET isletme_id = ?, rol_id = ?, kullanici_adi = ?, ad_soyad = ?,
                             telefon = ?, aktif = ?, sifre_hash = ?, guncelleme_tarihi = ?
                         WHERE id = ?'
                    );
                    $stmt->execute([
                        $isletmeId, $rolId, $kullaniciAdi, $adSoyad,
                        $telefon, $aktif, password_hash($sifre, PASSWORD_DEFAULT), $simdi, $id,
                    ]);
                    oturum_sifre_izi_yaz($id);
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE kullanicilar
                         SET isletme_id = ?, rol_id = ?, kullanici_adi = ?, ad_soyad = ?,
                             telefon = ?, aktif = ?, guncelleme_tarihi = ?
                         WHERE id = ?'
                    );
                    $stmt->execute([
                        $isletmeId, $rolId, $kullaniciAdi, $adSoyad,
                        $telefon, $aktif, $simdi, $id,
                    ]);
                }

                denetim_yaz(
                    'kullanici_guncelle',
                    'kullanicilar',
                    $id,
                    [
                        'kullanici_adi' => $kullaniciAdi,
                        'ad_soyad' => $adSoyad,
                        'rol' => $rol['ad'],
                        'aktif' => $aktif,
                        'sifre_degisti' => $sifre !== '',
                    ],
                    $isletmeId
                );
                $mesaj = 'Kullanıcı bilgileri güncellendi.';
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO kullanicilar
                     (isletme_id, rol_id, kullanici_adi, sifre_hash, ad_soyad, telefon, aktif,
                      son_giris_tarihi, son_giris_ip, olusturma_tarihi, guncelleme_tarihi)
                     VALUES (?, ?, ?, ?, ?, ?, ?, NULL, \'\', ?, ?)'
                );
                $stmt->execute([
                    $isletmeId, $rolId, $kullaniciAdi, password_hash($sifre, PASSWORD_DEFAULT),
                    $adSoyad, $telefon, $aktif, $simdi, $simdi,
                ]);
                $id = (int)$pdo->lastInsertId();

                denetim_yaz(
                    'kullanici_ekle',
                    'kullanicilar',
                    $id,
                    [
                        'kullanici_adi' => $kullaniciAdi,
                        'ad_soyad' => $adSoyad,
                        'rol' => $rol['ad'],
                        'aktif' => $aktif,
                    ],
                    $isletmeId
                );
                $mesaj = 'Yeni kullanıcı oluşturuldu.';
            }

            json_yanit(true, $mesaj, [
                'id' => $id,
                'kullanicilar' => api_kullanicilar_listele($aktifKullanici),
            ]);

        case 'kullanici_sifre_sifirla':
            api_post_csrf_zorunlu($metot);
            yetki_zorunlu('kullanici_yonet', true);

            $kaynak = api_istek_verisi();
            $id = (int)($kaynak['id'] ?? $kaynak['kullanici_id'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException('Geçerli bir kullanıcı ID belirtilmelidir.', 400);
            }

            $hedef = api_hedef_kullanici_getir_ve_kontrol($id, $aktifKullanici);
            $yeniSifre = (string)($kaynak['yeni_sifre'] ?? $kaynak['sifre'] ?? '');
            $tekrar = array_key_exists('yeni_sifre_tekrar', $kaynak) ? (string)$kaynak['yeni_sifre_tekrar'] : '';

            $gucHata = sifre_guclu_mu($yeniSifre);
            if ($gucHata !== null) {
                throw new InvalidArgumentException($gucHata, 400);
            }
            if ($tekrar !== '' && !hash_equals($yeniSifre, $tekrar)) {
                throw new InvalidArgumentException('Yeni şifre ve tekrarı eşleşmiyor.', 400);
            }

            db()->prepare('UPDATE kullanicilar SET sifre_hash = ?, guncelleme_tarihi = ? WHERE id = ?')
                ->execute([password_hash($yeniSifre, PASSWORD_DEFAULT), db_now(), $id]);
            oturum_sifre_izi_yaz($id);

            denetim_yaz(
                'kullanici_sifre_sifirla',
                'kullanicilar',
                $id,
                ['kullanici_adi' => $hedef['kullanici_adi']],
                $hedef['isletme_id'] !== null ? (int)$hedef['isletme_id'] : null
            );

            json_yanit(true, $hedef['ad_soyad'] . ' kullanıcısının şifresi sıfırlandı.', ['id' => $id]);

        case 'kullanici_durum':
            api_post_csrf_zorunlu($metot);
            yetki_zorunlu('kullanici_yonet', true);

            $id = (int)istek_param('id', istek_param('kullanici_id', 0));
            if ($id <= 0) {
                throw new InvalidArgumentException('Geçerli bir kullanıcı ID belirtilmelidir.', 400);
            }

            $hedef = api_hedef_kullanici_getir_ve_kontrol($id, $aktifKullanici);
            $hamAktif = istek_param('aktif');
            $yeniAktif = $hamAktif !== null ? api_bool_coz($hamAktif, true) : ((int)$hedef['aktif'] === 1 ? 0 : 1);

            if ($id === (int)$aktifKullanici['id'] && $yeniAktif === 0) {
                throw new InvalidArgumentException('Kendi hesabınızı pasife alamazsınız.', 400);
            }
            if ((int)$hedef['tum_isletmeler'] === 1 && $yeniAktif === 0 && api_aktif_super_admin_sayisi($id) === 0) {
                throw new InvalidArgumentException('Sistemde en az bir aktif Süper Yönetici hesabı kalmalıdır.', 400);
            }

            db()->prepare('UPDATE kullanicilar SET aktif = ?, guncelleme_tarihi = ? WHERE id = ?')
                ->execute([$yeniAktif, db_now(), $id]);

            denetim_yaz(
                'kullanici_durum',
                'kullanicilar',
                $id,
                ['kullanici_adi' => $hedef['kullanici_adi'], 'aktif' => $yeniAktif],
                $hedef['isletme_id'] !== null ? (int)$hedef['isletme_id'] : null
            );

            json_yanit(true, $yeniAktif === 1 ? 'Kullanıcı aktifleştirildi.' : 'Kullanıcı pasife alındı.', [
                'id' => $id,
                'aktif' => $yeniAktif,
                'kullanicilar' => api_kullanicilar_listele($aktifKullanici),
            ]);

        case 'tanim_kaydet':
            api_post_csrf_zorunlu($metot);
            yetki_zorunlu('tanim_yonet', true);

            $kaynak = api_istek_verisi();
            $id = (int)($kaynak['id'] ?? 0);
            $tip = trim((string)($kaynak['tip'] ?? ''));

            if ($tip === '' && $id > 0) {
                $eski = tanim_getir($id);
                if ($eski) {
                    $tip = (string)$eski['tip'];
                }
            }

            // Tip bazlı yapılandırılmış deger_json üretimi
            $deger = [];
            if (isset($kaynak['deger']) && is_array($kaynak['deger'])) {
                $deger = $kaynak['deger'];
            } elseif (!empty($kaynak['deger_json']) && is_string($kaynak['deger_json'])) {
                $decoded = json_decode($kaynak['deger_json'], true);
                if (is_array($decoded)) {
                    $deger = $decoded;
                }
            }

            if ($tip === 'donem_sablonu') {
                if (array_key_exists('baslangic', $kaynak)) {
                    $deger['baslangic'] = trim((string)$kaynak['baslangic']);
                }
                if (array_key_exists('bitis', $kaynak)) {
                    $deger['bitis'] = trim((string)$kaynak['bitis']);
                }
                if (empty($deger['baslangic']) || empty($deger['bitis'])) {
                    throw new InvalidArgumentException('Dönem şablonu için başlangıç ve bitiş tarihi zorunludur.', 400);
                }
            } elseif ($tip === 'arac_plaka') {
                if (array_key_exists('kapasite', $kaynak)) {
                    $kap = trim((string)$kaynak['kapasite']);
                    if ($kap !== '') {
                        $deger['kapasite'] = max(0, (int)$kap);
                    } else {
                        unset($deger['kapasite']);
                    }
                }
                if (array_key_exists('sofor', $kaynak)) {
                    $sofor = trim((string)$kaynak['sofor']);
                    if ($sofor !== '') {
                        $deger['sofor'] = mb_substr($sofor, 0, 120, 'UTF-8');
                    } else {
                        unset($deger['sofor']);
                    }
                }
                if (array_key_exists('sofor_telefon', $kaynak)) {
                    $tel = trim((string)$kaynak['sofor_telefon']);
                    if ($tel !== '') {
                        $deger['sofor_telefon'] = mb_substr($tel, 0, 30, 'UTF-8');
                    } else {
                        unset($deger['sofor_telefon']);
                    }
                }
            } elseif ($tip === 'okul') {
                if (array_key_exists('adres', $kaynak)) {
                    $adres = trim((string)$kaynak['adres']);
                    if ($adres !== '') {
                        $deger['adres'] = mb_substr($adres, 0, 200, 'UTF-8');
                    } else {
                        unset($deger['adres']);
                    }
                }
                if (array_key_exists('telefon', $kaynak)) {
                    $tel = trim((string)$kaynak['telefon']);
                    if ($tel !== '') {
                        $deger['telefon'] = mb_substr($tel, 0, 30, 'UTF-8');
                    } else {
                        unset($deger['telefon']);
                    }
                }
            } elseif ($tip === 'guzergah') {
                if (array_key_exists('aciklama', $kaynak)) {
                    $acik = trim((string)$kaynak['aciklama']);
                    if ($acik !== '') {
                        $deger['aciklama'] = mb_substr($acik, 0, 200, 'UTF-8');
                    } else {
                        unset($deger['aciklama']);
                    }
                }
                if (array_key_exists('ucret', $kaynak)) {
                    $ucretHam = trim((string)$kaynak['ucret']);
                    if ($ucretHam !== '') {
                        $deger['ucret'] = tutar_zorunlu($ucretHam, 'Önerilen aylık ücret');
                    } else {
                        unset($deger['ucret']);
                    }
                }
            } elseif ($tip === 'odeme_yontemi') {
                if (array_key_exists('aciklama', $kaynak)) {
                    $acik = trim((string)$kaynak['aciklama']);
                    if ($acik !== '') {
                        $deger['aciklama'] = mb_substr($acik, 0, 200, 'UTF-8');
                    } else {
                        unset($deger['aciklama']);
                    }
                }
            }

            $kayitVeri = [
                'tip' => $tip,
                'kod' => trim((string)($kaynak['kod'] ?? '')),
                'ad' => trim((string)($kaynak['ad'] ?? '')),
                'sira' => (int)($kaynak['sira'] ?? 0),
                'aktif' => api_bool_coz($kaynak['aktif'] ?? 1, true),
                'deger' => !empty($deger) ? $deger : null,
            ];
            if ($super && array_key_exists('isletme_id', $kaynak)) {
                $kayitVeri['isletme_id'] = $kaynak['isletme_id'];
            }

            $tanimId = tanim_kaydet($kayitVeri, $id > 0 ? $id : null);
            json_yanit(true, $id > 0 ? 'Tanım güncellendi.' : 'Yeni tanım eklendi.', [
                'id' => $tanimId,
                'tanim' => tanim_getir($tanimId),
                'tanimlar' => api_tanimlar_gruplu($aktifKullanici),
            ]);

        case 'tanim_sil':
            api_post_csrf_zorunlu($metot);
            yetki_zorunlu('tanim_yonet', true);

            $id = (int)istek_param('id', 0);
            if ($id <= 0) {
                throw new InvalidArgumentException('Geçerli bir tanım ID belirtilmelidir.', 400);
            }

            tanim_sil($id);
            json_yanit(true, 'Tanım silindi.', [
                'id' => $id,
                'tanimlar' => api_tanimlar_gruplu($aktifKullanici),
            ]);

        case 'ayar_kaydet':
            api_post_csrf_zorunlu($metot);
            yetki_zorunlu('tanim_yonet', true);

            $kaynak = api_istek_verisi();
            $isletmeId = 0;
            if (!$super) {
                $isletmeId = (int)($aktifKullanici['isletme_id'] ?? 0);
                if ($isletmeId <= 0) {
                    throw new RuntimeException('Kullanıcınıza tanımlı bir işletme bulunamadı.', 403);
                }
            } elseif (isset($kaynak['isletme_id']) && $kaynak['isletme_id'] !== '' && (int)$kaynak['isletme_id'] > 0) {
                $isletmeId = (int)$kaynak['isletme_id'];
                $chk = db()->prepare('SELECT id FROM isletmeler WHERE id = ? LIMIT 1');
                $chk->execute([$isletmeId]);
                if (!$chk->fetchColumn()) {
                    throw new InvalidArgumentException('Seçilen işletme bulunamadı.', 400);
                }
            }

            $izinliAyarlar = [
                'uygulama_adi' => 'Uygulama başlığı',
                'varsayilan_donem_baslangic' => 'Varsayılan dönem başlangıç tarihi',
                'varsayilan_donem_bitis' => 'Varsayılan dönem bitiş tarihi',
                'varsayilan_aylik_ucret' => 'Yeni öğrenci varsayılan aylık ücreti',
                'para_birimi' => 'Para birimi simgesi',
                'varsayilan_para_birimi' => 'Varsayılan para birimi simgesi',
                'dekont_onek' => 'Varsayılan makbuz öneki',
                'whatsapp_dekont_sablon' => 'WhatsApp tahsilat dekont mesaj şablonu',
                'whatsapp_borc_sablon' => 'WhatsApp borç hatırlatma mesaj şablonu',
                'whatsapp_hatirlatma_sablon' => 'WhatsApp borç hatırlatma mesaj şablonu',
                'whatsapp_rapor_sablon' => 'WhatsApp öğrenci alacak raporu mesaj şablonu',
                'kayit_acik' => 'Self-servis üye kaydı açık/kapalı',
                'kayit_onay_gerekli' => 'Yeni üyeler için yönetici onayı gerekli mi',
                'kayit_varsayilan_rol' => 'Yeni üyelerin varsayılan rol kodu',
            ];

            $girdi = [];
            if (isset($kaynak['ayarlar']) && is_array($kaynak['ayarlar'])) {
                $girdi = $kaynak['ayarlar'];
            } elseif (isset($kaynak['anahtar']) && is_string($kaynak['anahtar'])) {
                $girdi[$kaynak['anahtar']] = (string)($kaynak['deger'] ?? '');
            } else {
                foreach (array_keys($izinliAyarlar) as $k) {
                    if (array_key_exists($k, $kaynak)) {
                        $girdi[$k] = $kaynak[$k];
                    }
                }
            }

            if (empty($girdi)) {
                throw new InvalidArgumentException('Kaydedilecek ayar bulunamadı.', 400);
            }

            $basTarih = isset($girdi['varsayilan_donem_baslangic']) ? trim((string)$girdi['varsayilan_donem_baslangic']) : '';
            $bitTarih = isset($girdi['varsayilan_donem_bitis']) ? trim((string)$girdi['varsayilan_donem_bitis']) : '';
            if ($basTarih !== '' && !gecerli_tarih_mi($basTarih)) {
                throw new InvalidArgumentException('Varsayılan dönem başlangıç tarihi geçerli olmalıdır (YYYY-AA-GG).', 400);
            }
            if ($bitTarih !== '' && !gecerli_tarih_mi($bitTarih)) {
                throw new InvalidArgumentException('Varsayılan dönem bitiş tarihi geçerli olmalıdır (YYYY-AA-GG).', 400);
            }
            if ($basTarih !== '' && $bitTarih !== '' && $basTarih > $bitTarih) {
                throw new InvalidArgumentException('Dönem başlangıç tarihi bitiş tarihinden sonra olamaz.', 400);
            }

            foreach ($girdi as $anahtar => $degerHam) {
                if (str_starts_with((string)$anahtar, 'whatsapp_') && isset($izinliAyarlar[$anahtar])) {
                    sablon_dogrula((string)$degerHam, $izinliAyarlar[$anahtar]);
                }
            }

            $sadeceSuperAyarlar = ['uygulama_adi', 'kayit_acik', 'kayit_onay_gerekli', 'kayit_varsayilan_rol'];
            $kaydedilenAnahtarlar = [];
            foreach ($girdi as $anahtar => $degerHam) {
                $anahtar = trim((string)$anahtar);
                if (!isset($izinliAyarlar[$anahtar])) {
                    continue;
                }
                if (in_array($anahtar, $sadeceSuperAyarlar, true) && !$super) {
                    continue;
                }
                $deger = trim((string)$degerHam);

                if ($anahtar === 'varsayilan_aylik_ucret') {
                    $deger = $deger !== '' ? (string)tutar_zorunlu($deger, 'Varsayılan aylık ücret') : '0';
                } elseif ($anahtar === 'dekont_onek') {
                    $deger = makbuz_onek_duzelt($deger);
                } elseif ($anahtar === 'para_birimi' || $anahtar === 'varsayilan_para_birimi') {
                    $deger = mb_substr($deger !== '' ? $deger : '₺', 0, 10, 'UTF-8');
                } elseif ($anahtar === 'uygulama_adi') {
                    $deger = mb_substr($deger !== '' ? $deger : 'Servis Takip', 0, 80, 'UTF-8');
                } elseif ($anahtar === 'kayit_acik' || $anahtar === 'kayit_onay_gerekli') {
                    $deger = in_array(strtolower($deger), ['1', 'true', 'evet', 'on'], true) ? '1' : '0';
                } elseif ($anahtar === 'kayit_varsayilan_rol') {
                    $rChk = db()->prepare('SELECT kod FROM roller WHERE kod = ? AND aktif = 1 AND tum_isletmeler = 0 LIMIT 1');
                    $rChk->execute([$deger]);
                    $bulunanKod = $rChk->fetchColumn();
                    if (!$bulunanKod) {
                        throw new InvalidArgumentException('Varsayılan kayıt rolü geçerli ve işletme bazlı bir rol olmalıdır.', 400);
                    }
                    $deger = (string)$bulunanKod;
                }

                ayar_kaydet($anahtar, $deger, in_array($anahtar, $sadeceSuperAyarlar, true) ? 0 : $isletmeId, $izinliAyarlar[$anahtar]);
                $kaydedilenAnahtarlar[] = $anahtar;
                if ($isletmeId > 0 && in_array($anahtar, ['dekont_onek', 'para_birimi', 'varsayilan_para_birimi'], true)) {
                    $sutun = $anahtar === 'dekont_onek' ? 'dekont_onek' : 'para_birimi';
                    db()->prepare("UPDATE isletmeler SET {$sutun} = ?, guncelleme_tarihi = ? WHERE id = ?")
                        ->execute([$deger, db_now(), $isletmeId]);
                }

                // Uyumluluk eşitlemesi: goc.php / rapor_servis.php ile iki anahtar da güncel kalsın
                if ($anahtar === 'para_birimi') {
                    ayar_kaydet('varsayilan_para_birimi', $deger, $isletmeId, $izinliAyarlar['varsayilan_para_birimi']);
                } elseif ($anahtar === 'varsayilan_para_birimi') {
                    ayar_kaydet('para_birimi', $deger, $isletmeId, $izinliAyarlar['para_birimi']);
                } elseif ($anahtar === 'whatsapp_borc_sablon') {
                    ayar_kaydet('whatsapp_hatirlatma_sablon', $deger, $isletmeId, $izinliAyarlar['whatsapp_hatirlatma_sablon']);
                } elseif ($anahtar === 'whatsapp_hatirlatma_sablon') {
                    ayar_kaydet('whatsapp_borc_sablon', $deger, $isletmeId, $izinliAyarlar['whatsapp_borc_sablon']);
                }
            }

            if (empty($kaydedilenAnahtarlar)) {
                throw new InvalidArgumentException('Kaydedilebilir geçerli bir ayar anahtarı belirtilmedi.', 400);
            }

            json_yanit(true, 'Sistem ve WhatsApp ayarları kaydedildi.', [
                'kaydedilen' => array_values(array_unique($kaydedilenAnahtarlar)),
                'ayarlar' => api_ayarlari_paketle($aktifKullanici),
            ]);

        case 'denetim':
            yetki_zorunlu('denetim_gor', true);

            $q = trim((string)istek_param('q', ''));
            $islemFiltre = trim((string)istek_param('islem_tip', istek_param('eylem', '')));
            $sayfa = max(1, (int)istek_param('sayfa', 1));
            $limit = max(1, min(200, (int)istek_param('limit', 50)));

            $filtre = [
                'q' => $q,
                'islem' => $islemFiltre,
                'baslangic' => trim((string)istek_param('baslangic', '')),
                'bitis' => trim((string)istek_param('bitis', '')),
                'sayfa' => $q !== '' ? 1 : $sayfa,
                'limit' => $q !== '' ? 500 : $limit,
            ];

            if ($super) {
                $hamIsl = istek_param('isletme_id');
                if ($hamIsl !== null && $hamIsl !== '' && (int)$hamIsl > 0) {
                    $filtre['isletme_id'] = (int)$hamIsl;
                }
            }

            $kayitlar = denetim_listele($filtre);
            if ($q !== '') {
                $offset = ($sayfa - 1) * $limit;
                $kayitlar = array_slice($kayitlar, $offset, $limit);
            }

            foreach ($kayitlar as &$k) {
                $k['olusturma_tarihi_tr'] = tarih_saat_format((string)($k['olusturma_tarihi'] ?? ''));
            }
            unset($k);

            json_yanit(true, 'Denetim kayıtları getirildi.', [
                'liste' => $kayitlar,
                'adet' => count($kayitlar),
                'sayfa' => $sayfa,
                'limit' => $limit,
                'islem_turleri' => api_denetim_islem_turleri($aktifKullanici),
            ]);

        default:
            json_yanit(false, 'Geçersiz işlem parametresi.', [], 400);
    }
} catch (PDOException $e) {
    vt_hatasi_yanitla($e, 'api/tanimlamalar');
} catch (InvalidArgumentException | RuntimeException $e) {
    json_yanit(false, $e->getMessage(), [], hata_kodu_ayikla($e, 400));
} catch (Throwable $e) {
    error_log('[api/tanimlamalar] ' . $e->getMessage());
    $mesaj = app_debug_mi() ? $e->getMessage() : 'İşlem sırasında beklenmeyen bir sunucu hatası oluştu.';
    json_yanit(false, $mesaj, [], 500);
}
