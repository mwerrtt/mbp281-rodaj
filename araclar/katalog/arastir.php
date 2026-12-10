<?php
/**
 * Rodaj — katalog araştırma betiği (yalnızca geliştirme, ağ erişimi gerekir).
 *
 * tohum.php'deki her aday için:
 *  1. İngilizce Wikipedia'da makaleyi bulur, bilgi kutusundan üretim yılı,
 *     sınıf ve motor alanlarını HAM olarak çıkarır (elle doğrulanır).
 *  2. Wikimedia Commons'ta model kategorisini bulur; kategorideki (ve bir
 *     alt seviyedeki) dosyalardan yalnızca yeniden kullanıma açık lisanslı
 *     (CC0, kamu malı, CC BY, CC BY-SA), yatay ve en az 1200 px genişlikteki
 *     JPEG/PNG görselleri aday olarak listeler ve küçük önizlemelerini indirir.
 *
 *   php araclar/katalog/arastir.php <cikti-klasoru>
 *
 * Sonuç <cikti>/adaylar-<parca>.json ve <cikti>/onizleme/*.jpg. Görsel seçimi
 * otomatik yapılmaz; önizlemeler gözle incelenip secimler.php'ye yazılır.
 */

declare(strict_types=1);

$cikti = $argv[1] ?? '';
if ($cikti === '' || !is_dir($cikti)) {
    fwrite(STDERR, "Kullanım: php arastir.php <var-olan-cikti-klasoru>\n");
    exit(1);
}
@mkdir("$cikti/onizleme");
$tohum = require __DIR__ . '/tohum.php';
const UA = 'RodajKatalogArastirma/1.0 (universite ders projesi; tek seferlik katalog arastirmasi; PHP-curl)';

/**
 * Wikimedia hız sınırlarına uyan GET: istekler arasında aynı sunucuya en az 2 sn (görsel sunucusuna 0,6 sn) arayla gider,
 * HTTP 429/503'te Retry-After kadar bekleyip en fazla 4 kez yeniden dener.
 */
function getir(string $url): ?string
{
    static $son = [];
    $sunucu = (string) parse_url($url, PHP_URL_HOST);
    $aralik = $sunucu === 'upload.wikimedia.org' ? 0.6 : 2.0;
    for ($deneme = 0; $deneme < 5; $deneme++) {
        $bekle = $aralik - (microtime(true) - ($son[$sunucu] ?? 0.0));
        if ($bekle > 0) {
            usleep((int) ($bekle * 1e6));
        }
        $son[$sunucu] = microtime(true);
        $basliklar = [];
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_USERAGENT => UA, CURLOPT_TIMEOUT => 40, CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $satir) use (&$basliklar): int {
                if (stripos($satir, 'retry-after:') === 0) {
                    $basliklar['retry'] = (int) trim(substr($satir, 12));
                }
                return strlen($satir);
            }]);
        $govde = curl_exec($ch);
        $kod = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($kod === 200 && is_string($govde)) {
            return $govde;
        }
        if ($kod === 404) {
            return null;
        }
        $sure = min(120, max(5, $basliklar['retry'] ?? 10 * ($deneme + 1)));
        fwrite(STDERR, "  HTTP $kod, {$sure} sn bekleniyor\n");
        sleep($sure);
    }
    return null;
}

function api(string $site, array $p): array
{
    $p += ['format' => 'json', 'formatversion' => '2'];
    $json = getir("https://$site/w/api.php?" . http_build_query($p));
    return $json !== null ? (json_decode($json, true) ?: []) : [];
}

function bilgi_kutusu(string $wikitext, string $alan): ?string
{
    if (preg_match('/^\s*\|\s*' . preg_quote($alan, '/') . '\s*=\s*(.+)$/mi', $wikitext, $m)) {
        return trim(preg_replace('/<ref[^>]*\/>|<ref.*?<\/ref>/s', '', $m[1]));
    }
    return null;
}

$izinli = '/^(CC0|Public domain|PD|CC BY(-SA)? \d(\.\d)?|CC BY(-SA)?(\s|$))/i';
$dislanan = '/engine|dashboard|cockpit|instrument|detail|close.?up|crash|exhaust|headlight|taillight|brake|logo|badge|interior|display|tft|speedometer/i';

// İsteğe bağlı paralel çalışma: php arastir.php <cikti> <parca> <toplam>
$parca = (int) ($argv[2] ?? 0);
$toplam = max(1, (int) ($argv[3] ?? 1));
// Sonuç her modelden sonra yazılır; yeniden çalıştırınca tamamlanan modeller atlanır.
$dosya = "$cikti/adaylar-$parca.json";
$sonuc = is_file($dosya) ? (json_decode((string) file_get_contents($dosya), true) ?: []) : [];
$bitti = array_flip(array_column($sonuc, 'no'));
foreach ($tohum as $i => [$marka, $model, $wpArama, $cmArama]) {
    if ($i % $toplam !== $parca || isset($bitti[$i])) {
        continue;
    }
    $kayit = ['no' => $i, 'marka' => $marka, 'model' => $model, 'wikipedia' => null, 'kategori' => null, 'adaylar' => []];

    // 1) Wikipedia
    // Önce tam başlık (yönlendirmeler dahil); yoksa arama sonucu.
    $sayfa = api('en.wikipedia.org', ['action' => 'query', 'prop' => 'revisions', 'rvprop' => 'content', 'rvslots' => 'main', 'titles' => $wpArama, 'redirects' => 1]);
    $baslik = isset($sayfa['query']['pages'][0]['missing']) ? null : ($sayfa['query']['pages'][0]['title'] ?? null);
    $eslesme = 'tam';
    if ($baslik === null) {
        $ara = api('en.wikipedia.org', ['action' => 'query', 'list' => 'search', 'srsearch' => $wpArama, 'srlimit' => 1]);
        $baslik = $ara['query']['search'][0]['title'] ?? null;
        $eslesme = 'arama';
        if ($baslik !== null) {
            $sayfa = api('en.wikipedia.org', ['action' => 'query', 'prop' => 'revisions', 'rvprop' => 'content', 'rvslots' => 'main', 'titles' => $baslik, 'redirects' => 1]);
        }
    }
    if ($baslik !== null) {
        $metin = $sayfa['query']['pages'][0]['revisions'][0]['slots']['main']['content'] ?? '';
        $kayit['wikipedia'] = [
            'baslik' => $baslik,
            'eslesme' => $eslesme,
            'url' => 'https://en.wikipedia.org/wiki/' . rawurlencode(str_replace(' ', '_', $baslik)),
            'production' => bilgi_kutusu($metin, 'production'),
            'class' => bilgi_kutusu($metin, 'class'),
            'engine' => bilgi_kutusu($metin, 'engine'),
            'manufacturer' => bilgi_kutusu($metin, 'manufacturer'),
        ];
    }

    // 2) Commons kategorisi
    $tam = api('commons.wikimedia.org', ['action' => 'query', 'titles' => 'Category:' . $cmArama, 'prop' => 'categoryinfo']);
    $tamSayfa = $tam['query']['pages'][0] ?? [];
    $kat = [];
    if (!isset($tamSayfa['missing']) && isset($tamSayfa['title'])) {
        $katBaslik = $tamSayfa['title'];
    } else {
        $kat = api('commons.wikimedia.org', ['action' => 'query', 'list' => 'search', 'srsearch' => $cmArama, 'srnamespace' => 14, 'srlimit' => 4]);
        $katBaslik = $kat['query']['search'][0]['title'] ?? null;
    }
    $kayit['kategori'] = $katBaslik;
    $kayit['kategori_alternatif'] = array_column(array_slice($kat['query']['search'] ?? [], 1), 'title');
    if ($katBaslik !== null) {
        $kategoriler = [$katBaslik];
        $altAlindi = false;
        $goruldu = [];
        for ($ki = 0; $ki < count($kategoriler); $ki++) {
            $k = $kategoriler[$ki];
            if (count($kayit['adaylar']) >= 7) {
                break;
            }
            $dosyalar = api('commons.wikimedia.org', [
                'action' => 'query', 'generator' => 'categorymembers', 'gcmtitle' => $k, 'gcmtype' => 'file', 'gcmlimit' => 50,
                'prop' => 'imageinfo', 'iiprop' => 'url|size|mime|extmetadata', 'iiurlwidth' => 250,
            ]);
            foreach ($dosyalar['query']['pages'] ?? [] as $d) {
                $ii = $d['imageinfo'][0] ?? null;
                if ($ii === null || isset($goruldu[$d['title']]) || count($kayit['adaylar']) >= 7) {
                    continue;
                }
                $goruldu[$d['title']] = true;
                $lisans = strip_tags((string) ($ii['extmetadata']['LicenseShortName']['value'] ?? ''));
                if (!in_array($ii['mime'], ['image/jpeg', 'image/png'], true) || $ii['width'] < 1000 || $ii['width'] < $ii['height'] * 1.2
                    || !preg_match($izinli, $lisans) || preg_match('/\bND\b|\bNC\b/i', $lisans) || preg_match($dislanan, $d['title'])) {
                    continue;
                }
                $no = count($kayit['adaylar']);
                $kucuk = "$cikti/onizleme/$i-$no.jpg";
                $veri = getir($ii['thumburl']);
                if ($veri === null) {
                    continue;
                }
                file_put_contents($kucuk, $veri);
                $em = $ii['extmetadata'];
                $kayit['adaylar'][] = [
                    'dosya' => $d['title'],
                    'sayfa' => $ii['descriptionurl'],
                    'url' => $ii['url'],
                    'en' => $ii['width'], 'boy' => $ii['height'],
                    'lisans' => $lisans,
                    'lisans_url' => $em['LicenseUrl']['value'] ?? null,
                    'yazar' => trim(html_entity_decode(strip_tags((string) ($em['Artist']['value'] ?? '')))),
                    'kisitlama' => $em['Restrictions']['value'] ?? '',
                    'kategori' => $k,
                ];
            }
            if (!$altAlindi && count($kayit['adaylar']) < 4) {
                $altAlindi = true;
                $alt = api('commons.wikimedia.org', ['action' => 'query', 'list' => 'categorymembers', 'cmtitle' => $katBaslik, 'cmtype' => 'subcat', 'cmlimit' => 4]);
                foreach ($alt['query']['categorymembers'] ?? [] as $a) {
                    $kategoriler[] = $a['title'];
                }
            }
        }
    }
    $sonuc[] = $kayit;
    file_put_contents($dosya, json_encode($sonuc, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    fwrite(STDERR, sprintf("%3d %-16s %-24s wp:%s kat:%s aday:%d\n", $i, $marka, $model, $kayit['wikipedia']['baslik'] ?? '-', $katBaslik ?? '-', count($kayit['adaylar'])));
}
