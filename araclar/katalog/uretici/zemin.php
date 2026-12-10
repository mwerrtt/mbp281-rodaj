<?php
declare(strict_types=1);

/**
 * İnceleme sırasında seçilen kapalı zemin bölgelerini standart tuvalde temizler.
 * Her kayıt 400×250 önizlemedeki bir iç nokta ve o boşluğun sınır kutusudur.
 * Yalnızca o noktaya bağlı nötr stüdyo rengi silinir. Boya, fren diski ve
 * metal parçalarına taşmayı önlemek için arama her bölgede yeniden sınırlanır.
 */
function katalog_zemin_duzelt(GdImage $tuval, array $duzeltme): void
{
    $olcek = imagesx($tuval) / 400;
    foreach ($duzeltme['bolgeler'] ?? [] as [$px, $py, $sol, $ust, $sag, $alt]) {
        $x0 = max(0, (int) floor(($sol - 1) * $olcek));
        $y0 = max(0, (int) floor(($ust - 1) * $olcek));
        $w = min(imagesx($tuval), (int) ceil(($sag + 2) * $olcek)) - $x0;
        $h = min(imagesy($tuval), (int) ceil(($alt + 2) * $olcek)) - $y0;
        $maske = imagecreatetruecolor($w, $h);
        $seed = null;
        $enYakin = INF;
        $sx = ($px + 0.5) * $olcek - $x0;
        $sy = ($py + 0.5) * $olcek - $y0;
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($tuval, $x0 + $x, $y0 + $y);
                $r = ($c >> 16) & 255;
                $g = ($c >> 8) & 255;
                $b = $c & 255;
                if (($c >> 24) > 80 || min($r, $g, $b) < $duzeltme['esik'] || max($r, $g, $b) - min($r, $g, $b) > 20) {
                    continue;
                }
                imagesetpixel($maske, $x, $y, 1);
                $uzaklik = ($x - $sx) ** 2 + ($y - $sy) ** 2;
                if ($uzaklik < $enYakin) {
                    $seed = [$x, $y];
                    $enYakin = $uzaklik;
                }
            }
        }
        if ($seed === null || $enYakin > (2 * $olcek) ** 2) {
            continue;
        }
        imagefill($maske, $seed[0], $seed[1], 2);
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                if (imagecolorat($maske, $x, $y) === 2) {
                    imagesetpixel($tuval, $x0 + $x, $y0 + $y, 0x7f000000);
                }
            }
        }
    }
    if ($duzeltme === []) {
        return;
    }
    // Beyaz stüdyo zemininin tel jantlar arasında kalan küçük bölümleri.
    // Koordinatlar aynı 500 px genişliğindeki vitrin önizlemesinde seçildi.
    $w = imagesx($tuval);
    $h = imagesy($tuval);
    $oran = $w / 500;
    $alan = imagecreatetruecolor($w, $h);
    $noktalar = static fn (array $p): array => array_map(static fn ($v): int => (int) round($v * $oran), $p);
    foreach ($duzeltme['jantlar'] ?? [] as [$x, $y, $rx, $ry]) {
        [$cx, $cy, $en, $boy] = $noktalar([$x, $y, 2 * $rx, 2 * $ry]);
        imagefilledellipse($alan, $cx, $cy, $en, $boy, 1);
    }
    foreach (['bosluklar' => 1, 'golge' => 2] as $tip => $etiket) {
        foreach ($duzeltme[$tip] ?? [] as $p) {
            $koordinatlar = $noktalar($p);
            if (PHP_VERSION_ID >= 80100) {
                imagefilledpolygon($alan, $koordinatlar, $etiket);
            } else {
                imagefilledpolygon($alan, $koordinatlar, intdiv(count($p), 2), $etiket);
            }
        }
    }
    // En alt temas bandındaki açık gri stüdyo gölgesini siyah + alfaya dönüştür.
    // Beyaz fondaki parlaklık korunurken koyu temada beyaz bir şerit oluşmaz.
    imagefilledrectangle($alan, 0, (int) round($h * 0.865), $w - 1, $h - 1, 2);
    for ($y = (int) floor(0.36 * $h); $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $tip = imagecolorat($alan, $x, $y);
            if ($tip === 0) {
                continue;
            }
            $c = imagecolorat($tuval, $x, $y);
            $alfa = ($c >> 24) & 127;
            $r = ($c >> 16) & 255;
            $g = ($c >> 8) & 255;
            $b = $c & 255;
            $min = min($r, $g, $b);
            if ($alfa === 127 || max($r, $g, $b) - $min > 20 || $min < ($tip === 1 ? 205 : 76)) {
                continue;
            }
            $parlaklik = min(1, ($r + $g + $b) / (3 * 250));
            $yeniAlfa = (int) round($alfa + (127 - $alfa) * $parlaklik);
            imagesetpixel($tuval, $x, $y, $yeniAlfa << 24);
        }
    }
    if (isset($duzeltme['kesim'])) {
        $noktalar = [];
        foreach ($duzeltme['kesim'] as [$x, $y]) {
            $noktalar[] = (int) round($x * imagesx($tuval) / 500);
            $noktalar[] = (int) round($y * imagesx($tuval) / 500);
        }
        if (PHP_VERSION_ID >= 80100) {
            imagefilledpolygon($tuval, $noktalar, 0x7f000000);
        } else {
            imagefilledpolygon($tuval, $noktalar, count($duzeltme['kesim']), 0x7f000000);
        }
    }
}
