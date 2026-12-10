<?php
/**
 * Rodaj — HTTP güvenlik ve CRUD testleri (çalışan bir sunucuya karşı).
 *
 *   php testler/http-test.php http://127.0.0.1:8765/
 *   php testler/http-test.php http://localhost/rodaj/
 *
 * Test kendi eklediği kayıtları sonunda siler; aralıkları örnek değerlere döndürür.
 * Fotoğraf testi demo araç fotoğrafını yeni bir sentetik görüntüyle değiştirir.
 * Yalnızca sentetik demo verisiyle çalışan bir kopyaya karşı çalıştırın
 * (testler/http-calistir.sh bunu otomatik yapar).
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

function esit(mixed $beklenen, mixed $gercek, string $mesaj = ''): void
{
    if ($beklenen !== $gercek) {
        throw new RuntimeException(trim($mesaj . ': beklenen ' . var_export($beklenen, true) . ', gelen ' . var_export($gercek, true)));
    }
}

function e_test(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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
    public function istek(string $yol, string $yontem = 'GET', array $alanlar = [], array $dosyalar = []): array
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
            if ($dosyalar !== []) {
                foreach ($dosyalar as $ad => [$yolu, $tip, $dosyaAdi]) {
                    $alanlar[$ad] = new CURLFile($yolu, $tip, $dosyaAdi);
                }
                curl_setopt($ch, CURLOPT_POSTFIELDS, $alanlar); // multipart/form-data
            } else {
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($alanlar));
            }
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
    'data/fotograflar/', 'data/fotograflar/0123456789abcdef-0123456789abcdef.jpg', 'arsiv/', 'package.json',
    'lib/motosiklet-katalogu.json', 'lib/katalog.php', 'araclar/katalog/secimler.php', 'assets/images/motorcycles/', 'assets/images/motorcycles/KAYNAKLAR.md',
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
foreach (['index.php', '', 'ekle.php', 'duzenle.php?id=aaaaaaaaaaaaaaaa', 'sil.php?id=aaaaaaaaaaaaaaaa',
          'gecmis.php', 'plan.php', 'takvim.php', 'masraflar.php', 'garaj.php', 'bildirimler.php', 'rapor.php', 'disa-aktar.php'] as $yol) {
    test("oturumsuz GET /$yol giriş sayfasına yönlenir", function () use ($anonim, $yol) {
        $y = $anonim->istek($yol);
        dogru(in_array($y['kod'], [302, 303], true) && strpos(konum($y), 'giris.php') !== false, "HTTP {$y['kod']} " . konum($y));
    });
}
test('oturumsuz foto.php 403 döner, görüntü vermez', function () use ($anonim) {
    $y = $anonim->istek('foto.php');
    dogru($y['kod'] === 403, "HTTP {$y['kod']}");
    dogru(strpos($y['basliklar']['content-type'][0] ?? '', 'image/') === false, 'görüntü gönderildi');
});
foreach (['ekle.php', 'sil.php', 'duzenle.php', 'index.php', 'plan.php', 'garaj.php', 'bildirimler.php'] as $yol) {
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
test('kontrol merkezi açılır: güncel km, durumlar ve uyarı notu görünür', function () use ($oturum) {
    $y = $oturum->istek('index.php');
    dogru($y['kod'] === 200, "HTTP {$y['kod']}");
    foreach (['Kontrol merkezi', 'Güncel kilometre', '24.350', 'Sıradaki bakımlar', 'Gecikti', 'Kayıt yok', 'örnek değerlerdir'] as $metin) {
        dogru(strpos($y['govde'], $metin) !== false, "'$metin' bulunamadı");
    }
});
test('geçmiş sayfasında tüm ve filtrelenmiş kayıt özetleri ayrı görünür', function () use ($oturum) {
    $y = $oturum->istek('gecmis.php');
    dogru($y['kod'] === 200, "HTTP {$y['kod']}");
    foreach (['data-ozet="tum"', 'data-ozet="filtreli"', 'Tüm kayıtlar', 'Filtrelenmiş kayıtlar', 'data-filtre-formu'] as $metin) {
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
    dogru(strpos($oturum->istek('gecmis.php')['govde'], $isaret) === false, 'geçersiz kayıt eklenmiş');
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
    $panel = $oturum->istek('gecmis.php?tur=buji')['govde'];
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
    $panel = $oturum->istek('gecmis.php?tur=buji&baslangic=2025-06-01&bitis=2025-06-01')['govde'];
    dogru(preg_match('/data-ozet="filtreli">\s*<h3 class="ozet-baslik">Filtrelenmiş kayıtlar<\/h3>\s*<p class="ozet-deger" data-toplam>480,50 ₺/u', $panel) === 1, 'filtrelenmiş toplam 480,50 ₺ değil');
});
test('düzenleme: id değişmez, değer güncellenir', function () use ($oturum, &$eklenenId) {
    dogru($eklenenId !== null, 'önceki test başarısız');
    $jeton = $oturum->csrf('duzenle.php?id=' . $eklenenId);
    $y = $oturum->istek('duzenle.php', 'POST', ['csrf' => $jeton, 'id' => $eklenenId, 'tur' => 'buji', 'tarih' => '2025-06-02', 'km' => '15010', 'ucret' => '500', 'not' => '=SUM(1+1) güncellendi']);
    dogru(in_array($y['kod'], [302, 303], true), "HTTP {$y['kod']}");
    $form = $oturum->istek('duzenle.php?id=' . $eklenenId)['govde'];
    dogru(strpos($form, 'value="15010"') !== false, 'km güncellenmemiş');
});
test('metin araması notta Türkçe büyük/küçük harf duyarsız eşleşir', function () use ($oturum, $isaret) {
    $panel = $oturum->istek('gecmis.php?q=' . rawurlencode('GÜNCELLENDİ'))['govde'];
    dogru(strpos($panel, '=SUM(1+1) güncellendi') !== false, 'arama düzenlenen kaydı bulmadı');
    $bos = $oturum->istek('gecmis.php?q=' . rawurlencode('bu-metin-hicbir-kayitta-yok'))['govde'];
    dogru(strpos($bos, 'Bu filtreye uyan kayıt yok') !== false, 'boş arama durumu gösterilmedi');
});
test('geçersiz filtre değerleri 200 döner ve yok sayılır (hata ayrıntısı yok)', function () use ($oturum) {
    $y = $oturum->istek('gecmis.php?tur=nitro&baslangic=2026-02-30&sirala=' . rawurlencode('<x>'));
    dogru($y['kod'] === 200 && stripos($y['govde'], 'Fatal') === false, "HTTP {$y['kod']}");
    dogru(strpos($y['govde'], '<x>') === false, 'ham değer sayfaya yazıldı');
});
test('dönüş adresi beyaz listededir (açık yönlendirme yok)', function () use ($oturum) {
    $jeton = $oturum->csrf('ekle.php');
    $y = $oturum->istek('ekle.php', 'POST', ['csrf' => $jeton, 'donus' => 'https://kotu.example/', 'tur' => 'diger', 'tarih' => '2025-01-02', 'km' => '100', 'ucret' => '1', 'not' => 'YONLENDIRME-TESTI']);
    dogru(in_array($y['kod'], [302, 303], true), "HTTP {$y['kod']}");
    dogru(strpos(konum($y), 'kotu.example') === false && strpos(konum($y), 'gecmis.php') !== false, 'yönlendirme: ' . konum($y));
    $liste = $oturum->istek('gecmis.php?q=YONLENDIRME-TESTI')['govde'];
    if (preg_match('/duzenle\.php\?id=([a-f0-9]{16})/', $liste, $m)) {
        $j = $oturum->csrf('gecmis.php');
        $oturum->istek('sil.php', 'POST', ['csrf' => $j, 'id' => $m[1]]);
    }
});
test('CSV: UTF-8 BOM, noktalı virgül ayraç, formül enjeksiyonu engellenir', function () use ($oturum) {
    $y = $oturum->istek('disa-aktar.php');
    dogru($y['kod'] === 200, "HTTP {$y['kod']}");
    dogru(strpos($y['basliklar']['content-type'][0] ?? '', 'text/csv') !== false, 'Content-Type text/csv değil');
    dogru(strpos($y['basliklar']['content-disposition'][0] ?? '', 'attachment') !== false, 'indirme başlığı yok');
    dogru(strncmp($y['govde'], "\xEF\xBB\xBF", 3) === 0, 'BOM yok');
    $satirlar = preg_split('/\r?\n/', trim(substr($y['govde'], 3)));
    dogru(substr_count($satirlar[0], ';') >= 4, 'ayraç noktalı virgül değil: ' . $satirlar[0]);
    dogru(strpos($y['govde'], "'=SUM(1+1)") !== false, 'formül hücresi korunmamış');
    dogru(preg_match('/(^|;)"?=SUM/m', $y['govde']) !== 1, 'formül hücresi ham bırakılmış');
});
test('CSV filtreyi uygular ve toplam satırı filtreli tutarla tutarlıdır', function () use ($oturum) {
    $csv = $oturum->istek('disa-aktar.php?tur=buji&baslangic=2025-06-02&bitis=2025-06-02')['govde'];
    dogru(strpos($csv, '500,00') !== false, 'filtrelenmiş kayıt tutarı yok');
    dogru(preg_match('/Toplam;;500,00;1 kayıt|Toplam.*500,00.*1 kayıt/u', $csv) === 1, 'toplam satırı yanlış');
});
test('takvim: kayıt doğru ayda görünür, geçersiz ay güvenle bu aya döner', function () use ($oturum, $isaret) {
    $t = $oturum->istek('takvim.php?ay=2025-06');
    dogru($t['kod'] === 200 && strpos($t['govde'], 'Haziran 2025') !== false, "HTTP {$t['kod']}");
    dogru(strpos($t['govde'], 'Buji') !== false, 'eklenen buji kaydı takvimde yok');
    $g = $oturum->istek('takvim.php?ay=' . rawurlencode('2026-13<script>'));
    dogru($g['kod'] === 200 && strpos($g['govde'], '2026-13<script>') === false, "HTTP {$g['kod']}");
    dogru(strpos($g['govde'], '2026-13') === false, 'geçersiz ay sayfaya yazıldı');
});
test('masraf grafikleri JSON verisiyle tutarlı (yıllık tablo = CSV = geçmiş toplamı)', function () use ($oturum) {
    $csv = substr($oturum->istek('disa-aktar.php')['govde'], 3);
    $kurus = 0;
    foreach (preg_split('/\r?\n/', trim($csv)) as $i => $satir) {
        $h = str_getcsv($satir, ';', '"', '');
        if ($i === 0 || ($h[2] ?? '') === 'Toplam' || count($h) < 5) { continue; }
        $kurus += (int) round((float) str_replace(',', '.', $h[4]) * 100);
    }
    $m = $oturum->istek('masraflar.php')['govde'];
    dogru(preg_match_all('/<table class="veri-tablosu">.*?<\/table>/s', $m, $tablolar) >= 2, 'grafik tabloları yok');
    preg_match_all('/data-kurus="(\d+)"/', $tablolar[0][1], $y);
    dogru(array_sum(array_map('intval', $y[1])) === $kurus, 'yıllık tablo toplamı ' . array_sum($y[1]) . ", CSV $kurus");
    $gecmis = $oturum->istek('gecmis.php')['govde'];
    $bicimli = number_format($kurus / 100, 2, ',', '.') . ' ₺';
    dogru(strpos($gecmis, $bicimli) !== false, "geçmiş toplamı $bicimli değil");
    dogru(substr_count($m, 'class="grafik-cubuk') >= 12, 'aylık grafik sütunları eksik');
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
echo "\nBakım planı, bildirimler, garaj ve rapor\n";
// =============================================================================
test('bakım aralığı değişince durumlar güncellenir; geçersiz aralık 422', function () use ($oturum) {
    $sayfa = $oturum->istek('plan.php')['govde'];
    preg_match_all('/name="((?:km|ay)_[a-z_]+)"[^>]*value="(\d*)"/', $sayfa, $m, PREG_SET_ORDER);
    dogru(count($m) >= 14, 'aralık alanları bulunamadı');
    $alanlar = ['csrf' => $oturum->csrf('plan.php'), 'islem' => 'araliklar'];
    foreach ($m as [, $ad, $deger]) { $alanlar[$ad] = $deger; }
    dogru(strpos($sayfa, 'Her 1.000 km') !== false, 'zincir örnek aralığı yok');

    $hatali = $alanlar; $hatali['km_zincir'] = '-5';
    $y = $oturum->istek('plan.php', 'POST', $hatali);
    dogru($y['kod'] === 422 && strpos($y['govde'], 'aralık negatif olamaz') !== false, "HTTP {$y['kod']}");

    $alanlar['km_zincir'] = '500';
    $alanlar['csrf'] = $oturum->csrf('plan.php');
    $y = $oturum->istek('plan.php', 'POST', $alanlar);
    dogru(in_array($y['kod'], [302, 303], true), "HTTP {$y['kod']}");
    $sonra = $oturum->istek('plan.php')['govde'];
    dogru(strpos($sonra, 'Her 500 km') !== false && strpos($sonra, '100 km kaldı') !== false, 'zincir durumu yeni aralıkla hesaplanmadı');
});
test('örnek aralıklara dönülebilir', function () use ($oturum) {
    $y = $oturum->istek('plan.php', 'POST', ['csrf' => $oturum->csrf('plan.php'), 'islem' => 'varsayilan']);
    dogru(in_array($y['kod'], [302, 303], true), "HTTP {$y['kod']}");
    dogru(strpos($oturum->istek('plan.php')['govde'], 'Her 1.000 km') !== false, 'örnek aralık geri gelmedi');
});
test('CSRF jetonsuz aralık değişikliği reddedilir', function () use ($oturum) {
    $y = $oturum->istek('plan.php', 'POST', ['islem' => 'varsayilan']);
    dogru($y['kod'] === 403, "HTTP {$y['kod']}");
});
test('bildirim okundu / okunmadı / tümü işaretlenir; bilinmeyen anahtar 404', function () use ($oturum) {
    $sayfa = $oturum->istek('bildirimler.php')['govde'];
    dogru(preg_match('/(\d+) okunmamış, (\d+) bildirim/u', $sayfa, $s) === 1 && (int) $s[2] > 0, 'bildirim özeti yok');
    preg_match_all('/name="anahtar" value="([^"]+)"/', $sayfa, $a);
    $ilk = html_entity_decode($a[1][0]);
    $once = (int) $s[1];
    $sayi = static function () use ($oturum): int {
        preg_match('/(\d+) okunmamış/u', $oturum->istek('bildirimler.php')['govde'], $x);
        return (int) $x[1];
    };
    $oturum->istek('bildirimler.php', 'POST', ['csrf' => $oturum->csrf('bildirimler.php'), 'islem' => 'okundu', 'anahtar' => $ilk]);
    dogru($sayi() === $once - 1, 'okundu sayısı düşmedi');
    $oturum->istek('bildirimler.php', 'POST', ['csrf' => $oturum->csrf('bildirimler.php'), 'islem' => 'okunmadi', 'anahtar' => $ilk]);
    dogru($sayi() === $once, 'okunmadı geri alınmadı');
    $y = $oturum->istek('bildirimler.php', 'POST', ['csrf' => $oturum->csrf('bildirimler.php'), 'islem' => 'okundu', 'anahtar' => 'yok:anahtar']);
    dogru($y['kod'] === 404, "bilinmeyen anahtar HTTP {$y['kod']}");
    $y = $oturum->istek('bildirimler.php', 'POST', ['csrf' => $oturum->csrf('bildirimler.php'), 'islem' => 'sil']);
    dogru($y['kod'] === 400, "bilinmeyen işlem HTTP {$y['kod']}");
    $oturum->istek('bildirimler.php', 'POST', ['csrf' => $oturum->csrf('bildirimler.php'), 'islem' => 'tumu']);
    dogru($sayi() === 0, 'tümü okundu işaretlenmedi');
    foreach (array_unique($a[1]) as $k) {
        $oturum->istek('bildirimler.php', 'POST', ['csrf' => $oturum->csrf('bildirimler.php'), 'islem' => 'okunmadi', 'anahtar' => html_entity_decode($k)]);
    }
    dogru($sayi() === (int) $s[2], 'okunmamış durum geri yüklenmedi');
});
// Katalog yerel dosyadan okunur (test aynı depodan çalışır); demo hesabı DEMO_MODELI'ni kullanır.
// Commons kataloğu ile üretici kataloğu lib/katalog.php içinde birleşir; beklentiler de
// aynı birleşik kataloğa göre kurulur (üretici görselleri yerel önbellekte yoksa yalnızca
// Commons görselleri beklenir).
require_once __DIR__ . '/../lib/katalog.php';
$katalogModelleri = katalog()['modeller'];
const DEMO_MODELI = 'yamaha-mt-07';
test('araç bilgisi doğrulanır (geçersiz yıl 422) ve kaydedilir', function () use ($oturum) {
    $temel = ['islem' => 'arac', 'katalog_id' => DEMO_MODELI, 'marka' => '', 'model' => '', 'plaka' => '35 RDJ 281', 'motor_cc' => '689'];
    $y = $oturum->istek('garaj.php', 'POST', $temel + ['csrf' => $oturum->csrf('garaj.php'), 'yil' => '1800', 'renk' => 'Gri']);
    dogru($y['kod'] === 422 && strpos($y['govde'], 'Model yılı 1950 ile') !== false, "HTTP {$y['kod']}");
    $y = $oturum->istek('garaj.php', 'POST', $temel + ['csrf' => $oturum->csrf('garaj.php'), 'yil' => '2021', 'renk' => 'Test <b>grisi</b>']);
    dogru($y['kod'] === 422 && strpos($y['govde'], 'geçersiz karakterler') !== false, "HTML içeren renk HTTP {$y['kod']}");
    dogru(strpos($y['govde'], '<b>grisi</b>') === false, 'geri gösterilen değer escape edilmemiş');
    $y = $oturum->istek('garaj.php', 'POST', $temel + ['csrf' => $oturum->csrf('garaj.php'), 'yil' => '2021', 'renk' => 'Test grisi']);
    dogru(in_array($y['kod'], [302, 303], true), "HTTP {$y['kod']}");
    dogru(strpos($oturum->istek('garaj.php')['govde'], 'Test grisi') !== false, 'renk kaydedilmedi');
    $oturum->istek('garaj.php', 'POST', $temel + ['csrf' => $oturum->csrf('garaj.php'), 'yil' => '2021', 'renk' => 'Gri']);
});
test('garaj katalog fotoğrafını doğru modelle, atfıyla gösterir; görsel adresi WebP döner', function () use ($oturum, $katalogModelleri) {
    $m = $katalogModelleri[DEMO_MODELI];
    $g = $oturum->istek('garaj.php')['govde'];
    preg_match('#<section class="arac-sahne[^"]*"[\s\S]*?</section>#', $g, $sahne);
    dogru(isset($sahne[0]), 'sahne bölümü yok');
    dogru(strpos($sahne[0], 'src="' . $m['gorsel'] . '"') !== false, 'sahnede demo modelin görseli yok');
    dogru(strpos($sahne[0], htmlspecialchars($m['gorsel_lisans'])) !== false && strpos($sahne[0], 'Wikimedia Commons') !== false, 'atıf yok');
    dogru(strpos($sahne[0], htmlspecialchars($m['gorsel_kaynak'], ENT_QUOTES)) !== false, 'kaynak bağlantısı yok');
    dogru(strpos($sahne[0], htmlspecialchars($m['model'])) !== false, 'model adı yok');
    $anonim = new Istemci($GLOBALS['taban']);
    $r = $anonim->istek($m['gorsel']);
    dogru($r['kod'] === 200 && ($r['basliklar']['content-type'][0] ?? '') === 'image/webp', "görsel HTTP {$r['kod']}");
    dogru(substr($r['govde'], 0, 4) === 'RIFF' && substr($r['govde'], 8, 4) === 'WEBP', 'WebP değil');
});
test('model listesindeki her seçeneğin görseli kendi katalog kaydıyla eşleşir ve sunulur', function () use ($oturum, $katalogModelleri) {
    $g = $oturum->istek('garaj.php')['govde'];
    preg_match_all('#<option value="([a-z0-9-]+)" data-marka="([^"]*)" data-model="([^"]*)"([^>]*)>#', $g, $eslesmeler, PREG_SET_ORDER);
    $gorselli = array_filter($katalogModelleri, fn ($m) => $m['gorsel'] !== null || katalog_surumleri($m) !== []);
    esit(count($katalogModelleri), count($eslesmeler), 'seçenek sayısı katalogla aynı değil');
    $anonim = new Istemci($GLOBALS['taban']);
    $denetlenen = 0;
    foreach ($eslesmeler as [$_, $id, $marka, $model, $ek]) {
        $m = $katalogModelleri[$id] ?? null;
        dogru($m !== null, "katalogda olmayan seçenek: $id");
        esit(htmlspecialchars($m['marka'], ENT_QUOTES), $marka, "$id marka");
        esit(htmlspecialchars($m['model'], ENT_QUOTES), $model, "$id model");
        $var = preg_match('#data-gorsel="([^"]+)"#', $ek, $gm) === 1;
        $ilkSurum = katalog_surumleri($m)[0] ?? null;
        esit($m['gorsel'] !== null || $ilkSurum !== null, $var, "$id görsel varlığı");
        if ($var) {
            // Üretici görseli varsa en yeni sürümün küçük görseli, yoksa Commons fotoğrafı.
            esit($ilkSurum !== null ? ($ilkSurum['gorsel_kucuk'] ?? $ilkSurum['gorsel']) : $m['gorsel_kucuk'], $gm[1], "$id yanlış görsel");
            esit($ilkSurum !== null, strpos($ek, 'data-uretici="1"') !== false, "$id üretici işareti");
            $r = $anonim->istek($gm[1]);
            dogru($r['kod'] === 200 && substr($r['govde'], 8, 4) === 'WEBP', "$id görseli sunulmuyor (HTTP {$r['kod']})");
            $denetlenen++;
        }
    }
    esit(count($gorselli), $denetlenen);
});
test('bilinmeyen katalog kimliği 422; formdaki marka/model katalog seçimini geçersiz kılamaz', function () use ($oturum) {
    $y = $oturum->istek('garaj.php', 'POST', ['csrf' => $oturum->csrf('garaj.php'), 'islem' => 'arac', 'katalog_id' => 'yamaha-yok-boyle', 'marka' => '', 'model' => '']);
    dogru($y['kod'] === 422 && strpos($y['govde'], 'katalogda bulunamadı') !== false, "HTTP {$y['kod']}");
    $y = $oturum->istek('garaj.php', 'POST', ['csrf' => $oturum->csrf('garaj.php'), 'islem' => 'arac', 'katalog_id' => DEMO_MODELI, 'marka' => 'Sahtemarka', 'model' => 'Uydurma', 'yil' => '2021', 'plaka' => '35 RDJ 281', 'renk' => 'Gri', 'motor_cc' => '689']);
    dogru(in_array($y['kod'], [302, 303], true), "HTTP {$y['kod']}");
    $g = $oturum->istek('garaj.php')['govde'];
    dogru(strpos($g, 'Sahtemarka') === false && strpos($g, 'Uydurma') === false, 'form değeri katalog yerine kaydedildi');
});
test('katalogda olmayan motosiklet elle tanımlanır; fotoğraf yoksa boş durum gösterilir', function () use ($oturum) {
    $y = $oturum->istek('garaj.php', 'POST', ['csrf' => $oturum->csrf('garaj.php'), 'islem' => 'arac', 'katalog_id' => '', 'marka' => 'Elle Marka', 'model' => 'Özel 250', 'yil' => '2019', 'plaka' => '35 RDJ 281', 'renk' => 'Gri', 'motor_cc' => '250']);
    dogru(in_array($y['kod'], [302, 303], true), "HTTP {$y['kod']}");
    $g = $oturum->istek('garaj.php')['govde'];
    dogru(strpos($g, 'Özel 250') !== false && strpos($g, 'Elle Marka') !== false, 'elle girilen model yok');
    dogru(strpos($g, 'arac-sahne gorsel-yok') !== false && strpos($g, 'Henüz fotoğraf yok') !== false, 'boş durum yok');
    dogru(strpos($g, 'assets/images/motorcycles/yamaha') === false || strpos($g, 'src="assets/images/motorcycles/yamaha') === false, 'elle modelde katalog görseli gösterildi');
    $oturum->istek('garaj.php', 'POST', ['csrf' => $oturum->csrf('garaj.php'), 'islem' => 'arac', 'katalog_id' => DEMO_MODELI, 'yil' => '2021', 'plaka' => '35 RDJ 281', 'renk' => 'Gri', 'motor_cc' => '689']);
});
// Üretici sürümleri (model yılı · renk). Yerel önbellekte üretici görseli yoksa
// (temiz kopya) uç nokta yine çalışır, yalnızca boş liste döner.
$surumluModel = null;
foreach ($katalogModelleri as $aday) {
    foreach (katalog_surumleri($aday) as $sv) {
        if (is_int($sv['yil'])) {
            $surumluModel = [$aday, $sv];
            break 2;
        }
    }
}
test('katalog-surum.php: oturumsuz 401, POST 405, bilinmeyen/bozuk model 404', function () use ($taban, $oturum) {
    $anonim = new Istemci($taban);
    $y = $anonim->istek('katalog-surum.php?model=' . DEMO_MODELI);
    esit(401, $y['kod'], 'oturumsuz');
    dogru(strpos($y['govde'], 'surumler') === false, 'oturumsuz istekte veri döndü');
    esit(405, $oturum->istek('katalog-surum.php?model=' . DEMO_MODELI, 'POST', ['csrf' => $oturum->csrf('garaj.php')])['kod'], 'POST');
    foreach (['yok-boyle-model', '..%2F..%2Fetc', '', 'BUYUK'] as $id) {
        esit(404, $oturum->istek('katalog-surum.php?model=' . $id)['kod'], "model=$id");
    }
});
test('katalog-surum.php: JSON yanıt yalnızca o modelin, dosyası olan sürümlerini verir', function () use ($oturum, $katalogModelleri, $surumluModel) {
    $y = $oturum->istek('katalog-surum.php?model=' . DEMO_MODELI);
    esit(200, $y['kod']);
    dogru(str_starts_with($y['basliklar']['content-type'][0] ?? '', 'application/json'), 'JSON değil');
    esit('nosniff', $y['basliklar']['x-content-type-options'][0] ?? null, 'nosniff');
    $v = json_decode($y['govde'], true);
    esit(DEMO_MODELI, $v['model'] ?? null);
    dogru(is_array($v['surumler'] ?? null), 'sürüm listesi yok');
    if ($surumluModel === null) {
        echo "      (yerel üretici görseli yok; yalnızca boş liste denetlendi)\n";
        return;
    }
    [$m] = $surumluModel;
    $v = json_decode($oturum->istek('katalog-surum.php?model=' . rawurlencode($m['id']))['govde'], true);
    $beklenen = array_column(katalog_surumleri($m), 'id');
    esit($beklenen, array_column($v['surumler'], 'id'), 'sürüm listesi katalogla aynı değil');
    $anonim = new Istemci($GLOBALS['taban']);
    $ilk = $v['surumler'][0];
    esit(surum_etiketi(katalog_surumleri($m)[0]), $ilk['etiket']);
    $r = $anonim->istek($ilk['gorsel']);
    dogru($r['kod'] === 200 && substr($r['govde'], 8, 4) === 'WEBP', "sürüm görseli sunulmuyor (HTTP {$r['kod']})");
});
test('garaj: sürüm kaydedilir, sahnede aynı yılın üretici görseli ve atfı görünür; yıl çelişkisi 422', function () use ($oturum, $surumluModel) {
    if ($surumluModel === null) {
        echo "      (yerel üretici görseli yok; atlandı)\n";
        return;
    }
    [$m, $sv] = $surumluModel;
    $temel = ['islem' => 'arac', 'katalog_id' => $m['id'], 'plaka' => '35 RDJ 281', 'renk' => '', 'motor_cc' => ''];
    $y = $oturum->istek('garaj.php', 'POST', $temel + ['csrf' => $oturum->csrf('garaj.php'), 'katalog_surum' => $sv['id'], 'yil' => (string) ($sv['yil'] - 3)]);
    dogru($y['kod'] === 422 && strpos($y['govde'], 'model yılına ait') !== false, "yıl çelişkisi HTTP {$y['kod']}");
    $y = $oturum->istek('garaj.php', 'POST', $temel + ['csrf' => $oturum->csrf('garaj.php'), 'katalog_surum' => 'baska-model-2027-siyah', 'yil' => '']);
    esit(422, $y['kod'], 'başka modelin sürümü');
    $y = $oturum->istek('garaj.php', 'POST', $temel + ['csrf' => $oturum->csrf('garaj.php'), 'katalog_surum' => $sv['id'], 'yil' => '']);
    dogru(in_array($y['kod'], [302, 303], true), "HTTP {$y['kod']}");
    $g = $oturum->istek('garaj.php')['govde'];
    preg_match('#<section class="arac-sahne[^"]*"[\s\S]*?</section>#', $g, $sahne);
    dogru(isset($sahne[0]) && strpos($sahne[0], 'arac-sahne gorsel-uretici') !== false, 'üretici sahnesi yok');
    dogru(strpos($sahne[0], 'src="' . $sv['gorsel'] . '"') !== false, 'seçilen sürümün görseli yok');
    dogru(strpos($g, e_test(surum_etiketi($sv))) !== false && strpos($g, 'resmî sitesi') !== false, 'sürüm etiketi veya kaynak yok');
    dogru(preg_match('#<option value="' . preg_quote($sv['id'], '#') . '"[^>]*selected#', $g) === 1, 'sürüm seçili gösterilmiyor');
    dogru(strpos($g, 'value="' . $sv['yil'] . '"') !== false, 'model yılı sürümden doldurulmadı');
    // Kayıtlı yıl başka bir yıla çekilirse (otomatik seçim) o yılın görseli yoksa üretici görseli gösterilmez.
    $y = $oturum->istek('garaj.php', 'POST', $temel + ['csrf' => $oturum->csrf('garaj.php'), 'katalog_surum' => '', 'yil' => '1999']);
    dogru(in_array($y['kod'], [302, 303], true), "HTTP {$y['kod']}");
    $g = $oturum->istek('garaj.php')['govde'];
    dogru(strpos($g, 'arac-sahne gorsel-uretici') === false, 'başka yılın üretici görseli gösterildi');
    $oturum->istek('garaj.php', 'POST', ['csrf' => $oturum->csrf('garaj.php'), 'islem' => 'arac', 'katalog_id' => DEMO_MODELI, 'katalog_surum' => '', 'yil' => '2021', 'plaka' => '35 RDJ 281', 'renk' => 'Gri', 'motor_cc' => '689']);
});
test('görsel kaynakları sayfası herkese açık ve her katalog görselini listeler', function () use ($katalogModelleri) {
    $y = (new Istemci($GLOBALS['taban']))->istek('kaynaklar.php');
    dogru($y['kod'] === 200, "HTTP {$y['kod']}");
    $gorselli = array_filter($katalogModelleri, fn ($m) => $m['gorsel'] !== null);
    esit(count($gorselli), substr_count($y['govde'], 'Commons sayfası'));
    foreach (uretici_kaynaklari()['markalar'] as $k) {
        dogru(strpos($y['govde'], 'href="' . e_test($k['site']) . '"') !== false, $k['marka'] . ' resmî sitesi listelenmemiş');
    }
    dogru(uretici_kaynaklari()['markalar'] === [] || strpos($y['govde'], 'Ducati') !== false, 'erişilemeyen markalar listelenmemiş');
    foreach ($gorselli as $m) {
        dogru(strpos($y['govde'], htmlspecialchars($m['gorsel_kaynak'], ENT_QUOTES)) !== false, $m['id'] . ' kaynağı yok');
    }
});
test('giriş ekranı Blender renderı değil, atıflı katalog fotoğrafı kullanır', function () use ($katalogModelleri) {
    $g = (new Istemci($GLOBALS['taban']))->istek('giris.php')['govde'];
    dogru(strpos($g, 'giris-sahne') !== false && strpos($g, 'assets/img/giris-sahne') === false, 'eski görsel hâlâ kullanılıyor');
    dogru(strpos($g, $katalogModelleri[DEMO_MODELI]['gorsel']) !== false && strpos($g, 'Wikimedia Commons') !== false, 'katalog fotoğrafı veya atıf yok');
});
test('garajda km güncellenir ve km geçmişine eklenir; küçük değer 422', function () use ($oturum) {
    $y = $oturum->istek('garaj.php', 'POST', ['csrf' => $oturum->csrf('garaj.php'), 'islem' => 'km', 'guncel_km' => '100']);
    dogru($y['kod'] === 422 && strpos($y['govde'], 'küçük olamaz') !== false, "HTTP {$y['kod']}");
    $y = $oturum->istek('garaj.php', 'POST', ['csrf' => $oturum->csrf('garaj.php'), 'islem' => 'km', 'guncel_km' => '24360']);
    dogru(in_array($y['kod'], [302, 303], true), "HTTP {$y['kod']}");
    dogru(strpos($oturum->istek('garaj.php')['govde'], '24.360 km') !== false, 'km geçmişinde yeni değer yok');
});

$gecici = sys_get_temp_dir() . '/rodaj-http-' . bin2hex(random_bytes(4));
mkdir($gecici);
$sahte = $gecici . '/sahte.jpg';
file_put_contents($sahte, "<?php echo 'bu bir resim degil'; ?>\n" . str_repeat('A', 2048));
$kucuk = $gecici . '/kucuk.png';
$im = imagecreatetruecolor(40, 30); imagepng($im, $kucuk);
$gercek = $gecici . '/arac.jpg';
$im = imagecreatetruecolor(640, 400);
imagefilledrectangle($im, 0, 0, 640, 400, imagecolorallocate($im, 40, 40, 40));
imagefilledrectangle($im, 100, 150, 540, 300, imagecolorallocate($im, 255, 85, 0));
imagejpeg($im, $gercek, 90);

test('fotoğraf: CSRF jetonsuz yükleme reddedilir', function () use ($oturum, $gercek) {
    $y = $oturum->istek('garaj.php', 'POST', ['islem' => 'foto'], ['foto' => [$gercek, 'image/jpeg', 'arac.jpg']]);
    dogru($y['kod'] === 403, "HTTP {$y['kod']}");
});
test('fotoğraf: sahte uzantılı görüntü olmayan dosya reddedilir (422)', function () use ($oturum, $sahte) {
    $y = $oturum->istek('garaj.php', 'POST', ['csrf' => $oturum->csrf('garaj.php'), 'islem' => 'foto'], ['foto' => [$sahte, 'image/jpeg', 'arac.jpg']]);
    dogru($y['kod'] === 422 && strpos($y['govde'], 'Yalnızca JPEG, PNG veya WebP') !== false, "HTTP {$y['kod']}");
});
test('fotoğraf: çok küçük görüntü reddedilir (422)', function () use ($oturum, $kucuk) {
    $y = $oturum->istek('garaj.php', 'POST', ['csrf' => $oturum->csrf('garaj.php'), 'islem' => 'foto'], ['foto' => [$kucuk, 'image/png', 'kucuk.png']]);
    dogru($y['kod'] === 422 && strpos($y['govde'], 'çok küçük') !== false, "HTTP {$y['kod']}");
});
test('fotoğraf yüklenir, yeniden kodlanır ve yalnızca oturumla sunulur', function () use ($oturum, $gercek) {
    $y = $oturum->istek('garaj.php', 'POST', ['csrf' => $oturum->csrf('garaj.php'), 'islem' => 'foto'], ['foto' => [$gercek, 'image/jpeg', '../../kotu.php.jpg']]);
    dogru(in_array($y['kod'], [302, 303], true), "HTTP {$y['kod']}");
    $g = $oturum->istek('garaj.php')['govde'];
    dogru(preg_match('/foto\.php\?v=([a-f0-9]+)/', $g) === 1, 'garajda fotoğraf bağlantısı yok');
    preg_match('#<section class="arac-sahne[^"]*"[\s\S]*?</section>#', $g, $sahne);
    dogru(strpos($sahne[0] ?? '', 'src="foto.php?v=') !== false && strpos($sahne[0], 'assets/images/motorcycles/') === false, 'kişisel fotoğraf katalog fotoğrafından öncelikli değil');
    dogru(strpos($g, 'kotu.php') === false, 'kullanıcı dosya adı sayfaya yazıldı');
    $f = $oturum->istek('foto.php');
    dogru($f['kod'] === 200 && ($f['basliklar']['content-type'][0] ?? '') === 'image/jpeg', "HTTP {$f['kod']}");
    dogru(strncmp($f['govde'], "\xFF\xD8", 2) === 0, 'JPEG değil');
    dogru(isset($f['basliklar']['x-content-type-options']), 'nosniff yok');
    dogru(stripos(implode(',', $f['basliklar']['cache-control'] ?? []), 'private') !== false, 'Cache-Control private değil');
    dogru(strpos($f['govde'], 'Exif') === false, 'EXIF verisi kalmış');
    $yabanci = new Istemci($GLOBALS['taban']);
    dogru($yabanci->istek('foto.php')['kod'] === 403, 'oturumsuz istemci fotoğrafı aldı');
});
test('fotoğraf kaldırılır; sonra foto.php 404 döner', function () use ($oturum) {
    $y = $oturum->istek('garaj.php', 'POST', ['csrf' => $oturum->csrf('garaj.php'), 'islem' => 'foto_sil']);
    dogru(in_array($y['kod'], [302, 303], true), "HTTP {$y['kod']}");
    dogru($oturum->istek('foto.php')['kod'] === 404, 'fotoğraf hâlâ sunuluyor');
    $g = $oturum->istek('garaj.php')['govde'];
    dogru(strpos($g, 'class="arac-sahne gorsel-katalog"') !== false, 'kaldırınca katalog fotoğrafına dönülmedi');
});
array_map('unlink', glob($gecici . '/*'));
rmdir($gecici);

test('yazdırılabilir rapor araç, km ve kayıt tablosunu içerir', function () use ($oturum) {
    $y = $oturum->istek('rapor.php');
    dogru($y['kod'] === 200, "HTTP {$y['kod']}");
    foreach (['Bakım raporu', '35 RDJ 281', '24.360 km', 'rapor-kayitlar', 'yazdir.css'] as $metin) {
        dogru(strpos($y['govde'], $metin) !== false, "'$metin' bulunamadı");
    }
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
