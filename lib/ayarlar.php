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

/** Süre kuralı: kalan gün bu değere eşit veya daha az ise bakım "yaklaşan" sayılır. */
const YAKLASAN_ESIK_GUN = 30;

/** Kullanıcının düzenleyebileceği aralık sınırları */
const ARALIK_KM_ALT = 100;
const ARALIK_KM_UST = 100000;
const ARALIK_AY_UST = 120;

/** Tahmini bakım tarihi için en az bu kadar günlük kullanım verisi gerekir. */
const TAHMIN_EN_AZ_GUN = 30;

/** km geçmişinde tutulacak en fazla kayıt */
const KM_GECMISI_SINIR = 200;

/** Araç fotoğrafı */
const FOTO_UST_BAYT   = 8 * 1024 * 1024;  // 8 MB (tarayıcı büyük fotoğrafı yüklemeden önce küçültür)
const FOTO_UST_PIKSEL = 40000000;         // 40 megapiksel
const FOTO_UZUN_KENAR = 1600;             // kaydedilen görüntünün en uzun kenarı (px)
const FOTO_KALITE     = 82;               // JPEG kalitesi

/** Arama metni sınırı */
const ARAMA_UZUNLUK_SINIR = 100;

/**
 * Bakım türleri.
 *  - etiket    : arayüzde görünen ad
 *  - aralik_km : örnek bakım aralığı (null = uyarı hesabına girmez)
 *  - aralik_ay : örnek süre aralığı (null = yalnızca kilometreye bakılır)
 *  - ikon      : assets/img/ikonlar.svg içindeki sembol
 *
 * Kullanıcı kendi aralıklarını Bakım planı sayfasından değiştirebilir; bu
 * değerler yalnızca başlangıç önerisidir.
 *
 * @return array<string, array{etiket: string, aralik_km: ?int, aralik_ay: ?int, ikon: string}>
 */
function bakim_turleri(): array
{
    return [
        'yag'           => ['etiket' => 'Motor yağı',    'aralik_km' => 6000,  'aralik_ay' => 12,   'ikon' => 'yag'],
        'yag_filtresi'  => ['etiket' => 'Yağ filtresi',  'aralik_km' => 12000, 'aralik_ay' => 24,   'ikon' => 'filtre'],
        'zincir'        => ['etiket' => 'Zincir bakımı', 'aralik_km' => 1000,  'aralik_ay' => null, 'ikon' => 'zincir'],
        'lastik'        => ['etiket' => 'Lastik',        'aralik_km' => 12000, 'aralik_ay' => 60,   'ikon' => 'lastik'],
        'balata'        => ['etiket' => 'Fren balatası', 'aralik_km' => 10000, 'aralik_ay' => null, 'ikon' => 'fren'],
        'hava_filtresi' => ['etiket' => 'Hava filtresi', 'aralik_km' => 12000, 'aralik_ay' => 24,   'ikon' => 'hava'],
        'buji'          => ['etiket' => 'Buji',          'aralik_km' => 12000, 'aralik_ay' => 24,   'ikon' => 'buji'],
        'diger'         => ['etiket' => 'Diğer',         'aralik_km' => null,  'aralik_ay' => null, 'ikon' => 'anahtar'],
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

/** Araç fotoğraflarının klasörü (veri klasörü içinde, web'e kapalı). */
function foto_dizini(): string
{
    return veri_dizini() . DIRECTORY_SEPARATOR . 'fotograflar';
}
