/* Page de recharge : montants rapides et libellé du bouton « Payer … ». */
'use strict';
(() => {
  const { $, fcfa } = window.PPC;
  const champ = $('rAmt'), bouton = $('pay'), formulaire = $('fRecharge');
  if (!champ) return;
  const peindre = () => { bouton.textContent = 'Payer ' + fcfa(Math.max(Math.floor(Number(champ.value) || 0), 0)); };
  $('rQuick').addEventListener('click', e => { const b = e.target.closest('button'); if (!b) return; champ.value = b.dataset.v; peindre(); });
  champ.addEventListener('input', peindre);
  formulaire.addEventListener('submit', () => { bouton.disabled = true; bouton.textContent = 'Redirection vers le paiement…'; });
  peindre();
})();
