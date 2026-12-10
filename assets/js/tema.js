/*
 * Rodaj — tema ön yükleyici. <head> içinde, CSS'ten önce ve senkron yüklenir;
 * böylece sayfa yanlış temada parlamaz. Tercih yalnızca "acik", "koyu" veya
 * "sistem" değeridir (kimlik veya oturum bilgisi değildir).
 */
(function () {
  var kok = document.documentElement;
  kok.classList.add('js');
  try {
    var tercih = window.localStorage.getItem('rodaj.tema');
    if (tercih === 'acik' || tercih === 'koyu') kok.setAttribute('data-tema', tercih);
  } catch (hata) { /* depolama kapalı: sistem teması */ }
})();
