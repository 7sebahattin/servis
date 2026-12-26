<?php
declare(strict_types=1);

/**
 * Tahsilat (parçalı / çoklu ay tek makbuz), makbuz iptali ve aylık borç düzenleme servisi.
 * Tüm parasal hesaplamalar kuruş (int) hassasiyetinde ve atomik DB işlemleriyle yapılır.
 */

function makbuz_onek_duzelt(string $ham): string
{
    $onek = substr(strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $ham) ?? ''), 0, 8);
    return $onek !== '' ? $onek : 'SRV';
}

function makbuz_no_uret(int $isletmeId): string
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT dekont_onek FROM isletmeler WHERE id = ? LIMIT 1');
    $stmt->execute([$isletmeId]);
    $hamOnek = (string)($stmt->fetchColumn() ?: 'SRV');
    $onek = makbuz_onek_duzelt($hamOnek);

    // Sıra numarası tek satırlık sayaçtan atomik alınır; satır, işlem (transaction) bitene
    // kadar kilitli kalır. Böylece aynı anda alınan iki tahsilat aynı numarayı üretemez.
    $seri = $onek . '-' . date('Ym');
    // Önce kilitsiz bakılır: olmayan satıra UPDATE, MySQL'de aralık kilidi (deadlock) yaratırdı.
    $oku = $pdo->prepare('SELECT son_no FROM makbuz_sayaclari WHERE seri = ?');
    $oku->execute([$seri]);
    if ($oku->fetchColumn() !== false) {
        $pdo->prepare('UPDATE makbuz_sayaclari SET son_no = son_no + 1 WHERE seri = ?')->execute([$seri]);
    } else {
        $pdo->prepare(
            db_is_sqlite()
                ? 'INSERT INTO makbuz_sayaclari (seri, son_no) VALUES (?, ?)
                   ON CONFLICT (seri) DO UPDATE SET son_no = son_no + 1'
                : 'INSERT INTO makbuz_sayaclari (seri, son_no) VALUES (?, ?)
                   ON DUPLICATE KEY UPDATE son_no = son_no + 1'
        )->execute([$seri, makbuz_son_sira($pdo, $seri) + 1]);
    }

    $oku->execute([$seri]);
    return sprintf('%s-%04d', $seri, (int)$oku->fetchColumn());
}

/** Sayaç henüz yokken, o seride daha önce verilmiş en büyük sıra numarası. */
function makbuz_son_sira(PDO $pdo, string $seri): int
{
    $sorgu = $pdo->prepare('SELECT makbuz_no FROM tahsilatlar WHERE makbuz_no LIKE ?');
    $sorgu->execute([$seri . '-%']);

    $maxSira = 0;
    foreach ($sorgu->fetchAll(PDO::FETCH_COLUMN) as $mevcutNo) {
        if (preg_match('/-(\d+)$/', (string)$mevcutNo, $m)) {
            $maxSira = max($maxSira, (int)$m[1]);
        }
    }
    return $maxSira;
}

function borc_satirini_yeniden_hesapla(PDO $pdo, int $borcId): array
{
    $stmt = $pdo->prepare('SELECT * FROM ogrenci_aylik_borclar WHERE id = ? LIMIT 1');
    $stmt->execute([$borcId]);
    $borc = $stmt->fetch();
    if (!$borc) {
        throw new RuntimeException('Borç satırı bulunamadı.', 404);
    }

    $sumStmt = $pdo->prepare(
        'SELECT COALESCE(SUM(tk.tutar), 0)
         FROM tahsilat_kalemleri tk
         INNER JOIN tahsilatlar t ON t.id = tk.tahsilat_id
         WHERE tk.borc_id = ? AND t.iptal = 0'
    );
    $sumStmt->execute([$borcId]);
    $odenenKurus = max(0, kurus_yap($sumStmt->fetchColumn()));

    $tutarKurus = max(0, kurus_yap($borc['tutar']));
    $indirimKurus = max(0, kurus_yap($borc['indirim']));
    $yeniDurum = borc_durum_hesapla($tutarKurus, $indirimKurus, $odenenKurus, (string)$borc['durum']);
    $odenenTl = kurus_dan_tl($odenenKurus);
    $simdi = db_now();

    $pdo->prepare(
        'UPDATE ogrenci_aylik_borclar SET odenen = ?, durum = ?, guncelleme_tarihi = ? WHERE id = ?'
    )->execute([$odenenTl, $yeniDurum, $simdi, $borcId]);

    $netKurus = max(0, $tutarKurus - $indirimKurus);
    $kalanKurus = max(0, $netKurus - $odenenKurus);

    $borc['id'] = (int)$borc['id'];
    $borc['isletme_id'] = (int)$borc['isletme_id'];
    $borc['ogrenci_id'] = (int)$borc['ogrenci_id'];
    $borc['tutar'] = kurus_dan_tl($tutarKurus);
    $borc['indirim'] = kurus_dan_tl($indirimKurus);
    $borc['net_tutar'] = kurus_dan_tl($netKurus);
    $borc['odenen'] = $odenenTl;
    $borc['kalan_tutar'] = kurus_dan_tl($kalanKurus);
    $borc['durum'] = $yeniDurum;
    $borc['guncelleme_tarihi'] = $simdi;

    return $borc;
}

/**
 * Aynı öğrenciye ait para işlemlerini sıraya sokar. Tüm işlemler önce öğrenciyi, sonra
 * borç satırlarını kilitler; sıra her yerde aynı olduğu için karşılıklı kilitlenme oluşmaz.
 */
function ogrenci_satirini_kilitle(PDO $pdo, int $ogrenciId): void
{
    if (db_is_sqlite()) {
        return;
    }
    $stmt = $pdo->prepare('SELECT id FROM ogrenciler WHERE id = ? FOR UPDATE');
    $stmt->execute([$ogrenciId]);
    $stmt->fetchAll();
}

function sablon_doldur(string $sablon, array $degiskenler): string
{
    $harita = [];
    foreach ($degiskenler as $k => $v) {
        $harita['{' . $k . '}'] = (string)$v;
    }
    return trim(strtr($sablon, $harita));
}

/** WhatsApp şablonlarında kullanılabilen alanlar. Kısa adlar, uzun adların eş anlamlısıdır. */
function sablon_alanlari(): array
{
    return [
        'ogrenci_ad', 'veli_ad', 'aylar', 'tutar', 'makbuz_no', 'odeme_tarihi', 'odeme_yontemi',
        'toplam_borc', 'toplam_odenen', 'kalan_borc', 'geciken_borc', 'isletme_ad', 'iban', 'ogrenci', 'isletme',
    ];
}

/** Şablonu doldurur; o mesajda karşılığı olmayan alan veliye {alan} diye gitmez, "-" yazılır. */
function whatsapp_mesaji(string $sablon, array $degiskenler): string
{
    $degiskenler['ogrenci'] = $degiskenler['ogrenci_ad'] ?? '';
    $degiskenler['isletme'] = $degiskenler['isletme_ad'] ?? '';
    $tam = [];
    foreach (sablon_alanlari() as $alan) {
        $deger = trim((string)($degiskenler[$alan] ?? ''));
        $tam[$alan] = $deger !== '' ? $deger : '-';
    }
    return sablon_doldur($sablon, $tam);
}

function sablon_dogrula(string $sablon, string $ad): void
{
    preg_match_all('/\{([^{}\s]+)\}/u', $sablon, $m);
    $bilinmeyen = array_diff(array_unique($m[1]), sablon_alanlari());
    if ($bilinmeyen) {
        throw new InvalidArgumentException($ad . ' içinde tanınmayan alan var: {' . implode('}, {', $bilinmeyen) . '}', 400);
    }
}

const BENZER_TAHSILAT_KODU = 428;

/** Son 10 dakikada aynı öğrenciden aynı toplamla kesilmiş geçerli makbuzun numarası. */
function benzer_tahsilat_bul(PDO $pdo, int $ogrenciId, int $toplamKurus): ?string
{
    $stmt = $pdo->prepare(
        'SELECT makbuz_no, toplam_tutar FROM tahsilatlar
         WHERE ogrenci_id = ? AND iptal = 0 AND olusturma_tarihi >= ? ORDER BY id DESC'
    );
    $stmt->execute([$ogrenciId, date('Y-m-d H:i:s', time() - 600)]);
    foreach ($stmt->fetchAll() as $t) {
        if (kurus_yap($t['toplam_tutar']) === $toplamKurus) {
            return (string)$t['makbuz_no'];
        }
    }
    return null;
}

function tahsilat_kaydet(array $veri): array
{
    $pdo = db();
    $kullanici = aktif_kullanici();

    $ogrenciId = (int)($veri['ogrenci_id'] ?? 0);
    if ($ogrenciId <= 0) {
        throw new InvalidArgumentException('Lütfen bir öğrenci seçin.', 400);
    }

    $ogrStmt = $pdo->prepare('SELECT id, isletme_id, ad_soyad, aktif FROM ogrenciler WHERE id = ? LIMIT 1');
    $ogrStmt->execute([$ogrenciId]);
    $ogrenci = $ogrStmt->fetch();
    if (!$ogrenci) {
        throw new RuntimeException('Öğrenci bulunamadı.', 404);
    }

    $isletmeId = (int)$ogrenci['isletme_id'];
    if ($kullanici !== null && !super_admin_mi($kullanici) && $isletmeId !== (int)$kullanici['isletme_id']) {
        throw new RuntimeException('Bu öğrenci için tahsilat alma yetkiniz yok.', 403);
    }

    $odemeTarihi = trim((string)($veri['odeme_tarihi'] ?? db_today()));
    if (!gecerli_tarih_mi($odemeTarihi)) {
        throw new InvalidArgumentException('Geçerli bir ödeme tarihi girin (YYYY-AA-GG).', 400);
    }
    if ($odemeTarihi > db_today()) {
        throw new InvalidArgumentException('Ödeme tarihi ileri bir tarih olamaz.', 400);
    }
    if ($odemeTarihi < '2000-01-01') {
        throw new InvalidArgumentException('Ödeme tarihi çok eski görünüyor. Yılı kontrol edin.', 400);
    }

    $odemeYontemiId = isset($veri['odeme_yontemi_id']) && $veri['odeme_yontemi_id'] !== ''
        ? (int)$veri['odeme_yontemi_id']
        : null;
    $odemeYontemiAd = metin_sinirli($veri['odeme_yontemi_ad'] ?? '', 80, 'Ödeme yöntemi');

    if ($odemeYontemiId !== null && $odemeYontemiId > 0) {
        $yStmt = $pdo->prepare(
            'SELECT id, ad, tip, isletme_id FROM tanimlar WHERE id = ? LIMIT 1'
        );
        $yStmt->execute([$odemeYontemiId]);
        $yontem = $yStmt->fetch();
        if (!$yontem || $yontem['tip'] !== 'odeme_yontemi') {
            throw new InvalidArgumentException('Geçersiz ödeme yöntemi seçimi.', 400);
        }
        $yontemIsletme = (int)$yontem['isletme_id'];
        if ($yontemIsletme !== 0 && $yontemIsletme !== $isletmeId) {
            throw new InvalidArgumentException('Seçilen ödeme yöntemi bu işletmeye ait değil.', 403);
        }
        $odemeYontemiAd = mb_substr((string)$yontem['ad'], 0, 80, 'UTF-8');
    } else {
        $odemeYontemiId = null;
        if ($odemeYontemiAd === '') {
            throw new InvalidArgumentException('Lütfen ödeme yöntemini seçin.', 400);
        }
    }

    $istekAnahtari = trim((string)($veri['istek_anahtari'] ?? ''));
    if ($istekAnahtari !== '' && !preg_match('/^[A-Za-z0-9-]{8,64}$/', $istekAnahtari)) {
        throw new InvalidArgumentException('Geçersiz istek anahtarı.', 400);
    }

    $hamKalemler = $veri['kalemler'] ?? [];
    if (is_string($hamKalemler)) {
        $decoded = json_decode($hamKalemler, true);
        $hamKalemler = is_array($decoded) ? $decoded : [];
    }
    if (!is_array($hamKalemler) || empty($hamKalemler)) {
        throw new InvalidArgumentException('Tahsilat için en az bir ay seçmelisiniz.', 400);
    }

    // Aynı borç ID'si birden fazla kez geldiyse topla
    $birlesikKalemler = [];
    foreach ($hamKalemler as $k) {
        if (!is_array($k)) {
            continue;
        }
        $borcId = (int)($k['borc_id'] ?? 0);
        $tutarK = kurus_yap(tutar_zorunlu($k['tutar'] ?? null, 'Tahsilat tutarı'));
        if ($borcId <= 0) {
            throw new InvalidArgumentException('Geçersiz borç satırı seçildi.', 400);
        }
        if ($tutarK <= 0) {
            continue;
        }
        $birlesikKalemler[$borcId] = ($birlesikKalemler[$borcId] ?? 0) + $tutarK;
    }

    if (empty($birlesikKalemler)) {
        throw new InvalidArgumentException('Tahsilat tutarı sıfırdan büyük olmalıdır.', 400);
    }

    // Borç satırları her işlemde aynı sırayla kilitlensin (kilitlenme/deadlock önlemi)
    ksort($birlesikKalemler);

    $aciklama = mb_substr(trim((string)($veri['aciklama'] ?? '')), 0, 255, 'UTF-8');
    $olusturanId = $kullanici ? (int)$kullanici['id'] : null;
    $simdi = db_now();

    $forUpdate = db_is_sqlite() ? '' : ' FOR UPDATE';
    $pdo->beginTransaction();
    try {
        ogrenci_satirini_kilitle($pdo, $ogrenciId);

        // Yanıtı ulaşmamış istek tekrar gönderildiyse yeni makbuz kesmeden ilk makbuzu döndür
        if ($istekAnahtari !== '') {
            $oncekiStmt = $pdo->prepare('SELECT id FROM tahsilatlar WHERE ogrenci_id = ? AND istek_anahtari = ? LIMIT 1');
            $oncekiStmt->execute([$ogrenciId, $istekAnahtari]);
            $oncekiId = (int)$oncekiStmt->fetchColumn();
            if ($oncekiId > 0) {
                $pdo->commit();
                return tahsilat_getir($oncekiId) ?? [];
            }
        }
        if (!empty($veri['benzer_kontrol'])) {
            $benzerNo = benzer_tahsilat_bul($pdo, $ogrenciId, array_sum($birlesikKalemler));
            if ($benzerNo !== null) {
                throw new RuntimeException(
                    "Bu öğrenciden az önce aynı tutarda tahsilat alındı (Makbuz: {$benzerNo}).",
                    BENZER_TAHSILAT_KODU
                );
            }
        }

        $borcStmt = $pdo->prepare(
            "SELECT * FROM ogrenci_aylik_borclar WHERE id = ? AND ogrenci_id = ? AND isletme_id = ? LIMIT 1{$forUpdate}"
        );

        $toplamKurus = 0;
        $dogrulananKalemler = [];
        foreach ($birlesikKalemler as $borcId => $tutarK) {
            $borcStmt->execute([$borcId, $ogrenciId, $isletmeId]);
            $borc = $borcStmt->fetch();
            if (!$borc) {
                throw new InvalidArgumentException('Seçilen borç satırı bu öğrenciye ait değil.', 400);
            }
            if ((string)$borc['durum'] === 'pasif') {
                throw new InvalidArgumentException(
                    $borc['ay_adi'] . ' ayı pasif durumda olduğu için tahsilat alınamaz.',
                    400
                );
            }

            $netK = max(0, kurus_yap($borc['tutar']) - kurus_yap($borc['indirim']));
            $odenenK = max(0, kurus_yap($borc['odenen']));
            $kalanK = max(0, $netK - $odenenK);

            if ($tutarK > $kalanK) {
                throw new InvalidArgumentException(
                    sprintf(
                        '%s ayı için girilen tutar kalan borçtan fazla olamaz (Kalan: %s).',
                        (string)$borc['ay_adi'],
                        para_format(kurus_dan_tl($kalanK))
                    ),
                    400
                );
            }

            $toplamKurus += $tutarK;
            $dogrulananKalemler[] = [
                'borc_id' => $borcId,
                'tutar_k' => $tutarK,
                'ay_adi' => (string)$borc['ay_adi'],
            ];
        }

        $makbuzNo = makbuz_no_uret($isletmeId);
        $toplamTl = kurus_dan_tl($toplamKurus);

        $insTah = $pdo->prepare(
            'INSERT INTO tahsilatlar
             (isletme_id, ogrenci_id, makbuz_no, toplam_tutar, odeme_yontemi_id, odeme_yontemi_ad,
              odeme_tarihi, aciklama, iptal, iptal_nedeni, iptal_tarihi, iptal_eden_id,
              olusturan_kullanici_id, olusturma_tarihi, istek_anahtari)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, \'\', NULL, NULL, ?, ?, ?)'
        );
        $insTah->execute([
            $isletmeId,
            $ogrenciId,
            $makbuzNo,
            $toplamTl,
            $odemeYontemiId,
            $odemeYontemiAd,
            $odemeTarihi,
            $aciklama,
            $olusturanId,
            $simdi,
            $istekAnahtari !== '' ? $istekAnahtari : null,
        ]);
        $tahsilatId = (int)$pdo->lastInsertId();

        $insKalem = $pdo->prepare(
            'INSERT INTO tahsilat_kalemleri (tahsilat_id, borc_id, tutar) VALUES (?, ?, ?)'
        );
        foreach ($dogrulananKalemler as $dk) {
            $insKalem->execute([$tahsilatId, $dk['borc_id'], kurus_dan_tl($dk['tutar_k'])]);
            borc_satirini_yeniden_hesapla($pdo, $dk['borc_id']);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    denetim_yaz(
        'tahsilat_ekle',
        'tahsilatlar',
        $tahsilatId,
        [
            'makbuz_no' => $makbuzNo,
            'ogrenci_id' => $ogrenciId,
            'ogrenci_ad' => $ogrenci['ad_soyad'],
            'toplam_tutar' => kurus_dan_tl($toplamKurus),
            'odeme_yontemi' => $odemeYontemiAd,
            'aylar' => array_column($dogrulananKalemler, 'ay_adi'),
        ],
        $isletmeId
    );

    return tahsilat_getir($tahsilatId) ?? [];
}

function tahsilat_iptal(int $tahsilatId, string $neden = ''): array
{
    $pdo = db();
    $kullanici = aktif_kullanici();
    $neden = mb_substr(trim($neden), 0, 255, 'UTF-8');

    $forUpdate = db_is_sqlite() ? '' : ' FOR UPDATE';
    // Makbuz kalemleri kayıttan sonra değişmez; hangi borçların kilitleneceği önceden okunabilir
    $kalStmt = $pdo->prepare('SELECT DISTINCT borc_id FROM tahsilat_kalemleri WHERE tahsilat_id = ? ORDER BY borc_id');
    $kalStmt->execute([$tahsilatId]);
    $borcIdleri = array_map('intval', $kalStmt->fetchAll(PDO::FETCH_COLUMN));

    $ogrStmt = $pdo->prepare('SELECT ogrenci_id FROM tahsilatlar WHERE id = ? LIMIT 1');
    $ogrStmt->execute([$tahsilatId]);
    $ogrenciId = (int)$ogrStmt->fetchColumn();

    $pdo->beginTransaction();
    try {
        // Önce öğrenci ve borç satırları kilitlenir: aynı aya ait eşzamanlı iptal ve tahsilatlar sıraya girer,
        // ödenen toplamı her zaman diğer işlemin sonucunu görerek hesaplanır.
        ogrenci_satirini_kilitle($pdo, $ogrenciId);
        $kilitStmt = $pdo->prepare("SELECT id FROM ogrenci_aylik_borclar WHERE id = ?{$forUpdate}");
        foreach ($borcIdleri as $borcId) {
            $kilitStmt->execute([$borcId]);
            $kilitStmt->fetchAll();
        }

        $stmt = $pdo->prepare("SELECT * FROM tahsilatlar WHERE id = ? LIMIT 1{$forUpdate}");
        $stmt->execute([$tahsilatId]);
        $tahsilat = $stmt->fetch();
        if (!$tahsilat) {
            throw new RuntimeException('İptal edilecek tahsilat bulunamadı.', 404);
        }

        $isletmeId = (int)$tahsilat['isletme_id'];
        if ($kullanici !== null && !super_admin_mi($kullanici) && $isletmeId !== (int)$kullanici['isletme_id']) {
            throw new RuntimeException('Bu tahsilatı iptal etme yetkiniz yok.', 403);
        }

        if ((int)$tahsilat['iptal'] === 1) {
            throw new RuntimeException('Bu tahsilat makbuzu zaten iptal edilmiş.', 400);
        }

        $iptalEdenId = $kullanici ? (int)$kullanici['id'] : null;
        $pdo->prepare(
            'UPDATE tahsilatlar
             SET iptal = 1, iptal_nedeni = ?, iptal_tarihi = ?, iptal_eden_id = ?
             WHERE id = ?'
        )->execute([$neden, db_now(), $iptalEdenId, $tahsilatId]);

        foreach ($borcIdleri as $borcId) {
            borc_satirini_yeniden_hesapla($pdo, $borcId);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    denetim_yaz(
        'tahsilat_iptal',
        'tahsilatlar',
        $tahsilatId,
        [
            'makbuz_no' => $tahsilat['makbuz_no'],
            'toplam_tutar' => kurus_dan_tl(kurus_yap($tahsilat['toplam_tutar'])),
            'neden' => $neden,
        ],
        $isletmeId
    );

    return tahsilat_getir($tahsilatId) ?? [];
}

function borc_guncelle(int $borcId, array $veri): array
{
    $pdo = db();
    $kullanici = aktif_kullanici();

    $forUpdate = db_is_sqlite() ? '' : ' FOR UPDATE';
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT * FROM ogrenci_aylik_borclar WHERE id = ? LIMIT 1{$forUpdate}");
        $stmt->execute([$borcId]);
        $borc = $stmt->fetch();
        if (!$borc) {
            throw new RuntimeException('Borç satırı bulunamadı.', 404);
        }

        $isletmeId = (int)$borc['isletme_id'];
        if ($kullanici !== null && !super_admin_mi($kullanici) && $isletmeId !== (int)$kullanici['isletme_id']) {
            throw new RuntimeException('Bu borç satırını düzenleme yetkiniz yok.', 403);
        }

        $tutarK = array_key_exists('tutar', $veri) ? kurus_yap(tutar_zorunlu($veri['tutar'], 'Aylık tutar')) : kurus_yap($borc['tutar']);
        $indirimK = array_key_exists('indirim', $veri) ? kurus_yap(tutar_zorunlu($veri['indirim'] === '' ? 0 : $veri['indirim'], 'İndirim tutarı')) : kurus_yap($borc['indirim']);
        $odenenK = max(0, kurus_yap($borc['odenen']));
        $aciklama = array_key_exists('aciklama', $veri)
            ? mb_substr(trim((string)($veri['aciklama'] ?? '')), 0, 255, 'UTF-8')
            : (string)$borc['aciklama'];

        if ($indirimK > $tutarK) {
            throw new InvalidArgumentException('İndirim tutarı aylık borç tutarından büyük olamaz.', 400);
        }

        $netK = $tutarK - $indirimK;
        if ($netK < $odenenK) {
            throw new InvalidArgumentException(
                sprintf(
                    'Net borç (%s) ödenmiş tutardan (%s) düşük olamaz. Önce ilgili tahsilatı iptal edin.',
                    para_format(kurus_dan_tl($netK)),
                    para_format(kurus_dan_tl($odenenK))
                ),
                400
            );
        }

        $hedefDurum = (string)$borc['durum'];
        if (array_key_exists('durum', $veri) && trim((string)$veri['durum']) !== '') {
            $istenen = trim((string)$veri['durum']);
            if ($istenen === 'pasif') {
                if ($odenenK > 0) {
                    throw new InvalidArgumentException('Ödeme yapılmış bir ay pasife alınamaz. Önce tahsilatı iptal edin.', 400);
                }
                $hedefDurum = 'pasif';
            } elseif (in_array($istenen, ['bekliyor', 'aktif'], true)) {
                $hedefDurum = 'bekliyor';
            } else {
                throw new InvalidArgumentException('Geçersiz borç durumu. Yalnızca "pasif" veya "bekliyor" kullanılabilir.', 400);
            }
        }

        $yeniDurum = borc_durum_hesapla($tutarK, $indirimK, $odenenK, $hedefDurum);

        // Kullanıcının elle kapattığı ay, öğrenci yeniden aktif olunca kendiliğinden açılmaz
        $otoPasif = $yeniDurum === 'pasif' && (string)$borc['durum'] === 'pasif' ? (int)$borc['oto_pasif'] : 0;
        // Tutar elle değiştirildiyse ücret değişikliğinden korunur; öğrenci ücretine eşitse özel sayılmaz
        $ozelTutar = (int)$borc['ozel_tutar'];
        if ($tutarK !== kurus_yap($borc['tutar'])) {
            $ucretStmt = $pdo->prepare('SELECT aylik_ucret FROM ogrenciler WHERE id = ?');
            $ucretStmt->execute([(int)$borc['ogrenci_id']]);
            $ozelTutar = $tutarK !== kurus_yap((string)$ucretStmt->fetchColumn()) ? 1 : 0;
        }

        $pdo->prepare(
            'UPDATE ogrenci_aylik_borclar
             SET tutar = ?, indirim = ?, durum = ?, oto_pasif = ?, ozel_tutar = ?, aciklama = ?, guncelleme_tarihi = ?
             WHERE id = ?'
        )->execute([
            kurus_dan_tl($tutarK),
            kurus_dan_tl($indirimK),
            $yeniDurum,
            $otoPasif,
            $ozelTutar,
            $aciklama,
            db_now(),
            $borcId,
        ]);

        $guncel = borc_satirini_yeniden_hesapla($pdo, $borcId);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    denetim_yaz(
        'borc_duzenle',
        'ogrenci_aylik_borclar',
        $borcId,
        [
            'ogrenci_id' => (int)$borc['ogrenci_id'],
            'ay_adi' => $borc['ay_adi'],
            'tutar' => kurus_dan_tl($tutarK),
            'indirim' => kurus_dan_tl($indirimK),
            'durum' => $guncel['durum'],
        ],
        $isletmeId
    );

    return $guncel;
}

function tahsilat_getir(int $tahsilatId): ?array
{
    $pdo = db();
    $stmt = $pdo->prepare(
        'SELECT t.*,
                i.ad AS isletme_ad,
                i.yetkili_ad AS isletme_yetkili_ad,
                i.telefon AS isletme_telefon,
                i.iban AS isletme_iban,
                i.banka_adi AS isletme_banka_adi,
                i.dekont_baslik AS isletme_dekont_baslik,
                i.dekont_alt_not AS isletme_dekont_alt_not,
                i.dekont_onek AS isletme_dekont_onek,
                i.para_birimi AS isletme_para_birimi,
                o.ad_soyad AS ogrenci_ad_soyad,
                o.telefon AS ogrenci_telefon,
                o.veli_ad_soyad,
                o.veli_telefon,
                ok.ad AS okul_adi,
                gz.ad AS guzergah_adi,
                ar.ad AS arac_adi,
                ku.ad_soyad AS olusturan_ad,
                ki.ad_soyad AS iptal_eden_ad
         FROM tahsilatlar t
         INNER JOIN isletmeler i ON i.id = t.isletme_id
         INNER JOIN ogrenciler o ON o.id = t.ogrenci_id
         LEFT JOIN tanimlar ok ON ok.id = o.okul_id
         LEFT JOIN tanimlar gz ON gz.id = o.guzergah_id
         LEFT JOIN tanimlar ar ON ar.id = o.arac_id
         LEFT JOIN kullanicilar ku ON ku.id = t.olusturan_kullanici_id
         LEFT JOIN kullanicilar ki ON ki.id = t.iptal_eden_id
         WHERE t.id = ?
         LIMIT 1'
    );
    $stmt->execute([$tahsilatId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    $kullanici = aktif_kullanici();
    if ($kullanici !== null && !super_admin_mi($kullanici) && (int)$row['isletme_id'] !== (int)$kullanici['isletme_id']) {
        return null;
    }

    $kalStmt = $pdo->prepare(
        'SELECT tk.id, tk.borc_id, tk.tutar,
                b.donem_ay, b.ay_adi, b.tutar AS borc_tutar, b.indirim AS borc_indirim,
                b.odenen AS borc_odenen, b.durum AS borc_durum
         FROM tahsilat_kalemleri tk
         INNER JOIN ogrenci_aylik_borclar b ON b.id = tk.borc_id
         WHERE tk.tahsilat_id = ?
         ORDER BY b.donem_ay ASC'
    );
    $kalStmt->execute([$tahsilatId]);
    $kalemler = [];
    foreach ($kalStmt->fetchAll() as $k) {
        $bTutarK = max(0, kurus_yap($k['borc_tutar']));
        $bIndK = max(0, kurus_yap($k['borc_indirim']));
        $bOdeK = max(0, kurus_yap($k['borc_odenen']));
        $bKalanK = max(0, $bTutarK - $bIndK - $bOdeK);
        $kalemler[] = [
            'id' => (int)$k['id'],
            'borc_id' => (int)$k['borc_id'],
            'donem_ay' => (string)$k['donem_ay'],
            'ay_adi' => (string)$k['ay_adi'],
            'tutar' => kurus_dan_tl(kurus_yap($k['tutar'])),
            'borc_tutar' => kurus_dan_tl($bTutarK),
            'borc_indirim' => kurus_dan_tl($bIndK),
            'borc_odenen' => kurus_dan_tl($bOdeK),
            'borc_kalan' => kurus_dan_tl($bKalanK),
            'borc_durum' => (string)$k['borc_durum'],
        ];
    }

    $ogrenciId = (int)$row['ogrenci_id'];
    $isletmeId = (int)$row['isletme_id'];
    $ozet = ogrenci_borc_ozetleri_getir([$ogrenciId])[$ogrenciId];
    $paraBirimi = (string)($row['isletme_para_birimi'] ?: '₺');
    $toplamTutar = kurus_dan_tl(kurus_yap($row['toplam_tutar']));
    $kalanBorc = kurus_dan_tl($ozet['kalan_borc_k']);
    $aylarOzet = implode(', ', array_column($kalemler, 'ay_adi'));

    $sablon = ayar_getir(
        'whatsapp_dekont_sablon',
        "Sayın {veli_ad}, {ogrenci_ad} isimli öğrencimizin {aylar} servis ücreti ödemesi alınmıştır.\nMakbuz No: {makbuz_no}\nÖdenen Tutar: {tutar}\nKalan Toplam Borç: {kalan_borc}\n{isletme_ad}",
        $isletmeId
    );
    $whatsappMesaj = whatsapp_mesaji($sablon, [
        'veli_ad' => (string)($row['veli_ad_soyad'] ?: 'Veli'),
        'ogrenci_ad' => (string)$row['ogrenci_ad_soyad'],
        'aylar' => $aylarOzet,
        'makbuz_no' => (string)$row['makbuz_no'],
        'tutar' => para_format($toplamTutar, $paraBirimi),
        'kalan_borc' => para_format($kalanBorc, $paraBirimi),
        'toplam_borc' => para_format(kurus_dan_tl($ozet['toplam_borc_k']), $paraBirimi),
        'toplam_odenen' => para_format(kurus_dan_tl($ozet['toplam_odenen_k']), $paraBirimi),
        'geciken_borc' => para_format(kurus_dan_tl($ozet['geciken_borc_k']), $paraBirimi),
        'iban' => (string)$row['isletme_iban'],
        'odeme_tarihi' => tarih_format((string)$row['odeme_tarihi']),
        'odeme_yontemi' => (string)$row['odeme_yontemi_ad'],
        'isletme_ad' => (string)$row['isletme_ad'],
    ]);

    return [
        'id' => (int)$row['id'],
        'isletme_id' => $isletmeId,
        'ogrenci_id' => $ogrenciId,
        'makbuz_no' => (string)$row['makbuz_no'],
        'toplam_tutar' => $toplamTutar,
        'odeme_yontemi_id' => $row['odeme_yontemi_id'] !== null ? (int)$row['odeme_yontemi_id'] : null,
        'odeme_yontemi_ad' => (string)$row['odeme_yontemi_ad'],
        'odeme_tarihi' => (string)$row['odeme_tarihi'],
        'odeme_tarihi_tr' => tarih_format((string)$row['odeme_tarihi']),
        'aciklama' => (string)$row['aciklama'],
        'iptal' => (int)$row['iptal'],
        'iptal_nedeni' => (string)$row['iptal_nedeni'],
        'iptal_tarihi' => $row['iptal_tarihi'],
        'iptal_eden_ad' => (string)($row['iptal_eden_ad'] ?? ''),
        'olusturan_ad' => (string)($row['olusturan_ad'] ?? ''),
        'olusturma_tarihi' => (string)$row['olusturma_tarihi'],
        'para_birimi' => $paraBirimi,
        'aylar_ozet' => $aylarOzet,
        'kalemler' => $kalemler,
        'isletme' => [
            'id' => $isletmeId,
            'ad' => (string)$row['isletme_ad'],
            'yetkili_ad' => (string)$row['isletme_yetkili_ad'],
            'telefon' => (string)$row['isletme_telefon'],
            'iban' => (string)$row['isletme_iban'],
            'banka_adi' => (string)$row['isletme_banka_adi'],
            'dekont_baslik' => (string)($row['isletme_dekont_baslik'] ?: $row['isletme_ad']),
            'dekont_alt_not' => (string)$row['isletme_dekont_alt_not'],
            'dekont_onek' => (string)$row['isletme_dekont_onek'],
            'para_birimi' => $paraBirimi,
        ],
        'ogrenci' => [
            'id' => $ogrenciId,
            'ad_soyad' => (string)$row['ogrenci_ad_soyad'],
            'telefon' => (string)$row['ogrenci_telefon'],
            'veli_ad_soyad' => (string)$row['veli_ad_soyad'],
            'veli_telefon' => (string)$row['veli_telefon'],
            'veli_whatsapp' => whatsapp_telefon((string)$row['veli_telefon']),
            'okul_adi' => (string)($row['okul_adi'] ?? ''),
            'guzergah_adi' => (string)($row['guzergah_adi'] ?? ''),
            'arac_adi' => (string)($row['arac_adi'] ?? ''),
        ],
        'ogrenci_toplam_borc' => kurus_dan_tl($ozet['toplam_borc_k']),
        'ogrenci_toplam_odenen' => kurus_dan_tl($ozet['toplam_odenen_k']),
        'ogrenci_kalan_borc' => $kalanBorc,
        'whatsapp_mesaj' => $whatsappMesaj,
    ];
}

function son_tahsilatlar(int $limit = 15, ?int $isletmeId = null, bool $iptalDahil = true): array
{
    $pdo = db();
    $limit = max(1, min(200, $limit));
    $kosullar = [];
    $params = [];

    $kullanici = aktif_kullanici();
    if ($kullanici !== null && !super_admin_mi($kullanici)) {
        $kosullar[] = 't.isletme_id = ?';
        $params[] = (int)($kullanici['isletme_id'] ?? -1);
    } elseif ($isletmeId !== null && $isletmeId > 0) {
        $kosullar[] = 't.isletme_id = ?';
        $params[] = $isletmeId;
    } elseif ($kullanici !== null) {
        $secili = aktif_isletme_id();
        if ($secili !== null && $secili > 0) {
            $kosullar[] = 't.isletme_id = ?';
            $params[] = $secili;
        }
    }

    if (!$iptalDahil) {
        $kosullar[] = 't.iptal = 0';
    }

    $where = $kosullar ? ('WHERE ' . implode(' AND ', $kosullar)) : '';
    $sql = "SELECT t.*,
                   o.ad_soyad AS ogrenci_ad_soyad,
                   o.veli_ad_soyad,
                   o.veli_telefon,
                   i.ad AS isletme_adi,
                   i.para_birimi,
                   ku.ad_soyad AS olusturan_ad
            FROM tahsilatlar t
            INNER JOIN ogrenciler o ON o.id = t.ogrenci_id
            INNER JOIN isletmeler i ON i.id = t.isletme_id
            LEFT JOIN kullanicilar ku ON ku.id = t.olusturan_kullanici_id
            {$where}
            ORDER BY t.odeme_tarihi DESC, t.id DESC
            LIMIT {$limit}";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $satirlar = $stmt->fetchAll();

    if (empty($satirlar)) {
        return [];
    }

    $ids = array_map(static fn($r) => (int)$r['id'], $satirlar);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $kalStmt = $pdo->prepare(
        "SELECT tk.tahsilat_id, b.donem_ay, b.ay_adi, tk.tutar
         FROM tahsilat_kalemleri tk
         INNER JOIN ogrenci_aylik_borclar b ON b.id = tk.borc_id
         WHERE tk.tahsilat_id IN ({$ph})
         ORDER BY b.donem_ay ASC"
    );
    $kalStmt->execute($ids);
    $ayMap = [];
    foreach ($kalStmt->fetchAll() as $k) {
        $ayMap[(int)$k['tahsilat_id']][] = (string)$k['ay_adi'];
    }

    foreach ($satirlar as &$s) {
        $tid = (int)$s['id'];
        $s['id'] = $tid;
        $s['isletme_id'] = (int)$s['isletme_id'];
        $s['ogrenci_id'] = (int)$s['ogrenci_id'];
        $s['toplam_tutar'] = kurus_dan_tl(kurus_yap($s['toplam_tutar']));
        $s['odeme_yontemi_id'] = $s['odeme_yontemi_id'] !== null ? (int)$s['odeme_yontemi_id'] : null;
        $s['iptal'] = (int)$s['iptal'];
        $s['para_birimi'] = (string)($s['para_birimi'] ?: '₺');
        $s['odeme_tarihi_tr'] = tarih_format((string)$s['odeme_tarihi']);
        $s['veli_whatsapp'] = whatsapp_telefon((string)($s['veli_telefon'] ?? ''));
        $s['aylar_ozet'] = implode(', ', $ayMap[$tid] ?? []);
    }
    unset($s);

    return $satirlar;
}
