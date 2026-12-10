<?php
/**
 * Rodaj — dijital garaj: araç bilgileri, kullanıcı bakım aralıkları,
 * km geçmişi, bildirim okundu bilgisi ve araç fotoğrafı.
 *
 * Bu bilgiler data/kullanicilar.json içindeki kullanıcı kaydında isteğe bağlı
 * alanlar olarak tutulur. Alan yoksa varsayılan değer kullanılır; böylece eski
 * dosyalar dönüştürme gerektirmeden çalışır.
 */

declare(strict_types=1);

require_once __DIR__ . '/ayarlar.php';
require_once __DIR__ . '/veri.php';
require_once __DIR__ . '/dogrulama.php';
require_once __DIR__ . '/katalog.php';

/** Fotoğraf yükleme hatası. Mesajı kullanıcıya gösterilebilir. */
final class FotoHatasi extends RuntimeException
{
}

// -----------------------------------------------------------------------------
// Araç bilgileri
// -----------------------------------------------------------------------------

/** @return array{katalog_id: ?string, katalog_surum: ?string, marka: string, model: string, yil: ?int, plaka: string, renk: string, motor_cc: ?int, foto: ?string} */
function arac_bilgisi(array $kullanici): array
{
    $arac = is_array($kullanici['arac'] ?? null) ? $kullanici['arac'] : [];
    return [
        'katalog_id' => is_string($arac['katalog_id'] ?? null) && katalog_kimligi_gecerli_mi($arac['katalog_id']) ? $arac['katalog_id'] : null,
        'katalog_surum' => is_string($arac['katalog_surum'] ?? null) && surum_kimligi_gecerli_mi($arac['katalog_surum']) ? $arac['katalog_surum'] : null,
        'marka'    => is_string($arac['marka'] ?? null) ? $arac['marka'] : '',
        'model'    => is_string($arac['model'] ?? null) ? $arac['model'] : '',
        'yil'      => is_int($arac['yil'] ?? null) ? $arac['yil'] : null,
        'plaka'    => is_string($arac['plaka'] ?? null) ? $arac['plaka'] : '',
        'renk'     => is_string($arac['renk'] ?? null) ? $arac['renk'] : '',
        'motor_cc' => is_int($arac['motor_cc'] ?? null) ? $arac['motor_cc'] : null,
        'foto'     => is_string($arac['foto'] ?? null) && foto_adi_gecerli_mi($arac['foto']) ? $arac['foto'] : null,
    ];
}

/** "Marka Model" ya da boşsa "Motosikletim". */
function arac_adi(array $arac): string
{
    $ad = trim($arac['marka'] . ' ' . $arac['model']);
    return $ad !== '' ? $ad : 'Motosikletim';
}

/**
 * Araç bilgisi formunu doğrular. Bütün alanlar isteğe bağlıdır.
 *
 * katalog_id doluysa marka ve model katalogdan alınır (formdaki marka/model
 * yok sayılır); motor hacmi boş bırakılmışsa katalogdaki değer kullanılır.
 * katalog_id boşsa kullanıcı motosikletini marka ve model yazarak tanımlar.
 *
 * @return array{0: ?array, 1: array<string, string>}
 */
function arac_formunu_dogrula(array $girdi): array
{
    $hatalar = [];
    $temiz = [];
    $metinler = ['marka' => ['Marka', 40], 'model' => ['Model', 60], 'renk' => ['Renk', 30]];
    foreach ($metinler as $alan => [$etiket, $sinir]) {
        $deger = alan_metni($girdi, $alan);
        if ($deger === null) {
            $hatalar[$alan] = $etiket . ' için geçersiz veri tipi gönderildi.';
        } elseif (preg_match('/[\x00-\x1F\x7F<>]/u', $deger)) {
            $hatalar[$alan] = $etiket . ' geçersiz karakterler içeriyor.';
        } elseif (mb_strlen($deger, 'UTF-8') > $sinir) {
            $hatalar[$alan] = $etiket . ' en fazla ' . $sinir . ' karakter olabilir.';
        } else {
            $temiz[$alan] = $deger;
        }
    }

    $plaka = alan_metni($girdi, 'plaka');
    if ($plaka === null) {
        $hatalar['plaka'] = 'Plaka için geçersiz veri tipi gönderildi.';
    } else {
        $plaka = preg_replace('/\s+/u', ' ', mb_strtoupper(strtr($plaka, ['i' => 'İ', 'ı' => 'I']), 'UTF-8'));
        if ($plaka !== '' && !preg_match('/^[0-9A-ZÇĞİÖŞÜ ]{2,15}$/u', (string) $plaka)) {
            $hatalar['plaka'] = 'Plaka yalnızca harf, rakam ve boşluk içerebilir (ör. 35 ABC 123).';
        } else {
            $temiz['plaka'] = (string) $plaka;
        }
    }

    $ustYil = (int) date('Y') + 1;
    foreach (['yil' => ['Model yılı', 1950, $ustYil], 'motor_cc' => ['Motor hacmi', 50, 3000]] as $alan => [$etiket, $alt, $ust]) {
        $deger = alan_metni($girdi, $alan);
        if ($deger === null) {
            $hatalar[$alan] = $etiket . ' için geçersiz veri tipi gönderildi.';
        } elseif ($deger === '') {
            $temiz[$alan] = null;
        } elseif (!preg_match('/^\d{1,4}$/', $deger) || (int) $deger < $alt || (int) $deger > $ust) {
            $hatalar[$alan] = $etiket . ' ' . $alt . ' ile ' . $ust . ' arasında bir tam sayı olmalıdır.';
        } else {
            $temiz[$alan] = (int) $deger;
        }
    }

    $katalogId = alan_metni($girdi, 'katalog_id');
    $temiz['katalog_id'] = null;
    if ($katalogId === null) {
        $hatalar['katalog_id'] = 'Model için geçersiz veri tipi gönderildi.';
    } elseif ($katalogId !== '') {
        $m = katalog_kimligi_gecerli_mi($katalogId) ? katalog_bul($katalogId) : null;
        if ($m === null) {
            $hatalar['katalog_id'] = 'Seçilen model katalogda bulunamadı. Listeden bir model seçin ya da "Katalogda yok" seçeneğiyle elle girin.';
        } else {
            $temiz['katalog_id'] = $m['id'];
            $temiz['marka'] = $m['marka'];
            $temiz['model'] = $m['model'];
            unset($hatalar['marka'], $hatalar['model']);
            if (!isset($hatalar['motor_cc']) && ($temiz['motor_cc'] ?? null) === null && is_int($m['motor_cc'] ?? null)) {
                $temiz['motor_cc'] = $m['motor_cc'];
            }
        }
    }

    // Üretici sürümü (model yılı · renk). Yalnızca seçili modelin sürümlerinden biri olabilir;
    // model yılı girilmişse sürüm aynı yıla ait olmalıdır, böylece başka neslin görseli seçilemez.
    $surum = alan_metni($girdi, 'katalog_surum');
    $temiz['katalog_surum'] = null;
    if ($surum === null) {
        $hatalar['katalog_surum'] = 'Model yılı ve renk seçimi için geçersiz veri tipi gönderildi.';
    } elseif ($surum !== '') {
        $s = null;
        if ($temiz['katalog_id'] !== null && surum_kimligi_gecerli_mi($surum)) {
            foreach (katalog_bul($temiz['katalog_id'])['surumler'] ?? [] as $aday) {
                if (($aday['id'] ?? null) === $surum) {
                    $s = $aday;
                    break;
                }
            }
        }
        if ($s === null) {
            $hatalar['katalog_surum'] = $temiz['katalog_id'] === null
                ? 'Model yılı ve renk seçimi için önce katalogdan bir model seçin.'
                : 'Seçilen model yılı ve renk bu modele ait değil. Listeden yeniden seçin.';
        } else {
            $sYil = is_int($s['yil'] ?? null) ? $s['yil'] : null;
            if (!isset($hatalar['yil']) && ($temiz['yil'] ?? null) !== null && $sYil !== null && $temiz['yil'] !== $sYil) {
                $hatalar['katalog_surum'] = 'Seçilen görsel ' . $sYil . ' model yılına ait, girdiğiniz model yılı ' . $temiz['yil'] . '. Aynı yılın görselini seçin ya da görsel seçimini boş bırakın.';
            } else {
                $temiz['katalog_surum'] = $surum;
                if (!isset($hatalar['yil']) && ($temiz['yil'] ?? null) === null && $sYil !== null) {
                    $temiz['yil'] = $sYil;
                }
                if (!isset($hatalar['renk']) && ($temiz['renk'] ?? '') === '' && is_string($s['renk'] ?? null)) {
                    $temiz['renk'] = mb_substr($s['renk'], 0, 30, 'UTF-8');
                }
            }
        }
    }

    return $hatalar === [] ? [$temiz, []] : [null, $hatalar];
}

// -----------------------------------------------------------------------------
// Kullanıcının bakım aralıkları
// -----------------------------------------------------------------------------

/**
 * Varsayılan aralıklar + kullanıcının kaydettiği değerler.
 *
 * @return array<string, array{km: ?int, ay: ?int, ozel: bool}>
 */
function kullanici_araliklari(array $kullanici): array
{
    $kayitli = is_array($kullanici['araliklar'] ?? null) ? $kullanici['araliklar'] : [];
    $sonuc = [];
    foreach (bakim_turleri() as $tur => $bilgi) {
        $km = $bilgi['aralik_km'];
        $ay = $bilgi['aralik_ay'];
        $ozel = false;
        if ($km !== null && isset($kayitli[$tur]) && is_array($kayitli[$tur])) {
            if (is_int($kayitli[$tur]['km'] ?? null)) {
                $km = $kayitli[$tur]['km'];
                $ozel = $ozel || $km !== $bilgi['aralik_km'];
            }
            if (array_key_exists('ay', $kayitli[$tur]) && ($kayitli[$tur]['ay'] === null || is_int($kayitli[$tur]['ay']))) {
                $ay = $kayitli[$tur]['ay'];
                $ozel = $ozel || $ay !== $bilgi['aralik_ay'];
            }
        }
        $sonuc[$tur] = ['km' => $km, 'ay' => $ay, 'ozel' => $ozel];
    }
    return $sonuc;
}

/**
 * Aralık formunu doğrular: her tür için km_<tur> (zorunlu) ve ay_<tur> (boş = süre kuralı yok).
 *
 * @return array{0: ?array<string, array{km: int, ay: ?int}>, 1: array<string, string>}
 */
function aralik_formunu_dogrula(array $girdi): array
{
    $hatalar = [];
    $temiz = [];
    foreach (bakim_turleri() as $tur => $bilgi) {
        if ($bilgi['aralik_km'] === null) {
            continue;
        }
        $km = alan_metni($girdi, 'km_' . $tur);
        if ($km === null || $km === '') {
            $hatalar['km_' . $tur] = $bilgi['etiket'] . ': kilometre aralığı boş bırakılamaz.';
        } elseif (preg_match('/^-\s*\d/', $km)) {
            $hatalar['km_' . $tur] = $bilgi['etiket'] . ': aralık negatif olamaz.';
        } elseif (!preg_match('/^\d{1,6}$/', $km) || (int) $km < ARALIK_KM_ALT || (int) $km > ARALIK_KM_UST) {
            $hatalar['km_' . $tur] = $bilgi['etiket'] . ': aralık ' . number_format(ARALIK_KM_ALT, 0, ',', '.') . ' ile ' . number_format(ARALIK_KM_UST, 0, ',', '.') . ' km arasında bir tam sayı olmalıdır.';
        }
        $ay = alan_metni($girdi, 'ay_' . $tur);
        if ($ay === null) {
            $hatalar['ay_' . $tur] = $bilgi['etiket'] . ': süre için geçersiz veri tipi gönderildi.';
        } elseif ($ay !== '' && (!preg_match('/^\d{1,3}$/', $ay) || (int) $ay < 1 || (int) $ay > ARALIK_AY_UST)) {
            $hatalar['ay_' . $tur] = $bilgi['etiket'] . ': süre 1 ile ' . ARALIK_AY_UST . ' ay arasında olmalı ya da boş bırakılmalıdır.';
        }
        if (!isset($hatalar['km_' . $tur]) && !isset($hatalar['ay_' . $tur])) {
            $temiz[$tur] = ['km' => (int) $km, 'ay' => $ay === '' ? null : (int) $ay];
        }
    }
    return $hatalar === [] ? [$temiz, []] : [null, $hatalar];
}

/** Varsayılan aralıklar (Bakım planı sayfasındaki "varsayılana dön" için). */
function varsayilan_araliklar(): array
{
    $sonuc = [];
    foreach (bakim_turleri() as $tur => $bilgi) {
        if ($bilgi['aralik_km'] !== null) {
            $sonuc[$tur] = ['km' => $bilgi['aralik_km'], 'ay' => $bilgi['aralik_ay']];
        }
    }
    return $sonuc;
}

// -----------------------------------------------------------------------------
// km geçmişi
// -----------------------------------------------------------------------------

/** @return list<array{tarih: string, km: int}> */
function km_gecmisi(array $kullanici): array
{
    $liste = [];
    foreach (is_array($kullanici['km_gecmisi'] ?? null) ? $kullanici['km_gecmisi'] : [] as $g) {
        if (is_array($g) && is_string($g['tarih'] ?? null) && is_int($g['km'] ?? null)) {
            $liste[] = ['tarih' => $g['tarih'], 'km' => $g['km']];
        }
    }
    usort($liste, static fn(array $a, array $b): int => [$a['tarih'], $a['km']] <=> [$b['tarih'], $b['km']]);
    return $liste;
}

/**
 * Aynı gün için tek kayıt tutar (son değer geçerli), en fazla KM_GECMISI_SINIR kayıt.
 *
 * @return list<array{tarih: string, km: int}>
 */
function km_gecmisine_ekle(array $gecmis, string $tarih, int $km): array
{
    $gecmis = array_values(array_filter($gecmis, static fn(array $g): bool => $g['tarih'] !== $tarih));
    $gecmis[] = ['tarih' => $tarih, 'km' => $km];
    usort($gecmis, static fn(array $a, array $b): int => [$a['tarih'], $a['km']] <=> [$b['tarih'], $b['km']]);
    return array_slice($gecmis, -KM_GECMISI_SINIR);
}

/** @return string[] */
function okunan_bildirimler(array $kullanici): array
{
    $liste = is_array($kullanici['okunan_bildirimler'] ?? null) ? $kullanici['okunan_bildirimler'] : [];
    return array_values(array_filter($liste, 'is_string'));
}

/**
 * Kullanıcı kaydını güncelleyen yardımcı: $degistir, kullanıcı kaydını alıp yenisini döndürür.
 * Kayıt bulunamazsa DomainException.
 */
function kullanici_kaydini_guncelle(string $kullaniciId, callable $degistir, array $ekDosyalar = []): array
{
    return veri_guncelle(array_merge(['kullanicilar'], $ekDosyalar), static function (array $v) use ($kullaniciId, $degistir): array {
        foreach ($v['kullanicilar']['kullanicilar'] as $i => $k) {
            if ($k['id'] === $kullaniciId) {
                $v['kullanicilar']['kullanicilar'][$i] = $degistir($k, $v);
                return ['kullanicilar' => $v['kullanicilar']];
            }
        }
        throw new DomainException('Kullanıcı bulunamadı.');
    });
}

// -----------------------------------------------------------------------------
// Araç fotoğrafı
// -----------------------------------------------------------------------------

/** Sunucunun ürettiği dosya adı biçimi: <kullanıcı id>-<rastgele>.jpg */
function foto_adi_gecerli_mi(string $ad): bool
{
    return (bool) preg_match('/^[a-f0-9]{16}-[a-f0-9]{16}\.jpg$/', $ad);
}

function foto_yolu(string $ad): ?string
{
    if (!foto_adi_gecerli_mi($ad)) {
        return null;
    }
    return foto_dizini() . DIRECTORY_SEPARATOR . $ad;
}

/** PHP yükleme hata kodunun Türkçe karşılığı. */
function yukleme_hatasi_mesaji(int $kod): string
{
    switch ($kod) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'Fotoğraf sunucunun izin verdiği boyuttan büyük (' . ini_get('upload_max_filesize') . '). Daha küçük bir fotoğraf seçin.';
        case UPLOAD_ERR_PARTIAL:
            return 'Fotoğraf eksik yüklendi. Lütfen tekrar deneyin.';
        case UPLOAD_ERR_NO_FILE:
            return 'Yüklenecek bir fotoğraf seçin.';
        default:
            return 'Fotoğraf yüklenemedi (sunucu hatası ' . $kod . ').';
    }
}

/**
 * Yüklenen dosyayı doğrular, yeniden kodlar ve foto klasörüne kaydeder.
 * Yalnızca JPEG, PNG ve (sunucu destekliyorsa) WebP kabul edilir. Dosya türü
 * uzantıdan değil içerikten belirlenir. Görüntü GD ile yeniden çizildiği için
 * EXIF/GPS bilgisi ve görüntüye gizlenmiş veri kaydedilmez.
 *
 * @param array<string, mixed> $dosya $_FILES['foto']
 * @return string Kaydedilen dosya adı
 */
function foto_kaydet($dosya, string $kullaniciId, bool $yuklemeDenetimi = true): string
{
    if (!is_array($dosya) || !isset($dosya['error'], $dosya['tmp_name'], $dosya['size']) || is_array($dosya['error'])) {
        throw new FotoHatasi('Geçersiz dosya yüklemesi.');
    }
    if ((int) $dosya['error'] !== UPLOAD_ERR_OK) {
        throw new FotoHatasi(yukleme_hatasi_mesaji((int) $dosya['error']));
    }
    $gecici = (string) $dosya['tmp_name'];
    if ($yuklemeDenetimi && !is_uploaded_file($gecici)) {
        throw new FotoHatasi('Geçersiz dosya yüklemesi.');
    }
    $boyut = (int) $dosya['size'];
    if ($boyut <= 0 || $boyut > FOTO_UST_BAYT || filesize($gecici) > FOTO_UST_BAYT) {
        throw new FotoHatasi('Fotoğraf en fazla ' . (int) (FOTO_UST_BAYT / 1024 / 1024) . ' MB olabilir.');
    }
    if (!function_exists('imagecreatetruecolor')) {
        throw new FotoHatasi('Sunucuda görüntü işleme (GD) eklentisi yok; fotoğraf kaydedilemiyor.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($gecici);
    $bilgi = @getimagesize($gecici);
    $izinli = ['image/jpeg' => IMAGETYPE_JPEG, 'image/png' => IMAGETYPE_PNG, 'image/webp' => IMAGETYPE_WEBP];
    if (!isset($izinli[$mime]) || $bilgi === false || $bilgi[2] !== $izinli[$mime]) {
        throw new FotoHatasi('Yalnızca JPEG, PNG veya WebP biçimindeki fotoğraflar yüklenebilir.');
    }
    [$genislik, $yukseklik] = $bilgi;
    if ($genislik < 200 || $yukseklik < 150) {
        throw new FotoHatasi('Fotoğraf çok küçük; en az 200 × 150 piksel olmalıdır.');
    }
    if ($genislik * $yukseklik > FOTO_UST_PIKSEL) {
        throw new FotoHatasi('Fotoğrafın çözünürlüğü çok yüksek; en fazla 40 megapiksel olabilir.');
    }
    if ($mime === 'image/webp' && !function_exists('imagecreatefromwebp')) {
        throw new FotoHatasi('Bu sunucu WebP biçimini desteklemiyor. Lütfen JPEG veya PNG yükleyin.');
    }

    $eskiSinir = ini_get('memory_limit');
    @ini_set('memory_limit', '384M');
    try {
        $kaynak = $mime === 'image/jpeg' ? @imagecreatefromjpeg($gecici)
            : ($mime === 'image/png' ? @imagecreatefrompng($gecici) : @imagecreatefromwebp($gecici));
        if ($kaynak === false) {
            throw new FotoHatasi('Fotoğraf okunamadı; dosya bozuk olabilir.');
        }

        // Telefon fotoğraflarındaki yön bilgisini uygula (EXIF Orientation).
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($gecici);
            $yon = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
            $aci = [3 => 180, 6 => -90, 8 => 90][$yon] ?? 0;
            if ($aci !== 0) {
                $donmus = imagerotate($kaynak, $aci, 0);
                if ($donmus !== false) {
                    $kaynak = $donmus;
                }
            }
        }

        $g = imagesx($kaynak);
        $y = imagesy($kaynak);
        $oran = min(1, FOTO_UZUN_KENAR / max($g, $y));
        $yeniG = max(1, (int) round($g * $oran));
        $yeniY = max(1, (int) round($y * $oran));
        $hedef = imagecreatetruecolor($yeniG, $yeniY);
        $zemin = imagecolorallocate($hedef, 16, 16, 16); // saydam PNG'ler karbon zemine oturur
        imagefilledrectangle($hedef, 0, 0, $yeniG, $yeniY, $zemin);
        imagecopyresampled($hedef, $kaynak, 0, 0, 0, 0, $yeniG, $yeniY, $g, $y);

        $dizin = foto_dizini();
        if (!is_dir($dizin) && !@mkdir($dizin, 0775, true) && !is_dir($dizin)) {
            throw new FotoHatasi('Fotoğraf klasörü oluşturulamadı. "data" klasörünün yazma iznini kontrol edin.');
        }
        $ad = $kullaniciId . '-' . bin2hex(random_bytes(8)) . '.jpg';
        $geciciHedef = $dizin . DIRECTORY_SEPARATOR . '.yukleme-' . bin2hex(random_bytes(6));
        imageinterlace($hedef, true);
        $yazildi = imagejpeg($hedef, $geciciHedef, FOTO_KALITE);
        if (!$yazildi || !@rename($geciciHedef, $dizin . DIRECTORY_SEPARATOR . $ad)) {
            @unlink($geciciHedef);
            throw new FotoHatasi('Fotoğraf kaydedilemedi. "data" klasörünün yazma iznini kontrol edin.');
        }
        @chmod($dizin . DIRECTORY_SEPARATOR . $ad, 0664);
        return $ad;
    } finally {
        @ini_set('memory_limit', (string) $eskiSinir);
    }
}

/** Fotoğraf dosyasını siler (yalnızca geçerli adlar; yol kabul edilmez). */
function foto_sil(?string $ad): void
{
    if ($ad === null) {
        return;
    }
    $yol = foto_yolu($ad);
    if ($yol !== null && is_file($yol)) {
        @unlink($yol);
    }
}
