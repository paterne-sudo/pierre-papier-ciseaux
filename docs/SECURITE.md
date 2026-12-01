# Sécurité

## Ce que le code protège déjà

| Risque | Protection |
|---|---|
| Deviner un mot de passe | 5 échecs sur un numéro → bloqué 15 min ; 20 échecs depuis une IP → bloquée 15 min. Compté **en base** : effacer ses cookies ne sert à rien. |
| Savoir qui est inscrit | Message identique « Numéro ou mot de passe incorrect », même temps de réponse |
| Mots de passe faibles | 8 caractères minimum, refus des plus courants et de ceux contenant le numéro ; hachage Argon2id (ou bcrypt) |
| Vol de session | Cookie `HttpOnly`, `SameSite=Lax`, `Secure` + préfixe `__Host-` en HTTPS ; identifiant renouvelé à la connexion et toutes les 15 min ; déconnexion après 30 min d'inactivité ou 12 h |
| Formulaires piégés (CSRF) | Jeton sur chaque formulaire et sur l'API ; l'API refuse aussi les requêtes venant d'un autre site |
| Injection SQL | Requêtes préparées partout |
| Injection de code dans les pages (XSS) | Tout texte affiché est échappé ; CSP stricte : aucun script externe ni en ligne |
| Site affiché dans un cadre (clickjacking) | `X-Frame-Options: DENY`, `frame-ancestors 'none'` |
| Trafic non chiffré | Redirection HTTPS obligatoire en production + HSTS |
| Triche sur le jeu | Tirage et solde gérés uniquement par le serveur ; une partie par seconde au plus, contrôlé en base |
| Gros parieur chanceux | Mise maximum (50 000 F par défaut) |
| Crédit frauduleux | Paiement relu chez FedaPay avant tout crédit ; crédit unique ; webhook signé |
| Recharger puis retirer sans jouer | Retrait possible seulement après avoir misé l'équivalent de ses recharges |
| Vider un compte volé | Mot de passe redemandé pour retirer (5 essais), numéro du compte uniquement, plafonds par retrait et par 24 h |
| Faux comptes en masse | 5 inscriptions par heure et par IP ; 10 demandes de recharge par heure et par joueur |
| Fuite de fichiers internes | `app/`, `config/`, `database/`, `docs/`, `storage/`, `tests/` bloqués (Apache, Nginx, `router.php`) |
| Message d'erreur technique | Aucun détail montré en production ; tout va dans `storage/journal.log` |

## À faire sur l'hébergement (le code ne peut pas le faire à ta place)

### Avant la mise en ligne
- [ ] `config/config.php` : `'env' => 'prod'`, `app_url` en **https://**, clés FedaPay `live` seulement après autorisation.
- [ ] Certificat HTTPS actif (Let's Encrypt).
- [ ] PHP 8.2 ou plus récent, à jour.
- [ ] Utilisateur MySQL **dédié** au site, avec seulement `SELECT, INSERT, UPDATE, DELETE` sur la base du jeu (pas `root`, pas `DROP`). Mot de passe long et unique.
- [ ] Ouvre `https://TON-SITE/config/config.php` et `https://TON-SITE/storage/journal.log` : tu dois voir « Forbidden ».
- [ ] Droits des fichiers : dossiers `755`, fichiers `644`, `config/config.php` en `600` si possible ; seul `storage/` doit être modifiable par PHP.
- [ ] Dans `php.ini` (ou les réglages de l'hébergeur) : `expose_php = Off`, `display_errors = Off`, `allow_url_include = Off`.

### Comptes et accès
- [ ] Double authentification (2FA) sur : FedaPay, l'hébergeur, GitHub, ta boîte mail.
- [ ] Mots de passe différents pour chaque service (gestionnaire de mots de passe).
- [ ] Ne jamais envoyer `config/config.php` sur GitHub ni par message. Si une clé FedaPay fuit : régénère-la tout de suite dans le tableau de bord.
- [ ] Sur un VPS : connexion SSH par clé uniquement, pare-feu (ports 22, 80, 443 seulement), mises à jour automatiques de sécurité, `fail2ban`.

### Surveillance
- [ ] Sauvegarde automatique de la base **chaque jour**, gardée ailleurs que sur le serveur ; teste une restauration une fois.
- [ ] Lis `storage/journal.log` régulièrement : échecs de connexion en série, retraits refusés, erreurs.
- [ ] Compare chaque semaine le solde de ton compte FedaPay avec la somme des soldes des joueurs.
- [ ] Si tu utilises Cloudflare : mets `'proxy_de_confiance' => true` pour que les limites par IP voient la vraie adresse des joueurs.

### Juridique
- [ ] Autorisation de la LONAB avant d'encaisser de l'argent réel.
- [ ] Conditions d'utilisation et politique de confidentialité (données personnelles : loi béninoise, APDP).
