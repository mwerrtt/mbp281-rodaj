<?php
/**
 * Rodaj — yeni bakım kaydı ekleme.
 * Kayda değişmeyen benzersiz bir id verilir. Kayıt kilometresi güncel
 * kilometreden büyükse güncel kilometre de bu değere yükseltilir.
 */

declare(strict_types=1);

require __DIR__ . '/lib/baslat.php';

$kullanici = giris_zorunlu();
$degerler = ['tur' => '', 'tarih' => bugun(), 'km' => '', 'ucret' => '', 'not' => ''];
$hatalar = [];

// Panelden bir tür seçilerek gelindiyse formda önceden seçili olsun.
$onSecim = $_GET['tur'] ?? '';
if (is_string($onSecim) && array_key_exists($onSecim, bakim_turleri())) {
    $degerler['tur'] = $onSecim;
}

if (post_istegi_mi()) {
    post_ve_csrf_zorunlu();
    $degerler = ham_form_degerleri($_POST);
    [$temiz, $hatalar] = bakim_formunu_dogrula($_POST);

    if ($temiz !== null) {
        $simdi = (new DateTimeImmutable())->format(DATE_ATOM);
        $yeniKayit = [
            'id'           => yeni_kimlik(),
            'kullanici_id' => $kullanici['id'],
            'tur'          => $temiz['tur'],
            'tarih'        => $temiz['tarih'],
            'km'           => $temiz['km'],
            'ucret'        => $temiz['ucret'],
            'not'          => $temiz['not'],
            'olusturma'    => $simdi,
            'guncelleme'   => $simdi,
        ];
        $kmYukseldi = false;
        veri_guncelle(['bakim', 'kullanicilar'], static function (array $v) use ($yeniKayit, $kullanici, &$kmYukseldi): array {
            $kimlikler = array_column($v['bakim']['kayitlar'], 'id');
            while (in_array($yeniKayit['id'], $kimlikler, true)) {
                $yeniKayit['id'] = yeni_kimlik(); // çok düşük olasılıklı çakışmaya karşı
            }
            $v['bakim']['kayitlar'][] = $yeniKayit;
            $yazilacak = ['bakim' => $v['bakim']];

            foreach ($v['kullanicilar']['kullanicilar'] as $i => $k) {
                if ($k['id'] === $kullanici['id'] && $yeniKayit['km'] > (int) ($k['guncel_km'] ?? 0)) {
                    $v['kullanicilar']['kullanicilar'][$i]['guncel_km'] = $yeniKayit['km'];
                    $yazilacak['kullanicilar'] = $v['kullanicilar'];
                    $kmYukseldi = true;
                }
            }
            return $yazilacak;
        });
        bildirim_ekle('basari', tur_etiketi($temiz['tur']) . ' kaydı eklendi.');
        if ($kmYukseldi) {
            bildirim_ekle('bilgi', 'Güncel kilometre yeni kayda göre ' . km_bicimle($temiz['km']) . ' olarak güncellendi.');
        }
        yonlendir('index.php#kayitlar');
    }
    http_response_code(422);
}

sayfa_basi('Bakım ekle', 'ekle');
?>
<section class="form-sayfasi" aria-labelledby="form-baslik">
  <h1 id="form-baslik">Bakım ekle</h1>
  <p class="form-giris">Yapılan bakımı kaydedin. Girdiğiniz kilometre güncel kilometreden yüksekse panel kendini günceller.</p>
  <?php bakim_formu('ekle.php', $degerler, $hatalar, 'Kaydı ekle'); ?>
</section>
<?php
sayfa_sonu();
