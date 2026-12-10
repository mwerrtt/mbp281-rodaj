<?php
/**
 * Rodaj — işlenmiş katalog görsellerinden inceleme sayfası (gözle son kontrol).
 *   php inceleme.php <sayfa.jpg> [kimlik-önekleri, virgülle]
 */
declare(strict_types=1);
$hedef = $argv[1];
$onekler = explode(',', $argv[2] ?? '');
$katalog = json_decode((string) file_get_contents(__DIR__ . '/../../lib/motosiklet-katalogu.json'), true);
$liste = array_values(array_filter($katalog['modeller'], fn ($m) => $m['gorsel_kucuk'] !== null && array_filter($onekler, fn ($o) => str_starts_with($m['id'], $o)) !== []));
$hw = 560; $hh = 350; $sutun = 3;
$satir = (int) ceil(count($liste) / $sutun);
$im = imagecreatetruecolor($sutun * $hw, max(1, $satir) * ($hh + 22));
$sari = imagecolorallocate($im, 255, 220, 0);
foreach ($liste as $i => $m) {
    $k = imagecreatefromwebp(__DIR__ . '/../../' . $m['gorsel_kucuk']);
    $x = ($i % $sutun) * $hw; $y = intdiv($i, $sutun) * ($hh + 22);
    imagecopyresampled($im, $k, $x, $y + 22, 0, 0, $hw - 4, $hh, 800, 500);
    imagestring($im, 5, $x + 4, $y + 3, $m['id'], $sari);
}
imagejpeg($im, $hedef, 85);
echo count($liste), " görsel\n";
