<?php
/**
 * Rodaj — görünüm yardımcıları: escape, ortak sayfa iskeleti, hata sayfası,
 * ikonlar, durum rozetleri ve bakım formu.
 *
 * İçerik Güvenliği Politikası satır içi stil ve betiğe izin vermez. Bu yüzden
 * konum ve genişlikler CSS ölçek sınıflarıyla (ör. "genislik-37") ya da SVG
 * öznitelikleriyle verilir; hiçbir öğede style="" kullanılmaz.
 */

declare(strict_types=1);

require_once __DIR__ . '/bakim.php';

/** Statik varlık adresi; dosya değişince adres de değişir, böylece tarayıcı önbelleği eski dosyayı kullanmaz. */
function varlik(string $yol): string
{
    $tam = dirname(__DIR__) . '/' . $yol;
    return $yol . (is_file($tam) ? '?v=' . filemtime($tam) : '');
}

/** HTML çıktısı için escape. Kullanıcıdan gelen HER değer bununla basılır. */
function e(?string $metin): string
{
    return htmlspecialchars((string) $metin, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

/** Ortak işaret ve tema rengini izleyen Rodaj logotipi. */
function rodaj_logo(string $sinif, bool $yalnizIsaret = false): string
{
    $isaret = '<img src="' . e(varlik('assets/img/logo/rodaj-apeks.svg')) . '" alt="" width="40" height="24">';
    return '<span class="rodaj-logo ' . e($sinif) . '">' . $isaret . ($yalnizIsaret ? '' : '<b>RODAJ</b>') . '</span>';
}

/** Dekoratif ikon (anlamı yanındaki metin verir). */
function ikon(string $ad, string $sinif = ''): string
{
    return '<svg class="ikon' . ($sinif !== '' ? ' ' . e($sinif) : '') . '" aria-hidden="true" focusable="false"><use href="#rodaj-ikon-' . e($ad) . '"/></svg>';
}

/** Metnin ilk harfini küçültür (sayıyla başlayan metinler değişmez). */
function lcfirst_tr(string $metin): string
{
    $ilk = mb_substr($metin, 0, 1, 'UTF-8');
    $harita = ['I' => 'ı', 'İ' => 'i'];
    return ($harita[$ilk] ?? mb_strtolower($ilk, 'UTF-8')) . mb_substr($metin, 1, null, 'UTF-8');
}

/** 0–1 arası oranı CSS ölçek sınıfına çevirir (0–100). */
function olcek(float $oran): int
{
    return (int) round(max(0.0, min(1.0, $oran)) * 100);
}

/** Kuruşu ondalıksız kısa para metnine çevirir: 42.880 ₺ */
function para_kisa(int $kurus): string
{
    return number_format((int) round($kurus / 100), 0, ',', '.') . ' ₺';
}

/** Durum rozeti: biçim + metin (renk tek başına bilgi taşımaz). */
function durum_rozeti(string $durum, ?string $metin = null): string
{
    return '<span class="durum durum-' . e($durum) . '"><span class="durum-isaret" aria-hidden="true"></span>' . e($metin ?? DURUM_ETIKETLERI[$durum] ?? $durum) . '</span>';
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
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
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
        405 => 'İzin verilmeyen yöntem', 413 => 'Dosya çok büyük', 422 => 'Geçersiz veri', 500 => 'Bir sorun oluştu',
    ];
    sayfa_basi($basliklar[$kod] ?? 'Hata', 'hata', false);
    echo '<section class="hata-kutusu" role="alert">';
    echo '<p class="hata-kodu">' . $kod . '</p>';
    echo '<h1>' . e($basliklar[$kod] ?? 'Hata') . '</h1>';
    echo '<p class="hata-mesaji">' . e($mesaj) . '</p>';
    echo '<p><a class="dugme dugme-birincil" href="index.php">Kontrol merkezine dön</a></p>';
    echo '</section>';
    sayfa_sonu();
    exit;
}

/** Ana menü öğeleri: anahtar => [etiket, adres, ikon] */
function menu_ogeleri(): array
{
    return [
        'merkez'  => ['Merkez', 'index.php', 'merkez'],
        'gecmis'  => ['Geçmiş', 'gecmis.php', 'gecmis'],
        'plan'    => ['Plan', 'plan.php', 'plan'],
        'masraf'  => ['Masraflar', 'masraflar.php', 'masraf'],
        'garaj'   => ['Garaj', 'garaj.php', 'garaj'],
    ];
}

/**
 * Ortak sayfa üst kısmı.
 *
 * @param string     $aktif  Menüde vurgulanacak bölüm (merkez, gecmis, plan, masraf, garaj, ...)
 * @param bool       $menu   Oturum açıkken menü gösterilsin mi
 * @param array|null $baglam uygulama_baglami() sonucu (bildirim sayısı için)
 */
function sayfa_basi(string $baslik, string $aktif = '', bool $menu = true, ?array $baglam = null, string $govdeSinifi = ''): void
{
    guvenlik_basliklari();
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=UTF-8');
    }
    $girisli = function_exists('oturumdaki_kullanici_id') && session_status() === PHP_SESSION_ACTIVE && oturumdaki_kullanici_id() !== null;
    $menuGoster = $menu && $girisli;
    $okunmamis = $baglam['okunmamis'] ?? 0;
    ?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="description" content="Rodaj: motosiklet bakımlarını kilometre ve süreye göre takip eden, masrafları ve bakım geçmişini tek yerde tutan uygulama.">
<meta name="color-scheme" content="dark light">
<meta name="theme-color" content="#101010" media="(prefers-color-scheme: dark)">
<meta name="theme-color" content="#edece7" media="(prefers-color-scheme: light)">
<title><?= e($baslik) ?> · Rodaj</title>
<script src="<?= e(varlik('assets/js/tema.js')) ?>"></script>
<link rel="icon" href="assets/img/logo/rodaj-ikon.png" type="image/png">
<link rel="apple-touch-icon" href="assets/img/logo/rodaj-ikon.png">
<link rel="preload" href="<?= e(varlik('assets/img/logo/rodaj-apeks.svg')) ?>" as="image" type="image/svg+xml">
<link rel="preload" href="assets/fonts/archivo-latin-wdth-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e(varlik('assets/css/rodaj.css')) ?>">
<link rel="stylesheet" href="<?= e(varlik('assets/css/yazdir.css')) ?>" media="print">
<script src="<?= e(varlik('assets/app.js')) ?>" defer></script>
<script src="<?= e(varlik('assets/js/yildizlar.js')) ?>" defer></script>
</head>
<body class="sayfa-<?= e($aktif) ?><?= $menuGoster ? ' menulu' : '' ?><?= $govdeSinifi !== '' ? ' ' . e($govdeSinifi) : '' ?>">
<div hidden aria-hidden="true"><?php
    // Ortak simgeler ilk HTML yanıtıyla birlikte çizilebilir.
    echo str_replace('<symbol id="', '<symbol id="rodaj-ikon-', (string) file_get_contents(__DIR__ . '/../assets/img/ikonlar.svg'));
?></div>
<a class="atla" href="#icerik">İçeriğe geç</a>
<?php if ($aktif !== 'giris'): ?>
<header class="ust-bar">
  <div class="ust-ic">
    <a class="marka" href="<?= $girisli ? 'index.php' : 'giris.php' ?>" aria-label="Rodaj <?= $girisli ? 'kontrol merkezi' : 'giriş sayfası' ?>"><?= rodaj_logo('marka-logo') ?></a>
    <?php if ($menuGoster): ?>
    <nav class="ana-menu" aria-label="Ana menü">
      <?php foreach (menu_ogeleri() as $anahtar => [$etiket, $adres, $ikonAdi]): ?>
      <a href="<?= e($adres) ?>" aria-label="<?= e($etiket) ?>"<?= $aktif === $anahtar ? ' aria-current="page"' : '' ?>><span><?= e($etiket) ?></span><?php if ($aktif === $anahtar): ?><i class="pit-isaret" aria-hidden="true"></i><?php endif; ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="ust-eylemler">
      <a class="dugme dugme-birincil ust-ekle" href="ekle.php"><?= ikon('ekle') ?>Bakım ekle</a>
      <a class="ikon-dugme zil<?= $aktif === 'bildirimler' ? ' etkin' : '' ?>" href="bildirimler.php"<?= $aktif === 'bildirimler' ? ' aria-current="page"' : '' ?>>
        <?= ikon('zil') ?><span class="gorsel-gizli">Bildirimler<?= $okunmamis > 0 ? ', ' . $okunmamis . ' okunmamış' : '' ?></span>
        <?php if ($okunmamis > 0): ?><span class="rozet" aria-hidden="true"><?= $okunmamis > 9 ? '9+' : $okunmamis ?></span><?php endif; ?>
      </a>
      <?= tema_secici() ?>
      <details class="acilir hesap-menu">
        <summary class="ikon-dugme" aria-label="Hesap menüsü"><?= ikon('menu') ?></summary>
        <div class="acilir-panel">
          <p class="acilir-baslik"><?= e((string) ($baglam['kullanici']['ad'] ?? 'Hesabım')) ?></p>
          <a href="garaj.php"><?= ikon('garaj') ?>Garaj</a>
          <a href="takvim.php"><?= ikon('takvim') ?>Bakım takvimi</a>
          <a href="rapor.php"><?= ikon('yazdir') ?>Bakım raporu</a>
          <a href="disa-aktar.php"><?= ikon('indir') ?>CSV indir</a>
          <form method="post" action="giris.php" class="cikis-formu">
            <input type="hidden" name="islem" value="cikis">
            <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
            <button type="submit"><?= ikon('cikis') ?>Çıkış yap</button>
          </form>
        </div>
      </details>
    </div>
    <?php else: ?>
    <div class="ust-eylemler"><?= tema_secici() ?></div>
    <?php endif; ?>
  </div>
</header>
<?php endif; ?>
<?php if ($menuGoster): ?>
<nav class="alt-menu" aria-label="Hızlı gezinme">
  <?php foreach (['merkez', 'gecmis'] as $anahtar): [$etiket, $adres, $ikonAdi] = menu_ogeleri()[$anahtar]; ?>
  <a href="<?= e($adres) ?>" aria-label="<?= e($etiket) ?>"<?= $aktif === $anahtar ? ' aria-current="page"' : '' ?>><?= ikon($ikonAdi) ?><span><?= e($etiket) ?></span></a>
  <?php endforeach; ?>
  <a class="alt-ekle" href="ekle.php"<?= $aktif === 'ekle' ? ' aria-current="page"' : '' ?>><?= ikon('ekle') ?><span>Ekle</span></a>
  <?php foreach (['plan', 'masraf'] as $anahtar): [$etiket, $adres, $ikonAdi] = menu_ogeleri()[$anahtar]; ?>
  <a href="<?= e($adres) ?>" aria-label="<?= e($etiket) ?>"<?= $aktif === $anahtar ? ' aria-current="page"' : '' ?>><?= ikon($ikonAdi) ?><span><?= $anahtar === 'masraf' ? 'Masraf' : e($etiket) ?></span></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>
<main id="icerik" tabindex="-1">
<?php
    toast_alani();
}

/** Açık / koyu / sistem tema seçici. JavaScript gerektirir; yoksa sistem teması geçerlidir. */
function tema_secici(): string
{
    $html = '<details class="acilir tema-menu js-gerekli"><summary class="ikon-dugme" aria-label="Tema seçimi">' . ikon('tema') . '</summary>';
    $html .= '<div class="acilir-panel" role="group" aria-label="Tema"><p class="acilir-baslik">Tema</p>';
    foreach (['sistem' => 'Sistem', 'acik' => 'Açık', 'koyu' => 'Koyu'] as $deger => $etiket) {
        $html .= '<button type="button" data-tema-sec="' . $deger . '" aria-pressed="false"><span class="secim-isaret" aria-hidden="true"></span>' . $etiket . '</button>';
    }
    return $html . '</div></details>';
}

/** Oturumdan gelen bildirimleri toast olarak gösterir. */
function toast_alani(): void
{
    $liste = function_exists('bildirimleri_al') && session_status() === PHP_SESSION_ACTIVE ? bildirimleri_al() : [];
    echo '<div class="toast-alani" data-toast-alani aria-live="polite">';
    foreach ($liste as $b) {
        $rol = $b['tur'] === 'hata' ? 'alert' : 'status';
        $ikonAdi = $b['tur'] === 'basari' ? 'onay' : ($b['tur'] === 'hata' ? 'kapat' : 'zil');
        echo '<div class="toast toast-' . e($b['tur']) . '" role="' . $rol . '" data-toast>';
        echo ikon($ikonAdi, 'toast-ikon') . '<p class="bildirim bildirim-' . e($b['tur']) . '">' . e($b['mesaj']) . '</p>';
        echo '<button type="button" class="toast-kapat js-gerekli" data-toast-kapat aria-label="Bildirimi kapat">' . ikon('kapat') . '</button></div>';
    }
    echo '</div>';
}

function sayfa_sonu(): void
{
    ?>
</main>
<footer class="alt-bilgi">
  <div class="alt-ic">
    <p><?= rodaj_logo('alt-logo', true) ?><span>Rodaj, motosiklet bakım takibi.</span></p>
    <p class="soluk"><?= e(ARALIK_UYARI_METNI) ?> <a href="kaynaklar.php">Görsel kaynakları ve lisanslar</a></p>
  </div>
</footer>
</body>
</html>
<?php
}

/** Bölüm başlığı: başlık + isteğe bağlı açıklama ve eylem HTML'i. */
function bolum_basligi(string $id, string $baslik, string $aciklama = '', string $eylem = '', string $etiket = 'h2'): string
{
    $html = '<div class="bolum-baslik"><div><' . $etiket . ' id="' . e($id) . '">' . e($baslik) . '</' . $etiket . '>';
    if ($aciklama !== '') {
        $html .= '<p class="bolum-aciklama">' . e($aciklama) . '</p>';
    }
    return $html . '</div>' . ($eylem !== '' ? '<div class="bolum-eylem">' . $eylem . '</div>' : '') . '</div>';
}

/** Bakım türü seçenekleri (filtre için). */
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

/** Hata özeti: hatalı alanlara bağlantılar. */
function hata_ozeti(array $hatalar, string $baslik = 'Form kaydedilmedi.'): string
{
    if ($hatalar === []) {
        return '';
    }
    $html = '<div class="form-ozeti" role="alert" tabindex="-1" data-hata-ozeti><p><strong>' . e($baslik) . '</strong> Lütfen aşağıdaki alanları düzeltin.</p><ul>';
    foreach ($hatalar as $alan => $mesaj) {
        $html .= '<li><a href="#' . e($alan === 'tur' ? 'tur-secimi' : $alan) . '">' . e($mesaj) . '</a></li>';
    }
    return $html . '</ul></div>';
}

/**
 * Ekleme ve düzenleme sayfalarının ortak formu.
 *
 * @param array<string, string> $degerler Formda gösterilecek (ham) değerler
 * @param array<string, string> $hatalar  Alan bazında hata mesajları
 */
function bakim_formu(string $eylem, array $degerler, array $hatalar, string $dugmeMetni, ?string $id = null, string $donus = '', string $vazgecAdresi = 'gecmis.php'): void
{
    $d = static function (string $alan) use ($degerler): string {
        return e($degerler[$alan] ?? '');
    };
    ?>
<form method="post" action="<?= e($eylem) ?>" class="bakim-formu" data-dogrula novalidate>
  <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
  <?php if ($id !== null): ?><input type="hidden" name="id" value="<?= e($id) ?>"><?php endif; ?>
  <?php if ($donus !== ''): ?><input type="hidden" name="donus" value="<?= e($donus) ?>"><?php endif; ?>
  <?= hata_ozeti($hatalar) ?>

  <fieldset class="alan tur-secimi" id="tur-secimi" data-radyo-grubu="tur"<?= aria_hata($hatalar, 'tur') ?>>
    <legend>Bakım türü</legend>
    <div class="cip-listesi">
      <?php foreach (bakim_turleri() as $anahtar => $bilgi): ?>
      <label class="cip">
        <input type="radio" name="tur" value="<?= e($anahtar) ?>" required<?= ($degerler['tur'] ?? '') === $anahtar ? ' checked' : '' ?>>
        <span><?= ikon($bilgi['ikon']) ?><?= e($bilgi['etiket']) ?></span>
      </label>
      <?php endforeach; ?>
    </div>
    <?= alan_hatasi($hatalar, 'tur') ?>
  </fieldset>

  <div class="form-izgara">
    <div class="alan">
      <label for="tarih">Tarih</label>
      <input id="tarih" name="tarih" type="date" required min="<?= e(EN_ESKI_TARIH) ?>" max="<?= e(bugun()) ?>" value="<?= $d('tarih') ?>"<?= aria_hata($hatalar, 'tarih') ?>>
      <?= alan_hatasi($hatalar, 'tarih') ?>
    </div>

    <div class="alan">
      <label for="km">Kilometre</label>
      <div class="birimli"><input id="km" name="km" type="number" inputmode="numeric" required min="0" max="<?= KM_UST_SINIR ?>" step="1" value="<?= $d('km') ?>"<?= aria_hata($hatalar, 'km') ?>><span class="birim" aria-hidden="true">km</span></div>
      <?= alan_hatasi($hatalar, 'km') ?>
    </div>

    <div class="alan">
      <label for="ucret">Ücret</label>
      <div class="birimli"><input id="ucret" name="ucret" type="text" inputmode="decimal" required pattern="\d{1,7}([.,]\d{1,2})?" value="<?= $d('ucret') ?>" aria-label="Ücret (₺)"<?= aria_hata($hatalar, 'ucret') ?>><span class="birim" aria-hidden="true">₺</span></div>
      <?= alan_hatasi($hatalar, 'ucret') ?>
    </div>
  </div>

  <div class="alan">
    <label for="not">Not <span class="soluk">(isteğe bağlı)</span></label>
    <textarea id="not" name="not" rows="3" maxlength="<?= NOT_UZUNLUK_SINIR ?>" data-sayac<?= aria_hata($hatalar, 'not') ?>><?= $d('not') ?></textarea>
    <p class="alan-ipucu"><span data-sayac-deger><?= mb_strlen($degerler['not'] ?? '', 'UTF-8') ?></span> / <?= NOT_UZUNLUK_SINIR ?> karakter</p>
    <?= alan_hatasi($hatalar, 'not') ?>
  </div>

  <div class="form-eylemleri">
    <button type="submit" class="dugme dugme-birincil" data-gonder><?= ikon('onay') ?><?= e($dugmeMetni) ?></button>
    <a href="<?= e($vazgecAdresi) ?>" class="dugme dugme-ikincil">Vazgeç</a>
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

/** Silme düğmesi: JavaScript yoksa onay sayfasına gider, varsa onay penceresi açar. */
function silme_baglantisi(array $kayit, string $donus = 'gecmis'): string
{
    $metin = tarih_bicimle($kayit['tarih']) . ' tarihli ' . tur_etiketi($kayit['tur']) . ' kaydı silinsin mi?';
    return '<a class="ikon-dugme tehlike" href="sil.php?id=' . e($kayit['id']) . '&amp;donus=' . e($donus) . '" data-sil="' . e($kayit['id']) . '" data-sil-metin="' . e($metin) . '" data-donus="' . e($donus) . '">'
        . ikon('sil') . '<span class="gorsel-gizli">Sil: ' . e(tur_etiketi($kayit['tur']) . ', ' . tarih_bicimle($kayit['tarih'])) . '</span></a>';
}

/** Ortak silme onay penceresi (JavaScript ile açılır). */
function silme_penceresi(): string
{
    return '<dialog class="pencere" id="sil-penceresi" aria-labelledby="sil-baslik">'
        . '<form method="post" action="sil.php" class="pencere-ic">'
        . '<h2 id="sil-baslik">Kayıt silinsin mi?</h2><p data-sil-aciklama></p><p class="soluk">Bu işlem geri alınamaz.</p>'
        . '<input type="hidden" name="csrf" value="' . e(csrf_jetonu()) . '"><input type="hidden" name="id" value=""><input type="hidden" name="donus" value="">'
        . '<div class="form-eylemleri"><button type="submit" class="dugme dugme-tehlike">' . ikon('sil') . 'Evet, sil</button>'
        . '<button type="button" class="dugme dugme-ikincil" data-pencere-kapat>Vazgeç</button></div></form></dialog>';
}
