#!/usr/bin/env python3
"""Rodaj README kapağı: gerçek fotoğrafı ve mevcut marka işaretini birleştirir.
Proje kökünde: python3 /path/to/rodaj_kapak.py
"""
from pathlib import Path
import base64, mimetypes, argparse, re

def data_uri(path):
    return 'data:'+ (mimetypes.guess_type(str(path))[0] or 'application/octet-stream')+';base64,'+base64.b64encode(path.read_bytes()).decode('ascii')

def build(photo, logo, model_year='2016', credit='KTM AG · CC BY-SA 4.0'):
    source = logo.read_text(encoding='utf-8')
    path = re.search(r'<path\b[^>]*/>', source).group(0)
    img = data_uri(photo)
    return f'''<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 1600 620" width="1600" height="620" role="img" aria-labelledby="title desc">
<title id="title">Rodaj — Motosiklet bakım ve masraf yönetimi</title>
<desc id="desc">Rodaj marka işareti, proje bilgileri ve KTM 1290 Super Duke R gerçek ürün fotoğrafı. Fotoğraf: {credit}.</desc>
<rect width="1600" height="620" fill="#101010"/>
<path d="M0 0H1600V7H0Z" fill="#f54754"/>
<rect x="1" y="8" width="1598" height="611" fill="none" stroke="#2f2f31"/>
<g font-family="Archivo, Arial, sans-serif">
 <g transform="translate(56 48) scale(.28)">{path}</g>
 <text x="146" y="70" fill="#edece7" font-size="18" font-weight="700" letter-spacing="2">RODAJ / MBP 281</text>
 <text x="146" y="92" fill="#a3a4a6" font-size="14">İnternet Programcılığı II</text>
 <path d="M56 127H597" stroke="#2f2f31"/>
 <text x="54" y="227" font-size="105" font-weight="900" letter-spacing="-5" fill="#edece7">RODAJ</text>
 <rect x="57" y="252" width="52" height="5" fill="#f54754"/>
 <text x="56" y="305" fill="#edece7" font-size="31" font-weight="700">Motosiklet bakım,</text>
 <text x="56" y="343" fill="#edece7" font-size="31" font-weight="700">kilometre ve masraf yönetimi.</text>
 <text x="56" y="386" fill="#a3a4a6" font-size="18">Dijital servis defterin. Her kilometrede.</text>
 <g font-size="17" font-weight="700">
  <rect x="56" y="428" width="163" height="41" fill="#202021" stroke="#2f2f31"/><rect x="56" y="428" width="3" height="41" fill="#f54754"/><text x="72" y="454" fill="#edece7">BAKIM TAKİBİ</text>
  <rect x="230" y="428" width="163" height="41" fill="#202021" stroke="#2f2f31"/><rect x="230" y="428" width="3" height="41" fill="#f54754"/><text x="246" y="454" fill="#edece7">DİJİTAL GARAJ</text>
  <rect x="404" y="428" width="193" height="41" fill="#202021" stroke="#2f2f31"/><rect x="404" y="428" width="3" height="41" fill="#f54754"/><text x="420" y="454" fill="#edece7">MASRAF ANALİZİ</text>
 </g>
 <path d="M56 505H597" stroke="#2f2f31"/>
 <g fill="#a3a4a6" font-size="14" letter-spacing="1"><text x="56" y="535">25 MARKA</text><text x="230" y="535">512 MODEL</text><text x="404" y="535">PHP / JSON</text></g>
 <g fill="#edece7" font-size="16" font-weight="700"><text x="56" y="566">Motosiklet kataloğu</text><text x="230" y="566">Garaj seçenekleri</text><text x="404" y="566">Web uygulaması</text></g>
 <rect x="634" y="40" width="910" height="536" fill="#edece7"/>
 <rect x="650" y="56" width="878" height="44" fill="#edece7"/>
 <text x="674" y="83" fill="#55565a" font-size="14" font-weight="700" letter-spacing="2">GARAJ / MODEL KATALOĞU</text>
 <path d="M674 101H1504" stroke="#d3d1ca"/>
 <rect x="674" y="113" width="830" height="369" fill="#ffffff"/>
 <image x="680" y="119" width="818" height="357" preserveAspectRatio="xMidYMid meet" xlink:href="{img}"/>
 <rect x="674" y="500" width="5" height="46" fill="#f54754"/>
 <text x="692" y="518" fill="#141414" font-size="23" font-weight="800">KTM 1290 SUPER DUKE R</text>
 <text x="692" y="542" fill="#55565a" font-size="14">{model_year} · Gerçek ürün fotoğrafı</text>
 <text x="1504" y="542" text-anchor="end" fill="#55565a" font-size="12">{credit}</text>
</g>
</svg>'''

if __name__ == '__main__':
    p=argparse.ArgumentParser(); p.add_argument('--repo',type=Path,default=Path.cwd()); p.add_argument('--output',type=Path); a=p.parse_args()
    root=a.repo; photo=root/'assets/images/motorcycles/ktm/1290-super-duke-r.webp'; logo=root/'assets/img/logo/rodaj-apeks.svg'
    out=a.output or root/'docs/rodaj-kapak.svg'; out.parent.mkdir(parents=True,exist_ok=True)
    out.write_text(build(photo,logo),encoding='utf-8'); print(out)
    print('Fotoğraf: KTM AG, CC BY-SA 4.0 — https://commons.wikimedia.org/wiki/File:KTM_1290_Super_Duke_R_Special_Edition_MY_2016_(RGB).jpg')
