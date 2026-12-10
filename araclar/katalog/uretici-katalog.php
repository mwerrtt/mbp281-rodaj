<?php
/**
 * Rodaj — üretici kataloğunu derler (yalnızca geliştirme; ağ erişimi yok).
 *
 *   php araclar/katalog/uretici-katalog.php
 *
 * Girdiler:
 *  - araclar/katalog/uretici/veri/<marka>.json  : uretici-topla.mjs manifestleri
 *  - araclar/katalog/onbellek/isleme.json        : uretici-isle.php sonuçları (yerel, depoda yok)
 *  - lib/motosiklet-katalogu.json                : Commons kataloğu (eşleştirme için)
 * Çıktılar:
 *  - lib/uretici-katalogu.json         : model → sürüm (model yılı · renk) listesi, kaynak adresleriyle
 *  - araclar/katalog/uretici/KAYNAKLAR.md : marka başına kaynak site, kullanım koşulları, engellenen sayfalar
 *
 * Görsel dosyaları depoya girmez (.gitignore); katalog yalnızca yolu ve özgün kaynak
 * adresini tutar. Uygulama dosyanın diskte olup olmadığını her istekte denetler.
 * Model yılları ve motor hacmi yalnızca üreticinin sayfasından okunduysa yazılır;
 * nesil bilgisi resmî kaynakta açıkça yazmadığı için null bırakılır.
 */

declare(strict_types=1);

$kok = dirname(__DIR__, 2);
$veriKlasoru = __DIR__ . '/uretici/veri';
$islemeDosyasi = __DIR__ . '/onbellek/isleme.json';
$commonsDosyasi = $kok . '/lib/motosiklet-katalogu.json';
$cikti = $kok . '/lib/uretici-katalogu.json';
$kaynakMd = __DIR__ . '/uretici/KAYNAKLAR.md';

/** Toplayıcı kimliği → katalogdaki marka kimliği. */
const MARKA_ESLE = ['mvagusta' => 'mv-agusta', 'harley' => 'harley-davidson'];

/** Yol dışı tutulan, karayolu dışı ya da kapsam dışı modeller (ad üzerinden). */
const KAPSAM_DISI = '/\b(SX|SX-F|XC|XC-F|MC|EX|TC|FC|FX|TX|MX|YZ\d*|KX\d*|RM-Z|CRF\d+R|EE|SX-E|TXT|E-?Ride|Electric|E-Pilot|Ninja e-1|Z e-1|Zeeho)\b/i';

function slug(string $s): string
{
    $s = strtr($s, ['ç' => 'c', 'Ç' => 'c', 'ğ' => 'g', 'Ğ' => 'g', 'ı' => 'i', 'İ' => 'i', 'ö' => 'o', 'Ö' => 'o', 'ş' => 's', 'Ş' => 's', 'ü' => 'u', 'Ü' => 'u', 'é' => 'e', 'É' => 'e']);
    $s = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $s));
    return trim($s, '-');
}

/** Eşleştirme anahtarı: yalnızca harf ve rakam. */
function anahtar(string $marka, string $model): string
{
    $a = str_replace('-', '', slug($model));
    if ($marka === 'yamaha') {
        $a = (string) preg_replace('/^yzf/', '', $a);
    }
    return $a;
}

function json_oku(string $dosya): ?array
{
    $ham = is_file($dosya) ? file_get_contents($dosya) : false;
    $v = is_string($ham) ? json_decode($ham, true) : null;
    return is_array($v) ? $v : null;
}

function yaz_atomik(string $dosya, string $icerik): void
{
    $gecici = $dosya . '.tmp';
    if (file_put_contents($gecici, $icerik) === false || !rename($gecici, $dosya)) {
        throw new RuntimeException('Yazılamadı: ' . $dosya);
    }
}

$commons = json_oku($commonsDosyasi) ?? throw new RuntimeException('Commons kataloğu okunamadı');
$isleme = json_oku($islemeDosyasi) ?? [];
$markaAdi = [];
foreach ($commons['markalar'] as $mk) {
    $markaAdi[$mk['id']] = $mk['ad'];
}
$commonsIndeks = [];
foreach ($commons['modeller'] as $m) {
    $mid = slug($m['marka']) === 'bmw' ? 'bmw' : slug($m['marka']);
    $commonsIndeks[$mid][anahtar($mid, $m['model'])] = $m;
}

/** Üretici adı Commons modeline uyuyor mu? Tam eşleşme ya da yalnızca hacim eki farkı (PCX ↔ PCX125). */
function commons_eslesme(array $indeks, string $marka, string $model): ?array
{
    $a = anahtar($marka, $model);
    if (isset($indeks[$marka][$a])) {
        return $indeks[$marka][$a];
    }
    foreach ($indeks[$marka] ?? [] as $ca => $m) {
        if ($ca !== '' && str_starts_with($a, $ca) && preg_match('/^\d{2,4}$/', substr($a, strlen($ca)))) {
            return $m;
        }
    }
    return null;
}

$modeller = [];
$kaynaklar = [];
/** Resmî sitesinden görsel toplanamayan markalar ve nedeni (koruma aşılmaz). */
const ERISILEMEYEN = [
    ['marka' => 'Ducati', 'site' => 'https://www.ducati.com/', 'neden' => 'Site otomatik tarayıcıya 403 döndürüyor (bot koruması).'],
    ['marka' => 'Aprilia', 'site' => 'https://www.aprilia.com/', 'neden' => 'Site otomatik tarayıcıya 403 döndürüyor (Piaggio grubu bot koruması).'],
    ['marka' => 'Moto Guzzi', 'site' => 'https://www.motoguzzi.com/', 'neden' => 'Site otomatik tarayıcıya 403 döndürüyor (Piaggio grubu bot koruması).'],
    ['marka' => 'Vespa', 'site' => 'https://www.vespa.com/', 'neden' => 'Site otomatik tarayıcıya 403 döndürüyor (Piaggio grubu bot koruması).'],
    ['marka' => 'Benelli', 'site' => 'https://www.benelli.com/', 'neden' => 'Ürün listesi sayfası 404 döndürüyor; tutarlı bir model kataloğu bulunamadı.'],
    ['marka' => 'Royal Enfield', 'site' => 'https://www.royalenfield.com/', 'neden' => 'Model sayfaları renk seçeneği görsellerini tutarlı bir stüdyo kadrajında sunmuyor.'],
    ['marka' => 'TVS', 'site' => 'https://www.tvsmotor.com/', 'neden' => 'Model sayfaları ürün görseli yerine kampanya afişleri sunuyor.'],
];
$kullanilanSurum = [];
$sayac = ['gorsel' => 0, 'atlanan' => 0, 'kapsam_disi' => 0];
foreach (glob($veriKlasoru . '/*.json') ?: [] as $dosya) {
    $k = json_oku($dosya);
    if ($k === null) {
        continue;
    }
    $marka = MARKA_ESLE[$k['id']] ?? $k['id'];
    $kaynaklar[$marka] = [
        'marka' => $markaAdi[$marka] ?? $k['marka'],
        'site' => $k['site'] ?? null,
        'kosullar' => $k['kosullar'] ?? null,
        'not' => $k['not'] ?? null,
        'engel' => array_values(array_unique(array_map(static fn ($e) => $e['url'], $k['engel'] ?? []))),
        'toplama' => $k['toplama'] ?? null,
    ];
    foreach ($k['modeller'] as $m) {
        $ad = trim((string) preg_replace('/\s+/', ' ', (string) $m['ad']));
        if ($ad === '' || preg_match(KAPSAM_DISI, $ad)) {
            $sayac['kapsam_disi']++;
            continue;
        }
        $eslesen = commons_eslesme($commonsIndeks, $marka, $ad);
        $id = $eslesen['id'] ?? ($marka . '-' . slug($ad));
        $modeller[$id] ??= [
            'id' => $id,
            'marka' => $markaAdi[$marka] ?? $k['marka'],
            'marka_id' => $marka,
            'model' => $eslesen['model'] ?? $ad,
            'uretici_adi' => $ad,
            'kategori' => $m['kategori'] ?? null,
            'motor_cc' => null,
            'commons' => $eslesen !== null,
            'kaynak_site' => $k['site'] ?? null,
            'surumler' => [],
        ];
        $hedef = &$modeller[$id];
        $hedef['kategori'] ??= $m['kategori'] ?? null;
        if (is_int($m['cc'] ?? null) && $hedef['motor_cc'] === null) {
            $hedef['motor_cc'] = $m['cc'];
        }
        foreach ($m['gorseller'] as $g) {
            $sonuc = is_string($g['ham'] ?? null) ? ($isleme[basename($g['ham'])] ?? null) : null;
            if (!is_array($sonuc) || !is_string($sonuc['cikti'] ?? null)) {
                $sayac['atlanan']++;
                continue;
            }
            $sid = str_replace('/', '-', substr($sonuc['cikti'], strlen('assets/images/uretici/'), -5));
            // Aynı ham görsel iki ayrı üretici kaydında geçebilir (ör. aynı model iki
            // listede). İşlenmiş dosya tektir; yalnızca yolu bu kaydın yılını taşıyan
            // ilk kayıt onu kullanır. Böylece model yılları hiçbir zaman karışmaz.
            $yilKlasoru = is_int($m['yil'] ?? null) ? (string) $m['yil'] : 'guncel';
            if (isset($kullanilanSurum[$sid]) || !str_contains($sonuc['cikti'], "/$yilKlasoru/")) {
                $sayac['yinelenen'] = ($sayac['yinelenen'] ?? 0) + 1;
                continue;
            }
            $kullanilanSurum[$sid] = true;
            foreach ($hedef['surumler'] as $s) {
                if ($s['id'] === $sid || $s['kaynak_gorsel'] === $g['url']) {
                    continue 2;
                }
            }
            $hedef['surumler'][] = [
                'id' => $sid,
                'yil' => is_int($m['yil'] ?? null) ? $m['yil'] : null,
                'nesil' => null,
                'renk' => is_string($g['renk'] ?? null) && $g['renk'] !== '' ? $g['renk'] : null,
                'aci' => $g['aci'] ?? null,
                'gorsel' => $sonuc['cikti'],
                'gorsel_kucuk' => $sonuc['kucuk'] ?? null,
                'gorsel_surumu' => isset($sonuc['maske_surumu']) ? substr($sonuc['maske_surumu'], 0, 12) : null,
                'kaynak_en' => $sonuc['kaynak_en'] ?? null,
                'kaynak_gorsel' => $g['url'],
                'kaynak_sayfa' => $m['sayfa'] ?? null,
            ];
            $sayac['gorsel']++;
        }
        unset($hedef);
    }
}

// Sürümü olmayan modeller (görselleri işlenemeyen) katalogda yer almaz; sıralama:
// marka, model; sürümler yeniden eskiye, sonra renge göre.
$modeller = array_filter($modeller, static fn ($m) => $m['surumler'] !== []);
foreach ($modeller as &$m) {
    usort($m['surumler'], static fn ($a, $b) => [($b['yil'] ?? 0), $a['renk'] ?? 'zzz'] <=> [($a['yil'] ?? 0), $b['renk'] ?? 'zzz']);
}
unset($m);
uasort($modeller, static fn ($a, $b) => [$a['marka'], strnatcasecmp($a['model'], $b['model'])] <=> [$b['marka'], 0]);
$modeller = array_values($modeller);

$yillar = [];
foreach ($modeller as $m) {
    foreach ($m['surumler'] as $s) {
        $yillar[$m['id'] . '|' . ($s['yil'] ?? '-')] = true;
    }
}
$ozet = [
    'marka' => count(array_unique(array_column($modeller, 'marka_id'))),
    'model' => count($modeller),
    'model_yili' => count($yillar),
    'surum' => $sayac['gorsel'],
    'commons_ile_eslesen' => count(array_filter($modeller, static fn ($m) => $m['commons'])),
];

$veri = [
    'surum' => 1,
    'aciklama' => 'Üreticilerin resmî sitelerinden toplanan model yılı ve renk sürümleri. Görseller yerel önbellektedir ve depoya dahil değildir.',
    'ozet' => $ozet,
    'kaynaklar' => $kaynaklar,
    'erisilemeyen' => ERISILEMEYEN,
    'modeller' => $modeller,
];
yaz_atomik($cikti, json_encode($veri, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");

// Kaynak listesi
$md = "# Üretici görsel kaynakları\n\n";
$md .= "Bu liste `php araclar/katalog/uretici-katalog.php` tarafından üretilir. Görseller markaların resmî sitelerinden, yalnızca kişisel ve yerel kullanım için indirilir; depoya ve dağıtıma dahil edilmez (`assets/images/uretici/` ve `araclar/katalog/onbellek/` .gitignore içindedir). Her sürümün özgün görsel adresi ve ürün sayfası `lib/uretici-katalogu.json` içinde saklanır. Görsellerin telif hakları ilgili üreticilere aittir.\n\n";
$md .= "| Marka | Kaynak site | Kullanım koşulları | Model | Sürüm | Not |\n|---|---|---|---:|---:|---|\n";
$markaSayim = [];
foreach ($modeller as $m) {
    $markaSayim[$m['marka_id']]['model'] = ($markaSayim[$m['marka_id']]['model'] ?? 0) + 1;
    $markaSayim[$m['marka_id']]['surum'] = ($markaSayim[$m['marka_id']]['surum'] ?? 0) + count($m['surumler']);
}
ksort($kaynaklar);
foreach ($kaynaklar as $id => $kn) {
    $not = $kn['not'] ?? '';
    if ($kn['engel'] !== []) {
        $not .= ($not !== '' ? ' ' : '') . count($kn['engel']) . ' sayfa 403/401 döndürdü ve atlandı.';
    }
    $md .= sprintf("| %s | %s | %s | %d | %d | %s |\n", $kn['marka'], $kn['site'] ?? '—', $kn['kosullar'] ?? 'Sitenin yasal uyarı sayfası', $markaSayim[$id]['model'] ?? 0, $markaSayim[$id]['surum'] ?? 0, $not);
}
$md .= "\nResmî sitesinden görsel alınamayan markalar (Commons fotoğrafı kullanılmaya devam eder):\n\n";
foreach (ERISILEMEYEN as $e) {
    $md .= "- {$e['marka']} ({$e['site']}): {$e['neden']}\n";
}
yaz_atomik($kaynakMd, $md);

printf("Marka: %d, model: %d, model yılı: %d, sürüm (görsel): %d, Commons ile eşleşen: %d; işlenmemiş görsel: %d, kapsam dışı model: %d\n",
    $ozet['marka'], $ozet['model'], $ozet['model_yili'], $ozet['surum'], $ozet['commons_ile_eslesen'], $sayac['atlanan'], $sayac['kapsam_disi']);
