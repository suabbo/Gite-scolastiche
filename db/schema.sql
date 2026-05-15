SET FOREIGN_KEY_CHECKS = 0;

-- Svuota tutto se esiste già
DROP TABLE IF EXISTS adesione_accompagnatori_suggeriti;
DROP TABLE IF EXISTS adesione_classe;
DROP TABLE IF EXISTS viaggio_docenti_confermati;
DROP TABLE IF EXISTS parte_cipa;
DROP TABLE IF EXISTS possiede;
DROP TABLE IF EXISTS assegnato;
DROP TABLE IF EXISTS target;
DROP TABLE IF EXISTS usa;
DROP TABLE IF EXISTS viaggio_programmato;
DROP TABLE IF EXISTS viaggio_proposta;
DROP TABLE IF EXISTS classe;
DROP TABLE IF EXISTS mezzo_trasporto;
DROP TABLE IF EXISTS utente;
DROP TABLE IF EXISTS ruolo;
DROP TABLE IF EXISTS tipo_istituto;

SET FOREIGN_KEY_CHECKS = 1;

-- ─────────────────────────────────────────
--  TABELLE BASE
-- ─────────────────────────────────────────

CREATE TABLE ruolo (
                       id_ruolo   INT AUTO_INCREMENT PRIMARY KEY,
                       nome_ruolo VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tipo_istituto (
                               id_tipo_istituto INT AUTO_INCREMENT PRIMARY KEY,
                               nome_tipo        VARCHAR(100) NOT NULL,
                               sigla            VARCHAR(10)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE utente (
                        id_utente     INT AUTO_INCREMENT PRIMARY KEY,
                        nome          VARCHAR(50)  NOT NULL,
                        cognome       VARCHAR(50)  NOT NULL,
                        email         VARCHAR(100) NOT NULL UNIQUE,
                        password_hash VARCHAR(255) NOT NULL,
                        id_ruolo      INT          NOT NULL DEFAULT 3,
                        stato_attivo  TINYINT(1)   NOT NULL DEFAULT 1,
                        data_creazione DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        FOREIGN KEY (id_ruolo) REFERENCES ruolo(id_ruolo) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mezzo_trasporto (
                                 id_mezzo   INT AUTO_INCREMENT PRIMARY KEY,
                                 nome_mezzo VARCHAR(50)  NOT NULL UNIQUE,
                                 capienza   INT          NULL,
                                 fornitore  VARCHAR(255) NULL,
                                 note       TEXT         NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE classe (
                        id_classe        INT AUTO_INCREMENT PRIMARY KEY,
                        anno_corso       VARCHAR(10) NOT NULL,
                        sezione          VARCHAR(5)  NOT NULL,
                        anno_scolastico  VARCHAR(9)  NOT NULL,
                        num_alunni       INT         NULL,
                        id_tipo_istituto INT         NULL,
                        FOREIGN KEY (id_tipo_istituto) REFERENCES tipo_istituto(id_tipo_istituto)
                            ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────
--  PROPOSTE E VIAGGI
-- ─────────────────────────────────────────

CREATE TABLE viaggio_proposta (
                                  id_proposta           INT AUTO_INCREMENT PRIMARY KEY,
                                  titolo                VARCHAR(150)  NOT NULL,
                                  destinazione          VARCHAR(100)  NOT NULL,
                                  costo_previsto        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                                  stato                 ENUM('bozza','in_approvazione','aperta','chiusa','rifiutata') NOT NULL DEFAULT 'bozza',
                                  data_creazione        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
                                  data_part_prevista    DATE          NULL,
                                  data_rit_prevista     DATE          NULL,
                                  nota_admin            TEXT          NULL,
                                  nota_rifiuto          TEXT          NULL,
                                  programma_dettagliato TEXT          NULL,
                                  id_utente             INT           NULL,
                                  FOREIGN KEY (id_utente) REFERENCES utente(id_utente) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE viaggio_programmato (
                                     id_viaggio       INT AUTO_INCREMENT PRIMARY KEY,
                                     id_proposta      INT           NULL,
                                     codice_pratica   VARCHAR(50)   NOT NULL UNIQUE,
                                     destinazione     VARCHAR(100)  NULL,
                                     stato_viaggio    ENUM('pianificato','confermato','concluso','annullato') NOT NULL DEFAULT 'pianificato',
                                     agenzia_viaggi   VARCHAR(100)  NULL,
                                     costo_definitivo DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                                     data_part_reale  DATE          NULL,
                                     data_rit_reale   DATE          NULL,
                                     FOREIGN KEY (id_proposta) REFERENCES viaggio_proposta(id_proposta)
                                         ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────
--  ADESIONI
-- ─────────────────────────────────────────

CREATE TABLE adesione_classe (
                                 id_adesione           INT AUTO_INCREMENT PRIMARY KEY,
                                 id_utente             INT NOT NULL,
                                 id_proposta           INT NOT NULL,
                                 id_classe             INT NULL,
                                 numero_studenti_reali INT NOT NULL DEFAULT 0,
                                 note                  TEXT NULL,
                                 data_adesione         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                                 UNIQUE KEY uq_proposta_classe (id_proposta, id_classe),
                                 FOREIGN KEY (id_utente)   REFERENCES utente(id_utente)   ON UPDATE CASCADE ON DELETE CASCADE,
                                 FOREIGN KEY (id_proposta) REFERENCES viaggio_proposta(id_proposta) ON UPDATE CASCADE ON DELETE CASCADE,
                                 FOREIGN KEY (id_classe)   REFERENCES classe(id_classe)   ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE adesione_accompagnatori_suggeriti (
                                                   id                INT AUTO_INCREMENT PRIMARY KEY,
                                                   id_adesione       INT NOT NULL,
                                                   id_utente         INT NOT NULL,
                                                   nota              TEXT NULL,
                                                   data_suggerimento DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                                                   FOREIGN KEY (id_adesione) REFERENCES adesione_classe(id_adesione) ON UPDATE CASCADE ON DELETE CASCADE,
                                                   FOREIGN KEY (id_utente)   REFERENCES utente(id_utente)            ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────
--  DOCENTI CONFERMATI
-- ─────────────────────────────────────────

CREATE TABLE viaggio_docenti_confermati (
                                            id         INT AUTO_INCREMENT PRIMARY KEY,
                                            id_viaggio INT NOT NULL,
                                            id_utente  INT NOT NULL,
                                            ruolo_gita ENUM('referente','accompagnatore','sostegno') NOT NULL DEFAULT 'accompagnatore',
                                            note       TEXT NULL,
                                            UNIQUE KEY uq_viaggio_docente (id_viaggio, id_utente),
                                            FOREIGN KEY (id_viaggio) REFERENCES viaggio_programmato(id_viaggio) ON UPDATE CASCADE ON DELETE CASCADE,
                                            FOREIGN KEY (id_utente)  REFERENCES utente(id_utente)               ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────
--  TABELLE DI RELAZIONE
-- ─────────────────────────────────────────

CREATE TABLE possiede (
                          id_utente  INT         NOT NULL,
                          id_classe  INT         NOT NULL,
                          tipo_ruolo VARCHAR(50) NULL,
                          data_inizio DATE       NOT NULL,
                          data_fine   DATE       NULL,
                          PRIMARY KEY (id_utente, id_classe),
                          FOREIGN KEY (id_utente) REFERENCES utente(id_utente) ON UPDATE CASCADE ON DELETE CASCADE,
                          FOREIGN KEY (id_classe) REFERENCES classe(id_classe) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE parte_cipa (
                            id_viaggio  INT  NOT NULL,
                            id_classe   INT  NOT NULL,
                            data_inizio DATE NOT NULL,
                            PRIMARY KEY (id_viaggio, id_classe),
                            FOREIGN KEY (id_viaggio) REFERENCES viaggio_programmato(id_viaggio) ON UPDATE CASCADE ON DELETE CASCADE,
                            FOREIGN KEY (id_classe)  REFERENCES classe(id_classe)               ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE usa (
                     id_proposta INT NOT NULL,
                     id_mezzo    INT NOT NULL,
                     PRIMARY KEY (id_proposta, id_mezzo),
                     FOREIGN KEY (id_proposta) REFERENCES viaggio_proposta(id_proposta)  ON UPDATE CASCADE ON DELETE CASCADE,
                     FOREIGN KEY (id_mezzo)    REFERENCES mezzo_trasporto(id_mezzo)      ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE target (
                        id_proposta INT NOT NULL,
                        id_classe   INT NOT NULL,
                        PRIMARY KEY (id_proposta, id_classe),
                        FOREIGN KEY (id_proposta) REFERENCES viaggio_proposta(id_proposta) ON UPDATE CASCADE ON DELETE CASCADE,
                        FOREIGN KEY (id_classe)   REFERENCES classe(id_classe)             ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────
--  DATI DI BASE
-- ─────────────────────────────────────────

INSERT INTO ruolo (id_ruolo, nome_ruolo) VALUES
                                             (1, 'Amministratore'),
                                             (2, 'Coordinatore'),
                                             (3, 'Docente');

INSERT INTO tipo_istituto (nome_tipo, sigla) VALUES
                                                 ('Liceo Scientifico',      'LS'),
                                                 ('Liceo Classico',         'LC'),
                                                 ('Istituto Tecnico',       'IT'),
                                                 ('Istituto Professionale', 'IP');

INSERT INTO mezzo_trasporto (nome_mezzo) VALUES
                                             ('Pullman'), ('Treno'), ('Aereo'), ('Nave'), ('Bus navetta');

-- Password: "password" per tutti
INSERT INTO utente (nome, cognome, email, password_hash, id_ruolo) VALUES
                                                                       ('Admin',    'Sistema',  'admin@istitutolevi.edu.it',       '$2y$10$2HDdEN7e/7NkgRQMg7pZRO3tyX4.myD6UPd61GnsmOXkciNXOBgq6', 1),
                                                                       ('Emanuele',    'Gnoni',  'emanuele.gnoni@istitutolevi.edu.it','$2y$10$2HDdEN7e/7NkgRQMg7pZRO3tyX4.myD6UPd61GnsmOXkciNXOBgq6', 2),
                                                                       ('Giovanna',    'Frulio',    'giovanna.frulio@istitutolevi.edu.it',  '$2y$10$2HDdEN7e/7NkgRQMg7pZRO3tyX4.myD6UPd61GnsmOXkciNXOBgq6', 3);

INSERT INTO classe (anno_corso, sezione, anno_scolastico, num_alunni, id_tipo_istituto) VALUES
                                                                                            ('3', 'A', '2024/2025', 22, 3),
                                                                                            ('4', 'B', '2024/2025', 20, 3),
                                                                                            ('5', 'C', '2024/2025', 18, 1);


INSERT INTO possiede (id_utente, id_classe, tipo_ruolo, data_inizio) VALUES
    (2, 1, 'Coordinatore', '2024-09-01');

-- Aggiunge nota_rifiuto se il database esiste già senza quella colonna
ALTER TABLE viaggio_proposta
    ADD COLUMN IF NOT EXISTS nota_rifiuto TEXT NULL AFTER nota_admin;

SELECT 'Database gite_scolastiche creato con successo!' AS risultato;