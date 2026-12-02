<?php
/**
 * Rodaj — tek ayar dosyası.
 *
 * Bakım türleri, örnek bakım aralıkları, "yaklaşan bakım" eşiği ve doğrulama
 * sınırları yalnızca burada tanımlanır. Değer değiştirmek için bu dosyayı
 * düzenlemek yeterlidir; başka dosyada sabit sayı tutulmaz.
 *
 * ÖNEMLİ: Aşağıdaki bakım aralıkları ÖRNEK değerlerdir. Motosikletinizin
 * üretici bakım kılavuzunun yerini tutmaz; kendi kılavuzunuza göre düzenleyin.
 */

declare(strict_types=1);

date_default_timezone_set('Europe/Istanbul');

/** Kalan kilometre bu değere eşit veya daha az ise bakım "yaklaşan" sayılır. */
const YAKLASAN_ESIK_KM = 500;

/** Doğrulama sınırları */
const KM_UST_SINIR     = 1000000;   // km
const UCRET_UST_SINIR  = 1000000;   // ₺
const NOT_UZUNLUK_SINIR = 1000;     // karakter
const EN_ESKI_TARIH    = '1950-01-01';

/** Giriş denemesi sınırı (oturum başına) */
const GIRIS_DENEME_SINIRI = 5;
const GIRIS_KILIT_SANIYE  = 60;

/** password_hash maliyeti PHP sürümünden bağımsız sabit tutulur (8.0 ve 8.4+ farklı varsayılan kullanır). */
const PAROLA_SECENEKLERI = ['cost' => 12];

/** Aralıkların örnek olduğunu kullanıcıya gösteren ortak metin. */
const ARALIK_UYARI_METNI = 'Bakım aralıkları örnek değerlerdir; motosikletinizin üretici bakım kılavuzunun yerini tutmaz.';

/**
 * Bakım türleri.
 *  - etiket    : arayüzde görünen ad
 *  - aralik_km : örnek bakım aralığı (null = uyarı hesabına girmez)
 *  - parcalar  : 3D modelde ilişkili düğüm adları
 *
 * @return array<string, array{etiket: string, aralik_km: ?int, parcalar: string[]}>
 */
function bakim_turleri(): array
{
    return [
        'yag'           => ['etiket' => 'Motor yağı',    'aralik_km' => 6000,  'parcalar' => ['motor']],
        'yag_filtresi'  => ['etiket' => 'Yağ filtresi',  'aralik_km' => 12000, 'parcalar' => ['motor']],
        'zincir'        => ['etiket' => 'Zincir bakımı', 'aralik_km' => 1000,  'parcalar' => ['zincir']],
        'lastik'        => ['etiket' => 'Lastik',        'aralik_km' => 12000, 'parcalar' => ['teker_on', 'teker_arka']],
        'balata'        => ['etiket' => 'Fren balatası', 'aralik_km' => 10000, 'parcalar' => ['fren_on', 'fren_arka']],
        'hava_filtresi' => ['etiket' => 'Hava filtresi', 'aralik_km' => 12000, 'parcalar' => ['motor']],
        'buji'          => ['etiket' => 'Buji',          'aralik_km' => 12000, 'parcalar' => ['motor']],
        'diger'         => ['etiket' => 'Diğer',         'aralik_km' => null,  'parcalar' => []],
    ];
}

/**
 * Veri dizini. Sabit yol kullanılır; HTTP isteğinden yol kabul edilmez.
 * Yalnızca komut satırı testleri RODAJ_TEST_VERI_DIZINI sabitiyle geçici
 * bir dizin seçebilir.
 */
function veri_dizini(): string
{
    if (PHP_SAPI === 'cli' && defined('RODAJ_TEST_VERI_DIZINI')) {
        return (string) constant('RODAJ_TEST_VERI_DIZINI');
    }
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data';
}
