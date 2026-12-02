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
<section class="giris-alani">
  <div class="giris-sahne">
    <p class="giris-slogan">Bakım,<br>kilometresinde.</p>
  </div>
  <div class="giris-kutu">
  <div class="giris-baslik">
    <h1>Giriş yap</h1>
    <p class="soluk">Bakım kayıtlarınızı ve yaklaşan bakımları görmek için giriş yapın.</p>
  </div>

  <form method="post" action="giris.php" class="giris-formu" data-dogrula novalidate>
    <input type="hidden" name="islem" value="giris">
    <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
    <?php if ($hata !== null): ?>
      <p class="form-ozeti" role="alert"><?= e($hata) ?></p>
    <?php endif; ?>
    <div class="alan">
      <label for="eposta">E-posta</label>
      <input id="eposta" name="eposta" type="email" autocomplete="username" required value="<?= e($eposta) ?>">
    </div>
    <div class="alan">
      <label for="parola">Parola</label>
      <input id="parola" name="parola" type="password" autocomplete="current-password" required>
    </div>
    <div class="form-eylemleri">
      <button type="submit" class="dugme dugme-birincil">Giriş yap</button>
    </div>
  </form>

  <aside class="demo-notu" aria-labelledby="demo-baslik">
    <h2 id="demo-baslik">Deneme hesabı</h2>
    <p>Yalnızca sunum ve test için hazırlanmış sentetik hesap.</p>
    <dl>
      <dt>E-posta</dt><dd><code>demo@rodaj.test</code></dd>
      <dt>Parola</dt><dd><code>Rodaj2026!</code></dd>
    </dl>
  </aside>
  </div>
</section>
<?php
sayfa_sonu();
