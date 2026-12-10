<?php
/**
 * Rodaj — PHP yerleşik sunucusu için yönlendirici.
 *
 * PHP yerleşik sunucusu .htaccess dosyalarını okumaz. Bu dosya, Apache'deki
 * .htaccess kurallarının aynısını uygular: veri, kütüphane, test ve geliştirme
 * dosyalarına erişimi engeller.
 *
 * Yalnızca yerel arayüzde çalıştırın:
 *     php -S 127.0.0.1:8000 router.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli-server') {
    http_response_code(403);
    exit;
}

ini_set('display_errors', '0'); // hata ayrıntısı (dosya yolu) istemciye gösterilmez

$yol = rawurldecode((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH));

// Boş bayt ve kontrol karakterleri içeren yollar doğrudan reddedilir
// (ör. /data/bakim.json%00.php). realpath() bu yolları kabul etmez.
if (preg_match('/[\x00-\x1F\x7F]/', $yol)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "400 — Geçersiz istek.\n";
    return true;
}

$yasakKaliplar = [
    '#(^|/)\.#',                                                     // .git, .htaccess, .env ...
    '#^/(data|lib|testler|tasarim|araclar|arsiv|node_modules)(/|$)#i',     // gizli klasörler
    '#\.(md|json|lock|log|ya?ml|sh|blend\d*|ai|psd|dist|bak|tmp)$#i', // doküman ve kaynak dosyaları
    '#^/router\.php$#i',
];

$yasak = false;
foreach ($yasakKaliplar as $kalip) {
    if (preg_match($kalip, $yol)) {
        $yasak = true;
        break;
    }
}

// Proje kökü dışına çıkan yollar (../) da reddedilir.
$kok = realpath(__DIR__);
$hedef = realpath(__DIR__ . $yol);
if ($hedef !== false && $kok !== false && strpos($hedef, $kok) !== 0) {
    $yasak = true;
}

// Klasör listeleme yok: kök dışındaki bir klasör istenirse 403.
if (!$yasak && $hedef !== false && is_dir($hedef) && $hedef !== $kok) {
    $yasak = !is_file($hedef . '/index.php');
}

if ($yasak) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    echo "403 — Erişim reddedildi.\n";
    return true;
}

if ($hedef !== false && is_file($hedef) && substr($yol, -4) === '.glb') {
    header('Content-Type: model/gltf-binary');
    readfile($hedef);
    return true;
}

// Yerleşik sunucu, bulunamayan dosyaları index.php'ye düşürür (ör. /favicon.ico
// panel HTML'i olarak dönerdi). Apache gibi 404 döndürmek için burada durdurulur.
if ($hedef === false && $yol !== '/') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "404 — Bulunamadı.\n";
    return true;
}

// Diğer her şeyi (PHP sayfaları ve statik varlıklar) yerleşik sunucu işler.
return false;
