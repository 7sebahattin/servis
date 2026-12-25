<?php
declare(strict_types=1);

/**
 * Okul Servisi Öğrenci Takip Sistemi (servis.scai.tr)
 * Üretim Yapılandırma Şablonu
 *
 * Kullanım:
 * Bu dosyayı sunucuda `config.php` adıyla kopyalayın ve DB_PASS ile
 * GOC_ANAHTARI değerlerini doldurun. `config.php` dosyası .gitignore
 * içindedir ve GitHub Actions dağıtımında üzerine yazılmaz.
 */

// Veritabanı sürücüsü: 'mysql' (üretim) veya 'sqlite' (yerel geliştirme/test)
define('DB_DRIVER', 'mysql');

// MySQL 8 bağlantı bilgileri (hosting.com.tr / cPanel)
define('DB_HOST', 'localhost');
define('DB_NAME', 'derspros_servis');
define('DB_USER', 'derspros_sebahattin');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');
define('DB_PORT', 3306);

// Yalnızca DB_DRIVER === 'sqlite' kullanıldığında geçerlidir
define('SQLITE_PATH', __DIR__ . '/storage/servis.sqlite');

// Uygulama adres ve çalışma ayarları
define('SITE_ADRESI', 'https://servis.scai.tr');
define('APP_TIMEZONE', 'Europe/Istanbul');
define('APP_DEBUG', false);

// Web üzerinden göç (goc.php?anahtar=...) çalıştırmak için güçlü rastgele anahtar.
// Üretmek için: php -r "echo bin2hex(random_bytes(24)), PHP_EOL;"
define('GOC_ANAHTARI', '');
