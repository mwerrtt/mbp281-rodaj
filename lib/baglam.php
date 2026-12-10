<?php
/**
 * Rodaj — sayfa bağlamı: oturumdaki kullanıcının kayıtları, güncel km,
 * aralıklar, durumlar, bildirimler ve araç bilgisi tek yerde hesaplanır.
 * Sayfalar aynı hesabı tekrar yazmaz.
 */

declare(strict_types=1);

require_once __DIR__ . '/bakim.php';
require_once __DIR__ . '/arac.php';

/**
 * @param array|null $tumKayitlar bakim.json kayıtları (verilmezse dosyadan okunur)
 * @return array{kullanici: array, kayitlar: array, guncel_km: int, araliklar: array, bugun: string,
 *               durumlar: array, km_gecmisi: array, gunluk_km: ?float, bildirimler: array,
 *               okunmamis: int, arac: array, foto_var: bool}
 */
function uygulama_baglami(array $kullanici, ?array $tumKayitlar = null): array
{
    // Kilit altında (veri_guncelle içinde) çağrılırken okunmuş kayıtlar verilmelidir;
    // aynı işlemde ikinci kez kilit istemek beklemeye yol açar.
    $kayitlar = kayitlari_sirala(kullanici_kayitlari($tumKayitlar ?? veri_oku('bakim')['kayitlar'], $kullanici['id']));
    // Kilometre sayacı geri gitmez: güncel km hiçbir zaman en yüksek kayıttan düşük kabul edilmez.
    $guncelKm = max((int) ($kullanici['guncel_km'] ?? 0), en_yuksek_km($kayitlar));
    $araliklar = kullanici_araliklari($kullanici);
    $bugun = bugun_tarihi();
    $durumlar = $kayitlar === [] ? [] : bakim_durumlari($kayitlar, $guncelKm, YAKLASAN_ESIK_KM, $araliklar, $bugun);
    $kmGecmisi = km_gecmisi($kullanici);
    $bildirimler = bildirimleri_olustur($durumlar, okunan_bildirimler($kullanici));
    $arac = arac_bilgisi($kullanici);
    $fotoYolu = $arac['foto'] !== null ? foto_yolu($arac['foto']) : null;

    return [
        'kullanici'   => $kullanici,
        'kayitlar'    => $kayitlar,
        'guncel_km'   => $guncelKm,
        'araliklar'   => $araliklar,
        'bugun'       => $bugun,
        'durumlar'    => $durumlar,
        'km_gecmisi'  => $kmGecmisi,
        'gunluk_km'   => gunluk_km($kayitlar, $kmGecmisi),
        'bildirimler' => $bildirimler,
        'okunmamis'   => okunmamis_sayisi($bildirimler),
        'arac'        => $arac,
        'foto_var'    => $fotoYolu !== null && is_file($fotoYolu),
    ];
}

/**
 * Güncel kilometreyi kaydeder ve km geçmişine ekler.
 * Yeni değer en yüksek bakım kaydından küçükse DomainException (Türkçe mesaj).
 */
function guncel_km_kaydet(string $kullaniciId, int $yeniKm): void
{
    veri_guncelle(['bakim', 'kullanicilar'], static function (array $v) use ($kullaniciId, $yeniKm): array {
        $enYuksek = en_yuksek_km(kullanici_kayitlari($v['bakim']['kayitlar'], $kullaniciId));
        if ($yeniKm < $enYuksek) {
            throw new DomainException('Güncel kilometre, en yüksek bakım kaydındaki kilometreden (' . km_bicimle($enYuksek) . ') küçük olamaz.');
        }
        foreach ($v['kullanicilar']['kullanicilar'] as $i => $k) {
            if ($k['id'] === $kullaniciId) {
                $v['kullanicilar']['kullanicilar'][$i]['guncel_km'] = $yeniKm;
                $v['kullanicilar']['kullanicilar'][$i]['km_gecmisi'] = km_gecmisine_ekle(km_gecmisi($k), bugun_tarihi(), $yeniKm);
            }
        }
        return ['kullanicilar' => $v['kullanicilar']];
    });
}

/** Ekle/düzenle sonrası dönülebilecek sayfalar (açık yönlendirmeye karşı beyaz liste). */
function donus_adresi($deger, string $varsayilan = 'gecmis.php'): string
{
    $izinli = ['index' => 'index.php', 'gecmis' => 'gecmis.php', 'plan' => 'plan.php', 'takvim' => 'takvim.php', 'garaj' => 'garaj.php', 'bildirimler' => 'bildirimler.php'];
    return is_string($deger) && isset($izinli[$deger]) ? $izinli[$deger] : $varsayilan;
}
