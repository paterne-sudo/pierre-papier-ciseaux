<?php
/**
 * Tests rapides (sans dépendance) : php tests/tests.php
 * Vérifie les règles du jeu, les numéros de téléphone et la signature des webhooks FedaPay.
 */
declare(strict_types=1);

define('RACINE', dirname(__DIR__));
$GLOBALS['CONFIG'] = ['env' => 'dev', 'fedapay' => ['mode' => 'sandbox']];
function config(string $chemin, $defaut = null)
{
    $v = $GLOBALS['CONFIG'];
    foreach (explode('.', $chemin) as $k) {
        if (!is_array($v) || !array_key_exists($k, $v)) return $defaut;
        $v = $v[$k];
    }
    return $v;
}
require RACINE . '/app/fonctions.php';
require RACINE . '/app/jeu.php';
require RACINE . '/app/fedapay.php';

$echecs = 0;
function verifier(string $nom, bool $ok): void
{
    global $echecs;
    echo ($ok ? '  ok   ' : '  ÉCHEC ') . $nom . PHP_EOL;
    if (!$ok) $echecs++;
}

echo "Règles du jeu\n";
verifier('pierre bat ciseaux', resultat_manche('pierre', 'ciseaux') === 'gagne');
verifier('papier bat pierre', resultat_manche('papier', 'pierre') === 'gagne');
verifier('ciseaux bat papier', resultat_manche('ciseaux', 'papier') === 'gagne');
verifier('pierre perd contre papier', resultat_manche('pierre', 'papier') === 'perdu');
verifier('même main = égalité', resultat_manche('ciseaux', 'ciseaux') === 'egalite');
verifier('gagné : +mise', variation_solde('gagne', 100) === 100);
verifier('perdu : −mise', variation_solde('perdu', 100) === -100);
verifier('égalité : −moitié', variation_solde('egalite', 100) === -50);
verifier('égalité mise impaire : arrondi au-dessus', variation_solde('egalite', 15) === -8);

echo "Tirage équitable (30 000 tirages)\n";
$compte = array_fill_keys(COUPS, 0);
for ($i = 0; $i < 30000; $i++) $compte[COUPS[random_int(0, 2)]]++;
foreach ($compte as $coup => $n) verifier("$coup ≈ 1/3 ($n)", abs($n - 10000) < 600);

echo "Téléphones\n";
verifier('10 chiffres', tel_normaliser('01 97 12 34 56') === '0197123456');
verifier('8 chiffres', tel_normaliser('97123456') === '97123456');
verifier('avec +229', tel_normaliser('+229 01 97 12 34 56') === '0197123456');
verifier('avec 00229', tel_normaliser('00229 97 12 34 56') === '97123456');
verifier('trop court refusé', tel_normaliser('1234') === null);

echo "Signature webhook FedaPay\n";
$secret = 'wh_sandbox_test';
$corps = '{"name":"transaction.approved","entity":{"id":42}}';
$t = time();
$sig = hash_hmac('sha256', $t . '.' . $corps, $secret);
verifier('signature correcte acceptée', fedapay_signature_valide($corps, "t=$t,s=$sig", $secret));
verifier('corps modifié refusé', !fedapay_signature_valide($corps . ' ', "t=$t,s=$sig", $secret));
verifier('mauvais secret refusé', !fedapay_signature_valide($corps, "t=$t,s=$sig", 'autre'));
$vieux = $t - 3600;
$sigVieux = hash_hmac('sha256', $vieux . '.' . $corps, $secret);
verifier('signature trop ancienne refusée', !fedapay_signature_valide($corps, "t=$vieux,s=$sigVieux", $secret));
verifier('en-tête vide refusé', !fedapay_signature_valide($corps, '', $secret));

echo $echecs === 0 ? "\nTous les tests passent.\n" : "\n$echecs test(s) en échec.\n";
exit($echecs === 0 ? 0 : 1);
