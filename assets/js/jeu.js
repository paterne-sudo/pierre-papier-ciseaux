/* Page de jeu : choix, mise, animation, appel au serveur (qui tire le coup du robot et met à jour le solde). */
'use strict';
(() => {
  const { COUPS, NOM, reduit, $, fcfa, attendre, main, mot, jingle, debloquerAudio } = window.PPC;
  const app = $('jeu');
  if (!app) return;
  const CSRF = app.dataset.csrf;
  const MIN = Number(app.dataset.min) || 10;
  const MAX = Number(app.dataset.max) || 50000;
  let solde = Number(app.dataset.solde) || 0;
  let choix = null, occupe = false;

  /* ---------- Affichage ---------- */
  $('moves').replaceChildren(...COUPS.map(c => {
    const b = document.createElement('button');
    b.className = 'move'; b.type = 'button'; b.dataset.m = c; b.setAttribute('aria-pressed', 'false');
    const img = main(c); img.removeAttribute('class');
    b.append(img, NOM[c]);
    return b;
  }));
  const montrer = (moi, robot) => { $('hMe').replaceChildren(main(moi)); $('hBot').replaceChildren(main(robot, true)); };
  montrer('pierre', 'pierre');

  const mise = () => Math.floor(Number($('mise').value) || 0);
  const plafond = () => Math.min(MAX, Math.max(solde, MIN));
  const setMise = v => { $('mise').value = Math.max(MIN, Math.min(v, plafond())); rendu(); };

  function rendu() {
    $('solde').textContent = fcfa(solde);
    const m = mise();
    let msg = '';
    if (solde < MIN) msg = 'Ton solde est vide : recharge pour jouer.';
    else if (!choix) msg = 'Choisis Pierre, Papier ou Ciseaux.';
    else if (m < MIN) msg = 'Mise minimum : ' + fcfa(MIN) + '.';
    else if (m > MAX) msg = 'Mise maximum : ' + fcfa(MAX) + '.';
    else if (m > solde) msg = 'Pas assez sur ton solde.';
    else msg = 'Gagné : +' + fcfa(m) + ' · Égalité : −' + fcfa(Math.ceil(m / 2)) + ' · Perdu : −' + fcfa(m);
    $('hint').textContent = msg;
    const vide = solde < MIN;
    $('play').textContent = vide ? 'Recharger mon compte' : 'Lancer';
    $('play').disabled = !vide && (occupe || !choix || m < MIN || m > MAX || m > solde);
    for (const b of document.querySelectorAll('.move')) b.setAttribute('aria-pressed', String(b.dataset.m === choix));
  }

  /* ---------- Confettis de victoire ---------- */
  const fx = $('fx'), ctx = fx.getContext('2d');
  let parts = [], raf = 0;
  const COULEURS = ['#e63946', '#1d4ed8', '#3ddc84', '#ffd23f', '#ffffff', '#ff8c1a'];
  function feter(gain) {
    $('arena').classList.add('won'); $('lMe').classList.add('winner');
    if (reduit) return;
    const g = document.createElement('div'); g.className = 'gain'; g.textContent = '+' + fcfa(gain);
    document.body.appendChild(g); setTimeout(() => g.remove(), 1700);
    const d = devicePixelRatio, W = fx.width = innerWidth * d, H = fx.height = innerHeight * d;
    for (let i = 0; i < 140; i++) {
      const gauche = i % 2 === 0;
      parts.push({ x: gauche ? 0 : W, y: H * .55, vx: (gauche ? 1 : -1) * (4 + Math.random() * 9) * d, vy: -(8 + Math.random() * 12) * d,
        w: (6 + Math.random() * 6) * d, h: (10 + Math.random() * 8) * d, r: Math.random() * 6, vr: (Math.random() - .5) * .4,
        c: COULEURS[i % COULEURS.length], piece: Math.random() < .15 });
    }
    if (!raf) raf = requestAnimationFrame(image);
  }
  function image() {
    const H = fx.height, d = devicePixelRatio;
    ctx.clearRect(0, 0, fx.width, H);
    for (const p of parts) {
      p.vy += .35 * d; p.vx *= .99; p.x += p.vx; p.y += p.vy; p.r += p.vr;
      ctx.save(); ctx.translate(p.x, p.y); ctx.rotate(p.r);
      if (p.piece) {
        ctx.fillStyle = '#ffd23f'; ctx.strokeStyle = '#1b1b1b'; ctx.lineWidth = 2 * d;
        ctx.beginPath(); ctx.arc(0, 0, 8 * d, 0, 7); ctx.fill(); ctx.stroke();
        ctx.fillStyle = '#1b1b1b'; ctx.font = `800 ${10 * d}px Nunito`; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText('F', 0, d);
      } else { ctx.fillStyle = p.c; ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h * Math.abs(Math.cos(p.r * 2))); }
      ctx.restore();
    }
    parts = parts.filter(p => p.y < H + 40 * d);
    raf = parts.length ? requestAnimationFrame(image) : (ctx.clearRect(0, 0, fx.width, H), 0);
  }

  /* ---------- Appel au serveur ---------- */
  async function demanderPartie(c, m) {
    const r = await fetch('api/jouer.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
      body: JSON.stringify({ choix: c, mise: m }),
      credentials: 'same-origin',
    });
    if (r.status === 401) { location.href = 'connexion.php'; throw new Error('Session expirée'); }
    const data = await r.json().catch(() => ({}));
    if (!r.ok || !data.ok) throw new Error(data.erreur || 'Erreur réseau. Réessaie.');
    return data;
  }

  /* ---------- Une partie ---------- */
  async function jouer() {
    if (solde < MIN) { location.href = 'recharge.php'; return; }
    const m = mise();
    if (occupe || !choix || m < MIN || m > MAX || m > solde) return;
    occupe = true; rendu();
    const v = $('verdict'), arene = $('arena');
    v.className = 'verdict'; arene.classList.remove('won'); $('lMe').classList.remove('winner');
    $('lMe').textContent = ''; $('lBot').textContent = '';
    montrer('pierre', 'pierre');
    debloquerAudio();

    const requete = demanderPartie(choix, m).then(d => ({ d }), e => ({ e }));
    for (const [c, txt] of [['pierre', 'Pierre…'], ['papier', 'Papier…'], ['ciseaux', 'Ciseaux !']]) {
      mot(c);
      v.textContent = txt;
      arene.classList.remove('pump'); void arene.offsetWidth; arene.classList.add('pump');
      await attendre(reduit ? 450 : 620);
    }
    arene.classList.remove('pump');
    const { d, e } = await requete;
    if (e) {
      v.textContent = e.message; v.classList.add('lose');
      occupe = false; rendu(); return;
    }
    montrer(d.choix, d.robot);
    $('lMe').textContent = NOM[d.choix]; $('lBot').textContent = NOM[d.robot];
    solde = d.solde;
    if (d.resultat === 'egalite') { v.textContent = 'Égalité… −' + fcfa(-d.variation); v.classList.add('draw'); jingle('egalite'); }
    else if (d.resultat === 'gagne') { v.textContent = 'Gagné ! +' + fcfa(d.variation); v.classList.add('win'); feter(d.variation); jingle('gagne'); }
    else { v.textContent = 'Perdu… −' + fcfa(-d.variation); v.classList.add('lose'); jingle('perdu'); }
    if (mise() > solde && solde >= MIN) $('mise').value = Math.min(solde, MAX);
    occupe = false; rendu();
  }

  /* ---------- Événements ---------- */
  $('moves').addEventListener('click', e => { const b = e.target.closest('.move'); if (!b || occupe) return; choix = b.dataset.m; rendu(); });
  $('minus').addEventListener('click', () => setMise(mise() - 10));
  $('plus').addEventListener('click', () => setMise(mise() + 10));
  $('quick').addEventListener('click', e => { const b = e.target.closest('button'); if (!b) return; setMise(b.dataset.v === 'all' ? plafond() : Number(b.dataset.v)); });
  $('mise').addEventListener('input', rendu);
  $('play').addEventListener('click', jouer);

  const bSon = $('snd');
  const peindreSon = () => { bSon.setAttribute('aria-pressed', String(window.PPC.son)); bSon.setAttribute('aria-label', window.PPC.son ? 'Son activé' : 'Son coupé'); };
  peindreSon();
  bSon.addEventListener('click', () => { window.PPC.setSon(!window.PPC.son); peindreSon(); });

  const menu = $('menu'), bMenu = $('meBtn');
  bMenu.addEventListener('click', () => { menu.hidden = !menu.hidden; bMenu.setAttribute('aria-expanded', String(!menu.hidden)); });
  document.addEventListener('click', e => { if (!e.target.closest('#menu') && !e.target.closest('#meBtn')) { menu.hidden = true; bMenu.setAttribute('aria-expanded', 'false'); } });

  if (solde >= MIN && mise() > solde) $('mise').value = Math.min(solde, MAX);
  rendu();
})();
