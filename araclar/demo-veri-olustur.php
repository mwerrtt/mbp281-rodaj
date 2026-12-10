<?php
/**
 * Rodaj — sentetik demo verisi oluşturucu (yalnızca komut satırı).
 *
 * Kullanım:
 *   php araclar/demo-veri-olustur.php            → data/ boşsa oluşturur
 *   php araclar/demo-veri-olustur.php --zorla    → mevcut demo verisinin üzerine yazar
 *   php araclar/demo-veri-olustur.php --dizin=/gecici/klasor   (testler için)
 *
 * Tüm kayıtlar uydurmadır; gerçek bir kişiye veya motosiklete ait değildir.
 * Demo hesabı: demo@rodaj.test / Rodaj2026! (yalnızca sunum ve test için).
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Bu araç yalnızca komut satırından çalışır.\n");
}

$secenekler = getopt('', ['zorla', 'dizin:']);
if (isset($secenekler['dizin'])) {
    define('RODAJ_TEST_VERI_DIZINI', rtrim((string) $secenekler['dizin'], '/'));
}

require_once __DIR__ . '/../lib/veri.php';
require_once __DIR__ . '/../lib/arac.php';

$dizin = veri_dizini();
if (!is_dir($dizin) && !mkdir($dizin, 0775, true)) {
    fwrite(STDERR, "Veri klasörü oluşturulamadı: $dizin\n");
    exit(1);
}

$bakimYolu = veri_yolu('bakim');
$kullaniciYolu = veri_yolu('kullanicilar');
if ((is_file($bakimYolu) || is_file($kullaniciYolu)) && !isset($secenekler['zorla'])) {
    fwrite(STDERR, "Veri dosyaları zaten var. Üzerine yazmak için --zorla kullanın (mevcut kayıtlar silinir).\n");
    exit(1);
}

$kullaniciId = yeni_kimlik();

// [tarih, tür, km, ücret (₺), not]
$satirlar = [
    ['2024-05-18', 'yag',           1000,  2350.00, 'Rodaj (alıştırma) dönemi sonrası ilk yağ değişimi. 10W-40, 3,2 L.'],
    ['2024-05-18', 'yag_filtresi',  1000,   480.00, 'İlk yağ değişimiyle birlikte filtre değişti.'],
    ['2024-06-09', 'zincir',        1950,   220.00, 'Temizlik ve zincir spreyi.'],
    ['2024-07-06', 'zincir',        3080,   220.00, 'Yağlama; gerginlik 25–35 mm aralığına ayarlandı.'],
    ['2024-08-03', 'zincir',        4150,   240.00, 'Ege turu öncesi yağlama.'],
    ['2024-08-31', 'yag',           6950,  2600.00, 'Ege turu dönüşü periyodik yağ değişimi.'],
    ['2024-09-01', 'zincir',        7050,   240.00, 'Tur sonrası zincir temizliği.'],
    ['2024-10-12', 'zincir',        8200,   260.00, ''],
    ['2024-11-16', 'diger',         9100,  1850.00, 'Kış öncesi akü değişimi (12 V, 8 Ah).'],
    ['2025-03-22', 'zincir',        9400,   280.00, 'Kış sonrası temizlik ve yağlama.'],
    ['2025-04-19', 'zincir',       10600,   280.00, ''],
    ['2025-05-10', 'yag',          12050,  2950.00, 'Periyodik bakım.'],
    ['2025-05-10', 'yag_filtresi', 12050,   650.00, 'Muadil filtre kullanıldı.'],
    ['2025-05-31', 'hava_filtresi',12600,   890.00, 'Toprak yol kullanımı sonrası değiştirildi.'],
    ['2025-05-31', 'zincir',       12600,   300.00, ''],
    ['2025-06-21', 'lastik',       13400, 11800.00, 'Ön ve arka lastik değişimi (120/70 ve 160/60), balans dahil.'],
    ['2025-07-12', 'zincir',       13700,   300.00, ''],
    ['2025-08-02', 'balata',       14700,  1780.00, 'Ön fren balatası değişti; disk kalınlığı ölçüldü, sınırın üzerinde.'],
    ['2025-08-23', 'zincir',       15900,   320.00, ''],
    ['2025-09-27', 'zincir',       17050,   320.00, 'Gerginlik ayarı yapıldı.'],
    ['2025-10-25', 'zincir',       18500,  7450.00, 'Zincir-dişli seti değişimi (520 hatve, O-ring).'],
    ['2025-11-15', 'diger',        18900,  1200.00, 'Kış öncesi genel kontrol: fren hidroliği seviyesi ve far ayarı.'],
    ['2026-03-14', 'yag',          19980,  3400.00, 'Periyodik yağ değişimi. Filtre bir sonraki bakıma bırakıldı.'],
    ['2026-03-14', 'zincir',       19980,   350.00, 'Kış sonrası temizlik.'],
    ['2026-04-25', 'zincir',       21100,   350.00, ''],
    ['2026-06-06', 'zincir',       22150,   380.00, ''],
    ['2026-07-18', 'zincir',       23050,   380.00, ''],
    ['2026-08-29', 'zincir',       23950,   390.00, 'Uzun yol öncesi yağlama ve gerginlik kontrolü.'],
    ['2026-10-03', 'diger',        24200,   650.00, 'Sol ön sinyal ampulü değişti, aynalar ayarlandı.'],
];

$kayitlar = [];
foreach ($satirlar as $i => [$tarih, $tur, $km, $ucret, $not]) {
    $zaman = $tarih . 'T19:' . str_pad((string) (10 + $i % 40), 2, '0', STR_PAD_LEFT) . ':00+03:00';
    $kayitlar[] = [
        'id'           => yeni_kimlik(),
        'kullanici_id' => $kullaniciId,
        'tur'          => $tur,
        'tarih'        => $tarih,
        'km'           => $km,
        'ucret'        => $ucret,
        'not'          => $not,
        'olusturma'    => $zaman,
        'guncelleme'   => $zaman,
    ];
}

// Kilometre okumaları: bakım dışında sürücünün girdiği sayaç değerleri (sentetik).
$kmGecmisi = [];
foreach ([['2026-09-15', 24050], ['2026-10-20', 24280], ['2026-11-22', 24350]] as [$tarih, $km]) {
    $kmGecmisi = km_gecmisine_ekle($kmGecmisi, $tarih, $km);
}

// Demo hesabında kişisel fotoğraf yoktur; garaj katalogdaki lisanslı fotoğrafı gösterir.
// Önceki demo verisinden kalan fotoğraflar silinir.
foreach (glob(foto_dizini() . '/*.jpg') ?: [] as $eski) {
    unlink($eski);
}

const DEMO_KATALOG_ID = 'yamaha-mt-07';
$demoModel = katalog_bul(DEMO_KATALOG_ID);

$kullanicilar = [
    'kullanicilar' => [[
        'id'          => $kullaniciId,
        'eposta'      => 'demo@rodaj.test',
        'ad'          => 'Demo Sürücü',
        'parola_hash' => password_hash('Rodaj2026!', PASSWORD_DEFAULT, PAROLA_SECENEKLERI),
        'guncel_km'   => 24350,
        // Katalogdaki gerçek bir model; plaka, renk ve bakım kayıtları uydurmadır.
        // Model yılı kayıtlarla tutarlıdır: ilk (rodaj) yağ değişimi Mayıs 2024'te 1.000 km'de.
        // Üretici kataloğunda 2024 sürümü yoktur; garaj başka yılın üretici görselini değil,
        // atıflı Commons fotoğrafını gösterir (model yılları karıştırılmaz).
        'arac'        => ['katalog_id' => DEMO_KATALOG_ID, 'marka' => $demoModel['marka'] ?? 'Yamaha', 'model' => $demoModel['model'] ?? 'MT-07', 'yil' => 2024, 'plaka' => '35 RDJ 281', 'renk' => 'Gri', 'motor_cc' => $demoModel['motor_cc'] ?? 689, 'foto' => null],
        'araliklar'   => [],
        'km_gecmisi'  => $kmGecmisi,
        'okunan_bildirimler' => [],
    ]],
];

json_atomik_yaz($kullaniciYolu, $kullanicilar);
json_atomik_yaz($bakimYolu, ['kayitlar' => $kayitlar]);

echo 'Demo verisi oluşturuldu: ' . count($kayitlar) . " bakım kaydı, 1 deneme hesabı.\n";
echo "Klasör: $dizin\n";
