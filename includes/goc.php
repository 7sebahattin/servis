<?php
declare(strict_types=1);

/**
 * Otomatik şema göç (migration) ve başlangıç dinamik tanım yöneticisi.
 * MySQL 8 ve SQLite 3 üzerinde güvenle ve tekrar çalıştırılabilir (idempotent) çalışır.
 *
 * NOT: Burada ASLA varsayılan kullanıcı veya şifre oluşturulmaz.
 * İlk Süper Yönetici hesabı ve ilk işletme yalnızca `kurulum.php` üzerinden tanımlanır.
 */

function goc_sema_tablosu_hazirla(PDO $pdo): void
{
    if (db_is_sqlite()) {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS semalar_goc (
                surum TEXT PRIMARY KEY,
                uygulama_tarihi TEXT NOT NULL
            )'
        );
    } else {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `semalar_goc` (
                `surum` VARCHAR(60) NOT NULL,
                `uygulama_tarihi` DATETIME NOT NULL,
                PRIMARY KEY (`surum`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci'
        );
    }
}

function goc_uygulanan_surumler(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT surum FROM semalar_goc ORDER BY surum ASC');
    return $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
}

function goc_surum_isaretle(PDO $pdo, string $surum): void
{
    $sql = db_is_sqlite()
        ? 'INSERT OR IGNORE INTO semalar_goc (surum, uygulama_tarihi) VALUES (?, ?)'
        : 'INSERT IGNORE INTO semalar_goc (surum, uygulama_tarihi) VALUES (?, ?)';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$surum, db_now()]);
}

function goc_001_ilk_sema(PDO $pdo): void
{
    if (db_is_sqlite()) {
        $ifadeler = [
            'CREATE TABLE IF NOT EXISTS isletmeler (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                ad TEXT NOT NULL,
                yetkili_ad TEXT NOT NULL DEFAULT \'\',
                telefon TEXT NOT NULL DEFAULT \'\',
                iban TEXT NOT NULL DEFAULT \'\',
                banka_adi TEXT NOT NULL DEFAULT \'\',
                dekont_baslik TEXT NOT NULL DEFAULT \'\',
                dekont_alt_not TEXT NOT NULL DEFAULT \'Ödemeniz için teşekkür ederiz.\',
                dekont_onek TEXT NOT NULL DEFAULT \'SRV\',
                para_birimi TEXT NOT NULL DEFAULT \'₺\',
                aktif INTEGER NOT NULL DEFAULT 1,
                olusturma_tarihi TEXT NOT NULL,
                guncelleme_tarihi TEXT NOT NULL
            )',
            'CREATE INDEX IF NOT EXISTS idx_isletmeler_aktif ON isletmeler (aktif)',

            'CREATE TABLE IF NOT EXISTS roller (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kod TEXT NOT NULL UNIQUE,
                ad TEXT NOT NULL,
                aciklama TEXT NOT NULL DEFAULT \'\',
                tum_isletmeler INTEGER NOT NULL DEFAULT 0,
                sistem_rolu INTEGER NOT NULL DEFAULT 0,
                yetkiler_json TEXT NOT NULL,
                aktif INTEGER NOT NULL DEFAULT 1,
                sira INTEGER NOT NULL DEFAULT 0,
                olusturma_tarihi TEXT NOT NULL
            )',
            'CREATE INDEX IF NOT EXISTS idx_roller_aktif_sira ON roller (aktif, sira)',

            'CREATE TABLE IF NOT EXISTS kullanicilar (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                isletme_id INTEGER NULL,
                rol_id INTEGER NOT NULL,
                kullanici_adi TEXT NOT NULL UNIQUE,
                sifre_hash TEXT NOT NULL,
                ad_soyad TEXT NOT NULL,
                telefon TEXT NOT NULL DEFAULT \'\',
                aktif INTEGER NOT NULL DEFAULT 1,
                son_giris_tarihi TEXT NULL,
                son_giris_ip TEXT NOT NULL DEFAULT \'\',
                olusturma_tarihi TEXT NOT NULL,
                guncelleme_tarihi TEXT NOT NULL,
                FOREIGN KEY (isletme_id) REFERENCES isletmeler (id) ON DELETE SET NULL ON UPDATE CASCADE,
                FOREIGN KEY (rol_id) REFERENCES roller (id) ON DELETE RESTRICT ON UPDATE CASCADE
            )',
            'CREATE INDEX IF NOT EXISTS idx_kullanicilar_isletme ON kullanicilar (isletme_id)',
            'CREATE INDEX IF NOT EXISTS idx_kullanicilar_rol ON kullanicilar (rol_id)',
            'CREATE INDEX IF NOT EXISTS idx_kullanicilar_aktif ON kullanicilar (aktif)',

            'CREATE TABLE IF NOT EXISTS tanimlar (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                isletme_id INTEGER NOT NULL DEFAULT 0,
                tip TEXT NOT NULL,
                kod TEXT NOT NULL DEFAULT \'\',
                ad TEXT NOT NULL,
                deger_json TEXT NULL,
                sira INTEGER NOT NULL DEFAULT 0,
                aktif INTEGER NOT NULL DEFAULT 1,
                olusturma_tarihi TEXT NOT NULL
            )',
            'CREATE INDEX IF NOT EXISTS idx_tanimlar_tip_isletme ON tanimlar (tip, isletme_id, aktif, sira)',

            'CREATE TABLE IF NOT EXISTS sistem_ayarlari (
                anahtar TEXT NOT NULL,
                isletme_id INTEGER NOT NULL DEFAULT 0,
                deger TEXT NULL,
                aciklama TEXT NOT NULL DEFAULT \'\',
                guncelleme_tarihi TEXT NOT NULL,
                PRIMARY KEY (anahtar, isletme_id)
            )',

            'CREATE TABLE IF NOT EXISTS ogrenciler (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                isletme_id INTEGER NOT NULL,
                olusturan_kullanici_id INTEGER NULL,
                ad_soyad TEXT NOT NULL,
                telefon TEXT NOT NULL DEFAULT \'\',
                aylik_ucret NUMERIC NOT NULL DEFAULT 0,
                donem_baslangic TEXT NOT NULL,
                donem_bitis TEXT NOT NULL,
                veli_ad_soyad TEXT NOT NULL DEFAULT \'\',
                veli_telefon TEXT NOT NULL DEFAULT \'\',
                okul_id INTEGER NULL,
                guzergah_id INTEGER NULL,
                arac_id INTEGER NULL,
                adres TEXT NOT NULL DEFAULT \'\',
                notlar TEXT NULL,
                aktif INTEGER NOT NULL DEFAULT 1,
                olusturma_tarihi TEXT NOT NULL,
                guncelleme_tarihi TEXT NOT NULL,
                FOREIGN KEY (isletme_id) REFERENCES isletmeler (id) ON DELETE RESTRICT ON UPDATE CASCADE,
                FOREIGN KEY (olusturan_kullanici_id) REFERENCES kullanicilar (id) ON DELETE SET NULL ON UPDATE CASCADE,
                FOREIGN KEY (okul_id) REFERENCES tanimlar (id) ON DELETE SET NULL ON UPDATE CASCADE,
                FOREIGN KEY (guzergah_id) REFERENCES tanimlar (id) ON DELETE SET NULL ON UPDATE CASCADE,
                FOREIGN KEY (arac_id) REFERENCES tanimlar (id) ON DELETE SET NULL ON UPDATE CASCADE
            )',
            'CREATE INDEX IF NOT EXISTS idx_ogrenciler_isletme_aktif ON ogrenciler (isletme_id, aktif)',
            'CREATE INDEX IF NOT EXISTS idx_ogrenciler_okul ON ogrenciler (okul_id)',
            'CREATE INDEX IF NOT EXISTS idx_ogrenciler_guzergah ON ogrenciler (guzergah_id)',
            'CREATE INDEX IF NOT EXISTS idx_ogrenciler_arac ON ogrenciler (arac_id)',
            'CREATE INDEX IF NOT EXISTS idx_ogrenciler_ad ON ogrenciler (ad_soyad)',

            'CREATE TABLE IF NOT EXISTS ogrenci_aylik_borclar (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                isletme_id INTEGER NOT NULL,
                ogrenci_id INTEGER NOT NULL,
                donem_ay TEXT NOT NULL,
                ay_adi TEXT NOT NULL,
                tutar NUMERIC NOT NULL DEFAULT 0,
                indirim NUMERIC NOT NULL DEFAULT 0,
                odenen NUMERIC NOT NULL DEFAULT 0,
                durum TEXT NOT NULL DEFAULT \'bekliyor\',
                aciklama TEXT NOT NULL DEFAULT \'\',
                olusturma_tarihi TEXT NOT NULL,
                guncelleme_tarihi TEXT NOT NULL,
                UNIQUE (ogrenci_id, donem_ay),
                FOREIGN KEY (isletme_id) REFERENCES isletmeler (id) ON DELETE RESTRICT ON UPDATE CASCADE,
                FOREIGN KEY (ogrenci_id) REFERENCES ogrenciler (id) ON DELETE CASCADE ON UPDATE CASCADE
            )',
            'CREATE INDEX IF NOT EXISTS idx_borclar_isletme_ay_durum ON ogrenci_aylik_borclar (isletme_id, donem_ay, durum)',
            'CREATE INDEX IF NOT EXISTS idx_borclar_durum ON ogrenci_aylik_borclar (durum)',

            'CREATE TABLE IF NOT EXISTS tahsilatlar (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                isletme_id INTEGER NOT NULL,
                ogrenci_id INTEGER NOT NULL,
                makbuz_no TEXT NOT NULL UNIQUE,
                toplam_tutar NUMERIC NOT NULL,
                odeme_yontemi_id INTEGER NULL,
                odeme_yontemi_ad TEXT NOT NULL DEFAULT \'\',
                odeme_tarihi TEXT NOT NULL,
                aciklama TEXT NOT NULL DEFAULT \'\',
                iptal INTEGER NOT NULL DEFAULT 0,
                iptal_nedeni TEXT NOT NULL DEFAULT \'\',
                iptal_tarihi TEXT NULL,
                iptal_eden_id INTEGER NULL,
                olusturan_kullanici_id INTEGER NULL,
                olusturma_tarihi TEXT NOT NULL,
                FOREIGN KEY (isletme_id) REFERENCES isletmeler (id) ON DELETE RESTRICT ON UPDATE CASCADE,
                FOREIGN KEY (ogrenci_id) REFERENCES ogrenciler (id) ON DELETE RESTRICT ON UPDATE CASCADE,
                FOREIGN KEY (odeme_yontemi_id) REFERENCES tanimlar (id) ON DELETE SET NULL ON UPDATE CASCADE,
                FOREIGN KEY (iptal_eden_id) REFERENCES kullanicilar (id) ON DELETE SET NULL ON UPDATE CASCADE,
                FOREIGN KEY (olusturan_kullanici_id) REFERENCES kullanicilar (id) ON DELETE SET NULL ON UPDATE CASCADE
            )',
            'CREATE INDEX IF NOT EXISTS idx_tahsilatlar_isletme_tarih ON tahsilatlar (isletme_id, odeme_tarihi, iptal)',
            'CREATE INDEX IF NOT EXISTS idx_tahsilatlar_ogrenci ON tahsilatlar (ogrenci_id, iptal)',
            'CREATE INDEX IF NOT EXISTS idx_tahsilatlar_odeme_yontemi ON tahsilatlar (odeme_yontemi_id)',

            'CREATE TABLE IF NOT EXISTS tahsilat_kalemleri (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                tahsilat_id INTEGER NOT NULL,
                borc_id INTEGER NOT NULL,
                tutar NUMERIC NOT NULL,
                FOREIGN KEY (tahsilat_id) REFERENCES tahsilatlar (id) ON DELETE CASCADE ON UPDATE CASCADE,
                FOREIGN KEY (borc_id) REFERENCES ogrenci_aylik_borclar (id) ON DELETE RESTRICT ON UPDATE CASCADE
            )',
            'CREATE INDEX IF NOT EXISTS idx_kalemler_tahsilat ON tahsilat_kalemleri (tahsilat_id)',
            'CREATE INDEX IF NOT EXISTS idx_kalemler_borc ON tahsilat_kalemleri (borc_id)',

            'CREATE TABLE IF NOT EXISTS denetim_kayitlari (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                isletme_id INTEGER NULL,
                kullanici_id INTEGER NULL,
                kullanici_adi TEXT NOT NULL DEFAULT \'\',
                islem TEXT NOT NULL,
                hedef_tablo TEXT NOT NULL DEFAULT \'\',
                hedef_id INTEGER NULL,
                detay_json TEXT NULL,
                ip_adresi TEXT NOT NULL DEFAULT \'\',
                olusturma_tarihi TEXT NOT NULL
            )',
            'CREATE INDEX IF NOT EXISTS idx_denetim_isletme_tarih ON denetim_kayitlari (isletme_id, olusturma_tarihi)',
            'CREATE INDEX IF NOT EXISTS idx_denetim_islem ON denetim_kayitlari (islem)',
            'CREATE INDEX IF NOT EXISTS idx_denetim_kullanici ON denetim_kayitlari (kullanici_id)',
        ];

        foreach ($ifadeler as $sql) {
            $pdo->exec($sql);
        }
        return;
    }

    // MySQL: semalar/001_ilk_sema.sql dosyasını kaynak olarak çalıştır
    $sqlDosya = dirname(__DIR__) . '/semalar/001_ilk_sema.sql';
    if (!is_file($sqlDosya)) {
        throw new RuntimeException('Şema dosyası bulunamadı: semalar/001_ilk_sema.sql');
    }

    $icerik = (string)file_get_contents($sqlDosya);
    $satirlar = preg_split('/\R/', $icerik) ?: [];
    $temiz = [];
    foreach ($satirlar as $satir) {
        $trim = ltrim($satir);
        if ($trim === '' || str_starts_with($trim, '--')) {
            continue;
        }
        $temiz[] = $satir;
    }

    $parcalar = explode(';', implode("\n", $temiz));
    foreach ($parcalar as $sorgu) {
        $sorgu = trim($sorgu);
        if ($sorgu !== '') {
            $pdo->exec($sorgu);
        }
    }
}

function goc_002_baslangic_tanimlari(PDO $pdo): void
{
    $simdi = db_now();
    $insertIgnore = db_is_sqlite() ? 'INSERT OR IGNORE' : 'INSERT IGNORE';

    // Temel roller (yetkileri Süper Yönetici Tanımlamalar ekranından düzenleyebilir)
    $roller = [
        [
            'kod' => 'super_admin',
            'ad' => 'Süper Yönetici',
            'aciklama' => 'Tüm işletmeler, roller, kullanıcılar ve sistem tanımları üzerinde tam yetkili rol.',
            'tum_isletmeler' => 1,
            'sistem_rolu' => 1,
            'yetkiler' => [
                'ogrenci_gor', 'ogrenci_ekle', 'ogrenci_duzenle', 'ogrenci_sil',
                'tahsilat_gor', 'tahsilat_ekle', 'tahsilat_iptal', 'borc_duzenle',
                'ozet_gor', 'rapor_gor', 'whatsapp_paylas',
                'kullanici_yonet', 'tanim_yonet', 'isletme_yonet', 'denetim_gor',
            ],
            'sira' => 1,
        ],
        [
            'kod' => 'isletme_yoneticisi',
            'ad' => 'İşletme Yöneticisi',
            'aciklama' => 'Kendi işletmesinin öğrencilerini, tahsilatlarını, raporlarını, tanımlarını ve kullanıcılarını yönetir.',
            'tum_isletmeler' => 0,
            'sistem_rolu' => 1,
            'yetkiler' => [
                'ogrenci_gor', 'ogrenci_ekle', 'ogrenci_duzenle', 'ogrenci_sil',
                'tahsilat_gor', 'tahsilat_ekle', 'tahsilat_iptal', 'borc_duzenle',
                'ozet_gor', 'rapor_gor', 'whatsapp_paylas',
                'kullanici_yonet', 'tanim_yonet', 'denetim_gor',
            ],
            'sira' => 2,
        ],
        [
            'kod' => 'muhasebe',
            'ad' => 'Muhasebe',
            'aciklama' => 'Öğrenci borçlarını, tahsilatları, indirimleri ve alacak raporlarını yönetir.',
            'tum_isletmeler' => 0,
            'sistem_rolu' => 0,
            'yetkiler' => [
                'ogrenci_gor',
                'tahsilat_gor', 'tahsilat_ekle', 'tahsilat_iptal', 'borc_duzenle',
                'ozet_gor', 'rapor_gor', 'whatsapp_paylas',
            ],
            'sira' => 3,
        ],
        [
            'kod' => 'sofor',
            'ad' => 'Şoför',
            'aciklama' => 'Kendi işletmesinin öğrencilerini görüntüler, tahsilat alır ve dekont paylaşır.',
            'tum_isletmeler' => 0,
            'sistem_rolu' => 0,
            'yetkiler' => [
                'ogrenci_gor',
                'tahsilat_gor', 'tahsilat_ekle', 'whatsapp_paylas',
            ],
            'sira' => 4,
        ],
    ];

    $stmtRol = $pdo->prepare(
        $insertIgnore . ' INTO roller (kod, ad, aciklama, tum_isletmeler, sistem_rolu, yetkiler_json, aktif, sira, olusturma_tarihi)
         VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)'
    );
    foreach ($roller as $rol) {
        $stmtRol->execute([
            $rol['kod'],
            $rol['ad'],
            $rol['aciklama'],
            $rol['tum_isletmeler'],
            $rol['sistem_rolu'],
            json_encode($rol['yetkiler'], JSON_UNESCAPED_UNICODE),
            $rol['sira'],
            $simdi,
        ]);
    }

    // Başlangıç genel tanımları (tanimlar boşsa ekle; Süper Yönetici sonradan düzenleyip silebilir)
    $tanimSayisi = (int)$pdo->query('SELECT COUNT(*) FROM tanimlar')->fetchColumn();
    if ($tanimSayisi === 0) {
        $tanimlar = [
            ['tip' => 'odeme_yontemi', 'kod' => 'nakit', 'ad' => 'Nakit', 'deger_json' => null, 'sira' => 1],
            ['tip' => 'odeme_yontemi', 'kod' => 'havale_eft', 'ad' => 'Havale / EFT', 'deger_json' => null, 'sira' => 2],
            ['tip' => 'odeme_yontemi', 'kod' => 'kredi_karti', 'ad' => 'Kredi Kartı', 'deger_json' => null, 'sira' => 3],
            [
                'tip' => 'donem_sablonu',
                'kod' => '2026_2027',
                'ad' => '2026-2027 Eğitim Dönemi',
                'deger_json' => json_encode(['baslangic' => '2026-09-01', 'bitis' => '2027-06-30'], JSON_UNESCAPED_UNICODE),
                'sira' => 1,
            ],
            [
                'tip' => 'donem_sablonu',
                'kod' => '2025_2026',
                'ad' => '2025-2026 Eğitim Dönemi',
                'deger_json' => json_encode(['baslangic' => '2025-09-01', 'bitis' => '2026-06-30'], JSON_UNESCAPED_UNICODE),
                'sira' => 2,
            ],
        ];

        $stmtTanim = $pdo->prepare(
            'INSERT INTO tanimlar (isletme_id, tip, kod, ad, deger_json, sira, aktif, olusturma_tarihi)
             VALUES (0, ?, ?, ?, ?, ?, 1, ?)'
        );
        foreach ($tanimlar as $t) {
            $stmtTanim->execute([$t['tip'], $t['kod'], $t['ad'], $t['deger_json'], $t['sira'], $simdi]);
        }
    }

    // Başlangıç sistem ayarları
    $ayarlar = [
        [
            'anahtar' => 'uygulama_adi',
            'deger' => 'Servis Takip',
            'aciklama' => 'Üst başlıkta ve giriş ekranında görünen uygulama adı',
        ],
        [
            'anahtar' => 'varsayilan_donem_baslangic',
            'deger' => '2026-09-01',
            'aciklama' => 'Yeni öğrenci kaydında varsayılan dönem başlangıç tarihi (YYYY-AA-GG)',
        ],
        [
            'anahtar' => 'varsayilan_donem_bitis',
            'deger' => '2027-06-30',
            'aciklama' => 'Yeni öğrenci kaydında varsayılan dönem bitiş tarihi (YYYY-AA-GG)',
        ],
        [
            'anahtar' => 'varsayilan_para_birimi',
            'deger' => '₺',
            'aciklama' => 'Varsayılan para birimi simgesi',
        ],
        [
            'anahtar' => 'whatsapp_dekont_sablon',
            'deger' => "Sayın {veli_ad}, {ogrenci_ad} isimli öğrencimizin {aylar} servis ücreti ödemesi alınmıştır.\nMakbuz No: {makbuz_no}\nÖdenen Tutar: {tutar}\nKalan Toplam Borç: {kalan_borc}\nÖdemeniz için teşekkür ederiz.\n{isletme_ad}",
            'aciklama' => 'WhatsApp tahsilat dekont mesaj şablonu',
        ],
        [
            'anahtar' => 'whatsapp_hatirlatma_sablon',
            'deger' => "Sayın {veli_ad}, {ogrenci_ad} isimli öğrencimizin {isletme_ad} servis ücretine ait güncel kalan borcu {kalan_borc} tutarındadır. Ödeme bilgilerinizi rica eder, iyi günler dileriz.",
            'aciklama' => 'WhatsApp borç hatırlatma mesaj şablonu',
        ],
        [
            'anahtar' => 'whatsapp_rapor_sablon',
            'deger' => "Sayın {veli_ad}, {ogrenci_ad} isimli öğrencimizin güncel servis ödeme ve alacak dökümü ektedir.\nToplam Borç: {toplam_borc}\nÖdenen: {toplam_odenen}\nKalan Borç: {kalan_borc}\n{isletme_ad}",
            'aciklama' => 'WhatsApp öğrenci alacak raporu mesaj şablonu',
        ],
    ];

    $stmtAyar = $pdo->prepare(
        $insertIgnore . ' INTO sistem_ayarlari (anahtar, isletme_id, deger, aciklama, guncelleme_tarihi)
         VALUES (?, 0, ?, ?, ?)'
    );
    foreach ($ayarlar as $a) {
        $stmtAyar->execute([$a['anahtar'], $a['deger'], $a['aciklama'], $simdi]);
    }
}

function goc_003_makbuz_sayaclari(PDO $pdo): void
{
    $pdo->exec(
        db_is_sqlite()
            ? 'CREATE TABLE IF NOT EXISTS makbuz_sayaclari (
                seri TEXT PRIMARY KEY,
                son_no INTEGER NOT NULL
            )'
            : 'CREATE TABLE IF NOT EXISTS `makbuz_sayaclari` (
                `seri` VARCHAR(40) NOT NULL,
                `son_no` INT UNSIGNED NOT NULL,
                PRIMARY KEY (`seri`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci'
    );
}

/** Sütun yoksa ekler; yeni eklendiyse true döner. */
function goc_sutun_ekle(PDO $pdo, string $tablo, string $sutun, string $sqliteTip, string $mysqlTip): bool
{
    if (db_is_sqlite()) {
        $mevcut = array_column($pdo->query("PRAGMA table_info({$tablo})")->fetchAll(), 'name');
        if (in_array($sutun, $mevcut, true)) {
            return false;
        }
        $pdo->exec("ALTER TABLE {$tablo} ADD COLUMN {$sutun} {$sqliteTip}");
        return true;
    }

    $chk = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $chk->execute([$tablo, $sutun]);
    if ((int)$chk->fetchColumn() > 0) {
        return false;
    }
    try {
        $pdo->exec("ALTER TABLE `{$tablo}` ADD COLUMN `{$sutun}` {$mysqlTip}");
    } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) === 1060) {
            return false; // Aynı anda gelen başka bir istek sütunu eklemiş
        }
        throw $e;
    }
    return true;
}

/**
 * oto_pasif : ayı sistem kapattı (öğrenci pasife alındı / dönem dışı kaldı); öğrenci aktif olunca açılır.
 * ozel_tutar: ayın tutarı elle girildi; öğrenci ücreti değişince korunur.
 */
function goc_004_borc_isaretleri(PDO $pdo): void
{
    goc_sutun_ekle($pdo, 'ogrenci_aylik_borclar', 'oto_pasif', 'INTEGER NOT NULL DEFAULT 0', 'TINYINT(1) NOT NULL DEFAULT 0');
    if (goc_sutun_ekle($pdo, 'ogrenci_aylik_borclar', 'ozel_tutar', 'INTEGER NOT NULL DEFAULT 0', 'TINYINT(1) NOT NULL DEFAULT 0')) {
        // Mevcut kayıtlarda öğrencinin ücretinden farklı aylar özel tutar sayılır ve korunur
        $pdo->exec(
            'UPDATE ogrenci_aylik_borclar SET ozel_tutar = 1
             WHERE tutar <> (SELECT o.aylik_ucret FROM ogrenciler o WHERE o.id = ogrenci_aylik_borclar.ogrenci_id)'
        );
    }
}

/** istek_anahtari: aynı tahsilat isteği yeniden gelirse ikinci makbuz kesilmez. */
function goc_005_tahsilat_istek_anahtari(PDO $pdo): void
{
    goc_sutun_ekle($pdo, 'tahsilatlar', 'istek_anahtari', 'TEXT NULL', 'VARCHAR(64) NULL');
    if (db_is_sqlite()) {
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_tahsilat_istek ON tahsilatlar (ogrenci_id, istek_anahtari)');
        return;
    }
    try {
        $pdo->exec('CREATE UNIQUE INDEX `uq_tahsilat_istek` ON `tahsilatlar` (`ogrenci_id`, `istek_anahtari`)');
    } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) !== 1061) { // 1061: indeks zaten var
            throw $e;
        }
    }
}

function goc_listesi(): array
{
    return [
        '001_ilk_sema' => 'goc_001_ilk_sema',
        '002_baslangic_tanimlari' => 'goc_002_baslangic_tanimlari',
        '003_makbuz_sayaclari' => 'goc_003_makbuz_sayaclari',
        '004_borc_isaretleri' => 'goc_004_borc_isaretleri',
        '005_tahsilat_istek_anahtari' => 'goc_005_tahsilat_istek_anahtari',
    ];
}

function goc_gerekli_mi(): bool
{
    try {
        if (!db_tablo_var_mi('semalar_goc') || !db_tablo_var_mi('kullanicilar')) {
            return true;
        }
        $uygulanan = goc_uygulanan_surumler(db());
        foreach (array_keys(goc_listesi()) as $surum) {
            if (!in_array($surum, $uygulanan, true)) {
                return true;
            }
        }
        return false;
    } catch (Throwable) {
        return true;
    }
}

function goc_calistir(bool $zorla = false): array
{
    $pdo = db();
    goc_sema_tablosu_hazirla($pdo);

    $uygulanan = $zorla ? [] : goc_uygulanan_surumler($pdo);
    $sonuc = [
        'surucu' => db_driver(),
        'uygulanan' => [],
        'atlanan' => [],
        'hatalar' => [],
    ];

    foreach (goc_listesi() as $surum => $fonksiyon) {
        if (!$zorla && in_array($surum, $uygulanan, true)) {
            $sonuc['atlanan'][] = $surum;
            continue;
        }

        try {
            $fonksiyon($pdo);
            goc_surum_isaretle($pdo, $surum);
            $sonuc['uygulanan'][] = $surum;
        } catch (Throwable $e) {
            $sonuc['hatalar'][] = [
                'surum' => $surum,
                'hata' => $e->getMessage(),
            ];
            throw $e;
        }
    }

    return $sonuc;
}
