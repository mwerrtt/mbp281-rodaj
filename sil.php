<?php
/**
 * Rodaj — bakım kaydı silme.
 *  GET  ?id=… : JavaScript kapalıyken kullanılan onay sayfası (silme yapmaz)
 *  POST       : id + CSRF ile kaydı siler
 */

declare(strict_types=1);

require __DIR__ . '/lib/baslat.php';

$kullanici = giris_zorunlu();
$donus = is_string($_POST['donus'] ?? null) ? $_POST['donus'] : (is_string($_GET['donus'] ?? null) ? $_GET['donus'] : '');
$donusAdresi = donus_adresi($donus);

$id = post_istegi_mi() ? ($_POST['id'] ?? '') : ($_GET['id'] ?? '');
if (!is_string($id) || !kimlik_gecerli_mi($id)) {
    hata_sayfasi(404, 'Silinecek bakım kaydı bulunamadı.');
}

if (post_istegi_mi()) {
    post_ve_csrf_zorunlu();
    $silinen = null;
    try {
        veri_guncelle(['bakim'], static function (array $v) use ($id, $kullanici, &$silinen): array {
            foreach ($v['bakim']['kayitlar'] as $i => $k) {
                if ($k['id'] === $id && $k['kullanici_id'] === $kullanici['id']) {
                    $silinen = $k;
                    array_splice($v['bakim']['kayitlar'], $i, 1);
                    return ['bakim' => $v['bakim']];
                }
            }
            throw new DomainException('Kayıt bulunamadı.');
        });
    } catch (DomainException $hata) {
        hata_sayfasi(404, 'Silinecek bakım kaydı bulunamadı.');
    }
    bildirim_ekle('basari', tarih_bicimle($silinen['tarih']) . ' tarihli ' . tur_etiketi($silinen['tur']) . ' kaydı silindi.');
    yonlendir($donusAdresi);
}

$kayit = null;
foreach (veri_oku('bakim')['kayitlar'] as $k) {
    if ($k['id'] === $id && $k['kullanici_id'] === $kullanici['id']) {
        $kayit = $k;
        break;
    }
}
if ($kayit === null) {
    hata_sayfasi(404, 'Silinecek bakım kaydı bulunamadı.');
}

sayfa_basi('Kaydı sil', 'sil', true, uygulama_baglami($kullanici));
?>
<section class="form-sayfasi" aria-labelledby="form-baslik">
  <h1 id="form-baslik">Bu kayıt silinsin mi?</h1>
  <dl class="kayit-ozeti">
    <dt>Tür</dt><dd><?= e(tur_etiketi($kayit['tur'])) ?></dd>
    <dt>Tarih</dt><dd><?= e(tarih_bicimle($kayit['tarih'])) ?></dd>
    <dt>Kilometre</dt><dd><?= e(km_bicimle($kayit['km'])) ?></dd>
    <dt>Ücret</dt><dd><?= e(para_bicimle((int) round($kayit['ucret'] * 100))) ?></dd>
  </dl>
  <p>Bu işlem geri alınamaz.</p>
  <form method="post" action="sil.php" class="form-eylemleri">
    <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
    <input type="hidden" name="id" value="<?= e($id) ?>">
    <input type="hidden" name="donus" value="<?= e($donus) ?>">
    <button type="submit" class="dugme dugme-tehlike"><?= ikon('sil') ?>Evet, sil</button>
    <a class="dugme dugme-ikincil" href="<?= e($donusAdresi) ?>">Vazgeç</a>
  </form>
</section>
<?php
sayfa_sonu();
