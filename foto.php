<?php
/**
 * Rodaj — araç fotoğrafını sunar.
 * Yalnızca oturumdaki kullanıcının kendi fotoğrafı gönderilir; dosya adı
 * istekten alınmaz (başka kullanıcının fotoğrafına veya yola erişim yok).
 * ?v= parametresi yalnızca tarayıcı önbelleğini yenilemek içindir.
 */

declare(strict_types=1);

require __DIR__ . '/lib/baslat.php';

$id = oturumdaki_kullanici_id();
$kullanici = $id !== null ? kullanici_bul_id($id) : null;
if ($kullanici === null) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    echo 'Erişim reddedildi.';
    exit;
}

$ad = arac_bilgisi($kullanici)['foto'];
$yol = $ad !== null ? foto_yolu($ad) : null;
if ($yol === null || !is_file($yol)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    echo 'Fotoğraf bulunamadı.';
    exit;
}

$etiket = '"' . substr(hash('sha256', $ad . '|' . filesize($yol) . '|' . filemtime($yol)), 0, 32) . '"';
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Cache-Control: private, max-age=86400');
header('ETag: ' . $etiket);
if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etiket) {
    http_response_code(304);
    exit;
}
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($yol));
header('Content-Disposition: inline; filename="arac.jpg"');
readfile($yol);
