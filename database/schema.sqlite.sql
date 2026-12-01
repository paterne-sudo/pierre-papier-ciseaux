-- Pierre Papier Ciseaux : tables SQLite (pour tester en local sans MySQL)

CREATE TABLE IF NOT EXISTS users (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  nom           TEXT    NOT NULL,
  telephone     TEXT    NOT NULL UNIQUE,
  mot_de_passe  TEXT    NOT NULL,
  solde         INTEGER NOT NULL DEFAULT 0,
  bloque_le     TEXT    NULL,
  motif_blocage TEXT    NULL,
  notif_lue     INTEGER NOT NULL DEFAULT 0,
  cree_le       TEXT    NOT NULL
);

CREATE TABLE IF NOT EXISTS parties (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id      INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
  choix        TEXT    NOT NULL,
  robot        TEXT    NOT NULL,
  mise         INTEGER NOT NULL,
  resultat     TEXT    NOT NULL,
  variation    INTEGER NOT NULL,
  solde_apres  INTEGER NOT NULL,
  jouee_le     TEXT    NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_parties_user ON parties (user_id, jouee_le);

CREATE TABLE IF NOT EXISTS recharges (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id      INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
  montant      INTEGER NOT NULL,
  telephone    TEXT    NOT NULL,
  statut       TEXT    NOT NULL DEFAULT 'pending',
  fedapay_id   TEXT    NULL UNIQUE,
  creditee_le  TEXT    NULL,
  creee_le     TEXT    NOT NULL,
  maj_le       TEXT    NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_recharges_user ON recharges (user_id);

CREATE TABLE IF NOT EXISTS retraits (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id       INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
  montant       INTEGER NOT NULL,
  telephone     TEXT    NOT NULL,
  statut        TEXT    NOT NULL DEFAULT 'pending',
  fedapay_id    TEXT    NULL UNIQUE,
  rembourse_le  TEXT    NULL,
  creee_le      TEXT    NOT NULL,
  maj_le        TEXT    NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_retraits_user ON retraits (user_id, creee_le);

CREATE TABLE IF NOT EXISTS limites (
  cle            TEXT    PRIMARY KEY,
  compteur       INTEGER NOT NULL DEFAULT 0,
  debut          INTEGER NOT NULL,
  bloque_jusqua  INTEGER NOT NULL DEFAULT 0
);

-- ===== Administration =====
CREATE TABLE IF NOT EXISTS admins (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  identifiant   TEXT    NOT NULL UNIQUE,
  nom           TEXT    NOT NULL,
  mot_de_passe  TEXT    NOT NULL,
  role          TEXT    NOT NULL DEFAULT 'agent',
  actif         INTEGER NOT NULL DEFAULT 1,
  cree_le       TEXT    NOT NULL,
  derniere_connexion TEXT NULL
);
CREATE TABLE IF NOT EXISTS cashbacks (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  admin_id      INTEGER NOT NULL,
  debut         TEXT    NOT NULL,
  fin           TEXT    NOT NULL,
  pourcentage   REAL    NOT NULL,
  nb_joueurs    INTEGER NOT NULL,
  total         INTEGER NOT NULL,
  cree_le       TEXT    NOT NULL
);
CREATE TABLE IF NOT EXISTS mouvements (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id       INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
  admin_id      INTEGER NOT NULL,
  type          TEXT    NOT NULL,
  montant       INTEGER NOT NULL,
  motif         TEXT    NOT NULL,
  cashback_id   INTEGER NULL,
  solde_apres   INTEGER NOT NULL,
  cree_le       TEXT    NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_mouvements_user ON mouvements (user_id, cree_le);
CREATE TABLE IF NOT EXISTS admin_actions (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  admin_id      INTEGER NULL,
  action        TEXT    NOT NULL,
  details       TEXT    NOT NULL,
  ip            TEXT    NOT NULL,
  cree_le       TEXT    NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_admin_actions_date ON admin_actions (cree_le);

CREATE TABLE IF NOT EXISTS fonds (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  admin_id      INTEGER NOT NULL,
  montant       INTEGER NOT NULL,
  motif         TEXT    NOT NULL,
  statut        TEXT    NOT NULL DEFAULT 'ok',
  telephone     TEXT    NULL,
  fedapay_id    TEXT    NULL,
  cree_le       TEXT    NOT NULL,
  maj_le        TEXT    NULL
);

CREATE TABLE IF NOT EXISTS notifications (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id       INTEGER NULL,
  admin_id      INTEGER NOT NULL,
  titre         TEXT    NOT NULL,
  message       TEXT    NOT NULL,
  cree_le       TEXT    NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_notifications_user ON notifications (user_id, id);
CREATE TABLE IF NOT EXISTS support_messages (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id       INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
  auteur        TEXT    NOT NULL,
  admin_id      INTEGER NULL,
  message       TEXT    NOT NULL,
  lu_le         TEXT    NULL,
  cree_le       TEXT    NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_support_user ON support_messages (user_id, id);
