-- Okul Servisi Öğrenci & Tahsilat Takip Sistemi (servis.scai.tr)
-- İlk Veritabanı Şeması (MySQL 8 / InnoDB / utf8mb4_turkish_ci)
-- Sürüm: 001_ilk_sema

SET NAMES utf8mb4 COLLATE utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS `isletmeler` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `ad` VARCHAR(150) NOT NULL,
    `yetkili_ad` VARCHAR(120) NOT NULL DEFAULT '',
    `telefon` VARCHAR(30) NOT NULL DEFAULT '',
    `iban` VARCHAR(50) NOT NULL DEFAULT '',
    `banka_adi` VARCHAR(100) NOT NULL DEFAULT '',
    `dekont_baslik` VARCHAR(150) NOT NULL DEFAULT '',
    `dekont_alt_not` VARCHAR(255) NOT NULL DEFAULT 'Ödemeniz için teşekkür ederiz.',
    `dekont_onek` VARCHAR(16) NOT NULL DEFAULT 'SRV',
    `para_birimi` VARCHAR(10) NOT NULL DEFAULT '₺',
    `aktif` TINYINT(1) NOT NULL DEFAULT 1,
    `olusturma_tarihi` DATETIME NOT NULL,
    `guncelleme_tarihi` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_isletmeler_aktif` (`aktif`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS `roller` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `kod` VARCHAR(50) NOT NULL,
    `ad` VARCHAR(100) NOT NULL,
    `aciklama` VARCHAR(255) NOT NULL DEFAULT '',
    `tum_isletmeler` TINYINT(1) NOT NULL DEFAULT 0,
    `sistem_rolu` TINYINT(1) NOT NULL DEFAULT 0,
    `yetkiler_json` TEXT NOT NULL,
    `aktif` TINYINT(1) NOT NULL DEFAULT 1,
    `sira` INT NOT NULL DEFAULT 0,
    `olusturma_tarihi` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_roller_kod` (`kod`),
    KEY `idx_roller_aktif_sira` (`aktif`, `sira`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS `kullanicilar` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `isletme_id` INT NULL,
    `rol_id` INT NOT NULL,
    `kullanici_adi` VARCHAR(60) NOT NULL,
    `sifre_hash` VARCHAR(255) NOT NULL,
    `ad_soyad` VARCHAR(120) NOT NULL,
    `telefon` VARCHAR(30) NOT NULL DEFAULT '',
    `aktif` TINYINT(1) NOT NULL DEFAULT 1,
    `son_giris_tarihi` DATETIME NULL,
    `son_giris_ip` VARCHAR(45) NOT NULL DEFAULT '',
    `olusturma_tarihi` DATETIME NOT NULL,
    `guncelleme_tarihi` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_kullanicilar_kullanici_adi` (`kullanici_adi`),
    KEY `idx_kullanicilar_isletme` (`isletme_id`),
    KEY `idx_kullanicilar_rol` (`rol_id`),
    KEY `idx_kullanicilar_aktif` (`aktif`),
    CONSTRAINT `fk_kullanicilar_isletme` FOREIGN KEY (`isletme_id`) REFERENCES `isletmeler` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_kullanicilar_rol` FOREIGN KEY (`rol_id`) REFERENCES `roller` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS `tanimlar` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `isletme_id` INT NOT NULL DEFAULT 0,
    `tip` VARCHAR(40) NOT NULL,
    `kod` VARCHAR(60) NOT NULL DEFAULT '',
    `ad` VARCHAR(150) NOT NULL,
    `deger_json` TEXT NULL,
    `sira` INT NOT NULL DEFAULT 0,
    `aktif` TINYINT(1) NOT NULL DEFAULT 1,
    `olusturma_tarihi` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_tanimlar_tip_isletme` (`tip`, `isletme_id`, `aktif`, `sira`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS `sistem_ayarlari` (
    `anahtar` VARCHAR(80) NOT NULL,
    `isletme_id` INT NOT NULL DEFAULT 0,
    `deger` TEXT NULL,
    `aciklama` VARCHAR(255) NOT NULL DEFAULT '',
    `guncelleme_tarihi` DATETIME NOT NULL,
    PRIMARY KEY (`anahtar`, `isletme_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS `ogrenciler` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `isletme_id` INT NOT NULL,
    `olusturan_kullanici_id` INT NULL,
    `ad_soyad` VARCHAR(150) NOT NULL,
    `telefon` VARCHAR(30) NOT NULL DEFAULT '',
    `aylik_ucret` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `donem_baslangic` DATE NOT NULL,
    `donem_bitis` DATE NOT NULL,
    `veli_ad_soyad` VARCHAR(150) NOT NULL DEFAULT '',
    `veli_telefon` VARCHAR(30) NOT NULL DEFAULT '',
    `okul_id` INT NULL,
    `guzergah_id` INT NULL,
    `arac_id` INT NULL,
    `adres` VARCHAR(255) NOT NULL DEFAULT '',
    `notlar` TEXT NULL,
    `aktif` TINYINT(1) NOT NULL DEFAULT 1,
    `olusturma_tarihi` DATETIME NOT NULL,
    `guncelleme_tarihi` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_ogrenciler_isletme_aktif` (`isletme_id`, `aktif`),
    KEY `idx_ogrenciler_okul` (`okul_id`),
    KEY `idx_ogrenciler_guzergah` (`guzergah_id`),
    KEY `idx_ogrenciler_arac` (`arac_id`),
    KEY `idx_ogrenciler_ad` (`ad_soyad`),
    CONSTRAINT `fk_ogrenciler_isletme` FOREIGN KEY (`isletme_id`) REFERENCES `isletmeler` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_ogrenciler_olusturan` FOREIGN KEY (`olusturan_kullanici_id`) REFERENCES `kullanicilar` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_ogrenciler_okul` FOREIGN KEY (`okul_id`) REFERENCES `tanimlar` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_ogrenciler_guzergah` FOREIGN KEY (`guzergah_id`) REFERENCES `tanimlar` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_ogrenciler_arac` FOREIGN KEY (`arac_id`) REFERENCES `tanimlar` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS `ogrenci_aylik_borclar` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `isletme_id` INT NOT NULL,
    `ogrenci_id` INT NOT NULL,
    `donem_ay` VARCHAR(7) NOT NULL,
    `ay_adi` VARCHAR(40) NOT NULL,
    `tutar` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `indirim` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `odenen` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `durum` VARCHAR(20) NOT NULL DEFAULT 'bekliyor',
    `aciklama` VARCHAR(255) NOT NULL DEFAULT '',
    `olusturma_tarihi` DATETIME NOT NULL,
    `guncelleme_tarihi` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_borclar_ogrenci_ay` (`ogrenci_id`, `donem_ay`),
    KEY `idx_borclar_isletme_ay_durum` (`isletme_id`, `donem_ay`, `durum`),
    KEY `idx_borclar_durum` (`durum`),
    CONSTRAINT `fk_borclar_isletme` FOREIGN KEY (`isletme_id`) REFERENCES `isletmeler` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_borclar_ogrenci` FOREIGN KEY (`ogrenci_id`) REFERENCES `ogrenciler` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS `tahsilatlar` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `isletme_id` INT NOT NULL,
    `ogrenci_id` INT NOT NULL,
    `makbuz_no` VARCHAR(40) NOT NULL,
    `toplam_tutar` DECIMAL(10,2) NOT NULL,
    `odeme_yontemi_id` INT NULL,
    `odeme_yontemi_ad` VARCHAR(80) NOT NULL DEFAULT '',
    `odeme_tarihi` DATE NOT NULL,
    `aciklama` VARCHAR(255) NOT NULL DEFAULT '',
    `iptal` TINYINT(1) NOT NULL DEFAULT 0,
    `iptal_nedeni` VARCHAR(255) NOT NULL DEFAULT '',
    `iptal_tarihi` DATETIME NULL,
    `iptal_eden_id` INT NULL,
    `olusturan_kullanici_id` INT NULL,
    `olusturma_tarihi` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_tahsilatlar_makbuz_no` (`makbuz_no`),
    KEY `idx_tahsilatlar_isletme_tarih` (`isletme_id`, `odeme_tarihi`, `iptal`),
    KEY `idx_tahsilatlar_ogrenci` (`ogrenci_id`, `iptal`),
    KEY `idx_tahsilatlar_odeme_yontemi` (`odeme_yontemi_id`),
    CONSTRAINT `fk_tahsilatlar_isletme` FOREIGN KEY (`isletme_id`) REFERENCES `isletmeler` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_tahsilatlar_ogrenci` FOREIGN KEY (`ogrenci_id`) REFERENCES `ogrenciler` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_tahsilatlar_yontem` FOREIGN KEY (`odeme_yontemi_id`) REFERENCES `tanimlar` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_tahsilatlar_iptal_eden` FOREIGN KEY (`iptal_eden_id`) REFERENCES `kullanicilar` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_tahsilatlar_olusturan` FOREIGN KEY (`olusturan_kullanici_id`) REFERENCES `kullanicilar` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS `tahsilat_kalemleri` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `tahsilat_id` INT NOT NULL,
    `borc_id` INT NOT NULL,
    `tutar` DECIMAL(10,2) NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_kalemler_tahsilat` (`tahsilat_id`),
    KEY `idx_kalemler_borc` (`borc_id`),
    CONSTRAINT `fk_kalemler_tahsilat` FOREIGN KEY (`tahsilat_id`) REFERENCES `tahsilatlar` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_kalemler_borc` FOREIGN KEY (`borc_id`) REFERENCES `ogrenci_aylik_borclar` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS `denetim_kayitlari` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `isletme_id` INT NULL,
    `kullanici_id` INT NULL,
    `kullanici_adi` VARCHAR(60) NOT NULL DEFAULT '',
    `islem` VARCHAR(60) NOT NULL,
    `hedef_tablo` VARCHAR(60) NOT NULL DEFAULT '',
    `hedef_id` INT NULL,
    `detay_json` TEXT NULL,
    `ip_adresi` VARCHAR(45) NOT NULL DEFAULT '',
    `olusturma_tarihi` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_denetim_isletme_tarih` (`isletme_id`, `olusturma_tarihi`),
    KEY `idx_denetim_islem` (`islem`),
    KEY `idx_denetim_kullanici` (`kullanici_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS `semalar_goc` (
    `surum` VARCHAR(60) NOT NULL,
    `uygulama_tarihi` DATETIME NOT NULL,
    PRIMARY KEY (`surum`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;
