# Rodaj marka ve tasarım sistemi

Kavram: **servis kılavuzu**. Bakım paneli bir motosiklet gösterge ekranı ve servis defteri gibi okunur: koyu zemin, yüksek kontrastlı rakamlar, tek vurgu rengi.

## Güncel kimlik · 11 Aralık 2026

Ortak başlık, rapor ve altbilgideki kırmızı R işareti virajın apeksinden esinlenir. Başlıktaki işaret `assets/img/logo/rodaj-apeks.svg`, sekme ve dokunma simgesi `assets/img/logo/rodaj-ikon.png` dosyasındadır. Kontrol merkezindeki kilometre göstergesi her iki temada grafittir. Etkin gezinme öğesi ve gösterge üzerindeki kısa çizgi yarış kırmızısını kullanır.

Yerleşik ImageGen aracına verilen istem:

> Rodaj motosiklet bakım uygulamasına özgün, tek renk yarış kırmızısı (#F23E48) bir R monogramı tasarla. Virajın apeksini çağrıştıran tek negatif boşluk, öne eğimli kompakt silüet, düz renk ve keskin kenarlar kullan. 32 pikselde okunabilsin. Tek işareti şeffaf zeminde ortala; yazı, gölge veya maket ekleme.

### Kaynak ve üretim yöntemi (dürüst not)

İşaretin biçimi yapay zekâ görüntü aracıyla (ImageGen) üretilmiş bir raster PNG'den gelir. 11 Aralık 2026'da bu PNG, Illustrator MCP ile Illustrator 31.0'da vektöre dönüştürüldü; artık kaynak dosya Illustrator belgesidir. İşaret elle sıfırdan çizilmedi; izlenmiş (Image Trace) bir vektördür.

| Dosya | Nasıl üretildi | Biçim |
|---|---|---|
| `tasarim/logo/rodaj-apeks-imagegen.png` | ImageGen çıktısı; izlemenin kaynağı, yalnızca iz kaydı olarak saklanır | Raster PNG, 256 × 151 |
| `tasarim/logo/rodaj-apeks.ai` | **Kaynak.** Illustrator'da izlendi, sadeleştirildi, renklendirildi; iki çalışma yüzeyi: `apeks` (256 pt genişlik) ve `ikon-180` | Illustrator belgesi |
| `tasarim/logo/rodaj-apeks.svg` | Kaynağın `apeks` çalışma yüzeyinden Illustrator SVG dışa aktarımı (adlandırılmış yollarla) | Vektör SVG |
| `assets/img/logo/rodaj-apeks.svg` (başlık, rapor, altbilgi) | Yukarıdaki SVG'nin iki yolu tek `path` olarak birleştirildi; geometri değişmedi | Vektör SVG |
| `assets/img/logo/rodaj-apeks.png` | `apeks` çalışma yüzeyinden Illustrator PNG dışa aktarımı (72 ppi, şeffaf) | Raster PNG, 256 × 152 |
| `assets/img/logo/rodaj-ikon.png` (sekme ve dokunma simgesi) | `ikon-180` çalışma yüzeyinden Illustrator PNG dışa aktarımı; işaret 140 pt genişlikte ortalı | Raster PNG, 180 × 180 |
| `assets/img/logo/rodaj-apeks-vitrin.svg` (giriş ekranı) | Illustrator yolu + elle yazılmış gradyan ve iki düz ofset gölge katmanı, −7° eğim | Vektör SVG |

İzleme adımları (hepsi Illustrator MCP araç çıktılarıyla doğrulandı):

1. ImageGen PNG'si tarayıcı canvas'ında 8× büyütüldü, 5 px bulanıklaştırıldı ve alfa %50'de eşiklendi (`#E9303C` düz renk). Doğrudan 4× büyütülmüş PNG'nin izi kenarlarda tırtık bıraktığı için bu ön işlem gerekti.
2. Illustrator'da Image Trace, `threeColors` hazır ayarı, izle ve genişlet. Çıktı: iki gövde yolu ve bir zemin parçası; zemin ve kaynak raster silindi.
3. Basitleştir (eğri hassasiyeti 85, açı eşiği 20°): alt gövde 87 → 30, üst gövde 128 → 38 bağlantı noktası. Sınır kutusu sapması 2.128 pt genişlikte 0,15 pt'nin altında.
4. Dolgu `#E9303C`, kontur yok; grup `rodaj-apeks`, yollar `apeks-alt-govde` ve `apeks-ust-govde` olarak adlandırıldı. Grup 256 pt genişliğe ölçeklendi.
5. 1200 px'te tarayıcıda çizdirilip kenarlar gözle denetlendi; eski PNG ile açık ve koyu zeminde yan yana karşılaştırıldı.

Notlar:
- Giriş ekranındaki büyük işarette ilk sürümdeki taramalı (çizgili) gölge, büyük boyutta görüntü hatası gibi göründüğü için 11 Aralık 2026'da düz koyu kırmızı ofset gölgeyle değiştirildi. Vitrin dosyasındaki yol artık Illustrator kaynağıyla aynıdır.
- `.ai` dosyasında yalnızca Illustrator sürüm ve tarih meta verisi var; kişisel ad veya yerel dosya yolu yok.
- Arayüzün vurgu rengi artık yarış kırmızısıdır (`--vurgu: #f54754`). İşaretin kendi rengi `#E9303C`'tür. Aşağıdaki renk tablosundaki turuncu satırı önceki kimliğe aittir.

## Önceki kimlik · Logo
- Kaynak: `tasarim/logo/logo-uret.mjs` (geometri hesapları) → `rodaj-yatay-zeminli.svg`, `assets/img/logo/*.svg`, `assets/img/favicon.svg`.
- Harfler elle kurulmuş vektör yollardır (yazı tipi dışa aktarımı değildir). Büyük harf yüksekliği 100 birim, dikey gövde 26, yatay vuruş 20–22.
- "O" yerine **gösterge işareti**: 300° açık halka, turuncu bakım bandı ve banda yaklaşan ibre. Anlamı: ibre güncel kilometre, bant yaklaşan bakım aralığı.
- Sürümler: yatay (açık/koyu zemin), yalnızca işaret, favicon (kalın ibreli, karbon zeminli), 180 px dokunma simgesi.
- ® işareti kullanılmaz; tescilli marka değildir.
- Illustrator MCP denendi; uygulamada açık bir modal pencere olduğu için komutlar reddedildi. Logo bu yüzden betikle üretilen SVG olarak hazırlandı; PNG ön izlemeler macOS Quick Look (`qlmanage`) ile alındı.

## Renk
| Ad | Değer | Kullanım |
|---|---|---|
| Karbon | `#101010` | Zemin |
| Grafit | `#1B1B1B`, `#242424` | Alanlar, form zemini |
| Çizgi | `#333335` | Ayırıcılar |
| Titanyum | `#66676A` | İkincil çizgi, dolu şerit |
| Soluk metin | `#A3A4A6` | Yardımcı metin (karbon üzerinde kontrast ≈ 7,6:1) |
| Kırık beyaz | `#EDECE7` | Metin, km plakası |
| Turuncu | `#FF5500` | Birincil eylem, odak halkası, ibre, logo bandı |
| Gecikti | `#FF4D61` | Elmas işaret + "Gecikti" metni |
| Yaklaşıyor | `#F5B700` | Üçgen işaret + "Yaklaşıyor" metni |
| Kayıt yok | `#8B8C8F` | Kesikli kare + "Kayıt yok" metni |

Durum hiçbir zaman yalnızca renkle anlatılmaz: her durumda biçim ve metin birlikte bulunur.

## Yazı
- Tek aile: **Archivo** (değişken; genişlik 62–125, ağırlık 100–900). SIL Open Font License 1.1 — `assets/fonts/OFL-Archivo.txt`. Kaynak paket: `@fontsource-variable/archivo@5.3.0`.
- Gösteri başlıkları: genişlik 118–125, ağırlık 850–900, sıkı satır aralığı. Gövde: genişlik 100, ağırlık 400. Rakamlar her yerde tablo rakamı (`tabular-nums`).
- Türkçe karakterler (ç ğ ı İ ö ş ü ₺) latin ve latin-ext alt kümelerindedir; ikisi de yerel olarak sunulur.
- Büyük harfli üst etiketler, nokta ile ayrılmış meta dizileri ve tek aralıklı yazı kullanılmaz.

## Yerleşim ilkeleri
- Panelde en güçlü öğe **km plakası** (yarış numarası plakası gibi kırık beyaz blok).
- Bakım durumları kart ızgarası değil, **bakım şeridi** satırlarıdır: her tür için aralığın ne kadarının kullanıldığı, eşik çizgisi (yaklaşıyor), bakım noktası ve %120'ye kadar aşım bölgesi.
- Köşe yarıçapı 2 px; gölge, cam efekti ve dekoratif gradient yok.
- Hareket: yalnızca kullanıcı eylemine yanıt (hover/odak); `prefers-reduced-motion` altında geçişler kapanır. Sinematik hareket yalnızca tanıtım sayfasındadır.
