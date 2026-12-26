<?php
declare(strict_types=1);

/**
 * Veri kontrolü: mevcut kayıtlardaki yanlış veya şüpheli verileri LİSTELER, hiçbir şeyi değiştirmez.
 * Sorgular veritabanının salt okunur kipinde çalışır; yanlışlıkla yazma denenirse veritabanı reddeder.
 */

const VERI_KONTROL_ALT_UCRET = 100.0;   // Bunun altındaki tutar "2.500 -> 2,50" hatası olabilir
const VERI_KONTROL_UST_UCRET = 50000.0; // Bunun üstündeki tutar "2500,50 -> 250050" hatası olabilir

/**
 * @return array<int, array{kod:string, baslik:string, seviye:string, aciklama:string, oneri:string, sutunlar:array, satirlar:array}>
 */
function veri_kontrol_calistir(): array
{
    $pdo = db();
    $sqlite = db_is_sqlite();
    if ($sqlite) {
        $pdo->exec('PRAGMA query_only = ON');
    } else {
        $pdo->exec('START TRANSACTION READ ONLY');
    }

    try {
        return [
            vk_bakiye($pdo),
            vk_makbuz_toplam($pdo),
            vk_borc_durum($pdo),
            vk_ucret($pdo),
            vk_ay_tutar($pdo),
            vk_kucuk_tahsilat($pdo),
            vk_roller($pdo),
            vk_ucret_degisikligi($pdo),
            vk_pasif_ogrenci($pdo),
            vk_aktif_pasif_ay($pdo),
            vk_cift_tahsilat($pdo),
            vk_tahsilat_bilgi($pdo),
        ];
    } finally {
        $pdo->exec($sqlite ? 'PRAGMA query_only = OFF' : 'ROLLBACK');
    }
}

function vk_sonuc(string $kod, string $seviye, string $baslik, string $aciklama, string $oneri, array $sutunlar, array $satirlar): array
{
    return compact('kod', 'baslik', 'seviye', 'aciklama', 'oneri', 'sutunlar', 'satirlar');
}

function vk_sorgu(PDO $pdo, string $sql, array $params = []): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function vk_tl(mixed $tutar): string
{
    return number_format((float)$tutar, 2, ',', '.');
}

function vk_tarih(mixed $tarih): string
{
    $t = (string)$tarih;
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})(?: (\d{2}:\d{2}))?/', $t, $m)
        ? "{$m[3]}.{$m[2]}.{$m[1]}" . (isset($m[4]) ? ' ' . $m[4] : '')
        : $t;
}

/** Geçerli (iptal edilmemiş) makbuzların toplamı ile ayın "ödenen" tutarı aynı olmalı. */
function vk_bakiye(PDO $pdo): array
{
    $satirlar = [];
    foreach (vk_sorgu($pdo,
        'SELECT b.id, b.ay_adi, b.odenen, o.ad_soyad, i.ad AS isletme, COALESCE(g.toplam, 0) AS gercek
         FROM ogrenci_aylik_borclar b
         INNER JOIN ogrenciler o ON o.id = b.ogrenci_id
         INNER JOIN isletmeler i ON i.id = b.isletme_id
         LEFT JOIN (
             SELECT tk.borc_id, SUM(tk.tutar) AS toplam
             FROM tahsilat_kalemleri tk
             INNER JOIN tahsilatlar t ON t.id = tk.tahsilat_id
             WHERE t.iptal = 0
             GROUP BY tk.borc_id
         ) g ON g.borc_id = b.id
         ORDER BY i.ad, o.ad_soyad, b.donem_ay'
    ) as $r) {
        $fark = kurus_yap($r['odenen']) - kurus_yap($r['gercek']);
        if ($fark !== 0) {
            $satirlar[] = [$r['isletme'], $r['ad_soyad'], $r['ay_adi'], vk_tl($r['odenen']), vk_tl($r['gercek']), vk_tl(kurus_dan_tl($fark))];
        }
    }
    return vk_sonuc('bakiye', 'hata', 'Bozuk bakiye',
        'Ayın "ödenen" tutarı, geçerli makbuzların toplamıyla uyuşmuyor. Aynı anda yapılan iptallerden kalmış olabilir.',
        'Makbuz toplamı esas alınarak düzeltilmeli.',
        ['İşletme', 'Öğrenci', 'Ay', 'Sistemde ödenen', 'Makbuz toplamı', 'Fark'], $satirlar);
}

function vk_makbuz_toplam(PDO $pdo): array
{
    $satirlar = [];
    foreach (vk_sorgu($pdo,
        'SELECT t.makbuz_no, t.odeme_tarihi, t.toplam_tutar, t.iptal, o.ad_soyad, i.ad AS isletme, COALESCE(k.toplam, 0) AS kalem
         FROM tahsilatlar t
         INNER JOIN ogrenciler o ON o.id = t.ogrenci_id
         INNER JOIN isletmeler i ON i.id = t.isletme_id
         LEFT JOIN (SELECT tahsilat_id, SUM(tutar) AS toplam FROM tahsilat_kalemleri GROUP BY tahsilat_id) k ON k.tahsilat_id = t.id
         ORDER BY t.id'
    ) as $r) {
        if (kurus_yap($r['toplam_tutar']) !== kurus_yap($r['kalem'])) {
            $satirlar[] = [$r['isletme'], $r['ad_soyad'], $r['makbuz_no'], vk_tarih($r['odeme_tarihi']), vk_tl($r['toplam_tutar']), vk_tl($r['kalem']), (int)$r['iptal'] === 1 ? 'İptal' : 'Geçerli'];
        }
    }
    return vk_sonuc('makbuz_toplam', 'hata', 'Toplamı tutmayan makbuz',
        'Makbuzun toplamı, aylara dağıtılan tutarların toplamından farklı.',
        'Makbuzu elinizdeki dekontla karşılaştırın.',
        ['İşletme', 'Öğrenci', 'Makbuz', 'Tarih', 'Makbuz tutarı', 'Aylara dağıtılan', 'Durum'], $satirlar);
}

function vk_borc_durum(PDO $pdo): array
{
    $adlar = ['odendi' => 'Ödendi', 'kismi' => 'Kısmi', 'bekliyor' => 'Bekliyor', 'pasif' => 'Pasif'];
    $satirlar = [];
    foreach (vk_sorgu($pdo,
        'SELECT b.*, o.ad_soyad, i.ad AS isletme
         FROM ogrenci_aylik_borclar b
         INNER JOIN ogrenciler o ON o.id = b.ogrenci_id
         INNER JOIN isletmeler i ON i.id = b.isletme_id
         ORDER BY i.ad, o.ad_soyad, b.donem_ay'
    ) as $r) {
        $tutarK = kurus_yap($r['tutar']);
        $indirimK = kurus_yap($r['indirim']);
        $odenenK = kurus_yap($r['odenen']);
        $olmali = borc_durum_hesapla($tutarK, $indirimK, $odenenK, (string)$r['durum']);
        $sorun = $odenenK > max(0, $tutarK - $indirimK)
            ? 'Borçtan fazla ödenmiş'
            : ($olmali !== (string)$r['durum'] ? 'Durum "' . ($adlar[$olmali] ?? $olmali) . '" olmalı' : '');
        if ($sorun !== '') {
            $satirlar[] = [$r['isletme'], $r['ad_soyad'], $r['ay_adi'], vk_tl($r['tutar']), vk_tl($r['indirim']), vk_tl($r['odenen']), $adlar[$r['durum']] ?? $r['durum'], $sorun];
        }
    }
    return vk_sonuc('borc_durum', 'hata', 'Durumu veya tutarı tutarsız ay',
        'Ayın durumu ödenen tutarla uyuşmuyor ya da borçtan fazla ödeme görünüyor.',
        'Önce varsa "Bozuk bakiye" kayıtları düzeltilmeli; durum buna göre yeniden hesaplanır.',
        ['İşletme', 'Öğrenci', 'Ay', 'Tutar', 'İndirim', 'Ödenen', 'Durum', 'Sorun'], $satirlar);
}

function vk_ucret_sorunu(float $tutar): string
{
    if ($tutar <= 0) {
        return 'Ücret 0: boş bırakılmış olabilir';
    }
    if ($tutar < VERI_KONTROL_ALT_UCRET) {
        return 'Çok düşük: ' . vk_tl($tutar * 1000) . ' yazılmak istenmiş olabilir';
    }
    if ($tutar > VERI_KONTROL_UST_UCRET) {
        return 'Çok yüksek: ' . vk_tl($tutar / 100) . ' yazılmak istenmiş olabilir';
    }
    return '';
}

function vk_ucret(PDO $pdo): array
{
    $satirlar = [];
    foreach (vk_sorgu($pdo,
        'SELECT o.ad_soyad, o.aylik_ucret, o.aktif, o.olusturma_tarihi, i.ad AS isletme
         FROM ogrenciler o INNER JOIN isletmeler i ON i.id = o.isletme_id
         WHERE o.aylik_ucret < ? OR o.aylik_ucret > ?
         ORDER BY i.ad, o.ad_soyad', [VERI_KONTROL_ALT_UCRET, VERI_KONTROL_UST_UCRET]
    ) as $r) {
        $satirlar[] = [$r['isletme'], $r['ad_soyad'], vk_tl($r['aylik_ucret']), vk_ucret_sorunu((float)$r['aylik_ucret']), (int)$r['aktif'] === 1 ? 'Aktif' : 'Pasif', vk_tarih($r['olusturma_tarihi'])];
    }
    return vk_sonuc('ucret', 'uyari', 'Şüpheli öğrenci ücreti',
        'Ücret 0, ' . vk_tl(VERI_KONTROL_ALT_UCRET) . ' altında veya ' . vk_tl(VERI_KONTROL_UST_UCRET) . ' üstünde. Nokta veya virgül yanlış okunmuş olabilir.',
        'Bilerek ücretsiz bıraktığınız öğrenciler normaldir. Yanlış olanların doğru ücretini not edin.',
        ['İşletme', 'Öğrenci', 'Aylık ücret', 'Olası neden', 'Durum', 'Kayıt'], $satirlar);
}

function vk_ay_tutar(PDO $pdo): array
{
    $satirlar = [];
    foreach (vk_sorgu($pdo,
        "SELECT b.ay_adi, b.tutar, b.odenen, o.ad_soyad, o.aylik_ucret, i.ad AS isletme
         FROM ogrenci_aylik_borclar b
         INNER JOIN ogrenciler o ON o.id = b.ogrenci_id
         INNER JOIN isletmeler i ON i.id = b.isletme_id
         WHERE b.durum <> 'pasif' AND (b.tutar < ? OR b.tutar > ?) AND b.tutar <> o.aylik_ucret
         ORDER BY i.ad, o.ad_soyad, b.donem_ay", [VERI_KONTROL_ALT_UCRET, VERI_KONTROL_UST_UCRET]
    ) as $r) {
        $satirlar[] = [$r['isletme'], $r['ad_soyad'], $r['ay_adi'], vk_tl($r['tutar']), vk_tl($r['aylik_ucret']), vk_tl($r['odenen']), vk_ucret_sorunu((float)$r['tutar'])];
    }
    return vk_sonuc('ay_tutar', 'uyari', 'Şüpheli ay tutarı',
        'Öğrencinin ücretinden farklı olan ve çok düşük ya da çok yüksek görünen aylar.',
        'Tahsilat ekranındaki "Düzenle" ile kontrol edin.',
        ['İşletme', 'Öğrenci', 'Ay', 'Ay tutarı', 'Öğrenci ücreti', 'Ödenen', 'Olası neden'], $satirlar);
}

function vk_kucuk_tahsilat(PDO $pdo): array
{
    $satirlar = [];
    foreach (vk_sorgu($pdo,
        'SELECT t.makbuz_no, t.odeme_tarihi, t.olusturma_tarihi, tk.tutar, b.ay_adi, o.ad_soyad, i.ad AS isletme
         FROM tahsilat_kalemleri tk
         INNER JOIN tahsilatlar t ON t.id = tk.tahsilat_id
         INNER JOIN ogrenci_aylik_borclar b ON b.id = tk.borc_id
         INNER JOIN ogrenciler o ON o.id = t.ogrenci_id
         INNER JOIN isletmeler i ON i.id = t.isletme_id
         WHERE t.iptal = 0 AND tk.tutar < ?
         ORDER BY t.id', [VERI_KONTROL_ALT_UCRET]
    ) as $r) {
        $satirlar[] = [$r['isletme'], $r['ad_soyad'], $r['makbuz_no'], $r['ay_adi'], vk_tarih($r['odeme_tarihi']), vk_tl($r['tutar']), vk_tl((float)$r['tutar'] * 1000)];
    }
    return vk_sonuc('kucuk_tahsilat', 'uyari', 'Çok küçük tahsilat',
        vk_tl(VERI_KONTROL_ALT_UCRET) . ' altındaki ödemeler. "1.500" yazılıp 1,50 kaydedilmiş olabilir.',
        'Dekontla karşılaştırın. Yanlışsa makbuzu iptal edip doğru tutarla yeniden kaydedin.',
        ['İşletme', 'Öğrenci', 'Makbuz', 'Ay', 'Ödeme tarihi', 'Kaydedilen', 'Olası gerçek tutar'], $satirlar);
}

function vk_roller(PDO $pdo): array
{
    $satirlar = [];
    // Süper Yönetici olmayan biri ortak bir rolü eklemiş veya değiştirmişse
    foreach (vk_sorgu($pdo,
        "SELECT d.islem, d.detay_json, d.kullanici_adi, d.olusturma_tarihi, i.ad AS isletme, r.ad AS rol_ad, r.aktif, k.id AS kul_id
         FROM denetim_kayitlari d
         LEFT JOIN kullanicilar k ON k.id = d.kullanici_id
         LEFT JOIN roller kr ON kr.id = k.rol_id
         LEFT JOIN isletmeler i ON i.id = d.isletme_id
         LEFT JOIN roller r ON r.id = d.hedef_id
         WHERE d.islem IN ('rol_ekle', 'rol_guncelle') AND COALESCE(kr.tum_isletmeler, 0) <> 1
         ORDER BY d.id"
    ) as $r) {
        $detay = json_decode((string)$r['detay_json'], true);
        $satirlar[] = [
            (string)($r['rol_ad'] ?? $detay['ad'] ?? '-'),
            ($r['islem'] === 'rol_ekle' ? 'Eklendi' : 'Değiştirildi') . ' (Süper Yönetici olmayan hesap)',
            $r['kullanici_adi'] !== '' ? $r['kullanici_adi'] : 'Bilinmiyor',
            (string)($r['isletme'] ?? '-'),
            vk_tarih($r['olusturma_tarihi']),
        ];
    }
    foreach (vk_sorgu($pdo,
        'SELECT r.ad, (SELECT COUNT(*) FROM kullanicilar k WHERE k.rol_id = r.id) AS sayi
         FROM roller r WHERE r.aktif <> 1 ORDER BY r.id'
    ) as $r) {
        if ((int)$r['sayi'] > 0) {
            $satirlar[] = [$r['ad'], 'Rol kapalı; ' . (int)$r['sayi'] . ' kullanıcı giriş yapamıyor', '-', '-', '-'];
        }
    }
    return vk_sonuc('roller', 'uyari', 'Kontrol edilmesi gereken rol',
        'Roller tüm işletmelerde ortaktır. Yetkisiz değişiklik veya kullanıcıların girişini engelleyen kapalı rol aranır.',
        'Tanımlamalar > Roller sekmesinde rolün yetkilerini gözden geçirin.',
        ['Rol', 'Sorun', 'Yapan', 'İşletme', 'Tarih'], $satirlar);
}

/** Denetim günlüğünden: ücret değişince geçmiş aylar veya elle girilmiş ay tutarları da değişti mi? */
function vk_ucret_degisikligi(PDO $pdo): array
{
    $ogrenciler = [];
    foreach (vk_sorgu($pdo, 'SELECT o.id, o.ad_soyad, i.ad AS isletme FROM ogrenciler o INNER JOIN isletmeler i ON i.id = o.isletme_id') as $r) {
        $ogrenciler[(int)$r['id']] = $r;
    }
    $borclar = [];
    $ogrenciBorclari = [];
    foreach (vk_sorgu($pdo, "SELECT id, ogrenci_id, donem_ay, ay_adi, tutar, odenen, durum, olusturma_tarihi FROM ogrenci_aylik_borclar ORDER BY donem_ay") as $b) {
        $borclar[(int)$b['id']] = $b;
        $ogrenciBorclari[(int)$b['ogrenci_id']][] = $b;
    }

    $sonUcret = [];
    $ozelTutar = [];
    $satirlar = [];
    foreach (vk_sorgu($pdo,
        "SELECT islem, hedef_id, detay_json, olusturma_tarihi FROM denetim_kayitlari
         WHERE islem IN ('ogrenci_ekle', 'ogrenci_guncelle', 'borc_duzenle') ORDER BY id"
    ) as $d) {
        $detay = json_decode((string)$d['detay_json'], true);
        $hedefId = (int)$d['hedef_id'];
        if (!is_array($detay)) {
            continue;
        }
        if ($d['islem'] === 'borc_duzenle') {
            if (isset($borclar[$hedefId], $detay['tutar'])) {
                $ozelTutar[$hedefId] = kurus_yap($detay['tutar']);
            }
            continue;
        }
        if (!isset($detay['aylik_ucret'], $ogrenciler[$hedefId])) {
            continue;
        }

        $yeniK = kurus_yap($detay['aylik_ucret']);
        $eskiK = $sonUcret[$hedefId] ?? null;
        $sonUcret[$hedefId] = $yeniK;
        // Başlangıç ayı seçilerek yapılan değişiklikler zaten bilinçli ve özel tutarları korur
        if ($eskiK === null || $eskiK === $yeniK || isset($detay['ucret_gecerli_ay'])) {
            continue;
        }

        $degisimAyi = substr((string)$d['olusturma_tarihi'], 0, 7);
        $gecmis = [];
        $ozel = [];
        foreach ($ogrenciBorclari[$hedefId] ?? [] as $b) {
            $bid = (int)$b['id'];
            if ($b['durum'] === 'pasif' || kurus_yap($b['tutar']) !== $yeniK || $b['olusturma_tarihi'] >= $d['olusturma_tarihi']) {
                continue;
            }
            if (isset($ozelTutar[$bid]) && $ozelTutar[$bid] !== $eskiK && $ozelTutar[$bid] !== $yeniK) {
                $ozel[] = $b['ay_adi'] . ' (' . vk_tl(kurus_dan_tl($ozelTutar[$bid])) . ' idi)';
                unset($ozelTutar[$bid]);
            } elseif ($b['donem_ay'] < $degisimAyi) {
                $gecmis[] = $b['ay_adi'];
            }
        }
        if ($gecmis || $ozel) {
            $satirlar[] = [
                $ogrenciler[$hedefId]['isletme'], $ogrenciler[$hedefId]['ad_soyad'], vk_tarih($d['olusturma_tarihi']),
                vk_tl(kurus_dan_tl($eskiK)) . ' → ' . vk_tl(kurus_dan_tl($yeniK)),
                $gecmis ? implode(', ', $gecmis) : '-',
                $ozel ? implode(', ', $ozel) : '-',
            ];
        }
    }
    return vk_sonuc('ucret_degisikligi', 'uyari', 'Geçmişe işleyen ücret değişikliği',
        'Ücret değişince, değişiklikten önceki ödenmemiş aylar veya elle girilmiş özel tutarlar da yeni ücrete çevrilmiş.',
        'Eski ücretin geçerli olduğu ayları Tahsilat ekranındaki "Düzenle" ile düzeltin.',
        ['İşletme', 'Öğrenci', 'Değişiklik', 'Ücret', 'Değişen geçmiş aylar', 'Silinen özel tutarlar'], $satirlar);
}

function vk_pasif_ogrenci(PDO $pdo): array
{
    $gruplar = [];
    foreach (vk_sorgu($pdo,
        "SELECT o.id, o.ad_soyad, o.guncelleme_tarihi, i.ad AS isletme, b.donem_ay, b.tutar, b.indirim, b.odenen
         FROM ogrenciler o
         INNER JOIN isletmeler i ON i.id = o.isletme_id
         INNER JOIN ogrenci_aylik_borclar b ON b.ogrenci_id = o.id
         WHERE o.aktif <> 1 AND b.durum IN ('bekliyor', 'kismi')
         ORDER BY i.ad, o.ad_soyad"
    ) as $r) {
        $kalanK = max(0, kurus_yap($r['tutar']) - kurus_yap($r['indirim']) - kurus_yap($r['odenen']));
        $g = &$gruplar[(int)$r['id']];
        $g ??= ['r' => $r, 'gecmis' => 0, 'gelecek' => 0, 'ay' => 0];
        if ($r['donem_ay'] > date('Y-m')) {
            $g['gelecek'] += $kalanK;
            $g['ay']++;
        } else {
            $g['gecmis'] += $kalanK;
        }
        unset($g);
    }
    $satirlar = [];
    foreach ($gruplar as $g) {
        if ($g['gecmis'] + $g['gelecek'] > 0) {
            $satirlar[] = [$g['r']['isletme'], $g['r']['ad_soyad'], vk_tarih($g['r']['guncelleme_tarihi']), vk_tl(kurus_dan_tl($g['gecmis'])), vk_tl(kurus_dan_tl($g['gelecek'])), (string)$g['ay']];
        }
    }
    return vk_sonuc('pasif_ogrenci', 'uyari', 'Borcu süren pasif öğrenci',
        'Pasife alınmış ama ödenmemiş ayları borç olarak duran öğrenciler. Gelecek aylar büyük olasılıkla fazladan borçtur.',
        'Öğrenciyi bir kez aktif yapıp yeniden pasife alın: gelecek aylar kapanır. Bu aydan önce ayrıldıysa kalan ayları Tahsilat ekranındaki "Düzenle" ile pasif yapın.',
        ['İşletme', 'Öğrenci', 'Son güncelleme', 'Bu aya kadar borç', 'Gelecek ayların borcu', 'Gelecek ay sayısı'], $satirlar);
}

function vk_aktif_pasif_ay(PDO $pdo): array
{
    $elle = [];
    foreach (vk_sorgu($pdo, "SELECT hedef_id, detay_json FROM denetim_kayitlari WHERE islem = 'borc_duzenle' ORDER BY id") as $d) {
        $detay = json_decode((string)$d['detay_json'], true);
        $elle[(int)$d['hedef_id']] = is_array($detay) && ($detay['durum'] ?? '') === 'pasif';
    }
    $gruplar = [];
    foreach (vk_sorgu($pdo,
        "SELECT b.id, b.ogrenci_id, b.ay_adi, b.tutar, o.ad_soyad, i.ad AS isletme
         FROM ogrenci_aylik_borclar b
         INNER JOIN ogrenciler o ON o.id = b.ogrenci_id
         INNER JOIN isletmeler i ON i.id = b.isletme_id
         WHERE o.aktif = 1 AND b.durum = 'pasif'
           AND b.donem_ay >= SUBSTR(o.donem_baslangic, 1, 7) AND b.donem_ay <= SUBSTR(o.donem_bitis, 1, 7)
         ORDER BY i.ad, o.ad_soyad, b.donem_ay"
    ) as $r) {
        if (!empty($elle[(int)$r['id']])) {
            continue; // Bilerek pasif yapılmış ay
        }
        $gid = (int)$r['ogrenci_id'];
        $gruplar[$gid] ??= ['r' => $r, 'aylar' => [], 'k' => 0];
        $gruplar[$gid]['aylar'][] = $r['ay_adi'];
        $gruplar[$gid]['k'] += kurus_yap($r['tutar']);
    }
    $satirlar = array_map(
        static fn(array $g): array => [$g['r']['isletme'], $g['r']['ad_soyad'], implode(', ', $g['aylar']), vk_tl(kurus_dan_tl($g['k']))],
        array_values($gruplar)
    );
    return vk_sonuc('aktif_pasif_ay', 'uyari', 'Aktif öğrencide borçlanmamış ay',
        'Öğrenci aktif, ama dönemindeki bazı aylar elle kapatılmadığı hâlde pasif. Öğrenci pasifken eklenen aylar olabilir; bu aylar borca dahil edilmiyor.',
        'Alınması gereken ayları Tahsilat ekranındaki "Düzenle" ile aktif yapın.',
        ['İşletme', 'Öğrenci', 'Aylar', 'Hesaba katılmayan tutar'], $satirlar);
}

function vk_cift_tahsilat(PDO $pdo): array
{
    $satirlar = [];
    $onceki = [];
    foreach (vk_sorgu($pdo,
        'SELECT t.id, t.ogrenci_id, t.makbuz_no, t.toplam_tutar, t.olusturma_tarihi, o.ad_soyad, i.ad AS isletme
         FROM tahsilatlar t
         INNER JOIN ogrenciler o ON o.id = t.ogrenci_id
         INNER JOIN isletmeler i ON i.id = t.isletme_id
         WHERE t.iptal = 0 ORDER BY t.id'
    ) as $r) {
        $anahtar = $r['ogrenci_id'] . '|' . kurus_yap($r['toplam_tutar']);
        $o = $onceki[$anahtar] ?? null;
        if ($o !== null && abs(strtotime((string)$r['olusturma_tarihi']) - strtotime((string)$o['olusturma_tarihi'])) <= 120) {
            $satirlar[] = [$r['isletme'], $r['ad_soyad'], $o['makbuz_no'], $r['makbuz_no'], vk_tl($r['toplam_tutar']), vk_tarih($r['olusturma_tarihi'])];
        }
        $onceki[$anahtar] = $r;
    }
    return vk_sonuc('cift_tahsilat', 'uyari', 'Çift kaydedilmiş olabilecek tahsilat',
        'Aynı öğrenciden 2 dakika içinde aynı tutarda iki tahsilat alınmış.',
        'Gerçekten iki ödeme alınmadıysa makbuzlardan birini iptal edin.',
        ['İşletme', 'Öğrenci', '1. makbuz', '2. makbuz', 'Tutar', 'Kayıt zamanı'], $satirlar);
}

function vk_tahsilat_bilgi(PDO $pdo): array
{
    $satirlar = [];
    foreach (vk_sorgu($pdo,
        "SELECT t.makbuz_no, t.odeme_tarihi, t.odeme_yontemi_ad, t.toplam_tutar, o.ad_soyad, i.ad AS isletme
         FROM tahsilatlar t
         INNER JOIN ogrenciler o ON o.id = t.ogrenci_id
         INNER JOIN isletmeler i ON i.id = t.isletme_id
         WHERE t.iptal = 0 AND (t.odeme_tarihi > ? OR t.odeme_yontemi_ad = '')
         ORDER BY t.id", [db_today()]
    ) as $r) {
        $sorun = [];
        if ((string)$r['odeme_tarihi'] > db_today()) {
            $sorun[] = 'Ödeme tarihi ileride';
        }
        if ((string)$r['odeme_yontemi_ad'] === '') {
            $sorun[] = 'Ödeme yöntemi boş';
        }
        $satirlar[] = [$r['isletme'], $r['ad_soyad'], $r['makbuz_no'], vk_tarih($r['odeme_tarihi']), vk_tl($r['toplam_tutar']), implode(', ', $sorun)];
    }
    return vk_sonuc('tahsilat_bilgi', 'uyari', 'Tarihi veya yöntemi eksik/hatalı tahsilat',
        'Ödeme tarihi bugünden ileride ya da ödeme yöntemi boş olan makbuzlar.',
        'Yanlışsa makbuzu iptal edip doğru bilgilerle yeniden kaydedin.',
        ['İşletme', 'Öğrenci', 'Makbuz', 'Ödeme tarihi', 'Tutar', 'Sorun'], $satirlar);
}
