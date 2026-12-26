<?php
declare(strict_types=1);

/**
 * Öğrenciler JSON API uç noktası.
 * GET  ?islem=liste         (q, durum, okul_id, guzergah_id, arac_id, isletme_id, aktif)
 * GET  ?islem=detay&id=...
 * POST islem=kaydet         (yeni / güncelle, CSRF zorunlu)
 * POST islem=sil            (id, CSRF zorunlu)
 * POST islem=durum_degistir (id, aktif, CSRF zorunlu)
 */

define('SERVIS_API', true);
require_once dirname(__DIR__) . '/includes/bootstrap.php';

giris_zorunlu(true);

/**
 * Tahsilat, rapor ve özet sayfaları da öğrenci verisi okur; öğrenci görme yetkisi olmayana
 * bu sayfaların kullanmadığı adres ve notlar gönderilmez.
 */
function api_ogrenci_ozel_alan_gizle(array $ogrenci): array
{
    if (!yetki_var_mi('ogrenci_gor')) {
        unset($ogrenci['adres'], $ogrenci['notlar']);
    }
    return $ogrenci;
}

$metot = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$islem = trim((string)istek_param('islem', $metot === 'GET' ? 'liste' : ''));

try {
    switch ($islem) {
        case 'liste':
            yetki_zorunlu(['ogrenci_gor', 'tahsilat_ekle', 'rapor_gor'], true);
            $filtre = [
                'q' => trim((string)istek_param('q', '')),
                'durum' => trim((string)istek_param('durum', '')),
                'okul_id' => istek_param('okul_id'),
                'guzergah_id' => istek_param('guzergah_id'),
                'arac_id' => istek_param('arac_id'),
                'aktif' => istek_param('aktif'),
            ];
            if (super_admin_mi()) {
                $istenenIsletme = istek_param('isletme_id');
                if ($istenenIsletme !== null && $istenenIsletme !== '') {
                    $filtre['isletme_id'] = (int)$istenenIsletme;
                }
            }

            $liste = ogrenci_listele($filtre);
            $topKalanK = 0;
            $topGecikenK = 0;
            foreach ($liste as $satir) {
                $topKalanK += kurus_yap($satir['kalan_borc']);
                $topGecikenK += kurus_yap($satir['geciken_borc']);
            }

            json_yanit(true, 'Öğrenci listesi getirildi.', [
                'liste' => array_map('api_ogrenci_ozel_alan_gizle', $liste),
                'adet' => count($liste),
                'toplam_kalan' => kurus_dan_tl($topKalanK),
                'toplam_geciken' => kurus_dan_tl($topGecikenK),
            ]);

        case 'detay':
            // Özet sayfasındaki "Borç Kartı" düğmesi WhatsApp yetkisiyle görünür
            $detayYetkileri = ['ogrenci_gor', 'tahsilat_ekle'];
            if (yetki_var_mi('whatsapp_paylas')) {
                $detayYetkileri[] = 'ozet_gor';
            }
            yetki_zorunlu($detayYetkileri, true);
            $id = (int)istek_param('id', 0);
            if ($id <= 0) {
                json_yanit(false, 'Geçerli bir öğrenci ID belirtilmelidir.', [], 400);
            }
            $detay = ogrenci_getir($id);
            if (!$detay) {
                json_yanit(false, 'Öğrenci bulunamadı veya erişim yetkiniz yok.', [], 404);
            }
            $detay['isletme'] = isletme_bilgisi((int)$detay['isletme_id']);
            $detay['hatirlatma_mesaj'] = ogrenci_whatsapp_mesajlari($detay, $detay['isletme'])['hatirlatma'];
            json_yanit(true, 'Öğrenci detayı getirildi.', api_ogrenci_ozel_alan_gizle($detay));

        case 'kaydet':
            if ($metot !== 'POST') {
                json_yanit(false, 'Bu işlem için POST metodu kullanılmalıdır.', [], 405);
            }
            csrf_zorunlu(true);

            $id = (int)istek_param('id', 0);
            if ($id > 0) {
                yetki_zorunlu('ogrenci_duzenle', true);
            } else {
                yetki_zorunlu('ogrenci_ekle', true);
            }

            $json = istek_json();
            $kaynak = !empty($json) ? $json : $_POST;
            $kayitId = ogrenci_kaydet($kaynak, $id > 0 ? $id : null, $senkron);
            $detay = ogrenci_getir($kayitId) ?? ['id' => $kayitId];

            $mesaj = $id > 0
                ? 'Öğrenci bilgileri güncellendi.' . ogrenci_senkron_metni($senkron)
                : 'Öğrenci kaydedildi ve aylık borç planı oluşturuldu.';
            json_yanit(true, $mesaj, $detay);

        case 'durum_degistir':
            if ($metot !== 'POST') {
                json_yanit(false, 'Bu işlem için POST metodu kullanılmalıdır.', [], 405);
            }
            csrf_zorunlu(true);
            yetki_zorunlu('ogrenci_duzenle', true);

            $id = (int)istek_param('id', 0);
            if ($id <= 0) {
                json_yanit(false, 'Geçerli bir öğrenci ID belirtilmelidir.', [], 400);
            }
            $aktifHam = istek_param('aktif', 0);
            $aktif = in_array(strtolower((string)$aktifHam), ['1', 'true', 'aktif', 'yes', 'on'], true);

            $guncel = ogrenci_durum_degistir($id, $aktif, $senkron);
            json_yanit(
                true,
                ($aktif ? 'Öğrenci aktif duruma getirildi.' : 'Öğrenci pasif duruma alındı.') . ogrenci_senkron_metni($senkron),
                $guncel
            );

        case 'sil':
            if ($metot !== 'POST') {
                json_yanit(false, 'Bu işlem için POST metodu kullanılmalıdır.', [], 405);
            }
            csrf_zorunlu(true);
            yetki_zorunlu('ogrenci_sil', true);

            $id = (int)istek_param('id', 0);
            if ($id <= 0) {
                json_yanit(false, 'Geçerli bir öğrenci ID belirtilmelidir.', [], 400);
            }
            ogrenci_sil($id);
            json_yanit(true, 'Öğrenci kaydı silindi.', ['id' => $id]);

        default:
            json_yanit(false, 'Geçersiz işlem parametresi.', [], 400);
    }
} catch (PDOException $e) {
    vt_hatasi_yanitla($e, 'api/ogrenciler');
} catch (InvalidArgumentException | RuntimeException $e) {
    json_yanit(false, $e->getMessage(), [], hata_kodu_ayikla($e, 400));
} catch (Throwable $e) {
    error_log('[api/ogrenciler] ' . $e->getMessage());
    $mesaj = app_debug_mi() ? $e->getMessage() : 'İşlem sırasında beklenmeyen bir sunucu hatası oluştu.';
    json_yanit(false, $mesaj, [], 500);
}
