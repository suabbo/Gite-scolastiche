<?php

// Classe che rappresenta un mezzo di trasporto (es. autobus, treno, aereo)
class MezzoTrasporto extends BaseEntity {

    // ID del mezzo (chiave primaria)
    public ?int   $id_mezzo   = null;

    // Nome del mezzo di trasporto
    public string $nome_mezzo = '';

    // Costruttore: inizializza i valori dell'oggetto
    public function __construct(?int $id_mezzo = null, string $nome_mezzo = '') {
        parent::__construct(); // Inizializza la connessione al database

        // Assegna i valori alle proprietà
        $this->id_mezzo   = $id_mezzo;
        $this->nome_mezzo = $nome_mezzo;
    }

    // Salva il mezzo nel database (INSERT o UPDATE)
    public function save(): bool {

        // Se l'ID è null → nuovo mezzo → INSERT
        if ($this->id_mezzo === null) {
            $this->executeQuery(
                "INSERT INTO mezzo_trasporto (nome_mezzo) VALUES (:nome_mezzo)",
                [':nome_mezzo' => $this->nome_mezzo]
            );

            // Recupera l'ID generato automaticamente
            $this->id_mezzo = (int) $this->db->lastInsertId();

        } else {
            // Se esiste già → UPDATE del record
            $this->executeQuery(
                "UPDATE mezzo_trasporto SET nome_mezzo = :nome_mezzo WHERE id_mezzo = :id",
                [':nome_mezzo' => $this->nome_mezzo, ':id' => $this->id_mezzo]
            );
        }

        // Restituisce sempre true (nessuna gestione errori)
        return true;
    }

    // Recupera un mezzo tramite ID
    public function findById(int $id): ?array {
        $result = $this->executeQuery(
            "SELECT * FROM mezzo_trasporto WHERE id_mezzo = :id",
            [':id' => $id]
        )->fetch();

        // Se non esiste restituisce null
        return $result ?: null;
    }

    // Recupera tutti i mezzi di trasporto ordinati per nome
    public function findAll(): array {
        return $this->executeQuery("SELECT * FROM mezzo_trasporto ORDER BY nome_mezzo")->fetchAll();
    }

    // Elimina un mezzo di trasporto tramite ID
    public function delete(int $id): bool {
        $this->executeQuery("DELETE FROM mezzo_trasporto WHERE id_mezzo = :id", [':id' => $id]);
        return true;
    }
}