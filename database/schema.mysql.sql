-- Pierre Papier Ciseaux : tables MySQL / MariaDB
-- Import : phpMyAdmin > Importer, ou « php database/install.php »

CREATE TABLE IF NOT EXISTS users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nom           VARCHAR(40)  NOT NULL,
  telephone     VARCHAR(15)  NOT NULL,
  mot_de_passe  VARCHAR(255) NOT NULL,
  solde         BIGINT       NOT NULL DEFAULT 0,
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
