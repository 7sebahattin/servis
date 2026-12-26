# Okul Servisi Öğrenci & Tahsilat Takip Sistemi (`servis.scai.tr`) — Mimari Sözleşme

Bu belge tüm ekip üyeleri (Backend, Mobil Arayüz, Super Admin Paneli, QA) arasındaki kesin sözleşmedir.

## 1. Teknoloji ve Dağıtım
- **Backend:** Saf PHP 8.1+ (PDO MySQL `utf8mb4_turkish_ci`, yerel geliştirme/test için SQLite desteği).
- **Frontend:** Mobil öncelikli HTML5, saf CSS3 (CSS custom properties), Vanilla JS (Fetch API), HTML5 Canvas (WhatsApp uyumlu yüksek çözünürlüklü PNG dekont/rapor üretimi), Web Share API (`navigator.share({ files })`), PWA (`manifest.json`, `sw.js`, `offline.html`).
- **Üretim Ortamı:** `https://servis.scai.tr`, cPanel hosting (`ftp.derspros.com.tr`, hedef klasör `servis.scai.tr`).
- **Veritabanı:** `derspros_servis` | Kullanıcı: `derspros_sebahattin` (`config.php` `.gitignore`'dadır ve deploy dışında bırakılır; `config.example.php` depodadır).
- **Güvenlik:** Kodda sabit şifre YOKTUR. İlk kurulumda `kurulum.php` üzerinden Super Admin (`sebahattin`) şifresi tek seferlik belirlenir. CSRF token zorunludur; tüm SQL sorguları PDO prepared statement ile yazılır; tüm HTML çıktıları `e()` ile kaçışlanır.

## 2. Veritabanı Şeması (`semalar/001_ilk_sema.sql`)

### `isletmeler`
- `id` INT PK AUTO_INCREMENT
- `ad` VARCHAR(150) NOT NULL
- `yetkili_ad` VARCHAR(120) DEFAULT ''
- `telefon` VARCHAR(30) DEFAULT ''
- `iban` VARCHAR(50) DEFAULT ''
- `banka_adi` VARCHAR(100) DEFAULT ''
- `dekont_baslik` VARCHAR(150) DEFAULT ''
- `dekont_alt_not` VARCHAR(255) DEFAULT 'Ödemeniz için teşekkür ederiz.'
- `dekont_onek` VARCHAR(16) DEFAULT 'SRV'
- `para_birimi` VARCHAR(10) DEFAULT '₺'
- `aktif` TINYINT(1) DEFAULT 1
- `olusturma_tarihi` DATETIME NOT NULL
- `guncelleme_tarihi` DATETIME NOT NULL

### `makbuz_sayaclari` (göç 003)
- `seri` VARCHAR(40) PK (örn. `SRV-202612`)
- `son_no` INT UNSIGNED NOT NULL — makbuz sırası bu satırdan atomik alınır

### `roller`
Tüm işletmelerde ortaktır; yalnızca Süper Yönetici değiştirebilir.
- `id` INT PK AUTO_INCREMENT
- `kod` VARCHAR(50) UNIQUE NOT NULL
- `ad` VARCHAR(100) NOT NULL
- `aciklama` VARCHAR(255) DEFAULT ''
- `tum_isletmeler` TINYINT(1) DEFAULT 0
- `sistem_rolu` TINYINT(1) DEFAULT 0
- `yetkiler_json` TEXT NOT NULL  (JSON string listesi)
- `aktif` TINYINT(1) DEFAULT 1
- `sira` INT DEFAULT 0
- `olusturma_tarihi` DATETIME NOT NULL

**Yetki Anahtarları (`yetki_katalogu()`):**
- `ogrenci_gor`, `ogrenci_ekle`, `ogrenci_duzenle`, `ogrenci_sil`
- `tahsilat_gor`, `tahsilat_ekle`, `tahsilat_iptal`, `borc_duzenle`
- `ozet_gor`, `rapor_gor`, `whatsapp_paylas`
- `kullanici_yonet`, `tanim_yonet`, `isletme_yonet`, `denetim_gor`

### `kullanicilar`
- `id` INT PK AUTO_INCREMENT
- `isletme_id` INT NULL (FK `isletmeler.id`)
- `rol_id` INT NOT NULL (FK `roller.id`)
- `kullanici_adi` VARCHAR(60) UNIQUE NOT NULL
- `sifre_hash` VARCHAR(255) NOT NULL
- `ad_soyad` VARCHAR(120) NOT NULL
- `telefon` VARCHAR(30) DEFAULT ''
- `aktif` TINYINT(1) DEFAULT 1
- `son_giris_tarihi` DATETIME NULL
- `son_giris_ip` VARCHAR(45) DEFAULT ''
- `olusturma_tarihi` DATETIME NOT NULL
- `guncelleme_tarihi` DATETIME NOT NULL

### `tanimlar` (Dinamik sözlük — kodda sabit liste YOK)
- `id` INT PK AUTO_INCREMENT
- `isletme_id` INT NOT NULL DEFAULT 0 (0 = tüm işletmeler için genel tanım)
- `tip` VARCHAR(40) NOT NULL (`odeme_yontemi`, `okul`, `guzergah`, `arac_plaka`, `donem_sablonu`)
- `kod` VARCHAR(60) DEFAULT ''
- `ad` VARCHAR(150) NOT NULL
- `deger_json` TEXT NULL
- `sira` INT DEFAULT 0
- `aktif` TINYINT(1) DEFAULT 1
- `olusturma_tarihi` DATETIME NOT NULL

### `sistem_ayarlari`
- `anahtar` VARCHAR(80) NOT NULL
- `isletme_id` INT NOT NULL DEFAULT 0
- `deger` TEXT NULL
- `aciklama` VARCHAR(255) DEFAULT ''
- `guncelleme_tarihi` DATETIME NOT NULL
- PRIMARY KEY (`anahtar`, `isletme_id`)

### `ogrenciler`
- `id` INT PK AUTO_INCREMENT
- `isletme_id` INT NOT NULL
- `olusturan_kullanici_id` INT NULL
- `ad_soyad` VARCHAR(150) NOT NULL
- `telefon` VARCHAR(30) DEFAULT ''
- `aylik_ucret` DECIMAL(10,2) NOT NULL DEFAULT 0
- `donem_baslangic` DATE NOT NULL
- `donem_bitis` DATE NOT NULL
- `veli_ad_soyad` VARCHAR(150) DEFAULT ''
- `veli_telefon` VARCHAR(30) DEFAULT ''
- `okul_id` INT NULL
- `guzergah_id` INT NULL
- `arac_id` INT NULL
- `adres` VARCHAR(255) DEFAULT ''
- `notlar` TEXT NULL
- `aktif` TINYINT(1) DEFAULT 1
- `olusturma_tarihi` DATETIME NOT NULL
- `guncelleme_tarihi` DATETIME NOT NULL

### `ogrenci_aylik_borclar`
- `id` INT PK AUTO_INCREMENT
- `isletme_id` INT NOT NULL
- `ogrenci_id` INT NOT NULL
- `donem_ay` VARCHAR(7) NOT NULL (`YYYY-MM`)
- `ay_adi` VARCHAR(40) NOT NULL (ör. `Eylül 2026`)
- `tutar` DECIMAL(10,2) NOT NULL DEFAULT 0
- `indirim` DECIMAL(10,2) NOT NULL DEFAULT 0
- `odenen` DECIMAL(10,2) NOT NULL DEFAULT 0
- `durum` VARCHAR(20) NOT NULL DEFAULT 'bekliyor' (`bekliyor`, `kismi`, `odendi`, `pasif`)
- `aciklama` VARCHAR(255) DEFAULT ''
- `oto_pasif` TINYINT(1) DEFAULT 0 (göç 004) — ayı sistem kapattı; öğrenci aktif olunca açılır
- `ozel_tutar` TINYINT(1) DEFAULT 0 (göç 004) — tutar elle girildi; ücret değişikliğinden etkilenmez
- `olusturma_tarihi` DATETIME NOT NULL
- `guncelleme_tarihi` DATETIME NOT NULL
- UNIQUE (`ogrenci_id`, `donem_ay`)

### `tahsilatlar`
- `id` INT PK AUTO_INCREMENT
- `isletme_id` INT NOT NULL
- `ogrenci_id` INT NOT NULL
- `makbuz_no` VARCHAR(40) UNIQUE NOT NULL
- `toplam_tutar` DECIMAL(10,2) NOT NULL
- `odeme_yontemi_id` INT NULL
- `odeme_yontemi_ad` VARCHAR(80) DEFAULT ''
- `odeme_tarihi` DATE NOT NULL
- `aciklama` VARCHAR(255) DEFAULT ''
- `iptal` TINYINT(1) DEFAULT 0
- `iptal_nedeni` VARCHAR(255) DEFAULT ''
- `iptal_tarihi` DATETIME NULL
- `iptal_eden_id` INT NULL
- `olusturan_kullanici_id` INT NULL
- `olusturma_tarihi` DATETIME NOT NULL
- `istek_anahtari` VARCHAR(64) NULL (göç 005) — `ogrenci_id` ile birlikte UNIQUE; aynı istek tekrar gelirse ilk makbuz döner

### `tahsilat_kalemleri`
- `id` INT PK AUTO_INCREMENT
- `tahsilat_id` INT NOT NULL
- `borc_id` INT NOT NULL
- `tutar` DECIMAL(10,2) NOT NULL

### `denetim_kayitlari`
- `id` INT PK AUTO_INCREMENT
- `isletme_id` INT NULL
- `kullanici_id` INT NULL
- `kullanici_adi` VARCHAR(60) DEFAULT ''
- `islem` VARCHAR(60) NOT NULL
- `hedef_tablo` VARCHAR(60) DEFAULT ''
- `hedef_id` INT NULL
- `detay_json` TEXT NULL
- `ip_adresi` VARCHAR(45) DEFAULT ''
- `olusturma_tarihi` DATETIME NOT NULL

### `semalar_goc`
- `surum` VARCHAR(60) PK
- `uygulama_tarihi` DATETIME NOT NULL

## 3. Ortak PHP Yardımcıları & Servis Sözleşmesi
- `includes/bootstrap.php`: Tüm sayfaların tek giriş noktası (timezone `Europe/Istanbul`, config, db, goc, helpers, auth, rbac, denetim, servisler).
- `includes/helpers.php`:
  - `e(?string $s): string`
  - `para_format(float $tutar, string $birim = '₺'): string`
  - `tarih_format(?string $tarih): string`
  - `ay_adi_tr(string $ym): string` (`2026-09` -> `Eylül 2026`)
  - `ay_araligi_uret(string $baslangic, string $bitis): array` (`['2026-09', '2026-10', ...]`)
  - `telefon_temizle(?string $tel): string`
  - `whatsapp_telefon(?string $tel): string` (`905xxxxxxxxx`)
  - `csrf_token(): string`, `csrf_dogrula(?string $token): bool`, `csrf_input(): string`
  - `json_yanit(bool $ok, string $mesaj = '', array $veri = [], int $kod = 200): never`
  - `flash_ekle(string $tur, string $mesaj): void`, `flash_al(): array`
- `includes/auth.php`:
  - `kurulum_gerekli_mi(): bool`
  - `aktif_kullanici(): ?array` (rol bilgileri ve işletme adı dahil)
  - `giris_zorunlu(bool $api = false): array`
  - `aktif_isletme_id(): ?int` (Super Admin için `$_SESSION['secili_isletme_id'] ?? null` — `null` = tüm işletmeler; normal kullanıcı için zorunlu olarak kendi `isletme_id`)
  - `super_admin_mi(?array $kullanici = null): bool`
  - `isletme_bilgisi(?int $isletmeId = null): array`
- `includes/rbac.php`:
  - `yetki_katalogu(): array`
  - `yetki_var_mi(string $yetki, ?array $kullanici = null): bool`
  - `yetki_zorunlu(string $yetki, bool $api = false): void`
- `includes/denetim.php`:
  - `denetim_yaz(string $islem, string $hedefTablo = '', ?int $hedefId = null, array $detay = [], ?int $isletmeId = null): void`
- `includes/tanim_servis.php`:
  - `tanim_listele(string $tip, ?int $isletmeId = null, bool $sadeceAktif = true): array`
  - `ayar_getir(string $anahtar, string $varsayilan = '', int $isletmeId = 0): string`
  - `ayar_kaydet(string $anahtar, string $deger, int $isletmeId = 0, string $aciklama = ''): void`
  - `tum_ayarlari_getir(int $isletmeId = 0): array`
- `includes/ogrenci_servis.php`:
  - `ogrenci_listele(array $filtre = []): array` (her öğrencide `toplam_borc`, `toplam_odenen`, `kalan_borc`, `geciken_borc`, `odenen_ay_sayisi`, `toplam_ay_sayisi`, `okul_adi`, `guzergah_adi`, `arac_adi`, `isletme_adi`)
  - `ogrenci_getir(int $id): ?array` (aylık borçları ve son tahsilatları ile birlikte)
  - `ogrenci_kaydet(array $veri, ?int $id = null): int` (otomatik `ogrenci_aylik_borclar` senkronizasyonu yapar; ödemesi olan ayları korur)
  - `ogrenci_sil(int $id): void`
- `includes/tahsilat_servis.php`:
  - `tahsilat_kaydet(array $veri): array` (`ogrenci_id`, `odeme_tarihi`, `odeme_yontemi_id`, `aciklama`, `kalemler`: `[['borc_id' => int, 'tutar' => float], ...]`) -> oluşturulan makbuz + detay döner
  - `tahsilat_iptal(int $tahsilatId, string $neden = ''): void` (borç satırlarını geri hesaplar)
  - `borc_guncelle(int $borcId, array $veri): array` (tutar, indirim, durum `'pasif'|'bekliyor'`, aciklama)
  - `tahsilat_getir(int $tahsilatId): ?array` (dekont paylaşımı için tam veri: işletme, öğrenci, veli, kalemler, kalan toplam borç)
  - `son_tahsilatlar(int $limit = 15, ?int $isletmeId = null): array`
- `includes/rapor_servis.php`:
  - `ozet_verileri(?int $isletmeId = null, ?string $ay = null): array`
  - `alacak_raporu(array $filtre = []): array` (genel alacak listesi + toplamlar)
  - `ogrenci_alacak_raporu(int $ogrenciId): ?array` (ay ay detaylı döküm + ödemeler + işletme bilgileri)

## 4. API Uç Noktaları (JSON: `{ok: bool, mesaj: string, veri: object|array}`)
- `api/ogrenciler.php`:
  - `GET ?islem=liste` (filtreler: `q`, `durum`, `okul_id`, `guzergah_id`, `isletme_id`)
  - `GET ?islem=detay&id=...`
  - `POST islem=kaydet` (yeni/güncelle)
  - `POST islem=sil`
  - `POST islem=durum_degistir` (aktif/pasif)
- `api/tahsilat.php`:
  - `GET ?islem=makbuz&id=...`
  - `GET ?islem=son&limit=15`
  - `POST islem=kaydet` (`istek_anahtari` isteğe bağlı; son 10 dakikada aynı tutar varsa 428 döner, `tekrar_onay=1` ile kaydedilir)
  - `POST islem=iptal`
  - `POST islem=borc_duzenle` (indirim, tutar, pasif/aktif)
- `api/raporlar.php`:
  - `GET ?islem=alacak` (filtreler: `q`, `ay`, `okul_id`, `guzergah_id`, `isletme_id`, `sadece_geciken`)
  - `GET ?islem=ogrenci_alacak&ogrenci_id=...`
- `api/ozet.php`:
  - `GET` (`isletme_id`, `ay`)
- `api/tanimlamalar.php`:
  - `POST/GET` — İşletme CRUD, Rol CRUD, Kullanıcı CRUD (+ şifre sıfırlama + aktif/pasif), Dinamik Tanım CRUD (`odeme_yontemi`, `okul`, `guzergah`, `arac_plaka`, `donem_sablonu`), Sistem Ayarları kaydet, Super Admin aktif işletme filtresi değiştirme (`isletme_sec`), Denetim log listesi.

## 5. 3D İkon Dosyaları (`/assets/icons/`)
- `assets/icons/kayit.png` (Öğrenci Kayıt)
- `assets/icons/tahsilat.png` (Tahsilat)
- `assets/icons/liste.png` (Öğrenci Listesi)
- `assets/icons/ozet.png` (Özet Görünüm)
- `assets/icons/rapor.png` (Raporlar)
- `assets/icons/tanimlamalar.png` (Tanımlamalar / Super Admin)
- `assets/icons/logo.png` (Uygulama Logosu)
- `assets/icons/icon-192.png`, `assets/icons/icon-512.png` (PWA İkonları)

## 6. WhatsApp Resim Paylaşım Standardı (`assets/js/whatsapp_paylas.js`)
- `window.ServisPaylas` global API:
  - `ServisPaylas.dekontPaylas(tahsilatVerisi)` -> 1080px genişlikte yüksek çözünürlüklü PNG makbuz görseli üretir, önizleme modalı açar; "WhatsApp ile Görsel Paylaş" (mobilde `navigator.share({ files: [png], title, text })`), "Görseli İndir" ve "WhatsApp Metin Gönder" (`wa.me/905...`) butonlarını sunar.
  - `ServisPaylas.borcSorguPaylas(ogrenciDetay)` -> Öğrencinin güncel borç özet kartını PNG olarak üretir ve paylaşır.
  - `ServisPaylas.ogrenciRaporPaylas(raporVerisi)` -> Ay ay dökümlü öğrenci alacak raporunu PNG olarak üretir ve paylaşır.
  - `ServisPaylas.alacakRaporuPaylas(alacakVerisi)` -> Genel alacak raporunu PNG olarak üretir ve paylaşır.
