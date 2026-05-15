<?php

// Classe che rappresenta un ruolo (es. admin, docente, studente)
class Ruolo extends BaseEntity {

    // ID del ruolo (chiave primaria)
    public ?int   $id_ruolo   = null;

    // Nome del ruolo
    public string $nome_ruolo = '';

    // Costruttore: inizializza i valori dell'oggetto
    public function __construct(?int $id_ruolo = null, string $nome_ruolo = '') {
        parent::__construct(); // Inizializza la connessione al database

        // Assegna i valori alle proprietà
        $this->id_ruolo   = $id_ruolo;
        $this->nome_ruolo = $nome_ruolo;
    }

    // Salva il ruolo nel database (INSERT o UPDATE)
    public function save(): bool {

        // Se l'ID è null → nuovo ruolo → INSERT
        if ($this->id_ruolo === null) {
            $stmt = $this->executeQuery(
                "INSERT INTO ruolo (nome_ruolo) VALUES (:nome_ruolo)",
                [':nome_ruolo' => $this->nome_ruolo]
            );

            // Recupera l'ID generato automaticamente
            $this->id_ruolo = (int) $this->db->lastInsertId();

        } else {
            // Se esiste già → UPDATE del record
            $this->executeQuery(
                "UPDATE ruolo SET nome_ruolo = :nome_ruolo WHERE id_ruolo = :id",
                [':nome_ruolo' => $this->nome_ruolo, ':id' => $this->id_ruolo]
            );
        }

        // Restituisce sempre true (nessuna gestione errori esplicita)
        return true;
    }

    // Recupera un ruolo tramite ID
    public function findById(int $id): ?array {
        $result = $this->executeQuery(
            "SELECT * FROM ruolo WHERE id_ruolo = :id",
            [':id' => $id]
        )->fetch();

        // Se non esiste restituisce null
        return $result ?: null;
    }

    // Recupera tutti i ruoli ordinati per nome
    public function findAll(): array {
        return $this->executeQuery("SELECT * FROM ruolo ORDER BY nome_ruolo")->fetchAll();
    }

    // Elimina un ruolo tramite ID
    public function delete(int $id): bool {
        $this->executeQuery("DELETE FROM ruolo WHERE id_ruolo = :id", [':id' => $id]);
        return true;
    }
}