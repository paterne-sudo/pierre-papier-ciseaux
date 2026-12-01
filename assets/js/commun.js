/* Pierre Papier Ciseaux — outils partagés : mains, sons, voix, format des montants. */
'use strict';
window.PPC = (() => {
  const COUPS = ['pierre', 'papier', 'ciseaux'];
  const NOM = { pierre: 'Pierre', papier: 'Papier', ciseaux: 'Ciseaux' };
  const reduit = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const $ = id => document.getElementById(id);
  const fcfa = n => Number(n).toLocaleString('fr-FR') + ' F';
  const attendre = ms => new Promise(r => setTimeout(r, ms));

  /* Mains illustrées, pointant vers la droite ; celle du robot est retournée en miroir par le CSS. */
  const main = (coup, robot) => {
    const img = document.createElement('img');
    img.className = 'hand';
    img.alt = '';
    img.draggable = false;
    img.src = 'assets/img/mains/' + (robot ? 'robot-' : '') + coup + '.webp';
    return img;
  };
  for (const c of COUPS) for (const k of ['', 'robot-']) { const i = new Image(); i.src = 'assets/img/mains/' + k + c + '.webp'; }

  /* ---------- Son ---------- */
  let son = true;
  try { son = localStorage.getItem('ppc-son') !== '0'; } catch (e) {}
  const setSon = v => { son = v; try { localStorage.setItem('ppc-son', v ? '1' : '0'); } catch (e) {} if (!v) try { speechSynthesis.cancel(); } catch (e) {} };

  let ac = null;
  const CLIPS = {};
  let chargement = null;
  function chargerClips() {
    if (chargement || !ac) return;
    chargement = Promise.all(COUPS.map(c => fetch('assets/sons/' + c + '.mp3')
      .then(r => { if (!r.ok) throw 0; return r.arrayBuffer(); })
      .then(b => new Promise((ok, ko) => ac.decodeAudioData(b, ok, ko)))
      .then(buf => { CLIPS[c] = buf; })
      .catch(() => {})));
  }
  function debloquerAudio() {
    try {
      if (!ac) ac = new (window.AudioContext || window.webkitAudioContext)();
      if (ac.state === 'suspended') ac.resume();
      chargerClips();
    } catch (e) { ac = null; }
  }
  document.addEventListener('pointerdown', debloquerAudio);

  let voix = null;
  const choisirVoix = () => { try { const vs = speechSynthesis.getVoices().filter(v => /^fr/i.test(v.lang)); voix = vs.find(v => /fr[-_]FR/i.test(v.lang)) || vs[0] || null; } catch (e) {} };
  try { choisirVoix(); speechSynthesis.addEventListener('voiceschanged', choisirVoix); } catch (e) {}
  function dire(t) {
    if (!son || !('speechSynthesis' in window)) return;
    try { speechSynthesis.cancel(); const u = new SpeechSynthesisUtterance(t); u.lang = 'fr-FR'; if (voix) u.voice = voix; u.rate = 1.15; speechSynthesis.speak(u); } catch (e) {}
  }
  function note(f, t0, duree, type = 'triangle', vol = .18) {
    if (!ac) return;
    const o = ac.createOscillator(), g = ac.createGain();
    o.type = type; o.frequency.value = f;
    const t = ac.currentTime + t0;
    g.gain.setValueAtTime(0, t); g.gain.linearRampToValueAtTime(vol, t + .01); g.gain.exponentialRampToValueAtTime(.0001, t + duree);
    o.connect(g).connect(ac.destination); o.start(t); o.stop(t + duree + .05);
  }
  /* Ta voix enregistrée (« pierre », « papier », « ciseaux ») ; sinon la voix du téléphone. */
  function mot(c) {
    if (!son) return;
    if (ac && COUPS.every(k => CLIPS[k])) {
      try { const s = ac.createBufferSource(); s.buffer = CLIPS[c]; s.connect(ac.destination); s.start(); return; } catch (e) {}
    }
    dire(NOM[c]);
    note(c === 'ciseaux' ? 330 : 220, 0, .12, 'square', .07);
  }
  function jingle(type) {
    if (!son || !ac) return;
    if (type === 'gagne') { [523, 659, 784, 1047].forEach((f, i) => note(f, i * .1, .25, 'triangle', .2)); note(1319, .42, .5, 'triangle', .16); }
    else if (type === 'perdu') [392, 330, 262].forEach((f, i) => note(f, i * .16, .3, 'sawtooth', .08));
    else [440, 415].forEach((f, i) => note(f, i * .18, .25, 'triangle', .14));
  }

  /* Pièces « F » qui jaillissent du centre d'un élément */
  function pieces(zone, n = 10) {
    if (reduit) return;
    for (let i = 0; i < n; i++) {
      const c = document.createElement('span');
      c.className = 'coin'; c.textContent = 'F';
      const a = Math.random() * Math.PI * 2, d = 90 + Math.random() * 90;
      c.style.setProperty('--x', Math.cos(a) * d + 'px');
      c.style.setProperty('--y', (Math.sin(a) * d * .7 - 40) + 'px');
      c.style.setProperty('--r', (Math.random() * 720 - 360) + 'deg');
      c.style.animationDelay = (i * 25) + 'ms';
      zone.appendChild(c);
      setTimeout(() => c.remove(), 1300);
    }
  }

  return { COUPS, NOM, reduit, $, fcfa, attendre, main, mot, jingle, debloquerAudio, pieces, get son() { return son; }, setSon };
})();
