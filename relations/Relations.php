<?php

// ─────────────────────────────────────────────
// POSSIEDE  –  Utente ↔ Classe  (N:N)
// Un utente (docente/accompagnatore) appartiene a una o più classi
// ─────────────────────────────────────────────
class Possiede extends BaseEntity {

    public function add(int $id_utente, int $id_classe, string $tipo_ruolo, string $data_inizio, ?string $data_fine = null): bool {
        $this->executeQuery(
            "INSERT INTO possiede (id_utente, id_classe, tipo_ruolo, data_inizio, data_fine)
             VALUES (:id_utente, :id_classe, :tipo_ruolo, :data_inizio, :data_fine)
             ON DUPLICATE KEY UPDATE tipo_ruolo = :tipo_ruolo, data_fine = :data_fine",
            [':id_utente' => $id_utente, ':id_classe' => $id_classe,
                ':tipo_ruolo' => $tipo_ruolo, ':data_inizio' => $data_inizio, ':data_fine' => $data_fine]
        );
        return true;
    }

    public function remove(int $id_utente, int $id_classe): bool {
        $this->executeQuery(
            "DELETE FROM possiede WHERE id_utente = :id_utente AND id_classe = :id_classe",
            [':id_utente' => $id_utente, ':id_classe' => $id_classe]
        );
        return true;
    }

    public function findByUtente(int $id_utente): array {
        return $this->executeQuery(
            "SELECT p.*, c.anno_corso, c.sezione, c.anno_scolastico
             FROM possiede p JOIN classe c ON p.id_classe = c.id_classe
             WHERE p.id_utente = :id",
            [':id' => $id_utente]
        )->fetchAll();
    }

    public function save(): bool { return true; }
    public function findById(int $id): ?array { return null; }
    public function findAll(): array {
        return $this->executeQuery("SELECT * FROM possiede")->fetchAll();
    }
    public function delete(int $id): bool { return true; }
}


// ─────────────────────────────────────────────
// ASSEGNATO  –  Utente ↔ Ruolo  (N:N con date)
// ─────────────────────────────────────────────
class Assegnato extends BaseEntity {

    public function assign(int $id_utente, int $id_ruolo, string $data_inizio, ?string $data_fine = null): bool {
        $this->executeQuery(
            "INSERT INTO assegnato (id_utente, id_ruolo, data_inizio, data_fine)
             VALUES (:id_utente, :id_ruolo, :data_inizio, :data_fine)
             ON DUPLICATE KEY UPDATE data_fine = :data_fine",
            [':id_utente' => $id_utente, ':id_ruolo' => $id_ruolo,
                ':data_inizio' => $data_inizio, ':data_fine' => $data_fine]
        );
        return true;
    }

    public function revoke(int $id_utente, int $id_ruolo): bool {
        $this->executeQuery(
            "UPDATE assegnato SET data_fine = CURDATE()
             WHERE id_utente = :id_utente AND id_ruolo = :id_ruolo",
            [':id_utente' => $id_utente, ':id_ruolo' => $id_ruolo]
        );
        return true;
    }

    public function getAttiviPerUtente(int $id_utente): array {
        return $this->executeQuery(
            "SELECT a.*, r.nome_ruolo FROM assegnato a
             JOIN ruolo r ON a.id_ruolo = r.id_ruolo
             WHERE a.id_utente = :id AND (a.data_fine IS NULL OR a.data_fine >= CURDATE())",
            [':id' => $id_utente]
        )->fetchAll();
    }

    public function save(): bool { return true; }
    public function findById(int $id): ?array { return null; }
    public function findAll(): array {
        return $this->executeQuery("SELECT * FROM assegnato")->fetchAll();
    }
    public function delete(int $id): bool { return true; }
}


// ─────────────────────────────────────────────
// PARTE_CIPA  –  ViaggioProgrammato ↔ Classe  (N:N)
// ─────────────────────────────────────────────
class ParteCipa extends BaseEntity {

    public function add(int $id_viaggio, int $id_classe, string $data_inizio): bool {
        $this->executeQuery(
            "INSERT IGNORE INTO parte_cipa (id_viaggio, id_classe, data_inizio)
             VALUES (:id_viaggio, :id_classe, :data_inizio)",
            [':id_viaggio' => $id_viaggio, ':id_classe' => $id_classe, ':data_inizio' => $data_inizio]
        );
        return true;
    }

    public function remove(int $id_viaggio, int $id_classe): bool {
        $this->executeQuery(
            "DELETE FROM parte_cipa WHERE id_viaggio = :id_viaggio AND id_classe = :id_classe",
            [':id_viaggio' => $id_viaggio, ':id_classe' => $id_classe]
        );
        return true;
    }

    public function getClassiByViaggio(int $id_viaggio): array {
        return $this->executeQuery(
            "SELECT pc.*, c.anno_corso, c.sezione, c.anno_scolastico, c.numero_studenti
             FROM parte_cipa pc JOIN classe c ON pc.id_classe = c.id_classe
             WHERE pc.id_viaggio = :id",
            [':id' => $id_viaggio]
        )->fetchAll();
    }

    public function getViaggByClasse(int $id_classe): array {
        return $this->executeQuery(
            "SELECT pc.*, vp.codice_pratica, vp.stato_viaggio, vpr.titolo, vpr.destinazione
             FROM parte_cipa pc
             JOIN viaggio_programmato vp ON pc.id_viaggio = vp.id_viaggio
             JOIN viaggio_proposta vpr ON vp.id_proposta = vpr.id_proposta
             WHERE pc.id_classe = :id",
            [':id' => $id_classe]
        )->fetchAll();
    }

    public function save(): bool { return true; }
    public function findById(int $id): ?array { return null; }
    public function findAll(): array {
        return $this->executeQuery("SELECT * FROM parte_cipa")->fetchAll();
    }
    public function delete(int $id): bool { return true; }
}


// ─────────────────────────────────────────────
// ADESIONA  –  Utente ↔ ViaggioProposta  (N:N)
// Un utente aderisce a una proposta di viaggio
// ─────────────────────────────────────────────
class Adesiona extends BaseEntity {

    public function add(int $id_utente, int $id_proposta): bool {
        $this->executeQuery(
            "INSERT IGNORE INTO adesiona (id_utente, id_proposta)
             VALUES (:id_utente, :id_proposta)",
            [':id_utente' => $id_utente, ':id_proposta' => $id_proposta]
        );
        return true;
    }

    public function remove(int $id_utente, int $id_proposta): bool {
        $this->executeQuery(
            "DELETE FROM adesiona WHERE id_utente = :id_utente AND id_proposta = :id_proposta",
            [':id_utente' => $id_utente, ':id_proposta' => $id_proposta]
        );
        return true;
    }

    public function getByProposta(int $id_proposta): array {
        return $this->executeQuery(
            "SELECT a.*, u.nome, u.cognome, u.email
             FROM adesiona a JOIN utente u ON a.id_utente = u.id_utente
             WHERE a.id_proposta = :id",
            [':id' => $id_proposta]
        )->fetchAll();
    }

    public function save(): bool { return true; }
    public function findById(int $id): ?array { return null; }
    public function findAll(): array {
        return $this->executeQuery("SELECT * FROM adesiona")->fetchAll();
    }
    public function delete(int $id): bool { return true; }
}


// ─────────────────────────────────────────────
// USA  –  ViaggioProposta ↔ MezzoTrasporto  (N:N)
// ─────────────────────────────────────────────
class Usa extends BaseEntity {

    public function add(int $id_proposta, int $id_mezzo): bool {
        $this->executeQuery(
            "INSERT IGNORE INTO usa (id_proposta, id_mezzo) VALUES (:id_proposta, :id_mezzo)",
            [':id_proposta' => $id_proposta, ':id_mezzo' => $id_mezzo]
        );
        return true;
    }

    public function remove(int $id_proposta, int $id_mezzo): bool {
        $this->executeQuery(
            "DELETE FROM usa WHERE id_proposta = :id_proposta AND id_mezzo = :id_mezzo",
            [':id_proposta' => $id_proposta, ':id_mezzo' => $id_mezzo]
        );
        return true;
    }

    public function getMezziByProposta(int $id_proposta): array {
        return $this->executeQuery(
            "SELECT m.* FROM usa u JOIN mezzo_trasporto m ON u.id_mezzo = m.id_mezzo
             WHERE u.id_proposta = :id",
            [':id' => $id_proposta]
        )->fetchAll();
    }

    public function save(): bool { return true; }
    public function findById(int $id): ?array { return null; }
    public function findAll(): array {
        return $this->executeQuery("SELECT * FROM usa")->fetchAll();
    }
    public function delete(int $id): bool { return true; }
}


// ─────────────────────────────────────────────
// TARGET  –  ViaggioProposta ↔ Classe  (N:N)
// Classi target a cui è rivolta la proposta
// ─────────────────────────────────────────────
class Target extends BaseEntity {

    public function add(int $id_proposta, int $id_classe): bool {
        $this->executeQuery(
            "INSERT IGNORE INTO target (id_proposta, id_classe) VALUES (:id_proposta, :id_classe)",
            [':id_proposta' => $id_proposta, ':id_classe' => $id_classe]
        );
        return true;
    }

    public function remove(int $id_proposta, int $id_classe): bool {
        $this->executeQuery(
            "DELETE FROM target WHERE id_proposta = :id_proposta AND id_classe = :id_classe",
            [':id_proposta' => $id_proposta, ':id_classe' => $id_classe]
        );
        return true;
    }

    public function getClassiTarget(int $id_proposta): array {
        return $this->executeQuery(
            "SELECT c.* FROM target t JOIN classe c ON t.id_classe = c.id_classe
             WHERE t.id_proposta = :id",
            [':id' => $id_proposta]
        )->fetchAll();
    }

    public function save(): bool { return true; }
    public function findById(int $id): ?array { return null; }
    public function findAll(): array {
        return $this->executeQuery("SELECT * FROM target")->fetchAll();
    }
    public function delete(int $id): bool { return true; }
}
