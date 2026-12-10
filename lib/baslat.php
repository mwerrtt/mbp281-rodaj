<?php
/**
 * Rodaj — her sayfanın başında çağrılan ortak başlatıcı.
 * Kütüphaneleri yükler, oturumu açar ve beklenmeyen hataları güvenli biçimde gösterir.
 */

declare(strict_types=1);

require_once __DIR__ . '/ayarlar.php';
require_once __DIR__ . '/veri.php';
require_once __DIR__ . '/dogrulama.php';
require_once __DIR__ . '/bakim.php';
require_once __DIR__ . '/arac.php';
require_once __DIR__ . '/baglam.php';
require_once __DIR__ . '/oturum.php';
require_once __DIR__ . '/gorunum.php';

// Hata ayrıntıları kullanıcıya gösterilmez, sunucu günlüğüne yazılır.
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Çıktı tamponu: sayfa yarıdayken hata olursa yarım sayfa yerine yalnızca hata sayfası gösterilir.
ob_start();

set_exception_handler(static function (Throwable $hata): void {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if ($hata instanceof VeriHatasi) {
        error_log('Rodaj veri hatası: ' . $hata->getMessage());
        hata_sayfasi(500, $hata->getMessage());
    }
    error_log('Rodaj beklenmeyen hata: ' . $hata->getMessage() . ' @ ' . $hata->getFile() . ':' . $hata->getLine());
    hata_sayfasi(500, 'Beklenmeyen bir hata oluştu. Lütfen daha sonra tekrar deneyin.');
});

oturum_baslat();
