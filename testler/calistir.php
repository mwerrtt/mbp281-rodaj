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
// Temizlik ve sonuç
// =============================================================================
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
