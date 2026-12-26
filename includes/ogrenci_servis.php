<?php
declare(strict_types=1);

/**
 * Öğrenci kayıt, listeleme, detay, silme ve aylık borç senkronizasyon servisi.
 * Tüm işlemler aktif kullanıcının işletme (tenant) sınırına göre izole edilir.
 */

function borc_durum_hesapla(int $tutarKurus, int $indirimKurus, int $odenenKurus, string $mevcutDurum = 'bekliyor'): string
{
    if ($mevcutDurum === 'pasif' && $odenenKurus <= 0) {
        return 'pasif';
    }

    $netKurus = max(0, $tutarKurus - $indirimKurus);
    if ($odenenKurus > 0 && $odenenKurus >= $netKurus) {
        return 'odendi';
    }
    if ($netKurus === 0 && $mevcutDurum !== 'pasif') {
        return 'odendi';
    }
    if ($odenenKurus > 0) {
        return 'kismi';
    }
    return 'bekliyor';
}

function ogrenci_tanim_dogrula(?int $tanimId, string $tip, int $isletmeId): ?int
{
    if ($tanimId === null || $tanimId <= 0) {
        return null;
    }

    $stmt = db()->prepare('SELECT id, tip, isletme_id FROM tanimlar WHERE id = ? LIMIT 1');
    $stmt->execute([$tanimId]);
    $row = $stmt->fetch();
    if (!$row || $row['tip'] !== $tip) {
        $tipAdi = tanim_tipleri()[$tip] ?? $tip;
        throw new InvalidArgumentException("Geçersiz {$tipAdi} seçimi.", 400);
    }

    $tanimIsletme = (int)$row['isletme_id'];
    if ($tanimIsletme !== 0 && $tanimIsletme !== $isletmeId) {
        throw new InvalidArgumentException('Seçilen tanım bu işletmeye ait değil.', 403);
    }

    return (int)$row['id'];
}

/**
 * Öğrencinin aylık borç satırlarını dönemi, ücreti ve aktifliği ile eşitler.
 * - Ödemesi olan aylar hiç değişmez.
 * - $ucretDegisimi ['eski' => TL, 'ay' => 'YYYY-MM']: yeni ücret yalnızca bu aydan itibaren,
 *   tutarı elle girilmemiş (ozel_tutar = 0) aylara uygulanır.
 * - $pasifeAlindi: bu aydan sonraki ödemesiz aylar kapatılır; bu aya kadar olan borç kalır.
 * - Sistemin kapattığı aylar (oto_pasif = 1) öğrenci aktifken yeniden açılır; elle kapatılanlar açılmaz.
 */
function ogrenci_aylik_borclari_senkronize_et(int $ogrenciId, ?array $ucretDegisimi = null, bool $pasifeAlindi = false): array
{
    $pdo = db();
    $stmt = $pdo->prepare(
        'SELECT id, isletme_id, aylik_ucret, donem_baslangic, donem_bitis, aktif
         FROM ogrenciler WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$ogrenciId]);
    $ogrenci = $stmt->fetch();
    if (!$ogrenci) {
        throw new RuntimeException('Öğrenci bulunamadı.', 404);
    }

    $isletmeId = (int)$ogrenci['isletme_id'];
    $ucretKurus = max(0, kurus_yap($ogrenci['aylik_ucret']));
    $ucretTl = kurus_dan_tl($ucretKurus);
    $yeniAylar = ay_araligi_uret((string)$ogrenci['donem_baslangic'], (string)$ogrenci['donem_bitis']);
    if (empty($yeniAylar)) {
        throw new InvalidArgumentException('Geçerli bir dönem başlangıç ve bitiş tarihi aralığı belirtilmelidir.', 400);
    }

    // Aynı anda alınan bir ödemenin üzerine yazmamak için borç satırlarını kilitle
    $forUpdate = db_is_sqlite() ? '' : ' FOR UPDATE';
    $mevcutStmt = $pdo->prepare("SELECT * FROM ogrenci_aylik_borclar WHERE ogrenci_id = ? ORDER BY id{$forUpdate}");
    $mevcutStmt->execute([$ogrenciId]);
    $mevcutlar = [];
    foreach ($mevcutStmt->fetchAll() as $satir) {
        $mevcutlar[(string)$satir['donem_ay']] = $satir;
    }

    $simdi = db_now();
    $rapor = [
        'eklenen' => 0,
        'guncellenen' => 0,
        'silinen' => 0,
        'pasife_alinan' => 0,
        'korunan' => 0,
        'kapatilan_aylar' => [],
        'acilan_aylar' => [],
    ];
    $aktif = (int)$ogrenci['aktif'] === 1;
    $buAy = date('Y-m');

    $insertStmt = $pdo->prepare(
        'INSERT INTO ogrenci_aylik_borclar
         (isletme_id, ogrenci_id, donem_ay, ay_adi, tutar, indirim, odenen, durum, oto_pasif, aciklama, olusturma_tarihi, guncelleme_tarihi)
         VALUES (?, ?, ?, ?, ?, 0, 0, ?, ?, \'\', ?, ?)'
    );
    $updateStmt = $pdo->prepare(
        'UPDATE ogrenci_aylik_borclar
         SET tutar = ?, indirim = ?, durum = ?, oto_pasif = ?, ay_adi = ?, guncelleme_tarihi = ?
         WHERE id = ?'
    );
    $pasifStmt = $pdo->prepare(
        'UPDATE ogrenci_aylik_borclar SET durum = \'pasif\', oto_pasif = 1, guncelleme_tarihi = ? WHERE id = ?'
    );
    $kalemSayiStmt = $pdo->prepare('SELECT COUNT(*) FROM tahsilat_kalemleri WHERE borc_id = ?');
    $deleteStmt = $pdo->prepare('DELETE FROM ogrenci_aylik_borclar WHERE id = ?');

    foreach ($yeniAylar as $ym) {
        $ayAdi = ay_adi_tr($ym);
        if (!isset($mevcutlar[$ym])) {
            $ayTl = $ucretDegisimi !== null && $ym < $ucretDegisimi['ay'] ? (float)$ucretDegisimi['eski'] : $ucretTl;
            $durum = $aktif ? (kurus_yap($ayTl) === 0 ? 'odendi' : 'bekliyor') : 'pasif';
            $insertStmt->execute([$isletmeId, $ogrenciId, $ym, $ayAdi, $ayTl, $durum, $aktif ? 0 : 1, $simdi, $simdi]);
            $rapor['eklenen']++;
            continue;
        }

        $m = $mevcutlar[$ym];
        $odenenKurus = max(0, kurus_yap($m['odenen']));
        $tutarKurus = max(0, kurus_yap($m['tutar']));
        $indirimKurus = max(0, kurus_yap($m['indirim']));
        $eskiDurum = (string)$m['durum'];

        if ($odenenKurus > 0) {
            // Ödemesi olan aylar kesinlikle korunur
            $rapor['korunan']++;
            continue;
        }

        $yeniTutarKurus = $tutarKurus;
        $yeniIndirimKurus = $indirimKurus;
        $degisti = false;

        $eskiOto = (int)$m['oto_pasif'];
        $yeniOto = $eskiOto;
        $hedefDurum = $eskiDurum;
        if ($aktif && $eskiOto === 1) {
            $yeniOto = 0;
            if ($eskiDurum === 'pasif') {
                $hedefDurum = 'bekliyor';
                $rapor['acilan_aylar'][] = $ym;
            }
        } elseif ($pasifeAlindi && $eskiDurum === 'bekliyor' && $ym > $buAy) {
            $hedefDurum = 'pasif';
            $yeniOto = 1;
            $rapor['kapatilan_aylar'][] = $ym;
        }

        if ($ucretDegisimi !== null
            && $ym >= $ucretDegisimi['ay']
            && (int)$m['ozel_tutar'] !== 1
            && ($eskiDurum !== 'pasif' || $eskiOto === 1)
            && $tutarKurus !== $ucretKurus
        ) {
            $yeniTutarKurus = $ucretKurus;
            if ($yeniIndirimKurus > $yeniTutarKurus) {
                $yeniIndirimKurus = $yeniTutarKurus;
            }
            $degisti = true;
        }

        $yeniDurum = borc_durum_hesapla($yeniTutarKurus, $yeniIndirimKurus, $odenenKurus, $hedefDurum);
        if ($degisti || $yeniOto !== $eskiOto || $yeniDurum !== $eskiDurum || (string)$m['ay_adi'] !== $ayAdi) {
            $updateStmt->execute([
                kurus_dan_tl($yeniTutarKurus),
                kurus_dan_tl($yeniIndirimKurus),
                $yeniDurum,
                $yeniOto,
                $ayAdi,
                $simdi,
                (int)$m['id'],
            ]);
            $rapor['guncellenen']++;
        }
    }

    // Dönem dışına çıkan mevcut aylar
    foreach ($mevcutlar as $ym => $m) {
        if (in_array($ym, $yeniAylar, true)) {
            continue;
        }

        $odenenKurus = max(0, kurus_yap($m['odenen']));
        if ($odenenKurus > 0) {
            // Ödemesi olan dönem dışı ay korunur
            $rapor['korunan']++;
            continue;
        }

        $kalemSayiStmt->execute([(int)$m['id']]);
        $kalemVar = (int)$kalemSayiStmt->fetchColumn() > 0;
        if ($kalemVar) {
            // İptal edilmiş tahsilat geçmişine bağlıysa pasife al
            if ((string)$m['durum'] !== 'pasif') {
                $pasifStmt->execute([$simdi, (int)$m['id']]);
                $rapor['pasife_alinan']++;
            } else {
                $rapor['korunan']++;
            }
        } else {
            $deleteStmt->execute([(int)$m['id']]);
            $rapor['silinen']++;
        }
    }

    return $rapor;
}

function ogrenci_borc_ozetleri_getir(array $ogrenciIds, ?string $referansAy = null): array
{
    if (empty($ogrenciIds)) {
        return [];
    }

    $buAy = ($referansAy !== null && gecerli_ay_mi($referansAy)) ? $referansAy : date('Y-m');
    $placeholders = implode(',', array_fill(0, count($ogrenciIds), '?'));
    $stmt = db()->prepare(
        "SELECT ogrenci_id, donem_ay, tutar, indirim, odenen, durum
         FROM ogrenci_aylik_borclar
         WHERE ogrenci_id IN ({$placeholders})
         ORDER BY donem_ay ASC"
    );
    $stmt->execute(array_values($ogrenciIds));

    $ozetler = [];
    foreach ($ogrenciIds as $oid) {
        $ozetler[$oid] = [
            'toplam_tutar_k' => 0,
            'toplam_indirim_k' => 0,
            'toplam_borc_k' => 0,
            'toplam_odenen_k' => 0,
            'kalan_borc_k' => 0,
            'geciken_borc_k' => 0,
            'bu_ay_kalan_k' => 0,
            'odenen_ay_sayisi' => 0,
            'kismi_ay_sayisi' => 0,
            'bekleyen_ay_sayisi' => 0,
            'geciken_ay_sayisi' => 0,
            'toplam_ay_sayisi' => 0,
            'geciken_aylar' => [],
            'bekleyen_aylar' => [],
        ];
    }

    foreach ($stmt->fetchAll() as $b) {
        $oid = (int)$b['ogrenci_id'];
        $durum = (string)$b['durum'];
        $tutarK = max(0, kurus_yap($b['tutar']));
        $indirimK = max(0, kurus_yap($b['indirim']));
        $odenenK = max(0, kurus_yap($b['odenen']));
        $netK = max(0, $tutarK - $indirimK);
        $kalanK = max(0, $netK - $odenenK);
        $ym = (string)$b['donem_ay'];

        if ($durum === 'pasif') {
            if ($odenenK > 0) {
                $ozetler[$oid]['toplam_odenen_k'] += $odenenK;
            }
            continue;
        }

        $ozetler[$oid]['toplam_ay_sayisi']++;
        $ozetler[$oid]['toplam_tutar_k'] += $tutarK;
        $ozetler[$oid]['toplam_indirim_k'] += $indirimK;
        $ozetler[$oid]['toplam_borc_k'] += $netK;
        $ozetler[$oid]['toplam_odenen_k'] += $odenenK;
        $ozetler[$oid]['kalan_borc_k'] += $kalanK;

        if ($ym === $buAy) {
            $ozetler[$oid]['bu_ay_kalan_k'] += $kalanK;
        }

        if ($kalanK === 0) {
            $ozetler[$oid]['odenen_ay_sayisi']++;
        } else {
            if ($odenenK > 0) {
                $ozetler[$oid]['kismi_ay_sayisi']++;
            } else {
                $ozetler[$oid]['bekleyen_ay_sayisi']++;
            }
            $ozetler[$oid]['bekleyen_aylar'][] = ay_adi_tr($ym);
            if ($ym < $buAy) {
                $ozetler[$oid]['geciken_borc_k'] += $kalanK;
                $ozetler[$oid]['geciken_ay_sayisi']++;
                $ozetler[$oid]['geciken_aylar'][] = ay_adi_tr($ym);
            }
        }
    }

    return $ozetler;
}

function ogrenci_listele(array $filtre = []): array
{
    $kullanici = aktif_kullanici();
    $kosullar = [];
    $params = [];

    if ($kullanici !== null && !super_admin_mi($kullanici)) {
        $kosullar[] = 'o.isletme_id = ?';
        $params[] = (int)($kullanici['isletme_id'] ?? -1);
    } elseif (isset($filtre['isletme_id']) && $filtre['isletme_id'] !== '' && $filtre['isletme_id'] !== null) {
        $kosullar[] = 'o.isletme_id = ?';
        $params[] = (int)$filtre['isletme_id'];
    } elseif ($kullanici !== null) {
        $secili = aktif_isletme_id();
        if ($secili !== null && $secili > 0) {
            $kosullar[] = 'o.isletme_id = ?';
            $params[] = $secili;
        }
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

    $durumFiltre = trim((string)($filtre['durum'] ?? ''));
    if (isset($filtre['aktif']) && $filtre['aktif'] !== '' && $filtre['aktif'] !== null) {
        $kosullar[] = 'o.aktif = ?';
        $params[] = (int)$filtre['aktif'] ? 1 : 0;
    } elseif ($durumFiltre === 'aktif') {
        $kosullar[] = 'o.aktif = 1';
    } elseif ($durumFiltre === 'pasif') {
        $kosullar[] = 'o.aktif = 0';
    }

    $where = $kosullar ? ('WHERE ' . implode(' AND ', $kosullar)) : '';

    $sql = "SELECT o.*,
                   i.ad AS isletme_adi,
                   i.para_birimi,
                   ok.ad AS okul_adi,
                   gz.ad AS guzergah_adi,
                   ar.ad AS arac_adi
            FROM ogrenciler o
            INNER JOIN isletmeler i ON i.id = o.isletme_id
            LEFT JOIN tanimlar ok ON ok.id = o.okul_id
            LEFT JOIN tanimlar gz ON gz.id = o.guzergah_id
            LEFT JOIN tanimlar ar ON ar.id = o.arac_id
            {$where}
            ORDER BY o.aktif DESC, o.ad_soyad ASC, o.id DESC";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $satirlar = $stmt->fetchAll();

    if (empty($satirlar)) {
        return [];
    }

    $ids = array_map(static fn($r) => (int)$r['id'], $satirlar);
    $ozetler = ogrenci_borc_ozetleri_getir($ids);

    $q = trim((string)($filtre['q'] ?? ''));
    $qKucuk = $q !== '' ? tr_kucult($q) : '';
    $qRakam = telefon_temizle($q);

    $sonuc = [];
    foreach ($satirlar as $satir) {
        $id = (int)$satir['id'];
        $oz = $ozetler[$id];

        $satir['id'] = $id;
        $satir['isletme_id'] = (int)$satir['isletme_id'];
        $satir['olusturan_kullanici_id'] = $satir['olusturan_kullanici_id'] !== null ? (int)$satir['olusturan_kullanici_id'] : null;
        $satir['okul_id'] = $satir['okul_id'] !== null ? (int)$satir['okul_id'] : null;
        $satir['guzergah_id'] = $satir['guzergah_id'] !== null ? (int)$satir['guzergah_id'] : null;
        $satir['arac_id'] = $satir['arac_id'] !== null ? (int)$satir['arac_id'] : null;
        $satir['aktif'] = (int)$satir['aktif'];
        $satir['aylik_ucret'] = kurus_dan_tl(kurus_yap($satir['aylik_ucret']));
        $satir['okul_adi'] = (string)($satir['okul_adi'] ?? '');
        $satir['guzergah_adi'] = (string)($satir['guzergah_adi'] ?? '');
        $satir['arac_adi'] = (string)($satir['arac_adi'] ?? '');
        $satir['para_birimi'] = (string)($satir['para_birimi'] ?? '₺');
        $satir['veli_whatsapp'] = whatsapp_telefon((string)($satir['veli_telefon'] ?? ''));

        $satir['toplam_tutar'] = kurus_dan_tl($oz['toplam_tutar_k']);
        $satir['toplam_indirim'] = kurus_dan_tl($oz['toplam_indirim_k']);
        $satir['toplam_borc'] = kurus_dan_tl($oz['toplam_borc_k']);
        $satir['toplam_odenen'] = kurus_dan_tl($oz['toplam_odenen_k']);
        $satir['kalan_borc'] = kurus_dan_tl($oz['kalan_borc_k']);
        $satir['geciken_borc'] = kurus_dan_tl($oz['geciken_borc_k']);
        $satir['bu_ay_kalan'] = kurus_dan_tl($oz['bu_ay_kalan_k']);
        $satir['odenen_ay_sayisi'] = $oz['odenen_ay_sayisi'];
        $satir['kismi_ay_sayisi'] = $oz['kismi_ay_sayisi'];
        $satir['bekleyen_ay_sayisi'] = $oz['bekleyen_ay_sayisi'];
        $satir['geciken_ay_sayisi'] = $oz['geciken_ay_sayisi'];
        $satir['toplam_ay_sayisi'] = $oz['toplam_ay_sayisi'];
        $satir['geciken_aylar'] = $oz['geciken_aylar'];
        $satir['bekleyen_aylar'] = $oz['bekleyen_aylar'];

        if ($satir['aktif'] !== 1) {
            $satir['odeme_durumu'] = 'pasif';
        } elseif ($oz['geciken_borc_k'] > 0) {
            $satir['odeme_durumu'] = 'geciken';
        } elseif ($oz['kalan_borc_k'] > 0) {
            $satir['odeme_durumu'] = 'bekliyor';
        } else {
            $satir['odeme_durumu'] = 'odendi';
        }

        // Türkçe duyarlı arama
        if ($qKucuk !== '') {
            $saman = tr_kucult(
                ($satir['ad_soyad'] ?? '') . ' ' .
                ($satir['veli_ad_soyad'] ?? '') . ' ' .
                ($satir['okul_adi'] ?? '') . ' ' .
                ($satir['guzergah_adi'] ?? '') . ' ' .
                ($satir['arac_adi'] ?? '') . ' ' .
                ($satir['isletme_adi'] ?? '') . ' ' .
                ($satir['adres'] ?? '')
            );
            $telSaman = telefon_temizle((string)$satir['telefon']) . ' ' . telefon_temizle((string)$satir['veli_telefon']);
            $eslesme = str_contains($saman, $qKucuk)
                || ($qRakam !== '' && strlen($qRakam) >= 3 && str_contains($telSaman, $qRakam));
            if (!$eslesme) {
                continue;
            }
        }

        // Borç/ödeme durum filtreleri
        if ($durumFiltre === 'borclu' && $oz['kalan_borc_k'] <= 0) {
            continue;
        }
        if ($durumFiltre === 'geciken' && $oz['geciken_borc_k'] <= 0) {
            continue;
        }
        if ($durumFiltre === 'odendi' && ($oz['kalan_borc_k'] > 0 || $oz['toplam_ay_sayisi'] === 0)) {
            continue;
        }

        $sonuc[] = $satir;
    }

    return $sonuc;
}

function ogrenci_getir(int $id): ?array
{
    $pdo = db();
    $stmt = $pdo->prepare(
        'SELECT o.*,
                i.ad AS isletme_adi,
                i.yetkili_ad AS isletme_yetkili_ad,
                i.telefon AS isletme_telefon,
                i.iban AS isletme_iban,
                i.banka_adi AS isletme_banka_adi,
                i.dekont_baslik AS isletme_dekont_baslik,
                i.dekont_alt_not AS isletme_dekont_alt_not,
                i.para_birimi,
                ok.ad AS okul_adi,
                gz.ad AS guzergah_adi,
                ar.ad AS arac_adi
         FROM ogrenciler o
         INNER JOIN isletmeler i ON i.id = o.isletme_id
         LEFT JOIN tanimlar ok ON ok.id = o.okul_id
         LEFT JOIN tanimlar gz ON gz.id = o.guzergah_id
         LEFT JOIN tanimlar ar ON ar.id = o.arac_id
         WHERE o.id = ?
         LIMIT 1'
    );
    $stmt->execute([$id]);
    $ogrenci = $stmt->fetch();
    if (!$ogrenci) {
        return null;
    }

    $kullanici = aktif_kullanici();
    if ($kullanici !== null && !super_admin_mi($kullanici) && (int)$ogrenci['isletme_id'] !== (int)$kullanici['isletme_id']) {
        return null;
    }

    $buAy = date('Y-m');
    $borcStmt = $pdo->prepare(
        'SELECT * FROM ogrenci_aylik_borclar WHERE ogrenci_id = ? ORDER BY donem_ay ASC, id ASC'
    );
    $borcStmt->execute([$id]);
    $borclar = [];

    $toplamTutarK = 0;
    $toplamIndirimK = 0;
    $toplamBorcK = 0;
    $toplamOdenenK = 0;
    $kalanBorcK = 0;
    $gecikenBorcK = 0;
    $odenenAy = 0;
    $kismiAy = 0;
    $bekleyenAy = 0;
    $gecikenAy = 0;
    $toplamAy = 0;

    foreach ($borcStmt->fetchAll() as $b) {
        $tutarK = max(0, kurus_yap($b['tutar']));
        $indirimK = max(0, kurus_yap($b['indirim']));
        $odenenK = max(0, kurus_yap($b['odenen']));
        $netK = max(0, $tutarK - $indirimK);
        $kalanK = max(0, $netK - $odenenK);
        $durum = (string)$b['durum'];
        $geciktiMi = ($durum !== 'pasif' && $kalanK > 0 && (string)$b['donem_ay'] < $buAy);

        $b['id'] = (int)$b['id'];
        $b['isletme_id'] = (int)$b['isletme_id'];
        $b['ogrenci_id'] = (int)$b['ogrenci_id'];
        $b['tutar'] = kurus_dan_tl($tutarK);
        $b['indirim'] = kurus_dan_tl($indirimK);
        $b['net_tutar'] = kurus_dan_tl($netK);
        $b['odenen'] = kurus_dan_tl($odenenK);
        $b['kalan_tutar'] = kurus_dan_tl($kalanK);
        $b['gecikti_mi'] = $geciktiMi ? 1 : 0;
        $borclar[] = $b;

        if ($durum === 'pasif') {
            if ($odenenK > 0) {
                $toplamOdenenK += $odenenK;
            }
            continue;
        }

        $toplamAy++;
        $toplamTutarK += $tutarK;
        $toplamIndirimK += $indirimK;
        $toplamBorcK += $netK;
        $toplamOdenenK += $odenenK;
        $kalanBorcK += $kalanK;

        if ($kalanK === 0) {
            $odenenAy++;
        } else {
            if ($odenenK > 0) {
                $kismiAy++;
            } else {
                $bekleyenAy++;
            }
            if ($geciktiMi) {
                $gecikenBorcK += $kalanK;
                $gecikenAy++;
            }
        }
    }

    // Tahsilat geçmişi + kalemler
    $tahStmt = $pdo->prepare(
        'SELECT t.*,
                ku.ad_soyad AS olusturan_ad,
                ki.ad_soyad AS iptal_eden_ad
         FROM tahsilatlar t
         LEFT JOIN kullanicilar ku ON ku.id = t.olusturan_kullanici_id
         LEFT JOIN kullanicilar ki ON ki.id = t.iptal_eden_id
         WHERE t.ogrenci_id = ?
         ORDER BY t.odeme_tarihi DESC, t.id DESC'
    );
    $tahStmt->execute([$id]);
    $tahsilatlar = $tahStmt->fetchAll();

    if (!empty($tahsilatlar)) {
        $tahIds = array_map(static fn($t) => (int)$t['id'], $tahsilatlar);
        $ph = implode(',', array_fill(0, count($tahIds), '?'));
        $kalStmt = $pdo->prepare(
            "SELECT tk.id, tk.tahsilat_id, tk.borc_id, tk.tutar, b.donem_ay, b.ay_adi
             FROM tahsilat_kalemleri tk
             INNER JOIN ogrenci_aylik_borclar b ON b.id = tk.borc_id
             WHERE tk.tahsilat_id IN ({$ph})
             ORDER BY b.donem_ay ASC"
        );
        $kalStmt->execute($tahIds);
        $kalemHaritasi = [];
        foreach ($kalStmt->fetchAll() as $k) {
            $tid = (int)$k['tahsilat_id'];
            $kalemHaritasi[$tid][] = [
                'id' => (int)$k['id'],
                'borc_id' => (int)$k['borc_id'],
                'donem_ay' => (string)$k['donem_ay'],
                'ay_adi' => (string)$k['ay_adi'],
                'tutar' => kurus_dan_tl(kurus_yap($k['tutar'])),
            ];
        }

        foreach ($tahsilatlar as &$t) {
            $tid = (int)$t['id'];
            $t['id'] = $tid;
            $t['isletme_id'] = (int)$t['isletme_id'];
            $t['ogrenci_id'] = (int)$t['ogrenci_id'];
            $t['toplam_tutar'] = kurus_dan_tl(kurus_yap($t['toplam_tutar']));
            $t['odeme_yontemi_id'] = $t['odeme_yontemi_id'] !== null ? (int)$t['odeme_yontemi_id'] : null;
            $t['iptal'] = (int)$t['iptal'];
            $t['kalemler'] = $kalemHaritasi[$tid] ?? [];
            $t['aylar_ozet'] = implode(', ', array_column($t['kalemler'], 'ay_adi'));
        }
        unset($t);
    }

    $ogrenci['id'] = (int)$ogrenci['id'];
    $ogrenci['isletme_id'] = (int)$ogrenci['isletme_id'];
    $ogrenci['olusturan_kullanici_id'] = $ogrenci['olusturan_kullanici_id'] !== null ? (int)$ogrenci['olusturan_kullanici_id'] : null;
    $ogrenci['okul_id'] = $ogrenci['okul_id'] !== null ? (int)$ogrenci['okul_id'] : null;
    $ogrenci['guzergah_id'] = $ogrenci['guzergah_id'] !== null ? (int)$ogrenci['guzergah_id'] : null;
    $ogrenci['arac_id'] = $ogrenci['arac_id'] !== null ? (int)$ogrenci['arac_id'] : null;
    $ogrenci['aktif'] = (int)$ogrenci['aktif'];
    $ogrenci['aylik_ucret'] = kurus_dan_tl(kurus_yap($ogrenci['aylik_ucret']));
    $ogrenci['okul_adi'] = (string)($ogrenci['okul_adi'] ?? '');
    $ogrenci['guzergah_adi'] = (string)($ogrenci['guzergah_adi'] ?? '');
    $ogrenci['arac_adi'] = (string)($ogrenci['arac_adi'] ?? '');
    $ogrenci['para_birimi'] = (string)($ogrenci['para_birimi'] ?? '₺');
    $ogrenci['veli_whatsapp'] = whatsapp_telefon((string)($ogrenci['veli_telefon'] ?? ''));

    $ogrenci['toplam_tutar'] = kurus_dan_tl($toplamTutarK);
    $ogrenci['toplam_indirim'] = kurus_dan_tl($toplamIndirimK);
    $ogrenci['toplam_borc'] = kurus_dan_tl($toplamBorcK);
    $ogrenci['toplam_odenen'] = kurus_dan_tl($toplamOdenenK);
    $ogrenci['kalan_borc'] = kurus_dan_tl($kalanBorcK);
    $ogrenci['geciken_borc'] = kurus_dan_tl($gecikenBorcK);
    $ogrenci['odenen_ay_sayisi'] = $odenenAy;
    $ogrenci['kismi_ay_sayisi'] = $kismiAy;
    $ogrenci['bekleyen_ay_sayisi'] = $bekleyenAy;
    $ogrenci['geciken_ay_sayisi'] = $gecikenAy;
    $ogrenci['toplam_ay_sayisi'] = $toplamAy;
    $ogrenci['odeme_durumu'] = $ogrenci['aktif'] !== 1
        ? 'pasif'
        : ($gecikenBorcK > 0 ? 'geciken' : ($kalanBorcK > 0 ? 'bekliyor' : 'odendi'));

    $ogrenci['borclar'] = $borclar;
    $ogrenci['tahsilatlar'] = $tahsilatlar;

    return $ogrenci;
}

function ogrenci_kaydet(array $veri, ?int $id = null, ?array &$senkron = null): int
{
    $pdo = db();
    $kullanici = aktif_kullanici();
    $mevcut = null;

    if ($id !== null && $id > 0) {
        $stmt = $pdo->prepare('SELECT * FROM ogrenciler WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $mevcut = $stmt->fetch();
        if (!$mevcut) {
            throw new RuntimeException('Güncellenecek öğrenci bulunamadı.', 404);
        }
        if ($kullanici !== null && !super_admin_mi($kullanici) && (int)$mevcut['isletme_id'] !== (int)$kullanici['isletme_id']) {
            throw new RuntimeException('Bu öğrenci üzerinde işlem yapma yetkiniz yok.', 403);
        }
    }

    $adSoyad = metin_sinirli($veri['ad_soyad'] ?? ($mevcut['ad_soyad'] ?? ''), 150, 'Öğrenci adı soyadı');
    if ($adSoyad === '') {
        throw new InvalidArgumentException('Öğrenci adı soyadı zorunludur.', 400);
    }

    $aylikUcret = array_key_exists('aylik_ucret', $veri)
        ? tutar_zorunlu($veri['aylik_ucret'], 'Aylık ücret')
        : ($mevcut ? sayi_parse($mevcut['aylik_ucret']) : tutar_zorunlu(null, 'Aylık ücret'));

    // Ücret değişikliğinin başlayacağı ay; belirtilmezse içinde bulunulan ay
    $gecerliAy = trim((string)($veri['ucret_gecerli_ay'] ?? ''));
    if ($gecerliAy === '') {
        $gecerliAy = date('Y-m');
    } elseif (!gecerli_ay_mi($gecerliAy)) {
        throw new InvalidArgumentException('Yeni ücretin başlayacağı ay geçerli olmalıdır (YYYY-AA).', 400);
    }

    if ($mevcut) {
        $isletmeId = (int)$mevcut['isletme_id'];
        if ($kullanici === null || super_admin_mi($kullanici)) {
            if (!empty($veri['isletme_id']) && (int)$veri['isletme_id'] !== $isletmeId) {
                $tahSayiStmt = $pdo->prepare('SELECT COUNT(*) FROM tahsilatlar WHERE ogrenci_id = ?');
                $tahSayiStmt->execute([(int)$mevcut['id']]);
                if ((int)$tahSayiStmt->fetchColumn() > 0) {
                    throw new InvalidArgumentException('Tahsilat geçmişi bulunan öğrencinin işletmesi değiştirilemez.', 400);
                }
                $isletmeId = hedef_isletme_id_coz((int)$veri['isletme_id']);
            }
        }
    } else {
        $istenenIsletme = isset($veri['isletme_id']) && $veri['isletme_id'] !== '' ? (int)$veri['isletme_id'] : null;
        $isletmeId = hedef_isletme_id_coz($istenenIsletme);
    }

    $varsayilanBas = ayar_getir('varsayilan_donem_baslangic', '2026-09-01', $isletmeId);
    $varsayilanBit = ayar_getir('varsayilan_donem_bitis', '2027-06-30', $isletmeId);
    $baslangic = trim((string)($veri['donem_baslangic'] ?? ($mevcut['donem_baslangic'] ?? $varsayilanBas)));
    $bitis = trim((string)($veri['donem_bitis'] ?? ($mevcut['donem_bitis'] ?? $varsayilanBit)));

    if (!gecerli_tarih_mi($baslangic) || !gecerli_tarih_mi($bitis)) {
        throw new InvalidArgumentException('Dönem başlangıç ve bitiş tarihleri geçerli olmalıdır (YYYY-AA-GG).', 400);
    }
    if ($baslangic > $bitis) {
        throw new InvalidArgumentException('Dönem başlangıç tarihi bitiş tarihinden sonra olamaz.', 400);
    }
    // Mevcut uzun dönemli kayıtların diğer bilgileri düzenlenebilsin diye yalnızca dönem değişince bakılır
    $donemDegisti = !$mevcut || $baslangic !== (string)$mevcut['donem_baslangic'] || $bitis !== (string)$mevcut['donem_bitis'];
    if ($donemDegisti && ay_sayisi($baslangic, $bitis) > EN_FAZLA_DONEM_AYI) {
        throw new InvalidArgumentException('Dönem en fazla ' . EN_FAZLA_DONEM_AYI . ' ay olabilir. Tarihleri kontrol edin.', 400);
    }
    $aylar = ay_araligi_uret($baslangic, $bitis);
    if (empty($aylar)) {
        throw new InvalidArgumentException('Geçerli bir dönem aralığı oluşturulamadı.', 400);
    }

    $telefon = metin_sinirli($veri['telefon'] ?? ($mevcut['telefon'] ?? ''), 30, 'Telefon');
    $veliAd = metin_sinirli($veri['veli_ad_soyad'] ?? ($mevcut['veli_ad_soyad'] ?? ''), 150, 'Veli adı soyadı');
    $veliTel = metin_sinirli($veri['veli_telefon'] ?? ($mevcut['veli_telefon'] ?? ''), 30, 'Veli telefonu');
    $adres = metin_sinirli($veri['adres'] ?? ($mevcut['adres'] ?? ''), 255, 'Adres');
    $notlar = array_key_exists('notlar', $veri)
        ? trim((string)($veri['notlar'] ?? ''))
        : (string)($mevcut['notlar'] ?? '');
    $aktif = array_key_exists('aktif', $veri)
        ? ((int)$veri['aktif'] ? 1 : 0)
        : (int)($mevcut['aktif'] ?? 1);

    $okulId = array_key_exists('okul_id', $veri)
        ? ogrenci_tanim_dogrula($veri['okul_id'] !== '' ? (int)$veri['okul_id'] : null, 'okul', $isletmeId)
        : ($mevcut && $mevcut['okul_id'] !== null ? (int)$mevcut['okul_id'] : null);
    $guzergahId = array_key_exists('guzergah_id', $veri)
        ? ogrenci_tanim_dogrula($veri['guzergah_id'] !== '' ? (int)$veri['guzergah_id'] : null, 'guzergah', $isletmeId)
        : ($mevcut && $mevcut['guzergah_id'] !== null ? (int)$mevcut['guzergah_id'] : null);
    $aracId = array_key_exists('arac_id', $veri)
        ? ogrenci_tanim_dogrula($veri['arac_id'] !== '' ? (int)$veri['arac_id'] : null, 'arac_plaka', $isletmeId)
        : ($mevcut && $mevcut['arac_id'] !== null ? (int)$mevcut['arac_id'] : null);

    $simdi = db_now();

    $pdo->beginTransaction();
    try {
        if ($mevcut) {
            $eskiUcretKurus = kurus_yap($mevcut['aylik_ucret']);
            $yeniUcretKurus = kurus_yap($aylikUcret);
            $ucretDegisimi = $eskiUcretKurus !== $yeniUcretKurus
                ? ['eski' => kurus_dan_tl($eskiUcretKurus), 'ay' => $gecerliAy]
                : null;

            $stmt = $pdo->prepare(
                'UPDATE ogrenciler
                 SET isletme_id = ?, ad_soyad = ?, telefon = ?, aylik_ucret = ?,
                     donem_baslangic = ?, donem_bitis = ?, veli_ad_soyad = ?, veli_telefon = ?,
                     okul_id = ?, guzergah_id = ?, arac_id = ?, adres = ?, notlar = ?,
                     aktif = ?, guncelleme_tarihi = ?
                 WHERE id = ?'
            );
            $stmt->execute([
                $isletmeId, $adSoyad, $telefon, $aylikUcret,
                $baslangic, $bitis, $veliAd, $veliTel,
                $okulId, $guzergahId, $aracId, $adres, $notlar,
                $aktif, $simdi, (int)$mevcut['id'],
            ]);
            $ogrenciId = (int)$mevcut['id'];

            // İşletme değiştiyse borç satırlarının işletmesini de eşitle
            if ($isletmeId !== (int)$mevcut['isletme_id']) {
                $pdo->prepare('UPDATE ogrenci_aylik_borclar SET isletme_id = ? WHERE ogrenci_id = ?')
                    ->execute([$isletmeId, $ogrenciId]);
            }

            $senkron = ogrenci_aylik_borclari_senkronize_et(
                $ogrenciId,
                $ucretDegisimi,
                (int)$mevcut['aktif'] === 1 && $aktif === 0
            );
            $pdo->commit();

            denetim_yaz(
                'ogrenci_guncelle',
                'ogrenciler',
                $ogrenciId,
                ['ad_soyad' => $adSoyad, 'aylik_ucret' => $aylikUcret, 'senkron' => $senkron]
                    + ($ucretDegisimi !== null ? ['ucret_gecerli_ay' => $gecerliAy] : []),
                $isletmeId
            );
            return $ogrenciId;
        }

        $olusturanId = $kullanici ? (int)$kullanici['id'] : null;
        $stmt = $pdo->prepare(
            'INSERT INTO ogrenciler
             (isletme_id, olusturan_kullanici_id, ad_soyad, telefon, aylik_ucret,
              donem_baslangic, donem_bitis, veli_ad_soyad, veli_telefon,
              okul_id, guzergah_id, arac_id, adres, notlar, aktif,
              olusturma_tarihi, guncelleme_tarihi)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $isletmeId, $olusturanId, $adSoyad, $telefon, $aylikUcret,
            $baslangic, $bitis, $veliAd, $veliTel,
            $okulId, $guzergahId, $aracId, $adres, $notlar, $aktif,
            $simdi, $simdi,
        ]);
        $ogrenciId = (int)$pdo->lastInsertId();

        $senkron = ogrenci_aylik_borclari_senkronize_et($ogrenciId);
        $pdo->commit();

        denetim_yaz(
            'ogrenci_ekle',
            'ogrenciler',
            $ogrenciId,
            ['ad_soyad' => $adSoyad, 'aylik_ucret' => $aylikUcret, 'senkron' => $senkron],
            $isletmeId
        );
        return $ogrenciId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function ogrenci_durum_degistir(int $id, bool $aktif, ?array &$senkron = null): array
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, isletme_id, ad_soyad, aktif FROM ogrenciler WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        throw new RuntimeException('Öğrenci bulunamadı.', 404);
    }

    $kullanici = aktif_kullanici();
    if ($kullanici !== null && !super_admin_mi($kullanici) && (int)$row['isletme_id'] !== (int)$kullanici['isletme_id']) {
        throw new RuntimeException('Bu öğrenci üzerinde işlem yapma yetkiniz yok.', 403);
    }

    $yeniAktif = $aktif ? 1 : 0;
    $simdi = db_now();

    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE ogrenciler SET aktif = ?, guncelleme_tarihi = ? WHERE id = ?')
            ->execute([$yeniAktif, $simdi, $id]);

        $senkron = ogrenci_aylik_borclari_senkronize_et($id, null, (int)$row['aktif'] === 1 && !$aktif);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    denetim_yaz(
        'ogrenci_durum',
        'ogrenciler',
        $id,
        ['ad_soyad' => $row['ad_soyad'], 'aktif' => $yeniAktif, 'senkron' => $senkron],
        (int)$row['isletme_id']
    );

    return ogrenci_getir($id) ?? [];
}

/** Kapanan/açılan ayları kullanıcıya anlatan kısa metin; değişiklik yoksa boş döner. */
function ogrenci_senkron_metni(?array $senkron): string
{
    $adlar = static fn(array $aylar): string => implode(', ', array_map('ay_adi_tr', $aylar));
    $kapanan = $senkron['kapatilan_aylar'] ?? [];
    $acilan = $senkron['acilan_aylar'] ?? [];
    $metin = '';
    if ($kapanan) {
        $metin .= ' Borçtan çıkarılan aylar: ' . $adlar($kapanan) . '.';
    }
    if ($acilan) {
        $metin .= ' Yeniden borçlandırılan aylar: ' . $adlar($acilan) . '.';
        if (min($acilan) < date('Y-m')) {
            $metin .= ' Öğrencinin gelmediği geçmiş aylar varsa Tahsilat ekranından pasif yapın.';
        }
    }
    return $metin;
}

function ogrenci_sil(int $id): void
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, isletme_id, ad_soyad FROM ogrenciler WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        throw new RuntimeException('Silinecek öğrenci bulunamadı.', 404);
    }

    $kullanici = aktif_kullanici();
    if ($kullanici !== null && !super_admin_mi($kullanici) && (int)$row['isletme_id'] !== (int)$kullanici['isletme_id']) {
        throw new RuntimeException('Bu öğrenciyi silme yetkiniz yok.', 403);
    }

    $tahChk = $pdo->prepare('SELECT COUNT(*) FROM tahsilatlar WHERE ogrenci_id = ?');
    $tahChk->execute([$id]);
    if ((int)$tahChk->fetchColumn() > 0) {
        throw new RuntimeException('Tahsilat kaydı bulunan öğrenci silinemez. Bunun yerine öğrenciyi pasife alabilirsiniz.', 409);
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM ogrenci_aylik_borclar WHERE ogrenci_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM ogrenciler WHERE id = ?')->execute([$id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    denetim_yaz(
        'ogrenci_sil',
        'ogrenciler',
        $id,
        ['ad_soyad' => $row['ad_soyad']],
        (int)$row['isletme_id']
    );
}
