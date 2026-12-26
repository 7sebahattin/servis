<?php
declare(strict_types=1);

/**
 * Raporlar JSON API uç noktası.
 * GET ?islem=alacak                 (q, ay, okul_id, guzergah_id, arac_id, isletme_id, sadece_geciken)
 * GET ?islem=ogrenci_alacak&ogrenci_id=...
 */

define('SERVIS_API', true);
require_once dirname(__DIR__) . '/includes/bootstrap.php';

giris_zorunlu(true);
yetki_zorunlu('rapor_gor', true);

$islem = trim((string)istek_param('islem', 'alacak'));

try {
    switch ($islem) {
        case 'alacak':
            $filtre = [
                'q' => trim((string)istek_param('q', '')),
                'ay' => trim((string)istek_param('ay', '')),
                'okul_id' => istek_param('okul_id'),
                'guzergah_id' => istek_param('guzergah_id'),
                'arac_id' => istek_param('arac_id'),
                'sadece_geciken' => istek_param('sadece_geciken', '0'),
            ];
            if (super_admin_mi()) {
                $istenenIsletme = istek_param('isletme_id');
                if ($istenenIsletme !== null && $istenenIsletme !== '') {
                    $filtre['isletme_id'] = (int)$istenenIsletme;
                }
            }

            $rapor = alacak_raporu($filtre);
            json_yanit(true, 'Alacak raporu hazırlandı.', $rapor);

        case 'ogrenci_alacak':
            $ogrenciId = (int)istek_param('ogrenci_id', istek_param('id', 0));
            if ($ogrenciId <= 0) {
                json_yanit(false, 'Geçerli bir öğrenci ID belirtilmelidir.', [], 400);
            }
            $rapor = ogrenci_alacak_raporu($ogrenciId);
            if (!$rapor) {
                json_yanit(false, 'Öğrenci bulunamadı veya erişim yetkiniz yok.', [], 404);
            }
            json_yanit(true, 'Öğrenci alacak raporu hazırlandı.', $rapor);

        default:
            json_yanit(false, 'Geçersiz rapor tipi.', [], 400);
    }
} catch (PDOException $e) {
    vt_hatasi_yanitla($e, 'api/raporlar');
} catch (InvalidArgumentException | RuntimeException $e) {
    json_yanit(false, $e->getMessage(), [], hata_kodu_ayikla($e, 400));
} catch (Throwable $e) {
    error_log('[api/raporlar] ' . $e->getMessage());
    $mesaj = app_debug_mi() ? $e->getMessage() : 'Rapor oluşturulurken beklenmeyen bir sunucu hatası oluştu.';
    json_yanit(false, $mesaj, [], 500);
}
