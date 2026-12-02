<?php
/**
 * Rodaj — oturum, giriş/çıkış ve CSRF koruması.
 *
 *  - Oturum çerezi HttpOnly ve SameSite=Lax; HTTPS'te Secure.
 *  - Başarılı girişte oturum kimliği yenilenir (session fixation koruması).
 *  - Durum değiştiren her istek POST + CSRF jetonu ister.
 *  - Parola veya hash hiçbir zaman oturuma, çereze ya da tarayıcıya yazılmaz.
 */

declare(strict_types=1);

require_once __DIR__ . '/veri.php';

function https_mi(): bool
{
    return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
}

/** Uygulamanın web yolu (ör. "/rodaj/" veya "/"). Çerez yolu olarak kullanılır. */
function uygulama_yolu(): string
{
    $betik = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/'));
    $dizin = rtrim(dirname($betik), '/');
    return $dizin . '/';
}

function oturum_baslat(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    session_name('RODAJOTURUM');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => uygulama_yolu(),
        'secure'   => https_mi(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrf_jetonu(): string
{
    oturum_baslat();
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_gecerli_mi(): bool
{
    oturum_baslat();
    $gelen = $_POST['csrf'] ?? null;
    return is_string($gelen)
        && isset($_SESSION['csrf'])
        && is_string($_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], $gelen);
}

/** POST isteği değilse 405, CSRF jetonu geçersizse 403 ile durur. */
function post_ve_csrf_zorunlu(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Allow: POST');
        hata_sayfasi(405, 'Bu işlem yalnızca form gönderimiyle yapılabilir.');
    }
    if (!csrf_gecerli_mi()) {
        hata_sayfasi(403, 'Güvenlik doğrulaması başarısız oldu. Sayfayı yenileyip tekrar deneyin.');
    }
}

function post_istegi_mi(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function oturumdaki_kullanici_id(): ?string
{
    oturum_baslat();
    $id = $_SESSION['kullanici_id'] ?? null;
    return is_string($id) && $id !== '' ? $id : null;
}

/**
 * Giriş yapılmamışsa: GET isteğinde giriş sayfasına yönlendirir,
 * diğer isteklerde 403 döndürür. Giriş yapılmışsa kullanıcı kaydını döndürür.
 */
function giris_zorunlu(): array
{
    $id = oturumdaki_kullanici_id();
    $kullanici = $id !== null ? kullanici_bul_id($id) : null;
    if ($kullanici === null) {
        if ($id !== null) {
            oturumu_kapat(); // kullanıcı artık yoksa oturum geçersiz
        }
        if (post_istegi_mi()) {
            hata_sayfasi(403, 'Bu işlem için giriş yapmanız gerekiyor.');
        }
        yonlendir('giris.php');
    }
    return $kullanici;
}

function kullanici_bul_id(string $id): ?array
{
    foreach (veri_oku('kullanicilar')['kullanicilar'] as $k) {
        if (hash_equals($k['id'], $id)) {
            return $k;
        }
    }
    return null;
}

function kullanici_bul_eposta(string $eposta): ?array
{
    $aranan = mb_strtolower(trim($eposta), 'UTF-8');
    foreach (veri_oku('kullanicilar')['kullanicilar'] as $k) {
        if (mb_strtolower($k['eposta'], 'UTF-8') === $aranan) {
            return $k;
        }
    }
    return null;
}

/** Giriş denemesi kilidinde kalan saniye (0 = kilit yok). */
function giris_kilidi_kalan(): int
{
    oturum_baslat();
    $bitis = (int) ($_SESSION['giris_kilit_bitis'] ?? 0);
    return max(0, $bitis - time());
}

/**
 * E-posta ve parolayı doğrular. Başarılıysa oturumu açar.
 *
 * @return string|null Hata mesajı; başarılıysa null
 */
function giris_yap(string $eposta, string $parola): ?string
{
    oturum_baslat();
    if (($kalan = giris_kilidi_kalan()) > 0) {
        return 'Çok fazla hatalı deneme yapıldı. Lütfen ' . $kalan . ' saniye sonra tekrar deneyin.';
    }
    if ($eposta === '' || $parola === '') {
        return 'E-posta ve parola boş bırakılamaz.';
    }

    $kullanici = kullanici_bul_eposta($eposta);
    // Kullanıcı yoksa da sahte bir hash ile doğrulama yapılır; böylece yanıt
    // süresi e-postanın kayıtlı olup olmadığını ele vermez.
    $hash = $kullanici['parola_hash'] ?? '$2y$12$9kAuFO1Ki0XHjQsTs.WaYevF5TvF0nNKWlPHW4BMSWwkR5BhQ5JsG';
    $dogru = password_verify($parola, $hash) && $kullanici !== null;

    if (!$dogru) {
        $_SESSION['giris_hata_sayisi'] = (int) ($_SESSION['giris_hata_sayisi'] ?? 0) + 1;
        if ($_SESSION['giris_hata_sayisi'] >= GIRIS_DENEME_SINIRI) {
            $_SESSION['giris_kilit_bitis'] = time() + GIRIS_KILIT_SANIYE;
            $_SESSION['giris_hata_sayisi'] = 0;
        }
        return 'E-posta veya parola hatalı.';
    }

    // Oturum sabitleme saldırısına karşı kimliği yenile ve eski oturumu sil.
    session_regenerate_id(true);
    $_SESSION = [
        'kullanici_id' => $kullanici['id'],
        'csrf'         => bin2hex(random_bytes(32)),
        'giris_zamani' => time(),
    ];

    if (password_needs_rehash($kullanici['parola_hash'], PASSWORD_DEFAULT, PAROLA_SECENEKLERI)) {
        $yeniHash = password_hash($parola, PASSWORD_DEFAULT, PAROLA_SECENEKLERI);
        try {
            veri_guncelle(['kullanicilar'], static function (array $v) use ($kullanici, $yeniHash): array {
                foreach ($v['kullanicilar']['kullanicilar'] as $i => $k) {
                    if ($k['id'] === $kullanici['id']) {
                        $v['kullanicilar']['kullanicilar'][$i]['parola_hash'] = $yeniHash;
                    }
                }
                return ['kullanicilar' => $v['kullanicilar']];
            });
        } catch (VeriHatasi $hata) {
            error_log('Rodaj: parola hash güncellenemedi: ' . $hata->getMessage());
        }
    }
    return null;
}

/** Oturumu tamamen geçersiz kılar: veriyi siler, çerezi kaldırır, oturumu yok eder. */
function oturumu_kapat(): void
{
    oturum_baslat();
    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 42000,
        'path'     => $p['path'],
        'domain'   => $p['domain'],
        'secure'   => $p['secure'],
        'httponly' => $p['httponly'],
        'samesite' => $p['samesite'] ?? 'Lax',
    ]);
    session_destroy();
}

/** Bir sonraki sayfada bir kez gösterilecek bilgi mesajı. */
function bildirim_ekle(string $tur, string $mesaj): void
{
    oturum_baslat();
    $_SESSION['bildirimler'][] = ['tur' => $tur, 'mesaj' => $mesaj];
}

/** @return list<array{tur: string, mesaj: string}> */
function bildirimleri_al(): array
{
    oturum_baslat();
    $liste = $_SESSION['bildirimler'] ?? [];
    unset($_SESSION['bildirimler']);
    return is_array($liste) ? $liste : [];
}
