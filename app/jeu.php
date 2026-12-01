<?php
/**
 * Règles du jeu et déroulement d'une partie.
 * Le coup du robot est tiré côté serveur avec random_int (générateur cryptographique) :
 * il ne dépend ni de la mise, ni du solde du joueur, ni de la caisse.
 */
declare(strict_types=1);

const COUPS = ['pierre', 'papier', 'ciseaux'];
const BAT = ['pierre' => 'ciseaux', 'papier' => 'pierre', 'ciseaux' => 'papier'];

/** Résultat pour le joueur : gagne | egalite | perdu */
function resultat_manche(string $choix, string $robot): string
{
    if ($choix === $robot) {
        return 'egalite';
    }
    return BAT[$choix] === $robot ? 'gagne' : 'perdu';
}

/** Gain (+) ou perte (−) : gagné = +mise, égalité = −moitié (arrondie au-dessus), perdu = −mise. */
function variation_solde(string $resultat, int $mise): int
{
    return match ($resultat) {
        'gagne'   => $mise,
        'egalite' => -intdiv($mise + 1, 2),
        default   => -$mise,
    };
}

/**
 * Joue une partie pour le joueur. Lève InvalidArgumentException si la demande n'est pas valable.
 * @return array{choix:string, robot:string, resultat:string, variation:int, solde:int}
 */
function jouer_partie(int $userId, string $choix, int $mise): array
{
    if (!in_array($choix, COUPS, true)) {
        throw new InvalidArgumentException('Choisis Pierre, Papier ou Ciseaux.');
    }
    $min = (int) config('jeu.mise_min', 10);
    $max = (int) config('jeu.mise_max', 50000);
    if ($mise < $min) {
        throw new InvalidArgumentException('Mise minimum : ' . f_cfa($min) . '.');
    }
    if ($mise > $max) {
        throw new InvalidArgumentException('Mise maximum : ' . f_cfa($max) . '.');
    }

    return db_transaction(function () use ($userId, $choix, $mise): array {
        $req = db()->prepare('SELECT solde FROM users WHERE id = ?' . db_verrou());
        $req->execute([$userId]);
        $solde = $req->fetchColumn();
        if ($solde === false) {
            throw new InvalidArgumentException('Compte introuvable.');
        }
        $solde = (int) $solde;
        if ($mise > $solde) {
            throw new InvalidArgumentException('Pas assez sur ton solde.');
        }
        // La caisse doit pouvoir payer le gain si le joueur gagne (le tirage, lui, ne change jamais)
        if ($mise > caisse_solde()) {
            throw new InvalidArgumentException('Cette mise est trop élevée pour le moment. Essaie une mise plus petite.');
        }
        // Cadence : une partie par seconde au plus, vérifiée en base (valable même avec plusieurs sessions ouvertes)
        $der = db()->prepare('SELECT jouee_le FROM parties WHERE user_id = ? ORDER BY id DESC LIMIT 1');
        $der->execute([$userId]);
        $derniere = $der->fetchColumn();
        if ($derniere !== false && time() - (int) strtotime((string) $derniere) < (int) ceil((float) config('jeu.delai_parties', 1.0))) {
            throw new InvalidArgumentException('Doucement ! Attends une seconde.');
        }

        $robot = COUPS[random_int(0, 2)];
        $resultat = resultat_manche($choix, $robot);
        $variation = variation_solde($resultat, $mise);
        $nouveau = $solde + $variation;

        db()->prepare('UPDATE users SET solde = ? WHERE id = ?')->execute([$nouveau, $userId]);
        db()->prepare(
            'INSERT INTO parties (user_id, choix, robot, mise, resultat, variation, solde_apres, jouee_le)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$userId, $choix, $robot, $mise, $resultat, $variation, $nouveau, db_maintenant()]);

        return [
            'choix'     => $choix,
            'robot'     => $robot,
            'resultat'  => $resultat,
            'variation' => $variation,
            'solde'     => $nouveau,
        ];
    });
}
