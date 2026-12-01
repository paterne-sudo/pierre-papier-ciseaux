-- Pierre Papier Ciseaux : tables SQLite (pour tester en local sans MySQL)

CREATE TABLE IF NOT EXISTS users (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  nom           TEXT    NOT NULL,
  telephone     TEXT    NOT NULL UNIQUE,
  mot_de_passe  TEXT    NOT NULL,
  solde         INTEGER NOT NULL DEFAULT 0,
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
