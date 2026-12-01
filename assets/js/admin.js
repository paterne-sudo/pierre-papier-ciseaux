/* Admin : libellés des colonnes pour les tableaux en version téléphone + confirmation des actions sensibles. */
'use strict';
for (const t of document.querySelectorAll('table.t.stack')) {
  const titres = [...t.querySelectorAll('thead th')].map(th => th.textContent.trim());
  for (const tr of t.querySelectorAll('tbody tr')) [...tr.children].forEach((td, i) => { if (!td.dataset.l) td.dataset.l = titres[i] || ''; });
}
document.addEventListener('submit', e => {
  const msg = e.target.dataset.confirmer;
  if (msg && !window.confirm(msg)) e.preventDefault();
});
