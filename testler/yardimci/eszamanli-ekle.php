<?php
/**
 * Eşzamanlı yazma testi yardımcısı: verilen geçici veri klasörüne N kayıt ekler.
 *   php testler/yardimci/eszamanli-ekle.php <geçici-klasör> <adet>
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc < 3) {
    exit(2);
}
define('RODAJ_TEST_VERI_DIZINI', $argv[1]);
require_once __DIR__ . '/../../lib/veri.php';

$adet = (int) $argv[2];
for ($i = 0; $i < $adet; $i++) {
    veri_guncelle(['bakim'], static function (array $v) use ($i): array {
        $v['bakim']['kayitlar'][] = [
            'id' => yeni_kimlik(), 'kullanici_id' => 'k1', 'tur' => 'zincir', 'tarih' => '2026-01-01',
            'km' => 1000 + $i, 'ucret' => 10.0, 'not' => 'eşzamanlı ' . getmypid(),
            'olusturma' => '2026-01-01T00:00:00+03:00', 'guncelleme' => '2026-01-01T00:00:00+03:00',
        ];
        usleep(random_int(0, 2000)); // yarış koşulunu kışkırtmak için
        return ['bakim' => $v['bakim']];
    });
}
exit(0);
