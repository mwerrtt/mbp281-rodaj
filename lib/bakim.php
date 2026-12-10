<?php
/**
 * Rodaj — bakım hesapları: durumlar, filtre, toplamlar ve biçimlendirme.
 * Bu dosyadaki fonksiyonlar dosya okuma/yazma yapmaz; bu sayede kolayca test edilir.
 */

declare(strict_types=1);

require_once __DIR__ . '/ayarlar.php';

/** Durum anahtarları ve arayüz etiketleri */
const DURUM_ETIKETLERI = [
    'geciken'   => 'Gecikti',
    'yaklasan'  => 'Yaklaşıyor',
    'guncel'    => 'Güncel',
    'kayit_yok' => 'Kayıt yok',
];

/**
 * Kalan kilometreye göre durumu belirler (tek kural yeri).
 *   kalan <= 0            → geciken (0: bakım zamanı geldi)
 *   0 < kalan <= eşik     → yaklasan (tam eşik dahil)
 *   kalan > eşik          → guncel
 */
function durum_hesapla(int $kalanKm, int $esikKm = YAKLASAN_ESIK_KM): string
{
    if ($kalanKm <= 0) {
        return 'geciken';
    }
    if ($kalanKm <= $esikKm) {
        return 'yaklasan';
    }
    return 'guncel';
}

/** Kullanıcıya gösterilecek durum açıklaması. */
function durum_mesaji(string $durum, ?int $kalanKm): string
{
    if ($durum === 'kayit_yok' || $kalanKm === null) {
        return 'Bu tür için henüz bakım kaydı yok.';
    }
    if ($kalanKm === 0) {
        return 'Bakım zamanı geldi.';
    }
    if ($kalanKm < 0) {
        return km_bicimle(-$kalanKm) . ' gecikti.';
    }
    return km_bicimle($kalanKm) . ' kaldı.';
}

/**
 * Bir türün "son geçerli" kaydı: en yüksek kilometreli kayıt.
 * Eşitlikte daha yeni tarih, o da eşitse son güncellenen kayıt seçilir.
 */
function son_gecerli_kayit(array $kayitlar, string $tur): ?array
{
    $secilen = null;
    foreach ($kayitlar as $kayit) {
        if ($kayit['tur'] !== $tur) {
            continue;
        }
        if ($secilen === null
            || $kayit['km'] > $secilen['km']
            || ($kayit['km'] === $secilen['km'] && $kayit['tarih'] > $secilen['tarih'])
            || ($kayit['km'] === $secilen['km'] && $kayit['tarih'] === $secilen['tarih']
                && ($kayit['guncelleme'] ?? '') > ($secilen['guncelleme'] ?? ''))
        ) {
            $secilen = $kayit;
        }
    }
    return $secilen;
}

/** Durumların önem sırası (küçük = daha acil). */
const DURUM_ONCELIGI = ['geciken' => 0, 'yaklasan' => 1, 'kayit_yok' => 2, 'guncel' => 3];

/** Süre kuralı: kalan güne göre durum (tek kural yeri). */
function sure_durumu_hesapla(int $kalanGun, int $esikGun = YAKLASAN_ESIK_GUN): string
{
    if ($kalanGun <= 0) {
        return 'geciken';
    }
    if ($kalanGun <= $esikGun) {
        return 'yaklasan';
    }
    return 'guncel';
}

/** Süre kuralının kullanıcı mesajı. */
function sure_mesaji(int $kalanGun): string
{
    if ($kalanGun === 0) {
        return 'Süre bugün doldu.';
    }
    if ($kalanGun < 0) {
        return 'Süre ' . gun_bicimle(-$kalanGun) . ' önce doldu.';
    }
    return 'Süre dolmasına ' . gun_bicimle($kalanGun) . ' kaldı.';
}

/** "1 gün", "3 ay 2 gün" gibi kısa süre metni. */
function gun_bicimle(int $gun): string
{
    if ($gun >= 60) {
        return (int) round($gun / 30.44) . ' ay';
    }
    return $gun . ' gün';
}

/** YYYY-AA-GG + ay sayısı → YYYY-AA-GG. Ay sonu taşmaları ayın son gününe çekilir (31 Oca + 1 ay = 28/29 Şub). */
function tarihe_ay_ekle(string $tarih, int $ay): string
{
    $t = DateTimeImmutable::createFromFormat('!Y-m-d', $tarih);
    if ($t === false) {
        return $tarih;
    }
    $ilkGun = $t->modify('first day of this month')->modify('+' . $ay . ' month');
    $gun = min((int) $t->format('j'), (int) $ilkGun->format('t'));
    return $ilkGun->setDate((int) $ilkGun->format('Y'), (int) $ilkGun->format('n'), $gun)->format('Y-m-d');
}

/** İki tarih arasındaki gün farkı ($bitis − $baslangic). */
function gun_farki(string $baslangic, string $bitis): int
{
    $a = new DateTimeImmutable($baslangic);
    $b = new DateTimeImmutable($bitis);
    return (int) $a->diff($b)->format('%r%a');
}

/**
 * Aralığı tanımlı her bakım türü için durumu hesaplar.
 *
 * $araliklar verilmezse yalnızca lib/ayarlar.php içindeki km aralıkları
 * kullanılır ve süre kuralı uygulanmaz (eski davranış). Uygulama sayfaları
 * kullanici_araliklari() sonucunu verir: kullanıcının km ve ay değerleri.
 *
 * Durum, km ve süre kurallarından hangisi daha acilse odur. "neden" alanı
 * durumu hangi kuralın belirlediğini söyler: 'km', 'sure' veya null.
 *
 * @param array<string, array{km: ?int, ay: ?int}>|null $araliklar
 * @return list<array<string, mixed>>
 */
function bakim_durumlari(array $kayitlar, int $guncelKm, int $esikKm = YAKLASAN_ESIK_KM, ?array $araliklar = null, ?string $bugun = null): array
{
    $bugun = $bugun ?? bugun_tarihi();
    $sonuc = [];
    foreach (bakim_turleri() as $tur => $bilgi) {
        $aralikKm = $araliklar !== null ? ($araliklar[$tur]['km'] ?? null) : $bilgi['aralik_km'];
        $aralikAy = $araliklar !== null ? ($araliklar[$tur]['ay'] ?? null) : null;
        if ($aralikKm === null) {
            continue; // "Diğer" gibi aralıksız türler uyarıya girmez
        }
        $son = son_gecerli_kayit($kayitlar, $tur);
        $sonrakiTarih = null;
        $kalanGun = null;
        $neden = null;
        if ($son === null) {
            $sonraki = null;
            $kalan = null;
            $durum = 'kayit_yok';
            $mesaj = durum_mesaji('kayit_yok', null);
        } else {
            $sonraki = $son['km'] + $aralikKm;
            $kalan = $sonraki - $guncelKm;
            $durum = durum_hesapla($kalan, $esikKm);
            $neden = 'km';
            $mesaj = durum_mesaji($durum, $kalan);
            if ($aralikAy !== null) {
                $sonrakiTarih = tarihe_ay_ekle($son['tarih'], $aralikAy);
                $kalanGun = gun_farki($bugun, $sonrakiTarih);
                $sureDurumu = sure_durumu_hesapla($kalanGun);
                if (DURUM_ONCELIGI[$sureDurumu] < DURUM_ONCELIGI[$durum]) {
                    $durum = $sureDurumu;
                    $neden = 'sure';
                    $mesaj = sure_mesaji($kalanGun);
                }
            }
        }
        $sonuc[] = [
            'tur'           => $tur,
            'etiket'        => $bilgi['etiket'],
            'ikon'          => $bilgi['ikon'],
            'aralik_km'     => $aralikKm,
            'aralik_ay'     => $aralikAy,
            'son_kayit'     => $son,
            'sonraki_km'    => $sonraki,
            'kalan_km'      => $kalan,
            'sonraki_tarih' => $sonrakiTarih,
            'kalan_gun'     => $kalanGun,
            'durum'         => $durum,
            'neden'         => $neden,
            'durum_etiketi' => DURUM_ETIKETLERI[$durum],
            'mesaj'         => $mesaj,
        ];
    }
    return $sonuc;
}

/**
 * Bakım şeridi çizimi için oranlar. Şerit, aralığın %0–120'sini gösterir;
 * %100 bakım noktası, eşik çizgisi ise "yaklaşıyor" bölgesinin başlangıcıdır.
 * Kayıt yoksa null döner (uydurma ilerleme gösterilmez).
 *
 * @return array{kullanim: float, dolu: float, esik: float, bakim: float}|null
 *         Değerler 0–1000 arası SVG birimidir (viewBox genişliği 1000).
 */
function serit_olculeri(array $durum, int $esikKm = YAKLASAN_ESIK_KM): ?array
{
    if ($durum['son_kayit'] === null || $durum['kalan_km'] === null || $durum['aralik_km'] <= 0) {
        return null;
    }
    $aralik = (float) $durum['aralik_km'];
    $kullanim = ($aralik - $durum['kalan_km']) / $aralik;      // 1.0 = bakım zamanı
    $olcek = 1000 / 1.2;                                        // %120 → 1000 birim
    return [
        'kullanim' => $kullanim,
        'dolu'     => round(max(0.0, min($kullanim, 1.2)) * $olcek, 1),
        'esik'     => round(max(0.0, ($aralik - $esikKm) / $aralik) * $olcek, 1),
        'bakim'    => round($olcek, 1),
    ];
}

/** Durumları önem sırasına koyar: geciken, yaklaşan, kayıt yok, güncel. */
function durumlari_onem_sirala(array $durumlar): array
{
    $oncelik = DURUM_ONCELIGI;
    usort($durumlar, static function (array $a, array $b) use ($oncelik): int {
        return [$oncelik[$a['durum']], $a['kalan_km'] ?? PHP_INT_MAX]
            <=> [$oncelik[$b['durum']], $b['kalan_km'] ?? PHP_INT_MAX];
    });
    return $durumlar;
}

/** Bir kullanıcıya ait kayıtlar. */
function kullanici_kayitlari(array $kayitlar, string $kullaniciId): array
{
    return array_values(array_filter($kayitlar, static function (array $k) use ($kullaniciId): bool {
        return $k['kullanici_id'] === $kullaniciId;
    }));
}

/** En yeni kayıt üstte: tarih, sonra kilometre, sonra oluşturma zamanı. */
function kayitlari_sirala(array $kayitlar): array
{
    usort($kayitlar, static function (array $a, array $b): int {
        return [$b['tarih'], $b['km'], $b['olusturma'] ?? ''] <=> [$a['tarih'], $a['km'], $a['olusturma'] ?? ''];
    });
    return $kayitlar;
}

/**
 * Tür ve tarih aralığı filtresi (uçlar dahil).
 *
 * @param array{tur: string, baslangic: string, bitis: string} $filtre
 */
function kayitlari_filtrele(array $kayitlar, array $filtre): array
{
    return array_values(array_filter($kayitlar, static function (array $k) use ($filtre): bool {
        if ($filtre['tur'] !== '' && $k['tur'] !== $filtre['tur']) {
            return false;
        }
        if ($filtre['baslangic'] !== '' && $k['tarih'] < $filtre['baslangic']) {
            return false;
        }
        if ($filtre['bitis'] !== '' && $k['tarih'] > $filtre['bitis']) {
            return false;
        }
        $aranan = $filtre['q'] ?? '';
        if ($aranan !== '') {
            $metin = kucuk_harf_tr($k['not'] . ' ' . tur_etiketi($k['tur']) . ' ' . $k['km'] . ' ' . tarih_bicimle($k['tarih']));
            foreach (preg_split('/\s+/u', kucuk_harf_tr($aranan)) ?: [] as $parca) {
                if ($parca !== '' && mb_strpos($metin, $parca, 0, 'UTF-8') === false) {
                    return false;
                }
            }
        }
        return true;
    }));
}

function filtre_aktif_mi(array $filtre): bool
{
    return $filtre['tur'] !== '' || $filtre['baslangic'] !== '' || $filtre['bitis'] !== '' || ($filtre['q'] ?? '') !== '';
}

/** Türkçe kurallarıyla küçük harf (I → ı, İ → i). */
function kucuk_harf_tr(string $metin): string
{
    return mb_strtolower(strtr($metin, ['I' => 'ı', 'İ' => 'i']), 'UTF-8');
}

/**
 * Sıralama seçenekleri. Anahtar adreste kullanılır.
 *
 * @return array<string, string>
 */
function siralama_secenekleri(): array
{
    return [
        'yeni'  => 'En yeni önce',
        'eski'  => 'En eski önce',
        'ucret' => 'Ücret (yüksekten düşüğe)',
        'km'    => 'Kilometre (yüksekten düşüğe)',
    ];
}

function kayitlari_sirala_secime_gore(array $kayitlar, string $siralama): array
{
    $kayitlar = kayitlari_sirala($kayitlar);
    switch ($siralama) {
        case 'eski':
            return array_reverse($kayitlar);
        case 'ucret':
            usort($kayitlar, static fn(array $a, array $b): int => [(float) $b['ucret'], $b['tarih']] <=> [(float) $a['ucret'], $a['tarih']]);
            return $kayitlar;
        case 'km':
            usort($kayitlar, static fn(array $a, array $b): int => [$b['km'], $b['tarih']] <=> [$a['km'], $a['tarih']]);
            return $kayitlar;
        default:
            return $kayitlar;
    }
}

/** Ücret toplamı kuruş cinsinden (kayan nokta hatası olmaması için tam sayı). */
function toplam_kurus(array $kayitlar): int
{
    $toplam = 0;
    foreach ($kayitlar as $k) {
        $toplam += (int) round(((float) $k['ucret']) * 100);
    }
    return $toplam;
}

/** En yüksek kayıt kilometresi (kayıt yoksa 0). */
function en_yuksek_km(array $kayitlar): int
{
    $enYuksek = 0;
    foreach ($kayitlar as $k) {
        $enYuksek = max($enYuksek, $k['km']);
    }
    return $enYuksek;
}

function para_bicimle(int $kurus): string
{
    return number_format($kurus / 100, 2, ',', '.') . ' ₺';
}

function km_bicimle(int $km): string
{
    return number_format($km, 0, ',', '.') . ' km';
}

function tarih_bicimle(string $isoTarih): string
{
    $t = DateTimeImmutable::createFromFormat('!Y-m-d', $isoTarih);
    return $t ? $t->format('d.m.Y') : $isoTarih;
}

function tur_etiketi(string $tur): string
{
    return bakim_turleri()[$tur]['etiket'] ?? $tur;
}


/** Uygulamanın "bugün"ü (Europe/Istanbul). */
function bugun_tarihi(): string
{
    return (new DateTimeImmutable('today'))->format('Y-m-d');
}

function ay_adi(int $ay): string
{
    return ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'][$ay - 1] ?? '';
}

function ay_kisa_adi(int $ay): string
{
    return ['Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'][$ay - 1] ?? '';
}

/** 2026-03-14 → "14 Mart 2026" */
function tarih_uzun(string $isoTarih): string
{
    $t = DateTimeImmutable::createFromFormat('!Y-m-d', $isoTarih);
    return $t ? (int) $t->format('j') . ' ' . ay_adi((int) $t->format('n')) . ' ' . $t->format('Y') : $isoTarih;
}

// -----------------------------------------------------------------------------
// Kullanım tahmini
// -----------------------------------------------------------------------------

/**
 * Günlük ortalama kilometre. Bakım kayıtları ve km geçmişindeki (tarih, km)
 * noktalarından ilk ve son nokta kullanılır. İki nokta arasında en az
 * TAHMIN_EN_AZ_GUN gün yoksa veya km artmamışsa null döner (tahmin uydurulmaz).
 *
 * @param list<array{tarih: string, km: int}> $kmGecmisi
 */
function gunluk_km(array $kayitlar, array $kmGecmisi): ?float
{
    $noktalar = [];
    foreach ($kayitlar as $k) {
        $noktalar[] = [$k['tarih'], $k['km']];
    }
    foreach ($kmGecmisi as $g) {
        $noktalar[] = [$g['tarih'], $g['km']];
    }
    if (count($noktalar) < 2) {
        return null;
    }
    usort($noktalar, static fn(array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
    [$ilkTarih, $ilkKm] = $noktalar[0];
    [$sonTarih, $sonKm] = $noktalar[count($noktalar) - 1];
    $gun = gun_farki($ilkTarih, $sonTarih);
    if ($gun < TAHMIN_EN_AZ_GUN || $sonKm <= $ilkKm) {
        return null;
    }
    return ($sonKm - $ilkKm) / $gun;
}

/**
 * Bir bakımın tahmini tarihi. Km kuralı günlük ortalamayla tarihe çevrilir;
 * süre kuralı varsa ikisinden erken olanı alınır. Bakım zaten gelmişse bugün döner.
 * Tahmin yapılamıyorsa null.
 */
function tahmini_bakim_tarihi(array $durum, ?float $gunlukKm, string $bugun): ?string
{
    if ($durum['son_kayit'] === null) {
        return null;
    }
    $adaylar = [];
    if ($durum['kalan_km'] !== null && $gunlukKm !== null && $gunlukKm > 0) {
        $gun = (int) ceil(max(0, $durum['kalan_km']) / $gunlukKm);
        $adaylar[] = (new DateTimeImmutable($bugun))->modify('+' . $gun . ' day')->format('Y-m-d');
    } elseif ($durum['kalan_km'] !== null && $durum['kalan_km'] <= 0) {
        $adaylar[] = $bugun;
    }
    if ($durum['sonraki_tarih'] !== null) {
        $adaylar[] = max($bugun, $durum['sonraki_tarih']);
    }
    return $adaylar === [] ? null : min($adaylar);
}

// -----------------------------------------------------------------------------
// Masraf hesapları (kuruş cinsinden tam sayı)
// -----------------------------------------------------------------------------

/**
 * Son 12 ay (bu ay dahil) için aylık toplamlar.
 *
 * @return list<array{ay: string, etiket: string, kurus: int, adet: int}>
 */
function aylik_masraflar(array $kayitlar, string $bugun, int $aySayisi = 12): array
{
    $baslangic = (new DateTimeImmutable($bugun))->modify('first day of this month')->modify('-' . ($aySayisi - 1) . ' month');
    $aylar = [];
    for ($i = 0; $i < $aySayisi; $i++) {
        $t = $baslangic->modify('+' . $i . ' month');
        $aylar[$t->format('Y-m')] = ['ay' => $t->format('Y-m'), 'etiket' => ay_kisa_adi((int) $t->format('n')) . ' ' . $t->format('y'), 'kurus' => 0, 'adet' => 0];
    }
    foreach ($kayitlar as $k) {
        $anahtar = substr($k['tarih'], 0, 7);
        if (isset($aylar[$anahtar])) {
            $aylar[$anahtar]['kurus'] += (int) round(((float) $k['ucret']) * 100);
            $aylar[$anahtar]['adet']++;
        }
    }
    return array_values($aylar);
}

/**
 * Yıllara göre toplamlar (eski yıldan yeniye, kayıt olmayan ara yıllar 0).
 *
 * @return list<array{yil: int, kurus: int, adet: int}>
 */
function yillik_masraflar(array $kayitlar): array
{
    if ($kayitlar === []) {
        return [];
    }
    $yillar = [];
    foreach ($kayitlar as $k) {
        $y = (int) substr($k['tarih'], 0, 4);
        $yillar[$y] = $yillar[$y] ?? ['yil' => $y, 'kurus' => 0, 'adet' => 0];
        $yillar[$y]['kurus'] += (int) round(((float) $k['ucret']) * 100);
        $yillar[$y]['adet']++;
    }
    for ($y = min(array_keys($yillar)); $y <= max(array_keys($yillar)); $y++) {
        $yillar[$y] = $yillar[$y] ?? ['yil' => $y, 'kurus' => 0, 'adet' => 0];
    }
    ksort($yillar);
    return array_values($yillar);
}

/**
 * Bakım türüne göre toplamlar (büyükten küçüğe, harcaması olmayan türler hariç).
 *
 * @return list<array{tur: string, etiket: string, kurus: int, adet: int, oran: float}>
 */
function kategori_masraflari(array $kayitlar): array
{
    $toplam = toplam_kurus($kayitlar);
    $turler = [];
    foreach ($kayitlar as $k) {
        $t = $k['tur'];
        $turler[$t] = $turler[$t] ?? ['tur' => $t, 'etiket' => tur_etiketi($t), 'kurus' => 0, 'adet' => 0, 'oran' => 0.0];
        $turler[$t]['kurus'] += (int) round(((float) $k['ucret']) * 100);
        $turler[$t]['adet']++;
    }
    foreach ($turler as &$t) {
        $t['oran'] = $toplam > 0 ? $t['kurus'] / $toplam : 0.0;
    }
    unset($t);
    usort($turler, static fn(array $a, array $b): int => [$b['kurus'], $a['etiket']] <=> [$a['kurus'], $b['etiket']]);
    return array_values($turler);
}

/** Belirli bir yılın kayıtları. */
function yil_kayitlari(array $kayitlar, int $yil): array
{
    return array_values(array_filter($kayitlar, static fn(array $k): bool => (int) substr($k['tarih'], 0, 4) === $yil));
}

/** Kilometre başına maliyet (kuruş/km). En az iki farklı km noktası gerekir. */
function km_basina_maliyet(array $kayitlar): ?float
{
    if (count($kayitlar) < 2) {
        return null;
    }
    $kmler = array_column($kayitlar, 'km');
    $fark = max($kmler) - min($kmler);
    return $fark > 0 ? toplam_kurus($kayitlar) / $fark : null;
}

// -----------------------------------------------------------------------------
// Takvim
// -----------------------------------------------------------------------------

/**
 * Bir ayın takvim olayları: yapılan bakımlar ve tahmini bakım günleri.
 *
 * @return array<string, list<array{tip: string, tur: string, etiket: string, kayit?: array, durum?: string}>>  gün (YYYY-AA-GG) => olaylar
 */
function takvim_olaylari(array $kayitlar, array $durumlar, ?float $gunlukKm, string $ay, string $bugun): array
{
    $olaylar = [];
    foreach ($kayitlar as $k) {
        if (substr($k['tarih'], 0, 7) === $ay) {
            $olaylar[$k['tarih']][] = ['tip' => 'yapildi', 'tur' => $k['tur'], 'etiket' => tur_etiketi($k['tur']), 'kayit' => $k];
        }
    }
    foreach ($durumlar as $d) {
        $tarih = tahmini_bakim_tarihi($d, $gunlukKm, $bugun);
        if ($tarih !== null && substr($tarih, 0, 7) === $ay) {
            $olaylar[$tarih][] = ['tip' => 'planlandi', 'tur' => $d['tur'], 'etiket' => $d['etiket'], 'durum' => $d['durum']];
        }
    }
    ksort($olaylar);
    return $olaylar;
}

/**
 * Takvim ızgarası: pazartesiden başlayan haftalar, her hücre YYYY-AA-GG veya
 * önceki/sonraki aya ait günler için null.
 *
 * @return list<list<?string>>
 */
function takvim_izgarasi(string $ay): array
{
    $ilk = DateTimeImmutable::createFromFormat('!Y-m-d', $ay . '-01');
    if ($ilk === false) {
        return [];
    }
    $gunSayisi = (int) $ilk->format('t');
    $bosluk = (int) $ilk->format('N') - 1;
    $hucreler = array_fill(0, $bosluk, null);
    for ($g = 1; $g <= $gunSayisi; $g++) {
        $hucreler[] = $ay . '-' . str_pad((string) $g, 2, '0', STR_PAD_LEFT);
    }
    while (count($hucreler) % 7 !== 0) {
        $hucreler[] = null;
    }
    return array_chunk($hucreler, 7);
}

// -----------------------------------------------------------------------------
// Bildirimler (veriden türetilir; yalnızca "okundu" anahtarları saklanır)
// -----------------------------------------------------------------------------

/**
 * Geciken ve yaklaşan bakımlar için bildirimler. Anahtar; tür, son kaydın
 * kimliği, aralık ve durumdan oluşur. Böylece yeni bakım eklenince veya
 * durum değişince yeni (okunmamış) bir bildirim oluşur.
 *
 * @param string[] $okunanlar
 * @return list<array{anahtar: string, tur: string, durum: string, baslik: string, mesaj: string, okundu: bool}>
 */
function bildirimleri_olustur(array $durumlar, array $okunanlar): array
{
    $liste = [];
    foreach (durumlari_onem_sirala($durumlar) as $d) {
        if (!in_array($d['durum'], ['geciken', 'yaklasan'], true)) {
            continue;
        }
        $anahtar = $d['tur'] . ':' . ($d['son_kayit']['id'] ?? '-') . ':' . $d['aralik_km'] . ':' . ($d['aralik_ay'] ?? '-') . ':' . $d['durum'];
        $liste[] = [
            'anahtar' => $anahtar,
            'tur'     => $d['tur'],
            'durum'   => $d['durum'],
            'baslik'  => $d['etiket'] . ($d['durum'] === 'geciken' ? ' bakımı gecikti' : ' bakımı yaklaşıyor'),
            'mesaj'   => $d['mesaj'],
            'okundu'  => in_array($anahtar, $okunanlar, true),
        ];
    }
    return $liste;
}

/** Okunmamış bildirim sayısı. */
function okunmamis_sayisi(array $bildirimler): int
{
    return count(array_filter($bildirimler, static fn(array $b): bool => !$b['okundu']));
}
