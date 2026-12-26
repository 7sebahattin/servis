# Okul Servisi Öğrenci ve Tahsilat Takip Sistemi (`servis.scai.tr`)

Çok işletmeli (multi-tenant), rol tabanlı yetkilendirmeye (RBAC) sahip, mobil öncelikli okul servisi öğrenci kayıt, aylık borç takibi, parçalı/toplu tahsilat ve WhatsApp görsel dekont/rapor paylaşım uygulaması.

## Özellikler
- **Çok İşletmeli Yapı:** Her kullanıcı yalnızca kendi işletmesinin verilerini görür ve yönetir. Süper Yönetici (`tum_isletmeler = 1`) tüm işletmeler arasında geçiş yapabilir veya tümünü bir arada inceleyebilir.
- **Dinamik Tanımlamalar:** Ödeme yöntemleri, okullar, güzergâhlar, araç plakaları, dönem şablonları, roller, yetkiler ve WhatsApp mesaj şablonları veritabanında saklanır.
- **Aylık Borç ve Tahsilat:** Öğrencinin dönem başlangıç/bitiş tarihine göre aylık borçlar otomatik oluşturulur; tarih aralığı güncellendiğinde ödemesi olan aylar korunur. Parçalı ödeme, çoklu ay tek makbuz, indirim ve makbuz iptali atomik veritabanı işlemleriyle yürütülür.
- **Güvenlik:** Kodda sabit şifre yoktur. İlk kurulumda `kurulum.php` üzerinden tek seferlik yönetici şifresi oluşturulur. Tüm formlar ve API çağrıları CSRF korumalıdır; tüm SQL sorguları PDO prepared statement kullanır.
- **Çift Veritabanı Desteği:** Üretimde MySQL 8 (`utf8mb4_turkish_ci`), yerel geliştirme ve otomatik testlerde SQLite 3.

## Üretim Kurulumu (`servis.scai.tr` / cPanel)

### 1. Veritabanı Oluşturma
cPanel > MySQL Veritabanları bölümünden aşağıdaki bilgileri doğrulayın:
- Veritabanı: `derspros_servis`
- Kullanıcı: `derspros_sebahattin`
- Kullanıcıya veritabanı üzerinde **Tüm Yetkiler** atanmış olmalıdır.

### 2. GitHub Secrets Tanımlama (Otomatik FTPS Dağıtım)
GitHub deposu **Settings > Secrets and variables > Actions** altında şu secret değerlerini ekleyin:
- `FTP_USER` — FTPS kullanıcı adı (`ftp.derspros.com.tr`)
- `FTP_PASS` — FTPS şifresi
- *(İsteğe bağlı)* `FTP_HOST` — Varsayılan: `talom.wlsrv.com` (`ftp.derspros.com.tr` ile aynı sunucu). Sertifika doğrulandığı için sertifikadaki adla aynı olmalıdır; hosting firması siteyi başka sunucuya taşırsa dağıtım durur ve yeni ad burada güncellenir.

`main` dalına her push işleminde `.github/workflows/deploy.yml` dosyası önce `php -l` kontrolünü ve testleri (SQLite ve MySQL 8) çalıştırır, sunucunun FTPS sertifikasını doğrular; hepsi geçerse `lftp` (TLS) ile dosyaları `servis.scai.tr` klasörüne aktarır. Ardından tek kullanımlık bir betikle PHP önbelleğini (OPcache) temizler; temizleyemezse dağıtım hata verir ve OPcache'in hosting panelinden sıfırlanması gerekir. `config.php`, `storage/`, `tests/`, `docs/` ve `README.md` dağıtım dışında tutulur.

### 3. `config.php` Yapılandırması
Sunucuda `servis.scai.tr/config.example.php` dosyasını `config.php` olarak kopyalayın ve doldurun:
```php
define('DB_DRIVER', 'mysql');
define('DB_HOST', 'localhost');
define('DB_NAME', 'derspros_servis');
define('DB_USER', 'derspros_sebahattin');
define('DB_PASS', 'VERITABANI_SIFRENIZ');
define('DB_CHARSET', 'utf8mb4');
define('SITE_ADRESI', 'https://servis.scai.tr');
define('GOC_ANAHTARI', 'GUCLU_RASTGELE_ANAHTAR');
define('APP_DEBUG', false);
```
Güçlü `GOC_ANAHTARI` üretmek için:
```bash
php -r "echo bin2hex(random_bytes(24)), PHP_EOL;"
```

### 4. İlk Kurulum ve Tablolar
1. Tarayıcıda `https://servis.scai.tr/` adresini açın.
2. Sistem veritabanı tablolarını (`semalar_goc` takibiyle) ve başlangıç dinamik tanımlarını (temel roller, ödeme yöntemleri, dönem şablonları, sistem ayarları) otomatik oluşturur.
3. Henüz kullanıcı olmadığı için sizi otomatik olarak `kurulum.php` sayfasına yönlendirir.
4. İlk **İşletme Adı**, **Ad Soyad**, **Kullanıcı Adı** (`sebahattin`) ve güçlü **Şifre** bilgilerini girerek kurulumu tamamlayın.
5. İlk kullanıcı oluşturulduktan sonra `kurulum.php` kendini kalıcı olarak kilitler.

### 5. Manuel Şema / Göç Çalıştırma
- İsterseniz `semalar/001_ilk_sema.sql` dosyasını phpMyAdmin üzerinden doğrudan içe aktarabilirsiniz.
- Web üzerinden göç tetiklemek için:
  - `https://servis.scai.tr/goc.php?anahtar=GOC_ANAHTARI`
  - veya Süper Yönetici oturumu açıkken `https://servis.scai.tr/goc.php`.

## Yerel Geliştirme ve Test (SQLite)
Hiçbir MySQL sunucusu kurmadan SQLite ile çalıştırabilirsiniz:

```bash
SERVIS_DB_DRIVER=sqlite \
SERVIS_SQLITE_PATH=./storage/dev.sqlite \
php -S 127.0.0.1:8080
```

Ardından tarayıcıdan `http://127.0.0.1:8080` adresine giderek `kurulum.php` ekranından yerel Süper Yönetici hesabınızı oluşturun.

Alternatif olarak `config.local.php` oluşturup (`.gitignore` içindedir) şu sabitleri tanımlayabilirsiniz:
```php
<?php
define('DB_DRIVER', 'sqlite');
define('SQLITE_PATH', __DIR__ . '/storage/dev.sqlite');
define('APP_DEBUG', true);
```

## Dizin Yapısı
- `api/` — JSON API uç noktaları (`ogrenciler.php`, `tahsilat.php`, `raporlar.php`, `ozet.php`, `tanimlamalar.php`)
- `includes/` — Çekirdek altyapı, kimlik doğrulama, RBAC, denetim günlüğü ve iş servisleri
- `veri_kontrol.php` — Yanlış/şüpheli kayıtları listeleyen salt okunur Süper Yönetici sayfası (CLI: `php veri_kontrol.php`)
- `semalar/` — MySQL 8 DDL şema dosyaları (`001_ilk_sema.sql`)
- `storage/` — Yerel SQLite veritabanı ve günlük dosyaları (HTTP erişimine kapalı)
- `kurulum.php` — Tek seferlik ilk kurulum ekranı
- `login.php`, `logout.php`, `sifre_degistir.php` — Oturum ve şifre yönetimi
- `goc.php` — Anahtar/oturum korumalı göç çalıştırıcısı
