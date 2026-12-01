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
// Bouton « Tous mes gains » de la page Ma caisse : remplit le montant du retrait
document.addEventListener('click', e => {
  const b = e.target.closest('[data-remplir]');
  const champ = document.getElementById('montantRetrait');
  if (b && champ) { champ.value = b.dataset.remplir; champ.focus(); }
});
