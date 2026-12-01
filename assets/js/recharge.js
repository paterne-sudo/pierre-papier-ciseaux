/* Pages de recharge et de retrait : montants rapides et libellé du bouton (« Payer … » / « Retirer … »). */
'use strict';
(() => {
  const { $, fcfa } = window.PPC;
  const champ = $('rAmt'), bouton = $('pay'), formulaire = $('fRecharge') || $('fRetrait');
  if (!champ || !bouton || !formulaire) return;
  const libelle = bouton.dataset.libelle || 'Payer';
  const peindre = () => { bouton.textContent = libelle + ' ' + fcfa(Math.max(Math.floor(Number(champ.value) || 0), 0)); };
  $('rQuick').addEventListener('click', e => { const b = e.target.closest('button'); if (!b) return; champ.value = b.dataset.v; peindre(); });
  champ.addEventListener('input', peindre);
  formulaire.addEventListener('submit', () => {
    bouton.disabled = true;
    bouton.textContent = formulaire.id === 'fRetrait' ? 'Envoi en cours…' : 'Redirection vers le paiement…';
  });
  peindre();
})();
