# Pierre Papier Ciseaux

Jeu web de pierre-papier-ciseaux contre un robot, avec mise et recharge par Mobile Money
(MTN MoMo, Moov Money, Celtiis Cash) via **FedaPay**. PHP + MySQL, responsive (téléphone, tablette, ordinateur).

## Pages

| Page | Rôle |
|---|---|
| `index.php` | Accueil animé (démo en boucle, bandeau, bouton « Commencer à jouer ») |
| `connexion.php` | Connexion (numéro + mot de passe) |
| `inscription.php` | Création de compte (nom, numéro, mot de passe, 18 ans et plus) |
| `jeu.php` | La partie : choix, mise, animation, voix « Pierre… Papier… Ciseaux ! », confettis |
| `recharge.php` | Recharge du solde par Mobile Money (redirige vers la page de paiement FedaPay) |
| `recharge-retour.php` | Retour après paiement : vérifie le paiement chez FedaPay puis crédite |
| `webhook-fedapay.php` | Notification serveur à serveur de FedaPay pour les recharges et les retraits (même si le joueur ferme son navigateur) |
| `retrait.php` | Retrait des gains vers le Mobile Money du joueur (numéro du compte, confirmation par mot de passe) |
| `retrait-suivi.php` | Suivi du retrait : envoyé, en cours, ou échoué et remboursé |
| `notifications.php` | Messages envoyés par l'administrateur (cloche avec compteur dans le jeu) |
| `support.php` | « Contacter le support » : conversation avec l'administrateur |
| `paiement-simule.php` | Faux paiement pour tester sans FedaPay (uniquement en mode dev) |
| `api/jouer.php` | API appelée par le jeu : tire le coup du robot et met à jour le solde |

## Règles

- Mise de **10 F** à **50 000 F** (réglable dans la config).
- **Gagné** : +mise · **Égalité** : −moitié de la mise (arrondie au-dessus) · **Perdu** : −mise.
- Le coup du robot est tiré **sur le serveur** avec `random_int` (générateur cryptographique) :
  il ne dépend ni de la mise, ni du solde du joueur, ni de la caisse. Chaque main a une chance sur trois.
- Chaque partie est enregistrée dans la table `parties` (contrôle, litiges). Les joueurs ne voient pas cet historique.

📄 **Structure du jeu, algorithme du tirage et calcul de l'avantage de la plateforme : [docs/ALGORITHME.md](docs/ALGORITHME.md)**

## Retraits

- Le joueur retire ses gains vers **le numéro de son compte** uniquement, après avoir retapé son mot de passe.
- De 500 F à 200 000 F par retrait, 500 000 F maximum par 24 h (section `'jeu'` de la config).
- Le solde est débité à la demande ; si FedaPay n'arrive pas à envoyer l'argent, le montant est **remboursé automatiquement** (une seule fois).
- Les retraits partent du **solde de ton compte FedaPay** : il doit être suffisamment approvisionné (par les recharges des joueurs).
- FedaPay détecte l'opérateur à partir du numéro. D'après sa documentation, les retraits sont pris en charge pour MTN et Moov au Bénin.

## Prérequis

- PHP **8.1** ou plus, avec les extensions `pdo_mysql`, `curl`, `mbstring`
- MySQL 5.7+ ou MariaDB 10.3+
- (Optionnel, pour tester vite) `pdo_sqlite`

## Lancer sur ton ordinateur

```bash
git clone https://github.com/paterne-sudo/pierre-papier-ciseaux.git
cd pierre-papier-ciseaux
cp config/config.example.php config/config.php
```

Dans `config/config.php` :
- **Test rapide sans MySQL** : remplace la ligne `'dsn'` par celle en commentaire (`sqlite:`).
- **Avec MySQL** : crée une base `pierre_papier_ciseaux`, puis mets ton utilisateur et ton mot de passe.
- Laisse `'env' => 'dev'` et `'mode' => 'simulation'` pour tester la recharge sans FedaPay.

```bash
php database/install.php           # crée les tables
php -S localhost:8000 router.php   # lance le site (router.php bloque les dossiers internes)
php tests/tests.php                # (optionnel) vérifie les règles et la signature des webhooks
```

Ouvre http://localhost:8000.

Lance toujours le serveur intégré **avec `router.php`** : sans lui, `php -S` ignore les `.htaccess` et laisse lire
`database/`, `storage/journal.log`, `tests/`… depuis le navigateur. Ce serveur sert uniquement au développement, jamais en ligne.

## Administration (`/admin`)

Crée ton compte (tu es la seule administratrice) puis connecte-toi sur http://localhost:8000/admin/ :

```bash
php database/creer-admin.php       # relance-le pour changer le mot de passe oublié
```

Chaque action sur l'argent ou un compte joueur demande ton mot de passe et reste dans le **Journal**.

| Page | Rôle |
|---|---|
| Tableau de bord | **Caisse**, **Mes gains**, **Soldes de tous les joueurs**, gains à retirer, argent attendu sur FedaPay, activité |
| Ma caisse | **Déposer** dans la caisse par Mobile Money (paiement FedaPay, aussi depuis le tableau de bord), **retirer mes fonds** vers mon Mobile Money, détail de mes gains, historique |
| Joueurs / fiche joueur | Recherche, solde, parties ; créditer, débiter, bonus, cashback ; **bloquer** un tricheur ; lui écrire |
| Recharges, Retraits | Suivi des paiements et des envois, vérification chez FedaPay |
| Parties | Toutes les parties, par joueur |
| Support | Messages des joueurs (« Contacter le support »), non-lus, réponses |
| Notifications | Message à **tous les joueurs** (cloche avec compteur dans le jeu) |
| Cashback | X % des pertes d'une période, versé à tous les perdants (pris dans la caisse) |
| Journal, Mon compte | Historique de tes actions ; mot de passe et dernières connexions |

**La caisse (fonds de roulement).** C'est l'argent que tu mets pour faire tourner la plateforme : les gains des joueurs
y sont pris, leurs mises perdues (et la moitié des mises en cas d'égalité) y arrivent, le cashback et les bonus y sont pris.
`Caisse = apports − tes retraits + mes gains`. Une mise n'est acceptée que si la caisse peut payer le gain :
**alimente la caisse avant d'ouvrir le jeu** (caisse vide = aucune partie possible).
Un dépôt par Mobile Money n'est ajouté à la caisse qu'une fois le paiement confirmé par FedaPay (retour de paiement
ou webhook, jamais deux fois). Détail : `docs/ALGORITHME.md`.

Mise à jour d'une base existante : `php database/install.php` ajoute les nouvelles tables et colonnes sans rien effacer.

## Sonnerie instantanée (temps réel avec Pusher)

Sans réglage, les pages vérifient les nouveaux messages toutes les 10 s. Pour que la sonnerie retentisse **à l'instant**
où tu envoies une notification (ou où un joueur écrit au support) :

1. Crée un compte gratuit sur https://pusher.com → **Channels** → *Create app* (offre gratuite « Sandbox » :
   100 connexions simultanées, 200 000 messages par jour). Choisis le cluster le plus proche (ex. `eu`).
2. Dans *App Keys*, copie `app_id`, `key`, `secret` et `cluster` dans la section `'temps_reel'` de `config/config.php`
   (`key` va dans `'cle'`). Garde le `secret` privé.

C'est tout : les joueurs et l'admin reçoivent un signal par WebSocket (canaux privés signés par ton serveur, sans aucun
contenu de message), puis la page relit les compteurs et sonne. Si Pusher est indisponible, la vérification régulière prend le relais.
La bibliothèque `assets/js/vendor/pusher.min.js` (pusher-js 8.6.0, licence MIT) est incluse dans le dépôt.

## Brancher FedaPay (mode test)

1. Crée un compte sur [fedapay.com](https://fedapay.com) et passe le tableau de bord en **mode Sandbox**.
2. Copie ta **clé secrète** (`sk_sandbox_…`) : *Paramètres > Clés API*.
3. Dans `config/config.php` :
   ```php
   'fedapay' => [
       'mode'           => 'sandbox',
       'secret_key'     => 'sk_sandbox_...',
       'webhook_secret' => 'wh_sandbox_...',
   ],
   ```
4. Mets la vraie adresse du site dans `'app_url'` : FedaPay renvoie le joueur sur `app_url/recharge-retour.php`.
5. Dans *Webhooks*, ajoute l'adresse `https://TON-SITE/webhook-fedapay.php`, puis copie son secret (`wh_sandbox_…`).
   Le webhook doit être joignable depuis Internet (pas `localhost`).
6. Fais une recharge et un retrait de test avec les numéros de test indiqués dans la documentation FedaPay.

Le solde n'est **jamais** crédité sur la seule foi de l'adresse de retour : le serveur relit le paiement
chez FedaPay (`GET /transactions/{id}`) et ne crédite qu'une fois, même si le retour et le webhook arrivent tous les deux.

**Passer en réel** : `'mode' => 'live'`, clés `sk_live_…` et `wh_live_…`, `'env' => 'prod'`.
⚠️ Au Bénin, les jeux d'argent sont encadrés (LONAB). Obtiens l'autorisation nécessaire avant d'encaisser de l'argent réel ;
FedaPay peut aussi la demander pour activer ton compte marchand.

## Mettre en ligne (hébergement mutualisé)

1. Envoie tous les fichiers dans `public_html` (ou un sous-dossier).
2. Crée la base MySQL et importe `database/schema.mysql.sql` dans phpMyAdmin.
   **Mise à jour d'une installation existante** : réimporte le fichier (ou relance `php database/install.php`) pour créer les nouvelles tables (`retraits`, `limites`) ; les tables existantes ne sont pas touchées.
3. Crée `config/config.php` sur le serveur avec `'env' => 'prod'`, la base, `app_url` en **https**, et les clés FedaPay.
4. Active le HTTPS (Let's Encrypt, souvent gratuit chez l'hébergeur).
5. Vérifie que `https://TON-SITE/config/config.php` renvoie bien « Forbidden » (les `.htaccess` bloquent `app/`, `config/`, `database/`, `docs/`, `storage/`, `tests/`).

Avec **Nginx**, ajoute :
```nginx
location ~ ^/(app|config|database|docs|storage|tests)/ { deny all; }
location = /router.php { deny all; }
location ~ /\. { deny all; }
```

## Sécurité

Résumé des protections et **liste de contrôle pour l'hébergement** : [docs/SECURITE.md](docs/SECURITE.md).

- Limites d'essais en base (connexion, inscription, recharges, mot de passe de retrait), messages qui ne révèlent pas qui est inscrit
- Mots de passe de 8 caractères minimum, hachés en Argon2id/bcrypt ; session stricte avec expiration
- CSRF, CSP stricte, HSTS, HTTPS forcé en production, en-têtes anti-cadre
- Mise maximum, une partie par seconde au plus, tirage et solde côté serveur
- Paiements relus chez FedaPay, crédit et remboursement uniques, webhook signé
- Retrait : mot de passe, numéro du compte uniquement, plafonds, recharges à miser avant de retirer

## Personnaliser

- **Voix** : remplace `assets/sons/pierre.mp3`, `papier.mp3`, `ciseaux.mp3` (un mot par fichier, ~0,6 s).
- **Sonnerie des notifications** : remplace `assets/sons/notification.mp3`. Elle retentit chez le joueur quand tu lui écris
  (notification ou réponse du support) et chez toi dans l'admin quand un joueur écrit au support. Le bouton son du jeu la coupe aussi.
- **Mains** : `assets/img/mains/` (`pierre.webp`, `papier.webp`, `ciseaux.webp` et les versions `robot-…`), pointant vers la droite.
- **Montants** : section `'jeu'` de `config/config.php`.
- **Couleurs** : variables en haut de `assets/css/app.css`.

## Structure

```
api/jouer.php            API de la partie
app/                     Code serveur (non accessible depuis le navigateur)
  bootstrap.php          Config, session, chargement
  db.php                 Connexion MySQL/SQLite, transactions
  auth.php               Inscription, connexion
  jeu.php                Règles et tirage
  recharges.php          Crédit des recharges (une seule fois)
  retraits.php           Retraits : débit, envoi, remboursement si échec
  caisse.php             Caisse (fonds de roulement), mes gains, retraits de l'admin
  messages.php           Notifications et support
  temps_reel.php         Sonnerie instantanée (Pusher), facultatif
  admin.php, vues_admin.php, admin_init.php   Administration
  securite.php           HTTPS, en-têtes, limites d'essais
  fedapay.php            Client API FedaPay + vérification des webhooks
  vues.php, fonctions.php
admin/                   Pages d'administration
assets/                  CSS, JS, images des mains, sons
config/config.example.php
database/                Schémas SQL + install.php
docs/ALGORITHME.md       Structure du jeu et algorithme du tirage
docs/SECURITE.md         Protections et liste de contrôle de l'hébergement
tests/tests.php
```
