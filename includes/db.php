<?php
declare(strict_types=1);

/**
 * Veritabanı bağlantı yöneticisi.
 * MySQL 8 (utf8mb4) ve SQLite 3 (yerel geliştirme/otomatik test) çift desteği.
 */

function db_yapilandirma_yukle(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }

    $kokDizin = dirname(__DIR__);
    $envDriver = getenv('SERVIS_DB_DRIVER');

    // Test / yerel çalışma ortamı açıkça env ile SQLite seçtiyse üretim config.php dosyasını atla
    if ($envDriver !== false && trim($envDriver) !== '') {
        $driver = strtolower(trim($envDriver));
    } else {
        $configDosya = $kokDizin . '/config.php';
        $localDosya = $kokDizin . '/config.local.php';
        if (is_file($configDosya)) {
            require_once $configDosya;
        } elseif (is_file($localDosya)) {
            require_once $localDosya;
        } else {
            throw new RuntimeException(
                'Veritabanı yapılandırması bulunamadı. config.example.php dosyasını config.php olarak kopyalayıp düzenleyin '
                . 'veya SERVIS_DB_DRIVER=sqlite ortam değişkenini ayarlayın.'
            );
        }
        $driver = defined('DB_DRIVER') ? strtolower((string)DB_DRIVER) : 'mysql';
    }

    if ($driver === 'sqlite') {
        $envSqlitePath = getenv('SERVIS_SQLITE_PATH');
        $sqlitePath = ($envSqlitePath !== false && trim($envSqlitePath) !== '')
            ? trim($envSqlitePath)
            : (defined('SQLITE_PATH') ? (string)SQLITE_PATH : $kokDizin . '/storage/servis.sqlite');

        $cfg = [
            'driver' => 'sqlite',
            'sqlite_path' => $sqlitePath,
        ];
        return $cfg;
    }

    if ($driver !== 'mysql') {
        throw new RuntimeException('Desteklenmeyen DB_DRIVER değeri: ' . $driver);
    }

    $cfg = [
        'driver' => 'mysql',
        'host' => (getenv('SERVIS_DB_HOST') !== false && getenv('SERVIS_DB_HOST') !== '')
            ? (string)getenv('SERVIS_DB_HOST')
            : (defined('DB_HOST') ? (string)DB_HOST : 'localhost'),
        'port' => (getenv('SERVIS_DB_PORT') !== false && getenv('SERVIS_DB_PORT') !== '')
            ? (int)getenv('SERVIS_DB_PORT')
            : (defined('DB_PORT') ? (int)DB_PORT : 3306),
        'name' => (getenv('SERVIS_DB_NAME') !== false && getenv('SERVIS_DB_NAME') !== '')
            ? (string)getenv('SERVIS_DB_NAME')
            : (defined('DB_NAME') ? (string)DB_NAME : ''),
        'user' => (getenv('SERVIS_DB_USER') !== false && getenv('SERVIS_DB_USER') !== '')
            ? (string)getenv('SERVIS_DB_USER')
            : (defined('DB_USER') ? (string)DB_USER : ''),
        'pass' => getenv('SERVIS_DB_PASS') !== false
            ? (string)getenv('SERVIS_DB_PASS')
            : (defined('DB_PASS') ? (string)DB_PASS : ''),
        'charset' => (getenv('SERVIS_DB_CHARSET') !== false && getenv('SERVIS_DB_CHARSET') !== '')
            ? (string)getenv('SERVIS_DB_CHARSET')
            : (defined('DB_CHARSET') ? (string)DB_CHARSET : 'utf8mb4'),
    ];

    if ($cfg['name'] === '' || $cfg['user'] === '') {
        throw new RuntimeException('MySQL yapılandırmasında DB_NAME ve DB_USER tanımlı olmalıdır.');
    }

    return $cfg;
}

function &db_singleton_ref(): ?PDO
{
    static $pdo = null;
    return $pdo;
}

function db(): PDO
{
    $pdo = &db_singleton_ref();
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = db_yapilandirma_yukle();
    $secenekler = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    if ($cfg['driver'] === 'sqlite') {
        $yol = $cfg['sqlite_path'];
        if ($yol !== ':memory:') {
            $dizin = dirname($yol);
            if (!is_dir($dizin) && !@mkdir($dizin, 0750, true) && !is_dir($dizin)) {
                throw new RuntimeException('SQLite klasörü oluşturulamadı: ' . $dizin);
            }
        }

        $pdo = new PDO('sqlite:' . $yol, null, null, $secenekler);
        $pdo->exec('PRAGMA foreign_keys = ON;');
        $pdo->exec('PRAGMA busy_timeout = 5000;');
        if ($yol !== ':memory:') {
            @$pdo->exec('PRAGMA journal_mode = WAL;');
        }
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $cfg['host'],
        $cfg['port'],
        $cfg['name'],
        $cfg['charset']
    );

    $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], $secenekler);
    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_turkish_ci");
    $pdo->exec("SET time_zone = '+03:00'");

    return $pdo;
}

function db_sifirla(): void
{
    $pdo = &db_singleton_ref();
    $pdo = null;
}

function db_driver(): string
{
    return (string)db_yapilandirma_yukle()['driver'];
}

function db_is_sqlite(): bool
{
    return db_driver() === 'sqlite';
}

function db_now(): string
{
    return date('Y-m-d H:i:s');
}

function db_today(): string
{
    return date('Y-m-d');
}

function db_goc_anahtari(): string
{
    $env = getenv('SERVIS_GOC_ANAHTARI');
    if ($env !== false && trim($env) !== '') {
        return trim($env);
    }
    if (defined('GOC_ANAHTARI')) {
        return trim((string)GOC_ANAHTARI);
    }
    return '';
}

function db_tablo_var_mi(string $tablo): bool
{
    $pdo = db();
    if (db_is_sqlite()) {
        $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ? LIMIT 1");
        $stmt->execute([$tablo]);
        return (bool)$stmt->fetchColumn();
    }

    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1'
    );
    $stmt->execute([$tablo]);
    return (bool)$stmt->fetchColumn();
}
