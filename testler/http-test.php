<?php
/**
 * Rodaj — HTTP güvenlik ve CRUD testleri (çalışan bir sunucuya karşı).
 *
 *   php testler/http-test.php http://127.0.0.1:8765/
 *   php testler/http-test.php http://localhost/rodaj/
 *
 * Test kendi eklediği kayıtları sonunda siler. Yalnızca sentetik demo verisiyle
 * çalışan bir kopyaya karşı çalıştırın.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc < 2) {
    fwrite(STDERR, "Kullanım: php testler/http-test.php <taban-adres>\n");
    exit(2);
}
$taban = rtrim($argv[1], '/') . '/';
$sonuc = ['gecti' => 0, 'kaldi' => 0];

function test(string $ad, callable $fn): void
{
    global $sonuc;
    try {
        $fn();
        $sonuc['gecti']++;
        echo "  ✓ $ad\n";
    } catch (Throwable $h) {
        $sonuc['kaldi']++;
        echo "  ✗ $ad\n      → " . $h->getMessage() . "\n";
    }
}

function dogru(bool $kosul, string $mesaj): void
{
    if (!$kosul) {
        throw new RuntimeException($mesaj);
    }
}

/** Basit HTTP istemcisi: her örnek kendi çerezlerini tutar. */
final class Istemci
{
    /** @var array<string,string> */
    public array $cerezler = [];
    private string $taban;

    public function __construct(string $taban)
    {
        $this->taban = $taban;
    }

    /** @return array{kod:int, govde:string, basliklar:array<string,string[]>} */
    public function istek(string $yol, string $yontem = 'GET', array $alanlar = []): array
    {
        $ch = curl_init($this->taban . ltrim($yol, '/'));
        $basliklar = [];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CUSTOMREQUEST  => $yontem,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HEADERFUNCTION => static function ($c, string $satir) use (&$basliklar): int {
                $p = explode(':', $satir, 2);
                if (count($p) === 2) {
                    $basliklar[strtolower(trim($p[0]))][] = trim($p[1]);
                }
                return strlen($satir);
            },
        ]);
        if ($this->cerezler !== []) {
            $cerez = [];
            foreach ($this->cerezler as $ad => $deger) {
                $cerez[] = $ad . '=' . $deger;
            }
            curl_setopt($ch, CURLOPT_COOKIE, implode('; ', $cerez));
        }
        if ($yontem === 'POST') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($alanlar));
        }
        $govde = curl_exec($ch);
        if ($govde === false) {
            throw new RuntimeException('İstek başarısız: ' . curl_error($ch));
        }
        $kod = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        foreach ($basliklar['set-cookie'] ?? [] as $c) {
            [$ciftler] = explode(';', $c, 2);
            [$ad, $deger] = array_map('trim', explode('=', $ciftler, 2));
            if ($deger === '' || stripos($c, 'expires=Thu, 01 Jan 1970') !== false || preg_match('/max-age=0/i', $c)) {
                unset($this->cerezler[$ad]);
            } else {
                $this->cerezler[$ad] = $deger;
            }
        }
        return ['kod' => $kod, 'govde' => (string) $govde, 'basliklar' => $basliklar];
    }

    public function csrf(string $yol): string
    {
        $y = $this->istek($yol);
        if (!preg_match('/name="csrf" value="([a-f0-9]{64})"/', $y['govde'], $m)) {
            throw new RuntimeException("CSRF jetonu bulunamadı: $yol (HTTP {$y['kod']})");
        }
        return $m[1];
    }

    public function girisYap(string $eposta = 'demo@rodaj.test', string $parola = 'Rodaj2026!'): array
    {
        $jeton = $this->csrf('giris.php');
        return $this->istek('giris.php', 'POST', ['islem' => 'giris', 'csrf' => $jeton, 'eposta' => $eposta, 'parola' => $parola]);
    }
}

function konum(array $y): string
{
    return $y['basliklar']['location'][0] ?? '';
}

echo "\nHedef: $taban\n";

// =============================================================================
echo "\nDoğrudan dosya ve klasör erişimi\n";
// =============================================================================
$anonim = new Istemci($taban);
$yasakYollar = [
    'data/bakim.json', 'data/kullanicilar.json', 'data/', 'data/.htaccess', 'data/.kilit',
    'lib/veri.php', 'lib/ayarlar.php', 'lib/', 'testler/calistir.php', 'araclar/demo-veri-olustur.php',
    'tasarim/', '.gitignore', '.htaccess', '.git/HEAD', '.git/config',
    'README.md', 'CLAUDE.md', 'GELISTIRME_PLANI.md', 'router.php', 'assets/', 'assets/css/',
    'DATA/bakim.json', 'data%2Fbakim.json', 'data/bakim.json%00.php', 'assets/../data/bakim.json',
];
foreach ($yasakYollar as $yol) {
    test("erişilemez: /$yol", function () use ($anonim, $yol) {
        $y = $anonim->istek($yol);
        dogru(in_array($y['kod'], [400, 403, 404], true), "HTTP {$y['kod']} döndü (400/403/404 bekleniyordu)");
        dogru(stripos($y['govde'], 'Fatal error') === false && stripos($y['govde'], 'Stack trace') === false, 'hata ayrıntısı sızdı');
        dogru(strpos($y['govde'], 'parola_hash') === false && strpos($y['govde'], '"kayitlar"') === false, 'gövdede veri sızdı');
        dogru(strpos($y['govde'], 'Index of') === false, 'klasör listelendi');
    });
}

// =============================================================================
echo "\nOturumsuz erişim\n";
// =============================================================================
foreach (['index.php', '', 'ekle.php', 'duzenle.php?id=aaaaaaaaaaaaaaaa', 'sil.php?id=aaaaaaaaaaaaaaaa'] as $yol) {
    test("oturumsuz GET /$yol giriş sayfasına yönlenir", function () use ($anonim, $yol) {
        $y = $anonim->istek($yol);
        dogru(in_array($y['kod'], [302, 303], true) && strpos(konum($y), 'giris.php') !== false, "HTTP {$y['kod']} " . konum($y));
    });
}
foreach (['ekle.php', 'sil.php', 'duzenle.php', 'index.php'] as $yol) {
    test("oturumsuz POST /$yol reddedilir (403)", function () use ($anonim, $yol) {
        $y = $anonim->istek($yol, 'POST', ['tur' => 'yag', 'tarih' => '2025-01-01', 'km' => '1', 'ucret' => '1', 'id' => 'aaaaaaaaaaaaaaaa']);
        dogru($y['kod'] === 403, "HTTP {$y['kod']}");
    });
}

// =============================================================================
echo "\nGiriş ve oturum\n";
// =============================================================================
test('CSRF jetonsuz giriş reddedilir', function () use ($taban) {
    $i = new Istemci($taban);
    $i->istek('giris.php');
    $y = $i->istek('giris.php', 'POST', ['islem' => 'giris', 'eposta' => 'demo@rodaj.test', 'parola' => 'Rodaj2026!']);
    dogru($y['kod'] === 403, "HTTP {$y['kod']}");
});
test('yanlış parola reddedilir, oturum açılmaz', function () use ($taban) {
    $i = new Istemci($taban);
    $y = $i->girisYap('demo@rodaj.test', 'yanlis-parola');
    dogru($y['kod'] === 401 && strpos($y['govde'], 'E-posta veya parola hatalı') !== false, "HTTP {$y['kod']}");
    $p = $i->istek('index.php');
    dogru(strpos(konum($p), 'giris.php') !== false, 'panel açılmamalıydı');
});
test('kayıtlı olmayan e-posta aynı genel mesajı alır', function () use ($taban) {
    $y = (new Istemci($taban))->girisYap('yok@rodaj.test', 'x');
    dogru($y['kod'] === 401 && strpos($y['govde'], 'E-posta veya parola hatalı') !== false, "HTTP {$y['kod']}");
});
test('boş alanlarla giriş reddedilir', function () use ($taban) {
    $y = (new Istemci($taban))->girisYap('', '');
    dogru($y['kod'] === 401 && strpos($y['govde'], 'boş bırakılamaz') !== false, "HTTP {$y['kod']}");
});

$oturum = new Istemci($taban);
test('doğru bilgilerle giriş: oturum kimliği yenilenir, çerez HttpOnly + SameSite', function () use ($oturum) {
    $oturum->istek('giris.php');
    $once = $oturum->cerezler['RODAJOTURUM'] ?? '';
    $jeton = $oturum->csrf('giris.php');
    $y = $oturum->istek('giris.php', 'POST', ['islem' => 'giris', 'csrf' => $jeton, 'eposta' => 'demo@rodaj.test', 'parola' => 'Rodaj2026!']);
    dogru(in_array($y['kod'], [302, 303], true) && strpos(konum($y), 'index.php') !== false, "HTTP {$y['kod']} " . konum($y));
    $sonra = $oturum->cerezler['RODAJOTURUM'] ?? '';
    dogru($once !== '' && $sonra !== '' && $once !== $sonra, 'oturum kimliği değişmedi');
    $cerez = implode(' | ', $y['basliklar']['set-cookie'] ?? []);
    dogru(stripos($cerez, 'httponly') !== false, 'HttpOnly yok: ' . $cerez);
    dogru(stripos($cerez, 'samesite=lax') !== false, 'SameSite=Lax yok: ' . $cerez);
});
test('panel açılır, durumlar ve iki ayrı özet görünür', function () use ($oturum) {
    $y = $oturum->istek('index.php');
    dogru($y['kod'] === 200, "HTTP {$y['kod']}");
    foreach (['data-ozet="tum"', 'data-ozet="filtreli"', 'Tüm kayıtlar', 'Filtrelenmiş kayıtlar', 'Bakım durumu', 'Kayıt yok', 'örnek değerlerdir'] as $metin) {
        dogru(strpos($y['govde'], $metin) !== false, "'$metin' bulunamadı");
    }
});
test('güvenlik başlıkları gönderilir (CSP, nosniff, frame)', function () use ($oturum) {
    $y = $oturum->istek('index.php');
    dogru(isset($y['basliklar']['content-security-policy']), 'CSP yok');
    dogru(isset($y['basliklar']['x-content-type-options']), 'nosniff yok');
    dogru(isset($y['basliklar']['x-frame-options']), 'X-Frame-Options yok');
});
test('oturum çerezinde veya sayfada parola/hash yok', function () use ($oturum) {
    $y = $oturum->istek('index.php');
    dogru(strpos($y['govde'], '$2y$') === false && strpos($y['govde'], 'parola_hash') === false, 'hash sayfaya sızdı');
});

// =============================================================================
echo "\nCRUD, CSRF ve doğrulama\n";
// =============================================================================
$isaret = 'HTTPTEST-' . bin2hex(random_bytes(3));
$eklenenId = null;

test('CSRF jetonsuz ekleme reddedilir (403)', function () use ($oturum, $isaret) {
    $y = $oturum->istek('ekle.php', 'POST', ['tur' => 'yag', 'tarih' => '2025-01-01', 'km' => '100', 'ucret' => '10', 'not' => $isaret]);
    dogru($y['kod'] === 403, "HTTP {$y['kod']}");
});
test('yanlış CSRF jetonuyla ekleme reddedilir (403)', function () use ($oturum, $isaret) {
    $y = $oturum->istek('ekle.php', 'POST', ['csrf' => str_repeat('a', 64), 'tur' => 'yag', 'tarih' => '2025-01-01', 'km' => '100', 'ucret' => '10', 'not' => $isaret]);
    dogru($y['kod'] === 403, "HTTP {$y['kod']}");
});
test('geçersiz veri 422 ve Türkçe alan mesajları döndürür, kayıt eklenmez', function () use ($oturum, $isaret) {
    $jeton = $oturum->csrf('ekle.php');
    $y = $oturum->istek('ekle.php', 'POST', ['csrf' => $jeton, 'tur' => 'nitro', 'tarih' => '2026-02-30', 'km' => '-5', 'ucret' => '-10', 'not' => $isaret]);
    dogru($y['kod'] === 422, "HTTP {$y['kod']}");
    foreach (['Geçersiz bakım türü', 'Geçerli bir tarih', 'Kilometre negatif olamaz', 'Ücret negatif olamaz'] as $m) {
        dogru(strpos($y['govde'], $m) !== false, "'$m' mesajı yok");
    }
    dogru(strpos($oturum->istek('index.php')['govde'], $isaret) === false, 'geçersiz kayıt eklenmiş');
});
test('GET ile silme yapılamaz (yalnızca onay sayfası)', function () use ($oturum) {
    $y = $oturum->istek('sil.php');
    dogru($y['kod'] === 404, "id'siz GET HTTP {$y['kod']}");
});
test('geçerli kayıt eklenir (HTML içeren not dahil) ve kalıcıdır', function () use ($oturum, $isaret, &$eklenenId) {
    $jeton = $oturum->csrf('ekle.php');
    $not = $isaret . ' <script>alert("xss")</script> & "tırnak"';
    $y = $oturum->istek('ekle.php', 'POST', ['csrf' => $jeton, 'tur' => 'buji', 'tarih' => '2025-06-01', 'km' => '15000', 'ucret' => '480,50', 'not' => $not]);
    dogru(in_array($y['kod'], [302, 303], true), "HTTP {$y['kod']}");
    $panel = $oturum->istek('index.php?tur=buji')['govde'];
    dogru(strpos($panel, $isaret) !== false, 'kayıt listede yok');
    dogru(strpos($panel, '<script>alert("xss")</script>') === false, 'not escape edilmemiş (XSS)');
    dogru(strpos($panel, '&lt;script&gt;') !== false, 'escape edilmiş metin yok');
    dogru(strpos($panel, '480,50 ₺') !== false, 'ücret biçimi yanlış');
    if (preg_match('/duzenle\.php\?id=([a-f0-9]{16})/', $panel, $m)) {
        $eklenenId = $m[1];
    }
    dogru($eklenenId !== null, 'eklenen kaydın id\'si bulunamadı');
});
test('filtre toplamı yalnızca filtrelenen kayıtları içerir', function () use ($oturum) {
    $panel = $oturum->istek('index.php?tur=buji&baslangic=2025-06-01&bitis=2025-06-01')['govde'];
    dogru(preg_match('/data-ozet="filtreli">\s*<h3 class="ozet-baslik">Filtrelenmiş kayıtlar<\/h3>\s*<p class="ozet-deger" data-toplam>480,50 ₺/u', $panel) === 1, 'filtrelenmiş toplam 480,50 ₺ değil');
});
test('düzenleme: id değişmez, değer güncellenir', function () use ($oturum, &$eklenenId) {
    dogru($eklenenId !== null, 'önceki test başarısız');
    $jeton = $oturum->csrf('duzenle.php?id=' . $eklenenId);
    $y = $oturum->istek('duzenle.php', 'POST', ['csrf' => $jeton, 'id' => $eklenenId, 'tur' => 'buji', 'tarih' => '2025-06-02', 'km' => '15010', 'ucret' => '500', 'not' => 'güncellendi']);
    dogru(in_array($y['kod'], [302, 303], true), "HTTP {$y['kod']}");
    $form = $oturum->istek('duzenle.php?id=' . $eklenenId)['govde'];
    dogru(strpos($form, 'value="15010"') !== false, 'km güncellenmemiş');
});
test('bilinmeyen id ile düzenleme 404', function () use ($oturum) {
    $y = $oturum->istek('duzenle.php?id=ffffffffffffffff');
    dogru($y['kod'] === 404, "HTTP {$y['kod']}");
});
test('hatalı biçimli id (yol denemesi) 404', function () use ($oturum) {
    $y = $oturum->istek('duzenle.php?id=' . rawurlencode('../data/bakim'));
    dogru($y['kod'] === 404, "HTTP {$y['kod']}");
});
test('bilinmeyen id ile silme 404', function () use ($oturum) {
    $jeton = $oturum->csrf('index.php');
    $y = $oturum->istek('sil.php', 'POST', ['csrf' => $jeton, 'id' => 'ffffffffffffffff']);
    dogru($y['kod'] === 404, "HTTP {$y['kod']}");
});
test('CSRF jetonsuz silme reddedilir ve kayıt kalır', function () use ($oturum, &$eklenenId) {
    $y = $oturum->istek('sil.php', 'POST', ['id' => $eklenenId]);
    dogru($y['kod'] === 403, "HTTP {$y['kod']}");
    dogru($oturum->istek('duzenle.php?id=' . $eklenenId)['kod'] === 200, 'kayıt silinmiş');
});
test('JS kapalıyken GET sil.php?id= yalnızca onay gösterir', function () use ($oturum, &$eklenenId) {
    $y = $oturum->istek('sil.php?id=' . $eklenenId);
    dogru($y['kod'] === 200 && strpos($y['govde'], 'silinsin mi') !== false, "HTTP {$y['kod']}");
    dogru($oturum->istek('duzenle.php?id=' . $eklenenId)['kod'] === 200, 'GET kaydı silmiş');
});
test('güncel km son kayıttan küçük girilemez', function () use ($oturum) {
    $jeton = $oturum->csrf('index.php');
    $y = $oturum->istek('index.php', 'POST', ['csrf' => $jeton, 'islem' => 'km_guncelle', 'guncel_km' => '10']);
    dogru($y['kod'] === 422 && strpos($y['govde'], 'küçük olamaz') !== false, "HTTP {$y['kod']}");
});
test('kayıt silinir', function () use ($oturum, &$eklenenId) {
    $jeton = $oturum->csrf('index.php');
    $y = $oturum->istek('sil.php', 'POST', ['csrf' => $jeton, 'id' => $eklenenId]);
    dogru(in_array($y['kod'], [302, 303], true), "HTTP {$y['kod']}");
    dogru($oturum->istek('duzenle.php?id=' . $eklenenId)['kod'] === 404, 'kayıt hâlâ var');
});

// =============================================================================
echo "\nÇıkış\n";
// =============================================================================
test('GET ile çıkış yapılamaz', function () use ($oturum) {
    $oturum->istek('giris.php?islem=cikis');
    dogru($oturum->istek('index.php')['kod'] === 200, 'GET oturumu kapattı');
});
test('POST + CSRF ile çıkış oturumu geçersiz kılar', function () use ($oturum) {
    $eskiKimlik = $oturum->cerezler['RODAJOTURUM'] ?? '';
    $jeton = $oturum->csrf('index.php');
    $y = $oturum->istek('giris.php', 'POST', ['csrf' => $jeton, 'islem' => 'cikis']);
    dogru(in_array($y['kod'], [302, 303], true), "HTTP {$y['kod']}");
    $p = $oturum->istek('index.php');
    dogru(strpos(konum($p), 'giris.php') !== false, 'çıkıştan sonra panel açıldı');
    // Eski oturum kimliği yeniden kullanılamamalı
    $saldirgan = new Istemci($GLOBALS['taban']);
    $saldirgan->cerezler['RODAJOTURUM'] = $eskiKimlik;
    $s = $saldirgan->istek('index.php');
    dogru(strpos(konum($s), 'giris.php') !== false, 'eski oturum kimliği hâlâ geçerli');
});

$toplam = $sonuc['gecti'] + $sonuc['kaldi'];
echo "\nSonuç: {$sonuc['gecti']}/$toplam HTTP testi geçti";
echo $sonuc['kaldi'] > 0 ? ", {$sonuc['kaldi']} BAŞARISIZ.\n" : ".\n";
exit($sonuc['kaldi'] > 0 ? 1 : 0);
