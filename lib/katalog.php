<?php
/**
 * Rodaj — motosiklet kataloğu (salt okunur).
 *
 * Katalog lib/motosiklet-katalogu.json dosyasındadır ve depoyla birlikte gelir;
 * uygulama bu dosyaya hiçbir zaman yazmaz. Teknik bilgiler kaynak bağlantısıyla
 * birlikte tutulur; doğrulanamayan alanlar null bırakılır. Görseller
 * assets/images/motorcycles/ altında yerel olarak saklanır ve her birinin
 * kaynak, yazar ve lisans bilgisi kayıttadır.
 *
 * lib/uretici-katalogu.json, markaların resmî sitelerinden toplanan model yılı ve
 * renk sürümlerini (surumler) ekler. Bu görseller kişisel ve yerel kullanım içindir,
 * depoya dahil değildir (assets/images/uretici/ .gitignore içindedir); bu yüzden
 * her sürümün dosyası gösterilmeden önce diskte aranır. Dosyası olmayan sürüm hiç
 * yokmuş gibi davranılır ve Commons fotoğrafına geri dönülür.
 */

declare(strict_types=1);

const KATALOG_DOSYASI = __DIR__ . '/motosiklet-katalogu.json';
const URETICI_KATALOG_DOSYASI = __DIR__ . '/uretici-katalogu.json';
const URETICI_GORSEL_DESENI = '#^assets/images/uretici/[a-z0-9-]+/[a-z0-9-]+/(?:\d{4}|guncel)/[a-z0-9-]+\.webp$#';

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
    // Üretici sürümleri: Commons modeline eşleşenler o kayda eklenir, diğerleri yeni model olur.
    $uretici = is_file(URETICI_KATALOG_DOSYASI) ? json_decode((string) file_get_contents(URETICI_KATALOG_DOSYASI), true) : null;
    foreach (is_array($uretici['modeller'] ?? null) ? $uretici['modeller'] : [] as $u) {
        if (!is_array($u) || !is_string($u['id'] ?? null) || !katalog_kimligi_gecerli_mi($u['id']) || !is_array($u['surumler'] ?? null)) {
            continue;
        }
        $surumler = array_values(array_filter($u['surumler'], static fn ($s): bool => is_array($s) && is_string($s['id'] ?? null)
            && preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $s['id']) === 1 && is_string($s['gorsel'] ?? null) && preg_match(URETICI_GORSEL_DESENI, $s['gorsel']) === 1));
        if ($surumler === []) {
            continue;
        }
        $yillar = array_values(array_filter(array_column($surumler, 'yil'), 'is_int'));
        if (isset($modeller[$u['id']])) {
            $m = &$modeller[$u['id']];
            $m['surumler'] = $surumler;
            if (!is_int($m['motor_cc'] ?? null) && is_int($u['motor_cc'] ?? null)) {
                $m['motor_cc'] = $u['motor_cc'];
                // Hacim üreticinin resmî sayfasından geldi; kaynak olarak o sayfa yazılır.
                $m['bilgi_kaynagi'] ??= is_string($surumler[0]['kaynak_sayfa'] ?? null) ? $surumler[0]['kaynak_sayfa'] : ($u['kaynak_site'] ?? null);
            }
            $m['kategori'] ??= is_string($u['kategori'] ?? null) ? $u['kategori'] : null;
            $m['uretici_site'] = is_string($u['kaynak_site'] ?? null) ? $u['kaynak_site'] : null;
            unset($m);
        } elseif (is_string($u['marka'] ?? null) && is_string($u['model'] ?? null)) {
            $modeller[$u['id']] = [
                'id' => $u['id'], 'marka' => $u['marka'], 'model' => $u['model'],
                'yil_baslangic' => null, 'yil_bitis' => null,
                'model_yillari' => $yillar !== [] ? [min($yillar), max($yillar)] : null,
                'motor_cc' => is_int($u['motor_cc'] ?? null) ? $u['motor_cc'] : null,
                'kategori' => is_string($u['kategori'] ?? null) && isset(KATALOG_KATEGORILERI[$u['kategori']]) ? $u['kategori'] : null,
                'bilgi_kaynagi' => is_string($surumler[0]['kaynak_sayfa'] ?? null) ? $surumler[0]['kaynak_sayfa'] : ($u['kaynak_site'] ?? null),
                'uretici_site' => is_string($u['kaynak_site'] ?? null) ? $u['kaynak_site'] : null,
                'gorsel' => null, 'gorsel_kucuk' => null, 'gorsel_kaynak' => null, 'gorsel_dosya' => null,
                'gorsel_yazar' => null, 'gorsel_lisans' => null, 'gorsel_lisans_url' => null,
                'surumler' => $surumler,
            ];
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

/** Üretici sürüm kimliği biçimi (ör. ktm-390-duke-2027-siyah). */
function surum_kimligi_gecerli_mi(string $id): bool
{
    return (bool) preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $id) && strlen($id) <= 160;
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

/** "2014–2020", "2021 ve sonrası", üretici kaydında "2026–2027 model yılları" ya da null. */
function katalog_yil_araligi(array $m): ?string
{
    $bas = is_int($m['yil_baslangic'] ?? null) ? $m['yil_baslangic'] : null;
    $bit = is_int($m['yil_bitis'] ?? null) ? $m['yil_bitis'] : null;
    if ($bas === null) {
        $my = $m['model_yillari'] ?? null;
        if (is_array($my) && count($my) === 2) {
            return ($my[0] === $my[1] ? $my[0] . ' model yılı' : $my[0] . '–' . $my[1] . ' model yılları');
        }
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
 * Dosyası diskte bulunan üretici sürümleri (yeniden eskiye). Dosyalar depoda olmadığı
 * için temiz bir kopyada liste boş döner.
 *
 * @return array<int, array{id: string, yil: ?int, nesil: ?string, renk: ?string, gorsel: string, gorsel_kucuk: ?string, kaynak_gorsel: ?string, kaynak_sayfa: ?string}>
 */
function katalog_surumleri(?array $m): array
{
    static $var = [];
    $kok = dirname(__DIR__);
    $sonuc = [];
    foreach (is_array($m['surumler'] ?? null) ? $m['surumler'] : [] as $s) {
        $var[$s['gorsel']] ??= is_file($kok . '/' . $s['gorsel']);
        if (!$var[$s['gorsel']]) {
            continue;
        }
        $kucuk = is_string($s['gorsel_kucuk'] ?? null) && preg_match(URETICI_GORSEL_DESENI, $s['gorsel_kucuk']) === 1 && is_file($kok . '/' . $s['gorsel_kucuk']) ? $s['gorsel_kucuk'] : null;
        $imza = $s['gorsel_surumu'] ?? null;
        $sorgu = is_string($imza) && preg_match('/^[a-f0-9]{12}$/D', $imza) ? '?v=' . $imza : '';
        $sonuc[] = [
            'id' => $s['id'],
            'yil' => is_int($s['yil'] ?? null) ? $s['yil'] : null,
            'nesil' => is_string($s['nesil'] ?? null) ? $s['nesil'] : null,
            'renk' => is_string($s['renk'] ?? null) ? $s['renk'] : null,
            'gorsel' => $s['gorsel'] . $sorgu,
            'gorsel_kucuk' => $kucuk !== null ? $kucuk . $sorgu : null,
            'kaynak_gorsel' => is_string($s['kaynak_gorsel'] ?? null) ? $s['kaynak_gorsel'] : null,
            'kaynak_sayfa' => is_string($s['kaynak_sayfa'] ?? null) ? $s['kaynak_sayfa'] : null,
        ];
    }
    return $sonuc;
}

/** Sürümün kısa adı: "2027 · Siyah", "2027 model yılı", "Güncel model · Beyaz". */
function surum_etiketi(array $s): string
{
    $yil = $s['yil'] !== null ? (string) $s['yil'] : 'Güncel model';
    return $s['renk'] !== null ? $yil . ' · ' . $s['renk'] : ($s['yil'] !== null ? $yil . ' model yılı' : $yil);
}

/**
 * Araca uyan üretici sürümü. Model yılları birbirine karıştırılmaz:
 *  1. Kayıtlı sürüm (katalog_surum) dosyasıyla duruyorsa o.
 *  2. Model yılı girilmişse yalnızca aynı yılın sürümleri; renk adı uyuşan önce.
 *  3. Model yılı girilmemişse en yeni model yılı (etiketiyle birlikte gösterilir).
 * Aynı yıla ait sürüm yoksa null döner (başka yılın görseli gösterilmez).
 *
 * @return ?array{surum: array, eslesme: string}
 */
function arac_surumu(array $arac, ?array $m): ?array
{
    $surumler = katalog_surumleri($m);
    if ($surumler === []) {
        return null;
    }
    $secili = $arac['katalog_surum'] ?? null;
    foreach ($surumler as $s) {
        if ($secili !== null && $s['id'] === $secili) {
            return ['surum' => $s, 'eslesme' => 'secili'];
        }
    }
    $yil = $arac['yil'] ?? null;
    $hedefYil = $yil ?? $surumler[0]['yil']; // Katalog model yılına göre azalan sırada.
    $adaylar = array_values(array_filter($surumler, static fn ($s) => $s['yil'] === $hedefYil));
    if ($adaylar === []) {
        return null;
    }
    $renk = mb_strtolower(trim((string) ($arac['renk'] ?? '')), 'UTF-8');
    if ($renk !== '') {
        foreach ($adaylar as $s) {
            if ($s['renk'] !== null && (str_contains(mb_strtolower($s['renk'], 'UTF-8'), $renk) || str_contains($renk, mb_strtolower($s['renk'], 'UTF-8')))) {
                return ['surum' => $s, 'eslesme' => $yil !== null ? 'yil' : 'en-yeni'];
            }
        }
    }
    return ['surum' => $adaylar[0], 'eslesme' => $yil !== null ? 'yil' : 'en-yeni'];
}

/**
 * Araç için gösterilecek görsel. Öncelik: kullanıcının fotoğrafı → üretici sürümü
 * (aynı model yılı) → Commons katalog görseli → yok.
 *
 * @return array{tur: string, src: ?string, srcset: ?string, en: int, boy: int, alt: string, atif: ?array, surum?: array, eslesme?: string}
 */
function arac_gorseli(array $arac, bool $fotoVar): array
{
    $alt = arac_adi($arac);
    if ($fotoVar && $arac['foto'] !== null) {
        return ['tur' => 'kisisel', 'src' => 'foto.php?v=' . substr($arac['foto'], 17, 8), 'srcset' => null,
            'en' => 1600, 'boy' => 1000, 'alt' => $alt . ' (kendi fotoğrafınız)', 'atif' => null];
    }
    $m = katalog_bul($arac['katalog_id'] ?? null);
    $sec = arac_surumu($arac, $m);
    if ($sec !== null) {
        $s = $sec['surum'];
        return [
            'tur' => 'uretici',
            'src' => $s['gorsel'],
            'srcset' => $s['gorsel_kucuk'] !== null ? $s['gorsel_kucuk'] . ' 800w, ' . $s['gorsel'] . ' 1600w' : null,
            'en' => 1600, 'boy' => 1000,
            'alt' => $m['marka'] . ' ' . $m['model'] . ', ' . surum_etiketi($s) . ' (üretici görseli)',
            'atif' => ['marka' => $m['marka'], 'kaynak' => $s['kaynak_sayfa'] ?? ($m['uretici_site'] ?? null)],
            'surum' => $s,
            'eslesme' => $sec['eslesme'],
        ];
    }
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


/**
 * Üretici kataloğunun kaynak özeti: marka başına resmî site, kullanım koşulları notu,
 * yerelde bulunan sürüm sayısı ve atlanan sayfalar; ayrıca görsel alınamayan markalar.
 *
 * @return array{markalar: list<array<string, mixed>>, erisilemeyen: list<array<string, string>>}
 */
function uretici_kaynaklari(): array
{
    $ham = is_file(URETICI_KATALOG_DOSYASI) ? json_decode((string) file_get_contents(URETICI_KATALOG_DOSYASI), true) : null;
    if (!is_array($ham)) {
        return ['markalar' => [], 'erisilemeyen' => []];
    }
    $sayim = [];
    foreach (katalog()['modeller'] as $m) {
        $n = count(katalog_surumleri($m));
        if ($n > 0) {
            $sayim[$m['marka']]['model'] = ($sayim[$m['marka']]['model'] ?? 0) + 1;
            $sayim[$m['marka']]['gorsel'] = ($sayim[$m['marka']]['gorsel'] ?? 0) + $n;
        }
    }
    $markalar = [];
    foreach ((array) ($ham['kaynaklar'] ?? []) as $k) {
        if (!is_string($k['marka'] ?? null) || !is_string($k['site'] ?? null) || !str_starts_with($k['site'], 'https://')) {
            continue;
        }
        $markalar[] = [
            'marka' => $k['marka'],
            'site' => $k['site'],
            'kosullar' => is_string($k['kosullar'] ?? null) && str_starts_with($k['kosullar'], 'https://') ? $k['kosullar'] : null,
            'not' => is_string($k['not'] ?? null) ? $k['not'] : null,
            'engel' => count((array) ($k['engel'] ?? [])),
            'toplama' => is_string($k['toplama'] ?? null) ? $k['toplama'] : null,
            'model' => $sayim[$k['marka']]['model'] ?? 0,
            'gorsel' => $sayim[$k['marka']]['gorsel'] ?? 0,
        ];
    }
    usort($markalar, static fn (array $a, array $b): int => strcasecmp($a['marka'], $b['marka']));
    $erisilemeyen = array_values(array_filter((array) ($ham['erisilemeyen'] ?? []), static fn ($e) => is_string($e['marka'] ?? null) && is_string($e['neden'] ?? null)));
    return ['markalar' => $markalar, 'erisilemeyen' => $erisilemeyen];
}
