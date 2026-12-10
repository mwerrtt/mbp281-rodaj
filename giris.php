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
    <img class="giris-apeks" src="<?= e(varlik('assets/img/logo/rodaj-apeks-vitrin.svg')) ?>" width="302" height="212" alt="">
    <div class="giris-imza"><b>RODAJ</b><span>Motosiklet bakım takibi</span></div>
  </div>
  <div class="giris-kutu">
    <div class="giris-kutu-ic">
      <div class="giris-baslik">
        <div class="giris-baslik-satiri"><h1>Garajına gir<span>.</span></h1><?= tema_secici() ?></div>
        <p>Bakım planın, servis geçmişin ve masrafların burada.</p>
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
        <button type="submit" class="dugme dugme-birincil" data-gonder>Giriş yap <span aria-hidden="true">→</span></button>
      </form>

      <details class="demo-notu">
        <summary>Deneme hesabıyla keşfet</summary>
        <p>Örnek verilerle giriş yapmak için bu hesabı kullanabilirsin.</p>
        <dl>
          <dt>E-posta</dt><dd><code>demo@rodaj.test</code></dd>
          <dt>Parola</dt><dd><code>Rodaj2026!</code></dd>
        </dl>
      </details>
    </div>
  </div>
</section>
<?php
sayfa_sonu();
