<?php
/**
 * Rodaj — bakım planı.
 *  - Her bakım türü için durum şeridi (km ve süre kuralı; kötü olan kazanır)
 *  - Kullanıcının düzenleyebildiği bakım aralıkları (POST islem=araliklar + CSRF)
 *  - Örnek değerlere dönme (POST islem=varsayilan + CSRF)
 */

declare(strict_types=1);

require __DIR__ . '/lib/baslat.php';

$kullanici = giris_zorunlu();
$hatalar = [];
$girdi = null;

if (post_istegi_mi()) {
    post_ve_csrf_zorunlu();
    $islem = is_string($_POST['islem'] ?? null) ? $_POST['islem'] : '';
    if ($islem === 'araliklar') {
        [$temiz, $hatalar] = aralik_formunu_dogrula($_POST);
        if ($temiz !== null) {
            kullanici_kaydini_guncelle($kullanici['id'], static function (array $k) use ($temiz): array {
                $k['araliklar'] = $temiz;
                return $k;
            });
            bildirim_ekle('basari', 'Bakım aralıkları kaydedildi. Durumlar yeni aralıklara göre hesaplandı.');
            yonlendir('plan.php');
        }
        $girdi = $_POST;
        http_response_code(422);
    } elseif ($islem === 'varsayilan') {
        kullanici_kaydini_guncelle($kullanici['id'], static function (array $k): array {
            $k['araliklar'] = [];
            return $k;
        });
        bildirim_ekle('basari', 'Bakım aralıkları örnek değerlere döndürüldü.');
        yonlendir('plan.php');
    } else {
        hata_sayfasi(400, 'Bilinmeyen işlem.');
    }
}

$b = uygulama_baglami($kullanici);
$durumlar = durumlari_onem_sirala($b['durumlar']);
$gruplar = ['geciken' => [], 'yaklasan' => [], 'kayit_yok' => [], 'guncel' => []];
foreach ($durumlar as $d) {
    $gruplar[$d['durum']][] = $d;
}
$grupBasliklari = ['geciken' => 'Gecikenler', 'yaklasan' => 'Yaklaşanlar', 'kayit_yok' => 'Kaydı olmayanlar', 'guncel' => 'Güncel olanlar'];
$ozelVar = (bool) array_filter($b['araliklar'], static fn(array $a): bool => $a['ozel']);

/** Formda gösterilecek değer: hatalı gönderimde kullanıcının yazdığı, değilse kayıtlı değer. */
$deger = static function (string $alan, ?int $kayitli) use ($girdi): string {
    if ($girdi !== null && isset($girdi[$alan]) && is_string($girdi[$alan])) {
        return $girdi[$alan];
    }
    return $kayitli === null ? '' : (string) $kayitli;
};

sayfa_basi('Bakım planı', 'plan', true, $b);
?>
<div class="sayfa-baslik">
  <div>
    <h1>Bakım planı</h1>
    <p><?= e(km_bicimle($b['guncel_km'])) ?> ve bugünün tarihi için hesaplandı. Kalan mesafe <?= e(km_bicimle(YAKLASAN_ESIK_KM)) ?> veya kalan süre <?= YAKLASAN_ESIK_GUN ?> gün altına inince bakım “yaklaşıyor” sayılır; km ve süre kuralından hangisi daha acilse o geçerlidir.</p>
  </div>
  <a class="dugme" href="#araliklar"><?= ikon('plan') ?>Aralıkları düzenle</a>
</div>

<section aria-labelledby="durum-baslik">
  <h2 id="durum-baslik" class="gorsel-gizli">Bakım durumu</h2>
  <?php if ($b['kayitlar'] === []): ?>
  <div class="bos-durum">
    <?= ikon('anahtar') ?><h3>Henüz bakım kaydı yok</h3>
    <p>İlk bakımı eklediğinizde kalan mesafeyi ve sıradaki bakım tarihini burada görebilirsiniz.</p>
    <a class="dugme dugme-birincil" href="ekle.php?donus=plan"><?= ikon('ekle') ?>Bakım ekle</a>
  </div>
  <?php else: ?>
  <p class="serit-lejant" aria-hidden="true">
    <span><i class="l-ibre"></i>Şu anki kullanım</span>
    <span><i class="l-esik"></i>Yaklaşıyor eşiği</span>
    <span><i class="l-bakim"></i>Bakım noktası</span>
    <span><i class="l-asim"></i>Gecikme bölgesi</span>
  </p>
  <?php foreach ($gruplar as $durum => $liste): if ($liste === []) { continue; } ?>
  <div class="bolum-alt" id="durum-<?= e($durum) ?>">
    <h3 class="grup-baslik"><?= durum_rozeti($durum, $grupBasliklari[$durum]) ?> <span class="soluk"><?= count($liste) ?></span></h3>
    <ol class="serit-listesi" data-canlandir>
      <?php foreach ($liste as $d): $o = serit_olculeri($d); ?>
      <li class="serit serit-<?= e($d['durum']) ?>" data-tur="<?= e($d['tur']) ?>" data-durum="<?= e($d['durum']) ?>">
        <div class="serit-ad">
          <span class="satir-ikon"><?= ikon($d['ikon']) ?></span>
          <div>
            <h4><?= e($d['etiket']) ?></h4>
            <p class="serit-aralik">Her <?= e(km_bicimle($d['aralik_km'])) ?><?= $d['aralik_ay'] !== null ? ' veya ' . $d['aralik_ay'] . ' ay' : '' ?><?= $b['araliklar'][$d['tur']]['ozel'] ? '<span class="ozel-rozet">Sizin</span>' : '' ?></p>
          </div>
        </div>
        <p><?= durum_rozeti($d['durum']) ?></p>
        <div class="serit-cubuk" aria-hidden="true">
          <svg viewBox="0 0 1000 28" preserveAspectRatio="none" focusable="false">
            <?php if ($o === null): ?>
            <line class="cubuk-bos" x1="0" y1="14" x2="1000" y2="14"/>
            <?php else: ?>
            <rect class="cubuk-ray" x="0" y="11" width="1000" height="6"/>
            <rect class="cubuk-asim" x="<?= $o['bakim'] ?>" y="11" width="<?= round(1000 - $o['bakim'], 1) ?>" height="6"/>
            <rect class="cubuk-dolu" x="0" y="11" width="<?= $o['dolu'] ?>" height="6"/>
            <rect class="cubuk-esik" x="<?= $o['esik'] ?>" y="5" width="2" height="18"/>
            <rect class="cubuk-bakim" x="<?= $o['bakim'] - 1 ?>" y="2" width="3" height="24"/>
            <rect class="cubuk-ibre" x="<?= max(0, $o['dolu'] - 2) ?>" y="0" width="4" height="28"/>
            <?php endif; ?>
          </svg>
        </div>
        <div class="serit-bilgi">
          <p class="serit-mesaj"><?= e($d['mesaj']) ?></p>
          <?php if ($d['son_kayit'] !== null): ?>
          <p class="serit-ayrinti">Son bakım <?= e(km_bicimle($d['son_kayit']['km'])) ?>, <?= e(tarih_bicimle($d['son_kayit']['tarih'])) ?>. Sonraki <?= e(km_bicimle((int) $d['sonraki_km'])) ?><?= $d['sonraki_tarih'] !== null ? ' veya ' . e(tarih_bicimle($d['sonraki_tarih'])) : '' ?>.</p>
          <?php else: ?>
          <p class="serit-ayrinti">İlk kaydı ekleyince kalan mesafe hesaplanır.</p>
          <?php endif; ?>
        </div>
        <p class="serit-eylem">
          <?php if ($d['son_kayit'] !== null): ?>
          <a class="dugme dugme-kucuk" href="ekle.php?tur=<?= e(rawurlencode($d['tur'])) ?>&amp;donus=plan"><?= ikon('ekle') ?>Bakımı kaydet<span class="gorsel-gizli">: <?= e($d['etiket']) ?></span></a>
          <a class="dugme dugme-kucuk dugme-ikincil" href="gecmis.php?tur=<?= e(rawurlencode($d['tur'])) ?>">Geçmiş<span class="gorsel-gizli">: <?= e($d['etiket']) ?></span></a>
          <?php else: ?>
          <a class="dugme dugme-kucuk" href="ekle.php?tur=<?= e(rawurlencode($d['tur'])) ?>&amp;donus=plan"><?= ikon('ekle') ?>İlk kaydı ekle<span class="gorsel-gizli">: <?= e($d['etiket']) ?></span></a>
          <?php endif; ?>
        </p>
      </li>
      <?php endforeach; ?>
    </ol>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>
</section>

<section class="bolum" id="araliklar" aria-labelledby="aralik-baslik">
  <?= bolum_basligi('aralik-baslik', 'Bakım aralıkları', ARALIK_UYARI_METNI . ' Motosikletinizin kılavuzuna göre değiştirin. Süreyi boş bırakırsanız yalnızca kilometre kullanılır.') ?>
  <form method="post" action="plan.php" class="aralik-formu" data-dogrula novalidate>
    <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
    <input type="hidden" name="islem" value="araliklar">
    <?= hata_ozeti($hatalar, 'Aralıklar kaydedilmedi.') ?>
    <table class="aralik-tablosu">
      <caption class="gorsel-gizli">Bakım türlerine göre kilometre ve süre aralıkları</caption>
      <thead><tr><th scope="col">Bakım türü</th><th scope="col">Kilometre aralığı</th><th scope="col">Süre aralığı</th></tr></thead>
      <tbody>
        <?php foreach (varsayilan_araliklar() as $tur => $varsayilan): $a = $b['araliklar'][$tur]; $etiket = tur_etiketi($tur); ?>
        <tr>
          <th scope="row"><?= e($etiket) ?><?= $a['ozel'] ? '<span class="ozel-rozet">Sizin</span>' : '' ?></th>
          <td data-etiket="Kilometre">
            <div class="alan">
              <label class="gorsel-gizli" for="km_<?= e($tur) ?>"><?= e($etiket) ?> kilometre aralığı</label>
              <div class="birimli"><input id="km_<?= e($tur) ?>" name="km_<?= e($tur) ?>" type="number" inputmode="numeric" required min="<?= ARALIK_KM_ALT ?>" max="<?= ARALIK_KM_UST ?>" step="1" data-kural="aralik_km" value="<?= e($deger('km_' . $tur, $a['km'])) ?>"<?= aria_hata($hatalar, 'km_' . $tur) ?>><span class="birim" aria-hidden="true">km</span></div>
              <?= alan_hatasi($hatalar, 'km_' . $tur) ?>
              <p class="varsayilan">Örnek: <?= e(km_bicimle($varsayilan['km'])) ?></p>
            </div>
          </td>
          <td data-etiket="Süre">
            <div class="alan">
              <label class="gorsel-gizli" for="ay_<?= e($tur) ?>"><?= e($etiket) ?> süre aralığı (ay)</label>
              <div class="birimli"><input id="ay_<?= e($tur) ?>" name="ay_<?= e($tur) ?>" type="number" inputmode="numeric" min="1" max="<?= ARALIK_AY_UST ?>" step="1" data-kural="aralik_ay" value="<?= e($deger('ay_' . $tur, $a['ay'])) ?>"<?= aria_hata($hatalar, 'ay_' . $tur) ?>><span class="birim" aria-hidden="true">ay</span></div>
              <?= alan_hatasi($hatalar, 'ay_' . $tur) ?>
              <p class="varsayilan">Örnek: <?= $varsayilan['ay'] !== null ? $varsayilan['ay'] . ' ay' : 'yok' ?></p>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <div class="form-eylemleri">
      <button type="submit" class="dugme dugme-birincil" data-gonder><?= ikon('onay') ?>Aralıkları kaydet</button>
    </div>
  </form>
  <?php if ($ozelVar): ?>
  <form method="post" action="plan.php" class="satir-form-ayri">
    <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
    <input type="hidden" name="islem" value="varsayilan">
    <button type="submit" class="metin-dugme">Örnek değerlere dön</button>
  </form>
  <?php endif; ?>
  <p class="dipnot">“Diğer” türündeki işlemler için aralık tanımlanmaz; bu kayıtlar geçmişte ve masraflarda yer alır ama uyarı üretmez.</p>
</section>
<?php
sayfa_sonu();
