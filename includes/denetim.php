<?php
declare(strict_types=1);

/**
 * Denetim günlüğü (audit log) servisi.
 * Hassas alanlar (şifre, token vb.) kayıt öncesi maskelenir.
 */

function denetim_detay_temizle(array $detay): array
{
    $gizli = ['sifre', 'sifre_hash', 'mevcut_sifre', 'yeni_sifre', 'yeni_sifre_tekrar', 'password', 'csrf_token'];
    $sonuc = [];
    foreach ($detay as $k => $v) {
        if (in_array(strtolower((string)$k), $gizli, true)) {
            $sonuc[$k] = '[GİZLİ]';
            continue;
        }
        if (is_array($v)) {
            $sonuc[$k] = denetim_detay_temizle($v);
        } else {
            $sonuc[$k] = $v;
        }
    }
    return $sonuc;
}

function denetim_yaz(
    string $islem,
    string $hedefTablo = '',
    ?int $hedefId = null,
    array $detay = [],
    ?int $isletmeId = null
): void {
    try {
        $kullanici = function_exists('aktif_kullanici') ? aktif_kullanici() : null;

        $kulId = $kullanici ? (int)$kullanici['id'] : null;
        $kulAd = $kullanici ? (string)$kullanici['kullanici_adi'] : '';

        if ($isletmeId === null && $kullanici !== null) {
            if (!empty($kullanici['isletme_id'])) {
                $isletmeId = (int)$kullanici['isletme_id'];
            } elseif (isset($_SESSION['secili_isletme_id']) && (int)$_SESSION['secili_isletme_id'] > 0) {
                $isletmeId = (int)$_SESSION['secili_isletme_id'];
            }
        }

        $temizDetay = denetim_detay_temizle($detay);
        $detayJson = !empty($temizDetay)
            ? json_encode($temizDetay, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)
            : null;

        $stmt = db()->prepare(
            'INSERT INTO denetim_kayitlari
             (isletme_id, kullanici_id, kullanici_adi, islem, hedef_tablo, hedef_id, detay_json, ip_adresi, olusturma_tarihi)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $isletmeId,
            $kulId,
            $kulAd,
            substr(trim($islem), 0, 60),
            substr(trim($hedefTablo), 0, 60),
            $hedefId,
            $detayJson,
            istemci_ip(),
            db_now(),
        ]);
    } catch (Throwable $e) {
        error_log('[denetim_yaz] ' . $e->getMessage());
    }
}

function denetim_listele(array $filtre = []): array
{
    $kosullar = [];
    $params = [];

    $kullanici = function_exists('aktif_kullanici') ? aktif_kullanici() : null;
    if ($kullanici !== null && !super_admin_mi($kullanici)) {
        $kosullar[] = 'd.isletme_id = ?';
        $params[] = (int)$kullanici['isletme_id'];
    } elseif (isset($filtre['isletme_id']) && $filtre['isletme_id'] !== '' && $filtre['isletme_id'] !== null) {
        $kosullar[] = 'd.isletme_id = ?';
        $params[] = (int)$filtre['isletme_id'];
    }

    if (!empty($filtre['islem'])) {
        $kosullar[] = 'd.islem = ?';
        $params[] = trim((string)$filtre['islem']);
    }

    if (!empty($filtre['kullanici_id'])) {
        $kosullar[] = 'd.kullanici_id = ?';
        $params[] = (int)$filtre['kullanici_id'];
    }

    if (!empty($filtre['hedef_tablo'])) {
        $kosullar[] = 'd.hedef_tablo = ?';
        $params[] = trim((string)$filtre['hedef_tablo']);
    }

    if (!empty($filtre['baslangic']) && gecerli_tarih_mi((string)$filtre['baslangic'])) {
        $kosullar[] = 'd.olusturma_tarihi >= ?';
        $params[] = trim((string)$filtre['baslangic']) . ' 00:00:00';
    }

    if (!empty($filtre['bitis']) && gecerli_tarih_mi((string)$filtre['bitis'])) {
        $kosullar[] = 'd.olusturma_tarihi <= ?';
        $params[] = trim((string)$filtre['bitis']) . ' 23:59:59';
    }

    $limit = max(1, min(500, (int)($filtre['limit'] ?? 100)));
    $sayfa = max(1, (int)($filtre['sayfa'] ?? 1));
    $offset = ($sayfa - 1) * $limit;

    $where = $kosullar ? ('WHERE ' . implode(' AND ', $kosullar)) : '';

    $sql = "SELECT d.*, i.ad AS isletme_adi
            FROM denetim_kayitlari d
            LEFT JOIN isletmeler i ON i.id = d.isletme_id
            {$where}
            ORDER BY d.id DESC
            LIMIT {$limit} OFFSET {$offset}";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $satirlar = $stmt->fetchAll();

    $q = trim((string)($filtre['q'] ?? ''));
    $qKucuk = $q !== '' ? tr_kucult($q) : '';
    $sonuc = [];
    foreach ($satirlar as $satir) {
        $detay = [];
        if (!empty($satir['detay_json'])) {
            $decoded = json_decode((string)$satir['detay_json'], true);
            $detay = is_array($decoded) ? $decoded : [];
        }
        $satir['detay'] = $detay;

        if ($qKucuk !== '') {
            $saman = tr_kucult(
                ($satir['kullanici_adi'] ?? '') . ' ' .
                ($satir['islem'] ?? '') . ' ' .
                ($satir['hedef_tablo'] ?? '') . ' ' .
                ($satir['isletme_adi'] ?? '') . ' ' .
                ($satir['detay_json'] ?? '')
            );
            if (!str_contains($saman, $qKucuk)) {
                continue;
            }
        }
        $sonuc[] = $satir;
    }

    return $sonuc;
}
