<?php
/**
 * Rodaj — aday önizlemelerinden etiketli temas sayfası üretir (gözle seçim için).
 *   php kontak.php <cikti-klasoru> <ilk-no> <son-no> <sayfa.jpg>
 * Her satır bir aday modeldir; hücre etiketi "no-aday".
 */
declare(strict_types=1);
[$_, $dizin, $ilk, $son, $hedef] = $argv + [null, null, null, null, null];
$kayitlar = [];
foreach (glob("$dizin/adaylar-*.json") as $f) {
    foreach (json_decode((string) file_get_contents($f), true) as $k) {
        $kayitlar[$k['no']] = $k;
    }
}
ksort($kayitlar);
$secili = array_filter($kayitlar, fn ($k) => $k['no'] >= (int) $ilk && $k['no'] <= (int) $son && $k['adaylar'] !== []);
$hw = 220; $hh = 140; $sol = 150; $sutun = 10;
$im = imagecreatetruecolor($sol + $sutun * $hw, max(1, count($secili)) * ($hh + 4));
$beyaz = imagecolorallocate($im, 255, 255, 255); $sari = imagecolorallocate($im, 255, 220, 0); $siyah = imagecolorallocate($im, 0, 0, 0);
imagefill($im, 0, 0, imagecolorallocate($im, 30, 30, 30));
$y = 0;
foreach ($secili as $k) {
    $ad = iconv('UTF-8', 'ASCII//TRANSLIT', $k['marka'] . ' ' . $k['model']);
    imagestring($im, 5, 6, $y + 6, (string) $k['no'], $sari);
    foreach (str_split($ad, 17) as $s => $parca) {
        imagestring($im, 3, 6, $y + 28 + $s * 14, $parca, $beyaz);
    }
    foreach ($k['adaylar'] as $a => $aday) {
        $yol = "$dizin/onizleme/{$k['no']}-$a.jpg";
        $kaynak = @imagecreatefromstring((string) @file_get_contents($yol));
        if ($kaynak === false) {
            continue;
        }
        $w = imagesx($kaynak); $h = imagesy($kaynak);
        $o = min($hw / $w, $hh / $h); $nw = (int) ($w * $o); $nh = (int) ($h * $o);
        $x = $sol + $a * $hw;
        imagecopyresampled($im, $kaynak, $x + (int) (($hw - $nw) / 2), $y + (int) (($hh - $nh) / 2), 0, 0, $nw, $nh, $w, $h);
        imagefilledrectangle($im, $x + 2, $y + 2, $x + 42, $y + 18, $siyah);
        imagestring($im, 4, $x + 5, $y + 3, "{$k['no']}-$a", $sari);
    }
    $y += $hh + 4;
}
imagejpeg($im, $hedef, 82);
echo count($secili) . " model\n";
