<?php
/**
 * Rodaj — birim ve işlev testleri (yalnızca komut satırı, ek bağımlılık yok).
 *
 *   php testler/calistir.php
 *
 * Testler geçici bir veri klasöründe çalışır; data/ altındaki kayıtlara dokunmaz.
 * Çıkış kodu: 0 = tümü geçti, 1 = en az bir test başarısız.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$geciciDizin = sys_get_temp_dir() . '/rodaj-test-' . getmypid() . '-' . bin2hex(random_bytes(3));
mkdir($geciciDizin, 0775, true);
define('RODAJ_TEST_VERI_DIZINI', $geciciDizin);

require_once __DIR__ . '/../lib/veri.php';
require_once __DIR__ . '/../lib/dogrulama.php';
require_once __DIR__ . '/../lib/bakim.php';
require_once __DIR__ . '/../lib/arac.php';
require_once __DIR__ . '/../lib/katalog.php';

$sonuclar = ['gecti' => 0, 'kaldi' => 0];

function test(string $ad, callable $fn): void
{
    global $sonuclar;
    try {
        $fn();
        $sonuclar['gecti']++;
        echo "  ✓ $ad\n";
    } catch (Throwable $hata) {
        $sonuclar['kaldi']++;
        echo "  ✗ $ad\n      → " . $hata->getMessage() . "\n";
    }
}

/** @param mixed $beklenen @param mixed $gercek */
function esit($beklenen, $gercek, string $mesaj = ''): void
{
    if ($beklenen !== $gercek) {
        throw new RuntimeException(($mesaj !== '' ? "$mesaj: " : '') . 'beklenen ' . var_export($beklenen, true) . ', gelen ' . var_export($gercek, true));
    }
}

function dogru(bool $kosul, string $mesaj): void
{
    if (!$kosul) {
        throw new RuntimeException($mesaj);
    }
}

function istisna_bekle(string $sinif, callable $fn): Throwable
{
    try {
        $fn();
    } catch (Throwable $h) {
        if ($h instanceof $sinif) {
            return $h;
        }
        throw new RuntimeException("$sinif bekleniyordu, " . get_class($h) . ' geldi: ' . $h->getMessage());
    }
    throw new RuntimeException("$sinif bekleniyordu, istisna oluşmadı");
}

function kayit(string $tur, int $km, string $tarih = '2026-01-01', float $ucret = 100.0, array $ek = []): array
{
    return array_merge([
        'id' => yeni_kimlik(), 'kullanici_id' => 'k1', 'tur' => $tur, 'tarih' => $tarih,
        'km' => $km, 'ucret' => $ucret, 'not' => '', 'olusturma' => $tarih . 'T10:00:00+03:00',
        'guncelleme' => $tarih . 'T10:00:00+03:00',
    ], $ek);
}

function demo_veri_yaz(array $kayitlar = []): void
{
    json_atomik_yaz(veri_yolu('bakim'), ['kayitlar' => $kayitlar]);
    json_atomik_yaz(veri_yolu('kullanicilar'), ['kullanicilar' => [[
        'id' => 'k1', 'eposta' => 'test@rodaj.test', 'ad' => 'Test', 'parola_hash' => password_hash('x', PASSWORD_DEFAULT), 'guncel_km' => 0,
    ]]]);
}

// =============================================================================
echo "\nBakım durumu sınırları (eşik = " . YAKLASAN_ESIK_KM . " km)\n";
// =============================================================================
test('kalan = eşik + 1 → güncel', fn() => esit('guncel', durum_hesapla(YAKLASAN_ESIK_KM + 1)));
test('kalan = eşik (tam eşik) → yaklaşan', fn() => esit('yaklasan', durum_hesapla(YAKLASAN_ESIK_KM)));
test('kalan = 1 → yaklaşan', fn() => esit('yaklasan', durum_hesapla(1)));
test('kalan = 0 (tam bakım km) → geciken', fn() => esit('geciken', durum_hesapla(0)));
test('kalan = -1 → geciken', fn() => esit('geciken', durum_hesapla(-1)));
test('eşik parametreyle değiştirilebilir', fn() => esit('yaklasan', durum_hesapla(900, 1000)));
test('kalan 0 mesajı', fn() => esit('Bakım zamanı geldi.', durum_mesaji('geciken', 0)));
test('gecikme mesajı', fn() => esit('1.250 km gecikti.', durum_mesaji('geciken', -1250)));

test('kayıt olmayan tür "kayıt yok" ve uydurma kalan yok', function () {
    $durumlar = bakim_durumlari([kayit('yag', 1000)], 2000);
    $buji = array_values(array_filter($durumlar, fn($d) => $d['tur'] === 'buji'))[0];
    esit('kayit_yok', $buji['durum']);
    esit(null, $buji['kalan_km']);
    esit(null, $buji['son_kayit']);
});

test('aralıksız "diğer" türü uyarı listesine girmez', function () {
    $turler = array_column(bakim_durumlari([kayit('diger', 100)], 100), 'tur');
    dogru(!in_array('diger', $turler, true), 'diğer listede olmamalı');
});

test('son geçerli kayıt en yüksek km (son eklenen değil)', function () {
    $kayitlar = [kayit('yag', 9000, '2026-01-01'), kayit('yag', 3000, '2026-05-01')];
    esit(9000, son_gecerli_kayit($kayitlar, 'yag')['km']);
});

test('aynı km\'de daha yeni tarih seçilir', function () {
    $kayitlar = [kayit('yag', 5000, '2026-01-01', 1), kayit('yag', 5000, '2026-02-01', 2)];
    esit('2026-02-01', son_gecerli_kayit($kayitlar, 'yag')['tarih']);
});

test('kalan km hesabı: son 6000 + aralık 6000 − güncel 11500 = 500 → yaklaşan', function () {
    $d = array_values(array_filter(bakim_durumlari([kayit('yag', 6000)], 11500), fn($x) => $x['tur'] === 'yag'))[0];
    esit(12000, $d['sonraki_km']);
    esit(500, $d['kalan_km']);
    esit('yaklasan', $d['durum']);
});

test('tam bakım kilometresi (kalan 0) geciken sayılır', function () {
    $d = array_values(array_filter(bakim_durumlari([kayit('yag', 6000)], 12000), fn($x) => $x['tur'] === 'yag'))[0];
    esit(0, $d['kalan_km']);
    esit('geciken', $d['durum']);
});

// =============================================================================
echo "\nFiltre ve toplam\n";
// =============================================================================
$ornek = [
    kayit('yag', 1000, '2025-01-10', 0.1),
    kayit('yag', 2000, '2025-03-01', 0.2),
    kayit('zincir', 2100, '2025-03-01', 250.5),
    kayit('lastik', 3000, '2025-12-31', 11800),
];
test('tür filtresi', fn() => esit(2, count(kayitlari_filtrele($ornek, ['tur' => 'yag', 'baslangic' => '', 'bitis' => '']))));
test('tarih aralığı uçlar dahil', fn() => esit(2, count(kayitlari_filtrele($ornek, ['tur' => '', 'baslangic' => '2025-03-01', 'bitis' => '2025-03-01']))));
test('tür + tarih birlikte', fn() => esit(1, count(kayitlari_filtrele($ornek, ['tur' => 'yag', 'baslangic' => '2025-02-01', 'bitis' => '2025-12-31']))));
test('toplam kuruşla: 0,1 + 0,2 = 0,30 (kayan nokta hatası yok)', fn() => esit(30, toplam_kurus(array_slice($ornek, 0, 2))));
test('tüm kayıt toplamı', fn() => esit(1205080, toplam_kurus($ornek)));
test('para biçimi', fn() => esit('12.050,80 ₺', para_bicimle(1205080)));
test('başlangıç > bitiş ise tarih aralığı yok sayılır', function () {
    [$f, $u] = filtreyi_dogrula(['baslangic' => '2025-05-01', 'bitis' => '2025-01-01']);
    esit('', $f['baslangic']);
    dogru(count($u) === 1, 'uyarı bekleniyordu');
});
test('geçersiz filtre türü yok sayılır', function () {
    [$f, $u] = filtreyi_dogrula(['tur' => '<script>']);
    esit('', $f['tur']);
    esit(1, count($u));
});
test('dizi olarak gönderilen filtre yok sayılır', fn() => esit('', filtreyi_dogrula(['tur' => ['yag']])[0]['tur']));

// =============================================================================
echo "\nSunucu doğrulaması\n";
// =============================================================================
$gecerli = ['tur' => 'yag', 'tarih' => '2025-06-01', 'km' => '12500', 'ucret' => '1250,50', 'not' => 'Not'];
test('geçerli form kabul edilir, virgüllü ücret çevrilir', function () use ($gecerli) {
    [$t, $h] = bakim_formunu_dogrula($gecerli);
    esit([], $h);
    esit(1250.5, $t['ucret']);
    esit(12500, $t['km']);
});
$durumlar = [
    'boş tür'            => ['tur', '', 'tur'],
    'bilinmeyen tür'     => ['tur', 'nitro', 'tur'],
    'boş tarih'          => ['tarih', '', 'tarih'],
    'geçersiz tarih 30 Şubat' => ['tarih', '2026-02-30', 'tarih'],
    'yanlış tarih biçimi'=> ['tarih', '01.06.2025', 'tarih'],
    'gelecek tarih'      => ['tarih', (new DateTimeImmutable('+2 days'))->format('Y-m-d'), 'tarih'],
    'boş km'             => ['km', '', 'km'],
    'negatif km'         => ['km', '-5', 'km'],
    'ondalıklı km'       => ['km', '12.5', 'km'],
    'harfli km'          => ['km', '12a', 'km'],
    'çok büyük km'       => ['km', '9999999', 'km'],
    'boş ücret'          => ['ucret', '', 'ucret'],
    'negatif ücret'      => ['ucret', '-100', 'ucret'],
    'harfli ücret'       => ['ucret', 'yüz', 'ucret'],
    'üç ondalık ücret'   => ['ucret', '10,555', 'ucret'],
    'çok uzun not'       => ['not', str_repeat('ş', NOT_UZUNLUK_SINIR + 1), 'not'],
];
foreach ($durumlar as $ad => [$alan, $deger, $beklenenHata]) {
    test("reddedilir: $ad", function () use ($gecerli, $alan, $deger, $beklenenHata) {
        $girdi = $gecerli;
        $girdi[$alan] = $deger;
        [$t, $h] = bakim_formunu_dogrula($girdi);
        esit(null, $t);
        dogru(isset($h[$beklenenHata]), "'$beklenenHata' alanında hata bekleniyordu");
    });
}
test('reddedilir: dizi olarak gönderilen alan (yanlış veri tipi)', function () use ($gecerli) {
    $girdi = $gecerli;
    $girdi['km'] = ['12500'];
    [$t, $h] = bakim_formunu_dogrula($girdi);
    esit(null, $t);
    dogru(strpos($h['km'], 'veri tipi') !== false, 'veri tipi mesajı bekleniyordu');
});
test('negatif mesajı Türkçe ve anlaşılır', function () use ($gecerli) {
    [, $h] = bakim_formunu_dogrula(array_merge($gecerli, ['ucret' => '-1']));
    esit('Ücret negatif olamaz.', $h['ucret']);
});
test('HTML içeren not olduğu gibi saklanır (çıktıda escape edilir)', function () use ($gecerli) {
    [$t] = bakim_formunu_dogrula(array_merge($gecerli, ['not' => '<script>alert(1)</script>']));
    esit('<script>alert(1)</script>', $t['not']);
});
test('nottaki kontrol karakterleri temizlenir', function () use ($gecerli) {
    [$t] = bakim_formunu_dogrula(array_merge($gecerli, ['not' => "a\x00b\x07c\nd"]));
    esit("abc\nd", $t['not']);
});
test('id biçim denetimi', function () {
    dogru(kimlik_gecerli_mi(yeni_kimlik()), 'yeni id geçerli olmalı');
    dogru(!kimlik_gecerli_mi('../data/bakim'), 'yol geçersiz olmalı');
    dogru(!kimlik_gecerli_mi('ABCDEF0123456789'), 'büyük harf geçersiz olmalı');
});

// =============================================================================
echo "\nJSON veri katmanı\n";
// =============================================================================
test('yazma ve okuma (kalıcılık)', function () {
    demo_veri_yaz([kayit('yag', 1000)]);
    $v = veri_oku('bakim');
    esit(1, count($v['kayitlar']));
    esit(1000, $v['kayitlar'][0]['km']);
});

test('1000 yeni id benzersiz', function () {
    $idler = [];
    for ($i = 0; $i < 1000; $i++) {
        $idler[] = yeni_kimlik();
    }
    esit(1000, count(array_unique($idler)));
});

test('veri_guncelle ekler ve id korunur', function () {
    demo_veri_yaz([kayit('yag', 1000, '2026-01-01', 1, ['id' => 'aaaaaaaaaaaaaaaa'])]);
    veri_guncelle(['bakim'], function (array $v): array {
        $v['bakim']['kayitlar'][] = kayit('zincir', 1100);
        return ['bakim' => $v['bakim']];
    });
    $v = veri_oku('bakim');
    esit(2, count($v['kayitlar']));
    esit('aaaaaaaaaaaaaaaa', $v['kayitlar'][0]['id']);
});

test('bozuk JSON: hata verilir ve dosya EZİLMEZ', function () {
    $bozuk = '{"kayitlar": [ {"id": "x", ';
    file_put_contents(veri_yolu('bakim'), $bozuk);
    istisna_bekle(VeriHatasi::class, fn() => veri_oku('bakim'));
    istisna_bekle(VeriHatasi::class, fn() => veri_guncelle(['bakim'], fn($v) => ['bakim' => ['kayitlar' => []]]));
    esit($bozuk, file_get_contents(veri_yolu('bakim')), 'bozuk dosya değişmemeli');
});

test('beklenmeyen yapı (kök anahtar yok) bozuk sayılır ve ezilmez', function () {
    file_put_contents(veri_yolu('bakim'), '{"baska": 1}');
    istisna_bekle(VeriHatasi::class, fn() => veri_guncelle(['bakim'], fn($v) => ['bakim' => ['kayitlar' => []]]));
    esit('{"baska": 1}', file_get_contents(veri_yolu('bakim')));
});

test('alan tipi yanlış kayıt (km metin) bozuk sayılır', function () {
    file_put_contents(veri_yolu('bakim'), json_encode(['kayitlar' => [array_merge(kayit('yag', 1), ['km' => '100'])]]));
    istisna_bekle(VeriHatasi::class, fn() => veri_oku('bakim'));
});

test('dosya yoksa boş liste OLUŞTURULMAZ, hata verilir', function () {
    unlink(veri_yolu('bakim'));
    istisna_bekle(VeriHatasi::class, fn() => veri_oku('bakim'));
    dogru(!is_file(veri_yolu('bakim')), 'dosya kendiliğinden oluşmamalı');
});

test('geri çağırma istisna fırlatırsa hiçbir şey yazılmaz', function () {
    demo_veri_yaz([kayit('yag', 1000)]);
    $once = file_get_contents(veri_yolu('bakim'));
    istisna_bekle(DomainException::class, function () {
        veri_guncelle(['bakim'], function (array $v): array {
            throw new DomainException('iptal');
        });
    });
    esit($once, file_get_contents(veri_yolu('bakim')));
});

test('geçersiz yapı yazılmaya çalışılırsa reddedilir', function () {
    demo_veri_yaz([kayit('yag', 1000)]);
    $once = file_get_contents(veri_yolu('bakim'));
    istisna_bekle(VeriHatasi::class, fn() => veri_guncelle(['bakim'], fn($v) => ['bakim' => ['kayitlar' => [['id' => 1]]]]));
    esit($once, file_get_contents(veri_yolu('bakim')));
});

test('yazma sonrası dizinde geçici dosya kalmaz', function () {
    demo_veri_yaz([kayit('yag', 1000)]);
    $artik = glob(veri_dizini() . '/.rodaj-*') ?: [];
    esit([], $artik);
});

test('yazılamayan dizinde hata verilir, eski veri korunur', function () {
    if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
        return; // root için izin testi anlamsız
    }
    demo_veri_yaz([kayit('yag', 1000)]);
    $once = file_get_contents(veri_yolu('bakim'));
    chmod(veri_dizini(), 0555);
    try {
        istisna_bekle(VeriHatasi::class, fn() => veri_guncelle(['bakim'], fn($v) => ['bakim' => ['kayitlar' => []]]));
    } finally {
        chmod(veri_dizini(), 0775);
    }
    esit($once, file_get_contents(veri_yolu('bakim')));
});

test('eşzamanlı yazma: 6 süreç × 15 ekleme = 90 kayıt, kayıp yok', function () {
    demo_veri_yaz([]);
    $surecler = [];
    $yardimci = __DIR__ . '/yardimci/eszamanli-ekle.php';
    for ($i = 0; $i < 6; $i++) {
        $komut = [PHP_BINARY, $yardimci, veri_dizini(), '15'];
        $p = proc_open($komut, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $borular);
        dogru(is_resource($p), 'süreç başlatılamadı');
        $surecler[] = [$p, $borular];
    }
    foreach ($surecler as [$p, $borular]) {
        $cikti = stream_get_contents($borular[1]) . stream_get_contents($borular[2]);
        $kod = proc_close($p);
        dogru($kod === 0, 'yardımcı süreç hata verdi: ' . trim($cikti));
    }
    $v = veri_oku('bakim');
    esit(90, count($v['kayitlar']));
    esit(90, count(array_unique(array_column($v['kayitlar'], 'id'))));
});

// =============================================================================
echo "\nSüre kuralı ve kullanıcı aralıkları (süre eşiği = " . YAKLASAN_ESIK_GUN . " gün)\n";
// =============================================================================
test('süre: kalan = eşik + 1 gün → güncel', fn() => esit('guncel', sure_durumu_hesapla(YAKLASAN_ESIK_GUN + 1)));
test('süre: kalan = eşik → yaklaşan; 1 gün → yaklaşan', function () {
    esit('yaklasan', sure_durumu_hesapla(YAKLASAN_ESIK_GUN));
    esit('yaklasan', sure_durumu_hesapla(1));
});
test('süre: kalan 0 ve −1 → geciken', function () {
    esit('geciken', sure_durumu_hesapla(0));
    esit('geciken', sure_durumu_hesapla(-1));
});
test('ay ekleme ay sonunu ve artık yılı doğru taşır', function () {
    esit('2026-02-28', tarihe_ay_ekle('2026-01-31', 1));
    esit('2024-02-29', tarihe_ay_ekle('2024-01-31', 1));
    esit('2026-05-10', tarihe_ay_ekle('2025-05-10', 12));
});

function tur_durumu(array $durumlar, string $tur): array
{
    return array_values(array_filter($durumlar, fn($d) => $d['tur'] === $tur))[0];
}

test('km uygun ama süre dolmuşsa geciken; nedeni "sure"', function () {
    $ar = ['yag' => ['km' => 6000, 'ay' => 12]];
    $d = tur_durumu(bakim_durumlari([kayit('yag', 1000, '2025-01-10')], 2000, YAKLASAN_ESIK_KM, $ar, '2026-02-01'), 'yag');
    esit('geciken', $d['durum']);
    esit('sure', $d['neden']);
    esit('2026-01-10', $d['sonraki_tarih']);
    esit(-22, $d['kalan_gun']);
    esit(5000, $d['kalan_km'], 'km bilgisi de korunur');
});
test('km kuralı daha acilse nedeni "km"', function () {
    $ar = ['yag' => ['km' => 6000, 'ay' => 12]];
    $d = tur_durumu(bakim_durumlari([kayit('yag', 1000, '2026-01-10')], 7100, YAKLASAN_ESIK_KM, $ar, '2026-02-01'), 'yag');
    esit('geciken', $d['durum']);
    esit('km', $d['neden']);
});
test('süre aralığı yoksa kalan gün hesaplanmaz', function () {
    $ar = ['zincir' => ['km' => 1000, 'ay' => null]];
    $d = tur_durumu(bakim_durumlari([kayit('zincir', 1000, '2020-01-01')], 1100, YAKLASAN_ESIK_KM, $ar, '2026-02-01'), 'zincir');
    esit(null, $d['kalan_gun']);
    esit('guncel', $d['durum']);
});
test('aralık verilmezse eski davranış: yalnızca km, süre kuralı yok', function () {
    $d = tur_durumu(bakim_durumlari([kayit('yag', 1000, '2015-01-01')], 2000), 'yag');
    esit('guncel', $d['durum']);
    esit(null, $d['aralik_ay']);
});
test('kullanıcı km aralığı durumu değiştirir', function () {
    $ar = ['yag' => ['km' => 3000, 'ay' => null]];
    $d = tur_durumu(bakim_durumlari([kayit('yag', 1000)], 3600, YAKLASAN_ESIK_KM, $ar, '2026-02-01'), 'yag');
    esit(4000, $d['sonraki_km']);
    esit('yaklasan', $d['durum']);
});
test('kayıtlı aralık yoksa varsayılanlar kullanılır', function () {
    $a = kullanici_araliklari(['id' => 'k1']);
    esit(6000, $a['yag']['km']);
    esit(12, $a['yag']['ay']);
    esit(false, $a['yag']['ozel']);
    esit(null, $a['diger']['km']);
});
test('kayıtlı aralık uygulanır, bozuk tip yok sayılır', function () {
    $a = kullanici_araliklari(['araliklar' => ['yag' => ['km' => 5000, 'ay' => null], 'zincir' => ['km' => 'çok', 'ay' => 'x']]]);
    esit(5000, $a['yag']['km']);
    esit(null, $a['yag']['ay']);
    esit(true, $a['yag']['ozel']);
    esit(1000, $a['zincir']['km']);
});

function aralik_girdisi(array $degisiklik = []): array
{
    $g = [];
    foreach (varsayilan_araliklar() as $tur => $a) {
        $g['km_' . $tur] = (string) $a['km'];
        $g['ay_' . $tur] = $a['ay'] === null ? '' : (string) $a['ay'];
    }
    return array_merge($g, $degisiklik);
}
test('aralık formu: geçerli değerler, boş süre null olur', function () {
    [$t, $h] = aralik_formunu_dogrula(aralik_girdisi(['km_yag' => '5000', 'ay_yag' => '']));
    esit([], $h);
    esit(['km' => 5000, 'ay' => null], $t['yag']);
    dogru(!isset($t['diger']), 'aralıksız tür forma girmez');
});
test('aralık formu: negatif, boş, sınır dışı ve dizi değerler reddedilir', function () {
    [$t, $h] = aralik_formunu_dogrula(aralik_girdisi(['km_yag' => '-500', 'km_zincir' => '', 'km_buji' => '50', 'ay_lastik' => '0', 'ay_buji' => '121', 'ay_yag' => ['1']]));
    esit(null, $t);
    dogru(strpos($h['km_yag'], 'negatif') !== false, 'negatif mesajı');
    dogru(strpos($h['km_zincir'], 'boş') !== false, 'boş mesajı');
    foreach (['km_buji', 'ay_lastik', 'ay_buji', 'ay_yag'] as $alan) {
        dogru(isset($h[$alan]), "$alan reddedilmeliydi");
    }
});

// =============================================================================
echo "\nAraç bilgileri ve km geçmişi\n";
// =============================================================================
test('araç formu: geçerli değerler, plaka büyük harfe çevrilir', function () {
    [$t, $h] = arac_formunu_dogrula(['marka' => 'Honda', 'model' => 'CB650R', 'yil' => '2024', 'plaka' => '35  rdj 281', 'renk' => 'Gri', 'motor_cc' => '649']);
    esit([], $h);
    esit('35 RDJ 281', $t['plaka']);
    esit(2024, $t['yil']);
    esit(649, $t['motor_cc']);
    esit(null, $t['katalog_id']);
});
test('araç formu: boş alanlar kabul edilir', function () {
    [$t, $h] = arac_formunu_dogrula(['marka' => '', 'model' => '', 'yil' => '', 'plaka' => '', 'renk' => '', 'motor_cc' => '']);
    esit([], $h);
    esit(null, $t['yil']);
});
test('araç formu: sınır dışı yıl, harfli hacim, HTML ve uzun metin reddedilir', function () {
    [$t, $h] = arac_formunu_dogrula(['marka' => '<b>x</b>', 'model' => str_repeat('a', 61), 'yil' => '1900', 'plaka' => '35-ABC', 'renk' => '', 'motor_cc' => '9a']);
    esit(null, $t);
    foreach (['marka', 'model', 'yil', 'plaka', 'motor_cc'] as $alan) {
        dogru(isset($h[$alan]), "$alan reddedilmeliydi");
    }
});
test('km geçmişi: aynı gün tek kayıt, sıralı ve sınırlı', function () {
    $g = km_gecmisine_ekle([], '2026-01-02', 100);
    $g = km_gecmisine_ekle($g, '2026-01-01', 50);
    $g = km_gecmisine_ekle($g, '2026-01-02', 120);
    esit([['tarih' => '2026-01-01', 'km' => 50], ['tarih' => '2026-01-02', 'km' => 120]], $g);
    $uzun = [];
    for ($i = 0; $i < KM_GECMISI_SINIR + 10; $i++) {
        $uzun = km_gecmisine_ekle($uzun, date('Y-m-d', strtotime("2020-01-01 +$i day")), $i);
    }
    esit(KM_GECMISI_SINIR, count($uzun));
    esit(KM_GECMISI_SINIR + 9, $uzun[KM_GECMISI_SINIR - 1]['km']);
});
test('günlük km: ilk ve son noktadan hesaplanır', function () {
    $v = gunluk_km([kayit('yag', 1000, '2026-01-01')], [['tarih' => '2026-03-02', 'km' => 1600]]);
    esit(10.0, $v);
});
test('günlük km: 30 günden kısa veri veya artış yoksa tahmin yok', function () {
    esit(null, gunluk_km([kayit('yag', 1000, '2026-01-01')], [['tarih' => '2026-01-20', 'km' => 1500]]));
    esit(null, gunluk_km([kayit('yag', 1000, '2026-01-01'), kayit('zincir', 1000, '2026-06-01')], []));
    esit(null, gunluk_km([], []));
});
test('tahmini tarih: km kuralı günlük ortalamayla, erken olan süre kuralı kazanır', function () {
    $d = ['son_kayit' => ['id' => 'x'], 'kalan_km' => 300, 'sonraki_tarih' => null];
    esit('2026-01-31', tahmini_bakim_tarihi($d, 10.0, '2026-01-01'));
    $d['sonraki_tarih'] = '2026-01-15';
    esit('2026-01-15', tahmini_bakim_tarihi($d, 10.0, '2026-01-01'));
    $d = ['son_kayit' => ['id' => 'x'], 'kalan_km' => -50, 'sonraki_tarih' => null];
    esit('2026-01-01', tahmini_bakim_tarihi($d, null, '2026-01-01'), 'gecikmiş bakım bugün');
    $d = ['son_kayit' => ['id' => 'x'], 'kalan_km' => 300, 'sonraki_tarih' => null];
    esit(null, tahmini_bakim_tarihi($d, null, '2026-01-01'), 'veri yoksa tarih uydurulmaz');
});

// =============================================================================
echo "\nMasraf, takvim, bildirim ve arama\n";
// =============================================================================
$masrafOrnek = [
    kayit('yag', 1000, '2025-12-05', 100.10), kayit('zincir', 1100, '2026-11-20', 50.25),
    kayit('zincir', 1200, '2026-11-28', 49.75), kayit('lastik', 1300, '2024-05-01', 900.00),
    kayit('yag', 1400, '2026-12-01', 0.0),
];
test('aylık masraf: son 12 ay, doğru aya ve kuruşa toplanır', function () use ($masrafOrnek) {
    $a = aylik_masraflar($masrafOrnek, '2026-12-10');
    esit(12, count($a));
    esit('2026-01', $a[0]['ay']);
    esit('2026-12', $a[11]['ay']);
    esit(10000, $a[10]['kurus'], 'Kasım 2026 = 50,25 + 49,75');
    esit(2, $a[10]['adet']);
    esit(0, array_sum(array_column(array_filter($a, fn($x) => $x['ay'] === '2025-12'), 'kurus')), '12 ay dışı dahil edilmez');
});
test('yıllık masraf: ara yıllar 0 ile doldurulur', function () {
    $y = yillik_masraflar([kayit('yag', 1, '2022-03-01', 10), kayit('yag', 2, '2024-03-01', 20)]);
    esit([2022, 2023, 2024], array_column($y, 'yil'));
    esit([1000, 0, 2000], array_column($y, 'kurus'));
});
test('kategori masrafı: büyükten küçüğe, oranların toplamı 1', function () use ($masrafOrnek) {
    $k = kategori_masraflari($masrafOrnek);
    esit('lastik', $k[0]['tur']);
    esit(1.0, round(array_sum(array_column($k, 'oran')), 6));
    esit(110010, toplam_kurus($masrafOrnek));
});
test('km başına maliyet', function () {
    esit(10.0, km_basina_maliyet([kayit('yag', 1000, '2026-01-01', 50), kayit('yag', 2000, '2026-02-01', 50)]));
    esit(null, km_basina_maliyet([kayit('yag', 1000)]));
});
test('takvim ızgarası pazartesiden başlar (Aralık 2026 salı başlar)', function () {
    $iz = takvim_izgarasi('2026-12');
    esit(null, $iz[0][0]);
    esit('2026-12-01', $iz[0][1]);
    esit(5, count($iz));
    esit(7, count($iz[4]));
});
test('takvim olayları: yapılan bakım ve tahmini bakım günü', function () {
    $kayitlar = [kayit('zincir', 1000, '2026-12-03')];
    $durumlar = bakim_durumlari($kayitlar, 1500, YAKLASAN_ESIK_KM, ['zincir' => ['km' => 1000, 'ay' => null]], '2026-12-10');
    $o = takvim_olaylari($kayitlar, $durumlar, 50.0, '2026-12', '2026-12-10');
    esit('yapildi', $o['2026-12-03'][0]['tip']);
    esit('planlandi', $o['2026-12-20'][0]['tip'], '500 km / 50 km günde = 10 gün');
});
test('bildirimler: yalnızca geciken ve yaklaşan; okundu işareti; yeni kayıtta yeni anahtar', function () {
    $ar = ['yag' => ['km' => 6000, 'ay' => null], 'zincir' => ['km' => 1000, 'ay' => null], 'buji' => ['km' => 12000, 'ay' => null]];
    $k1 = kayit('yag', 1000);
    $d = bakim_durumlari([$k1, kayit('zincir', 6700)], 7200, YAKLASAN_ESIK_KM, $ar, '2026-02-01');
    $b = bildirimleri_olustur($d, []);
    esit(['yag', 'zincir'], array_column($b, 'tur'));
    esit(2, okunmamis_sayisi($b));
    $b2 = bildirimleri_olustur($d, [$b[0]['anahtar']]);
    esit(1, okunmamis_sayisi($b2));
    $k2 = kayit('yag', 1100);
    $d3 = bakim_durumlari([$k2, kayit('zincir', 6700)], 7200, YAKLASAN_ESIK_KM, $ar, '2026-02-01');
    dogru(bildirimleri_olustur($d3, [$b[0]['anahtar']])[0]['anahtar'] !== $b[0]['anahtar'], 'yeni kayıt yeni bildirim olmalı');
});
test('arama: Türkçe büyük/küçük harf duyarsız, kelimeler birlikte aranır', function () {
    $k = [kayit('lastik', 1, '2026-01-01', 1, ['not' => 'İzmir dönüşü ön LASTİK']), kayit('yag', 2, '2026-01-01', 1, ['not' => 'izmir'])];
    $f = ['tur' => '', 'baslangic' => '', 'bitis' => ''];
    esit(2, count(kayitlari_filtrele($k, $f + ['q' => 'İZMİR'])));
    esit(1, count(kayitlari_filtrele($k, $f + ['q' => 'izmir ön'])));
    esit(1, count(kayitlari_filtrele($k, $f + ['q' => 'motor yağı'])), 'tür adında da aranır');
    dogru(filtre_aktif_mi($f + ['q' => 'x']), 'arama filtreyi aktif yapar');
});
test('filtre doğrulama: arama kısaltılır, geçersiz sıralama yok sayılır', function () {
    [$f, $u] = filtreyi_dogrula(['q' => '  ' . str_repeat('a', 150) . ' ', 'sirala' => 'rastgele']);
    esit(ARAMA_UZUNLUK_SINIR, mb_strlen($f['q']));
    esit('yeni', $f['sirala']);
    esit(1, count($u));
});
test('sıralama: ücret ve en eski önce', function () {
    $k = [kayit('yag', 1, '2026-01-01', 10), kayit('yag', 2, '2026-02-01', 30), kayit('yag', 3, '2026-03-01', 20)];
    esit([30.0, 20.0, 10.0], array_column(kayitlari_sirala_secime_gore($k, 'ucret'), 'ucret'));
    esit('2026-01-01', kayitlari_sirala_secime_gore($k, 'eski')[0]['tarih']);
});

// =============================================================================
echo "\nAraç fotoğrafı (yükleme güvenliği)\n";
// =============================================================================
function test_gorsel(string $tur, int $g, int $y): string
{
    $im = imagecreatetruecolor($g, $y);
    imagefilledrectangle($im, 0, 0, (int) ($g / 2), $y, imagecolorallocate($im, 255, 85, 0));
    $yol = tempnam(sys_get_temp_dir(), 'rodaj-gorsel-');
    $tur === 'png' ? imagepng($im, $yol) : imagejpeg($im, $yol, 90);
    return $yol;
}
function yukleme(string $yol, int $hata = UPLOAD_ERR_OK, ?int $boyut = null): array
{
    return ['name' => 'x.jpg', 'type' => 'image/jpeg', 'tmp_name' => $yol, 'error' => $hata, 'size' => $boyut ?? (int) filesize($yol)];
}
/** JPEG dosyasına GPS ve yön (Orientation = 6) içeren bir EXIF bloğu ekler. */
function exif_ekle(string $yol): void
{
    $tiff = "II*\x00" . pack('V', 8) . pack('v', 2)
        . pack('vvVvv', 0x0112, 3, 1, 6, 0)          // Orientation = 6 (90° döndür)
        . pack('vvVV', 0x8825, 4, 1, 38)               // GPS IFD işaretçisi
        . pack('V', 0)
        . pack('v', 1) . pack('vvVV', 0x0001, 2, 2, 0x4E) . pack('V', 0); // GPSLatitudeRef = "N"
    $app1 = "Exif\x00\x00" . $tiff . 'GPS-GIZLI-KONUM';
    $icerik = (string) file_get_contents($yol);
    file_put_contents($yol, "\xFF\xD8\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($icerik, 2));
}

$fotoId = 'a1b2c3d4e5f6a7b8';
test('JPEG: kaydedilir, uzun kenar ' . FOTO_UZUN_KENAR . ' px, EXIF/GPS silinir, yön uygulanır', function () use ($fotoId) {
    $yol = test_gorsel('jpeg', 2400, 1200);
    exif_ekle($yol);
    dogru(strpos((string) file_get_contents($yol), 'GPS-GIZLI-KONUM') !== false, 'test dosyası EXIF içermeli');
    $ad = foto_kaydet(yukleme($yol), $fotoId, false);
    $kayitli = (string) foto_yolu($ad);
    dogru(foto_adi_gecerli_mi($ad) && strpos($ad, $fotoId . '-') === 0, 'dosya adı sunucuda üretilmeli');
    [$g, $y] = getimagesize($kayitli);
    esit([800, 1600], [$g, $y], 'Orientation 6 → dikey');
    $icerik = (string) file_get_contents($kayitli);
    dogru(strpos($icerik, 'Exif') === false && strpos($icerik, 'GPS-GIZLI-KONUM') === false, 'EXIF kaydedilmemeli');
    unlink($yol);
});
test('PNG kabul edilir ve JPEG olarak kaydedilir', function () use ($fotoId) {
    $yol = test_gorsel('png', 400, 300);
    $ad = foto_kaydet(yukleme($yol), $fotoId, false);
    esit(IMAGETYPE_JPEG, getimagesize((string) foto_yolu($ad))[2]);
    unlink($yol);
});
test('uzantısı .jpg olan metin dosyası reddedilir', function () use ($fotoId) {
    $yol = tempnam(sys_get_temp_dir(), 'rodaj-sahte-');
    file_put_contents($yol, "<?php echo 'saldırı'; ?>");
    $h = istisna_bekle(FotoHatasi::class, fn() => foto_kaydet(yukleme($yol), $fotoId, false));
    dogru(strpos($h->getMessage(), 'JPEG, PNG') !== false, $h->getMessage());
    unlink($yol);
});
test('JPEG başlıklı ama bozuk/çok parçalı dosya ve GIF reddedilir', function () use ($fotoId) {
    $yol = tempnam(sys_get_temp_dir(), 'rodaj-gif-');
    $im = imagecreatetruecolor(300, 300);
    imagegif($im, $yol);
    istisna_bekle(FotoHatasi::class, fn() => foto_kaydet(yukleme($yol), $fotoId, false));
    file_put_contents($yol, "\xFF\xD8\xFF\xE0" . str_repeat('A', 500));
    istisna_bekle(FotoHatasi::class, fn() => foto_kaydet(yukleme($yol), $fotoId, false));
    unlink($yol);
});
test('boyut sınırı, çok küçük görüntü ve yükleme hata kodu', function () use ($fotoId) {
    $yol = test_gorsel('jpeg', 400, 300);
    $h = istisna_bekle(FotoHatasi::class, fn() => foto_kaydet(yukleme($yol, UPLOAD_ERR_OK, FOTO_UST_BAYT + 1), $fotoId, false));
    dogru(strpos($h->getMessage(), 'MB') !== false, $h->getMessage());
    $h = istisna_bekle(FotoHatasi::class, fn() => foto_kaydet(yukleme($yol, UPLOAD_ERR_INI_SIZE), $fotoId, false));
    dogru(strpos($h->getMessage(), 'büyük') !== false, $h->getMessage());
    unlink($yol);
    $kucuk = test_gorsel('jpeg', 100, 100);
    istisna_bekle(FotoHatasi::class, fn() => foto_kaydet(yukleme($kucuk), $fotoId, false));
    unlink($kucuk);
    istisna_bekle(FotoHatasi::class, fn() => foto_kaydet(['error' => [0]], $fotoId, false));
});
test('fotoğraf adı yol içeremez', function () {
    esit(null, foto_yolu('../kullanicilar.json'));
    esit(null, foto_yolu('a1b2c3d4e5f6a7b8-a1b2c3d4e5f6a7b8.php'));
    dogru(foto_yolu('a1b2c3d4e5f6a7b8-a1b2c3d4e5f6a7b8.jpg') !== null, 'geçerli ad');
});
test('kullanıcı kaydında yanlış tipte araç alanı veri hatası sayılır', function () {
    istisna_bekle(VeriHatasi::class, fn() => veri_yapisini_dogrula('kullanicilar', ['kullanicilar' => [['id' => 'a', 'eposta' => 'b', 'parola_hash' => 'c', 'ad' => 'd', 'arac' => 'metin']]]));
    veri_yapisini_dogrula('kullanicilar', ['kullanicilar' => [['id' => 'a', 'eposta' => 'b', 'parola_hash' => 'c', 'ad' => 'd']]]);
});

// =============================================================================
echo "\nMotosiklet kataloğu\n";
// =============================================================================
$katalogKok = dirname(__DIR__);
$katalogLisanslari = '/^(CC0( 1\.0)?|Public domain|CC BY \d\.\d|CC BY-SA \d\.\d)$/';
test('katalog okunur; istenen 25 markanın hepsi listede', function () {
    $k = katalog();
    $adlar = array_column($k['markalar'], 'ad');
    foreach (['KTM', 'Yamaha', 'Honda', 'BMW', 'Ducati', 'Kawasaki', 'Suzuki', 'Triumph', 'Aprilia', 'Husqvarna', 'CFMoto', 'Benelli', 'Royal Enfield',
        'Harley-Davidson', 'Indian', 'Bajaj', 'TVS', 'Moto Guzzi', 'MV Agusta', 'GasGas', 'Kymco', 'SYM', 'Vespa', 'RKS', 'Mondial'] as $marka) {
        dogru(in_array($marka, $adlar, true), "$marka eksik");
    }
    dogru(count($k['modeller']) >= 50, 'katalogda en az 50 model olmalı: ' . count($k['modeller']));
});
test('her model kaydı: geçerli ve benzersiz kimlik, bilinen marka, makul yıl/hacim/kategori', function () {
    $markalar = array_column(katalog()['markalar'], 'ad');
    $ham = json_decode((string) file_get_contents(KATALOG_DOSYASI), true);
    $commonsKimlikleri = array_column($ham['modeller'], 'id');
    esit(count($commonsKimlikleri), count(array_unique($commonsKimlikleri)), 'yinelenen kimlik var');
    foreach ($commonsKimlikleri as $cid) {
        dogru(isset(katalog()['modeller'][$cid]), "$cid üretici kataloğuyla birleşince kayboldu");
    }
    foreach (katalog()['modeller'] as $id => $m) {
        dogru(katalog_kimligi_gecerli_mi($id), "kimlik: $id");
        dogru(in_array($m['marka'], $markalar, true), "$id marka listede yok");
        dogru(trim($m['model']) !== '', "$id model boş");
        foreach (['yil_baslangic', 'yil_bitis'] as $alan) {
            dogru($m[$alan] === null || (is_int($m[$alan]) && $m[$alan] >= 1950 && $m[$alan] <= (int) date('Y') + 1), "$id $alan");
        }
        dogru($m['yil_bitis'] === null || $m['yil_baslangic'] === null || $m['yil_baslangic'] <= $m['yil_bitis'], "$id yıl sırası");
        dogru($m['motor_cc'] === null || (is_int($m['motor_cc']) && $m['motor_cc'] >= 49 && $m['motor_cc'] <= 2500), "$id motor_cc");
        dogru($m['kategori'] === null || isset(KATALOG_KATEGORILERI[$m['kategori']]), "$id kategori");
        dogru($m['bilgi_kaynagi'] === null || str_starts_with($m['bilgi_kaynagi'], 'https://'), "$id bilgi kaynağı");
        dogru(($m['motor_cc'] === null && $m['yil_baslangic'] === null) || $m['bilgi_kaynagi'] !== null, "$id teknik bilgi var ama kaynak yok");
    }
});
test('katalog görselleri: dosya var, gerçek WebP, 1600×1000 ve 800×500, doğru klasörde', function () use ($katalogKok) {
    $sayi = 0;
    foreach (katalog()['modeller'] as $id => $m) {
        if ($m['gorsel'] === null) {
            esit(null, $m['gorsel_kaynak'], "$id görseli yok ama kaynağı var");
            continue;
        }
        $sayi++;
        dogru(katalog_gorseli_var_mi($m), "$id görsel dosyası yok: {$m['gorsel']}");
        foreach ([[$m['gorsel'], 1600, 1000], [$m['gorsel_kucuk'], 800, 500]] as [$yol, $en, $boy]) {
            $bas = (string) file_get_contents("$katalogKok/$yol", false, null, 0, 12);
            dogru(substr($bas, 0, 4) === 'RIFF' && substr($bas, 8, 4) === 'WEBP', "$yol WebP değil");
            $olcu = getimagesize("$katalogKok/$yol");
            dogru($olcu !== false && $olcu[0] === $en && $olcu[1] === $boy, "$yol boyutu");
        }
        // Görsel, kaydın kendi kimliğinden türeyen yolda: marka/model eşleşmesi kaymaz.
        $klasor = basename(dirname($m['gorsel']));
        dogru(str_starts_with($id, $klasor . '-') && basename($m['gorsel'], '.webp') === substr($id, strlen($klasor) + 1), "$id yol eşleşmiyor: {$m['gorsel']}");
    }
    dogru($sayi > 0, 'hiç görsel yok');
});
test('katalog görsellerinin kaynağı, yazarı ve kabul edilen lisansı kayıtlı', function () use ($katalogLisanslari) {
    foreach (katalog()['modeller'] as $id => $m) {
        if ($m['gorsel'] === null) {
            continue;
        }
        dogru(str_starts_with((string) $m['gorsel_kaynak'], 'https://commons.wikimedia.org/wiki/File:'), "$id kaynak");
        dogru(preg_match($katalogLisanslari, (string) $m['gorsel_lisans']) === 1, "$id lisans: {$m['gorsel_lisans']}");
        dogru(is_string($m['gorsel_yazar']) && trim($m['gorsel_yazar']) !== '', "$id yazar");
        dogru(str_starts_with((string) $m['gorsel_dosya'], 'File:'), "$id dosya adı");
    }
});
test('motosiklet görsel klasöründe katalogda olmayan (sahipsiz) görsel yok', function () use ($katalogKok) {
    $kullanilan = [];
    foreach (katalog()['modeller'] as $m) {
        if ($m['gorsel'] !== null) {
            $kullanilan[$m['gorsel']] = true;
            $kullanilan[$m['gorsel_kucuk']] = true;
        }
    }
    foreach (glob("$katalogKok/assets/images/motorcycles/*/*") ?: [] as $dosya) {
        $goreli = substr($dosya, strlen($katalogKok) + 1);
        dogru(isset($kullanilan[$goreli]), "sahipsiz dosya: $goreli");
    }
});
test('araç formu: katalog modeli seçilince marka/model katalogdan, hacim boşsa katalogdan', function () {
    $m = null;
    foreach (katalog()['modeller'] as $aday) {
        if (is_int($aday['motor_cc'])) {
            $m = $aday;
            break;
        }
    }
    dogru($m !== null, 'hacmi bilinen model yok');
    [$t, $h] = arac_formunu_dogrula(['katalog_id' => $m['id'], 'marka' => 'Sahte', 'model' => '<b>x</b>', 'yil' => '', 'plaka' => '', 'renk' => '', 'motor_cc' => '']);
    esit([], $h);
    esit($m['id'], $t['katalog_id']);
    esit($m['marka'], $t['marka']);
    esit($m['model'], $t['model']);
    esit($m['motor_cc'], $t['motor_cc']);
    [$t] = arac_formunu_dogrula(['katalog_id' => $m['id'], 'motor_cc' => '150']);
    esit(150, $t['motor_cc'], 'kullanıcının girdiği hacim korunmalı');
});
test('araç formu: bilinmeyen veya bozuk katalog kimliği reddedilir', function () {
    foreach (['yok-boyle-bir-model', '../lib/veri', 'YAMAHA-MT-07'] as $id) {
        [$t, $h] = arac_formunu_dogrula(['katalog_id' => $id, 'marka' => 'Honda', 'model' => 'X']);
        esit(null, $t, $id);
        dogru(isset($h['katalog_id']) && strpos($h['katalog_id'], 'katalogda bulunamadı') !== false, $id);
    }
    [$t, $h] = arac_formunu_dogrula(['katalog_id' => ['dizi']]);
    dogru(isset($h['katalog_id']), 'dizi kabul edildi');
});
test('görsel önceliği: kişisel fotoğraf > katalog fotoğrafı > yok', function () {
    $m = null;
    foreach (katalog()['modeller'] as $aday) {
        if (katalog_gorseli_var_mi($aday) && katalog_surumleri($aday) === []) {
            $m = $aday;
            break;
        }
    }
    $arac = arac_bilgisi(['arac' => ['katalog_id' => $m['id'], 'marka' => $m['marka'], 'model' => $m['model'], 'foto' => 'aaaaaaaaaaaaaaaa-bbbbbbbbbbbbbbbb.jpg']]);
    esit('kisisel', arac_gorseli($arac, true)['tur']);
    $g = arac_gorseli($arac, false);
    esit('katalog', $g['tur']);
    esit($m['gorsel'], $g['src']);
    esit($m['gorsel_lisans'], $g['atif']['lisans']);
    esit('yok', arac_gorseli(arac_bilgisi(['arac' => ['katalog_id' => 'olmayan-model']]), false)['tur']);
    esit('yok', arac_gorseli(arac_bilgisi(['arac' => ['marka' => 'Honda', 'model' => 'Elle']]), false)['tur']);
    esit(null, arac_bilgisi(['arac' => ['katalog_id' => '../../etc']])['katalog_id'], 'bozuk kimlik okunmamalı');
});
// -----------------------------------------------------------------------------
// Üretici kataloğu: model yılı · renk sürümleri
// -----------------------------------------------------------------------------
test('üretici kataloğu: kimlikler, yollar ve kaynak adresleri geçerli; sürüm kimlikleri benzersiz', function () {
    dogru(is_file(URETICI_KATALOG_DOSYASI), 'lib/uretici-katalogu.json yok');
    $u = json_decode((string) file_get_contents(URETICI_KATALOG_DOSYASI), true);
    dogru(is_array($u['modeller'] ?? null) && $u['modeller'] !== [], 'model yok');
    $markalar = array_column(katalog()['markalar'], 'ad');
    $sid = [];
    foreach ($u['modeller'] as $m) {
        dogru(katalog_kimligi_gecerli_mi($m['id']), "kimlik: {$m['id']}");
        dogru(in_array($m['marka'], $markalar, true), "{$m['id']} marka listede yok: {$m['marka']}");
        dogru($m['motor_cc'] === null || (is_int($m['motor_cc']) && $m['motor_cc'] >= 49 && $m['motor_cc'] <= 2500), "{$m['id']} motor_cc");
        foreach ($m['surumler'] as $s) {
            dogru(surum_kimligi_gecerli_mi($s['id']), "sürüm kimliği: {$s['id']}");
            dogru(!isset($sid[$s['id']]), "yinelenen sürüm: {$s['id']}");
            $sid[$s['id']] = true;
            dogru(preg_match(URETICI_GORSEL_DESENI, $s['gorsel']) === 1, "yol: {$s['gorsel']}");
            dogru($s['gorsel_kucuk'] === null || preg_match(URETICI_GORSEL_DESENI, $s['gorsel_kucuk']) === 1, "küçük yol: {$s['id']}");
            dogru(str_starts_with((string) $s['kaynak_gorsel'], 'https://'), "özgün görsel adresi yok: {$s['id']}");
            dogru($s['kaynak_sayfa'] === null || str_starts_with($s['kaynak_sayfa'], 'https://'), "ürün sayfası: {$s['id']}");
            dogru($s['yil'] === null || (is_int($s['yil']) && $s['yil'] >= 2015 && $s['yil'] <= (int) date('Y') + 2), "yıl: {$s['id']}");
            esit(null, $s['nesil'], "{$s['id']} nesil resmî kaynaktan doğrulanmadan doldurulmamalı");
            // Yol, sürümün yılını taşır: 2027 sürümünün görseli 2027 klasöründedir.
            dogru(str_contains($s['gorsel'], '/' . ($s['yil'] ?? 'guncel') . '/'), "yıl klasörü uyuşmuyor: {$s['gorsel']}");
        }
    }
});

/** Geçici üretici görseli oluşturur (assets/images/uretici/rodaj-test/...); test sonunda silinir. */
function test_surum_dosyasi(string $yol): void
{
    $tam = dirname(__DIR__) . '/' . $yol;
    @mkdir(dirname($tam), 0775, true);
    file_put_contents($tam, 'RIFF....WEBP');
}
$testSurumKoku = dirname(__DIR__) . '/assets/images/uretici/rodaj-test';
test('sürüm seçimi: model yılları karışmaz, renk uyuşanı önce, dosyası olmayan sürüm yok sayılır', function () {
    $k = 'assets/images/uretici/rodaj-test/deneme';
    foreach (['2026/siyah', '2027/siyah', '2027/beyaz'] as $p) {
        test_surum_dosyasi("$k/$p.webp");
    }
    $m = ['id' => 'rodaj-test-deneme', 'marka' => 'Test', 'model' => 'Deneme', 'surumler' => [
        ['id' => 'rt-2027-eksik', 'yil' => 2027, 'renk' => 'Mavi', 'gorsel' => "$k/2027/mavi.webp", 'gorsel_kucuk' => null],
        ['id' => 'rt-2027-siyah', 'yil' => 2027, 'renk' => 'Siyah', 'gorsel' => "$k/2027/siyah.webp", 'gorsel_kucuk' => null],
        ['id' => 'rt-2027-beyaz', 'yil' => 2027, 'renk' => 'Beyaz', 'gorsel' => "$k/2027/beyaz.webp", 'gorsel_kucuk' => null],
        ['id' => 'rt-2026-siyah', 'yil' => 2026, 'renk' => 'Gece Siyahı', 'gorsel' => "$k/2026/siyah.webp", 'gorsel_kucuk' => null],
    ]];
    esit(['rt-2027-siyah', 'rt-2027-beyaz', 'rt-2026-siyah'], array_column(katalog_surumleri($m), 'id'), 'dosyası olmayan sürüm listede');
    $a = static fn (array $x): array => array_merge(['katalog_surum' => null, 'yil' => null, 'renk' => ''], $x);
    esit('rt-2027-beyaz', arac_surumu($a(['yil' => 2027, 'renk' => 'beyaz']), $m)['surum']['id'], 'aynı yıl ve renk');
    esit('rt-2027-siyah', arac_surumu($a(['yil' => 2027]), $m)['surum']['id'], 'aynı yıl, renk yok');
    esit('rt-2026-siyah', arac_surumu($a(['yil' => 2026, 'renk' => 'Beyaz']), $m)['surum']['id'], '2026 için 2027 beyaz seçilmemeli');
    esit(null, arac_surumu($a(['yil' => 2024]), $m), 'başka yılın görseli gösterilmemeli');
    esit(2027, arac_surumu($a(['renk' => 'Gece']), $m)['surum']['yil'], 'otomatik seçim eski model yılının rengini almamalı');
    $enYeni = arac_surumu($a([]), $m);
    esit(2027, $enYeni['surum']['yil']);
    esit('en-yeni', $enYeni['eslesme']);
    esit('secili', arac_surumu($a(['katalog_surum' => 'rt-2026-siyah', 'yil' => 2026]), $m)['eslesme']);
    esit('rt-2027-siyah', arac_surumu($a(['katalog_surum' => 'rt-2027-eksik', 'yil' => 2027]), $m)['surum']['id'], 'dosyası olmayan seçili sürüm yerine aynı yılın sürümü');
    esit(null, arac_surumu($a(['yil' => 2027]), ['surumler' => []]));
    esit('2027 · Siyah', surum_etiketi(katalog_surumleri($m)[0]));
    esit('2027 model yılı', surum_etiketi(['yil' => 2027, 'renk' => null]));
    esit('Güncel model', surum_etiketi(['yil' => null, 'renk' => null]));
});
test('araç formu: sürüm seçimi yalnızca seçili modelin sürümü olabilir ve model yılıyla çelişemez', function () {
    $m = null;
    $s = null;
    foreach (katalog()['modeller'] as $aday) {
        foreach ($aday['surumler'] ?? [] as $x) {
            if (is_int($x['yil']) && is_string($x['renk'])) {
                [$m, $s] = [$aday, $x];
                break 2;
            }
        }
    }
    dogru($m !== null, 'yılı ve rengi bilinen sürüm yok');
    [$t, $h] = arac_formunu_dogrula(['katalog_id' => $m['id'], 'katalog_surum' => $s['id'], 'yil' => '', 'renk' => '']);
    esit([], $h);
    esit($s['id'], $t['katalog_surum']);
    esit($s['yil'], $t['yil'], 'boş model yılı sürümden doldurulmalı');
    esit(mb_substr($s['renk'], 0, 30), $t['renk'], 'boş renk sürümden doldurulmalı');
    [$t] = arac_formunu_dogrula(['katalog_id' => $m['id'], 'katalog_surum' => $s['id'], 'renk' => 'Kendi rengim']);
    esit('Kendi rengim', $t['renk'], 'kullanıcının rengi korunmalı');
    [$t, $h] = arac_formunu_dogrula(['katalog_id' => $m['id'], 'katalog_surum' => $s['id'], 'yil' => (string) ($s['yil'] - 1)]);
    esit(null, $t);
    dogru(str_contains($h['katalog_surum'] ?? '', 'model yılına ait'), 'yıl çelişkisi reddedilmeli');
    [$t, $h] = arac_formunu_dogrula(['katalog_id' => '', 'marka' => 'Honda', 'model' => 'X', 'katalog_surum' => $s['id']]);
    dogru(isset($h['katalog_surum']), 'model seçilmeden sürüm kabul edildi');
    $baska = null;
    foreach (katalog()['modeller'] as $aday) {
        if ($aday['id'] !== $m['id']) {
            $baska = $aday;
            break;
        }
    }
    [$t, $h] = arac_formunu_dogrula(['katalog_id' => $baska['id'], 'katalog_surum' => $s['id']]);
    dogru(isset($h['katalog_surum']), 'başka modelin sürümü kabul edildi');
    foreach (['../../etc/passwd', 'BUYUK-HARF', str_repeat('a', 161)] as $bozuk) {
        [$t, $h] = arac_formunu_dogrula(['katalog_id' => $m['id'], 'katalog_surum' => $bozuk]);
        dogru(isset($h['katalog_surum']), "bozuk sürüm kabul edildi: $bozuk");
    }
    [$t, $h] = arac_formunu_dogrula(['katalog_id' => $m['id'], 'katalog_surum' => ['dizi']]);
    dogru(isset($h['katalog_surum']), 'dizi kabul edildi');
    [$t, $h] = arac_formunu_dogrula(['katalog_id' => $m['id'], 'katalog_surum' => '']);
    esit(null, $t['katalog_surum'], 'boş sürüm otomatik seçim demektir');
    esit(null, arac_bilgisi(['arac' => ['katalog_surum' => '../x']])['katalog_surum'], 'bozuk sürüm okunmamalı');
    esit($s['id'], arac_bilgisi(['arac' => ['katalog_surum' => $s['id']]])['katalog_surum']);
});
test('üretici sürümü olan modelde görsel önceliği: kişisel fotoğraf yine önce gelir', function () {
    $m = null;
    foreach (katalog()['modeller'] as $aday) {
        if (katalog_surumleri($aday) !== []) {
            $m = $aday;
            break;
        }
    }
    if ($m === null) {
        echo "      (yerel üretici görseli yok; temiz kopyada beklenen durum)\n";
        return;
    }
    $arac = arac_bilgisi(['arac' => ['katalog_id' => $m['id'], 'marka' => $m['marka'], 'model' => $m['model'], 'foto' => 'aaaaaaaaaaaaaaaa-bbbbbbbbbbbbbbbb.jpg']]);
    esit('kisisel', arac_gorseli($arac, true)['tur']);
    $g = arac_gorseli($arac, false);
    esit('uretici', $g['tur']);
    dogru(str_starts_with($g['src'], 'assets/images/uretici/'), 'üretici görsel yolu');
    dogru(str_contains($g['alt'], surum_etiketi($g['surum'])), 'alt metin sürümü söylemeli');
});
test('üretim yılı metni', function () {
    esit('2014 ve sonrası', katalog_yil_araligi(['yil_baslangic' => 2014, 'yil_bitis' => null]));
    esit('2014–2020', katalog_yil_araligi(['yil_baslangic' => 2014, 'yil_bitis' => 2020]));
    esit(null, katalog_yil_araligi(['yil_baslangic' => null, 'yil_bitis' => 2020]));
    esit('2026–2027 model yılları', katalog_yil_araligi(['yil_baslangic' => null, 'model_yillari' => [2026, 2027]]));
    esit('2027 model yılı', katalog_yil_araligi(['yil_baslangic' => null, 'model_yillari' => [2027, 2027]]));
});

// =============================================================================
// Temizlik ve sonuç
// =============================================================================
foreach (glob($geciciDizin . '/fotograflar/{,.}*', GLOB_BRACE) ?: [] as $dosya) {
    if (is_file($dosya)) {
        unlink($dosya);
    }
}
@rmdir($geciciDizin . '/fotograflar');
// Sürüm testinin geçici görselleri
foreach (['2026/siyah', '2027/siyah', '2027/beyaz'] as $p) {
    @unlink("$testSurumKoku/deneme/$p.webp");
}
foreach (["$testSurumKoku/deneme/2026", "$testSurumKoku/deneme/2027", "$testSurumKoku/deneme", $testSurumKoku] as $d) {
    @rmdir($d);
}
foreach (glob($geciciDizin . '/{,.}*', GLOB_BRACE) ?: [] as $dosya) {
    if (is_file($dosya)) {
        unlink($dosya);
    }
}
@rmdir($geciciDizin);

$toplam = $sonuclar['gecti'] + $sonuclar['kaldi'];
echo "\nSonuç: {$sonuclar['gecti']}/$toplam test geçti";
echo $sonuclar['kaldi'] > 0 ? ", {$sonuclar['kaldi']} test BAŞARISIZ.\n" : ".\n";
echo 'PHP ' . PHP_VERSION . "\n";
exit($sonuclar['kaldi'] > 0 ? 1 : 0);
