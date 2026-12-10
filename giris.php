<?php
/**
 * Rodaj — giriş ve çıkış.
 *  GET              : giriş formu
 *  POST islem=giris : e-posta + parola doğrulama (password_verify), oturum açma
 *  POST islem=cikis : oturumu kapatma
 * Her iki POST işlemi de CSRF jetonu ister.
 */

declare(strict_types=1);

require __DIR__ . '/lib/baslat.php';

/** Giriş ekranındaki katalog fotoğrafı (lisanslı Commons görseli). */
const GIRIS_KATALOG_ID = 'yamaha-mt-07';

$hata = null;
$eposta = '';

if (post_istegi_mi()) {
    post_ve_csrf_zorunlu();
    $islem = is_string($_POST['islem'] ?? null) ? $_POST['islem'] : '';

    if ($islem === 'cikis') {
        oturumu_kapat();
        oturum_baslat();
        bildirim_ekle('bilgi', 'Çıkış yapıldı.');
        yonlendir('giris.php');
    }

    if ($islem === 'giris') {
        $eposta = is_string($_POST['eposta'] ?? null) ? trim($_POST['eposta']) : '';
        $parola = is_string($_POST['parola'] ?? null) ? $_POST['parola'] : '';
        $hata = giris_yap($eposta, $parola);
        if ($hata === null) {
            bildirim_ekle('basari', 'Hoş geldiniz.');
            yonlendir('index.php');
        }
        http_response_code(401);
    } else {
        hata_sayfasi(400, 'Bilinmeyen işlem.');
    }
} elseif (oturumdaki_kullanici_id() !== null) {
    yonlendir('index.php');
}

sayfa_basi('Giriş', 'giris', false);
?>
<section class="giris-alani" aria-label="Rodaj'a giriş">
  <div class="giris-sahne">
    <?php $girisGorseli = katalog_bul(GIRIS_KATALOG_ID); if ($girisGorseli !== null && katalog_gorseli_var_mi($girisGorseli)): $girisAtfi = katalog_atfi($girisGorseli); ?>
    <img class="giris-gorsel" src="<?= e($girisGorseli['gorsel']) ?>" srcset="<?= e($girisGorseli['gorsel_kucuk']) ?> 800w, <?= e($girisGorseli['gorsel']) ?> 1600w" sizes="(max-width: 960px) 100vw, 60vw" alt="" width="1600" height="1000" fetchpriority="high" decoding="async">
    <?php endif; ?>
    <p class="giris-slogan">Bakım,<br>kilometresinde<span>.</span></p>
    <ul class="giris-ozellikler">
      <li><?= ikon('merkez') ?><strong>Ne zaman, ne kadar kaldı</strong>Her bakımın kalan kilometresi ve süresi tek bakışta.</li>
      <li><?= ikon('gecmis') ?><strong>Eksiksiz servis defteri</strong>Tarih, kilometre, ücret ve notlarla kronolojik geçmiş.</li>
      <li><?= ikon('masraf') ?><strong>Masraf ne yöne gidiyor</strong>Aylık, yıllık ve kategoriye göre harcama.</li>
    </ul>
    <?php if (isset($girisAtfi) && $girisAtfi !== null): ?>
    <p class="giris-atif">Fotoğraf: <?= e($girisGorseli['marka'] . ' ' . $girisGorseli['model']) ?>, <a href="<?= e($girisAtfi['kaynak']) ?>" rel="noopener" target="_blank"><?= e($girisAtfi['yazar']) ?></a>, <?= e($girisAtfi['lisans']) ?>, Wikimedia Commons</p>
    <?php endif; ?>
  </div>
  <div class="giris-kutu">
    <div class="giris-kutu-ic">
      <div class="giris-baslik">
        <h1>Giriş yap</h1>
        <p>Garajınıza ve bakım planınıza ulaşmak için hesabınızla giriş yapın.</p>
      </div>

      <form method="post" action="giris.php" class="giris-formu" data-dogrula novalidate>
        <input type="hidden" name="islem" value="giris">
        <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
        <?php if ($hata !== null): ?>
          <p class="form-ozeti" role="alert" tabindex="-1" data-hata-ozeti><?= e($hata) ?></p>
        <?php endif; ?>
        <div class="alan">
          <label for="eposta">E-posta</label>
          <input id="eposta" name="eposta" type="email" autocomplete="username" inputmode="email" autocapitalize="none" spellcheck="false" required value="<?= e($eposta) ?>">
        </div>
        <div class="alan">
          <label for="parola">Parola</label>
          <div class="parola-alani">
            <input id="parola" name="parola" type="password" autocomplete="current-password" required>
            <button type="button" class="ikon-dugme parola-goster js-gerekli" data-parola-goster aria-controls="parola" aria-pressed="false"><svg class="ikon" aria-hidden="true" focusable="false" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.75"><path d="M2.5 12s3.5-6.5 9.5-6.5S21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/></g></svg><span class="gorsel-gizli">Parolayı göster</span></button>
          </div>
        </div>
        <button type="submit" class="dugme dugme-birincil" data-gonder>Giriş yap</button>
      </form>

      <aside class="demo-notu" aria-labelledby="demo-baslik">
        <h2 id="demo-baslik">Deneme hesabı</h2>
        <p>Ders sunumu ve test için hazırlanmış, sentetik verili hesap. Gerçek kullanım için güvenli bir parola değildir.</p>
        <dl>
          <dt>E-posta</dt><dd><code>demo@rodaj.test</code></dd>
          <dt>Parola</dt><dd><code>Rodaj2026!</code></dd>
        </dl>
      </aside>
    </div>
  </div>
</section>
<?php
sayfa_sonu();
