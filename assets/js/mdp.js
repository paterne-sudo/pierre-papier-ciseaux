/* Icône œil : afficher ou masquer le mot de passe. */
'use strict';
document.addEventListener('click', e => {
  const b = e.target.closest('.eye');
  if (!b) return;
  e.preventDefault();
  const champ = b.parentElement.querySelector('input');
  const visible = champ.type === 'password';
  champ.type = visible ? 'text' : 'password';
  b.setAttribute('aria-pressed', String(visible));
  b.setAttribute('aria-label', visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
  champ.focus({ preventScroll: true });
  try { const n = champ.value.length; champ.setSelectionRange(n, n); } catch (err) {}
});
