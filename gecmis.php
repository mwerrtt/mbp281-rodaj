<?php
/**
 * Rodaj — bakım geçmişi.
 *  - Metin araması, bakım türü ve tarih aralığı filtresi, sıralama (GET)
 *  - Tüm kayıtlar ve filtrelenmiş kayıtların AYRI toplam harcama özetleri
 *  - Yıl ve aya göre gruplanmış kronolojik liste (düzenle / sil)
 *  - Filtrelenmiş kayıtları CSV olarak indirme
 */

declare(strict_types=1);

require __DIR__ . '/lib/baslat.php';

$kullanici = giris_zorunlu();
$b = uygulama_baglami($kullanici);
$tumKayitlar = $b['kayitlar'];

[$filtre, $filtreUyarilari] = filtreyi_dogrula($_GET);
$filtreAktif = filtre_aktif_mi($filtre);
$filtreliKayitlar = kayitlari_sirala_secime_gore(kayitlari_filtrele($tumKayitlar, $filtre), $filtre['sirala']);
$kronolojik = in_array($filtre['sirala'], ['yeni', 'eski'], true);

// CSV bağlantısı aynı filtreyle çalışır.
$csvParametreleri = array_filter(['tur' => $filtre['tur'], 'baslangic' => $filtre['baslangic'], 'bitis' => $filtre['bitis'], 'q' => $filtre['q']], static fn($v) => $v !== '');
$csvAdresi = 'disa-aktar.php' . ($csvParametreleri !== [] ? '?' . http_build_query($csvParametreleri) : '');

// Kronolojik görünümde yıl → ay grupları.
$gruplar = [];
foreach ($filtreliKayitlar as $k) {
    $yil = substr($k['tarih'], 0, 4);
    $ay = (int) substr($k['tarih'], 5, 2);
    $anahtar = $kronolojik ? $yil : 'hepsi';
    $gruplar[$anahtar]['kayitlar'][] = $k;
    $gruplar[$anahtar]['aylar'][$kronolojik ? $ay : 0][] = $k;
}

sayfa_basi('Bakım geçmişi', 'gecmis', true, $b);
?>
<div class="sayfa-baslik">
  <div>
    <h1>Bakım geçmişi</h1>
    <p>Yaptırdığınız bütün bakımlar, en yeniden en eskiye. Arayın, süzün, düzenleyin.</p>
  </div>
  <div class="bolum-eylem">
    <a class="dugme" href="<?= e($csvAdresi) ?>"><?= ikon('indir') ?>CSV indir</a>
    <a class="dugme dugme-birincil" href="ekle.php"><?= ikon('ekle') ?>Bakım ekle</a>
  </div>
</div>

<form method="get" action="gecmis.php" class="filtre-formu" id="filtre-formu" data-filtre-formu role="search" aria-label="Kayıtları süz">
  <div class="alan arama-alani">
    <label for="f-q">Ara</label>
    <input id="f-q" name="q" type="search" maxlength="<?= ARAMA_UZUNLUK_SINIR ?>" placeholder="Not, tür, km veya tarih" value="<?= e($filtre['q']) ?>">
    <?= ikon('arama') ?>
  </div>
  <div class="alan">
    <label for="f-tur">Bakım türü</label>
    <select id="f-tur" name="tur"><?= tur_secenekleri($filtre['tur'], true, 'Tümü') ?></select>
  </div>
  <div class="alan">
    <label for="f-baslangic">Başlangıç</label>
    <input id="f-baslangic" name="baslangic" type="date" value="<?= e($filtre['baslangic']) ?>">
  </div>
  <div class="alan">
    <label for="f-bitis">Bitiş</label>
    <input id="f-bitis" name="bitis" type="date" value="<?= e($filtre['bitis']) ?>">
  </div>
  <div class="alan">
    <label for="f-sirala">Sıralama</label>
    <select id="f-sirala" name="sirala">
      <?php foreach (siralama_secenekleri() as $deger => $etiket): ?>
      <option value="<?= e($deger) ?>"<?= $filtre['sirala'] === $deger ? ' selected' : '' ?>><?= e($etiket) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="form-eylemleri">
    <p class="alan-ipucu js-gerekli">Son filtre tercihiniz bu tarayıcıda saklanır.</p>
    <div>
      <a class="dugme dugme-ikincil" href="gecmis.php?filtre=temiz" data-filtre-temizle>Temizle</a>
      <button type="submit" class="dugme"><?= ikon('filtre') ?>Uygula</button>
    </div>
  </div>
</form>

<div aria-live="polite">
<?php foreach ($filtreUyarilari as $uyari): ?>
  <p class="bilgi-seridi uyari" role="status"><?= e($uyari) ?></p>
<?php endforeach; ?>
<p class="bilgi-seridi" role="status" data-geri-yukleme-notu hidden>Son filtre tercihiniz bu tarayıcıdan geri yüklendi. <a href="gecmis.php?filtre=temiz">Tüm kayıtları göster</a></p>
</div>

<h2 class="gorsel-gizli">Harcama özeti</h2>
<div class="ozetler">
  <div class="ozet" data-ozet="tum">
    <h3 class="ozet-baslik">Tüm kayıtlar</h3>
    <p class="ozet-deger" data-toplam><?= e(para_bicimle(toplam_kurus($tumKayitlar))) ?></p>
    <p class="ozet-alt"><?= count($tumKayitlar) ?> kayıt, toplam harcama</p>
  </div>
  <div class="ozet<?= $filtreAktif ? ' ozet-vurgu' : '' ?>" data-ozet="filtreli">
    <h3 class="ozet-baslik">Filtrelenmiş kayıtlar</h3>
    <p class="ozet-deger" data-toplam><?= e(para_bicimle(toplam_kurus($filtreliKayitlar))) ?></p>
    <p class="ozet-alt">
      <?php if ($filtreAktif):
          $parcalar = [$filtre['tur'] !== '' ? tur_etiketi($filtre['tur']) : 'Tüm türler'];
          if ($filtre['baslangic'] !== '') { $parcalar[] = tarih_bicimle($filtre['baslangic']) . ' ve sonrası'; }
          if ($filtre['bitis'] !== '') { $parcalar[] = tarih_bicimle($filtre['bitis']) . ' ve öncesi'; }
          if ($filtre['q'] !== '') { $parcalar[] = '“' . $filtre['q'] . '” araması'; }
      ?>
        <?= count($filtreliKayitlar) ?> kayıt. <?= e(implode(', ', $parcalar)) ?>.
      <?php else: ?>
        <?= count($filtreliKayitlar) ?> kayıt. Filtre uygulanmadı.
      <?php endif; ?>
    </p>
  </div>
</div>

<section id="kayitlar" aria-labelledby="kayit-baslik">
  <h2 id="kayit-baslik" class="gorsel-gizli">Kayıtlar<?= $filtreAktif ? ' (filtrelenmiş)' : '' ?></h2>
  <?php if ($filtreliKayitlar === []): ?>
    <?php if ($tumKayitlar === []): ?>
    <div class="bos-durum"><?= ikon('gecmis') ?><h3>Henüz bakım kaydı yok</h3><p>Yaptırdığınız ilk bakımı ekleyin. Tür, tarih, kilometre ve ücret yeterli.</p><a class="dugme dugme-birincil" href="ekle.php"><?= ikon('ekle') ?>Bakım ekle</a></div>
    <?php else: ?>
    <div class="bos-durum"><?= ikon('arama') ?><h3>Bu filtreye uyan kayıt yok</h3><p>Arama metnini kısaltın veya tarih aralığını genişletin.</p><a class="dugme" href="gecmis.php?filtre=temiz" data-filtre-temizle>Filtreyi temizle</a></div>
    <?php endif; ?>
  <?php else: ?>
  <div class="zaman-cizelgesi">
    <?php foreach ($gruplar as $anahtar => $grup): ?>
    <section class="yil-grubu" aria-label="<?= $kronolojik ? e((string) $anahtar) . ' yılı' : 'Sıralı kayıtlar' ?>">
      <?php if ($kronolojik): ?>
      <h2><?= e((string) $anahtar) ?> <small><?= count($grup['kayitlar']) ?> kayıt, <?= e(para_bicimle(toplam_kurus($grup['kayitlar']))) ?></small></h2>
      <?php endif; ?>
      <?php foreach ($grup['aylar'] as $ay => $ayKayitlari): ?>
      <div class="ay-grubu">
        <h3><?= $kronolojik ? e(ay_adi($ay)) : e(siralama_secenekleri()[$filtre['sirala']]) ?></h3>
        <ul class="kayit-listesi">
          <?php foreach ($ayKayitlari as $k): ?>
          <li class="kayit" data-kayit="<?= e($k['id']) ?>">
            <span class="satir-ikon"><?= ikon(bakim_turleri()[$k['tur']]['ikon'] ?? 'anahtar') ?></span>
            <div class="kayit-ana">
              <strong><?= e(tur_etiketi($k['tur'])) ?></strong>
              <span class="kayit-tarih"><?= e(tarih_bicimle($k['tarih'])) ?><span class="gorsel-gizli">, <?= e(km_bicimle($k['km'])) ?></span></span>
              <?php if ($k['not'] !== ''): ?><p class="kayit-not"><?= nl2br(e($k['not'])) ?></p><?php endif; ?>
            </div>
            <span class="kayit-km" aria-hidden="true"><?= e(km_bicimle($k['km'])) ?></span>
            <span class="kayit-ucret"><?= e(para_bicimle((int) round($k['ucret'] * 100))) ?></span>
            <div class="kayit-islem">
              <a class="ikon-dugme" href="duzenle.php?id=<?= e($k['id']) ?>"><?= ikon('duzenle') ?><span class="gorsel-gizli">Düzenle: <?= e(tur_etiketi($k['tur']) . ', ' . tarih_bicimle($k['tarih'])) ?></span></a>
              <?= silme_baglantisi($k) ?>
            </div>
          </li>
          <?php endforeach; ?>
        </ul>
      </div>
      <?php endforeach; ?>
    </section>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>
<?= silme_penceresi() ?>
<?php
sayfa_sonu();
