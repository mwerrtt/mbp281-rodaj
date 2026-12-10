<?php
/**
 * Rodaj — motosiklet kataloğunu ve yerel görselleri üretir (yalnızca geliştirme).
 *
 *   php araclar/katalog/olustur.php <arastirma-klasoru>
 *
 * Girdiler:
 *  - araclar/katalog/markalar.php : katalogdaki markalar (sıra korunur)
 *  - araclar/katalog/secimler.php : elle doğrulanmış modeller ve seçilen Commons dosyası
 *  - <arastirma-klasoru>/adaylar-*.json : arastir.php çıktısı (lisans/yazar bilgisi)
 * Çıktılar:
 *  - lib/motosiklet-katalogu.json
 *  - assets/images/motorcycles/<marka>/<model>.webp (1600×1000) ve -800.webp (800×500)
 *  - assets/images/motorcycles/KAYNAKLAR.md (atıf listesi)
 *
 * Görsel işleme: Commons'un 1920 px küçültmesi indirilir (yoksa özgün dosya),
 * oran korunarak 16:10 kadraja kırpılır (yalnızca kırpma ve eşit ölçekleme;
 * geometri bozulmaz), WebP'ye çevrilir. Meta veri (EXIF/GPS) yazılmaz.
 * Lisans: CC BY-SA görsellerden üretilen kırpılmış sürümler aynı lisansla paylaşılır.
 */

declare(strict_types=1);

$arastirma = $argv[1] ?? '';
if ($arastirma === '' || !is_dir($arastirma)) {
    fwrite(STDERR, "Kullanım: php olustur.php <arastirma-klasoru>\n");
    exit(1);
}
$kok = dirname(__DIR__, 2);
$markalar = require __DIR__ . '/markalar.php';
$secimler = require __DIR__ . '/secimler.php';
const UA = 'RodajKatalogArastirma/1.0 (universite ders projesi; tek seferlik katalog arastirmasi; PHP-curl)';
const LISANS_IZINLI = '/^(CC0( 1\.0)?|Public domain|CC BY \d\.\d|CC BY-SA \d\.\d)$/';

// Araştırma çıktısındaki aday bilgileri (dosya adına göre).
$adaylar = [];
foreach (glob("$arastirma/adaylar-*.json") as $f) {
    foreach (json_decode((string) file_get_contents($f), true) as $k) {
        foreach ($k['adaylar'] as $a) {
            $adaylar[$a['dosya']] = $a;
        }
    }
}

function indir(string $url): ?string
{
    static $son = 0.0;
    for ($deneme = 0; $deneme < 5; $deneme++) {
        $bekle = 2.0 - (microtime(true) - $son);
        if ($bekle > 0) {
            usleep((int) ($bekle * 1e6));
        }
        $son = microtime(true);
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_USERAGENT => UA, CURLOPT_TIMEOUT => 90, CURLOPT_FOLLOWLOCATION => true]);
        $govde = curl_exec($ch);
        $kod = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($kod === 200 && is_string($govde)) {
            return $govde;
        }
        if ($kod === 404 || $kod === 400) {
            return null;
        }
        fwrite(STDERR, "  HTTP $kod, bekleniyor\n");
        sleep(min(60, 10 * ($deneme + 1)));
    }
    return null;
}

/** Commons standart küçültme adresi (1920 px). */
function kucultme_adresi(string $ozgun, int $en): string
{
    $parcalar = explode('/wikipedia/commons/', strtok($ozgun, '?'), 2);
    $ad = basename($parcalar[1]);
    return $parcalar[0] . '/wikipedia/commons/thumb/' . $parcalar[1] . '/' . $en . 'px-' . $ad;
}

function webp_yaz(GdImage $im, string $hedef, int $kalite): void
{
    $gecici = $hedef . '.png';
    imagepng($im, $gecici, 1);
    $cwebp = trim((string) shell_exec('command -v cwebp'));
    if ($cwebp !== '') {
        exec(escapeshellarg($cwebp) . ' -quiet -q ' . $kalite . ' -m 6 -metadata none ' . escapeshellarg($gecici) . ' -o ' . escapeshellarg($hedef), $_, $durum);
        if ($durum !== 0) {
            throw new RuntimeException("cwebp başarısız: $hedef");
        }
    } else {
        imagewebp($im, $hedef, $kalite);
    }
    unlink($gecici);
}

/** Oran korunarak hedef orana kırp (odak 0..1), sonra ölçekle. */
function kirp_olcekle(GdImage $kaynak, int $en, int $boy, float $odakX, float $odakY): GdImage
{
    $w = imagesx($kaynak);
    $h = imagesy($kaynak);
    $hedefOran = $en / $boy;
    if ($w / $h > $hedefOran) {
        $kw = (int) round($h * $hedefOran);
        $kh = $h;
    } else {
        $kw = $w;
        $kh = (int) round($w / $hedefOran);
    }
    $kx = (int) round(max(0, min($w - $kw, $odakX * $w - $kw / 2)));
    $ky = (int) round(max(0, min($h - $kh, $odakY * $h - $kh / 2)));
    $hedef = imagecreatetruecolor($en, $boy);
    imagecopyresampled($hedef, $kaynak, 0, 0, $kx, $ky, $en, $boy, $kw, $kh);
    return $hedef;
}

// Önceki katalog: kaynak dosyası değişen görseller yeniden üretilir.
$onceki = [];
if (is_file("$kok/lib/motosiklet-katalogu.json")) {
    foreach (json_decode((string) file_get_contents("$kok/lib/motosiklet-katalogu.json"), true)['modeller'] ?? [] as $m) {
        $onceki[$m['id']] = $m['gorsel_dosya'] ?? null;
    }
}
$modeller = [];
$kimlikler = [];
$gorselSayisi = 0;
$atiflar = [];
$eksik = [];
foreach ($secimler as $s) {
    if (isset($kimlikler[$s['id']])) {
        throw new RuntimeException('Yinelenen kimlik: ' . $s['id']);
    }
    $kimlikler[$s['id']] = true;
    $kayit = [
        'id' => $s['id'],
        'marka' => $s['marka'],
        'model' => $s['model'],
        'yil_baslangic' => $s['yil_baslangic'] ?? null,
        'yil_bitis' => $s['yil_bitis'] ?? null,
        'motor_cc' => $s['motor_cc'] ?? null,
        'kategori' => $s['kategori'] ?? null,
        'bilgi_kaynagi' => $s['bilgi_kaynagi'] ?? null,
        'gorsel' => null, 'gorsel_kucuk' => null, 'gorsel_kaynak' => null, 'gorsel_dosya' => null,
        'gorsel_yazar' => null, 'gorsel_lisans' => null, 'gorsel_lisans_url' => null,
    ];
    $dosya = $s['gorsel'] ?? null;
    if ($dosya !== null) {
        $a = $adaylar[$dosya] ?? null;
        if ($a === null) {
            throw new RuntimeException("Aday bulunamadı: $dosya");
        }
        $lisans = preg_replace('/^Public Domain$/i', 'Public domain', trim($a['lisans']));
        if (!preg_match(LISANS_IZINLI, $lisans)) {
            throw new RuntimeException("Lisans kabul edilmedi ($lisans): $dosya");
        }
        $markaKlasor = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $s['marka']));
        $markaKlasor = trim($markaKlasor, '-');
        $modelAd = substr($s['id'], strlen($markaKlasor) + 1) ?: $s['id'];
        $klasor = "$kok/assets/images/motorcycles/$markaKlasor";
        $buyuk = "$klasor/$modelAd.webp";
        $kucuk = "$klasor/$modelAd-800.webp";
        if (!is_file($buyuk) || !is_file($kucuk) || ($onceki[$s['id']] ?? null) !== $dosya || ($s['yeniden'] ?? false)) {
            @mkdir($klasor, 0775, true);
            $veri = $a['en'] > 1920 ? indir(kucultme_adresi($a['url'], 1920)) : null;
            $veri ??= indir((string) strtok($a['url'], '?'));
            $im = $veri !== null ? @imagecreatefromstring($veri) : false;
            if ($im === false) {
                // Geçici hata (ör. hız sınırı): kayıt görselsiz yazılır, sonraki çalıştırmada yeniden denenir.
                fwrite(STDERR, "  EKSİK (indirilemedi, yeniden çalıştırın): $dosya\n");
                $eksik[] = $dosya;
                $modeller[] = $kayit;
                continue;
            }
            $ox = (float) ($s['odak'][0] ?? 0.5);
            $oy = (float) ($s['odak'][1] ?? 0.5);
            webp_yaz(kirp_olcekle($im, 1600, 1000, $ox, $oy), $buyuk, 80);
            webp_yaz(kirp_olcekle($im, 800, 500, $ox, $oy), $kucuk, 78);
            fwrite(STDERR, sprintf("  %-28s %5.0f KB + %4.0f KB\n", $s['id'], filesize($buyuk) / 1024, filesize($kucuk) / 1024));
        }
        $yazar = trim(preg_replace('/\s+/', ' ', $s['yazar'] ?? $a['yazar']));
        $kayit = array_merge($kayit, [
            'gorsel' => "assets/images/motorcycles/$markaKlasor/$modelAd.webp",
            'gorsel_kucuk' => "assets/images/motorcycles/$markaKlasor/$modelAd-800.webp",
            'gorsel_kaynak' => $a['sayfa'],
            'gorsel_dosya' => $dosya,
            'gorsel_yazar' => $yazar !== '' ? $yazar : null,
            'gorsel_lisans' => $lisans,
            'gorsel_lisans_url' => $a['lisans_url'] ?? null,
        ]);
        $gorselSayisi++;
        $atiflar[] = sprintf('| %s %s | [%s](%s) | %s | %s |', $s['marka'], $s['model'], str_replace('|', '/', $dosya), $a['sayfa'],
            str_replace('|', '/', $kayit['gorsel_yazar'] ?? 'Bilinmiyor'), $kayit['gorsel_lisans_url'] !== null ? "[$lisans]({$kayit['gorsel_lisans_url']})" : $lisans);
    }
    $modeller[] = $kayit;
}

// Katalogda artık kullanılmayan (reddedilen) görselleri kaldır.
$kullanilan = [];
foreach ($modeller as $m) {
    if ($m['gorsel'] !== null) {
        $kullanilan["$kok/{$m['gorsel']}"] = true;
        $kullanilan["$kok/{$m['gorsel_kucuk']}"] = true;
    }
}
foreach (glob("$kok/assets/images/motorcycles/*/*.webp") ?: [] as $f) {
    if (!isset($kullanilan[$f])) {
        unlink($f);
        fwrite(STDERR, '  kaldırıldı: ' . substr($f, strlen($kok) + 1) . "\n");
    }
}
foreach (glob("$kok/assets/images/motorcycles/*", GLOB_ONLYDIR) ?: [] as $d) {
    @rmdir($d); // boşsa
}

$katalog = [
    'surum' => 1,
    'aciklama' => 'Rodaj motosiklet kataloğu. Teknik bilgiler bilgi_kaynagi bağlantısından elle doğrulanmıştır; doğrulanamayan alanlar null bırakılmıştır. Görseller Wikimedia Commons kaynaklıdır, yazar ve lisans bilgileri her kayıttadır.',
    'markalar' => array_map(static fn (array $m): array => ['id' => $m[0], 'ad' => $m[1]], $markalar),
    'modeller' => $modeller,
];
file_put_contents("$kok/lib/motosiklet-katalogu.json", json_encode($katalog, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");

$md = "# Motosiklet görselleri — kaynaklar ve lisanslar\n\n"
    . "Bu klasördeki bütün fotoğraflar Wikimedia Commons'tan alınmıştır. Her görsel 16:10 oranına kırpılmış, küçültülmüş ve WebP biçimine dönüştürülmüştür; "
    . "başka bir değişiklik yapılmamıştır. CC BY-SA lisanslı görsellerin bu sürümleri de aynı lisansla (CC BY-SA, ilgili sürüm) paylaşılır. "
    . "Görseller temsilîdir; uygulamada kullanıcının kendi motosikletini göstermez. Marka adları sahiplerine aittir.\n\n"
    . "Liste `araclar/katalog/olustur.php` tarafından üretilir.\n\n"
    . "| Model | Commons dosyası | Yazar | Lisans |\n|---|---|---|---|\n" . implode("\n", $atiflar) . "\n";
file_put_contents("$kok/assets/images/motorcycles/KAYNAKLAR.md", $md);

printf("Katalog: %d marka, %d model, %d görsel.\n", count($markalar), count($modeller), $gorselSayisi);
if ($eksik !== []) {
    printf("Uyarı: %d görsel indirilemedi; betiği yeniden çalıştırın.\n", count($eksik));
    exit(2);
}
