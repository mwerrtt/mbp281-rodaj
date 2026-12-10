<?php
declare(strict_types=1);

require __DIR__ . '/lib/baslat.php';

$kullanici = giris_zorunlu();
$post = post_istegi_mi();
if ($post) {
    post_ve_csrf_zorunlu();
}
$kapsam = $post ? ($_POST['kapsam'] ?? null) : ($_GET['kapsam'] ?? null);
if (!in_array($kapsam, ['motosiklet', 'garaj'], true)) {
    hata_sayfasi(400, 'Silinecek öğeyi garajdan seçin.');
}
$tumu = $kapsam === 'garaj';
$baslik = $tumu ? 'Garajı tamamen temizle' : 'Motosikleti kaldır';

// Onay yalnızca bu kullanıcıya ve ekranda gösterilen veri durumuna aittir.
function garaj_onay_imzasi(array $k, array $kayitlar, bool $tumu): string
{
    $icerik = [$k['id'], $tumu, arac_bilgisi($k)];
    if ($tumu) {
        $icerik[] = [$k['guncel_km'] ?? 0, km_gecmisi($k), $k['araliklar'] ?? [], okunan_bildirimler($k), $k['takvim_planlari'] ?? [], kayitlari_sirala($kayitlar)];
    }
    return hash_hmac('sha256', serialize($icerik), csrf_jetonu());
}

if ($post) {
    $eskiFoto = null;
    $id = $kullanici['id'];
    $imza = is_string($_POST['onay'] ?? null) ? $_POST['onay'] : '';
    try {
        veri_guncelle($tumu ? ['bakim', 'kullanicilar'] : ['kullanicilar'], static function (array $v) use ($id, $imza, $tumu, &$eskiFoto): array {
            foreach ($v['kullanicilar']['kullanicilar'] as &$k) {
                if ($k['id'] !== $id) {
                    continue;
                }
                $kayitlar = $v['bakim']['kayitlar'] ?? [];
                if (!hash_equals(garaj_onay_imzasi($k, kullanici_kayitlari($kayitlar, $id), $tumu), $imza)) {
                    throw new DomainException('Garaj bilgileri değişti. Güncel bilgileri inceleyip işlemi yeniden onaylayın.');
                }
                $eskiFoto = arac_bilgisi($k)['foto'];
                unset($k['arac']);
                if ($tumu) {
                    unset($k['takvim_planlari'], $k['guncel_km'], $k['km_gecmisi'], $k['araliklar'], $k['okunan_bildirimler']);
                    $v['bakim']['kayitlar'] = array_values(array_filter($kayitlar, static fn (array $r): bool => $r['kullanici_id'] !== $id));
                }
                return $v;
            }
            throw new DomainException('Kullanıcı bulunamadı.');
        });
    } catch (DomainException $hata) {
        hata_sayfasi(409, $hata->getMessage());
    }
    if ($eskiFoto !== null && str_starts_with($eskiFoto, $id . '-')) {
        foto_sil($eskiFoto);
    }
    bildirim_ekle('basari', $tumu ? 'Garajınız temizlendi.' : 'Motosikletiniz garajdan kaldırıldı.');
    yonlendir('garaj.php');
}

$b = uygulama_baglami($kullanici);
sayfa_basi($baslik, 'garaj', true, $b);
?>
<section class="form-sayfasi" aria-labelledby="sil-baslik">
  <h1 id="sil-baslik"><?= e($baslik) ?></h1>
  <p><?= e(arac_adi($b['arac'])) ?> için kayıtlı araç bilgileri ve kişisel fotoğraf silinecek.</p>
  <?php if ($tumu): ?>
    <p><?= count($b['kayitlar']) ?> bakım kaydı, bu kayıtlardaki masraflar ve kilometre geçmişi silinecek. Takvimde planladığınız bakımlar silinecek. Sayaç sıfırlanacak, bakım aralıkları varsayılan değerlere dönecek ve bakım bildirimleri temizlenecek. Hesabınız açık kalacak.</p>
  <?php else: ?>
    <p>Bakım kayıtlarınız, masraflarınız, kilometre geçmişiniz ve bakım planınız hesabınızda kalacak.</p>
  <?php endif; ?>
  <p>Bu işlem geri alınamaz.</p>
  <form method="post" action="garaj-sil.php" class="form-eylemleri">
    <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
    <input type="hidden" name="kapsam" value="<?= e($kapsam) ?>">
    <input type="hidden" name="onay" value="<?= e(garaj_onay_imzasi($kullanici, $b['kayitlar'], $tumu)) ?>">
    <a class="dugme" href="garaj.php">Vazgeç</a>
    <button class="dugme dugme-tehlike" type="submit"><?= ikon('sil') ?><?= e($baslik) ?></button>
  </form>
</section>
<?php sayfa_sonu();
