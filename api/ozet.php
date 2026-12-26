<?php
declare(strict_types=1);

/**
 * Özet (Dashboard) JSON API uç noktası.
 * GET ?isletme_id=...&ay=YYYY-MM
 */

define('SERVIS_API', true);
require_once dirname(__DIR__) . '/includes/bootstrap.php';

giris_zorunlu(true);
yetki_zorunlu('ozet_gor', true);

try {
    $isletmeId = null;
    if (super_admin_mi()) {
        $hamIsletme = istek_param('isletme_id');
        if ($hamIsletme !== null && $hamIsletme !== '') {
            $isletmeId = (int)$hamIsletme;
        }
    }

    $ay = trim((string)istek_param('ay', ''));
    $ayParam = $ay !== '' ? $ay : null;

    $ozet = ozet_verileri($isletmeId, $ayParam);
    json_yanit(true, 'Özet verileri getirildi.', $ozet);
} catch (PDOException $e) {
    vt_hatasi_yanitla($e, 'api/ozet');
} catch (InvalidArgumentException | RuntimeException $e) {
    json_yanit(false, $e->getMessage(), [], hata_kodu_ayikla($e, 400));
} catch (Throwable $e) {
    error_log('[api/ozet] ' . $e->getMessage());
    $mesaj = app_debug_mi() ? $e->getMessage() : 'Özet verileri alınırken beklenmeyen bir sunucu hatası oluştu.';
    json_yanit(false, $mesaj, [], 500);
}
