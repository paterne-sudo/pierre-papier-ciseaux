/* Accueil : partie de démonstration en boucle + léger effet 3D sur ordinateur. */
'use strict';
(() => {
  const { NOM, reduit, $, fcfa, main, pieces } = window.PPC;
  const arene = $('demo');
  if (!arene) return;
  const DEMO = [['pierre', 'ciseaux', 10], ['papier', 'pierre', 100], ['ciseaux', 'papier', 500]];
  let i = 0, minuteur = null;

  const montrer = (a, b) => { $('dMe').replaceChildren(main(a)); $('dBot').replaceChildren(main(b, true)); };

  function reveler() {
    const [a, b, gain] = DEMO[i++ % DEMO.length];
    montrer(a, b);
    $('dLMe').textContent = NOM[a];
    $('dLBot').textContent = NOM[b];
    const v = $('dV');
    v.className = 'verdict win';
    v.textContent = 'Gagné ! +' + fcfa(gain);
    arene.classList.add('won');
    pieces(arene);
  }

  function manche() {
    const v = $('dV');
    arene.classList.remove('won');
    montrer('pierre', 'pierre');
    $('dLMe').textContent = ''; $('dLBot').textContent = '';
    v.className = 'verdict';
    const mots = ['Pierre…', 'Papier…', 'Ciseaux !'];
    let k = 0;
    const battement = () => {
      v.textContent = mots[k];
      arene.classList.remove('pump'); void arene.offsetWidth; arene.classList.add('pump');
      minuteur = setTimeout(++k < 3 ? battement : () => { arene.classList.remove('pump'); reveler(); minuteur = setTimeout(manche, 2600); }, 560);
    };
    battement();
  }

  montrer('pierre', 'ciseaux');
  setTimeout(reveler, 1100);
  if (!reduit) minuteur = setTimeout(manche, 3400);
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) { clearTimeout(minuteur); minuteur = null; }
    else if (!minuteur && !reduit) minuteur = setTimeout(manche, 800);
  });

  if (matchMedia('(pointer:fine)').matches && !reduit) {
    arene.addEventListener('pointermove', e => {
      const r = arene.getBoundingClientRect(), x = (e.clientX - r.left) / r.width - .5, y = (e.clientY - r.top) / r.height - .5;
      arene.style.transform = `perspective(900px) rotateY(${x * 8}deg) rotateX(${-y * 8}deg)`;
    });
    arene.addEventListener('pointerleave', () => { arene.style.transform = ''; });
  }
})();
