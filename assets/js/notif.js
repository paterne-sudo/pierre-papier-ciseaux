/*
 * Sonnerie des notifications (joueur et admin).
 * Toutes les 3 s (15 s quand l'onglet est en arrière-plan), demande au serveur le nombre de messages non lus ; s'il augmente, la sonnerie
 * retentit et les compteurs (cloche du jeu, badge « Support » de l'admin) se mettent à jour.
 * Le son respecte le bouton son du jeu. Si le navigateur bloque le son (aucun clic encore sur la page),
 * il est joué au premier clic ou à la première touche.
 */
'use strict';
(() => {
  const admin = /\/admin\//.test(location.pathname);
  const vivants = document.querySelectorAll('[data-live]');   // montants du tableau de bord mis à jour en direct
  const URL_API = admin ? 'api-notifs.php' + (vivants.length ? '?chiffres=1' : '') : 'api/notifs.php';
  const CLE = admin ? 'ppc-nonlus-admin' : 'ppc-nonlus-joueur';
  const RAPIDE = 3000;   // page affichée : la sonnerie arrive en 3 s au plus
  const FOND = 15000;    // onglet en arrière-plan : économise l'hébergement
  const intervalle = () => (document.hidden ? FOND : RAPIDE);

  const audio = new Audio((admin ? '../' : '') + 'assets/sons/notification.mp3');
  audio.preload = 'auto';
  let enAttente = false;
  const sonActif = () => { try { return localStorage.getItem('ppc-son') !== '0'; } catch (e) { return true; } };
  function sonner() {
    if (!sonActif()) return;
    try {
      audio.currentTime = 0;
      const p = audio.play();
      if (p) p.catch(() => { enAttente = true; });
    } catch (e) { enAttente = true; }
  }
  const rattraper = () => { if (enAttente) { enAttente = false; sonner(); } };
  addEventListener('pointerdown', rattraper, { passive: true });
  addEventListener('keydown', rattraper);

  const lu = () => { try { return Number(localStorage.getItem(CLE)) || 0; } catch (e) { return 0; } };
  const retenir = n => { try { localStorage.setItem(CLE, String(n)); } catch (e) {} };

  /* ---------- Mise à jour des compteurs affichés ---------- */
  function badge(parent, cls, n) {
    if (!parent) return;
    let b = parent.querySelector('.' + cls);
    if (n > 0) {
      if (!b) { b = document.createElement('span'); b.className = cls; parent.appendChild(b); }
      b.textContent = String(Math.min(99, n));
    } else if (b) b.remove();
  }
  function lien(sel, texte, n) {
    const a = document.querySelector(sel);
    if (a) a.textContent = texte + (n ? ' (' + n + ')' : '');
  }
  function afficher(d) {
    if (d.chiffres) {
      for (const el of vivants) {
        const v = d.chiffres[el.dataset.live];
        if (!v) continue;
        const texte = el.dataset.signe ? v.signe : v.brut;
        if (el.textContent !== texte) { el.textContent = texte; el.classList.remove('flash-maj'); void el.offsetWidth; el.classList.add('flash-maj'); }
      }
    }
    if (admin) {
      badge(document.querySelector('.adm-nav a[href="support.php"]'), 'nb', d.support);
      return;
    }
    const cloche = document.querySelector('.cloche');
    badge(cloche, 'compteur', d.total);
    if (cloche) {
      cloche.setAttribute('aria-label', 'Notifications' + (d.total ? ' : ' + d.total + ' non lue(s)' : ''));
      cloche.setAttribute('href', d.support && !d.notifications ? 'support.php' : 'notifications.php');
    }
    lien('#menu a[href="notifications.php"]', 'Notifications', d.notifications);
    lien('#menu a[href="support.php"]', 'Contacter le support', d.support);
  }

  /* Sur une page de discussion du support, on affiche le nouveau message (sauf si une réponse est en cours d'écriture). */
  function rechargerDiscussion() {
    if (!/support\.php$/.test(location.pathname)) return;
    const zone = document.querySelector('textarea');
    if (zone && zone.value.trim() !== '') return;
    setTimeout(() => location.reload(), 1200);
  }

  let minuteur = null, fini = false;
  async function verifier() {
    try {
      const r = await fetch(URL_API, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
      if (r.status === 401 || r.status === 403) { fini = true; clearInterval(minuteur); return; } // session terminée
      if (!r.ok) return;
      const d = await r.json();
      if (!d.ok) return;
      if (d.total > lu()) { sonner(); rechargerDiscussion(); }
      retenir(d.total);
      afficher(d);
    } catch (e) { /* réseau indisponible : on réessaiera */ }
  }

  const cadence = () => { if (fini) return; clearInterval(minuteur); minuteur = setInterval(verifier, intervalle()); };
  verifier();
  cadence();
  document.addEventListener('visibilitychange', () => { cadence(); if (!document.hidden) verifier(); });
})();
