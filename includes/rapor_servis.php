<?php
declare(strict_types=1);

/**
 * Özet istatistikler, genel alacak raporu ve öğrenci alacak dökümü servisi.
 */

function rapor_isletme_filtresi(?int $istenenIsletmeId = null): ?int
{
    $kullanici = aktif_kullanici();
    if ($kullanici !== null && !super_admin_mi($kullanici)) {
        return (int)($kullanici['isletme_id'] ?? -1);
    }
    if ($istenenIsletmeId !== null && $istenenIsletmeId > 0) {
        return $istenenIsletmeId;
    }
    if ($kullanici !== null) {
        return aktif_isletme_id();
    }
    return null;
}

function ozet_verileri(?int $isletmeId = null, ?string $ay = null): array
{
    $pdo = db();
    $filtreIsletme = rapor_isletme_filtresi($isletmeId);
    $seciliAy = ($ay !== null && gecerli_ay_mi($ay)) ? $ay : date('Y-m');
    $bugun = db_today();
    // Gecikme bugüne göredir; ekranda ileri bir ay seçmek henüz vadesi gelmemiş borcu geciken yapmaz
    $buAy = date('Y-m');

    $ogrWhere = '';
    $ogrParams = [];
    $borcWhere = '';
    $borcParams = [];
    $tahWhere = 'WHERE t.iptal = 0';
    $tahParams = [];

    if ($filtreIsletme !== null) {
        $ogrWhere = 'WHERE isletme_id = ?';
        $ogrParams[] = $filtreIsletme;
        $borcWhere = 'WHERE b.isletme_id = ?';
        $borcParams[] = $filtreIsletme;
        $tahWhere .= ' AND t.isletme_id = ?';
        $tahParams[] = $filtreIsletme;
    }

    // Öğrenci sayıları
    $stmtOgr = $pdo->prepare(
        "SELECT COUNT(*) AS toplam,
                SUM(CASE WHEN aktif = 1 THEN 1 ELSE 0 END) AS aktif,
                SUM(CASE WHEN aktif = 0 THEN 1 ELSE 0 END) AS pasif
         FROM ogrenciler {$ogrWhere}"
    );
    $stmtOgr->execute($ogrParams);
    $ogrSay = $stmtOgr->fetch() ?: ['toplam' => 0, 'aktif' => 0, 'pasif' => 0];

    // Borç satırları (tek sorguda kuruş bazında eksiksiz hesap)
    $stmtBorc = $pdo->prepare(
        "SELECT b.ogrenci_id, b.donem_ay, b.tutar, b.indirim, b.odenen, b.durum
         FROM ogrenci_aylik_borclar b
         {$borcWhere}
         ORDER BY b.donem_ay ASC"
    );
    $stmtBorc->execute($borcParams);

    $toplamTutarK = 0;
    $toplamIndirimK = 0;
    $toplamBeklenenK = 0;
    $toplamOdenenK = 0;
    $toplamKalanK = 0;
    $toplamGecikenK = 0;

    $buAyBeklenenK = 0;
    $buAyIndirimK = 0;
    $buAyOdenenK = 0;
    $buAyKalanK = 0;
    $buAyOgrenciler = [];

    $borcluOgrenciler = [];
    $gecikenOgrenciler = [];
    $aylikMap = [];

    foreach ($stmtBorc->fetchAll() as $b) {
        $durum = (string)$b['durum'];
        $ym = (string)$b['donem_ay'];
        $oid = (int)$b['ogrenci_id'];
        $tutarK = max(0, kurus_yap($b['tutar']));
        $indirimK = max(0, kurus_yap($b['indirim']));
        $odenenK = max(0, kurus_yap($b['odenen']));
        $netK = max(0, $tutarK - $indirimK);
        $kalanK = max(0, $netK - $odenenK);

        if ($durum === 'pasif') {
            if ($odenenK > 0) {
                $toplamOdenenK += $odenenK;
            }
            continue;
        }

        $toplamTutarK += $tutarK;
        $toplamIndirimK += $indirimK;
        $toplamBeklenenK += $netK;
        $toplamOdenenK += $odenenK;
        $toplamKalanK += $kalanK;

        if ($kalanK > 0) {
            $borcluOgrenciler[$oid] = true;
            if ($ym < $buAy) {
                $toplamGecikenK += $kalanK;
                $gecikenOgrenciler[$oid] = true;
            }
        }

        if ($ym === $seciliAy) {
            $buAyBeklenenK += $netK;
            $buAyIndirimK += $indirimK;
            $buAyOdenenK += $odenenK;
            $buAyKalanK += $kalanK;
            $buAyOgrenciler[$oid] = true;
        }

        if (!isset($aylikMap[$ym])) {
            $aylikMap[$ym] = [
                'donem_ay' => $ym,
                'ay_adi' => ay_adi_tr($ym),
                'beklenen_k' => 0,
                'indirim_k' => 0,
                'odenen_k' => 0,
                'kalan_k' => 0,
            ];
        }
        $aylikMap[$ym]['beklenen_k'] += $netK;
        $aylikMap[$ym]['indirim_k'] += $indirimK;
        $aylikMap[$ym]['odenen_k'] += $odenenK;
        $aylikMap[$ym]['kalan_k'] += $kalanK;
    }

    ksort($aylikMap);
    $aylikGrafik = [];
    foreach ($aylikMap as $ym => $a) {
        $oran = $a['beklenen_k'] > 0 ? round(($a['odenen_k'] / $a['beklenen_k']) * 100, 1) : 0.0;
        $aylikGrafik[] = [
            'donem_ay' => $a['donem_ay'],
            'ay_adi' => $a['ay_adi'],
            'beklenen' => kurus_dan_tl($a['beklenen_k']),
            'indirim' => kurus_dan_tl($a['indirim_k']),
            'odenen' => kurus_dan_tl($a['odenen_k']),
            'kalan' => kurus_dan_tl($a['kalan_k']),
            'oran' => $oran,
        ];
    }

    // Kasa tahsilat toplamları (iptal edilmemiş makbuzlar)
    $stmtKasa = $pdo->prepare(
        "SELECT COALESCE(SUM(t.toplam_tutar), 0) AS toplam_kasa,
                COUNT(*) AS makbuz_sayisi
         FROM tahsilatlar t {$tahWhere}"
    );
    $stmtKasa->execute($tahParams);
    $kasaRow = $stmtKasa->fetch() ?: ['toplam_kasa' => 0, 'makbuz_sayisi' => 0];

    // Bugünkü tahsilat
    $stmtBugun = $pdo->prepare(
        "SELECT COALESCE(SUM(t.toplam_tutar), 0) AS toplam, COUNT(*) AS adet
         FROM tahsilatlar t {$tahWhere} AND t.odeme_tarihi = ?"
    );
    $stmtBugun->execute([...$tahParams, $bugun]);
    $bugunRow = $stmtBugun->fetch() ?: ['toplam' => 0, 'adet' => 0];

    // Seçili ayda kesilen tahsilat (nakit akışı)
    $ayBas = $seciliAy . '-01';
    $ayBit = date('Y-m-t', strtotime($ayBas) ?: time());
    $stmtAyKasa = $pdo->prepare(
        "SELECT COALESCE(SUM(t.toplam_tutar), 0) AS toplam, COUNT(*) AS adet
         FROM tahsilatlar t {$tahWhere} AND t.odeme_tarihi >= ? AND t.odeme_tarihi <= ?"
    );
    $stmtAyKasa->execute([...$tahParams, $ayBas, $ayBit]);
    $ayKasaRow = $stmtAyKasa->fetch() ?: ['toplam' => 0, 'adet' => 0];

    // Ödeme yöntemi dağılımı
    $stmtYontem = $pdo->prepare(
        "SELECT COALESCE(NULLIF(t.odeme_yontemi_ad, ''), 'Belirtilmemiş') AS ad,
                COUNT(*) AS adet,
                COALESCE(SUM(t.toplam_tutar), 0) AS toplam
         FROM tahsilatlar t {$tahWhere}
         GROUP BY COALESCE(NULLIF(t.odeme_yontemi_ad, ''), 'Belirtilmemiş')
         ORDER BY toplam DESC"
    );
    $stmtYontem->execute($tahParams);
    $odemeDagilimi = [];
    foreach ($stmtYontem->fetchAll() as $yr) {
        $odemeDagilimi[] = [
            'ad' => (string)$yr['ad'],
            'adet' => (int)$yr['adet'],
            'toplam' => kurus_dan_tl(kurus_yap($yr['toplam'])),
        ];
    }

    // En çok geciken öğrenciler (ilk 10)
    $gecikenListe = ogrenci_listele([
        'isletme_id' => $filtreIsletme,
        'durum' => 'geciken',
    ]);
    usort($gecikenListe, static fn($a, $b) => $b['geciken_borc'] <=> $a['geciken_borc']);
    $enCokGeciken = array_slice($gecikenListe, 0, 10);

    // Süper yönetici tüm işletmeleri görüntülüyorsa işletme bazlı özet dağılımı ekle
    $isletmeDagilimi = [];
    $kullanici = aktif_kullanici();
    if ($filtreIsletme === null && ($kullanici === null || super_admin_mi($kullanici))) {
        $isletmeler = isletme_listele(false);
        foreach ($isletmeler as $isl) {
            $iid = (int)$isl['id'];
            $sOgr = $pdo->prepare('SELECT COUNT(*) FROM ogrenciler WHERE isletme_id = ? AND aktif = 1');
            $sOgr->execute([$iid]);
            $sBorc = $pdo->prepare(
                "SELECT tutar, indirim, odenen, durum, donem_ay
                 FROM ogrenci_aylik_borclar WHERE isletme_id = ? AND durum <> 'pasif'"
            );
            $sBorc->execute([$iid]);
            $ibK = 0;
            $ioK = 0;
            $ikK = 0;
            $igK = 0;
            foreach ($sBorc->fetchAll() as $br) {
                $nK = max(0, kurus_yap($br['tutar']) - kurus_yap($br['indirim']));
                $oK = max(0, kurus_yap($br['odenen']));
                $kK = max(0, $nK - $oK);
                $ibK += $nK;
                $ioK += $oK;
                $ikK += $kK;
                if ((string)$br['donem_ay'] < $buAy) {
                    $igK += $kK;
                }
            }
            $isletmeDagilimi[] = [
                'id' => $iid,
                'ad' => (string)$isl['ad'],
                'aktif' => (int)$isl['aktif'],
                'para_birimi' => (string)($isl['para_birimi'] ?: '₺'),
                'ogrenci_sayisi' => (int)$sOgr->fetchColumn(),
                'toplam_beklenen' => kurus_dan_tl($ibK),
                'toplam_odenen' => kurus_dan_tl($ioK),
                'kalan_borc' => kurus_dan_tl($ikK),
                'geciken_borc' => kurus_dan_tl($igK),
                'tahsilat_orani' => $ibK > 0 ? round(($ioK / $ibK) * 100, 1) : 0.0,
            ];
        }
    }

    $isletme = isletme_bilgisi($filtreIsletme);
    $tahsilatOrani = $toplamBeklenenK > 0 ? round(($toplamOdenenK / $toplamBeklenenK) * 100, 1) : 0.0;
    $buAyOran = $buAyBeklenenK > 0 ? round(($buAyOdenenK / $buAyBeklenenK) * 100, 1) : 0.0;

    return [
        'secili_ay' => $seciliAy,
        'secili_ay_adi' => ay_adi_tr($seciliAy),
        'isletme' => $isletme,
        'para_birimi' => (string)($isletme['para_birimi'] ?: '₺'),
        'toplam_ogrenci_sayisi' => (int)$ogrSay['toplam'],
        'aktif_ogrenci_sayisi' => (int)$ogrSay['aktif'],
        'pasif_ogrenci_sayisi' => (int)$ogrSay['pasif'],
        'borclu_ogrenci_sayisi' => count($borcluOgrenciler),
        'geciken_ogrenci_sayisi' => count($gecikenOgrenciler),
        'toplam_tutar' => kurus_dan_tl($toplamTutarK),
        'toplam_indirim' => kurus_dan_tl($toplamIndirimK),
        'toplam_beklenen' => kurus_dan_tl($toplamBeklenenK),
        'toplam_odenen' => kurus_dan_tl($toplamOdenenK),
        'toplam_tahsilat' => kurus_dan_tl(kurus_yap($kasaRow['toplam_kasa'])),
        'toplam_makbuz_sayisi' => (int)$kasaRow['makbuz_sayisi'],
        'toplam_kalan' => kurus_dan_tl($toplamKalanK),
        'toplam_geciken' => kurus_dan_tl($toplamGecikenK),
        'tahsilat_orani' => $tahsilatOrani,
        'bu_ay' => [
            'ay' => $seciliAy,
            'ay_adi' => ay_adi_tr($seciliAy),
            'beklenen' => kurus_dan_tl($buAyBeklenenK),
            'indirim' => kurus_dan_tl($buAyIndirimK),
            'odenen' => kurus_dan_tl($buAyOdenenK),
            'kalan' => kurus_dan_tl($buAyKalanK),
            'tahsilat_kasa' => kurus_dan_tl(kurus_yap($ayKasaRow['toplam'])),
            'makbuz_sayisi' => (int)$ayKasaRow['adet'],
            'tahsilat_orani' => $buAyOran,
            'ogrenci_sayisi' => count($buAyOgrenciler),
        ],
        'bugun_tahsilat' => kurus_dan_tl(kurus_yap($bugunRow['toplam'])),
        'bugun_makbuz_sayisi' => (int)$bugunRow['adet'],
        'odeme_yontemi_dagilimi' => $odemeDagilimi,
        'aylik_grafik' => $aylikGrafik,
        'en_cok_geciken' => $enCokGeciken,
        'son_tahsilatlar' => son_tahsilatlar(10, $filtreIsletme, false),
        'isletme_dagilimi' => $isletmeDagilimi,
    ];
}

function alacak_raporu(array $filtre = []): array
{
    $pdo = db();
    $istenenIsletme = isset($filtre['isletme_id']) && $filtre['isletme_id'] !== '' ? (int)$filtre['isletme_id'] : null;
    $filtreIsletme = rapor_isletme_filtresi($istenenIsletme);
    $buAy = date('Y-m');
    $ayFiltre = trim((string)($filtre['ay'] ?? ''));
    if ($ayFiltre !== '' && !gecerli_ay_mi($ayFiltre)) {
        $ayFiltre = '';
    }
    $sadeceGeciken = !empty($filtre['sadece_geciken'])
        && !in_array(strtolower((string)$filtre['sadece_geciken']), ['0', 'false', 'hayir'], true);

    $kosullar = [];
    $params = [];
    if ($filtreIsletme !== null) {
        $kosullar[] = 'o.isletme_id = ?';
        $params[] = $filtreIsletme;
    }
    if (!empty($filtre['okul_id'])) {
        $kosullar[] = 'o.okul_id = ?';
        $params[] = (int)$filtre['okul_id'];
    }
    if (!empty($filtre['guzergah_id'])) {
        $kosullar[] = 'o.guzergah_id = ?';
        $params[] = (int)$filtre['guzergah_id'];
    }
    if (!empty($filtre['arac_id'])) {
        $kosullar[] = 'o.arac_id = ?';
        $params[] = (int)$filtre['arac_id'];
    }

    $where = $kosullar ? ('WHERE ' . implode(' AND ', $kosullar)) : '';
    $stmtOgr = $pdo->prepare(
        "SELECT o.id, o.isletme_id, o.ad_soyad, o.telefon, o.veli_ad_soyad, o.veli_telefon,
                o.aylik_ucret, o.aktif,
                i.ad AS isletme_adi, i.para_birimi,
                ok.ad AS okul_adi, gz.ad AS guzergah_adi, ar.ad AS arac_adi
         FROM ogrenciler o
         INNER JOIN isletmeler i ON i.id = o.isletme_id
         LEFT JOIN tanimlar ok ON ok.id = o.okul_id
         LEFT JOIN tanimlar gz ON gz.id = o.guzergah_id
         LEFT JOIN tanimlar ar ON ar.id = o.arac_id
         {$where}
         ORDER BY o.ad_soyad ASC"
    );
    $stmtOgr->execute($params);
    $ogrenciler = $stmtOgr->fetchAll();

    $borcMap = [];
    if (!empty($ogrenciler)) {
        $ids = array_map(static fn($r) => (int)$r['id'], $ogrenciler);
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $bKosul = ["ogrenci_id IN ({$ph})", "durum <> 'pasif'"];
        $bParams = $ids;
        if ($ayFiltre !== '') {
            $bKosul[] = 'donem_ay = ?';
            $bParams[] = $ayFiltre;
        }
        $bSql = 'SELECT ogrenci_id, donem_ay, ay_adi, tutar, indirim, odenen, durum
                 FROM ogrenci_aylik_borclar
                 WHERE ' . implode(' AND ', $bKosul) . '
                 ORDER BY donem_ay ASC';
        $bStmt = $pdo->prepare($bSql);
        $bStmt->execute($bParams);
        foreach ($bStmt->fetchAll() as $b) {
            $borcMap[(int)$b['ogrenci_id']][] = $b;
        }
    }

    $q = trim((string)($filtre['q'] ?? ''));
    $qKucuk = $q !== '' ? tr_kucult($q) : '';

    $satirlar = [];
    $topBorcK = 0;
    $topIndirimK = 0;
    $topOdenenK = 0;
    $topKalanK = 0;
    $topGecikenK = 0;

    foreach ($ogrenciler as $o) {
        $oid = (int)$o['id'];
        $borclar = $borcMap[$oid] ?? [];
        if (empty($borclar)) {
            continue;
        }

        if ($qKucuk !== '') {
            $saman = tr_kucult(
                ($o['ad_soyad'] ?? '') . ' ' .
                ($o['veli_ad_soyad'] ?? '') . ' ' .
                ($o['okul_adi'] ?? '') . ' ' .
                ($o['guzergah_adi'] ?? '') . ' ' .
                ($o['arac_adi'] ?? '') . ' ' .
                ($o['isletme_adi'] ?? '')
            );
            if (!str_contains($saman, $qKucuk)) {
                continue;
            }
        }

        $oBorcK = 0;
        $oIndK = 0;
        $oOdeK = 0;
        $oKalanK = 0;
        $oGecK = 0;
        $bekleyenAylar = [];
        $gecikenAylar = [];

        foreach ($borclar as $b) {
            $tK = max(0, kurus_yap($b['tutar']));
            $iK = max(0, kurus_yap($b['indirim']));
            $odK = max(0, kurus_yap($b['odenen']));
            $nK = max(0, $tK - $iK);
            $kK = max(0, $nK - $odK);
            $ym = (string)$b['donem_ay'];

            $oBorcK += $nK;
            $oIndK += $iK;
            $oOdeK += $odK;
            $oKalanK += $kK;

            if ($kK > 0) {
                $bekleyenAylar[] = (string)$b['ay_adi'];
                if ($ym < $buAy) {
                    $oGecK += $kK;
                    $gecikenAylar[] = (string)$b['ay_adi'];
                }
            }
        }

        if ($oKalanK <= 0) {
            continue;
        }
        if ($sadeceGeciken && $oGecK <= 0) {
            continue;
        }

        $topBorcK += $oBorcK;
        $topIndirimK += $oIndK;
        $topOdenenK += $oOdeK;
        $topKalanK += $oKalanK;
        $topGecikenK += $oGecK;

        $satirlar[] = [
            'ogrenci_id' => $oid,
            'isletme_id' => (int)$o['isletme_id'],
            'isletme_adi' => (string)$o['isletme_adi'],
            'ad_soyad' => (string)$o['ad_soyad'],
            'telefon' => (string)$o['telefon'],
            'veli_ad_soyad' => (string)$o['veli_ad_soyad'],
            'veli_telefon' => (string)$o['veli_telefon'],
            'veli_whatsapp' => whatsapp_telefon((string)$o['veli_telefon']),
            'okul_adi' => (string)($o['okul_adi'] ?? ''),
            'guzergah_adi' => (string)($o['guzergah_adi'] ?? ''),
            'arac_adi' => (string)($o['arac_adi'] ?? ''),
            'aktif' => (int)$o['aktif'],
            'para_birimi' => (string)($o['para_birimi'] ?: '₺'),
            'toplam_borc' => kurus_dan_tl($oBorcK),
            'toplam_indirim' => kurus_dan_tl($oIndK),
            'toplam_odenen' => kurus_dan_tl($oOdeK),
            'kalan_borc' => kurus_dan_tl($oKalanK),
            'geciken_borc' => kurus_dan_tl($oGecK),
            'bekleyen_ay_sayisi' => count($bekleyenAylar),
            'geciken_ay_sayisi' => count($gecikenAylar),
            'bekleyen_aylar' => $bekleyenAylar,
            'geciken_aylar' => $gecikenAylar,
        ];
    }

    usort($satirlar, static function (array $a, array $b): int {
        if ($b['geciken_borc'] !== $a['geciken_borc']) {
            return $b['geciken_borc'] <=> $a['geciken_borc'];
        }
        if ($b['kalan_borc'] !== $a['kalan_borc']) {
            return $b['kalan_borc'] <=> $a['kalan_borc'];
        }
        return strcmp($a['ad_soyad'], $b['ad_soyad']);
    });

    $isletme = isletme_bilgisi($filtreIsletme);

    return [
        'olusturma_tarihi' => db_now(),
        'olusturma_tarihi_tr' => tarih_saat_format(db_now()),
        'isletme' => $isletme,
        'para_birimi' => (string)($isletme['para_birimi'] ?: '₺'),
        'filtre' => [
            'q' => $q,
            'ay' => $ayFiltre,
            'ay_adi' => $ayFiltre !== '' ? ay_adi_tr($ayFiltre) : 'Tüm Dönem',
            'sadece_geciken' => $sadeceGeciken ? 1 : 0,
            'okul_id' => !empty($filtre['okul_id']) ? (int)$filtre['okul_id'] : null,
            'guzergah_id' => !empty($filtre['guzergah_id']) ? (int)$filtre['guzergah_id'] : null,
            'arac_id' => !empty($filtre['arac_id']) ? (int)$filtre['arac_id'] : null,
            'isletme_id' => $filtreIsletme,
        ],
        'toplamlar' => [
            'ogrenci_sayisi' => count($satirlar),
            'toplam_borc' => kurus_dan_tl($topBorcK),
            'toplam_indirim' => kurus_dan_tl($topIndirimK),
            'toplam_odenen' => kurus_dan_tl($topOdenenK),
            'kalan_borc' => kurus_dan_tl($topKalanK),
            'geciken_borc' => kurus_dan_tl($topGecikenK),
        ],
        'satirlar' => $satirlar,
    ];
}

/** Öğrencinin borç hatırlatma ve alacak raporu mesajlarını işletmenin şablonlarıyla hazırlar. */
function ogrenci_whatsapp_mesajlari(array $ogrenci, array $isletme): array
{
    $isletmeId = (int)$ogrenci['isletme_id'];
    $paraBirimi = (string)($isletme['para_birimi'] ?: '₺');
    $acikAylar = array_filter($ogrenci['borclar'], static fn(array $b): bool => $b['durum'] !== 'pasif' && $b['kalan_tutar'] > 0);
    $gecerliOdemeler = array_filter($ogrenci['tahsilatlar'], static fn(array $t): bool => (int)$t['iptal'] === 0);
    usort($gecerliOdemeler, static fn(array $a, array $b): int => [$b['odeme_tarihi'], $b['id']] <=> [$a['odeme_tarihi'], $a['id']]);
    $sonOdeme = $gecerliOdemeler[0] ?? null;

    $raporSablon = ayar_getir(
        'whatsapp_rapor_sablon',
        "Sayın {veli_ad}, {ogrenci_ad} isimli öğrencimizin güncel servis ödeme ve alacak dökümü ektedir.\nToplam Borç: {toplam_borc}\nÖdenen: {toplam_odenen}\nKalan Borç: {kalan_borc}\n{isletme_ad}",
        $isletmeId
    );
    $hatirlatmaSablon = ayar_getir(
        'whatsapp_hatirlatma_sablon',
        "Sayın {veli_ad}, {ogrenci_ad} isimli öğrencimizin {isletme_ad} servis ücretine ait güncel kalan borcu {kalan_borc} tutarındadır. Ödeme bilgilerinizi rica eder, iyi günler dileriz.",
        $isletmeId
    );

    $degiskenler = [
        'veli_ad' => (string)($ogrenci['veli_ad_soyad'] ?: 'Veli'),
        'ogrenci_ad' => (string)$ogrenci['ad_soyad'],
        'toplam_borc' => para_format((float)$ogrenci['toplam_borc'], $paraBirimi),
        'toplam_odenen' => para_format((float)$ogrenci['toplam_odenen'], $paraBirimi),
        'kalan_borc' => para_format((float)$ogrenci['kalan_borc'], $paraBirimi),
        'geciken_borc' => para_format((float)$ogrenci['geciken_borc'], $paraBirimi),
        'isletme_ad' => (string)$isletme['ad'],
        'iban' => (string)$isletme['iban'],
        // Bu mesajlarda "tutar" ve "aylar" ödenmesi beklenen borcu, makbuz alanları son ödemeyi anlatır
        'tutar' => para_format((float)$ogrenci['kalan_borc'], $paraBirimi),
        'aylar' => implode(', ', array_column($acikAylar, 'ay_adi')),
        'makbuz_no' => (string)($sonOdeme['makbuz_no'] ?? ''),
        'odeme_tarihi' => $sonOdeme ? tarih_format((string)$sonOdeme['odeme_tarihi']) : '',
        'odeme_yontemi' => (string)($sonOdeme['odeme_yontemi_ad'] ?? ''),
    ];

    return [
        'rapor' => whatsapp_mesaji($raporSablon, $degiskenler),
        'hatirlatma' => whatsapp_mesaji($hatirlatmaSablon, $degiskenler),
    ];
}

function ogrenci_alacak_raporu(int $ogrenciId): ?array
{
    $ogrenci = ogrenci_getir($ogrenciId);
    if (!$ogrenci) {
        return null;
    }

    $isletmeId = (int)$ogrenci['isletme_id'];
    $isletme = isletme_bilgisi($isletmeId);
    $paraBirimi = (string)($isletme['para_birimi'] ?: '₺');

    $mesajlar = ogrenci_whatsapp_mesajlari($ogrenci, $isletme);

    return [
        'olusturma_tarihi' => db_now(),
        'olusturma_tarihi_tr' => tarih_saat_format(db_now()),
        'isletme' => $isletme,
        'para_birimi' => $paraBirimi,
        'ogrenci' => [
            'id' => (int)$ogrenci['id'],
            'ad_soyad' => (string)$ogrenci['ad_soyad'],
            'telefon' => (string)$ogrenci['telefon'],
            'veli_ad_soyad' => (string)$ogrenci['veli_ad_soyad'],
            'veli_telefon' => (string)$ogrenci['veli_telefon'],
            'veli_whatsapp' => (string)$ogrenci['veli_whatsapp'],
            'okul_adi' => (string)$ogrenci['okul_adi'],
            'guzergah_adi' => (string)$ogrenci['guzergah_adi'],
            'arac_adi' => (string)$ogrenci['arac_adi'],
            'aylik_ucret' => (float)$ogrenci['aylik_ucret'],
            'donem_baslangic' => (string)$ogrenci['donem_baslangic'],
            'donem_bitis' => (string)$ogrenci['donem_bitis'],
            'aktif' => (int)$ogrenci['aktif'],
        ],
        'ozet' => [
            'toplam_tutar' => (float)$ogrenci['toplam_tutar'],
            'toplam_indirim' => (float)$ogrenci['toplam_indirim'],
            'toplam_borc' => (float)$ogrenci['toplam_borc'],
            'toplam_odenen' => (float)$ogrenci['toplam_odenen'],
            'kalan_borc' => (float)$ogrenci['kalan_borc'],
            'geciken_borc' => (float)$ogrenci['geciken_borc'],
            'odenen_ay_sayisi' => (int)$ogrenci['odenen_ay_sayisi'],
            'kismi_ay_sayisi' => (int)$ogrenci['kismi_ay_sayisi'],
            'bekleyen_ay_sayisi' => (int)$ogrenci['bekleyen_ay_sayisi'],
            'geciken_ay_sayisi' => (int)$ogrenci['geciken_ay_sayisi'],
            'toplam_ay_sayisi' => (int)$ogrenci['toplam_ay_sayisi'],
        ],
        'aylik_dokum' => $ogrenci['borclar'],
        'tahsilatlar' => $ogrenci['tahsilatlar'],
        'whatsapp_mesaj' => $mesajlar['rapor'],
        'hatirlatma_mesaj' => $mesajlar['hatirlatma'],
    ];
}
