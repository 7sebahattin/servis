<?php
declare(strict_types=1);

/**
 * Dinamik tanımlamalar (sözlük) ve sistem ayarları servisi.
 * Kodda sabit iş listesi tutulmaz; ödeme yöntemleri, okullar, güzergâhlar,
 * araç plakaları ve dönem şablonları bu servis üzerinden veritabanında yönetilir.
 */

function tanim_tipleri(): array
{
    return [
        'odeme_yontemi' => 'Ödeme Yöntemi',
        'okul' => 'Okul',
        'guzergah' => 'Güzergâh',
        'arac_plaka' => 'Araç Plakası',
        'donem_sablonu' => 'Dönem Şablonu',
    ];
}

function tanim_satir_normalize(array $satir): array
{
    $satir['id'] = (int)$satir['id'];
    $satir['isletme_id'] = (int)$satir['isletme_id'];
    $satir['sira'] = (int)$satir['sira'];
    $satir['aktif'] = (int)$satir['aktif'];
    $satir['genel'] = $satir['isletme_id'] === 0 ? 1 : 0;

    $decoded = null;
    if (!empty($satir['deger_json'])) {
        $tmp = json_decode((string)$satir['deger_json'], true);
        if (is_array($tmp)) {
            $decoded = $tmp;
        }
    }
    $satir['deger'] = $decoded;
    $satir['tip_adi'] = tanim_tipleri()[$satir['tip']] ?? (string)$satir['tip'];

    return $satir;
}

function tanim_listele(string $tip, ?int $isletmeId = null, bool $sadeceAktif = true): array
{
    $kullanici = aktif_kullanici();
    $kosullar = ['t.tip = ?'];
    $params = [trim($tip)];

    if ($kullanici !== null && !super_admin_mi($kullanici)) {
        // Normal kullanıcı yalnızca genel (0) ve kendi işletmesinin tanımlarını görür
        $hedefIsletme = (int)($kullanici['isletme_id'] ?? -1);
        $kosullar[] = '(t.isletme_id = 0 OR t.isletme_id = ?)';
        $params[] = $hedefIsletme;
    } else {
        if ($isletmeId === null && $kullanici !== null) {
            $isletmeId = aktif_isletme_id();
        }
        if ($isletmeId !== null && $isletmeId > 0) {
            $kosullar[] = '(t.isletme_id = 0 OR t.isletme_id = ?)';
            $params[] = $isletmeId;
        } elseif ($isletmeId === 0) {
            $kosullar[] = 't.isletme_id = 0';
        }
    }

    if ($sadeceAktif) {
        $kosullar[] = 't.aktif = 1';
    }

    $where = implode(' AND ', $kosullar);
    $sql = "SELECT t.*, i.ad AS isletme_adi
            FROM tanimlar t
            LEFT JOIN isletmeler i ON i.id = t.isletme_id
            WHERE {$where}
            ORDER BY t.sira ASC, t.ad ASC, t.id ASC";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $satirlar = $stmt->fetchAll();

    return array_map('tanim_satir_normalize', $satirlar);
}

function tanim_getir(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT t.*, i.ad AS isletme_adi
         FROM tanimlar t
         LEFT JOIN isletmeler i ON i.id = t.isletme_id
         WHERE t.id = ?
         LIMIT 1'
    );
    $stmt->execute([$id]);
    $satir = $stmt->fetch();
    if (!$satir) {
        return null;
    }

    $kullanici = aktif_kullanici();
    if ($kullanici !== null && !super_admin_mi($kullanici)) {
        $rowIsletme = (int)$satir['isletme_id'];
        if ($rowIsletme !== 0 && $rowIsletme !== (int)$kullanici['isletme_id']) {
            return null;
        }
    }

    return tanim_satir_normalize($satir);
}

function tanim_kaydet(array $veri, ?int $id = null): int
{
    $pdo = db();
    $tipler = tanim_tipleri();
    $kullanici = aktif_kullanici();
    $super = ($kullanici === null) || super_admin_mi($kullanici);

    $mevcut = null;
    if ($id !== null && $id > 0) {
        $stmt = $pdo->prepare('SELECT * FROM tanimlar WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $mevcut = $stmt->fetch();
        if (!$mevcut) {
            throw new RuntimeException('Güncellenecek tanım bulunamadı.', 404);
        }
        if (!$super && (int)$mevcut['isletme_id'] !== (int)$kullanici['isletme_id']) {
            throw new RuntimeException('Genel veya başka bir işletmeye ait tanımı düzenleyemezsiniz.', 403);
        }
    }

    $tip = trim((string)($veri['tip'] ?? ($mevcut['tip'] ?? '')));
    if (!isset($tipler[$tip])) {
        throw new InvalidArgumentException('Geçersiz tanım tipi.', 400);
    }

    $ad = metin_sinirli($veri['ad'] ?? ($mevcut['ad'] ?? ''), 150, 'Tanım adı');
    if ($ad === '') {
        throw new InvalidArgumentException('Tanım adı zorunludur.', 400);
    }

    if (!$super) {
        $isletmeId = (int)$kullanici['isletme_id'];
    } elseif (array_key_exists('isletme_id', $veri)) {
        $isletmeId = ($veri['isletme_id'] === '' || $veri['isletme_id'] === null) ? 0 : (int)$veri['isletme_id'];
        if ($isletmeId > 0) {
            $chk = $pdo->prepare('SELECT id FROM isletmeler WHERE id = ? LIMIT 1');
            $chk->execute([$isletmeId]);
            if (!$chk->fetchColumn()) {
                throw new InvalidArgumentException('Seçilen işletme bulunamadı.', 400);
            }
        } else {
            $isletmeId = 0;
        }
    } else {
        $isletmeId = $mevcut ? (int)$mevcut['isletme_id'] : 0;
    }

    $kod = trim((string)($veri['kod'] ?? ($mevcut['kod'] ?? '')));
    $kod = rtrim(substr($kod !== '' ? slug_kod($kod) : slug_kod($ad), 0, 60), '_');

    $degerJson = $mevcut['deger_json'] ?? null;
    if (array_key_exists('deger_json', $veri) || array_key_exists('deger', $veri)) {
        $ham = array_key_exists('deger', $veri) ? $veri['deger'] : $veri['deger_json'];
        if ($ham === null || $ham === '') {
            $degerJson = null;
        } elseif (is_array($ham)) {
            $degerJson = json_encode($ham, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            $decoded = json_decode((string)$ham, true);
            $degerJson = is_array($decoded)
                ? json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : trim((string)$ham);
        }
    }

    // Dönem şablonu için doğrulama
    if ($tip === 'donem_sablonu' && $degerJson !== null) {
        $d = json_decode((string)$degerJson, true);
        if (!is_array($d) || empty($d['baslangic']) || empty($d['bitis'])
            || !gecerli_tarih_mi((string)$d['baslangic']) || !gecerli_tarih_mi((string)$d['bitis'])) {
            throw new InvalidArgumentException('Dönem şablonunda geçerli başlangıç ve bitiş tarihi (YYYY-AA-GG) gereklidir.', 400);
        }
        if ($d['baslangic'] > $d['bitis']) {
            throw new InvalidArgumentException('Dönem başlangıç tarihi bitiş tarihinden sonra olamaz.', 400);
        }
    }

    $sira = isset($veri['sira']) ? (int)$veri['sira'] : (int)($mevcut['sira'] ?? 0);
    $aktif = isset($veri['aktif']) ? ((int)$veri['aktif'] ? 1 : 0) : (int)($mevcut['aktif'] ?? 1);

    if ($mevcut) {
        $stmt = $pdo->prepare(
            'UPDATE tanimlar
             SET isletme_id = ?, tip = ?, kod = ?, ad = ?, deger_json = ?, sira = ?, aktif = ?
             WHERE id = ?'
        );
        $stmt->execute([$isletmeId, $tip, $kod, $ad, $degerJson, $sira, $aktif, (int)$mevcut['id']]);
        denetim_yaz('tanim_guncelle', 'tanimlar', (int)$mevcut['id'], ['tip' => $tip, 'ad' => $ad], $isletmeId ?: null);
        return (int)$mevcut['id'];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO tanimlar (isletme_id, tip, kod, ad, deger_json, sira, aktif, olusturma_tarihi)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$isletmeId, $tip, $kod, $ad, $degerJson, $sira, $aktif, db_now()]);
    $yeniId = (int)$pdo->lastInsertId();
    denetim_yaz('tanim_ekle', 'tanimlar', $yeniId, ['tip' => $tip, 'ad' => $ad], $isletmeId ?: null);
    return $yeniId;
}

function tanim_sil(int $id): void
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT * FROM tanimlar WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        throw new RuntimeException('Silinecek tanım bulunamadı.', 404);
    }

    $kullanici = aktif_kullanici();
    if ($kullanici !== null && !super_admin_mi($kullanici) && (int)$row['isletme_id'] !== (int)$kullanici['isletme_id']) {
        throw new RuntimeException('Genel veya başka bir işletmeye ait tanımı silemezsiniz.', 403);
    }

    $chkOgr = $pdo->prepare(
        'SELECT COUNT(*) FROM ogrenciler WHERE okul_id = ? OR guzergah_id = ? OR arac_id = ?'
    );
    $chkOgr->execute([$id, $id, $id]);
    $ogrSayi = (int)$chkOgr->fetchColumn();

    $chkTah = $pdo->prepare('SELECT COUNT(*) FROM tahsilatlar WHERE odeme_yontemi_id = ?');
    $chkTah->execute([$id]);
    $tahSayi = (int)$chkTah->fetchColumn();

    if ($ogrSayi > 0 || $tahSayi > 0) {
        throw new RuntimeException('Bu tanım mevcut kayıtlarda kullanıldığı için silinemez. Bunun yerine pasife alabilirsiniz.', 409);
    }

    $pdo->prepare('DELETE FROM tanimlar WHERE id = ?')->execute([$id]);
    denetim_yaz(
        'tanim_sil',
        'tanimlar',
        $id,
        ['tip' => $row['tip'], 'ad' => $row['ad']],
        (int)$row['isletme_id'] ?: null
    );
}

function ayar_getir(string $anahtar, string $varsayilan = '', int $isletmeId = 0): string
{
    $pdo = db();
    if ($isletmeId > 0) {
        $stmt = $pdo->prepare(
            'SELECT deger FROM sistem_ayarlari WHERE anahtar = ? AND isletme_id = ? LIMIT 1'
        );
        $stmt->execute([$anahtar, $isletmeId]);
        $val = $stmt->fetchColumn();
        if ($val !== false && $val !== null && (string)$val !== '') {
            return (string)$val;
        }
    }

    $stmt = $pdo->prepare(
        'SELECT deger FROM sistem_ayarlari WHERE anahtar = ? AND isletme_id = 0 LIMIT 1'
    );
    $stmt->execute([$anahtar]);
    $val = $stmt->fetchColumn();
    if ($val !== false && $val !== null) {
        return (string)$val;
    }

    return $varsayilan;
}

function ayar_kaydet(string $anahtar, string $deger, int $isletmeId = 0, string $aciklama = ''): void
{
    $anahtar = trim($anahtar);
    if ($anahtar === '') {
        throw new InvalidArgumentException('Ayar anahtarı boş olamaz.', 400);
    }

    $kullanici = aktif_kullanici();
    if ($kullanici !== null && !super_admin_mi($kullanici) && $isletmeId !== (int)$kullanici['isletme_id']) {
        throw new RuntimeException('Genel veya başka bir işletmenin ayarlarını değiştiremezsiniz.', 403);
    }

    $pdo = db();
    $chk = $pdo->prepare('SELECT aciklama FROM sistem_ayarlari WHERE anahtar = ? AND isletme_id = ? LIMIT 1');
    $chk->execute([$anahtar, $isletmeId]);
    $mevcut = $chk->fetch();

    if ($mevcut) {
        $yeniAciklama = $aciklama !== '' ? $aciklama : (string)$mevcut['aciklama'];
        $stmt = $pdo->prepare(
            'UPDATE sistem_ayarlari SET deger = ?, aciklama = ?, guncelleme_tarihi = ?
             WHERE anahtar = ? AND isletme_id = ?'
        );
        $stmt->execute([$deger, $yeniAciklama, db_now(), $anahtar, $isletmeId]);
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO sistem_ayarlari (anahtar, isletme_id, deger, aciklama, guncelleme_tarihi)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$anahtar, $isletmeId, $deger, $aciklama, db_now()]);
    }

    denetim_yaz('ayar_kaydet', 'sistem_ayarlari', null, ['anahtar' => $anahtar, 'isletme_id' => $isletmeId], $isletmeId ?: null);
}

function tum_ayarlari_getir(int $isletmeId = 0): array
{
    $pdo = db();
    $sonuc = [];

    $stmt = $pdo->prepare('SELECT anahtar, deger FROM sistem_ayarlari WHERE isletme_id = 0 ORDER BY anahtar ASC');
    $stmt->execute();
    foreach ($stmt->fetchAll() as $row) {
        $sonuc[(string)$row['anahtar']] = (string)($row['deger'] ?? '');
    }

    if ($isletmeId > 0) {
        $stmt2 = $pdo->prepare('SELECT anahtar, deger FROM sistem_ayarlari WHERE isletme_id = ? ORDER BY anahtar ASC');
        $stmt2->execute([$isletmeId]);
        foreach ($stmt2->fetchAll() as $row) {
            if ($row['deger'] !== null && (string)$row['deger'] !== '') {
                $sonuc[(string)$row['anahtar']] = (string)$row['deger'];
            }
        }
    }

    return $sonuc;
}
