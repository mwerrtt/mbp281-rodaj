<?php
/**
 * Rodaj — motosiklet kataloğu (salt okunur).
 *
 * Katalog lib/motosiklet-katalogu.json dosyasındadır ve depoyla birlikte gelir;
 * uygulama bu dosyaya hiçbir zaman yazmaz. Teknik bilgiler kaynak bağlantısıyla
 * birlikte tutulur; doğrulanamayan alanlar null bırakılır. Görseller
 * assets/images/motorcycles/ altında yerel olarak saklanır ve her birinin
 * kaynak, yazar ve lisans bilgisi kayıttadır.
 */

declare(strict_types=1);

const KATALOG_DOSYASI = __DIR__ . '/motosiklet-katalogu.json';

/** Katalog kategorilerinin Türkçe adları. */
const KATALOG_KATEGORILERI = [
    'scooter'      => 'Scooter',
    'maxi_scooter' => 'Maxi scooter',
    'naked'        => 'Naked',
    'spor'         => 'Spor',
    'spor_touring' => 'Spor touring',
    'adventure'    => 'Adventure',
    'touring'      => 'Touring',
    'cruiser'      => 'Cruiser',
    'klasik'       => 'Klasik',
    'scrambler'    => 'Scrambler',
    'enduro'       => 'Enduro / arazi',
    'supermoto'    => 'Supermoto',
    'commuter'     => 'Şehir içi (commuter)',
];

/**
 * Kataloğu bir kez okur. Dosya yoksa veya bozuksa boş katalog döner; katalog
 * salt okunur olduğu için bu durum hiçbir kullanıcı verisini etkilemez.
 *
 * @return array{markalar: array<int, array{id: string, ad: string}>, modeller: array<string, array>}
 */
function katalog(): array
{
    static $onbellek = null;
    if ($onbellek !== null) {
        return $onbellek;
    }
    $ham = is_file(KATALOG_DOSYASI) ? file_get_contents(KATALOG_DOSYASI) : false;
    $veri = is_string($ham) ? json_decode($ham, true) : null;
    $modeller = [];
    foreach (is_array($veri['modeller'] ?? null) ? $veri['modeller'] : [] as $m) {
        if (is_array($m) && is_string($m['id'] ?? null) && is_string($m['marka'] ?? null) && is_string($m['model'] ?? null)) {
            $modeller[$m['id']] = $m;
        }
    }
    $markalar = [];
    foreach (is_array($veri['markalar'] ?? null) ? $veri['markalar'] : [] as $mk) {
        if (is_array($mk) && is_string($mk['id'] ?? null) && is_string($mk['ad'] ?? null)) {
            $markalar[] = ['id' => $mk['id'], 'ad' => $mk['ad']];
        }
    }
    return $onbellek = ['markalar' => $markalar, 'modeller' => $modeller];
}

/** Kimliğe göre katalog kaydı; yoksa null. */
function katalog_bul(?string $id): ?array
{
    return $id !== null && $id !== '' ? (katalog()['modeller'][$id] ?? null) : null;
}

/** Katalog kimliği biçimi (ör. yamaha-mt-07). */
function katalog_kimligi_gecerli_mi(string $id): bool
{
    return (bool) preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $id) && strlen($id) <= 80;
}

/**
 * Markaya göre gruplanmış modeller (marka sırası katalogdaki gibi, modeller ada göre).
 *
 * @return array<string, array{ad: string, modeller: array<int, array>}>
 */
function katalog_markaya_gore(): array
{
    $gruplar = [];
    foreach (katalog()['markalar'] as $mk) {
        $gruplar[$mk['ad']] = ['ad' => $mk['ad'], 'modeller' => []];
    }
    foreach (katalog()['modeller'] as $m) {
        $gruplar[$m['marka']] ??= ['ad' => $m['marka'], 'modeller' => []];
        $gruplar[$m['marka']]['modeller'][] = $m;
    }
    foreach ($gruplar as &$g) {
        usort($g['modeller'], static fn (array $a, array $b): int => strnatcasecmp($a['model'], $b['model']));
    }
    unset($g);
    return $gruplar;
}

/** Kategori anahtarının Türkçe adı; bilinmiyorsa null. */
function katalog_kategori_adi(?string $anahtar): ?string
{
    return $anahtar !== null ? (KATALOG_KATEGORILERI[$anahtar] ?? null) : null;
}

/** "2014–2020", "2021 ve sonrası" ya da null. */
function katalog_yil_araligi(array $m): ?string
{
    $bas = is_int($m['yil_baslangic'] ?? null) ? $m['yil_baslangic'] : null;
    $bit = is_int($m['yil_bitis'] ?? null) ? $m['yil_bitis'] : null;
    if ($bas === null) {
        return null;
    }
    return $bit === null ? $bas . ' ve sonrası' : ($bas === $bit ? (string) $bas : $bas . '–' . $bit);
}

/** Görsel dosyası diskte var mı? (yol katalogdan gelir, kullanıcıdan değil) */
function katalog_gorseli_var_mi(array $m): bool
{
    $yol = is_string($m['gorsel'] ?? null) ? $m['gorsel'] : '';
    return $yol !== '' && preg_match('#^assets/images/motorcycles/[a-z0-9-]+/[a-z0-9-]+\.webp$#', $yol) === 1
        && is_file(dirname(__DIR__) . '/' . $yol);
}

/**
 * Araç için gösterilecek görsel. Öncelik: kullanıcının fotoğrafı → katalog görseli → yok.
 *
 * @return array{tur: string, src: ?string, srcset: ?string, en: int, boy: int, alt: string, atif: ?array}
 */
function arac_gorseli(array $arac, bool $fotoVar): array
{
    $alt = arac_adi($arac);
    if ($fotoVar && $arac['foto'] !== null) {
        return ['tur' => 'kisisel', 'src' => 'foto.php?v=' . substr($arac['foto'], 17, 8), 'srcset' => null,
            'en' => 1600, 'boy' => 1000, 'alt' => $alt . ' (kendi fotoğrafınız)', 'atif' => null];
    }
    $m = katalog_bul($arac['katalog_id'] ?? null);
    if ($m !== null && katalog_gorseli_var_mi($m)) {
        $kucuk = is_string($m['gorsel_kucuk'] ?? null) && is_file(dirname(__DIR__) . '/' . $m['gorsel_kucuk']) ? $m['gorsel_kucuk'] : null;
        return [
            'tur' => 'katalog',
            'src' => $m['gorsel'],
            'srcset' => $kucuk !== null ? $kucuk . ' 800w, ' . $m['gorsel'] . ' 1600w' : null,
            'en' => 1600, 'boy' => 1000,
            'alt' => $m['marka'] . ' ' . $m['model'] . ' (katalog fotoğrafı)',
            'atif' => katalog_atfi($m),
        ];
    }
    return ['tur' => 'yok', 'src' => null, 'srcset' => null, 'en' => 0, 'boy' => 0, 'alt' => $alt, 'atif' => null];
}

/** @return ?array{yazar: string, lisans: string, lisans_url: ?string, kaynak: string} */
function katalog_atfi(array $m): ?array
{
    if (!is_string($m['gorsel_kaynak'] ?? null) || !is_string($m['gorsel_lisans'] ?? null)) {
        return null;
    }
    return [
        'yazar' => is_string($m['gorsel_yazar'] ?? null) && $m['gorsel_yazar'] !== '' ? $m['gorsel_yazar'] : 'Bilinmiyor',
        'lisans' => $m['gorsel_lisans'],
        'lisans_url' => is_string($m['gorsel_lisans_url'] ?? null) ? $m['gorsel_lisans_url'] : null,
        'kaynak' => $m['gorsel_kaynak'],
    ];
}
