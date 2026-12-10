// Sabit tohum aynı boyuttaki sayfalarda yıldızların yerini korur.
(() => {
  const ag = document.createElement('canvas');
  const halka = document.createElement('span');
  const cizim = ag.getContext('2d');
  if (!cizim) return;
  ag.className = 'yildiz-agi';
  halka.className = 'imlec-halkasi';
  for (const eleman of [ag, halka]) {
    eleman.setAttribute('aria-hidden', 'true');
    document.body.append(eleman);
  }

  const hareket = matchMedia('(prefers-reduced-motion: no-preference)');
  // Veri alanlarında imleç çekimi ve halka kapalıdır; sayıların üstüne kırmızı çizgi düşmez.
  const VERI_ALANI = '.cetvel, .serit-listesi, .takvim, .ajanda, table, .cubuk-grafik, .yatay-grafik, .kucuk-grafik, .arac-sahne-gorsel';
  let yildizlar = [];
  let imlec = null;
  let kare = 0;
  let yonX = 0, yonY = 0;
  const gorunurOrtam = matchMedia('screen and (forced-colors: none)');
  let genislik, yukseklik, mesafe;

  function boyutlandir() {
    genislik = ag.clientWidth;
    yukseklik = ag.clientHeight;
    const oran = Math.min(devicePixelRatio || 1, 2);
    ag.width = Math.round(genislik * oran);
    ag.height = Math.round(yukseklik * oran);
    cizim.setTransform(oran, 0, 0, oran, 0, 0);
    const adet = Math.min(175, Math.max(20, Math.ceil(genislik * yukseklik / 10400)));
    mesafe = Math.min(180, Math.sqrt(genislik * yukseklik / adet) * 1.48);
    let tohum = 701;
    function rastgele() {
      tohum = (tohum * 16807) % 2147483647;
      return tohum / 2147483647;
    }
    yildizlar = Array.from({length: adet}, () => ({
      x: (rastgele() - .5) * genislik * 1.35,
      y: (rastgele() - .5) * yukseklik * 1.35,
      evre: rastgele(), hiz: .055 + rastgele() * .045, r: .8 + rastgele()
    }));
    yenile();
  }

  function bagla(a, b, renk, opaklik) {
    cizim.strokeStyle = renk;
    cizim.globalAlpha = opaklik;
    cizim.beginPath();
    cizim.moveTo(a.x, a.y);
    cizim.lineTo(b.x, b.y);
    cizim.stroke();
  }

  function ciz() {
    kare = 0;
    cizim.clearRect(0, 0, genislik, yukseklik);
    // Ortak saat sayesinde sayfa değişiminde uçuş aynı evreden sürer.
    const saniye = hareket.matches ? (performance.timeOrigin + performance.now()) / 1000 : 0;
    const merkezX = genislik * .5, merkezY = yukseklik * .46;
    yonX += ((imlec ? imlec.x - merkezX : 0) * .10 - yonX) * .07;
    yonY += ((imlec ? imlec.y - merkezY : 0) * .10 - yonY) * .07;
    const noktalar = [];
    for (const y of yildizlar) {
      const evre = (y.evre + saniye * y.hiz) % 1;
      const olcek = 1 / (1.85 - evre * 1.62);
      const dx = (y.x - yonX) * olcek, dy = (y.y - yonY) * olcek;
      const x = merkezX + dx + yonX, yPos = merkezY + dy + yonY;
      if (x < -10 || yPos < -10 || x > genislik + 10 || yPos > yukseklik + 10) continue;
      const yakinlik = imlec ? Math.max(0, 1 - Math.hypot(imlec.x - x, imlec.y - yPos) / 170) : 0;
      noktalar.push({
        x: x + (imlec ? (imlec.x - x) * yakinlik * .22 : 0),
        y: yPos + (imlec ? (imlec.y - yPos) * yakinlik * .22 : 0),
        r: y.r * olcek, yakinlik,
        izX: dx * olcek * y.hiz * .15, izY: dy * olcek * y.hiz * .15,
        parlaklik: Math.min(1, evre * 14, (1 - evre) * 18)
      });
    }
    const celik = '#83919e';
    const kirmizi = '#eb4958';
    for (const [i, a] of noktalar.entries()) {
      for (let j = i + 1; j < noktalar.length; j++) {
        const b = noktalar[j];
        if (Math.abs(a.x - b.x) >= mesafe || Math.abs(a.y - b.y) >= mesafe) continue;
        const uzaklik = Math.hypot(a.x - b.x, a.y - b.y);
        if (uzaklik < mesafe) bagla(a, b, celik, .2 * (1 - uzaklik / mesafe) * Math.min(a.parlaklik, b.parlaklik));
      }
      if (hareket.matches) bagla(a, {x: a.x - a.izX, y: a.y - a.izY}, celik, .3 * a.parlaklik);
      if (a.yakinlik) bagla(a, imlec, kirmizi, a.yakinlik * .5 * a.parlaklik);
      cizim.globalAlpha = (.42 + .4 * a.yakinlik) * a.parlaklik;
      cizim.fillStyle = a.yakinlik ? kirmizi : celik;
      cizim.beginPath();
      cizim.arc(a.x, a.y, a.r + a.yakinlik, 0, Math.PI * 2);
      cizim.fill();
    }
    document.body.classList.add('yildizlar-hazir');
    if (hareket.matches) yenile();
  }

  function yenile() {
    if (!kare && !document.hidden && gorunurOrtam.matches) kare = requestAnimationFrame(ciz);
  }
  function birak() {
    imlec = null;
    halka.classList.remove('gorunur');
    yenile();
  }
  function izle(e) {
    if (!hareket.matches) return;
    if (e.target.closest(VERI_ALANI)) {
      if (imlec) birak();
      return;
    }
    imlec = {x: e.clientX, y: e.clientY};
    halka.style.transform = 'translate(' + imlec.x + 'px,' + imlec.y + 'px)';
    halka.classList.toggle('gorunur', e.pointerType === 'mouse' && !e.target.closest('input,textarea,select,[contenteditable=true]'));
    halka.classList.toggle('hedefte', !!e.target.closest('a,button,summary,label'));
    yenile();
  }
  document.addEventListener('pointermove', izle, {passive: true});
  document.addEventListener('pointerdown', izle, {passive: true});
  document.addEventListener('pointerup', e => { if (e.pointerType !== 'mouse') birak(); });
  document.documentElement.addEventListener('pointerleave', birak);
  document.addEventListener('pointercancel', birak);
  document.addEventListener('keydown', birak);
  window.addEventListener('blur', birak);
  hareket.addEventListener('change', () => {
    yonX = yonY = 0;
    birak();
  });
  document.addEventListener('visibilitychange', yenile);
  gorunurOrtam.addEventListener('change', yenile);
  window.addEventListener('resize', boyutlandir);
  boyutlandir();
})();
