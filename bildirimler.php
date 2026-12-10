<?php
/**
 * Rodaj — bildirim merkezi.
 * Bildirimler bakım durumlarından türetilir (geciken ve yaklaşan bakımlar).
 * Kullanıcı kaydında yalnızca "okundu" anahtarları tutulur; durum değişince
 * veya yeni bakım kaydı eklenince yeni (okunmamış) bildirim oluşur.
 *  POST islem=okundu  anahtar=…   tek bildirimi okundu işaretler
 *  POST islem=tumu               hepsini okundu işaretler
 *  POST islem=okunmadi anahtar=… tekrar okunmamış yapar
 */

declare(strict_types=1);

require __DIR__ . '/lib/baslat.php';

$kullanici = giris_zorunlu();

if (post_istegi_mi()) {
    post_ve_csrf_zorunlu();
    $islem = is_string($_POST['islem'] ?? null) ? $_POST['islem'] : '';
    $anahtar = is_string($_POST['anahtar'] ?? null) ? $_POST['anahtar'] : '';
    if (!in_array($islem, ['okundu', 'tumu', 'okunmadi'], true)) {
        hata_sayfasi(400, 'Bilinmeyen işlem.');
    }
    $sonuc = null;
    kullanici_kaydini_guncelle($kullanici['id'], static function (array $k, array $v) use ($islem, $anahtar, &$sonuc): array {
        $baglam = uygulama_baglami($k, $v['bakim']['kayitlar']);
        $gecerliler = array_column($baglam['bildirimler'], 'anahtar');
        // Artık geçerli olmayan eski anahtarlar temizlenir; dosya büyümez.
        $okunan = array_values(array_intersect(okunan_bildirimler($k), $gecerliler));
        if ($islem === 'tumu') {
            $okunan = $gecerliler;
            $sonuc = 'Bütün bildirimler okundu olarak işaretlendi.';
        } elseif (!in_array($anahtar, $gecerliler, true)) {
            $sonuc = false;
        } elseif ($islem === 'okundu') {
            $okunan = array_values(array_unique(array_merge($okunan, [$anahtar])));
            $sonuc = 'Bildirim okundu olarak işaretlendi.';
        } else {
            $okunan = array_values(array_diff($okunan, [$anahtar]));
            $sonuc = 'Bildirim okunmamış olarak işaretlendi.';
        }
        $k['okunan_bildirimler'] = $okunan;
        return $k;
    }, ['bakim']);
    if ($sonuc === false) {
        hata_sayfasi(404, 'Bildirim bulunamadı. Durum bu sırada değişmiş olabilir.');
    }
    bildirim_ekle('basari', $sonuc);
    yonlendir('bildirimler.php');
}

$b = uygulama_baglami($kullanici);
$bildirimler = $b['bildirimler'];

sayfa_basi('Bildirimler', 'bildirimler', true, $b);
?>
<div class="sayfa-baslik">
  <div>
    <h1>Bildirimler</h1>
    <p>Geciken ve yaklaşan bakımlar. Bakımı kaydettiğinizde ilgili bildirim kendiliğinden kalkar.</p>
  </div>
  <?php if ($b['okunmamis'] > 0): ?>
  <form method="post" action="bildirimler.php">
    <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
    <input type="hidden" name="islem" value="tumu">
    <button type="submit" class="dugme"><?= ikon('onay') ?>Tümünü okundu say</button>
  </form>
  <?php endif; ?>
</div>

<?php if ($bildirimler === []): ?>
<div class="bos-durum"><?= ikon('zil') ?><h2>Bildirim yok</h2><p>Geciken veya yaklaşan bakım bulunmuyor. Kilometreyi güncel tuttukça uyarılar burada görünür.</p><a class="dugme" href="index.php">Kontrol merkezine dön</a></div>
<?php else: ?>
<p class="soluk bildirim-ozet"><?= $b['okunmamis'] ?> okunmamış, <?= count($bildirimler) ?> bildirim.</p>
<ul class="bildirim-listesi">
  <?php foreach ($bildirimler as $bildirim): $tur = bakim_turleri()[$bildirim['tur']] ?? ['ikon' => 'anahtar']; ?>
  <li class="<?= $bildirim['okundu'] ? 'okundu' : 'yeni' ?>">
    <span class="satir-ikon"><?= ikon($tur['ikon']) ?></span>
    <div>
      <h3><?php if (!$bildirim['okundu']): ?><span class="yeni-nokta" aria-hidden="true"></span><span class="gorsel-gizli">Yeni: </span><?php endif; ?><?= e($bildirim['baslik']) ?></h3>
      <p><?= durum_rozeti($bildirim['durum']) ?> <?= e($bildirim['mesaj']) ?></p>
    </div>
    <div class="bildirim-islem">
      <a class="dugme dugme-kucuk" href="ekle.php?tur=<?= e(rawurlencode($bildirim['tur'])) ?>&amp;donus=bildirimler"><?= ikon('ekle') ?>Bakımı kaydet</a>
      <form method="post" action="bildirimler.php">
        <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
        <input type="hidden" name="islem" value="<?= $bildirim['okundu'] ? 'okunmadi' : 'okundu' ?>">
        <input type="hidden" name="anahtar" value="<?= e($bildirim['anahtar']) ?>">
        <button type="submit" class="dugme dugme-kucuk dugme-ikincil"><?= $bildirim['okundu'] ? 'Okunmadı say' : 'Okundu say' ?><span class="gorsel-gizli">: <?= e($bildirim['baslik']) ?></span></button>
      </form>
    </div>
  </li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>
<?php
sayfa_sonu();
