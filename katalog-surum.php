<?php
/**
 * Rodaj — bir katalog modelinin üretici sürümleri (model yılı · renk), JSON.
 *
 *   GET katalog-surum.php?model=<katalog-id>
 *
 * Garaj formunda model değiştiğinde JavaScript bu listeyi alır. Yalnızca oturum
 * açmış kullanıcıya yanıt verir, salt okunurdur ve kullanıcı verisi içermez.
 * Dosyası diskte olmayan sürümler listelenmez. JavaScript kapalıyken aynı liste
 * garaj.php tarafından sunucuda üretilir.
 */

declare(strict_types=1);

require __DIR__ . '/lib/baslat.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, max-age=300');
header('X-Content-Type-Options: nosniff');

$yanit = static function (int $kod, array $govde): void {
    http_response_code($kod);
    echo json_encode($govde, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    $yanit(405, ['hata' => 'Yalnızca GET desteklenir.']);
}
if (oturumdaki_kullanici_id() === null) {
    $yanit(401, ['hata' => 'Oturum açmanız gerekiyor.']);
}
$id = is_string($_GET['model'] ?? null) ? $_GET['model'] : '';
$m = katalog_kimligi_gecerli_mi($id) ? katalog_bul($id) : null;
if ($m === null) {
    $yanit(404, ['hata' => 'Model katalogda bulunamadı.']);
}

$yanit(200, [
    'model' => $m['id'],
    'ad' => $m['marka'] . ' ' . $m['model'],
    'surumler' => array_map(static fn (array $s): array => [
        'id' => $s['id'],
        'yil' => $s['yil'],
        'renk' => $s['renk'],
        'etiket' => surum_etiketi($s),
        'gorsel' => $s['gorsel_kucuk'] ?? $s['gorsel'],
        'gorsel_buyuk' => $s['gorsel'],
    ], katalog_surumleri($m)),
]);
