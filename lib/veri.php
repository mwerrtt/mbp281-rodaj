<?php
/**
 * Rodaj — JSON veri katmanı.
 *
 * Kurallar:
 *  - Yalnızca iki sabit dosya vardır: data/bakim.json ve data/kullanicilar.json.
 *  - Okuma ve yazma, data/.kilit dosyası üzerindeki ortak kilitle sıralanır
 *    (okuma: paylaşımlı kilit, yazma: özel kilit).
 *  - Dosya okunamazsa, JSON bozuksa veya yapı beklenenden farklıysa
 *    VeriHatasi fırlatılır ve HİÇBİR ŞEY yazılmaz. Eski veri boş listeyle ezilmez.
 *  - Yazma önce aynı dizindeki geçici dosyaya yapılır, sonra rename() ile
 *    atomik olarak yer değiştirilir. Hata olursa eski dosya olduğu gibi kalır.
 */

declare(strict_types=1);

require_once __DIR__ . '/ayarlar.php';

/** Veri okuma/yazma hatası. Mesajı kullanıcıya gösterilebilir (Türkçe, yol içermez). */
final class VeriHatasi extends RuntimeException
{
}

/** İzin verilen veri dosyaları: ad => dosya adı ve kök anahtar. */
function veri_dosyalari(): array
{
    return [
        'bakim'        => ['dosya' => 'bakim.json',        'kok' => 'kayitlar'],
        'kullanicilar' => ['dosya' => 'kullanicilar.json', 'kok' => 'kullanicilar'],
    ];
}

function veri_yolu(string $ad): string
{
    $dosyalar = veri_dosyalari();
    if (!isset($dosyalar[$ad])) {
        throw new InvalidArgumentException('Bilinmeyen veri dosyası.');
    }
    return veri_dizini() . DIRECTORY_SEPARATOR . $dosyalar[$ad]['dosya'];
}

/**
 * Ortak kilidi alır ve kilit dosyasının tanıtıcısını döndürür.
 *
 * @return resource
 */
function veri_kilitle(int $tur)
{
    $yol = veri_dizini() . DIRECTORY_SEPARATOR . '.kilit';
    $tanitici = @fopen($yol, 'c');
    if ($tanitici === false) {
        error_log('Rodaj: kilit dosyası açılamadı: ' . $yol);
        throw new VeriHatasi('Veri klasörüne erişilemiyor. Lütfen "data" klasörünün yazma iznini kontrol edin.');
    }
    if (!flock($tanitici, $tur)) {
        fclose($tanitici);
        throw new VeriHatasi('Veri dosyası şu anda kilitli. Lütfen birkaç saniye sonra tekrar deneyin.');
    }
    return $tanitici;
}

/** @param resource $tanitici */
function veri_kilidi_birak($tanitici): void
{
    flock($tanitici, LOCK_UN);
    fclose($tanitici);
}

/**
 * Kilit tutulurken çağrılır: dosyayı okur, çözümler ve yapısını doğrular.
 */
function veri_dosyasini_coz(string $ad): array
{
    $yol = veri_yolu($ad);
    if (!is_file($yol)) {
        throw new VeriHatasi('Veri dosyası bulunamadı (' . basename($yol) . '). Kurulum adımlarını kontrol edin.');
    }
    $icerik = @file_get_contents($yol);
    if ($icerik === false) {
        throw new VeriHatasi('Veri dosyası okunamadı (' . basename($yol) . '). Dosya izinlerini kontrol edin.');
    }
    try {
        $veri = json_decode($icerik, true, 64, JSON_THROW_ON_ERROR);
    } catch (JsonException $hata) {
        error_log('Rodaj: bozuk JSON ' . $yol . ': ' . $hata->getMessage());
        throw new VeriHatasi('Veri dosyası bozuk görünüyor (' . basename($yol) . '). Mevcut veriyi korumak için işlem durduruldu.');
    }
    veri_yapisini_dogrula($ad, $veri);
    return $veri;
}

/**
 * Dosyanın beklenen yapıda olduğunu denetler. Beklenmeyen yapı da "bozuk" sayılır.
 *
 * @param mixed $veri
 */
function veri_yapisini_dogrula(string $ad, $veri): void
{
    $kok = veri_dosyalari()[$ad]['kok'];
    $hata = new VeriHatasi('Veri dosyasının yapısı beklenenden farklı (' . basename(veri_yolu($ad)) . '). Mevcut veriyi korumak için işlem durduruldu.');

    if (!is_array($veri) || !isset($veri[$kok]) || !is_array($veri[$kok])) {
        throw $hata;
    }
    $beklenen = 0;
    foreach ($veri[$kok] as $anahtar => $oge) {
        // Liste olmalı (0, 1, 2 ...). array_is_list PHP 8.1 ile geldiği için elle denetlenir.
        if ($anahtar !== $beklenen++ || !is_array($oge)) {
            throw $hata;
        }
        if ($ad === 'bakim') {
            $tamam = is_string($oge['id'] ?? null)
                && is_string($oge['kullanici_id'] ?? null)
                && is_string($oge['tur'] ?? null)
                && is_string($oge['tarih'] ?? null)
                && is_int($oge['km'] ?? null)
                && (is_int($oge['ucret'] ?? null) || is_float($oge['ucret'] ?? null))
                && is_string($oge['not'] ?? null);
        } else {
            $tamam = is_string($oge['id'] ?? null)
                && is_string($oge['eposta'] ?? null)
                && is_string($oge['parola_hash'] ?? null)
                && is_string($oge['ad'] ?? null)
                && (!array_key_exists('guncel_km', $oge) || $oge['guncel_km'] === null || is_int($oge['guncel_km']))
                && (!array_key_exists('arac', $oge) || is_array($oge['arac']))
                && (!array_key_exists('araliklar', $oge) || is_array($oge['araliklar']))
                && (!array_key_exists('km_gecmisi', $oge) || is_array($oge['km_gecmisi']))
                && (!array_key_exists('okunan_bildirimler', $oge) || is_array($oge['okunan_bildirimler']));
        }
        if (!$tamam) {
            throw $hata;
        }
    }
}

/**
 * Bir veri dosyasını okur (paylaşımlı kilitle).
 */
function veri_oku(string $ad): array
{
    $kilit = veri_kilitle(LOCK_SH);
    try {
        return veri_dosyasini_coz($ad);
    } finally {
        veri_kilidi_birak($kilit);
    }
}

/**
 * Oku-değiştir-yaz işlemini tek bir özel kilit altında yapar.
 *
 * $degistir, okunan dosyaları ['bakim' => [...], ...] biçiminde alır ve
 * yalnızca değişen dosyaları aynı biçimde döndürür. Geri çağırma bir istisna
 * fırlatırsa hiçbir dosya yazılmaz.
 *
 * @param string[] $adlar
 * @param callable(array): array $degistir
 * @return array Yazılan dosyaların yeni içeriği
 */
function veri_guncelle(array $adlar, callable $degistir): array
{
    $kilit = veri_kilitle(LOCK_EX);
    try {
        $veriler = [];
        foreach ($adlar as $ad) {
            $veriler[$ad] = veri_dosyasini_coz($ad);
        }
        $yeniler = $degistir($veriler);
        foreach ($yeniler as $ad => $yeni) {
            if (!in_array($ad, $adlar, true)) {
                throw new LogicException('Okunmayan dosya yazılamaz.');
            }
            veri_yapisini_dogrula($ad, $yeni);
        }
        foreach ($yeniler as $ad => $yeni) {
            json_atomik_yaz(veri_yolu($ad), $yeni);
        }
        return $yeniler;
    } finally {
        veri_kilidi_birak($kilit);
    }
}

/**
 * Geçici dosyaya yazıp aynı dizinde rename() ile yer değiştirir.
 */
function json_atomik_yaz(string $yol, array $veri): void
{
    $json = json_encode($veri, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR) . "\n";
    $dizin = dirname($yol);

    $gecici = @tempnam($dizin, '.rodaj-');
    // tempnam yazılamayan dizinde sistemin geçici klasörüne düşebilir; bu durumda
    // rename atomik olmaz. Bu yüzden geçici dosyanın aynı dizinde olduğu denetlenir.
    if ($gecici === false || realpath(dirname($gecici)) !== realpath($dizin)) {
        if (is_string($gecici)) {
            @unlink($gecici);
        }
        throw new VeriHatasi('Veri klasörüne yazılamıyor. Lütfen "data" klasörünün yazma iznini kontrol edin.');
    }

    try {
        $tanitici = fopen($gecici, 'wb');
        if ($tanitici === false) {
            throw new VeriHatasi('Geçici veri dosyası açılamadı.');
        }
        $yazilan = fwrite($tanitici, $json);
        $bosaltildi = fflush($tanitici);
        fclose($tanitici);
        if ($yazilan !== strlen($json) || !$bosaltildi) {
            throw new VeriHatasi('Veri dosyası eksik yazıldı; eski veri korundu.');
        }
        @chmod($gecici, 0664);
        if (!@rename($gecici, $yol)) {
            throw new VeriHatasi('Veri dosyası güncellenemedi; eski veri korundu.');
        }
    } catch (Throwable $hata) {
        if (is_file($gecici)) {
            @unlink($gecici);
        }
        throw $hata;
    }
}

/** Değişmeyen, benzersiz kayıt kimliği (16 onaltılık karakter). */
function yeni_kimlik(): string
{
    return bin2hex(random_bytes(8));
}

/** Kimlik biçimi denetimi (kullanıcıdan gelen id için). */
function kimlik_gecerli_mi(string $id): bool
{
    return (bool) preg_match('/^[a-f0-9]{16}$/', $id);
}
