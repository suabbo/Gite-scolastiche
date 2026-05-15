<?php

// Classe che rappresenta un tipo di istituto (es. liceo, tecnico, professionale)
class TipoIstituto extends BaseEntity {

    // ID del tipo di istituto (chiave primaria)
    public ?int    $id_tipo_istituto = null;

    // Nome del tipo di istituto
    public string  $nome_tipo        = '';

    // Sigla del tipo di istituto (es. ITIS, LICEO, ecc.)
    public ?string $sigla            = null;

    // Costruttore: inizializza i valori dell'oggetto
    public function __construct(
        ?int    $id_tipo_istituto = null,
        string  $nome_tipo        = '',
        ?string $sigla            = null
    ) {
        parent::__construct(); // Inizializza la connessione al database

        // Assegna i valori alle proprietà
        $this->id_tipo_istituto = $id_tipo_istituto;
        $this->nome_tipo        = $nome_tipo;
        $this->sigla            = $sigla;
    }

    // Salva il tipo di istituto nel database (INSERT o UPDATE)
    public function save(): bool {

        // Se l'ID è null → nuovo record → INSERT
        if ($this->id_tipo_istituto === null) {
            $sql = "INSERT INTO tipo_istituto (nome_tipo, sigla) VALUES (:nome_tipo, :sigla)";

            // Esegue la query con i parametri
            $stmt = $this->executeQuery($sql, [
                ':nome_tipo' => $this->nome_tipo,
                ':sigla'     => $this->sigla,
            ]);

            // Recupera l'ID generato automaticamente
            $this->id_tipo_istituto = (int) $this->db->lastInsertId();

        } else {
            // Se esiste già → UPDATE del record
            $sql = "UPDATE tipo_istituto SET nome_tipo = :nome_tipo, sigla = :sigla
                    WHERE id_tipo_istituto = :id";

            // Esegue la query con i parametri
            $stmt = $this->executeQuery($sql, [
                ':nome_tipo' => $this->nome_tipo,
                ':sigla'     => $this->sigla,
                ':id'        => $this->id_tipo_istituto,
            ]);
        }

        // Restituisce sempre true (nessuna gestione errori esplicita)
        return true;
    }

    // Recupera un tipo di istituto tramite ID
    public function findById(int $id): ?array {
        $stmt = $this->executeQuery(
            "SELECT * FROM tipo_istituto WHERE id_tipo_istituto = :id",
            [':id' => $id]
        );

        // Recupera il risultato
        $result = $stmt->fetch();

        // Se non esiste restituisce null
        return $result ?: null;
    }

    // Recupera tutti i tipi di istituto ordinati per nome
    public function findAll(): array {
        return $this->executeQuery("SELECT * FROM tipo_istituto ORDER BY nome_tipo")->fetchAll();
    }

    // Elimina un tipo di istituto tramite ID
    public function delete(int $id): bool {
        $this->executeQuery("DELETE FROM tipo_istituto WHERE id_tipo_istituto = :id", [':id' => $id]);
        return true;
    }
}