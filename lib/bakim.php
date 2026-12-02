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

/**
 * Aralığı tanımlı her bakım türü için durumu hesaplar.
 *
 * @return list<array{tur: string, etiket: string, aralik_km: int, parcalar: string[], son_kayit: ?array, sonraki_km: ?int, kalan_km: ?int, durum: string, durum_etiketi: string, mesaj: string}>
 */
function bakim_durumlari(array $kayitlar, int $guncelKm, int $esikKm = YAKLASAN_ESIK_KM): array
{
    $sonuc = [];
    foreach (bakim_turleri() as $tur => $bilgi) {
        if ($bilgi['aralik_km'] === null) {
            continue; // "Diğer" gibi aralıksız türler uyarıya girmez
        }
        $son = son_gecerli_kayit($kayitlar, $tur);
        if ($son === null) {
            $sonraki = null;
            $kalan = null;
            $durum = 'kayit_yok';
        } else {
            $sonraki = $son['km'] + $bilgi['aralik_km'];
            $kalan = $sonraki - $guncelKm;
            $durum = durum_hesapla($kalan, $esikKm);
        }
        $sonuc[] = [
            'tur'           => $tur,
            'etiket'        => $bilgi['etiket'],
            'aralik_km'     => $bilgi['aralik_km'],
            'parcalar'      => $bilgi['parcalar'],
            'son_kayit'     => $son,
            'sonraki_km'    => $sonraki,
            'kalan_km'      => $kalan,
            'durum'         => $durum,
            'durum_etiketi' => DURUM_ETIKETLERI[$durum],
            'mesaj'         => durum_mesaji($durum, $kalan),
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
    $oncelik = ['geciken' => 0, 'yaklasan' => 1, 'kayit_yok' => 2, 'guncel' => 3];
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
        return true;
    }));
}

function filtre_aktif_mi(array $filtre): bool
{
    return $filtre['tur'] !== '' || $filtre['baslangic'] !== '' || $filtre['bitis'] !== '';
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
