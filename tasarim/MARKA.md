# Rodaj marka ve tasarım sistemi

Kavram: **servis kılavuzu**. Bakım paneli bir motosiklet gösterge ekranı ve servis defteri gibi okunur: koyu zemin, yüksek kontrastlı rakamlar, tek vurgu rengi.

## Güncel kimlik · 11 Aralık 2026

Ortak başlık, rapor ve altbilgideki kırmızı R işareti virajın apeksinden esinlenir. Renkli işaret `assets/img/logo/rodaj-apeks.png`, sekme simgesi `assets/img/logo/rodaj-ikon.png` dosyasındadır. Kontrol merkezindeki kilometre göstergesi her iki temada grafittir. Etkin gezinme öğesi ve gösterge üzerindeki kısa çizgi yarış kırmızısını kullanır.

Yerleşik ImageGen aracına verilen istem:

> Rodaj motosiklet bakım uygulamasına özgün, tek renk yarış kırmızısı (#F23E48) bir R monogramı tasarla. Virajın apeksini çağrıştıran tek negatif boşluk, öne eğimli kompakt silüet, düz renk ve keskin kenarlar kullan. 32 pikselde okunabilsin. Tek işareti şeffaf zeminde ortala; yazı, gölge veya maket ekleme.

### Kaynak ve üretim yöntemi (dürüst not)

CLAUDE.md, logonun **Illustrator'da özgün vektör** olarak hazırlanmasını ister. Güncel R işareti bu koşulu henüz karşılamıyor:

| Dosya | Nasıl üretildi | Biçim |
|---|---|---|
| `assets/img/logo/rodaj-apeks.png` (başlık, rapor, altbilgi) | Yukarıdaki istemle yapay zekâ görüntü aracı (ImageGen) | Raster PNG, 256 × 151 |
| `assets/img/logo/rodaj-ikon.png` (sekme ve dokunma simgesi) | Aynı işaretten türetildi | Raster PNG, 180 × 180 |
| `assets/img/logo/rodaj-apeks-vitrin.svg` (giriş ekranı) | Yol verisi doğrudan kodla yazılmış SVG (dosyada çizim programı izi yok); gradyan ve düz ofset gölge katmanları | Vektör SVG |

- Hiçbiri Illustrator'da çizilmedi veya Illustrator'da kontrol edilmedi. Illustrator MCP bağlantısı önceki oturumlarda açık modal pencere, 11 Aralık 2026'da ise ECONNREFUSED nedeniyle kurulamadı.
- Vitrin SVG'si PNG'nin otomatik vektörleştirmesi değildir; aynı fikri (apeks boşluğu, öne eğim) yeniden kuran yaklaşık bir yoldur. Bu yüzden iki dosya arasında küçük biçim farkları olabilir.
- Giriş ekranındaki büyük işarette ilk sürümdeki taramalı (çizgili) gölge, büyük boyutta görüntü hatası gibi göründüğü için 11 Aralık 2026'da düz koyu kırmızı ofset gölgeyle değiştirildi.
- Yapılacak: Illustrator bağlantısı kurulduğunda işaret Illustrator'da kaynak vektör olarak yeniden çizilmeli, `tasarim/logo/` altına kaynak dosyası konmalı ve PNG'ler bu kaynaktan dışa aktarılmalı. Bu yapılana kadar logo "Illustrator'da hazırlandı" diye sunulmamalı.
- Arayüzün vurgu rengi artık yarış kırmızısıdır (`--vurgu: #f54754`). Aşağıdaki renk tablosundaki turuncu satırı önceki kimliğe aittir.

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
