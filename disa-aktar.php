<?php
/**
 * Rodaj — bakım kayıtlarını CSV olarak indirir.
 *  - Ayraç noktalı virgül, kodlama UTF-8 (BOM ile; Türkçe Excel doğru açar)
 *  - Geçmiş sayfasındaki filtre parametrelerini (tur, baslangic, bitis, q) kabul eder
 *  - Formül enjeksiyonuna karşı = + - @ sekme ve satır başı ile başlayan metinlerin başına ' eklenir
 */

declare(strict_types=1);

require __DIR__ . '/lib/baslat.php';

$kullanici = giris_zorunlu();
$kayitlar = kayitlari_sirala(kullanici_kayitlari(veri_oku('bakim')['kayitlar'], $kullanici['id']));
[$filtre] = filtreyi_dogrula($_GET);
$kayitlar = kayitlari_filtrele($kayitlar, $filtre);

/** Hücre metnini elektronik tablo formülü olarak çalışmayacak hale getirir. */
function csv_guvenli(string $deger): string
{
    return preg_match('/^[=+\-@\t\r]/', $deger) ? "'" . $deger : $deger;
}

$dosyaAdi = 'rodaj-bakim-' . bugun_tarihi() . '.csv';
guvenlik_basliklari();
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $dosyaAdi . '"');
header('Cache-Control: private, no-store');

$cikti = fopen('php://output', 'wb');
fwrite($cikti, "\xEF\xBB\xBF");
$satir = static function (array $hucreler) use ($cikti): void {
    fputcsv($cikti, array_map(static fn($h): string => csv_guvenli((string) $h), $hucreler), ';', '"', '');
};
$satir(['Kimlik', 'Tarih', 'Bakım türü', 'Kilometre', 'Ücret (TL)', 'Not']);
foreach ($kayitlar as $k) {
    $satir([$k['id'], $k['tarih'], tur_etiketi($k['tur']), (string) $k['km'], number_format((float) $k['ucret'], 2, ',', ''), str_replace(["\r\n", "\r"], "\n", $k['not'])]);
}
$satir(['', '', 'Toplam', '', number_format(toplam_kurus($kayitlar) / 100, 2, ',', ''), count($kayitlar) . ' kayıt']);
fclose($cikti);
