# Structure du jeu et algorithme du tirage

Ce document décrit comment le jeu est organisé, comment se déroule une partie,
et comment le coup du robot est tiré au hasard.

---

## 1. Structure de la plateforme

```mermaid
flowchart LR
    A[Accueil<br>index.php] -->|Commencer à jouer| C{Compte ?}
    C -->|non| I[Inscription<br>inscription.php]
    C -->|oui| L[Connexion<br>connexion.php]
    I --> R[Recharge<br>recharge.php]
    L --> J[Jeu<br>jeu.php]
    J -->|solde vide / menu| R
    R -->|page FedaPay| RR[Retour paiement<br>recharge-retour.php]
    RR --> J
    J -->|menu| W[Retrait<br>retrait.php]
    W --> WS[Suivi du retrait<br>retrait-suivi.php]
    WS --> J
```

| Couche | Fichiers | Rôle |
|---|---|---|
| Pages | `index.php`, `connexion.php`, `inscription.php`, `jeu.php`, `recharge.php`, `retrait.php`… | HTML affiché au joueur |
| Interface | `assets/js/jeu.js`, `accueil.js`, `commun.js` | Animation, sons, appel à l'API. **Ne décide jamais du résultat.** |
| API | `api/jouer.php` | Reçoit le choix et la mise, renvoie le résultat |
| Règles | `app/jeu.php` | Tirage du robot, calcul du gain, mise à jour du solde |
| Argent | `app/recharges.php`, `app/retraits.php`, `app/fedapay.php` | Entrées (recharges) et sorties (retraits) via FedaPay |
| Données | tables `users`, `parties`, `recharges`, `retraits` | Comptes, soldes, historique de contrôle |

Le navigateur du joueur ne fait que **montrer** la partie. Le tirage et le solde sont gérés
**uniquement par le serveur** : modifier le JavaScript ne permet pas de tricher.

---

## 2. Déroulement d'une partie

```mermaid
sequenceDiagram
    participant J as Joueur (navigateur)
    participant A as api/jouer.php
    participant BD as Base de données
    J->>J: choisit sa main + sa mise, appuie sur « Lancer »
    J->>A: POST {choix, mise} + jeton CSRF
    Note over J: animation « Pierre… Papier… Ciseaux ! » (≈ 2 s)
    A->>A: vérifie connexion, jeton, délai entre parties
    A->>BD: début de transaction + verrou sur le solde du joueur
    A->>A: vérifie mise ≥ 10 F et mise ≤ solde
    A->>A: robot = tirage_aleatoire()
    A->>A: résultat + gain/perte
    A->>BD: nouveau solde + enregistrement de la partie
    A->>BD: fin de transaction
    A-->>J: {robot, resultat, variation, solde}
    J->>J: révèle les deux mains, affiche le résultat
```

### Pseudo-code

```
FONCTION jouer_partie(joueur, choix, mise)
    SI choix n'est pas dans {pierre, papier, ciseaux} ALORS refuser
    SI mise < MISE_MIN ALORS refuser

    DÉBUT TRANSACTION
        solde ← lire le solde du joueur EN LE VERROUILLANT
        SI mise > solde ALORS annuler et refuser

        robot ← COUPS[ entier_aléatoire_sûr(0, 2) ]      // voir section 3

        SI choix = robot                      ALORS resultat ← "egalite"
        SINON SI choix bat robot              ALORS resultat ← "gagne"
        SINON                                       resultat ← "perdu"

        SELON resultat
            "gagne"   : variation ← +mise
            "egalite" : variation ← −arrondi_supérieur(mise / 2)
            "perdu"   : variation ← −mise

        nouveau_solde ← solde + variation
        enregistrer nouveau_solde
        enregistrer la partie (choix, robot, mise, resultat, variation, nouveau_solde, date)
    FIN TRANSACTION

    RENVOYER robot, resultat, variation, nouveau_solde
```

Qui bat qui :

| Le joueur joue | Il bat | Il perd contre |
|---|---|---|
| Pierre | Ciseaux | Papier |
| Papier | Pierre | Ciseaux |
| Ciseaux | Papier | Pierre |

---

## 3. L'algorithme du tirage aléatoire

Le code réel (`app/jeu.php`) :

```php
const COUPS = ['pierre', 'papier', 'ciseaux'];

$robot = COUPS[random_int(0, 2)];
```

### Pourquoi `random_int`

- C'est le **générateur cryptographique** de PHP : il puise dans la source de hasard du système
  (`getrandom()` sous Linux, `/dev/urandom`, ou l'équivalent Windows).
  Ses résultats ne peuvent pas être prédits, même en connaissant les tirages précédents.
- Il est **uniforme** : 0, 1 et 2 sortent chacun avec une probabilité d'exactement 1/3.
  PHP évite le biais du « modulo » en rejetant les valeurs qui fausseraient la répartition.
- À ne pas utiliser pour ce genre de jeu : `rand()`, `mt_rand()`, `Math.random()` (JavaScript).
  Ils sont prévisibles si l'on observe assez de tirages.

### Ce dont le tirage ne dépend PAS

Le tirage est fait **sans regarder** :
- le choix du joueur (il est reçu, mais n'entre pas dans le calcul du robot),
- la mise,
- le solde du joueur, ses parties précédentes, ses gains ou ses pertes,
- la caisse de la plateforme.

Chaque partie est **indépendante** des autres : une série de défaites ne rend pas la victoire
« plus probable » ensuite, et inversement.

### Probabilités pour le joueur

Quel que soit le coup choisi par le joueur :

| Résultat | Probabilité |
|---|---|
| Gagné | 1/3 ≈ 33,3 % |
| Égalité | 1/3 ≈ 33,3 % |
| Perdu | 1/3 ≈ 33,3 % |

---

## 4. Règle des gains et avantage de la plateforme

| Résultat | Variation du solde (mise de 100 F) |
|---|---|
| Gagné | +100 F |
| Égalité | −50 F (moitié de la mise, arrondie au-dessus) |
| Perdu | −100 F |

**Espérance pour le joueur, par partie :**

```
E = 1/3 × (+100) + 1/3 × (−50) + 1/3 × (−100) = −50/3 ≈ −16,67 F pour 100 F misés
```

- Avantage de la plateforme : **≈ 16,7 %** des sommes misées, sur un grand nombre de parties.
- Taux de redistribution aux joueurs : **≈ 83,3 %**.
- Cet avantage vient **uniquement de la règle de l'égalité** (le joueur y perd la moitié de sa mise).
  Le tirage, lui, reste parfaitement équitable.
- Si l'égalité rendait la mise (0 F), l'espérance serait exactement 0 : le jeu ne rapporterait rien à la plateforme.

Pour changer cet équilibre, il suffit de modifier `variation_solde()` dans `app/jeu.php`
(par exemple un gain de ×1,8 au lieu de ×2), **jamais** le tirage.

### La caisse (fonds de roulement)

L'argent de la plateforme est suivi dans une **caisse** (`app/caisse.php`) :

```
Caisse   = apports de l'admin − retraits de l'admin + mes gains
Mes gains = mises perdues + demi-mises des égalités − gains payés aux joueurs − cashback/bonus/corrections
```

- Quand un joueur perd (ou fait égalité), l'argent perdu entre dans la caisse ; quand il gagne, son gain sort de la caisse.
- La caisse est exactement l'argent présent sur FedaPay qui n'appartient pas aux joueurs (hors frais FedaPay) :
  `caisse = recharges + apports − retraits (joueurs et admin) − soldes des joueurs`.
- **Une mise n'est acceptée que si la caisse peut payer le gain** (mise ≤ caisse). Sinon la partie est refusée
  *avant* le tirage, avec le message « mise trop élevée ». Le tirage, lui, ne regarde jamais la caisse.
- L'administratrice retire son argent depuis la page **Ma caisse** (envoi FedaPay vers son Mobile Money) ;
  un retrait échoué reste dans la caisse.

---

## 5. Recharges et retraits

### Recharge (entrée d'argent)

```mermaid
stateDiagram-v2
    [*] --> pending : le joueur choisit un montant
    pending --> approved : FedaPay confirme le paiement → solde + montant (une seule fois)
    pending --> canceled : le joueur annule
    pending --> declined : paiement refusé
    pending --> error : montant payé ≠ montant attendu
```

Le statut est **toujours relu chez FedaPay** (`GET /transactions/{id}`) avant de créditer.
L'adresse de retour et le webhook peuvent arriver tous les deux : le crédit ne se fait qu'une fois.

### Retrait (sortie d'argent)

```mermaid
stateDiagram-v2
    [*] --> pending : demande → solde − montant (tout de suite)
    pending --> started : FedaPay commence l'envoi
    started --> sent : argent reçu par le joueur
    started --> failed : envoi échoué → solde + montant (remboursé une seule fois)
    pending --> failed : création refusée par FedaPay → remboursé
    pending --> failed : jamais démarré après 15 min → remboursé
```

Règles :
- Argent envoyé **uniquement sur le numéro du compte** ; confirmation par **mot de passe**.
- De 500 F à 200 000 F par retrait, 500 000 F maximum par 24 h (réglable dans `config/config.php`).
- Si la connexion avec FedaPay coupe **après** la création de l'envoi, le joueur n'est **pas**
  remboursé tout de suite : le statut reste « en cours » jusqu'à ce que FedaPay confirme
  (page de suivi ou webhook). Cela évite de payer deux fois.

---

## 6. Vérifier que le tirage est équitable

**Test automatique** : `php tests/tests.php` fait 30 000 tirages et vérifie que chaque main sort environ un tiers du temps.

**Sur les vraies parties**, dans phpMyAdmin :

```sql
-- Répartition des coups du robot (chaque ligne doit être proche de 33 %)
SELECT robot, COUNT(*) AS nb, ROUND(100 * COUNT(*) / (SELECT COUNT(*) FROM parties), 1) AS pourcentage
FROM parties GROUP BY robot;

-- Répartition des résultats (chacun proche de 33 %)
SELECT resultat, COUNT(*) AS nb FROM parties GROUP BY resultat;

-- Gain de la plateforme : somme des pertes des joueurs moins leurs gains (proche de 16,7 % des mises)
SELECT SUM(mise) AS total_mise, -SUM(variation) AS gain_plateforme,
       ROUND(-100 * SUM(variation) / SUM(mise), 1) AS pourcentage
FROM parties;
```
