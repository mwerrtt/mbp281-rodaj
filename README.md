<p align="center">
  <img src="docs/rodaj-kapak.png" alt="Rodaj — motosiklet bakım, kilometre ve masraf yönetimi" width="100%">
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.0%2B-202021?style=flat-square&logo=php&logoColor=EDECE7" alt="PHP 8.0+">
  <img src="https://img.shields.io/badge/JavaScript-Vanilla-202021?style=flat-square&logo=javascript&logoColor=EDECE7" alt="Vanilla JavaScript">
  <img src="https://img.shields.io/badge/Veri-JSON-202021?style=flat-square" alt="JSON">
  <img src="https://img.shields.io/badge/MBP-281-F54754?style=flat-square" alt="MBP 281">
</p>

# Rodaj

**Dijital servis defterin. Her kilometrede.**

Rodaj, motosiklet sahiplerinin bakım geçmişini, kilometre bilgilerini, bakım planlarını ve masraflarını tek bir yerden yönetmesini sağlayan PHP ve JSON tabanlı bir web uygulamasıdır.

İzmir Ekonomi Üniversitesi · MBP 281 — İnternet Programcılığı II · 2026–2027 Güz dönemi projesi.

[Ekranlar](#ekranlar) · [Özellikler](#özellikler) · [Kurulum](#kurulum) · [Deneme hesabı](#deneme-hesabı) · [Testler](#testler) · [Veriler ve tercihler](#veriler-ve-tercihler)

## Ekranlar

<p align="center"><img src="docs/ekran/kontrol-merkezi.webp" width="100%" alt="Kontrol merkezi: güncel kilometre, sıradaki bakım ve kilometre cetveli"></p>

<table>
<tr>
<td width="50%" valign="top"><img src="docs/ekran/garaj.webp" width="100%" alt="Dijital garajda Yamaha MT-07"><br><b>Dijital garaj</b><br>Model bilgileri, katalog fotoğrafı veya kendi fotoğrafın</td>
<td width="50%" valign="top"><img src="docs/ekran/bakim-plani.webp" width="100%" alt="Geciken ve yaklaşan bakımların listesi"><br><b>Bakım planı</b><br>Geciken ve yaklaşan bakımlar, kalan kilometre</td>
</tr>
<tr>
<td width="50%" valign="top"><img src="docs/ekran/masraflar.webp" width="100%" alt="Aylık harcama grafiği"><br><b>Masraflar</b><br>Aylık harcama ve kilometre başına maliyet</td>
<td width="50%" valign="top"><img src="docs/ekran/kontrol-merkezi-koyu.webp" width="100%" alt="Kontrol merkezinin koyu teması"><br><b>Koyu tema</b><br>Açık, koyu veya sistem teması</td>
</tr>
</table>

Ekranlar depodaki sentetik demo hesabıyla alındı. Garajdaki motosiklet fotoğrafı: Na-Thur, CC BY-SA 3.0, Wikimedia Commons ([kaynaklar](assets/images/motorcycles/KAYNAKLAR.md)).

## Sayılarla Rodaj

| Marka | Model | Commons fotoğrafı bulunan model | Birim testleri | HTTP testleri |
| :---: | :---: | :---: | :---: | :---: |
| **25** | **512** | **70** | **107/107** | **108/108** |

Model sayısı temel ve üretici kataloglarının birleştirilmiş kapsamıdır. Üretici fotoğrafları depoda bulunmaz. Test sonuçları mevcut geliştirme kayıtlarına dayanır.

## Özellikler

| Modül | İşlev |
| --- | --- |
| Kontrol merkezi | Güncel kilometre, bakım durumu, sıradaki bakımlar ve masraf özeti |
| Bakım geçmişi | Ekleme, düzenleme, silme, arama, tarih ve tür filtreleri |
| Bakım planı | Düzenlenebilir kilometre ve süre aralıkları, yaklaşan ve geciken bakım uyarıları |
| Takvim | Yapılan, planlanan ve tahmini bakım günleri |
| Dijital garaj | Marka, model, yıl, renk, katalog fotoğrafı ve kişisel fotoğraf |
| Masraf analizi | Aylık, yıllık ve kategori bazlı grafikler |
| Bildirimler | Uygulama içi bakım uyarıları |
| Raporlama | CSV dışa aktarma ve yazdırılabilir bakım raporu |

Açık, koyu ve sistem teması; mobil gezinme; Türkçe doğrulama mesajları; azaltılmış hareket tercihi desteği. Temel işlemler JavaScript kapalıyken de çalışır.

## Kurulum

### XAMPP ile

1. Proje klasörünü `mbp281-rodaj` adıyla XAMPP’ın `htdocs` dizinine yerleştirin. Varsayılan dizin Windows’ta `C:\xampp\htdocs`, macOS’ta `/Applications/XAMPP/xamppfiles/htdocs` dizinidir.
2. XAMPP panelinden Apache’yi başlatın. PHP 8.0 veya üzeri, GD ve mbstring eklentileri etkin olmalı. Apache’nin `.htaccess` kurallarını okuyabilmesi ve `data/` dizinine yazabilmesi gerekir.
3. Tarayıcıda `http://localhost/mbp281-rodaj/` adresini açın. Apache 8080 portundaysa adres `http://localhost:8080/mbp281-rodaj/` olur. Aşağıdaki deneme hesabıyla giriş yapın.

### PHP yerleşik sunucusuyla

```bash
git clone https://github.com/mwerrtt/mbp281-rodaj.git
cd mbp281-rodaj
php -d upload_max_filesize=8M -d post_max_size=10M -S 127.0.0.1:8000 router.php
```

Tarayıcıda `http://127.0.0.1:8000/` adresini açın. PHP ve GD eklentisi gereklidir. Yerleşik sunucu yalnızca yerel geliştirme içindir; erişim kuralları için `router.php` kullanılmalıdır. GitHub Pages PHP çalıştırmaz.

## Deneme hesabı

| E-posta | Parola |
| --- | --- |
| `demo@rodaj.test` | `Rodaj2026!` |

Yalnızca sentetik demo verileri için hazırlanmış test hesabıdır. Gerçek kullanım için güvenli bir kimlik bilgisi değildir. Kişisel kayıtları commit etmeyin.

## Teknolojiler ve mimari

```text
Tarayıcı (HTML / CSS / JavaScript)
                 │
                 ▼
        PHP sayfaları ve oturum
                 │
                 ▼
     Doğrulama / bakım hesapları
                 │
                 ▼
       JSON veri katmanı (data/)
```

PHP 8.0+, GD, HTML, CSS, Vanilla JavaScript, JSON, localStorage. Veri yazımında dosya kilidi ve atomik değiştirme; oturumlarda parola hash'i, CSRF koruması ve HTML çıktılarında escape kullanılır.

## Veriler ve tercihler

PHP, bakım kayıtlarını `data/bakim.json` dosyasına, demo hesabını ve kullanıcıya ait garaj ayarlarını `data/kullanicilar.json` dosyasına kaydeder. Depo, çalışmaya hazır sentetik örnek veriler içerir.

Tarayıcı, tema seçimini `rodaj.tema` anahtarında saklar ve sonraki açılışta uygular. Bakım geçmişindeki filtre ve sıralama tercihleri `rodaj.filtre.v1` anahtarında saklanır ve geçmiş sayfasına yeniden girildiğinde geri yüklenir.

## Testler

```bash
php testler/calistir.php
bash testler/http-calistir.sh
```

| Kontrol | Belgelenen sonuç |
| --- | --- |
| PHP 8.0 ve 8.5 birim testleri | 107/107 |
| HTTP işlev ve güvenlik testleri | 108/108 |
| Apache/XAMPP HTTP testleri | 108/108 |

Ayrıntılı sonuçlar ve ölçüm koşulları: [Geliştirme günlüğü](GELISTIRME_GUNLUGU.md).

## Kaynaklar ve notlar

- [Marka ve tasarım sistemi](tasarim/MARKA.md).
- [Fotoğraf kaynakları ve lisansları](assets/images/motorcycles/KAYNAKLAR.md).
- Kapaktaki gerçek KTM 1290 Super Duke R fotoğrafı: [KTM AG, 2016 Special Edition](https://commons.wikimedia.org/wiki/File:KTM_1290_Super_Duke_R_Special_Edition_MY_2016_(RGB).jpg), [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0). Fotoğraf ölçeklenerek kapak kompozisyonuna yerleştirilmiştir; fotoğrafın uyarlaması aynı lisansla paylaşılır.

Bu proje eğitim amaçlıdır. Bakım aralıkları örnek niteliğindedir; üretici bakım kılavuzunun yerine geçmez. Geliştirmede Claude Code ve diğer yardımcı araçlar kullanılmıştır; ayrıntılar geliştirme günlüğünde yer alır.

---

<p align="center"><strong>RODAJ · MBP 281</strong></p>
