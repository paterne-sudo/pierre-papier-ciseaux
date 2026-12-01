-- Pierre Papier Ciseaux : tables MySQL / MariaDB
-- Import : phpMyAdmin > Importer, ou « php database/install.php »

CREATE TABLE IF NOT EXISTS users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nom           VARCHAR(40)  NOT NULL,
  telephone     VARCHAR(15)  NOT NULL,
  mot_de_passe  VARCHAR(255) NOT NULL,
  solde         BIGINT       NOT NULL DEFAULT 0,
  bloque_le     DATETIME     NULL,
  motif_blocage VARCHAR(200) NULL,
  notif_lue     BIGINT       NOT NULL DEFAULT 0,  -- dernière notification lue
  cree_le       DATETIME     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_telephone (telephone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chaque partie est enregistrée (contrôle, litiges, statistiques). Les joueurs ne voient pas cet historique.
CREATE TABLE IF NOT EXISTS parties (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id      INT UNSIGNED    NOT NULL,
  choix        VARCHAR(10)     NOT NULL,
  robot        VARCHAR(10)     NOT NULL,
  mise         INT UNSIGNED    NOT NULL,
  resultat     VARCHAR(10)     NOT NULL,  -- gagne | egalite | perdu
  variation    INT             NOT NULL,  -- +mise, -moitié ou -mise
  solde_apres  BIGINT          NOT NULL,
  jouee_le     DATETIME        NOT NULL,
  PRIMARY KEY (id),
  KEY idx_parties_user (user_id, jouee_le),
  CONSTRAINT fk_parties_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recharges (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id      INT UNSIGNED NOT NULL,
  montant      INT UNSIGNED NOT NULL,
  telephone    VARCHAR(15)  NOT NULL,
  statut       VARCHAR(20)  NOT NULL DEFAULT 'pending', -- pending | approved | declined | canceled | expired | error
  fedapay_id   VARCHAR(40)  NULL,
  creditee_le  DATETIME     NULL,
  creee_le     DATETIME     NOT NULL,
  maj_le       DATETIME     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_recharges_fedapay (fedapay_id),
  KEY idx_recharges_user (user_id),
  CONSTRAINT fk_recharges_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Retraits des gains vers Mobile Money (FedaPay payouts). Le solde est débité à la demande
-- et remboursé automatiquement si le transfert échoue.
CREATE TABLE IF NOT EXISTS retraits (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NOT NULL,
  montant       INT UNSIGNED NOT NULL,
  telephone     VARCHAR(15)  NOT NULL,
  statut        VARCHAR(20)  NOT NULL DEFAULT 'pending', -- pending | started | processing | sent | failed
  fedapay_id    VARCHAR(40)  NULL,
  rembourse_le  DATETIME     NULL,
  creee_le      DATETIME     NOT NULL,
  maj_le        DATETIME     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_retraits_fedapay (fedapay_id),
  KEY idx_retraits_user (user_id, creee_le),
  CONSTRAINT fk_retraits_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Limites d'essais (connexion, inscription, recharges, retraits) par numéro, par IP ou par joueur.
CREATE TABLE IF NOT EXISTS limites (
  cle            VARCHAR(100) NOT NULL,
  compteur       INT          NOT NULL DEFAULT 0,
  debut          INT          NOT NULL,   -- horodatage Unix du début de la fenêtre
  bloque_jusqua  INT          NOT NULL DEFAULT 0,
  PRIMARY KEY (cle)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== Administration =====
CREATE TABLE IF NOT EXISTS admins (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  identifiant   VARCHAR(40)  NOT NULL,
  nom           VARCHAR(60)  NOT NULL,
  mot_de_passe  VARCHAR(255) NOT NULL,
  role          VARCHAR(10)  NOT NULL DEFAULT 'agent',  -- super | agent
  actif         TINYINT(1)   NOT NULL DEFAULT 1,
  cree_le       DATETIME     NOT NULL,
  derniere_connexion DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_admins_identifiant (identifiant)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Campagnes de cashback en masse (évite d'appliquer deux fois la même période)
CREATE TABLE IF NOT EXISTS cashbacks (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_id      INT UNSIGNED NOT NULL,
  debut         DATETIME     NOT NULL,
  fin           DATETIME     NOT NULL,
  pourcentage   DECIMAL(5,2) NOT NULL,
  nb_joueurs    INT          NOT NULL,
  total         BIGINT       NOT NULL,
  cree_le       DATETIME     NOT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Crédits et débits faits par un administrateur (cashback, bonus, correction)
CREATE TABLE IF NOT EXISTS mouvements (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NOT NULL,
  admin_id      INT UNSIGNED NOT NULL,
  type          VARCHAR(12)  NOT NULL,   -- cashback | bonus | correction
  montant       BIGINT       NOT NULL,   -- positif = crédit, négatif = débit
  motif         VARCHAR(200) NOT NULL,
  cashback_id   INT UNSIGNED NULL,
  solde_apres   BIGINT       NOT NULL,
  cree_le       DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY idx_mouvements_user (user_id, cree_le),
  CONSTRAINT fk_mouvements_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal de toutes les actions des administrateurs
CREATE TABLE IF NOT EXISTS admin_actions (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_id      INT UNSIGNED NULL,
  action        VARCHAR(40)  NOT NULL,
  details       VARCHAR(500) NOT NULL,
  ip            VARCHAR(45)  NOT NULL,
  cree_le       DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY idx_admin_actions_date (cree_le)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Caisse (fonds de roulement) : apports de l'administratrice (+) et ses retraits (−).
-- Caisse = apports − retraits + résultat du jeu − cashback/bonus/corrections (voir app/caisse.php).
-- statut : ok (enregistré à la main) | dépôt FedaPay : pending/approved/canceled… (compte seulement si approved)
--          | retrait FedaPay : pending/started/processing/sent/failed (compte sauf si failed)
CREATE TABLE IF NOT EXISTS fonds (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_id      INT UNSIGNED NOT NULL,
  montant       BIGINT       NOT NULL,   -- positif = apport, négatif = retrait
  motif         VARCHAR(200) NOT NULL,
  statut        VARCHAR(20)  NOT NULL DEFAULT 'ok',
  telephone     VARCHAR(20)  NULL,
  fedapay_id    VARCHAR(64)  NULL,
  cree_le       DATETIME     NOT NULL,
  maj_le        DATETIME     NULL,
  PRIMARY KEY (id),
  KEY idx_fonds_fedapay (fedapay_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Notifications envoyées par l'administrateur (user_id NULL = tous les joueurs)
CREATE TABLE IF NOT EXISTS notifications (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NULL,
  admin_id      INT UNSIGNED NOT NULL,
  titre         VARCHAR(80)  NOT NULL,
  message       TEXT         NOT NULL,
  cree_le       DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY idx_notifications_user (user_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Conversation de support entre chaque joueur et l'administrateur
CREATE TABLE IF NOT EXISTS support_messages (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NOT NULL,
  auteur        VARCHAR(6)   NOT NULL,   -- joueur | admin
  admin_id      INT UNSIGNED NULL,
  message       TEXT         NOT NULL,
  lu_le         DATETIME     NULL,       -- lu par le destinataire
  cree_le       DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY idx_support_user (user_id, id),
  CONSTRAINT fk_support_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
