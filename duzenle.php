<?php
/**
 * Rodaj — bakım kaydı düzenleme. Kaydın id'si değişmez.
 * Bilinmeyen, hatalı biçimli veya başka kullanıcıya ait id 404 döndürür.
 */

declare(strict_types=1);

require __DIR__ . '/lib/baslat.php';

$kullanici = giris_zorunlu();
$donus = is_string($_POST['donus'] ?? null) ? $_POST['donus'] : (is_string($_GET['donus'] ?? null) ? $_GET['donus'] : '');
$donusAdresi = donus_adresi($donus);

$id = post_istegi_mi() ? ($_POST['id'] ?? '') : ($_GET['id'] ?? '');
if (!is_string($id) || !kimlik_gecerli_mi($id)) {
    hata_sayfasi(404, 'Düzenlenecek bakım kaydı bulunamadı.');
}

/** Kullanıcının bu id'ye sahip kaydını bulur. */
function sahip_olunan_kayit(array $kayitlar, string $id, string $kullaniciId): ?int
{
    foreach ($kayitlar as $i => $k) {
        if ($k['id'] === $id && $k['kullanici_id'] === $kullaniciId) {
            return $i;
        }
    }
    return null;
}

$kayitlar = veri_oku('bakim')['kayitlar'];
$sira = sahip_olunan_kayit($kayitlar, $id, $kullanici['id']);
if ($sira === null) {
    hata_sayfasi(404, 'Düzenlenecek bakım kaydı bulunamadı.');
}
$degerler = kaydi_form_degerine_cevir($kayitlar[$sira]);
$hatalar = [];

if (post_istegi_mi()) {
    post_ve_csrf_zorunlu();
    $degerler = ham_form_degerleri($_POST);
    [$temiz, $hatalar] = bakim_formunu_dogrula($_POST);

    if ($temiz !== null) {
        $kmYukseldi = false;
        try {
            veri_guncelle(['bakim', 'kullanicilar'], static function (array $v) use ($id, $temiz, $kullanici, &$kmYukseldi): array {
                $i = sahip_olunan_kayit($v['bakim']['kayitlar'], $id, $kullanici['id']);
                if ($i === null) {
                    throw new DomainException('Kayıt bu sırada silinmiş.');
                }
                $v['bakim']['kayitlar'][$i] = array_merge($v['bakim']['kayitlar'][$i], $temiz, [
                    'guncelleme' => (new DateTimeImmutable())->format(DATE_ATOM),
                ]);
                $yazilacak = ['bakim' => $v['bakim']];
                foreach ($v['kullanicilar']['kullanicilar'] as $j => $k) {
                    if ($k['id'] === $kullanici['id'] && $temiz['km'] > (int) ($k['guncel_km'] ?? 0)) {
                        $v['kullanicilar']['kullanicilar'][$j]['guncel_km'] = $temiz['km'];
                        $v['kullanicilar']['kullanicilar'][$j]['km_gecmisi'] = km_gecmisine_ekle(km_gecmisi($k), $temiz['tarih'], $temiz['km']);
                        $yazilacak['kullanicilar'] = $v['kullanicilar'];
                        $kmYukseldi = true;
                    }
                }
                return $yazilacak;
            });
        } catch (DomainException $hata) {
            hata_sayfasi(404, 'Düzenlenecek bakım kaydı bulunamadı.');
        }
        bildirim_ekle('basari', tur_etiketi($temiz['tur']) . ' kaydı güncellendi.');
        if ($kmYukseldi) {
            bildirim_ekle('bilgi', 'Güncel kilometre ' . km_bicimle($temiz['km']) . ' olarak güncellendi.');
        }
        yonlendir($donusAdresi);
    }
    http_response_code(422);
}

sayfa_basi('Bakımı düzenle', 'duzenle', true, uygulama_baglami($kullanici));
?>
<section class="form-sayfasi" aria-labelledby="form-baslik">
  <div class="sayfa-baslik">
    <div>
      <h1 id="form-baslik">Bakımı düzenle</h1>
      <p>Değişiklikler aynı kayda yazılır; kaydın kimliği değişmez.</p>
    </div>
    <?= silme_baglantisi($kayitlar[$sira], $donus !== '' ? $donus : 'gecmis') ?>
  </div>
  <?php bakim_formu('duzenle.php', $degerler, $hatalar, 'Değişiklikleri kaydet', $id, $donus, $donusAdresi); ?>
</section>
<?= silme_penceresi() ?>
<?php
sayfa_sonu();
