<?php
declare(strict_types=1);

/**
 * Güvenli oturum kapatma uç noktası.
 */

require_once __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_zorunlu(false);
}

cikis_yap();
header('Location: login.php');
exit;
