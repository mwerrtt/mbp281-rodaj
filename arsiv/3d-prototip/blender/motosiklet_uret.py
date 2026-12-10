"""
Rodaj — özgün motosiklet modeli üretici (Blender 5.x, bpy + bmesh).

Bu betik sahneyi sıfırdan kurar; aynı betik her çalıştırıldığında aynı modeli üretir.
Hiçbir dış model, doku veya varlık kullanılmaz; tüm geometri burada hesaplanır.

Koordinatlar (Blender): +X ön, +Y sol, +Z yukarı, birim metre.
Dingil mesafesi 1,42 m; 17" jant; çatal açısı 24°.

Gruplar (glTF düğümleri) bakım türleriyle eşleşir:
  motor, zincir, fren_on, fren_arka, teker_on, teker_arka, depo, govde
Bakım noktaları: nokta_<tur> boş nesneleri (ilgili grubun çocukları).
Her grubun "patlama" özel özelliği, three.js (Y yukarı) uzayında parçalanma ofsetidir.

Blender'da çalıştırma:
  exec(open('/.../tasarim/blender/motosiklet_uret.py').read())
"""

import math
import bmesh
import bpy
from mathutils import Matrix, Vector

TAU = math.tau

# --------------------------------------------------------------------------- sahne
def sahneyi_temizle():
    for o in list(bpy.data.objects):
        bpy.data.objects.remove(o, do_unlink=True)
    for koleksiyon in (bpy.data.meshes, bpy.data.materials, bpy.data.curves, bpy.data.lights, bpy.data.cameras):
        for blok in list(koleksiyon):
            if blok.users == 0:
                koleksiyon.remove(blok)
    for c in list(bpy.data.collections):
        bpy.data.collections.remove(c)
    for blok in list(bpy.data.meshes) + list(bpy.data.materials) + list(bpy.data.lights) + list(bpy.data.cameras):
        if blok.users == 0:
            try:
                (bpy.data.meshes if isinstance(blok, bpy.types.Mesh) else bpy.data.materials if isinstance(blok, bpy.types.Material)
                 else bpy.data.lights if isinstance(blok, bpy.types.Light) else bpy.data.cameras).remove(blok)
            except Exception:
                pass


def koleksiyon(ad):
    c = bpy.data.collections.get(ad) or bpy.data.collections.new(ad)
    if c.name not in bpy.context.scene.collection.children:
        bpy.context.scene.collection.children.link(c)
    return c


# --------------------------------------------------------------------------- malzemeler
MALZEME = {}


def malzeme(ad, renk, metal=0.0, puruz=0.5, isik=None, isik_guc=0.0, vernik=0.0):
    m = bpy.data.materials.new(ad)
    m.use_nodes = True
    bsdf = next(n for n in m.node_tree.nodes if n.type == 'BSDF_PRINCIPLED')
    r, g, b = renk
    bsdf.inputs['Base Color'].default_value = (r, g, b, 1.0)
    bsdf.inputs['Metallic'].default_value = metal
    bsdf.inputs['Roughness'].default_value = puruz
    if vernik:
        for ad_ in ('Coat Weight', 'Clearcoat'):
            if ad_ in bsdf.inputs:
                bsdf.inputs[ad_].default_value = vernik
                break
    if isik:
        for ad_ in ('Emission Color', 'Emission'):
            if ad_ in bsdf.inputs:
                bsdf.inputs[ad_].default_value = (*isik, 1.0)
                break
        bsdf.inputs['Emission Strength'].default_value = isik_guc
    m.diffuse_color = (r, g, b, 1.0)
    MALZEME[ad] = m
    return m


def hex_renk(h):
    h = h.lstrip('#')
    srgb = [int(h[i:i + 2], 16) / 255 for i in (0, 2, 4)]
    return tuple(c / 12.92 if c <= 0.04045 else ((c + 0.055) / 1.055) ** 2.4 for c in srgb)


def malzemeleri_kur():
    malzeme('boya_karbon', hex_renk('#17181a'), metal=0.6, puruz=0.28, vernik=1.0)
    malzeme('metal_grafit', hex_renk('#2a2b2e'), metal=0.85, puruz=0.42)
    malzeme('aluminyum', hex_renk('#9a9ca0'), metal=1.0, puruz=0.32)
    malzeme('celik_parlak', hex_renk('#c9cacc'), metal=1.0, puruz=0.18)
    malzeme('disk_celik', hex_renk('#a7a9ad'), metal=1.0, puruz=0.26)
    malzeme('kaucuk', hex_renk('#080808'), metal=0.0, puruz=0.78)
    malzeme('koltuk', hex_renk('#1a1a1a'), metal=0.0, puruz=0.72)
    malzeme('turuncu', hex_renk('#ff5500'), metal=0.25, puruz=0.35, vernik=0.6)
    malzeme('jant', hex_renk('#141416'), metal=0.7, puruz=0.35)
    malzeme('egzoz', hex_renk('#5a5650'), metal=1.0, puruz=0.38)
    malzeme('radyator', hex_renk('#0b0b0c'), metal=0.5, puruz=0.6)
    malzeme('zincir_metal', hex_renk('#55575b'), metal=1.0, puruz=0.4)
    malzeme('far_cami', (1.0, 0.97, 0.92), metal=0.0, puruz=0.05, isik=(1.0, 0.96, 0.9), isik_guc=6.0)
    malzeme('stop_cami', hex_renk('#b0101c'), metal=0.0, puruz=0.1, isik=(1.0, 0.05, 0.05), isik_guc=3.0)
    malzeme('gosterge_ekran', hex_renk('#0a0a0a'), metal=0.0, puruz=0.15, isik=(1.0, 0.33, 0.0), isik_guc=0.6)


# --------------------------------------------------------------------------- nesne yardımcıları
GRUP = {}


def nesne_olustur(ad, bm, malz, grup, duz=False, keskin_aci=35):
    me = bpy.data.meshes.new(ad)
    bm.to_mesh(me)
    bm.free()
    if not duz:
        me.shade_smooth()
        try:
            me.set_sharp_from_angle(angle=math.radians(keskin_aci))
        except Exception:
            pass
    me.materials.append(MALZEME[malz])
    o = bpy.data.objects.new(ad, me)
    koleksiyon('rodaj_model').objects.link(o)
    o.parent = GRUP[grup]
    return o


def yuz_ekle(bm, vs, sira):
    try:
        return bm.faces.new([vs[i] for i in sira])
    except ValueError:
        return None


def catmull(noktalar, adim=8):
    """Kontrol noktalarından geçen yumuşak eğri (Catmull-Rom)."""
    p = [Vector(n) for n in noktalar]
    if len(p) < 3:
        return p
    sonuc = []
    for i in range(len(p) - 1):
        p0 = p[i - 1] if i > 0 else p[i] * 2 - p[i + 1]
        p1, p2 = p[i], p[i + 1]
        p3 = p[i + 2] if i + 2 < len(p) else p[i + 1] * 2 - p[i]
        for k in range(adim):
            t = k / adim
            t2, t3 = t * t, t * t * t
            sonuc.append(0.5 * ((2 * p1) + (-p0 + p2) * t + (2 * p0 - 5 * p1 + 4 * p2 - p3) * t2 + (-p0 + 3 * p1 - 3 * p2 + p3) * t3))
    sonuc.append(p[-1])
    return sonuc


def suruk(yol, profil, olcek=None, kapak=True, yukari=Vector((0, 0, 1))):
    """Profili yol boyunca süpürür (paralel taşıma çerçevesi). profil: [(u, v)] kapalı çokgen."""
    bm = bmesh.new()
    n = len(yol)
    teget = []
    for i in range(n):
        a = yol[max(i - 1, 0)]
        b = yol[min(i + 1, n - 1)]
        teget.append((b - a).normalized())
    N = yukari - yukari.dot(teget[0]) * teget[0]
    if N.length < 1e-4:
        N = Vector((1, 0, 0)) - Vector((1, 0, 0)).dot(teget[0]) * teget[0]
    N.normalize()
    halkalar = []
    for i in range(n):
        T = teget[i]
        N = (N - N.dot(T) * T).normalized()
        B = T.cross(N)
        s = olcek(i / max(n - 1, 1)) if olcek else 1.0
        if isinstance(s, (int, float)):
            s = (s, s)
        halkalar.append([bm.verts.new(yol[i] + N * (u * s[0]) + B * (v * s[1])) for (u, v) in profil])
    m = len(profil)
    for i in range(n - 1):
        for k in range(m):
            k2 = (k + 1) % m
            bm.faces.new((halkalar[i][k], halkalar[i][k2], halkalar[i + 1][k2], halkalar[i + 1][k]))
    if kapak:
        bm.faces.new(list(reversed(halkalar[0])))
        bm.faces.new(halkalar[-1])
    bmesh.ops.recalc_face_normals(bm, faces=bm.faces)
    return bm


def daire_profil(r, n=12):
    return [(r * math.cos(TAU * k / n), r * math.sin(TAU * k / n)) for k in range(n)]


def yuvarlak_dikdortgen(g, y, r, n=3):
    """g: genişlik, y: yükseklik, r: köşe yarıçapı."""
    pts = []
    merkezler = [(g / 2 - r, y / 2 - r), (-g / 2 + r, y / 2 - r), (-g / 2 + r, -y / 2 + r), (g / 2 - r, -y / 2 + r)]
    for c, (cx, cy) in enumerate(merkezler):
        for k in range(n + 1):
            a = (c * 90 + 90 * k / n) * math.pi / 180
            pts.append((cx + r * math.cos(a), cy + r * math.sin(a)))
    return pts


def boru(ad, noktalar, r, malz, grup, adim=8, n=12, kapak=True):
    yol = catmull(noktalar, adim) if adim > 1 else [Vector(p) for p in noktalar]
    return nesne_olustur(ad, suruk(yol, daire_profil(r, n), kapak=kapak), malz, grup)


def dondur(profil, seg=48, kapali=False):
    """(yarıçap, y) profilini Y ekseni etrafında döndürür. Merkez orijin."""
    bm = bmesh.new()
    halkalar = []
    for (r, y) in profil:
        halkalar.append([bm.verts.new((r * math.cos(TAU * k / seg), y, r * math.sin(TAU * k / seg))) for k in range(seg)])
    adet = len(profil) if kapali else len(profil) - 1
    for i in range(adet):
        a, b = halkalar[i], halkalar[(i + 1) % len(profil)]
        for k in range(seg):
            k2 = (k + 1) % seg
            bm.faces.new((a[k], a[k2], b[k2], b[k]))
    if not kapali:
        for halka in (halkalar[0], halkalar[-1]):
            if profil[halkalar.index(halka)][0] > 1e-5:
                bm.faces.new(halka)
    bmesh.ops.recalc_face_normals(bm, faces=bm.faces)
    return bm


def kutu(boyut, kose=0.01, seg=2):
    bm = bmesh.new()
    bmesh.ops.create_cube(bm, size=1.0)
    bmesh.ops.scale(bm, vec=Vector(boyut), verts=bm.verts)
    if kose > 0:
        bmesh.ops.bevel(bm, geom=list(bm.edges) + list(bm.verts), offset=kose, segments=seg, affect='EDGES', profile=0.5)
    return bm


def silindir(r, uzunluk, seg=32, kose=0.0):
    """Y ekseni boyunca silindir (merkez orijin)."""
    h = uzunluk / 2
    if kose > 0:
        profil = [(0, -h), (r - kose, -h), (r, -h + kose), (r, h - kose), (r - kose, h), (0, h)]
    else:
        profil = [(0, -h), (r, -h), (r, h), (0, h)]
    return dondur(profil, seg)


def halka_disk(r_ic, r_dis_fn, kalinlik, seg=96):
    """Delikli disk; dış yarıçap açıya bağlı olabilir (dişli, dalgalı fren diski). Y ekseni normal."""
    bm = bmesh.new()
    h = kalinlik / 2
    ic_a, ic_b, dis_a, dis_b = [], [], [], []
    for k in range(seg):
        t = TAU * k / seg
        c, s = math.cos(t), math.sin(t)
        ro = r_dis_fn(t)
        ic_a.append(bm.verts.new((r_ic * c, -h, r_ic * s)))
        ic_b.append(bm.verts.new((r_ic * c, h, r_ic * s)))
        dis_a.append(bm.verts.new((ro * c, -h, ro * s)))
        dis_b.append(bm.verts.new((ro * c, h, ro * s)))
    for k in range(seg):
        k2 = (k + 1) % seg
        bm.faces.new((dis_a[k], dis_a[k2], dis_b[k2], dis_b[k]))
        bm.faces.new((ic_a[k2], ic_a[k], ic_b[k], ic_b[k2]))
        bm.faces.new((ic_a[k], ic_a[k2], dis_a[k2], dis_a[k]))
        bm.faces.new((ic_b[k2], ic_b[k], dis_b[k], dis_b[k2]))
    bmesh.ops.recalc_face_normals(bm, faces=bm.faces)
    return bm


def loft(kesitler, halka=40, kapak=True):
    """Süperelips kesitlerden gövde. kesit: (x, zc, yarı_genişlik, üst, alt, üs)."""
    bm = bmesh.new()
    halkalar = []
    for (x, zc, hw, hu, ha, us) in kesitler:
        vs = []
        for k in range(halka):
            t = TAU * k / halka
            c, s = math.cos(t), math.sin(t)
            y = math.copysign(abs(c) ** (2 / us), c) * hw
            z = math.copysign(abs(s) ** (2 / us), s) * (hu if s >= 0 else ha)
            vs.append(bm.verts.new((x, y, zc + z)))
        halkalar.append(vs)
    for i in range(len(halkalar) - 1):
        for k in range(halka):
            k2 = (k + 1) % halka
            bm.faces.new((halkalar[i][k], halkalar[i][k2], halkalar[i + 1][k2], halkalar[i + 1][k]))
    if kapak:
        for vs in (halkalar[0], halkalar[-1]):
            merkez = sum((v.co for v in vs), Vector()) / len(vs)
            mv = bm.verts.new(merkez)
            for k in range(halka):
                bm.faces.new((vs[k], vs[(k + 1) % halka], mv))
    bmesh.ops.recalc_face_normals(bm, faces=bm.faces)
    return bm


def bm_birlestir(hedef, kaynak):
    """kaynak bmesh'i hedefe ekler ve kaynağı serbest bırakır."""
    me = bpy.data.meshes.new('gecici')
    kaynak.to_mesh(me)
    kaynak.free()
    hedef.from_mesh(me)
    bpy.data.meshes.remove(me)


def yerlestir(o, konum=(0, 0, 0), don=(0, 0, 0), olcek=(1, 1, 1)):
    o.location = konum
    o.rotation_euler = [math.radians(a) for a in don]
    o.scale = olcek
    return o


def grup_olustur(ad, patlama=(0, 0, 0), ebeveyn=None):
    e = bpy.data.objects.new(ad, None)
    e.empty_display_type = 'PLAIN_AXES'
    e.empty_display_size = 0.05
    koleksiyon('rodaj_model').objects.link(e)
    if ebeveyn is not None:
        e.parent = ebeveyn
    # three.js uzayında (Y yukarı, Z izleyiciye) parçalanma ofseti, metre.
    e['patlama'] = list(patlama)
    GRUP[ad] = e
    return e


def nokta(tur, konum, grup, etiket):
    e = bpy.data.objects.new('nokta_' + tur, None)
    e.empty_display_type = 'SPHERE'
    e.empty_display_size = 0.025
    koleksiyon('rodaj_model').objects.link(e)
    e.parent = GRUP[grup]
    e.location = konum
    e['bakim_turu'] = tur
    e['etiket'] = etiket
    return e


# --------------------------------------------------------------------------- ölçüler
ARKA_DINGIL = Vector((-0.71, 0.0, 0.305))
ON_DINGIL = Vector((0.71, 0.0, 0.305))
CATAL_ACI = math.radians(24)
CATAL_YON = Vector((-math.sin(CATAL_ACI), 0.0, math.cos(CATAL_ACI)))
ZINCIR_Y = 0.118
SALINCAK_PIVOT = Vector((-0.17, 0.0, 0.40))
ON_DISLI = Vector((-0.085, ZINCIR_Y, 0.365))


# --------------------------------------------------------------------------- tekerlekler
def lastik(ad, dis_r, genislik, jant_r, grup, seg=72):
    profil = []
    merkez_r = (dis_r + jant_r) / 2
    yari_r = (dis_r - jant_r) / 2
    adim = 28
    for k in range(adim + 1):
        a = -math.pi / 2 + math.pi * k / adim          # -90°..90°: iç taraftan dışa, sağ yanak
        c, s = math.cos(a), math.sin(a)
        r = merkez_r + math.copysign(abs(s) ** 0.8, s) * yari_r
        y = math.copysign(abs(c) ** 0.55, c) * genislik / 2
        profil.append((r, y))
    for k in range(1, adim):
        a = math.pi / 2 + math.pi * k / adim           # sol yanak, geri iç tarafa
        c, s = math.cos(a), math.sin(a)
        r = merkez_r + math.copysign(abs(s) ** 0.8, s) * yari_r
        y = math.copysign(abs(c) ** 0.55, c) * genislik / 2
        profil.append((r, y))
    return nesne_olustur(ad, dondur(profil, seg, kapali=True), 'kaucuk', grup)


def jant(ad, r, genislik, grup, kol=5, seg=72):
    h = genislik / 2
    profil = [(r + 0.012, -h - 0.004), (r + 0.012, -h + 0.006), (r - 0.002, -h + 0.008), (r - 0.012, -h * 0.4),
              (r - 0.016, 0.0), (r - 0.012, h * 0.4), (r - 0.002, h - 0.008), (r + 0.012, h - 0.006), (r + 0.012, h + 0.004),
              (r - 0.006, h + 0.002), (r - 0.022, h * 0.5), (r - 0.026, 0.0), (r - 0.022, -h * 0.5), (r - 0.006, -h - 0.002)]
    jant_o = nesne_olustur(ad + '_cember', dondur(profil, seg, kapali=True), 'jant', grup)
    # Kenar çizgisi (ince turuncu şerit) — her iki yanakta.
    for taraf in (-1, 1):
        serit = nesne_olustur(ad + ('_serit_sol' if taraf > 0 else '_serit_sag'),
                              halka_disk(r - 0.004, lambda t: r + 0.004, 0.0015, seg), 'turuncu', grup)
        serit.location = (0, taraf * (h + 0.0045), 0)
    # Göbek
    gobek = nesne_olustur(ad + '_gobek', silindir(0.05, genislik * 0.9, 32, kose=0.008), 'jant', grup)
    # Y biçimli kollar (her kol iki ince kola ayrılır).
    bm = bmesh.new()
    for i in range(kol):
        t0 = TAU * i / kol
        for ayrilma in (-0.11, 0.11):
            parca = kutu((r - 0.075, 0.016, 0.022), kose=0.005)
            bmesh.ops.translate(parca, vec=Vector(((r + 0.035) / 2 + 0.01, 0, 0)), verts=parca.verts)
            ac = t0 + ayrilma * (1.0 if True else 0)
            bmesh.ops.rotate(parca, cent=Vector(), matrix=Matrix.Rotation(-ac, 3, 'Y'), verts=parca.verts)
            me = bpy.data.meshes.new('gecici')
            parca.to_mesh(me)
            parca.free()
            bm.from_mesh(me)
            bpy.data.meshes.remove(me)
        kok = kutu((0.05, 0.03, 0.03), kose=0.008)
        bmesh.ops.translate(kok, vec=Vector((0.065, 0, 0)), verts=kok.verts)
        bmesh.ops.rotate(kok, cent=Vector(), matrix=Matrix.Rotation(-t0, 3, 'Y'), verts=kok.verts)
        me = bpy.data.meshes.new('gecici')
        kok.to_mesh(me)
        kok.free()
        bm.from_mesh(me)
        bpy.data.meshes.remove(me)
    nesne_olustur(ad + '_kollar', bm, 'jant', grup, keskin_aci=30)
    dingil = nesne_olustur(ad + '_dingil', silindir(0.012, genislik + 0.11, 16), 'celik_parlak', grup)
    return jant_o


def fren_diski(ad, r_dis, r_ic, grup, y, dalga=12, seg=144):
    disk = nesne_olustur(ad, halka_disk(r_ic, lambda t: r_dis - 0.005 * (0.5 + 0.5 * math.cos(dalga * t)) ** 3, 0.005, seg),
                         'disk_celik', grup, keskin_aci=60)
    disk.location = (0, y, 0)
    # Taşıyıcı: göbek halkası + diske uzanan 6 kol (diskin sürtünme bandını örtmez).
    bm = halka_disk(0.045, lambda t: 0.066, 0.008, 48)
    for k in range(6):
        kol = kutu((r_ic - 0.058, 0.007, 0.016), kose=0.003)
        bmesh.ops.translate(kol, vec=Vector(((r_ic + 0.058) / 2, 0, 0)), verts=kol.verts)
        bmesh.ops.rotate(kol, cent=Vector(), matrix=Matrix.Rotation(-(TAU * k / 6 + 0.3), 3, 'Y'), verts=kol.verts)
        bm_birlestir(bm, kol)
    tasiyici = nesne_olustur(ad + '_tasiyici', bm, 'aluminyum', grup)
    tasiyici.location = (0, y, 0)
    # Yüzer disk pimleri
    bm = bmesh.new()
    for k in range(10):
        t = TAU * k / 10
        pim = silindir(0.006, 0.011, 12)
        bmesh.ops.translate(pim, vec=Vector((math.cos(t) * (r_ic + 0.004), 0, math.sin(t) * (r_ic + 0.004))), verts=pim.verts)
        me = bpy.data.meshes.new('gecici')
        pim.to_mesh(me)
        pim.free()
        bm.from_mesh(me)
        bpy.data.meshes.remove(me)
    pimler = nesne_olustur(ad + '_pimler', bm, 'celik_parlak', grup)
    pimler.location = (0, y, 0)
    return disk


def kaliper(ad, grup, konum, aci, y_taraf):
    """Radyal 4 pistonlu kaliper: diski iki yandan saran gövde."""
    bm = kutu((0.11, 0.05, 0.045), kose=0.012, seg=3)
    # disk yuvası (ortadan ince oluk) yerine iki yarım gövde birleşimi gibi görünür
    o = nesne_olustur(ad, bm, 'turuncu', grup)
    o.location = konum
    o.rotation_euler = (0, -aci, 0)
    # logo yerine boş yüzey; pistonların kapakları
    for i, dx in enumerate((-0.025, 0.025)):
        kapak = nesne_olustur(f'{ad}_kapak_{i}', silindir(0.012, 0.004, 16), 'aluminyum', grup)
        kapak.parent = o
        kapak.location = (dx, y_taraf * 0.026, 0)
    return o


def tekerlekleri_kur():
    # Ön
    on = GRUP['teker_on']
    on.location = ON_DINGIL
    lastik('on_lastik', 0.300, 0.122, 0.218, 'teker_on')
    jant('on_jant', 0.216, 0.088, 'teker_on')
    fren = GRUP['fren_on']
    fren.location = ON_DINGIL
    for taraf, ad in ((1, 'sol'), (-1, 'sag')):
        fren_diski(f'on_disk_{ad}', 0.160, 0.112, 'fren_on', taraf * 0.073)
        aci = math.radians(150)
        kaliper(f'on_kaliper_{ad}', 'fren_on', (math.cos(aci) * 0.138, taraf * 0.073, math.sin(aci) * 0.138), aci + math.pi / 2, taraf)
    # Arka
    arka = GRUP['teker_arka']
    arka.location = ARKA_DINGIL
    lastik('arka_lastik', 0.305, 0.182, 0.218, 'teker_arka')
    jant('arka_jant', 0.216, 0.138, 'teker_arka')
    frena = GRUP['fren_arka']
    frena.location = ARKA_DINGIL
    fren_diski('arka_disk', 0.115, 0.075, 'fren_arka', -0.112, dalga=10, seg=120)
    aci = math.radians(40)
    kaliper('arka_kaliper', 'fren_arka', (math.cos(aci) * 0.095, -0.112, math.sin(aci) * 0.095), aci + math.pi / 2, -1)



# --------------------------------------------------------------------------- şasi, salıncak, çatal
def sasi_kur():
    g = 'govde'
    # Direksiyon kafası: çatal ekseni boyunca boru
    kafa_merkez = ON_DINGIL + CATAL_YON * 0.655
    kafa = nesne_olustur('direksiyon_kafasi', silindir(0.032, 0.17, 32, kose=0.006), 'metal_grafit', g)
    kafa.location = kafa_merkez
    kafa.rotation_euler = (math.radians(90), 0, 0)
    kafa.rotation_euler = (0, -CATAL_ACI, 0)
    kafa.matrix_world = Matrix.Translation(kafa_merkez) @ Matrix.Rotation(-CATAL_ACI, 4, 'Y') @ Matrix.Rotation(math.radians(90), 4, 'X')
    # İkiz kiriş şasi (sağ ve sol)
    for taraf in (1, -1):
        yol = catmull([
            (kafa_merkez.x - 0.01, taraf * 0.045, kafa_merkez.z - 0.01),
            (0.32, taraf * 0.13, 0.86),
            (0.16, taraf * 0.165, 0.80),
            (-0.02, taraf * 0.165, 0.71),
            (-0.13, taraf * 0.16, 0.58),
            (-0.165, taraf * 0.155, 0.45),
            (-0.17, taraf * 0.15, 0.33),
        ], 10)
        def olcek(t):
            # derinlik (dikey) öne doğru kalın, pivot plakasında yine genişler
            derin = 0.095 - 0.03 * math.sin(min(t, 0.8) / 0.8 * math.pi / 2) + 0.05 * max(0.0, t - 0.75) / 0.25
            return (1.0, derin / 0.09)
        bm = suruk(yol, yuvarlak_dikdortgen(0.036, 0.09, 0.009, 2), olcek=olcek, yukari=Vector((0, taraf, 0)))
        nesne_olustur('sasi_kiris_' + ('sol' if taraf > 0 else 'sag'), bm, 'metal_grafit', g, keskin_aci=40)
        # Arka alt şasi boruları (sele taşıyıcı)
        boru('alt_sasi_ust_' + ('sol' if taraf > 0 else 'sag'),
             [(-0.04, taraf * 0.15, 0.72), (-0.30, taraf * 0.10, 0.77), (-0.62, taraf * 0.075, 0.84), (-0.74, taraf * 0.06, 0.87)], 0.012, 'metal_grafit', g)
        boru('alt_sasi_alt_' + ('sol' if taraf > 0 else 'sag'),
             [(-0.15, taraf * 0.15, 0.50), (-0.36, taraf * 0.10, 0.66), (-0.56, taraf * 0.08, 0.80)], 0.011, 'metal_grafit', g)
        # Sürücü basamağı + braketi
        braket = nesne_olustur('basamak_braket_' + ('sol' if taraf > 0 else 'sag'), kutu((0.13, 0.008, 0.07), kose=0.004), 'aluminyum', g)
        braket.location = (-0.20, taraf * 0.175, 0.40)
        braket.rotation_euler = (0, math.radians(-20), 0)
        basamak = nesne_olustur('basamak_' + ('sol' if taraf > 0 else 'sag'), silindir(0.011, 0.07, 12, kose=0.003), 'aluminyum', g)
        basamak.location = (-0.235, taraf * 0.215, 0.37)
    # Salıncak (swingarm): iki kol + köprü
    for taraf in (1, -1):
        yol = catmull([(SALINCAK_PIVOT.x, taraf * 0.15, SALINCAK_PIVOT.z), (-0.40, taraf * 0.155, 0.37),
                       (ARKA_DINGIL.x + 0.04, taraf * 0.155, ARKA_DINGIL.z + 0.005)], 10)
        bm = suruk(yol, yuvarlak_dikdortgen(0.042, 0.085, 0.01, 2), olcek=lambda t: (1.0, 1.0 - 0.45 * t), yukari=Vector((0, taraf, 0)))
        nesne_olustur('salincak_' + ('sol' if taraf > 0 else 'sag'), bm, 'aluminyum', g, keskin_aci=40)
        ayar = nesne_olustur('zincir_gergi_' + ('sol' if taraf > 0 else 'sag'), kutu((0.06, 0.012, 0.035), kose=0.004), 'metal_grafit', g)
        ayar.location = (ARKA_DINGIL.x + 0.01, taraf * 0.178, ARKA_DINGIL.z)
    kopru = nesne_olustur('salincak_kopru', kutu((0.06, 0.30, 0.05), kose=0.01), 'aluminyum', g)
    kopru.location = (-0.30, 0, 0.385)
    pivot = nesne_olustur('salincak_pivot', silindir(0.022, 0.38, 24), 'celik_parlak', g)
    pivot.location = SALINCAK_PIVOT
    # Arka amortisör: turuncu yay
    alt, ust = Vector((-0.30, 0, 0.41)), Vector((-0.12, 0, 0.68))
    eksen = (ust - alt)
    yay_yol = []
    tur = 9
    for k in range(tur * 24 + 1):
        t = k / (tur * 24)
        a = TAU * tur * t
        yay_yol.append(Vector((0.032 * math.cos(a), 0.032 * math.sin(a), t)))
    rot = eksen.to_track_quat('Z', 'Y').to_matrix().to_4x4()
    uz = eksen.length
    yay_yol = [rot @ Vector((v.x, v.y, 0.05 + v.z * (uz - 0.12))) + alt for v in yay_yol]
    nesne_olustur('amortisor_yay', suruk(yay_yol, daire_profil(0.0055, 8)), 'turuncu', g)
    govde_bm = silindir(0.017, uz, 20, kose=0.004)
    gov = nesne_olustur('amortisor_govde', govde_bm, 'celik_parlak', g)
    gov.matrix_world = Matrix.Translation((alt + ust) / 2) @ rot @ Matrix.Rotation(math.radians(90), 4, 'X')
    # Çatal: dış borular (alt), iç borular (üst), maşalar
    for taraf in (1, -1):
        alt_bas = ON_DINGIL + Vector((0, taraf * 0.105, 0)) - CATAL_YON * 0.02
        dis = nesne_olustur('catal_dis_' + ('sol' if taraf > 0 else 'sag'), silindir(0.029, 0.36, 28, kose=0.004), 'metal_grafit', g)
        dis.matrix_world = Matrix.Translation(alt_bas + CATAL_YON * 0.18) @ Matrix.Rotation(-CATAL_ACI, 4, 'Y') @ Matrix.Rotation(math.radians(90), 4, 'X')
        ic = nesne_olustur('catal_ic_' + ('sol' if taraf > 0 else 'sag'), silindir(0.022, 0.42, 28), 'celik_parlak', g)
        ic.matrix_world = Matrix.Translation(alt_bas + CATAL_YON * 0.53) @ Matrix.Rotation(-CATAL_ACI, 4, 'Y') @ Matrix.Rotation(math.radians(90), 4, 'X')
        ayak = nesne_olustur('catal_ayak_' + ('sol' if taraf > 0 else 'sag'), kutu((0.07, 0.04, 0.06), kose=0.012), 'metal_grafit', g)
        ayak.location = ON_DINGIL + Vector((0, taraf * 0.105, 0))
        kapak = nesne_olustur('catal_kapak_' + ('sol' if taraf > 0 else 'sag'), silindir(0.02, 0.02, 16, kose=0.004), 'turuncu', g)
        kapak.matrix_world = Matrix.Translation(alt_bas + CATAL_YON * 0.75) @ Matrix.Rotation(-CATAL_ACI, 4, 'Y') @ Matrix.Rotation(math.radians(90), 4, 'X')
    for ad, mesafe, kalin in (('alt_masa', 0.60, 0.028), ('ust_masa', 0.715, 0.022)):
        masa = nesne_olustur(ad, kutu((0.09, 0.27, kalin), kose=0.01), 'aluminyum', g)
        masa.matrix_world = Matrix.Translation(ON_DINGIL + CATAL_YON * mesafe + Vector((-0.02, 0, 0))) @ Matrix.Rotation(-CATAL_ACI, 4, 'Y')
    # Ön çamurluk
    cam = []
    for k in range(13):
        a = math.radians(38 + 82 * k / 12)
        cam.append(ON_DINGIL + Vector((math.cos(a) * 0.335, 0, math.sin(a) * 0.335)))
    nesne_olustur('on_camurluk', suruk(cam, yuvarlak_dikdortgen(0.135, 0.008, 0.003, 2), yukari=Vector((0, 1, 0))), 'boya_karbon', g)
    # Arka çamurluk (hugger)
    cam = []
    for k in range(11):
        a = math.radians(60 + 70 * k / 10)
        cam.append(ARKA_DINGIL + Vector((math.cos(a) * 0.34, 0, math.sin(a) * 0.34)))
    nesne_olustur('arka_camurluk', suruk(cam, yuvarlak_dikdortgen(0.20, 0.008, 0.003, 2), yukari=Vector((0, 1, 0))), 'boya_karbon', g)
    # Radyatör
    rad = nesne_olustur('radyator', kutu((0.04, 0.40, 0.25), kose=0.008), 'radyator', g)
    rad.location = (0.37, 0, 0.60)
    rad.rotation_euler = (0, math.radians(-18), 0)
    # Radyatör peteği: ön yüzde ince yatay lameller
    bm = bmesh.new()
    for i in range(16):
        lamel = kutu((0.006, 0.38, 0.004), kose=0.0, seg=1)
        bmesh.ops.translate(lamel, vec=Vector((0.022, 0, -0.112 + i * 0.015)), verts=lamel.verts)
        bm_birlestir(bm, lamel)
    lameller = nesne_olustur('radyator_lameller', bm, 'metal_grafit', g, duz=True)
    lameller.location = rad.location
    lameller.rotation_euler = rad.rotation_euler
    cerceve = nesne_olustur('radyator_cerceve', kutu((0.045, 0.42, 0.012), kose=0.004), 'metal_grafit', g)
    cerceve.location = (0.37 - math.sin(math.radians(18)) * 0.128, 0, 0.60 + 0.122)
    cerceve.rotation_euler = (0, math.radians(-18), 0)


# --------------------------------------------------------------------------- motor ve egzoz
def motor_kur():
    g = 'motor'
    ac = math.radians(30)
    d = Vector((math.sin(ac), 0, math.cos(ac)))          # silindir ekseni (öne yatık)
    on = Vector((math.cos(ac), 0, -math.sin(ac)))        # silindir ön yüzü
    taban = Vector((0.13, 0, 0.42))
    def eksen_matrisi(merkez):
        return Matrix.Translation(merkez) @ Matrix.Rotation(ac, 4, 'Y')
    karter = nesne_olustur('karter', kutu((0.40, 0.26, 0.20), kose=0.035, seg=3), 'metal_grafit', g)
    karter.location = (0.03, 0, 0.32)
    yag_karteri = nesne_olustur('yag_karteri', kutu((0.24, 0.20, 0.07), kose=0.02), 'aluminyum', g)
    yag_karteri.location = (0.09, 0, 0.205)
    # Silindir bloğu + soğutma kanatçıkları
    blok = nesne_olustur('silindir_blogu', kutu((0.15, 0.30, 0.16), kose=0.012), 'metal_grafit', g)
    blok.matrix_world = eksen_matrisi(taban + d * 0.08)
    bm = bmesh.new()
    for i in range(7):
        kanat = kutu((0.175, 0.315, 0.006), kose=0.002, seg=1)
        bmesh.ops.translate(kanat, vec=Vector((0, 0, -0.06 + i * 0.02)), verts=kanat.verts)
        bm_birlestir(bm, kanat)
    kanatlar = nesne_olustur('silindir_kanatlari', bm, 'aluminyum', g, keskin_aci=30)
    kanatlar.matrix_world = eksen_matrisi(taban + d * 0.08)
    kafa = nesne_olustur('silindir_kafasi', kutu((0.17, 0.31, 0.075), kose=0.015), 'aluminyum', g)
    kafa.matrix_world = eksen_matrisi(taban + d * 0.195)
    ek = nesne_olustur('eksantrik_kapagi', kutu((0.15, 0.29, 0.05), kose=0.02, seg=3), 'boya_karbon', g)
    ek.matrix_world = eksen_matrisi(taban + d * 0.255)
    # Bujiler / bobinler
    for i, y in enumerate((-0.105, -0.035, 0.035, 0.105)):
        bobin = nesne_olustur(f'buji_bobini_{i + 1}', silindir(0.013, 0.05, 16, kose=0.003), 'turuncu' if i == 0 else 'kaucuk', g)
        bobin.matrix_world = eksen_matrisi(taban + d * 0.29 + Vector((0, y, 0))) @ Matrix.Rotation(math.radians(90), 4, 'X')
    # Yan kapaklar: alternatör (sol), debriyaj (sağ)
    alt = nesne_olustur('alternator_kapagi', dondur([(0, 0.0), (0.085, 0.0), (0.09, 0.012), (0.08, 0.03), (0.05, 0.036), (0, 0.036)], 48), 'boya_karbon', g)
    alt.location = (0.06, 0.13, 0.33)
    deb = nesne_olustur('debriyaj_kapagi', dondur([(0, 0.0), (0.098, 0.0), (0.104, 0.014), (0.094, 0.032), (0.06, 0.04), (0, 0.04)], 48), 'boya_karbon', g)
    deb.location = (-0.07, -0.13, 0.36)
    deb.rotation_euler = (0, 0, math.pi)
    for ad, konum, r in (('alternator_halka', (0.06, 0.167, 0.33), 0.052), ('debriyaj_halka', (-0.07, -0.171, 0.36), 0.062)):
        h = nesne_olustur(ad, halka_disk(r - 0.006, lambda t, r=r: r, 0.004, 48), 'aluminyum', g)
        h.location = konum
    # Yağ doldurma kapağı (debriyaj kapağı üstünde) ve yağ filtresi (ön alt)
    dolum = nesne_olustur('yag_doldurma_kapagi', silindir(0.016, 0.018, 20, kose=0.004), 'turuncu', g)
    dolum.location = (-0.04, -0.12, 0.445)
    dolum.rotation_euler = (math.radians(90), 0, 0)
    filtre = nesne_olustur('yag_filtresi', silindir(0.034, 0.08, 28, kose=0.008), 'turuncu', g)
    filtre.matrix_world = Matrix.Translation((0.245, -0.05, 0.245)) @ Matrix.Rotation(math.radians(-60), 4, 'Y') @ Matrix.Rotation(math.radians(90), 4, 'X')
    # Hava kutusu (depo altında)
    hk = nesne_olustur('hava_kutusu', kutu((0.20, 0.24, 0.10), kose=0.03, seg=3), 'boya_karbon', g)
    hk.location = (0.06, 0, 0.66)
    hk.rotation_euler = (0, math.radians(-8), 0)
    # Egzoz manifoldları: 4'ü 1 toplayıcıda birleşir, sağda kısa susturucu
    port = taban + d * 0.195 + on * 0.085
    for i, y in enumerate((-0.105, -0.035, 0.035, 0.105)):
        yol = [port + Vector((0, y, 0)), Vector((0.36, y * 1.05, 0.47)), Vector((0.385, y * 0.95, 0.30)),
               Vector((0.31, y * 0.6, 0.165)), Vector((0.13, -0.02 + y * 0.25, 0.13)), Vector((0.0, -0.03, 0.13))]
        boru(f'egzoz_manifold_{i + 1}', yol, 0.018, 'egzoz', g, adim=10, n=14)
    boru('egzoz_toplayici', [(0.02, -0.03, 0.13), (-0.12, -0.05, 0.14), (-0.26, -0.13, 0.22), (-0.36, -0.165, 0.30)], 0.034, 'egzoz', g, adim=10, n=20)
    sus = nesne_olustur('susturucu', dondur([(0, -0.17), (0.03, -0.17), (0.058, -0.13), (0.062, 0.0), (0.058, 0.13), (0.052, 0.16), (0.035, 0.16), (0.03, 0.17), (0, 0.17)], 40), 'egzoz', g)
    sus.matrix_world = Matrix.Translation((-0.50, -0.175, 0.385)) @ Matrix.Rotation(math.radians(-90), 4, 'Z') @ Matrix.Rotation(math.radians(-20), 4, 'X')
    uc = nesne_olustur('susturucu_ucu', dondur([(0.03, 0), (0.05, 0), (0.05, 0.03), (0.045, 0.03), (0.026, 0.004)], 40), 'boya_karbon', g)
    uc.matrix_world = Matrix.Translation((-0.66, -0.175, 0.445)) @ Matrix.Rotation(math.radians(-90), 4, 'Z') @ Matrix.Rotation(math.radians(-20), 4, 'X')


# --------------------------------------------------------------------------- zincir ve dişliler
def disli(ad, r, dis_sayisi, kalinlik, grup, merkez, malz='celik_parlak'):
    def profil(t):
        f = (dis_sayisi * t / TAU) % 1.0
        dis = 1.0 if 0.2 < f < 0.65 else (0.0 if f < 0.1 or f > 0.75 else 0.5)
        return r + 0.007 * dis
    bm = halka_disk(r * 0.35, profil, kalinlik, dis_sayisi * 8)
    for k in range(5):
        delik = silindir(r * 0.14, kalinlik * 1.5, 16)
        bmesh.ops.translate(delik, vec=Vector((math.cos(TAU * k / 5) * r * 0.62, 0, math.sin(TAU * k / 5) * r * 0.62)), verts=delik.verts)
        bm_birlestir(bm, delik)
    o = nesne_olustur(ad, bm, malz, grup, keskin_aci=50)
    o.location = merkez
    return o


def zincir_kur():
    g = 'zincir'
    arka_merkez = Vector((ARKA_DINGIL.x, ZINCIR_Y, ARKA_DINGIL.z))
    disli('arka_disli', 0.105, 42, 0.006, g, arka_merkez, malz='aluminyum')
    disli('on_disli', 0.040, 15, 0.008, g, ON_DISLI)
    # Zincir yolu: iki çemberin dış teğetleri (XZ düzleminde), saat yönünün tersine.
    c1, r1 = Vector((ON_DISLI.x, ON_DISLI.z)), 0.047
    c2, r2 = Vector((arka_merkez.x, arka_merkez.z)), 0.112
    dv = c2 - c1
    L = dv.length
    ana = math.atan2(dv.y, dv.x)
    b = math.acos((r1 - r2) / L)
    # teğet noktaları
    t1_ust = ana + b
    t1_alt = ana - b
    yol = []
    def yay(c, r, a0, a1, n):
        for k in range(n + 1):
            a = a0 + (a1 - a0) * k / n
            yol.append(Vector((c.x + r * math.cos(a), c.y + r * math.sin(a))))
    yay(c1, r1, t1_alt, t1_ust - TAU if t1_ust > t1_alt else t1_ust, 24)  # ön dişli etrafında
    yay(c2, r2, t1_ust, t1_alt + TAU if t1_alt < t1_ust else t1_alt, 60)  # arka dişli etrafında
    yol.append(yol[0])
    # Eşit aralıklı bakla yerleşimi
    uzun = [0.0]
    for i in range(1, len(yol)):
        uzun.append(uzun[-1] + (yol[i] - yol[i - 1]).length)
    toplam = uzun[-1]
    adim = 0.0159
    sayi = int(toplam / adim)
    adim = toplam / sayi
    bm = bmesh.new()
    j = 0
    for k in range(sayi):
        s_ = k * adim
        while uzun[j + 1] < s_:
            j += 1
        oran = (s_ - uzun[j]) / max(uzun[j + 1] - uzun[j], 1e-9)
        p = yol[j].lerp(yol[j + 1], oran)
        yon = (yol[j + 1] - yol[j]).normalized()
        aci = math.atan2(yon.y, yon.x)
        for yy in (-0.0075, 0.0075):
            plaka = kutu((0.0175, 0.0022, 0.0085 if k % 2 else 0.0095), kose=0.002, seg=1)
            bmesh.ops.rotate(plaka, cent=Vector(), matrix=Matrix.Rotation(-aci, 3, 'Y'), verts=plaka.verts)
            bmesh.ops.translate(plaka, vec=Vector((p.x, ZINCIR_Y + yy, p.y)), verts=plaka.verts)
            bm_birlestir(bm, plaka)
        makara = silindir(0.004, 0.013, 8)
        bmesh.ops.translate(makara, vec=Vector((p.x, ZINCIR_Y, p.y)), verts=makara.verts)
        bm_birlestir(bm, makara)
    nesne_olustur('zincir_baklalari', bm, 'zincir_metal', g, keskin_aci=50)
    print('zincir bakla sayısı', sayi)


# --------------------------------------------------------------------------- depo, sele, kuyruk, far, gidon
def ust_govde_kur():
    g = 'depo'
    depo = loft([
        (0.43, 0.955, 0.06, 0.05, 0.05, 2.6),
        (0.40, 0.975, 0.13, 0.085, 0.08, 2.8),
        (0.33, 0.99, 0.18, 0.11, 0.10, 3.0),
        (0.22, 0.99, 0.195, 0.12, 0.11, 3.0),
        (0.10, 0.965, 0.185, 0.12, 0.11, 3.0),
        (0.00, 0.925, 0.155, 0.105, 0.09, 2.8),
        (-0.06, 0.885, 0.11, 0.075, 0.07, 2.6),
        (-0.085, 0.865, 0.06, 0.045, 0.04, 2.4),
    ], 48)
    nesne_olustur('yakit_deposu', depo, 'boya_karbon', g)
    kapak = nesne_olustur('depo_kapagi', silindir(0.04, 0.01, 32, kose=0.003), 'aluminyum', g)
    kapak.location = (0.23, 0, 1.108)
    kapak.rotation_euler = (math.radians(90), 0, math.radians(0))
    serit = loft([(0.42, 1.0, 0.012, 0.004, 0.004, 2), (0.05, 1.08, 0.012, 0.004, 0.004, 2)], 12)
    # ince turuncu şerit (depo sırtı)
    bm = bmesh.new()
    yol = catmull([(0.41, 0.0, 1.035), (0.33, 0.0, 1.095), (0.22, 0.0, 1.106), (0.10, 0.0, 1.081), (0.0, 0.0, 1.025)], 8)
    serit_o = nesne_olustur('depo_seridi', suruk(yol, yuvarlak_dikdortgen(0.004, 0.022, 0.0015, 1), yukari=Vector((0, 0, 1))), 'turuncu', g)
    serit.free()
    sele = loft([
        (-0.05, 0.875, 0.06, 0.02, 0.03, 2.4),
        (-0.09, 0.85, 0.125, 0.035, 0.035, 3.2),
        (-0.22, 0.835, 0.145, 0.04, 0.04, 3.4),
        (-0.36, 0.85, 0.13, 0.04, 0.04, 3.2),
        (-0.44, 0.875, 0.10, 0.035, 0.035, 3.0),
        (-0.48, 0.89, 0.06, 0.025, 0.025, 2.6),
    ], 40)
    nesne_olustur('sele', sele, 'koltuk', g)
    kuyruk = loft([
        (-0.30, 0.80, 0.12, 0.05, 0.06, 2.8),
        (-0.45, 0.84, 0.12, 0.055, 0.06, 3.0),
        (-0.60, 0.88, 0.095, 0.05, 0.05, 3.0),
        (-0.74, 0.915, 0.065, 0.04, 0.035, 2.8),
        (-0.84, 0.94, 0.035, 0.025, 0.02, 2.4),
        (-0.865, 0.945, 0.012, 0.01, 0.008, 2.2),
    ], 40)
    nesne_olustur('kuyruk', kuyruk, 'boya_karbon', g)
    stop = nesne_olustur('stop_lambasi', kutu((0.01, 0.09, 0.016), kose=0.004), 'stop_cami', g)
    stop.location = (-0.835, 0, 0.925)
    stop.rotation_euler = (0, math.radians(-15), 0)


def on_kur():
    g = 'govde'
    kafa = loft([
        (0.49, 0.905, 0.07, 0.07, 0.06, 2.6),
        (0.55, 0.91, 0.115, 0.095, 0.085, 3.2),
        (0.62, 0.905, 0.12, 0.09, 0.08, 3.4),
        (0.665, 0.895, 0.105, 0.075, 0.065, 3.4),
        (0.675, 0.895, 0.09, 0.06, 0.05, 3.2),
    ], 40)
    nesne_olustur('far_kaporta', kafa, 'boya_karbon', g)
    # Far: yatay LED şeridi + altında projektör
    led = nesne_olustur('far_led', kutu((0.006, 0.15, 0.014), kose=0.005), 'far_cami', g)
    led.location = (0.676, 0, 0.925)
    proj = nesne_olustur('far_projektor', silindir(0.034, 0.012, 32, kose=0.003), 'far_cami', g)
    proj.location = (0.672, 0, 0.875)
    proj.rotation_euler = (0, 0, math.radians(90))
    # Gösterge
    gost = nesne_olustur('gosterge', kutu((0.06, 0.13, 0.085), kose=0.008), 'metal_grafit', g)
    gost.location = (0.47, 0, 1.03)
    gost.rotation_euler = (0, math.radians(-35), 0)
    ekran = nesne_olustur('gosterge_ekrani', kutu((0.004, 0.11, 0.065), kose=0.002, seg=1), 'gosterge_ekran', g)
    ekran.location = (0.445, 0, 1.048)
    ekran.rotation_euler = (0, math.radians(-35), 0)
    # Gidon, elcikler, levyeler, aynalar
    for taraf in (1, -1):
        ad = 'sol' if taraf > 0 else 'sag'
        boru('gidon_' + ad, [(0.41, taraf * 0.05, 1.01), (0.40, taraf * 0.16, 1.03), (0.37, taraf * 0.27, 1.05), (0.345, taraf * 0.33, 1.055)], 0.011, 'metal_grafit', 'govde', adim=8)
        elcik = nesne_olustur('elcik_' + ad, silindir(0.017, 0.11, 20, kose=0.006), 'kaucuk', g)
        elcik.location = (0.35, taraf * 0.33, 1.055)
        elcik.rotation_euler = (0, 0, math.radians(-12 * taraf))
        levye = boru('levye_' + ad, [(0.39, taraf * 0.25, 1.06), (0.42, taraf * 0.30, 1.05), (0.415, taraf * 0.37, 1.045)], 0.005, 'aluminyum', 'govde', adim=6, n=8)
        boru('ayna_kol_' + ad, [(0.39, taraf * 0.22, 1.06), (0.40, taraf * 0.27, 1.14), (0.385, taraf * 0.31, 1.18)], 0.006, 'metal_grafit', 'govde', adim=6, n=8)
        ayna = nesne_olustur('ayna_' + ad, loft([(0.392, 1.19, 0.0, 0.0, 0.0, 2), (0.388, 1.19, 0.06, 0.03, 0.03, 2.6), (0.37, 1.19, 0.055, 0.028, 0.028, 2.6)], 24), 'boya_karbon', g)
        ayna.location = (0, taraf * 0.33 - 0.0, 0)
        ayna.matrix_world = Matrix.Translation((0, taraf * 0.33, 0)) @ ayna.matrix_world


# --------------------------------------------------------------------------- bakım noktaları
def noktalar_kur():
    nokta('yag', (-0.04, -0.14, 0.455), 'motor', 'Motor yağı')
    nokta('yag_filtresi', (0.255, -0.06, 0.24), 'motor', 'Yağ filtresi')
    nokta('hava_filtresi', (0.06, 0, 0.72), 'motor', 'Hava filtresi')
    nokta('buji', (0.29, 0.0, 0.70), 'motor', 'Buji')
    nokta('zincir', (-0.42, ZINCIR_Y + 0.01, 0.42), 'zincir', 'Zincir')
    nokta('lastik', (0.0, -0.10, 0.27), 'teker_arka', 'Lastik')
    nokta('balata', (-0.12, -0.10, 0.07), 'fren_on', 'Fren balatası')


# --------------------------------------------------------------------------- stüdyo (dışa aktarılmaz)
def sahne_kur():
    c = koleksiyon('rodaj_studyo')
    def bagla(o):
        c.objects.link(o)
        return o
    zemin_me = bpy.data.meshes.new('zemin')
    bm = bmesh.new()
    bmesh.ops.create_grid(bm, x_segments=1, y_segments=1, size=6)
    bm.to_mesh(zemin_me)
    bm.free()
    zm = malzeme('studyo_zemin', hex_renk('#0d0d0e'), metal=0.0, puruz=0.55)
    zemin_me.materials.append(zm)
    bagla(bpy.data.objects.new('zemin', zemin_me))
    def isik(ad, tip, konum, hedef, guc, renk=(1, 1, 1), boyut=1.0):
        l = bpy.data.lights.new(ad, tip)
        l.energy = guc
        l.color = renk
        if tip == 'AREA':
            l.size = boyut
        o = bagla(bpy.data.objects.new(ad, l))
        o.location = konum
        o.rotation_euler = (Vector(hedef) - Vector(konum)).to_track_quat('-Z', 'Y').to_euler()
        return o
    isik('anahtar_isik', 'AREA', (1.6, -2.2, 2.6), (0, 0, 0.6), 900, (1.0, 0.97, 0.93), 1.8)
    isik('kenar_isik', 'AREA', (-2.4, 1.6, 1.6), (0, 0, 0.6), 700, (1.0, 0.55, 0.3), 1.2)
    isik('ust_isik', 'AREA', (0, 0, 3.2), (0, 0, 0), 450, (0.9, 0.93, 1.0), 3.0)
    kam_veri = bpy.data.cameras.new('kamera')
    kam_veri.lens = 50
    kam = bagla(bpy.data.objects.new('kamera', kam_veri))
    kam.location = (2.2, -3.3, 1.15)
    kam.rotation_euler = (Vector((0.0, 0.0, 0.55)) - kam.location).to_track_quat('-Z', 'Y').to_euler()
    sahne = bpy.context.scene
    sahne.camera = kam
    dunya = bpy.data.worlds.get('rodaj_dunya') or bpy.data.worlds.new('rodaj_dunya')
    dunya.use_nodes = True
    arka = next(n for n in dunya.node_tree.nodes if n.type == 'BACKGROUND')
    arka.inputs['Color'].default_value = (0.006, 0.006, 0.007, 1)
    arka.inputs['Strength'].default_value = 1.0
    sahne.world = dunya
    sahne.render.resolution_x = 1920
    sahne.render.resolution_y = 1080
    try:
        sahne.view_settings.view_transform = 'AgX'
    except TypeError:
        pass


# --------------------------------------------------------------------------- ana akış
def grup_hiyerarsisi():
    kok = bpy.data.objects.new('rodaj_motosiklet', None)
    koleksiyon('rodaj_model').objects.link(kok)
    GRUP['kok'] = kok
    # patlama: three.js uzayı (x ön, y yukarı, z = -Blender y → sağ taraf +z)
    grup_olustur('govde', (0, 0, 0), kok)
    grup_olustur('teker_on', (0.55, 0.0, 0.0), kok)
    grup_olustur('teker_arka', (-0.55, 0.0, 0.0), kok)
    grup_olustur('fren_on', (0.45, 0.10, 0.42), kok)
    grup_olustur('fren_arka', (-0.40, 0.05, 0.40), kok)
    grup_olustur('zincir', (0.0, -0.05, -0.45), kok)
    grup_olustur('motor', (0.05, -0.06, 0.45), kok)
    grup_olustur('depo', (0.0, 0.40, 0.0), kok)


def kur(asamalar=('teker',)):
    import time
    t0 = time.time()
    sahneyi_temizle()
    print('temizlik', round(time.time() - t0, 2))
    koleksiyon('rodaj_model')
    malzemeleri_kur()
    grup_hiyerarsisi()
    if 'teker' in asamalar:
        tekerlekleri_kur()
    if 'sasi' in asamalar:
        sasi_kur()
    if 'motor' in asamalar:
        motor_kur()
    if 'zincir' in asamalar:
        zincir_kur()
    if 'ust' in asamalar:
        ust_govde_kur()
        on_kur()
    if 'nokta' in asamalar:
        noktalar_kur()
    sahne_kur()
    print('toplam', round(time.time() - t0, 2))


if __name__ == '__main__' or True:
    kur(globals().get('RODAJ_ASAMALAR', ('teker', 'sasi', 'motor', 'zincir', 'ust', 'nokta')))
    print('Rodaj modeli kuruldu:', len([o for o in bpy.data.objects if o.type == 'MESH']), 'mesh')


# --------------------------------------------------------------------------- web dışa aktarımı
def glb_disari_aktar(yol):
    """Her grubun meshlerini malzemeye göre birleştirip (daha az çizim çağrısı) GLB yazar.
    Gruplar, kök ve nokta_* boş nesneleri olduğu gibi kalır; kaynak sahne değişmez."""
    gecici = []
    secim = [GRUP['kok']] if 'kok' in GRUP else [bpy.data.objects['rodaj_motosiklet']]
    gruplar = [o for o in bpy.data.objects['rodaj_motosiklet'].children]
    derinlik = bpy.context.evaluated_depsgraph_get()
    for grup in gruplar:
        secim.append(grup)
        kume = {}
        for o in grup.children_recursive:
            if o.type == 'MESH':
                kume.setdefault(o.data.materials[0].name, []).append(o)
            elif o.name.startswith('nokta_'):
                secim.append(o)
        ters = grup.matrix_world.inverted()
        for malz_ad, nesneler in kume.items():
            bm = bmesh.new()
            for o in nesneler:
                eo = o.evaluated_get(derinlik)
                me = eo.to_mesh()
                me.transform(ters @ o.matrix_world)
                bm.from_mesh(me)
                eo.to_mesh_clear()
            me = bpy.data.meshes.new(f'{grup.name}_{malz_ad}')
            bm.to_mesh(me)
            bm.free()
            me.materials.append(bpy.data.materials[malz_ad])
            yeni = bpy.data.objects.new(f'{grup.name}_{malz_ad}', me)
            bpy.context.scene.collection.objects.link(yeni)
            yeni.parent = grup
            yeni.matrix_parent_inverse = Matrix.Identity(4)
            gecici.append(yeni)
            secim.append(yeni)
    for o in bpy.context.view_layer.objects:
        o.select_set(False)
    for o in secim:
        o.select_set(True)
    bpy.ops.export_scene.gltf(filepath=yol, export_format='GLB', use_selection=True, export_extras=True,
                              export_yup=True, export_apply=True, export_cameras=False, export_lights=False,
                              export_animations=False, export_materials='EXPORT')
    for o in gecici:
        me = o.data
        bpy.data.objects.remove(o, do_unlink=True)
        bpy.data.meshes.remove(me)
    print('GLB yazıldı:', yol, len(gecici), 'birleşik mesh')
