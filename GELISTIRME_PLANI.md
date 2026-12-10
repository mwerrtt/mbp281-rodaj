# Rodaj — Geliştirme Planı

> **10 Aralık 2026 — Proje yönü değişti.** 3D motosiklet, Blender exploded view ve harici yapay zekâ ile model üretimi iptal edildi; dosyalar `arsiv/` altında saklanıyor. Yeni hedef: günlük hayatta kullanılabilecek, premium tasarım kalitesinde bir motosiklet bakım yönetim platformu. Bu bölüm geçerli plandır. Aşağıdaki "Aşama 1: Keşif çıktısı" bölümü tarihsel kayıt olarak korunur; oradaki 3D planı (bölüm 5) artık uygulanmaz.

## A. Mevcut arayüz denetimi (10 Aralık 2026, gerçek ekran görüntüleri)

Görüntüler: `testler/cikti/denetim-giris-masaustu.png`, `denetim-panel-masaustu.jpg`, `denetim-panel-mobil.jpg` (Playwright, 1440 ve 390 px).

| # | Sorun | Kanıt | Etki |
|---|---|---|---|
| 1 | Mobilde panel tek, çok uzun bir sayfa | 390 px'te sayfa yüksekliği 11.331 px | Kayıtlara ulaşmak için 13 ekran kaydırmak gerekiyor |
| 2 | Menü üstte, tek elle ulaşılmıyor; "Bakım ekle" ikinci sırada küçük bir bağlantı | Ekran görüntüsü | En sık işlem en zor erişilen yerde |
| 3 | Dokunma hedefleri küçük | "Geçmişi göster" 91×14 px, "Sil" 19×41 px (hedef ≥ 44×44) | Yanlış dokunma, erişilebilirlik |
| 4 | "Tanıtım" bağlantısı olmayan `anasayfa.php` dosyasına gidiyor | 404 | Kırık bağlantı |
| 5 | Bakım aralıkları yalnızca `lib/ayarlar.php` içinden değişiyor; sayfada dosya yolu yazıyor | Dipnot | Son kullanıcı aralığını ayarlayamıyor; geliştirici bilgisi arayüze sızıyor |
| 6 | Bakım şeridindeki üç dikey çizginin (eşik, bakım noktası, ibre) anlamı açıklanmıyor | Ekran görüntüsü | Gösterge okunmuyor |
| 7 | Kaydedilen filtre, girişten sonra panel listesini sessizce daraltıyor | Giriş sonrası `index.php?tur=yag_filtresi`, 29 kayıttan 2'si | Kullanıcı kayıtlarının "kaybolduğunu" sanabilir |
| 8 | Araç kimliği yok: hangi motosiklet, fotoğraf, plaka | — | Ürün "kişisel garaj" hissi vermiyor |
| 9 | Masraf yalnızca iki toplam olarak görünüyor; zaman içinde dağılım yok | — | Bütçe kararı verilemiyor |
| 10 | Silme onayı tarayıcının `confirm()` penceresi | — | Marka dışı, mobilde kaba |
| 11 | Yalnızca koyu tema | — | Gün ışığında okunabilirlik, sistem tercihi yok |
| 12 | Giriş sloganı sütun çizgisini aşıyor; sol yarı boş, ürün anlatılmıyor | 1440 px görüntü | İlk izlenim zayıf |
| 13 | Bildirimler sayfa üstünde düz şerit; kaybolmuyor, yerleşimi itiyor | — | Geri bildirim dili eksik |

## B. Bilgi mimarisi

Tek motosiklet kapsamı korunur (birden fazla araç kapsam dışı).

| Sayfa | Dosya | Amaç | Menü |
|---|---|---|---|
| Karşılama ve giriş | `giris.php` | Ürünü kısaca anlatan karşılama + giriş formu + deneme hesabı | — |
| Kontrol merkezi | `index.php` | Güncel km, önümüzdeki bakımlar (km cetveli), sayaçlar, hızlı ekleme, bu yılın masrafı, son kayıtlar, araç özeti | Merkez |
| Bakım geçmişi | `gecmis.php` | Kronolojik zaman çizelgesi, tür/tarih/metin filtreleri, sıralama, tüm ve filtrelenmiş özetler, CSV ve rapor bağlantıları | Geçmiş |
| Bakım planı | `plan.php` | Her türün durumu (km ve süre), düzenlenebilir aralıklar | Plan |
| Bakım takvimi | `takvim.php` | Aylık takvim: yapılan bakımlar ve tahmini bakım günleri | Plan altında sekme |
| Masraflar | `masraflar.php` | Aylık (12 ay), yıllık ve kategori grafikleri, yıl seçimi | Masraf |
| Garaj | `garaj.php` | Araç bilgileri, fotoğraf yükleme, km güncelleme ve km geçmişi | Garaj |
| Bildirim merkezi | `bildirimler.php` | Geciken ve yaklaşan bakım uyarıları, okundu işaretleme | Üst çubukta zil |
| Rapor | `rapor.php` | Yazdırılabilir bakım raporu | Geçmiş ve Masraf içinden |
| CSV | `disa-aktar.php` | Filtreye uygun kayıtları CSV olarak indirir | Geçmiş içinden |
| Fotoğraf | `foto.php` | Oturum sahibinin araç fotoğrafını sunar (veri klasörü web'e kapalı kalır) | — |
| Ekle / düzenle / sil | `ekle.php`, `duzenle.php`, `sil.php` | Değişmedi; yeni yerleşim | Her yerde "Bakım ekle" |

**Gezinme:** Masaüstünde üst çubuk (Merkez, Geçmiş, Plan, Masraf, Garaj + zil + tema + çıkış). Mobilde alt sekme çubuğu: Merkez, Geçmiş, ortada büyük "Ekle", Plan, Masraf. Garaj ve çıkış mobilde üst çubuktaki menüde. Bütün hedefler ≥ 44 px.

## C. Veri modeli (yalnızca iki JSON dosyası korunur)

`data/bakim.json` değişmez. `data/kullanicilar.json` içindeki kullanıcı kaydına isteğe bağlı alanlar eklenir; eksik alanlar varsayılanla okunur, böylece eski dosyalar bozulmaz:

```json
{
  "arac": {"marka": "", "model": "", "yil": 2024, "plaka": "", "renk": "", "motor_cc": 1350, "foto": "b0c4…-3f9a….jpg"},
  "araliklar": {"yag": {"km": 6000, "ay": 12}, "zincir": {"km": 1000, "ay": null}},
  "km_gecmisi": [{"tarih": "2026-12-10", "km": 24350}],
  "okunan_bildirimler": ["yag_filtresi:24050:geciken"]
}
```

- Fotoğraf: `data/fotograflar/` (web'e kapalı). En fazla 5 MB; yalnızca JPEG/PNG/WebP. Dosya türü uzantıdan değil içerikten (`finfo` + `getimagesize`) denetlenir. GD ile yeniden kodlanır (en uzun kenar 1600 px, JPEG %82); bu işlem EXIF/GPS bilgisini de siler. Dosya adı sunucuda rastgele üretilir; kullanıcıdan yol alınmaz.
- Süre aralığı (ay) isteğe bağlıdır. Durum, km ve süre kurallarından hangisi daha acilse odur. Eşikler tek yerde: `YAKLASAN_ESIK_KM = 500`, `YAKLASAN_ESIK_GUN = 30`.
- Tahmini bakım tarihi: kayıt ve km geçmişinden günlük ortalama km hesaplanır (en az 30 günlük veri). Veri yetersizse tarih uydurulmaz, "tahmin için veri yetersiz" yazılır.
- Bildirimler veriden türetilir (geciken / yaklaşan). Yalnızca "okundu" anahtarları saklanır; durum değişince yeni bildirim oluşur.
- Tema tercihi `localStorage` içinde (`rodaj.tema`): açık, koyu, sistem. Kimlik veya yetki bilgisi değildir.

## D. Tasarım sistemi (mevcut marka korunur, geliştirilir)

- **Kavram:** "servis defteri + gösterge". Endüstriyel, sportif, sakin. Tek vurgu rengi turuncu.
- **İmza öğesi:** kontrol merkezindeki **km cetveli**. Güncel km'den başlayan yatay bir yol cetveli; her bakım türü, yapılacağı kilometrede bir işaretle durur. Geciken bakımlar cetvelin solunda, sıfırın gerisinde kalır. Gösterge aynı zamanda bağlantıdır.
- **Renk:** koyu tema mevcut palet. Açık tema: zemin kırık beyaz `#EDECE7`, yüzey `#F7F6F2`, metin `#141414`; turuncu metin için `#B83E00` (AA). Durum renkleri açık temada koyulaştırılır (gecikti `#C8102E`, yaklaşıyor `#8A6200`).
- **Yazı:** Archivo (değişken genişlik). Gösteri rakamları geniş kesim, gövde normal. Tablo rakamları.
- **Biçim:** 2 px köşe, çizgi ayırıcılar, gölge yok (yalnızca açılır pencerelerde tek, belirgin gölge). Kart ızgarası yerine satırlar ve şeritler.
- **İkonlar:** yerel SVG sembol dosyası (`assets/img/ikonlar.svg`), 1,75 px çizgi; emoji yok.
- **Grafikler:** sunucuda PHP ile SVG olarak çizilir (kütüphane yok, JavaScript kapalıyken de görünür). Her grafiğin yanında aynı verinin erişilebilir tablosu bulunur.

## E. Hareket

| Hareket | Yöntem | Not |
|---|---|---|
| Sayfa geçişleri | CSS View Transitions (`@view-transition`) | Desteklemeyen tarayıcıda normal geçiş |
| İstatistik sayaçları | JS, `requestAnimationFrame`, 600 ms | Gerçek değer HTML'de; JS yalnızca sayar |
| Şerit ve ilerleme göstergeleri | CSS `transform: scaleX` | İlk görünüşte bir kez |
| Grafik girişleri | CSS, `IntersectionObserver` | Çubuklar sırayla, 40 ms aralık |
| Toast bildirimleri | JS + CSS | Hata bildirimi kendiliğinden kapanmaz |
| Tema geçişi | View Transition, renk değişkenleri | Kısa (200 ms) |
| Menü ve açılır pencereler | `<dialog>`, CSS | Odak tuzağı tarayıcının |
| Scroll reveal | `IntersectionObserver` | Yalnızca bölüm başlarında, bir kez |

`prefers-reduced-motion: reduce` altında bütün hareketler kapanır; içerik hemen son hâlinde görünür. GSAP gerekmediği için eklenmez (bağımlılık ve lisans yükü yok). Three.js ve GSAP paketleri `package.json` dosyasından çıkarılır.

## F. Uygulama sırası

1. Arşiv ve plan (tamam).
2. Veri katmanı: araç, aralıklar, km geçmişi, fotoğraf, bildirim, masraf ve takvim hesapları; birim testleri.
3. Ortak yerleşim: tema, gezinme, ikonlar, toast, diyalog.
4. Sayfalar: kontrol merkezi, geçmiş, plan, takvim, masraf, garaj, bildirim, rapor, CSV.
5. Hareket, erişilebilirlik, 320 px – geniş ekran.
6. Test: birim + HTTP (mevcut 57 + 58 korunur, yeni testler eklenir), Playwright senaryoları, Lighthouse, PHP 8.0.28 ve Apache/XAMPP.
7. README ve günlük; yerel commit (push yok).

---

# Ek: Aşama 1 keşif çıktısı (2 Aralık 2026, tarihsel kayıt)

Tarih: 2 Aralık 2026 · Durum: **Plan onaylandı. Aşama 2 (çekirdek) tamamlandı ve Apache altında doğrulandı.** İlerleme ve test sonuçları: [GELISTIRME_GUNLUGU.md](GELISTIRME_GUNLUGU.md)
Kaynaklar: `README(1).md` (proje README'si), `CLAUDE.md` (geliştirme talimatları). Hocanın özgün değerlendirme yönergesi klasörde **yok**.

---

## 1. Keşif bulguları

### 1.1 Proje klasörü
| Bulgu | Etki |
|---|---|
| Klasörde yalnızca `CLAUDE.md` ve `README(1).md` var. Kod yok. | Sıfırdan başlanacak; silinecek bir şey yok. |
| README dosyasının adı `README(1).md`. CLAUDE.md ve README içindeki klasör yapısı `README.md` bekliyor. | Onayınla `README.md` olarak yeniden adlandırılacak. |
| Klasör henüz bir Git deposu değil. | Onayınla yerelde `git init`. Uzak depo ve push ayrıca onaya bağlı. |

### 1.2 Ortam (gerçek komut çıktılarıyla)
| Araç | Sürüm / durum | Not |
|---|---|---|
| XAMPP Apache | 2.4.56, **çalışıyor**, port 80 | `htdocs` için `AllowOverride All` var, yani `.htaccess` çalışır. Ancak `Options Indexes` açık: klasör listeleme varsayılan olarak açık (`http://localhost/` "Index of /" gösteriyor). Projede `Options -Indexes` şart. |
| XAMPP PHP | **8.0.28** | En önemli kısıt bu. Kod PHP 8.0 uyumlu yazılacak: `enum`, `readonly`, `never`, `fsync()` (8.1+), `array_is_list()` (8.1+) kullanılmayacak. Lint iki PHP ile de çalışacak. |
| Sistem PHP (CLI) | 8.5.6 | `json`, `session`, `mbstring`, `intl` mevcut. Yerel sunucu ve testler için. |
| Node / npm | 24.23 / 11.21 | Yalnızca geliştirme: Three.js/GSAP indirme, GLB optimizasyonu. Çalışma zamanında Node yok. |
| Git | 2.55 | — |
| Composer | 2.10 | Gerekmiyor. PHPUnit yerine sade PHP test betiği önerilecek. |
| Blender | 5.3.0, açık | MCP eklentisi 127.0.0.1:9876'da dinliyor. |
| Adobe | Illustrator, Photoshop, InDesign, Premiere 2027 kurulu | Durumları aşağıda. |
| MAMP | Kurulu değil | README'deki Mac adımı XAMPP for macOS olarak güncellenmeli. |

**macOS notu:** Apache `daemon` kullanıcısıyla çalışır ve `~/Desktop` klasörüne erişimi macOS izinleri yüzünden genelde engellidir. Bu yüzden `htdocs` içine sembolik bağ vermek güvenilir değil. Önerim: geliştirme sırasında PHP yerleşik sunucusu (`127.0.0.1` + erişim engelleyen router). Apache testi için onayınla `/Applications/XAMPP/htdocs/rodaj` klasörüne geliştirme dosyaları hariç kopyalayan bir senkron betiği.

### 1.3 MCP smoke test sonuçları (yalnızca okuma, sahne/belge değiştirilmedi)
| Araç | Yapılan zararsız test | Sonuç |
|---|---|---|
| **Blender** | `get_addon_status`, `get_scene_info` | ✅ Çalışıyor. Eklenti 2.1 güncel, protokol 17. Sahne: varsayılan Cube, Light, Camera; dosya kaydedilmemiş. Telemetri **kapalı**. Kütüphaneler: Poly Haven açık (CC0); Sketchfab ve Poly Pizza kapalı. Ücretli 3D üreticiler (Tripo, Hunyuan, Hyper3D, Meshy) **kapalı**. Bu, özgün model hedefiyle uyumlu. |
| **Illustrator** | `ListDocuments` | ⚠️ Uygulama açık ama **bir modal diyalog açık**. MCP komutu reddetti. Diyaloğu kapatman gerekiyor, sonra yeniden test edeceğim. |
| **Photoshop** | `photoshop_status` (probe kapalı, uygulamayı başlatmamak için) | ⚠️ MCP sunucusu yanıt veriyor, Photoshop **çalışmıyor**. Uygulamayla gerçek iletişim test edilmedi. Gerektiğinde açılıp test edilecek. |
| **InDesign** | `indesign_status` (probe kapalı) | ⚠️ MCP sunucusu yanıt veriyor, InDesign **çalışmıyor**. Yalnızca istenirse rapor için kullanılacak. |
| **Figma** | `whoami` | ✅ Kimlik doğrulandı. Starter plan, Full seat. Yazma araçları (`use_figma`, `create_new_file`, `generate_figma_design`) oturumda görünüyor ama **henüz denenmedi**. |
| **Playwright** | `http://localhost/` aç, başlığı oku, kapat | ✅ Çalışıyor. Başlık "Index of /". Tek konsol hatası favicon 404. **Not:** Playwright, proje klasörüne `.playwright-mcp/` çıktı klasörü yazıyor. Benim oluşturduğum test dosyalarını sildim; bu klasör `.gitignore`'a eklenecek. |
| **Chrome DevTools** | `list_pages`, izole bağlamda `localhost` aç, konsolu oku, kapat | ✅ Çalışıyor. Aynı favicon 404 görüldü. |
| **Context7** | Three.js ve GSAP kütüphane kimliği çözümleme | ✅ Çalışıyor. `/mrdoob/three.js` ve `/websites/gsap` (ya da `/greensock/gsap`) kullanılabilir. |
| **Codebase Memory** | `list_projects` | ✅ Çalışıyor. Rodaj henüz indekslenmedi (kod yok). Başka projelerin kayıtları görünüyor ama dokunulmadı. YAML başlığını kontrol ettim; `SKILL.md` geçerli görünüyor. CLAUDE.md'deki "YAML Skill uyarısı"nı bu oturumda yeniden üretemedim. |
| **Canva** | Araç listesi görünüyor | ⏸️ Çağrılmadı. Yalnızca istenirse sunum için kullanılacak; mevcut tasarımlara dokunulmayacak. |
| Built-in browser | Referans sitelerin ekran görüntüsü | ✅ Çalışıyor. |

İlgisiz MCP'ler (Premiere, Roblox, Higgsfield, ElevenLabs, Shopify vb.) bu projede **kullanılmayacak**. Ücretli üretim araçlarının hiçbiri çağrılmayacak.

### 1.4 Skills incelemesi
`~/.claude/skills` altındaki `gsap-*` (8), `threejs-*` (13) ve `codebase-memory` paketlerini taradım. Dış adrese veri gönderme, anahtar/parola isteme veya yıkıcı komut içeren talimat **bulunmadı**. Kullanılacaklar:

- **Tasarım:** `frontend-design`
- **GSAP:** `gsap-core`, `gsap-timeline`, `gsap-scrolltrigger`, `gsap-performance`, `gsap-utils`
- **Three.js:** `threejs-fundamentals`, `-loaders`, `-lighting`, `-materials`, `-interaction`, `-animation`, `-performance`, `-asset-pipeline`; gerekirse `-shaders` (far ışığı süpürmesi gibi tek bir efekt için)
- **Test:** `browser-automation`
- **Kullanılmayacak:** `gsap-react`, `gsap-frameworks`, `threejs-react-three-fiber` (React yok); büyük ihtimalle `threejs-postprocessing` (gereksiz post-processing'den kaçınılacak)

**Lisans notu:** `gsap-plugins` skill'i GSAP'in ve ScrollTrigger dahil tüm eklentilerinin artık ücretsiz olduğunu söylüyor. Ancak GSAP lisansı MIT değil, kendine ait bir "Standard License". Public depoda `assets/vendor` içine kopyalamadan önce `node_modules/gsap` içindeki lisans metni okunup yeniden dağıtım izni doğrulanacak ve README'ye yazılacak.

### 1.5 Referans siteler (yalnızca yaklaşım; kod, metin ve varlık kopyalanmayacak)
- **Lusion:** Koyu stüdyo zemininde tek bir güçlü 3D kompozisyon, yuvarlatılmış tek çerçeve içinde WebGL, çok sade üst bar, küçük teknik etiketler ("scroll to explore" gibi), köşe artı işaretleriyle grid hissi. → Rodaj'a: tek kahraman sahne, ölçülü UI, ince grid işaretleri.
- **Hasan Alp Güngör:** Görülen üst kısımda gerçek ilerlemeye bağlı minimal yükleme ekranı (çizgi + yüzde) ve koyu, bilgi yoğun kart düzeni var. Mekanik ayrılma fikri CLAUDE.md'deki tanımdan alınıyor; sayfanın o kısmını bu oturumda doğrudan gözlemlemedim. Sitedeki cam efektli kartlar CLAUDE.md'nin "rastgele cam efekti" yasağıyla çeliştiği için **alınmayacak**. → Rodaj'a: dürüst yükleme göstergesi, scroll ile parça parça anlatım.
- **Lando Norris:** Ekranı taşan dev serif/sans karışık başlıklar, tek vurgulu neon renk, el yazısı jesti, motor sporu enerjisi. → Rodaj'a: ekran genişliğinde "RODAJ" tipografisi, tek vurgu rengi (turuncu), yarış numarası/teknik kod estetiği. İmza ve kişi görselleri gibi markaya özgü öğeler alınmayacak.

---

## 2. Kapsam haritası (README + CLAUDE.md → uygulama kararı)

| # | Zorunlu madde | Uygulama kararı |
|---|---|---|
| 1 | CRUD + değişmeyen `id` | `id = bin2hex(random_bytes(8))`. Liste sırası kimlik olarak kullanılmaz. Alanlar: `id, kullanici_id, tur, tarih, km, ucret, not, olusturma, guncelleme`. |
| 2 | Kilometreye göre uyarı | Tür başına son geçerli kayıt = en yüksek km (eşitlikte en yeni tarih, sonra `guncelleme`). `kalan = son_km + aralik − guncel_km`. Aralıklar ve eşik **tek dosyada**: `lib/ayarlar.php`. Kayıt olmayan tür ayrı listede "Kayıt yok" olarak gösterilir. |
| 3 | Filtre + toplam | GET: `tur`, `baslangic`, `bitis`. İki ayrı özet kutusu: "Tüm kayıtlar" ve "Filtrelenmiş kayıtlar" (adet + toplam ₺). Toplam kuruş cinsinden tamsayıyla hesaplanır, kayan nokta hatası olmaz. |
| 4 | JSON kalıcılık | `data/bakim.json`, `data/kullanicilar.json`. Kilit + geçici dosya + atomik `rename`. Ayrıntılar §3.2'de. |
| 5 | Giriş/çıkış | `password_hash` / `password_verify` (`PASSWORD_DEFAULT`), girişte `session_regenerate_id(true)`, çıkış POST + CSRF ile. Demo hesap: `demo@rodaj.test`, yalnızca sentetik. |
| 6 | localStorage | Anahtar: `rodaj.filtre.v1` → `{tur, baslangic, bitis}`. Yeniden açılışta URL'de filtre yoksa geri yüklenir, geri yüklenen değerler doğrulanır. "Filtreyi temizle" kaydı siler. Kimlik, oturum ve parola asla yazılmaz (testle kanıtlanacak). |
| 7 | Doğrulama | İstemci: HTML öznitelikleri + Türkçe JS mesajları. Sunucu asıl otoritedir: zorunlu alan, tip, negatif değer, geçersiz/gelecek tarih, beyaz listede olmayan tür, bilinmeyen `id`, uzunluk sınırı. |
| 8 | Git / public repo | Yalnızca sentetik veri. Push ve depo oluşturma onaya bağlı. |

### 2.1 Bakım türleri ve örnek aralıklar (öneri, düzenlenebilir)
Uygulamada şu not açıkça yazılacak: *"Aralıklar örnek değerlerdir; motosikletinizin üretici bakım kılavuzunun yerini tutmaz."*

| Anahtar | Etiket | Örnek aralık | 3D düğüm |
|---|---|---|---|
| `yag` | Motor yağı | 6.000 km | `motor` |
| `yag_filtresi` | Yağ filtresi | 12.000 km | `motor` |
| `zincir` | Zincir bakımı | 1.000 km | `zincir` |
| `lastik` | Lastik | 12.000 km | `teker_on`, `teker_arka` |
| `balata` | Fren balatası | 10.000 km | `fren_on`, `fren_arka` |
| `hava_filtresi` | Hava filtresi | 12.000 km | `motor` (hava kutusu) |
| `buji` | Buji | 12.000 km | `motor` |
| `diger` | Diğer | aralık yok | uyarıya dahil değil |

### 2.2 Durum kuralları (tek yerde tanımlı, `YAKLASAN_ESIK_KM = 500` önerisi)
| Koşul | Durum | Gösterim |
|---|---|---|
| Türde kayıt yok | `kayit_yok` | Gri, kesik çerçeve, "Kayıt yok". Uydurma durum gösterilmez. |
| `kalan < 0` | `geciken` | Kırmızı + "X km gecikti" |
| `kalan == 0` | `geciken` | Kırmızı + "Bakım zamanı geldi" |
| `0 < kalan ≤ eşik` (tam eşik dahil) | `yaklasan` | Amber + "X km kaldı" |
| `kalan > eşik` | `guncel` | Açık renk + "X km kaldı" |
| Güncel km, son kaydın km'sinden küçük | Doğrulama uyarısı | "Güncel kilometre son bakım kaydından küçük olamaz" |

Sınır testleri: kayıt yok, kalan = eşik+1, kalan = eşik, kalan = 1, kalan = 0, kalan = −1.

**Güncel km nerede saklanacak:** Kullanıcı kaydında (`kullanicilar.json` → `guncel_km`), POST + CSRF ile güncellenir. Varsayılan değer en yüksek kayıt km'si. localStorage'a yazılmaz.

---

## 3. Teknik mimari

### 3.1 Dosya yapısı (README düzeni korunur, ekler işaretli)
```
rodaj/
├── data/
│   ├── .htaccess            (+) Require all denied
│   ├── bakim.json           sentetik demo kayıtları
│   └── kullanicilar.json    demo hesap (hash)
├── lib/
│   ├── .htaccess            (+) Require all denied
│   ├── ayarlar.php          (+) türler, aralıklar, eşik, sabit yollar
│   ├── veri.php             JSON okuma/yazma, kilit, atomik yazma
│   ├── oturum.php           session, CSRF, giriş zorunluluğu
│   ├── dogrulama.php        (+) sunucu doğrulama kuralları
│   ├── bakim.php            (+) durum hesapları, filtre, toplam
│   └── gorunum.php          (+) e() escape, ortak üst/alt şablon
├── assets/
│   ├── app.js               localStorage filtre tercihi + istemci doğrulama
│   ├── css/                 (+) rodaj.css (tokens, grid, bileşenler)
│   ├── js/                  (+) sahne.js (3D), anlatim.js (GSAP), garaj.js
│   ├── fonts/               (+) self-host woff2 + OFL lisansları
│   ├── models/              (+) rodaj-motosiklet.glb
│   ├── img/                 (+) poster (fallback), logo, favicon
│   └── vendor/              (+) three, gsap (sabit sürüm kopyaları + lisanslar)
├── tasarim/                 (+) .blend, .ai/.svg kaynakları, prototip (web'e kapalı)
├── testler/                 (+) PHP birim testleri, HTTP testleri (web'e kapalı)
├── anasayfa.php             (+) tanıtım + 3D anlatım (herkese açık)
├── index.php                bakım paneli: durumlar, garaj, filtre, liste, özetler
├── ekle.php / duzenle.php / sil.php / giris.php
├── router.php               (+) PHP yerleşik sunucusu için erişim engelleyici
├── .htaccess                (+) -Indexes, gizli dosya/klasör engeli, güvenlik başlıkları
├── package.json + package-lock.json   (+) yalnızca geliştirme
├── .gitignore
└── README.md
```

### 3.2 Veri katmanı (`lib/veri.php`)
- Sabit yollar `__DIR__` üzerinden. HTTP'den yol kabul edilmez. Test için veri dizini **yalnızca CLI'da** tanımlanan bir sabitle değiştirilebilir.
- **Okuma:** `data/.kilit` üzerinde `flock(LOCK_SH)` → `file_get_contents` → `json_decode(..., JSON_THROW_ON_ERROR)` → şema kontrolü (dizi mi, alanlar doğru mu). Hata olursa `VeriHatasi` istisnası fırlatılır, kullanıcıya Türkçe mesaj gösterilir, **yazma yapılmaz**.
- **Yazma (oku-değiştir-yaz):** tek bir `LOCK_EX` altında yapılır. Önce güncel dosya yeniden okunup doğrulanır, sonra aynı dizinde `tempnam` ile geçici dosya oluşturulur, `fwrite` + `fflush` yapılır, uzunluk doğrulanır, ardından `rename` ile atomik değiştirilir. Hata olursa geçici dosya silinir ve eski veri olduğu gibi kalır. (`fsync` PHP 8.0'da yok. Bu sınırlama README'de dürüstçe belirtilecek.)
- Kilit veya izin hatası (`data/` yazılamaz) olursa anlaşılır bir mesaj gösterilir. XAMPP için klasör izni README'de anlatılacak.

### 3.3 Güvenlik
- Her çıktı `e()` = `htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` ile basılır. Garaj verisi `json_encode(..., JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)` ile gömülür.
- Tüm değiştiren işlemler (ekle, düzenle, sil, km güncelle, çıkış) **POST + CSRF** (`random_bytes`, `hash_equals`) ile çalışır. GET ile silme yok. JS kapalıysa `sil.php?id=` yalnızca onay formunu gösterir.
- Session ayarları: `use_strict_mode=1`, `cookie_httponly=1`, `cookie_samesite=Lax`, HTTPS'te `secure`. Girişte `session_regenerate_id(true)`. Çıkışta `$_SESSION = []`, çerez silme ve `session_destroy()`.
- Yetkisiz istekler: sayfalar `giris.php`'ye yönlendirir, oturumsuz POST'lar 403 alır. Kayıtlar `kullanici_id` ile sahiplik kontrolünden geçer.
- Giriş denemesine basit oturum tabanlı gecikme. Hata mesajı genel tutulur: "E-posta veya parola hatalı".
- Başlıklar: `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `frame-ancestors 'none'`. Tüm varlıklar yerel olduğu için CSP `'self'` olur; import map için hash eklenir.
- **Erişim engeli:** `.htaccess` dosyaları `data/`, `lib/`, `testler/`, `tasarim/`, `node_modules/`, `.git`, `*.md`, `package*.json`, `.blend`, `router.php` erişimini engeller ve `Options -Indexes` ayarlar. `router.php` yerleşik sunucuda aynı kuralları uygular. Her ikisi de `curl` testleriyle doğrulanır (`/data/bakim.json` → 403/404).

### 3.4 Sayfalar
- **`anasayfa.php`:** Herkese açık tanıtım (3D + GSAP), "Panele gir" CTA'sı. 3D yüklenmese bile metin ve CTA çalışır.
- **`giris.php`:** Giriş formu ve çıkış işlemi (README'deki gibi aynı dosyada).
- **`index.php`:** Giriş gerekir. Sırayla: güncel km formu → bakım durum listesi (2D, her zaman çalışır) → 3D garaj (aşamalı iyileştirme, isteğe bağlı) → filtre formu → kayıt tablosu → iki özet kutusu.
- **`ekle.php` / `duzenle.php`:** Ortak form bileşeni. Hata olduğunda girilen değerler korunur ve alan bazında Türkçe mesaj gösterilir.

---

## 4. Tasarım sistemi (taslak; Aşama 3'te görsel olarak sunulacak)

### 4.1 Renk ve kontrast (WCAG hesabı yapıldı)
| Token | Değer | Kullanım | Kontrast notu |
|---|---|---|---|
| `--karbon` | `#101010` | Zemin | — |
| `--grafit` | `#242424` | Yüzey/ayraç | — |
| `--kirik-beyaz` | `#EDECE7` | Ana metin | Karbon üzerinde çok yüksek kontrast |
| `--turuncu` | `#FF5500` | Marka vurgusu, odak halkası, CTA | Karbon üzerinde ≈ 5.9:1 ✅. Kırık beyaz üzerinde ≈ 2.7:1 ❌, açık zeminde metin rengi olarak kullanılmayacak. |
| `--titanyum` | `#66676A` | Çizgi, pasif öğe | Karbon üzerinde ≈ 3.3:1. Küçük metinde yetersiz; küçük metin için açık ton (≈ `#8E8F92`) kullanılacak. |

**Durum renkleri marka turuncusundan ayrı tutulacak**, böylece "marka" ile "uyarı" karışmaz: geciken = kırmızı, yaklaşan = amber, güncel = kırık beyaz/yeşilimsi, kayıt yok = titanyum ve kesik çizgi. Durum her zaman **renk + metin + şekil/ikon** ile birlikte gösterilir.

### 4.2 Tipografi (lisans kontrolü zorunlu)
- Fontlar self-host edilecek, bu yüzden **SIL OFL** lisanslı fontlar seçilecek. Adobe Fonts kitleri uzaktan yüklendiği ve dosya olarak dağıtılamadığı için yerel sunma kuralıyla uyuşmuyor.
- Aday fontlar: geniş/dar eksenli değişken grotesk (ör. Archivo) ile dev başlık ve gövde; teknik etiketler için monospace (ör. JetBrains Mono ya da IBM Plex Mono). Seçimden önce **Türkçe glif** kontrolü yapılacak (ğ, ş, ı, İ, ç, ö, ü) ve OFL metni `assets/fonts/` içine konacak.

### 4.3 Dil ve yerleşim
- 12 kolonlu disiplinli grid. Ekranı taşan "RODAJ" başlığı. Teknik etiketler `RDJ-01 · MOTOR · 6.000 KM` biçiminde.
- Yalnızca anlamlı çerçeveler; her öğeye yuvarlak kutu konmayacak. Gradient, parlama ve cam efekti kullanılmayacak.
- Panel tarafında yoğun ve okunaklı tablo, büyük dokunma alanları, görünür odak, mobilde kart görünümüne geçen liste.

### 4.4 Logo (Illustrator)
2–3 özgün yön sunulacak. Fikirler: devir göstergesi ibresinden türeyen "R" monogramı, zincir baklası ile yol çizgisinin kesişimi, rodaj (alıştırma) dönemine gönderme yapan kademeli çizgiler. Çıktılar: yatay logo, kompakt işaret, `favicon.svg` + PNG. ® işareti kullanılmayacak. Kaynak dosya `tasarim/logo/` altında tutulacak.

### 4.5 Figma
Starter plan yazma araçları oturumda görünüyor. **Birincil prototip HTML/CSS** olacak, çünkü gerçek teslimat bu. İstersen statik prototip ekranları Figma'ya da aktarılabilir. Bu yapılmadıkça "Figma dosyası oluşturuldu" denmeyecek.

---

## 5. 3D deneyim planı

### 5.1 Model (Blender MCP, tamamen özgün)
- Sketchfab ve üreticiler kapalı. Poly Haven'da uygun motosiklet modeli olduğunu varsaymıyorum. Bu yüzden **Python ile prosedürel, özgün, genel bir naked/standart motosiklet** modellenecek: şasi, depo, sele, motor bloğu, egzoz, ön çatal, gidon, far, jantlar, diskler, kaliperler, zincir ve dişliler.
- Düğüm adları sabit olacak: `motor`, `zincir`, `fren_on`, `fren_arka`, `teker_on`, `teker_arka`, `govde`. Hotspot için `nokta_<tur>` adlı boş nesneler eklenecek. Patlatılmış görünüm ofsetleri glTF `extras` alanında taşınacak, böylece JS sabit sayı tutmaz.
- Sıra: önce **düşük detaylı prototip GLB** (çalışan zincir: Blender → GLB → Three.js), sonra kalite artırımı (bevel, materyaller, stüdyo ışığı).
- Kaynak: `tasarim/blender/rodaj-motosiklet.blend` (web'e kapalı). Dağıtım: `assets/models/rodaj-motosiklet.glb`, `gltf-transform` ile optimize edilecek (meshopt + quantize). Hedef birkaç MB'ın altında; gerçek boyut ölçülüp raporlanacak.
- Poster/fallback görseli Blender'ın kendi render motoruyla yerelde üretilecek. Ücretli `generate_image` kullanılmayacak.

### 5.2 Three.js katmanı
- Paket yöneticisi ile **sabit sürüm** + `package-lock.json`. Gerekli modüller `assets/vendor/` içine kopyalanacak ve **import map** ile yüklenecek. Bundler ve CDN yok.
- `WebGLRenderer`, piksel oranı sınırı (masaüstü ≤ 1.5, mobil ≤ 1.25), tone mapping, `RoomEnvironment` + PMREM (ek HDRI dosyası gerekmez), birkaç yönlü stüdyo ışığı ve far ışığı.
- Performans: `IntersectionObserver` ve `visibilitychange` ile görünmeyen sahne durdurulur; garajda talep üzerine render yapılır; sayfadan çıkışta `dispose` edilir. Draw call, üçgen ve bellek değerleri `renderer.info` ile ölçülür.
- WebGL desteği yoksa, model yüklenemezse ya da `prefers-reduced-motion` açıksa statik poster gösterilir ve tüm PHP işlevleri çalışmaya devam eder. CRUD ve giriş hiçbir durumda 3D'yi beklemez.

### 5.3 Anlatım (`anasayfa.php`, GSAP + ScrollTrigger)
1. **Giriş:** `LoadingManager` ile gerçek ilerleme gösterilir, her an "Geç" butonu var. Karanlıkta far yanar, stüdyo ışığı motosikleti ortaya çıkarır, dev RODAJ tipografisi belirir.
2. **Motor:** yağ, yağ filtresi, hava filtresi ve buji (motor bloğu ayrılır).
3. **Zincir:** zincir ve dişliler ayrılır, zincir bakım aralığı anlatılır.
4. **Fren:** balata, kaliper ve disk ayrılır.
5. **Teker:** lastik; tekerler dışa açılır.
6. **Birleşme:** parçalar yerine döner, "Bakımını takip et" CTA'sı gelir.

Scrub'lı tek bir timeline kullanılacak. `gsap.matchMedia()` ile reduced-motion durumunda animasyonsuz, statik bölümler gösterilir. Her bölümün metni gerçek bakım türüne bağlıdır.

### 5.4 Garaj (`index.php` içinde)
- PHP, bakım durumlarını sayfaya JSON olarak gömer (ek API gerekmez). Hotspot'lar durum rengini ve metnini alır.
- Hotspot'lar **HTML butonlarıdır** ve 3D noktanın ekran izdüşümüne konumlanır. Böylece klavye ve ekran okuyucu erişimi kolaylaşır; raycast fareyle tıklama için ek olarak kullanılır.
- Tıklama, ilgili `tur` filtresini uygular ve kayıt geçmişine kaydırır. Aynı işlem 2D durum listesinden de yapılabilir.
- Veri yoksa nokta "Kayıt yok" olarak görünür. Durum uydurulmaz.

---

## 6. Test planı

| Katman | Araç | Kapsam |
|---|---|---|
| PHP sözdizimi | `php -l` (8.5) + XAMPP `php -l` (8.0) | Tüm `.php` dosyaları |
| Birim/işlev | `php testler/calistir.php` (sade assert betiği, geçici veri dizini) | Durum sınırları, filtre ve toplam, doğrulama kuralları, benzersiz ID, bozuk JSON'da yazma reddi, atomik yazma, eşzamanlı yazma (paralel süreçlerle) |
| HTTP | `curl` betiği (yerleşik sunucu + Apache) | Doğrudan JSON erişimi reddi, gizli klasörler, oturumsuz sayfa/POST, CSRF'siz POST, geçersiz ID |
| E2E | Playwright MCP | Giriş (geçerli/geçersiz), çıkış, CRUD, filtre + localStorage geri yükleme, localStorage'da parola/yetki olmaması, XSS içeren not, mobil görünüm, klavye ile gezinme, reduced motion, WebGL kapalı (`getContext` engeli), GLB 404 fallback |
| Performans | Chrome DevTools | Konsol/network hataları, performance trace, FPS, Lighthouse; GLB boyutu ve draw call ölçümü |

Ölçülen sonuçlar README'ye gerçek değerleriyle yazılacak. Hedef tutmazsa bu açıkça belirtilecek.

---

## 7. Aşamalar ve kapılar

| Aşama | İçerik | Kapı (bitti sayılma koşulu) |
|---|---|---|
| **1. Keşif** | Bu belge | ✅ Senin onayın |
| **2. Çekirdek** | README yeniden adlandırma, `git init`, `.gitignore`, `lib/*`, giriş/çıkış, CRUD, doğrulama, filtre/toplam, uyarılar, localStorage, `.htaccess` + `router.php`; sade ama tam çalışan 2D arayüz | PHP lint (8.0 + 8.5), birim testleri yeşil, HTTP erişim testleri geçiyor, README durum kutuları dürüstçe işaretlendi |
| **3. Tasarım** | Font seçimi + lisanslar, renk token'ları, logo (Illustrator), masaüstü/mobil statik prototip | Görsel kararlar sana gösterildi ve onaylandı |
| **4. 3D** | Blender prototip GLB → Three.js sahnesi → GSAP anlatımı → kalite artırımı | GLB boyutu ve draw call ölçüldü; fallback çalışıyor |
| **5. Entegrasyon** | Anasayfa, garaj eşleştirmesi, panel stilleri, erişilebilirlik, reduced motion | Tüm özellikler gerçek JSON verisiyle çalışıyor |
| **6. Test** | Playwright senaryoları, DevTools ölçümleri, ekran görüntüleri | Kabul testleri (CLAUDE.md §8) raporlandı |
| **7. Teslim** | README (kurulum, demo, lisanslar, AI/MCP beyanı, test sonuçları), `git status` ve gizli veri kontrolü | Push/teslim yalnızca senin onayınla |

---

## 8. Kararını bekleyen konular

1. **Hocanın özgün yönergesi:** Elinde varsa klasöre eklersen uyuşmazlıkları kontrol ederim.
2. **README adı:** `README(1).md` → `README.md` olarak değiştireyim mi?
3. **Git:** Aşama 2 başında yerelde `git init` yapayım mı? (Uzak depo ve push yok.)
4. **Apache testi:** Onaylarsan `/Applications/XAMPP/htdocs/rodaj` klasörüne geliştirme dosyalarını hariç tutan bir senkron betiği kullanırım. Bu proje klasörü dışında bir yazma işlemi.
5. **Illustrator:** Açık olan modal diyaloğu kapatmalısın; sonra testi tekrarlarım.
6. **Demo verisi:** Sentetik `data/bakim.json` ve `data/kullanicilar.json` depoya dahil edilsin mi? Önerim evet; hoca klonlayıp hemen çalıştırabilir.
7. **Aralık ve eşik değerleri:** §2.1–2.2'deki örnek değerler uygun mu?
