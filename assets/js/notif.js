/*
 * Sonnerie des notifications (joueur et admin).
 * - Avec Pusher configuré (config « temps_reel ») : le serveur prévient le navigateur à l'instant où une
 *   notification ou un message est envoyé → la sonnerie retentit immédiatement.
 * - Sans Pusher (ou si la connexion temps réel tombe) : le navigateur vérifie toutes les 10 s.
 * Dans les deux cas, on redemande au serveur le nombre de messages non lus ; s'il augmente, la sonnerie
 * retentit et les compteurs (cloche du jeu, badge « Support » de l'admin) se mettent à jour.
 * Le son respecte le bouton son du jeu. Si le navigateur bloque le son (aucun clic encore sur la page),
 * il est joué au premier clic ou à la première touche.
 */
'use strict';
(() => {
  const admin = /\/admin\//.test(location.pathname);
  const URL_API = admin ? 'api-notifs.php' : 'api/notifs.php';
  const CLE = admin ? 'ppc-nonlus-admin' : 'ppc-nonlus-joueur';
  const RAPIDE = 10000;   // sans temps réel
  const LENT = 60000;     // filet de sécurité quand le temps réel fonctionne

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
  function cadence(ms) { if (fini) return; clearInterval(minuteur); minuteur = setInterval(verifier, ms); }
  async function verifier() {
    if (fini) return;
    try {
      const r = await fetch(URL_API, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
      if (r.status === 401 || r.status === 403) { fini = true; clearInterval(minuteur); if (window.__ppcPusher) window.__ppcPusher.disconnect(); return; } // session terminée
      if (!r.ok) return;
      const d = await r.json();
      if (!d.ok) return;
      if (d.total > lu()) { sonner(); rechargerDiscussion(); }
      retenir(d.total);
      afficher(d);
    } catch (e) { /* réseau indisponible : on réessaiera */ }
  }

  /* ---------- Temps réel (Pusher) ---------- */
  function tempsReel() {
    const cfg = document.getElementById('ppc-temps-reel');
    if (!cfg || typeof window.Pusher !== 'function') return;
    try {
      const pusher = new window.Pusher(cfg.dataset.cle, {
        cluster: cfg.dataset.cluster,
        forceTLS: true,
        enabledTransports: ['ws', 'wss'],   // WebSocket uniquement (compatible avec la politique de sécurité du site)
        channelAuthorization: { endpoint: cfg.dataset.auth, transport: 'ajax' },
      });
      window.__ppcPusher = pusher;
      for (const canal of cfg.dataset.canaux.split(',')) pusher.subscribe(canal).bind('nouveau', verifier);
      pusher.connection.bind('state_change', e => {
        if (e.current === 'connected') cadence(LENT);
        else if (['unavailable', 'failed', 'disconnected'].includes(e.current)) cadence(RAPIDE);
        if (e.current === 'connected' && e.previous !== 'initialized') verifier(); // rattrape ce qui est arrivé pendant la coupure
      });
    } catch (e) { /* le temps réel ne marche pas : la vérification régulière reste active */ }
  }

  verifier();
  cadence(RAPIDE);
  tempsReel();
  document.addEventListener('visibilitychange', () => { if (!document.hidden) verifier(); });
})();
