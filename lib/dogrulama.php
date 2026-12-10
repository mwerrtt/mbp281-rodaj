<?php
/**
 * Rodaj — sunucu tarafı doğrulama.
 *
 * Tarayıcıdaki kontroller yalnızca kolaylık içindir; asıl karar burada verilir.
 * Her fonksiyon temizlenmiş değeri ve alan bazında Türkçe hata mesajlarını döndürür.
 */

declare(strict_types=1);

require_once __DIR__ . '/ayarlar.php';
require_once __DIR__ . '/bakim.php';

/**
 * Formdan gelen bir alanı metin olarak alır. Dizi gibi beklenmeyen tipler null döner.
 *
 * @param array<string, mixed> $girdi
 */
function alan_metni(array $girdi, string $ad): ?string
{
    if (!array_key_exists($ad, $girdi)) {
        return '';
    }
    $deger = $girdi[$ad];
    if (!is_string($deger)) {
        return null; // yanlış veri tipi (ör. tur[]=...)
    }
    return trim($deger);
}

/** YYYY-AA-GG biçiminde ve takvimde var olan tarih mi? */
function tarih_coz(string $metin): ?DateTimeImmutable
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $metin)) {
        return null;
    }
    $tarih = DateTimeImmutable::createFromFormat('!Y-m-d', $metin);
    if ($tarih === false || $tarih->format('Y-m-d') !== $metin) {
        return null; // ör. 2026-02-30
    }
    return $tarih;
}

function bugun(): string
{
    return bugun_tarihi();
}

/**
 * Kilometre metnini doğrular.
 *
 * @return array{0: ?int, 1: ?string} [değer, hata]
 */
function km_dogrula(?string $metin, string $alanAdi = 'Kilometre'): array
{
    if ($metin === null) {
        return [null, $alanAdi . ' için geçersiz veri tipi gönderildi.'];
    }
    if ($metin === '') {
        return [null, $alanAdi . ' boş bırakılamaz.'];
    }
    if (preg_match('/^-\s*\d/', $metin)) {
        return [null, $alanAdi . ' negatif olamaz.'];
    }
    if (!preg_match('/^\d{1,7}$/', $metin)) {
        return [null, $alanAdi . ' yalnızca rakamlardan oluşan bir tam sayı olmalıdır (ör. 12500).'];
    }
    $deger = (int) $metin;
    if ($deger > KM_UST_SINIR) {
        return [null, $alanAdi . ' en fazla ' . number_format(KM_UST_SINIR, 0, ',', '.') . ' olabilir.'];
    }
    return [$deger, null];
}

/**
 * Ücret metnini doğrular. "1250", "1250.50" ve "1250,50" kabul edilir.
 *
 * @return array{0: ?float, 1: ?string}
 */
function ucret_dogrula(?string $metin): array
{
    if ($metin === null) {
        return [null, 'Ücret için geçersiz veri tipi gönderildi.'];
    }
    if ($metin === '') {
        return [null, 'Ücret boş bırakılamaz. Ücretsiz işlemler için 0 yazın.'];
    }
    if (preg_match('/^-\s*\d/', $metin)) {
        return [null, 'Ücret negatif olamaz.'];
    }
    if (!preg_match('/^\d{1,7}([.,]\d{1,2})?$/', $metin)) {
        return [null, 'Ücret sayı olmalıdır; en fazla iki ondalık basamak kullanın (ör. 1250,50).'];
    }
    $deger = round((float) str_replace(',', '.', $metin), 2);
    if ($deger > UCRET_UST_SINIR) {
        return [null, 'Ücret en fazla ' . number_format(UCRET_UST_SINIR, 0, ',', '.') . ' ₺ olabilir.'];
    }
    return [$deger, null];
}

/**
 * Bakım kaydı formunu doğrular.
 *
 * @param array<string, mixed> $girdi Genellikle $_POST
 * @return array{0: array{tur: string, tarih: string, km: int, ucret: float, not: string}|null, 1: array<string, string>}
 */
function bakim_formunu_dogrula(array $girdi): array
{
    $hatalar = [];
    $temiz = [];

    // Bakım türü
    $tur = alan_metni($girdi, 'tur');
    if ($tur === null) {
        $hatalar['tur'] = 'Bakım türü için geçersiz veri tipi gönderildi.';
    } elseif ($tur === '') {
        $hatalar['tur'] = 'Bakım türü seçilmelidir.';
    } elseif (!array_key_exists($tur, bakim_turleri())) {
        $hatalar['tur'] = 'Geçersiz bakım türü seçildi.';
    } else {
        $temiz['tur'] = $tur;
    }

    // Tarih
    $tarihMetni = alan_metni($girdi, 'tarih');
    if ($tarihMetni === null) {
        $hatalar['tarih'] = 'Tarih için geçersiz veri tipi gönderildi.';
    } elseif ($tarihMetni === '') {
        $hatalar['tarih'] = 'Tarih boş bırakılamaz.';
    } elseif (tarih_coz($tarihMetni) === null) {
        $hatalar['tarih'] = 'Geçerli bir tarih girin (GG.AA.YYYY).';
    } elseif ($tarihMetni > bugun()) {
        $hatalar['tarih'] = 'Bakım tarihi bugünden ileri olamaz.';
    } elseif ($tarihMetni < EN_ESKI_TARIH) {
        $hatalar['tarih'] = 'Bakım tarihi ' . date('d.m.Y', (int) strtotime(EN_ESKI_TARIH)) . ' tarihinden önce olamaz.';
    } else {
        $temiz['tarih'] = $tarihMetni;
    }

    // Kilometre
    [$km, $kmHata] = km_dogrula(alan_metni($girdi, 'km'));
    if ($kmHata !== null) {
        $hatalar['km'] = $kmHata;
    } else {
        $temiz['km'] = $km;
    }

    // Ücret
    [$ucret, $ucretHata] = ucret_dogrula(alan_metni($girdi, 'ucret'));
    if ($ucretHata !== null) {
        $hatalar['ucret'] = $ucretHata;
    } else {
        $temiz['ucret'] = $ucret;
    }

    // Not (isteğe bağlı)
    $not = alan_metni($girdi, 'not');
    if ($not === null) {
        $hatalar['not'] = 'Not için geçersiz veri tipi gönderildi.';
    } else {
        // Kontrol karakterlerini (satır sonu ve sekme hariç) temizle.
        $not = (string) preg_replace('/[^\P{Cc}\n\t]/u', '', str_replace("\r\n", "\n", $not));
        if (!mb_check_encoding($not, 'UTF-8')) {
            $hatalar['not'] = 'Not geçersiz karakterler içeriyor.';
        } elseif (mb_strlen($not, 'UTF-8') > NOT_UZUNLUK_SINIR) {
            $hatalar['not'] = 'Not en fazla ' . NOT_UZUNLUK_SINIR . ' karakter olabilir.';
        } else {
            $temiz['not'] = $not;
        }
    }

    if ($hatalar !== []) {
        return [null, $hatalar];
    }
    return [$temiz, []];
}

/**
 * Filtre parametrelerini (genellikle $_GET) doğrular. Geçersiz değerler
 * filtreye uygulanmaz ve kullanıcıya bildirilir.
 *
 * @param array<string, mixed> $girdi
 * @return array{0: array{tur: string, baslangic: string, bitis: string, q: string, sirala: string}, 1: string[]}
 */
function filtreyi_dogrula(array $girdi): array
{
    $filtre = ['tur' => '', 'baslangic' => '', 'bitis' => '', 'q' => '', 'sirala' => 'yeni'];
    $uyarilar = [];

    $q = alan_metni($girdi, 'q');
    if ($q !== null && $q !== '') {
        $q = (string) preg_replace('/[\x00-\x1F\x7F]/u', ' ', $q);
        if (!mb_check_encoding($q, 'UTF-8')) {
            $uyarilar[] = 'Arama metni geçersiz karakterler içerdiği için yok sayıldı.';
        } else {
            $filtre['q'] = mb_substr(trim($q), 0, ARAMA_UZUNLUK_SINIR, 'UTF-8');
        }
    }
    $sirala = alan_metni($girdi, 'sirala');
    if ($sirala !== null && $sirala !== '') {
        if (array_key_exists($sirala, siralama_secenekleri())) {
            $filtre['sirala'] = $sirala;
        } else {
            $uyarilar[] = 'Geçersiz sıralama seçeneği yok sayıldı.';
        }
    }

    $tur = alan_metni($girdi, 'tur');
    if ($tur !== null && $tur !== '') {
        if (array_key_exists($tur, bakim_turleri())) {
            $filtre['tur'] = $tur;
        } else {
            $uyarilar[] = 'Geçersiz bakım türü filtresi yok sayıldı.';
        }
    }
    foreach (['baslangic' => 'Başlangıç', 'bitis' => 'Bitiş'] as $alan => $etiket) {
        $metin = alan_metni($girdi, $alan);
        if ($metin === null || $metin === '') {
            continue;
        }
        if (tarih_coz($metin) === null) {
            $uyarilar[] = $etiket . ' tarihi geçersiz olduğu için yok sayıldı.';
        } else {
            $filtre[$alan] = $metin;
        }
    }
    if ($filtre['baslangic'] !== '' && $filtre['bitis'] !== '' && $filtre['baslangic'] > $filtre['bitis']) {
        $uyarilar[] = 'Başlangıç tarihi bitiş tarihinden sonra olamaz; tarih aralığı yok sayıldı.';
        $filtre['baslangic'] = '';
        $filtre['bitis'] = '';
    }
    return [$filtre, $uyarilar];
}
