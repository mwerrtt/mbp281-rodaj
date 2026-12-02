<?php
/**
 * Rodaj — görünüm yardımcıları: escape, ortak sayfa iskeleti, hata sayfası, form.
 */

declare(strict_types=1);

require_once __DIR__ . '/bakim.php';

/** HTML çıktısı için escape. Kullanıcıdan gelen HER değer bununla basılır. */
function e(?string $metin): string
{
    return htmlspecialchars((string) $metin, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

/**
 * Satır içi logo. SVG dosyası sabit bir yoldan okunur (kullanıcı girdisi yok);
 * metin rengi currentColor olduğu için CSS ile renklendirilebilir.
 */
function logo_svg(string $sinif = '', bool $yalnizIsaret = false): string
{
    static $onbellek = [];
    $dosya = __DIR__ . '/../assets/img/logo/' . ($yalnizIsaret ? 'rodaj-isaret-satir.svg' : 'rodaj-yatay-satir.svg');
    if (!isset($onbellek[$dosya])) {
        $onbellek[$dosya] = trim((string) @file_get_contents($dosya));
    }
    $svg = $onbellek[$dosya];
    if ($svg === '') {
        return '<span class="' . e($sinif) . '">Rodaj</span>';
    }
    // Erişilebilir ad bağlantı tarafından verildiği için SVG dekoratif işaretlenir.
    $svg = str_replace(['role="img" aria-label="Rodaj"', '<title>Rodaj</title>'], ['aria-hidden="true" focusable="false" class="' . e($sinif) . '"', ''], $svg);
    return $svg;
}

/** Metnin ilk harfini küçültür (sayıyla başlayan metinler değişmez). */
function lcfirst_tr(string $metin): string
{
    $ilk = mb_substr($metin, 0, 1, 'UTF-8');
    $harita = ['I' => 'ı', 'İ' => 'i'];
    return ($harita[$ilk] ?? mb_strtolower($ilk, 'UTF-8')) . mb_substr($metin, 1, null, 'UTF-8');
}

/** Tüm sayfalarda gönderilen güvenlik başlıkları. */
function guvenlik_basliklari(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Frame-Options: DENY');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
}

function yonlendir(string $hedef): void
{
    header('Location: ' . $hedef, true, 303);
    exit;
}

/**
 * Hata sayfası gösterir ve betiği sonlandırır.
 */
function hata_sayfasi(int $kod, string $mesaj): void
{
    http_response_code($kod);
    $basliklar = [
        400 => 'Geçersiz istek', 403 => 'Erişim reddedildi', 404 => 'Bulunamadı',
        405 => 'İzin verilmeyen yöntem', 422 => 'Geçersiz veri', 500 => 'Bir sorun oluştu',
    ];
    sayfa_basi($basliklar[$kod] ?? 'Hata', 'hata', false);
    echo '<section class="hata-kutusu" role="alert">';
    echo '<p class="hata-kodu">' . $kod . '</p>';
    echo '<h1>' . e($basliklar[$kod] ?? 'Hata') . '</h1>';
    echo '<p>' . e($mesaj) . '</p>';
    echo '<p><a class="dugme" href="index.php">Bakım paneline dön</a></p>';
    echo '</section>';
    sayfa_sonu();
    exit;
}

/**
 * Ortak sayfa üst kısmı.
 *
 * @param string $aktif  Menüde vurgulanacak sayfa anahtarı
 * @param bool   $menu   Oturum açıkken üst menü gösterilsin mi
 */
function sayfa_basi(string $baslik, string $aktif = '', bool $menu = true): void
{
    guvenlik_basliklari();
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=UTF-8');
    }
    $girisli = function_exists('oturumdaki_kullanici_id') && session_status() === PHP_SESSION_ACTIVE && oturumdaki_kullanici_id() !== null;
    ?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="dark">
<meta name="theme-color" content="#101010">
<title><?= e($baslik) ?> · Rodaj</title>
<link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
<link rel="preload" href="assets/fonts/archivo-latin-wdth-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="assets/css/rodaj.css">
<script src="assets/app.js" defer></script>
</head>
<body class="sayfa-<?= e($aktif) ?>">
<a class="atla" href="#icerik">İçeriğe geç</a>
<header class="ust-bar">
  <a class="marka" href="<?= $girisli ? 'index.php' : 'anasayfa.php' ?>" aria-label="Rodaj <?= $girisli ? 'bakım paneli' : 'ana sayfa' ?>"><?= logo_svg('marka-logo') ?></a>
  <?php if ($menu && $girisli): ?>
  <nav class="ust-menu" aria-label="Ana menü">
    <a href="index.php"<?= $aktif === 'panel' ? ' aria-current="page"' : '' ?>>Panel</a>
    <a href="ekle.php"<?= $aktif === 'ekle' ? ' aria-current="page"' : '' ?>>Bakım ekle</a>
    <a href="anasayfa.php">Tanıtım</a>
    <form method="post" action="giris.php" class="cikis-formu">
      <input type="hidden" name="islem" value="cikis">
      <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
      <button type="submit" class="metin-dugme">Çıkış</button>
    </form>
  </nav>
  <?php elseif ($menu === false && !$girisli && $aktif !== 'giris'): ?>
  <nav class="ust-menu" aria-label="Ana menü"><a href="giris.php">Giriş yap</a></nav>
  <?php endif; ?>
</header>
<main id="icerik" tabindex="-1">
<?php
    if (function_exists('bildirimleri_al') && session_status() === PHP_SESSION_ACTIVE) {
        foreach (bildirimleri_al() as $b) {
            $rol = $b['tur'] === 'hata' ? 'alert' : 'status';
            echo '<p class="bildirim bildirim-' . e($b['tur']) . '" role="' . $rol . '">' . e($b['mesaj']) . '</p>';
        }
    }
}

function sayfa_sonu(): void
{
    ?>
</main>
<footer class="alt-bilgi">
  <p>Rodaj, motosiklet bakım takibi için hazırlanmış bir MBP 281 dönem projesidir.</p>
  <p class="soluk"><?= e(ARALIK_UYARI_METNI) ?></p>
</footer>
</body>
</html>
<?php
}

/** Bakım türü seçenekleri. */
function tur_secenekleri(string $secili, bool $bosSecenek, string $bosEtiket = 'Seçin'): string
{
    $html = $bosSecenek ? '<option value="">' . e($bosEtiket) . '</option>' : '';
    foreach (bakim_turleri() as $anahtar => $bilgi) {
        $html .= '<option value="' . e($anahtar) . '"' . ($anahtar === $secili ? ' selected' : '') . '>' . e($bilgi['etiket']) . '</option>';
    }
    return $html;
}

/** Alan hatası (varsa) için HTML ve aria öznitelikleri. */
function alan_hatasi(array $hatalar, string $alan): string
{
    if (!isset($hatalar[$alan])) {
        return '';
    }
    return '<p class="alan-hatasi" id="hata-' . e($alan) . '">' . e($hatalar[$alan]) . '</p>';
}

function aria_hata(array $hatalar, string $alan): string
{
    return isset($hatalar[$alan]) ? ' aria-invalid="true" aria-describedby="hata-' . e($alan) . '"' : '';
}

/**
 * Ekleme ve düzenleme sayfalarının ortak formu.
 *
 * @param array<string, string> $degerler Formda gösterilecek (ham) değerler
 * @param array<string, string> $hatalar  Alan bazında hata mesajları
 */
function bakim_formu(string $eylem, array $degerler, array $hatalar, string $dugmeMetni, ?string $id = null): void
{
    $d = static function (string $alan) use ($degerler): string {
        return e($degerler[$alan] ?? '');
    };
    ?>
<form method="post" action="<?= e($eylem) ?>" class="bakim-formu" data-dogrula novalidate>
  <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
  <?php if ($id !== null): ?><input type="hidden" name="id" value="<?= e($id) ?>"><?php endif; ?>
  <?php if ($hatalar !== []): ?>
  <div class="form-ozeti" role="alert" tabindex="-1" data-hata-ozeti>
    <p><strong>Form kaydedilmedi.</strong> Lütfen işaretli alanları düzeltin.</p>
  </div>
  <?php endif; ?>

  <div class="alan">
    <label for="tur">Bakım türü</label>
    <select id="tur" name="tur" required<?= aria_hata($hatalar, 'tur') ?>>
      <?= tur_secenekleri($degerler['tur'] ?? '', true) ?>
    </select>
    <?= alan_hatasi($hatalar, 'tur') ?>
  </div>

  <div class="alan">
    <label for="tarih">Tarih</label>
    <input id="tarih" name="tarih" type="date" required min="<?= e(EN_ESKI_TARIH) ?>" max="<?= e(bugun()) ?>" value="<?= $d('tarih') ?>"<?= aria_hata($hatalar, 'tarih') ?>>
    <?= alan_hatasi($hatalar, 'tarih') ?>
  </div>

  <div class="alan">
    <label for="km">Kilometre</label>
    <input id="km" name="km" type="number" inputmode="numeric" required min="0" max="<?= KM_UST_SINIR ?>" step="1" value="<?= $d('km') ?>"<?= aria_hata($hatalar, 'km') ?>>
    <?= alan_hatasi($hatalar, 'km') ?>
  </div>

  <div class="alan">
    <label for="ucret">Ücret (₺)</label>
    <input id="ucret" name="ucret" type="text" inputmode="decimal" required pattern="\d{1,7}([.,]\d{1,2})?" value="<?= $d('ucret') ?>"<?= aria_hata($hatalar, 'ucret') ?>>
    <?= alan_hatasi($hatalar, 'ucret') ?>
  </div>

  <div class="alan alan-genis">
    <label for="not">Not <span class="soluk">(isteğe bağlı, en fazla <?= NOT_UZUNLUK_SINIR ?> karakter)</span></label>
    <textarea id="not" name="not" rows="4" maxlength="<?= NOT_UZUNLUK_SINIR ?>"<?= aria_hata($hatalar, 'not') ?>><?= $d('not') ?></textarea>
    <?= alan_hatasi($hatalar, 'not') ?>
  </div>

  <div class="form-eylemleri">
    <button type="submit" class="dugme dugme-birincil"><?= e($dugmeMetni) ?></button>
    <a href="index.php" class="dugme dugme-ikincil">Vazgeç</a>
  </div>
</form>
<?php
}

/** Kaydedilmiş bir kaydı forma uygun metin değerlere çevirir. */
function kaydi_form_degerine_cevir(array $kayit): array
{
    return [
        'tur'   => $kayit['tur'],
        'tarih' => $kayit['tarih'],
        'km'    => (string) $kayit['km'],
        'ucret' => number_format((float) $kayit['ucret'], 2, ',', ''),
        'not'   => $kayit['not'],
    ];
}

/** Formdan gelen ham değerleri (yalnızca metin olanları) tekrar göstermek için toplar. */
function ham_form_degerleri(array $girdi): array
{
    $sonuc = [];
    foreach (['tur', 'tarih', 'km', 'ucret', 'not'] as $alan) {
        $sonuc[$alan] = isset($girdi[$alan]) && is_string($girdi[$alan]) ? $girdi[$alan] : '';
    }
    return $sonuc;
}
