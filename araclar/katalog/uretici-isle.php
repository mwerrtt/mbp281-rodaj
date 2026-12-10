<?php
/**
 * Rodaj — üretici görsellerini ortak standarda getirir (yalnızca geliştirme aracı).
 *
 *   php araclar/katalog/uretici-isle.php [marka...] [--yenile] [--inceleme=dosya.jpg]
 *
 * Her ham görsel için:
 *  1. Kenarlar zaten şeffafsa (PNG ürün görselleri) olduğu gibi kullanılır.
 *  2. Değilse kenarlardaki stüdyo zemini tek renkli mi diye bakılır; öyleyse kenarlardan
 *     başlayan bölge doldurmayla zemin şeffaflaştırılır (motosikletin pikselleri değişmez,
 *     yalnızca zemin kaldırılır). Zemin tek renkli değilse görsel "karmaşık zemin" diye
 *     işaretlenir ve kullanılmaz; yapay zekâ ile yeniden çizim yapılmaz.
 *  3. Motosiklet kırpılır, 1600×1000 şeffaf tuvalde aynı taban çizgisine ve boşluk oranına
 *     oturtulur (yalnızca orantılı ölçekleme; yansıtma ya da bozma yok).
 *  4. 1600×1000 ve 800×500 WebP (alfa kanallı) olarak
 *     assets/images/uretici/<marka>/<model>/<yıl>/<renk>.webp altına yazılır.
 * Motosiklete bağlı olmayan ayrık rozet/logo parçaları silinir.
 * Sonuçlar araclar/katalog/onbellek/isleme.json içinde tutulur; işlenmiş görseller atlanır.
 */

declare(strict_types=1);

require_once __DIR__ . '/uretici/zemin.php';

ini_set('memory_limit', '1536M');
$kok = dirname(__DIR__, 2);
$veriKlasoru = $kok . '/araclar/katalog/uretici/veri';
$sonucDosyasi = $kok . '/araclar/katalog/onbellek/isleme.json';
$ciktiKok = 'assets/images/uretici';

$argumanlar = array_slice($argv, 1);
$yenile = in_array('--yenile', $argumanlar, true);
$inceleme = null;
foreach ($argumanlar as $a) {
    if (str_starts_with($a, '--inceleme=')) {
        $inceleme = substr($a, 11);
    }
}
$secilen = array_values(array_filter($argumanlar, static fn ($a) => !str_starts_with($a, '--')));

const TUVAL_EN = 1600;
const TUVAL_BOY = 1000;
const KUTU_EN = 1400;   // motosikletin sığacağı en büyük alan
const KUTU_BOY = 780;
const TABAN = 905;      // tekerleklerin oturduğu çizgi (üstten)
const CALISMA_EN = 1800;

function slug(string $s): string
{
    $s = strtr(mb_strtolower($s, 'UTF-8'), ['ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u', 'é' => 'e', 'è' => 'e', 'à' => 'a']);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    return trim($s, '-');
}

function yukle(string $dosya): ?GdImage
{
    $ham = @file_get_contents($dosya);
    if ($ham === false) {
        return null;
    }
    $img = @imagecreatefromstring($ham);
    if (!$img instanceof GdImage) {
        return null;
    }
    if (!imageistruecolor($img)) {
        imagepalettetotruecolor($img);
    }
    // Çalışma boyutuna küçült (yalnızca orantılı).
    $en = imagesx($img);
    $boy = imagesy($img);
    if ($en > CALISMA_EN) {
        $yEn = CALISMA_EN;
        $yBoy = (int) round($boy * CALISMA_EN / $en);
        $k = imagecreatetruecolor($yEn, $yBoy);
        imagealphablending($k, false);
        imagesavealpha($k, true);
        imagefill($k, 0, 0, imagecolorallocatealpha($k, 0, 0, 0, 127));
        imagecopyresampled($k, $img, 0, 0, 0, 0, $yEn, $yBoy, $en, $boy);
        $img = $k;
    }
    imagealphablending($img, false);
    imagesavealpha($img, true);
    return $img;
}

/** Kenar piksellerinin listesi [x, y] (adımlı örnekleme). */
function kenarlar(int $en, int $boy, int $adim = 2): array
{
    $p = [];
    for ($x = 0; $x < $en; $x += $adim) {
        $p[] = [$x, 0];
        $p[] = [$x, $boy - 1];
    }
    for ($y = 0; $y < $boy; $y += $adim) {
        $p[] = [0, $y];
        $p[] = [$en - 1, $y];
    }
    return $p;
}

/** @return array{0: string, 1: ?array} [durum, ek bilgi] */
function zemini_kaldir(GdImage $img): array
{
    $en = imagesx($img);
    $boy = imagesy($img);
    $kenar = kenarlar($en, $boy);
    $seffaf = 0;
    $renkler = [];
    foreach ($kenar as [$x, $y]) {
        $c = imagecolorat($img, $x, $y);
        if ((($c >> 24) & 0x7F) >= 110) {
            $seffaf++;
        } else {
            $renkler[] = [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF];
        }
    }
    if ($seffaf >= 0.85 * count($kenar)) {
        return ['seffaf', null];
    }
    // Zemin rengi: kenar renklerinin kanal medyanı.
    $kanal = static function (int $i) use ($renkler): int {
        $d = array_column($renkler, $i);
        sort($d);
        return $d[intdiv(count($d), 2)];
    };
    $zemin = [$kanal(0), $kanal(1), $kanal(2)];
    $uyan = 0;
    foreach ($renkler as $r) {
        if (renk_farki($r, $zemin) < 22) {
            $uyan++;
        }
    }
    // Satır başına zemin rengi. Düz zeminde her satır aynıdır; bazı üreticilerin
    // (ör. BMW) stüdyo görsellerinde zemin yukarıdan aşağıya açılan dikey bir gradyandır.
    // Bu durumda her satırın zemini sol ve sağ kenarın ortalamasıdır.
    $zr = array_fill(0, $boy, $zemin);
    $tur = 'zemin-kaldirildi';
    if ($uyan < 0.9 * count($renkler)) {
        $gradyan = [];
        $uygun = true;
        for ($y = 0; $y < $boy && $uygun; $y++) {
            $sol = rgb($img, 1, $y);
            $sag = rgb($img, $en - 2, $y);
            $c1 = imagecolorat($img, 1, $y);
            if (renk_farki($sol, $sag) > 14 || (($c1 >> 24) & 0x7F) > 20) {
                $uygun = false;
                break;
            }
            $gradyan[$y] = [intdiv($sol[0] + $sag[0], 2), intdiv($sol[1] + $sag[1], 2), intdiv($sol[2] + $sag[2], 2)];
            if ($y > 0 && renk_farki($gradyan[$y], $gradyan[$y - 1]) > 6) {
                $uygun = false;
            }
        }
        // Üst ve alt kenar da kendi satırının zeminine uymalı; zemin açık ve renksiz olmalı.
        for ($x = 0; $uygun && $x < $en; $x += 7) {
            if (renk_farki(rgb($img, $x, 1), $gradyan[1]) > 22 || renk_farki(rgb($img, $x, $boy - 2), $gradyan[$boy - 2]) > 22) {
                $uygun = false;
            }
        }
        if (!$uygun || max($zemin) - min($zemin) > 18 || array_sum($zemin) / 3 < 150) {
            return ['karmasik-zemin', ['zemin' => $zemin, 'oran' => round($uyan / max(1, count($renkler)), 2)]];
        }
        $zr = $gradyan;
        $tur = 'gradyan-kaldirildi';
    }

    // Kenarlardan bölge doldurma: zemine yakın (fark < ESIK) pikseller zemin sayılır.
    $esik = 30.0;
    $n = $en * $boy;
    $maske = str_repeat("\0", $n);
    $kuyruk = new SplQueue();
    foreach (kenarlar($en, $boy, 1) as [$x, $y]) {
        $i = $y * $en + $x;
        if ($maske[$i] === "\0" && renk_farki(rgb($img, $x, $y), $zr[$y]) < $esik) {
            $maske[$i] = "\1";
            $kuyruk->enqueue($i);
        }
    }
    while (!$kuyruk->isEmpty()) {
        $i = $kuyruk->dequeue();
        $x = $i % $en;
        $y = intdiv($i, $en);
        foreach ([[$x + 1, $y], [$x - 1, $y], [$x, $y + 1], [$x, $y - 1]] as [$nx, $ny]) {
            if ($nx < 0 || $ny < 0 || $nx >= $en || $ny >= $boy) {
                continue;
            }
            $j = $ny * $en + $nx;
            if ($maske[$j] === "\0" && renk_farki(rgb($img, $nx, $ny), $zr[$ny]) < $esik) {
                $maske[$j] = "\1";
                $kuyruk->enqueue($j);
            }
        }
    }
    // Zemin gölgesi: yalnızca en alttaki bantta, zemine bağlı, renksiz ve açık tonlu pikseller.
    // Lastikler koyu olduğu için bu banttaki motosiklet pikselleri korunur.
    $altY = -1;
    $ustY = $boy;
    for ($y = 0; $y < $boy; $y++) {
        $satir = substr($maske, $y * $en, $en);
        if (strpos($satir, "\0") !== false) {
            $altY = $y;
            if ($ustY === $boy) {
                $ustY = $y;
            }
        }
    }
    if ($altY > 0) {
        $bantBas = (int) ($altY - 0.08 * ($altY - $ustY));
        for ($y = $bantBas; $y <= $altY; $y++) {
            for ($x = 0; $x < $en; $x++) {
                $i = $y * $en + $x;
                if ($maske[$i] === "\1") {
                    $kuyruk->enqueue($i);
                }
            }
        }
        $golgeMi = static function (array $r, int $y) use ($zr): bool {
            $kroma = max($r) - min($r);
            $parlak = ($r[0] + $r[1] + $r[2]) / 3;
            return $kroma < 22 && $parlak > 125 && renk_farki($r, $zr[$y]) < 120;
        };
        while (!$kuyruk->isEmpty()) {
            $i = $kuyruk->dequeue();
            $x = $i % $en;
            $y = intdiv($i, $en);
            foreach ([[$x + 1, $y], [$x - 1, $y], [$x, $y + 1], [$x, $y - 1]] as [$nx, $ny]) {
                if ($nx < 0 || $nx >= $en || $ny < $bantBas || $ny >= $boy) {
                    continue;
                }
                $j = $ny * $en + $nx;
                if ($maske[$j] === "\0" && $golgeMi(rgb($img, $nx, $ny), $ny)) {
                    $maske[$j] = "\1";
                    $kuyruk->enqueue($j);
                }
            }
        }
    }

    // Alt bantta tekerlekler, şasi ve zemin gölgesi arasında kapalı kalan zemin adacıkları
    // (kenardan dolgu ulaşamaz). Yalnızca zemin rengine çok yakın (fark < 14) ve renksiz
    // pikseller silinir; bantın dışındaki beyaz kaporta parçalarına dokunulmaz.
    if ($altY > 0) {
        for ($y = $bantBas; $y <= $altY; $y++) {
            for ($x = 0; $x < $en; $x++) {
                $i = $y * $en + $x;
                if ($maske[$i] === "\0") {
                    $r = rgb($img, $x, $y);
                    if (max($r) - min($r) < 12 && renk_farki($r, $zr[$y]) < 14) {
                        $maske[$i] = "\1";
                    }
                }
            }
        }
    }

    // Zemin şeffaf; zemine komşu kenar piksellerinde yumuşak geçiş.
    $sayac = 0;
    for ($y = 0; $y < $boy; $y++) {
        for ($x = 0; $x < $en; $x++) {
            $i = $y * $en + $x;
            if ($maske[$i] === "\1") {
                imagesetpixel($img, $x, $y, 0x7F000000);
                $sayac++;
                continue;
            }
            $komsu = ($x > 0 && $maske[$i - 1] === "\1") || ($x < $en - 1 && $maske[$i + 1] === "\1")
                || ($y > 0 && $maske[$i - $en] === "\1") || ($y < $boy - 1 && $maske[$i + $en] === "\1");
            if ($komsu) {
                $r = rgb($img, $x, $y);
                $f = renk_farki($r, $zr[$y]);
                $alfa = (int) max(0, min(127, round(127 * (1 - min(1.0, ($f - $esik) / $esik)))));
                $alfa = min($alfa, 90);
                // Zemin renginin kenara karışmasını geri al (açık zeminde beyaz hale kalmasın).
                $op = 1 - $alfa / 127;
                $r = array_map(static fn (int $k, int $z): int => (int) max(0, min(255, round(($k - (1 - $op) * $z) / $op))), $r, $zr[$y]);
                imagesetpixel($img, $x, $y, ($alfa << 24) | ($r[0] << 16) | ($r[1] << 8) | $r[2]);
            }
        }
    }
    return [$tur, ['zemin' => $zemin, 'kaldirilan' => round($sayac / $n, 3)]];
}

function rgb(GdImage $img, int $x, int $y): array
{
    $c = imagecolorat($img, $x, $y);
    return [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF];
}

function renk_farki(array $a, array $b): float
{
    return sqrt(($a[0] - $b[0]) ** 2 + ($a[1] - $b[1]) ** 2 + ($a[2] - $b[2]) ** 2);
}

/**
 * Motosiklete bağlı olmayan ayrık parçaları (garanti rozeti, logo, yazı) siler.
 * En büyük opak bölge motosiklettir; ona 4 hücreden (≈12 px) yakın bölgeler korunur.
 * Motosikletin kendi piksellerine dokunulmaz.
 *
 * @return array{silinen: int, oran: float}
 */
function ayrik_parcalari_temizle(GdImage $img): array
{
    $k = 3;
    $radyus = 4;
    $en = imagesx($img);
    $boy = imagesy($img);
    $se = intdiv($en, $k);
    $sb = intdiv($boy, $k);
    $n = $se * $sb;
    $maske = str_repeat("\0", $n);
    for ($y = 0; $y < $sb; $y++) {
        for ($x = 0; $x < $se; $x++) {
            $acik = false;
            for ($dy = 0; $dy < $k && !$acik; $dy++) {
                for ($dx = 0; $dx < $k; $dx++) {
                    if (((imagecolorat($img, $x * $k + $dx, $y * $k + $dy) >> 24) & 0x7F) < 100) {
                        $acik = true;
                        break;
                    }
                }
            }
            if ($acik) {
                $maske[$y * $se + $x] = "\1";
            }
        }
    }
    $etiket = array_fill(0, $n, 0);
    $hucreler = [];
    $no = 0;
    for ($i = 0; $i < $n; $i++) {
        if ($maske[$i] !== "\1" || $etiket[$i] !== 0) {
            continue;
        }
        $no++;
        $etiket[$i] = $no;
        $liste = [$i];
        for ($j = 0; $j < count($liste); $j++) {
            $c = $liste[$j];
            $cx = $c % $se;
            $cy = intdiv($c, $se);
            foreach ([[1, 0], [-1, 0], [0, 1], [0, -1], [1, 1], [-1, -1], [1, -1], [-1, 1]] as [$ox, $oy]) {
                $nx = $cx + $ox;
                $ny = $cy + $oy;
                if ($nx < 0 || $ny < 0 || $nx >= $se || $ny >= $sb) {
                    continue;
                }
                $d = $ny * $se + $nx;
                if ($maske[$d] === "\1" && $etiket[$d] === 0) {
                    $etiket[$d] = $no;
                    $liste[] = $d;
                }
            }
        }
        $hucreler[$no] = $liste;
    }
    if ($no <= 1) {
        return ['silinen' => 0, 'oran' => 0.0];
    }
    $buyuk = 0;
    foreach ($hucreler as $e => $l) {
        if ($buyuk === 0 || count($l) > count($hucreler[$buyuk])) {
            $buyuk = $e;
        }
    }
    $silinen = 0;
    $alan = 0;
    $seffaf = 0x7F000000;
    foreach ($hucreler as $e => $l) {
        if ($e === $buyuk) {
            continue;
        }
        $yakin = false;
        foreach ($l as $c) {
            $cx = $c % $se;
            $cy = intdiv($c, $se);
            for ($oy = -$radyus; $oy <= $radyus && !$yakin; $oy++) {
                $ny = $cy + $oy;
                if ($ny < 0 || $ny >= $sb) {
                    continue;
                }
                for ($ox = -$radyus; $ox <= $radyus; $ox++) {
                    $nx = $cx + $ox;
                    if ($nx >= 0 && $nx < $se && $etiket[$ny * $se + $nx] === $buyuk) {
                        $yakin = true;
                        break;
                    }
                }
            }
            if ($yakin) {
                break;
            }
        }
        if ($yakin) {
            continue;
        }
        $silinen++;
        $alan += count($l);
        foreach ($l as $c) {
            $x0 = max(0, ($c % $se - 1) * $k);
            $y0 = max(0, (intdiv($c, $se) - 1) * $k);
            for ($y = $y0; $y < min($boy, $y0 + 3 * $k); $y++) {
                for ($x = $x0; $x < min($en, $x0 + 3 * $k); $x++) {
                    imagesetpixel($img, $x, $y, $seffaf);
                }
            }
        }
        // Hücre ızgarasının dışında kalan son satır/sütun pikselleri için güvenlik.
    }
    return ['silinen' => $silinen, 'oran' => round($alan / max(1, count($hucreler[$buyuk])), 3)];
}

/** Opak piksellerin sınır kutusu; yoksa null. */
function sinir_kutusu(GdImage $img): ?array
{
    $en = imagesx($img);
    $boy = imagesy($img);
    $x0 = $en;
    $y0 = $boy;
    $x1 = -1;
    $y1 = -1;
    for ($y = 0; $y < $boy; $y += 1) {
        for ($x = 0; $x < $en; $x += 1) {
            if (((imagecolorat($img, $x, $y) >> 24) & 0x7F) < 100) {
                if ($x < $x0) { $x0 = $x; }
                if ($x > $x1) { $x1 = $x; }
                if ($y < $y0) { $y0 = $y; }
                if ($y > $y1) { $y1 = $y; }
            }
        }
    }
    return $x1 < 0 ? null : [$x0, $y0, $x1 - $x0 + 1, $y1 - $y0 + 1];
}

function tuvale_yerlestir(GdImage $img, array $kutu, int $en, int $boy): GdImage
{
    [$kx, $ky, $kw, $kh] = $kutu;
    $oran = $en / TUVAL_EN;
    $olcek = min(KUTU_EN * $oran / $kw, KUTU_BOY * $oran / $kh);
    $w = (int) round($kw * $olcek);
    $h = (int) round($kh * $olcek);
    $t = imagecreatetruecolor($en, $boy);
    imagealphablending($t, false);
    imagesavealpha($t, true);
    imagefill($t, 0, 0, imagecolorallocatealpha($t, 0, 0, 0, 127));
    imagealphablending($t, true);
    $x = (int) round(($en - $w) / 2);
    $y = (int) round(TABAN * $oran - $h);
    imagecopyresampled($t, $img, $x, $y, $kx, $ky, $w, $h, $kw, $kh);
    imagealphablending($t, false);
    return $t;
}

function webp_yaz(GdImage $img, string $hedef, int $kalite): void
{
    @mkdir(dirname($hedef), 0775, true);
    $png = $hedef . '.png';
    imagepng($img, $png, 6);
    $cikti = [];
    $kod = 0;
    exec('cwebp -quiet -q ' . $kalite . ' -alpha_q 90 -m 6 -metadata none ' . escapeshellarg($png) . ' -o ' . escapeshellarg($hedef) . ' 2>&1', $cikti, $kod);
    @unlink($png);
    if ($kod !== 0 || !is_file($hedef)) {
        if (!imagewebp($img, $hedef, $kalite)) {
            throw new RuntimeException('WebP yazılamadı: ' . $hedef);
        }
    }
}

$sonuclar = is_file($sonucDosyasi) ? (json_decode((string) file_get_contents($sonucDosyasi), true) ?: []) : [];
$duzeltmeler = json_decode((string) file_get_contents(__DIR__ . '/uretici/zemin-bolgeleri.json'), true, 512, JSON_THROW_ON_ERROR);
$yalnizDuzeltme = in_array('--duzeltmeler', $argumanlar, true);
$islenen = 0;
$inceleListesi = [];
foreach (glob($veriKlasoru . '/*.json') ?: [] as $dosya) {
    $kayit = json_decode((string) file_get_contents($dosya), true);
    if (!is_array($kayit) || ($secilen !== [] && !in_array($kayit['id'], $secilen, true))) {
        continue;
    }
    $marka = $kayit['id'];
    $kullanilan = [];
    foreach ($kayit['modeller'] as $m) {
        $modelSlug = slug($m['ad']);
        $yil = is_int($m['yil'] ?? null) ? (string) $m['yil'] : 'guncel';
        foreach ($m['gorseller'] as $g) {
            if (empty($g['indirildi']) || !is_string($g['ham'] ?? null)) {
                continue;
            }
            $renkSlug = ($g["renk"] ?? null) !== null ? slug($g["renk"]) : "standart";
            $temel = "$ciktiKok/$marka/$modelSlug/$yil/$renkSlug";
            $ad = $temel;
            for ($n = 2; isset($kullanilan[$ad]); $n++) {
                $ad = $temel . '-' . $n;
            }
            $kullanilan[$ad] = true;
            $hamYol = $kok . '/' . $g['ham'];
            $anahtar = basename($g['ham']);
            $duzeltme = $duzeltmeler[$anahtar] ?? [];
            if ($duzeltme !== []) {
                // Aynı ham dosya birden çok üretici listesinde yer alabiliyor.
                if ($duzeltme['hedef'] !== "$ad.webp") {
                    continue;
                }
                $imza = $duzeltme['sha256'];
                unset($duzeltme['sha256'], $duzeltme['hedef']);
                if (!is_file($hamYol) || hash_file('sha256', $hamYol) !== $imza) {
                    fwrite(STDERR, "Görsel kaynağı değişti, maskeyi yeniden inceleyin: $anahtar\n");
                    $duzeltme = [];
                }
            }
            if ($yalnizDuzeltme && $duzeltme === []) {
                continue;
            }
            $maskeSurumu = $duzeltme === [] ? null : hash('sha256', json_encode($duzeltme) . hash_file('sha256', __DIR__ . '/uretici/zemin.php'));
            $onceki = $sonuclar[$anahtar] ?? null;
            if (!$yenile && is_array($onceki) && ($onceki['cikti'] ?? null) === "$ad.webp" && is_file("$kok/$ad.webp")
                && is_file("$kok/$ad-800.webp") && ($onceki['maske_surumu'] ?? null) === $maskeSurumu) {
                if (($onceki['durum'] ?? '') !== 'karmasik-zemin') {
                    $inceleListesi[] = ["$kok/$ad-800.webp", "$marka {$m['ad']} $yil " . ($g['renk'] ?? '')];
                }
                continue;
            }
            $img = yukle($hamYol);
            if ($img === null) {
                $sonuclar[$anahtar] = ['durum' => 'okunamadi', 'cikti' => null];
                continue;
            }
            // Açık renkli gerçek parçalar stüdyo zeminiyle birleştiğinde,
            // denetlenmiş ham kadraj içindeki özgün pikselleri sakla.
            $korunan = [];
            foreach ($duzeltme['koru'] ?? [] as $poligon) {
                $maske = imagecreatetruecolor(imagesx($img), imagesy($img));
                $noktalar = [];
                foreach ($poligon as [$x, $y]) {
                    $noktalar[] = (int) round($x * imagesx($img) / 500);
                    $noktalar[] = (int) round($y * imagesx($img) / 500);
                }
                if (PHP_VERSION_ID >= 80100) {
                    imagefilledpolygon($maske, $noktalar, 1);
                } else {
                    imagefilledpolygon($maske, $noktalar, count($poligon), 1);
                }
                for ($y = 0; $y < imagesy($img); $y++) {
                    for ($x = 0; $x < imagesx($img); $x++) {
                        if (imagecolorat($maske, $x, $y) === 1) {
                            $korunan[] = [$x, $y, imagecolorat($img, $x, $y)];
                        }
                    }
                }
            }
            [$durum, $ek] = zemini_kaldir($img);
            foreach ($korunan as [$x, $y, $piksel]) {
                imagesetpixel($img, $x, $y, $piksel);
            }
            if ($durum === 'karmasik-zemin') {
                $sonuclar[$anahtar] = ['durum' => $durum, 'cikti' => null, 'ek' => $ek];
                echo "  atlandı (karmaşık zemin): $marka {$m['ad']} $yil\n";
                continue;
            }
            $temizlik = ayrik_parcalari_temizle($img);
            if ($temizlik['oran'] > 0.25) {
                $sonuclar[$anahtar] = ['durum' => 'cok-parcali', 'cikti' => null, 'temizlik' => $temizlik];
                echo "  atlandı (motosiklet tek parça değil): $marka {$m['ad']} $yil\n";
                continue;
            }
            $kutu = sinir_kutusu($img);
            if ($kutu === null || $kutu[2] < 200 || $kutu[2] < $kutu[3]) {
                $sonuclar[$anahtar] = ['durum' => 'uygunsuz-kadraj', 'cikti' => null, 'kutu' => $kutu];
                echo "  atlandı (kadraj): $marka {$m['ad']} $yil\n";
                continue;
            }
            foreach ([[1600, 1000, '', 84], [800, 500, '-800', 80]] as [$en, $boy, $ekAd, $kalite]) {
                $tuval = tuvale_yerlestir($img, $kutu, $en, $boy);
                katalog_zemin_duzelt($tuval, $duzeltme);
                webp_yaz($tuval, "$kok/$ad$ekAd.webp", $kalite);
            }
            $sonuclar[$anahtar] = ['durum' => $durum, 'cikti' => "$ad.webp", 'kucuk' => "$ad-800.webp", 'kaynak_en' => $kutu[2], 'ek' => $ek, 'temizlik' => $temizlik, 'maske_surumu' => $maskeSurumu];
            $islenen++;
            $inceleListesi[] = ["$kok/$ad-800.webp", "$marka {$m['ad']} $yil " . ($g['renk'] ?? '')];
            echo "  $ad.webp ($durum)\n";
            if ($islenen % 10 === 0) {
                file_put_contents($sonucDosyasi, json_encode($sonuclar, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            }
        }
    }
}
@mkdir(dirname($sonucDosyasi), 0775, true);
file_put_contents($sonucDosyasi, json_encode($sonuclar, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
echo "İşlenen: $islenen\n";

// İnceleme sayfası: koyu ve açık zemin üzerinde küçük görseller.
if ($inceleme !== null && $inceleListesi !== []) {
    $sutun = 6;
    $hw = 320;
    $hh = 230;
    $satir = (int) ceil(count($inceleListesi) / $sutun);
    $s = imagecreatetruecolor($sutun * $hw, $satir * $hh);
    imagefill($s, 0, 0, imagecolorallocate($s, 40, 40, 40));
    $acik = imagecolorallocate($s, 225, 222, 215);
    $beyaz = imagecolorallocate($s, 255, 255, 255);
    $sari = imagecolorallocate($s, 255, 200, 0);
    foreach ($inceleListesi as $i => [$yol, $etiket]) {
        $x = ($i % $sutun) * $hw;
        $y = intdiv($i, $sutun) * $hh;
        if ((intdiv($i, $sutun) + $i) % 2 === 0) {
            imagefilledrectangle($s, $x, $y, $x + $hw - 1, $y + $hh - 1, $acik);
        }
        $g = @imagecreatefromwebp($yol);
        if ($g instanceof GdImage) {
            imagealphablending($s, true);
            imagecopyresampled($s, $g, $x, $y + 18, 0, 0, $hw, 200, 800, 500);
        }
        imagefilledrectangle($s, $x, $y, $x + $hw - 1, $y + 14, imagecolorallocate($s, 0, 0, 0));
        imagestring($s, 2, $x + 3, $y + 1, mb_substr($etiket, 0, 50), $i % 2 ? $sari : $beyaz);
    }
    imagejpeg($s, $inceleme, 82);
    echo "İnceleme: $inceleme (" . count($inceleListesi) . " görsel)\n";
}
