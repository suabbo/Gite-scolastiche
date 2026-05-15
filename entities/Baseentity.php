<?php

// Classe astratta base per tutte le entità del sistema (gestione comune DB)
abstract class BaseEntity {

    // Oggetto PDO per la connessione al database
    protected PDO $db;

    // Costruttore: inizializza la connessione al database tramite singleton
    public function __construct() {
        $this->db = Database::getInstance();
    }

    // Metodo astratto per salvare un'entità (da implementare nelle classi figlie)
    abstract public function save(): bool;

    // Metodo astratto per trovare un record tramite ID
    abstract public function findById(int $id): ?array;

    // Metodo astratto per recuperare tutti i record
    abstract public function findAll(): array;

    // Metodo astratto per eliminare un record tramite ID
    abstract public function delete(int $id): bool;

    // Metodo protetto per eseguire query SQL preparate (con parametri)
    protected function executeQuery(string $sql, array $params = []): PDOStatement {

        // Prepara la query SQL
        $stmt = $this->db->prepare($sql);

        // Esegue la query con i parametri passati
        $stmt->execute($params);

        // Restituisce lo statement PDO per eventuali fetch
        return $stmt;
    }
}