/*
 * Rodaj — tema ön yükleyici. <head> içinde, CSS'ten önce ve senkron yüklenir;
 * böylece sayfa yanlış temada parlamaz. Tercih yalnızca "acik", "koyu" veya
 * "sistem" değeridir (kimlik veya oturum bilgisi değildir).
 */
(function () {
  var kok = document.documentElement;
  kok.classList.add('js');
  function uygula() {
    try {
      var tercih = window.localStorage.getItem('rodaj.tema');
      if (tercih === 'acik' || tercih === 'koyu') kok.setAttribute('data-tema', tercih); else kok.removeAttribute('data-tema');
    } catch (hata) { /* depolama kapalı: sistem teması */ }
  }
  uygula();
  // Geri/ileri önbelleğinden (bfcache) dönen sayfa, başka sayfada seçilen temayı da almalı.
  window.addEventListener('pageshow', function (olay) { if (olay.persisted) uygula(); });
  // Tema renk geçişi sürerken sayfadan çıkılırsa yarım renkli görüntü yakalanmasın.
  window.addEventListener('pageswap', function (olay) {
    if (olay.viewTransition && kok.classList.contains('tema-gecisi')) olay.viewTransition.skipTransition();
  });
  // Sayfalar arası geçiş tarayıcı tarafından iptal edilirse sözün reddi konsola düşmesin.
  window.addEventListener('pagereveal', function (olay) {
    if (olay.viewTransition) olay.viewTransition.ready.catch(function () {});
  });
})();
