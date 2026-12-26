<?php
declare(strict_types=1);

/**
 * Tahsilat ve Aylık Borç JSON API uç noktası.
 * GET  ?islem=makbuz&id=...
 * GET  ?islem=son&limit=15&isletme_id=...&iptal_dahil=1
 * POST islem=kaydet       (ogrenci_id, odeme_tarihi, odeme_yontemi_id, aciklama, kalemler[], CSRF)
 * POST islem=iptal        (id, neden, CSRF)
 * POST islem=borc_duzenle (borc_id / id, tutar, indirim, durum, aciklama, CSRF)
 */

define('SERVIS_API', true);
require_once dirname(__DIR__) . '/includes/bootstrap.php';

giris_zorunlu(true);

$metot = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$islem = trim((string)istek_param('islem', $metot === 'GET' ? 'son' : ''));

try {
    switch ($islem) {
        case 'makbuz':
            // Özet ve rapor sayfaları da makbuzları listeler ve dekontu buradan açar
            yetki_zorunlu(['tahsilat_gor', 'ozet_gor', 'rapor_gor'], true);
            $id = (int)istek_param('id', 0);
            if ($id <= 0) {
                json_yanit(false, 'Geçerli bir makbuz ID belirtilmelidir.', [], 400);
            }
            $makbuz = tahsilat_getir($id);
            if (!$makbuz) {
                json_yanit(false, 'Makbuz bulunamadı veya erişim yetkiniz yok.', [], 404);
            }
            json_yanit(true, 'Makbuz detayı getirildi.', $makbuz);

        case 'son':
            yetki_zorunlu('tahsilat_gor', true);
            $limit = max(1, min(200, (int)istek_param('limit', 15)));
            $isletmeId = null;
            if (super_admin_mi()) {
                $hamIsletme = istek_param('isletme_id');
                if ($hamIsletme !== null && $hamIsletme !== '') {
                    $isletmeId = (int)$hamIsletme;
                }
            }
            $iptalDahilHam = istek_param('iptal_dahil', '1');
            $iptalDahil = !in_array(strtolower((string)$iptalDahilHam), ['0', 'false', 'hayir'], true);

            $liste = son_tahsilatlar($limit, $isletmeId, $iptalDahil);
            json_yanit(true, 'Son tahsilatlar getirildi.', [
                'liste' => $liste,
                'adet' => count($liste),
            ]);

        case 'kaydet':
            if ($metot !== 'POST') {
                json_yanit(false, 'Bu işlem için POST metodu kullanılmalıdır.', [], 405);
            }
            csrf_zorunlu(true);
            yetki_zorunlu('tahsilat_ekle', true);

            $json = istek_json();
            $kaynak = !empty($json) ? $json : $_POST;
            $kaynak['benzer_kontrol'] = empty($kaynak['tekrar_onay']);
            $makbuz = tahsilat_kaydet($kaynak);
            json_yanit(true, 'Tahsilat kaydedildi ve makbuz oluşturuldu.', $makbuz);

        case 'iptal':
            if ($metot !== 'POST') {
                json_yanit(false, 'Bu işlem için POST metodu kullanılmalıdır.', [], 405);
            }
            csrf_zorunlu(true);
            yetki_zorunlu('tahsilat_iptal', true);

            $id = (int)istek_param('id', istek_param('tahsilat_id', 0));
            if ($id <= 0) {
                json_yanit(false, 'Geçerli bir tahsilat ID belirtilmelidir.', [], 400);
            }
            $neden = trim((string)istek_param('neden', istek_param('iptal_nedeni', '')));
            $makbuz = tahsilat_iptal($id, $neden);
            json_yanit(true, 'Tahsilat makbuzu iptal edildi ve borç satırları güncellendi.', $makbuz);

        case 'borc_duzenle':
            if ($metot !== 'POST') {
                json_yanit(false, 'Bu işlem için POST metodu kullanılmalıdır.', [], 405);
            }
            csrf_zorunlu(true);
            yetki_zorunlu('borc_duzenle', true);

            $borcId = (int)istek_param('borc_id', istek_param('id', 0));
            if ($borcId <= 0) {
                json_yanit(false, 'Geçerli bir borç satırı ID belirtilmelidir.', [], 400);
            }

            $json = istek_json();
            $kaynak = !empty($json) ? $json : $_POST;
            $borc = borc_guncelle($borcId, $kaynak);
            $ogrenci = ogrenci_getir((int)$borc['ogrenci_id']);

            json_yanit(true, 'Aylık borç bilgisi güncellendi.', [
                'borc' => $borc,
                'ogrenci' => $ogrenci,
            ]);

        default:
            json_yanit(false, 'Geçersiz işlem parametresi.', [], 400);
    }
} catch (PDOException $e) {
    vt_hatasi_yanitla($e, 'api/tahsilat');
} catch (InvalidArgumentException | RuntimeException $e) {
    json_yanit(false, $e->getMessage(), [], hata_kodu_ayikla($e, 400));
} catch (Throwable $e) {
    error_log('[api/tahsilat] ' . $e->getMessage());
    $mesaj = app_debug_mi() ? $e->getMessage() : 'Tahsilat işlemi sırasında beklenmeyen bir sunucu hatası oluştu.';
    json_yanit(false, $mesaj, [], 500);
}
