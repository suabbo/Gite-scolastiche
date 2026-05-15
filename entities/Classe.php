<?php

// Classe che rappresenta una classe scolastica
class Classe extends BaseEntity {

    // ID della classe (chiave primaria)
    public ?int    $id_classe         = null;

    // Anno di corso (es. 1, 2, 3...)
    public string  $anno_corso        = '';

    // Sezione della classe (es. A, B...)
    public string  $sezione           = '';

    // Anno scolastico (es. 2024/2025)
    public string  $anno_scolastico   = '';

    // Numero totale di alunni nella classe
    public int     $num_alunni   = 0;

    // ID del tipo di istituto (es. liceo, tecnico, ecc.)
    public int     $id_tipo_istituto  = 0;

    // Costruttore: inizializza i valori dell'oggetto
    public function __construct(
        ?int   $id_classe        = null,
        string $anno_corso       = '',
        string $sezione          = '',
        string $anno_scolastico  = '',
        int    $num_alunni  = 0,
        int    $id_tipo_istituto = 0
    ) {
        parent::__construct(); // Inizializza la connessione al database

        // Assegna i valori alle proprietà
        $this->id_classe        = $id_classe;
        $this->anno_corso       = $anno_corso;
        $this->sezione          = $sezione;
        $this->anno_scolastico  = $anno_scolastico;
        $this->num_alunni  = $num_alunni;
        $this->id_tipo_istituto = $this->id_tipo_istituto;
    }

    // Salva la classe nel database (INSERT o UPDATE)
    public function save(): bool {

        // Se l'ID è null → nuova classe → INSERT
        if ($this->id_classe === null) {
            $sql  = "INSERT INTO classe (anno_corso, sezione, anno_scolastico, num_alunni, id_tipo_istituto)
                     VALUES (:anno_corso, :sezione, :anno_scolastico, :num_alunni, :id_tipo_istituto)";

            // Esegue la query con i parametri
            $this->executeQuery($sql, $this->toParams());

            // Recupera l'ID generato automaticamente
            $this->id_classe = (int) $this->db->lastInsertId();

        } else {
            // Se esiste già → UPDATE del record
            $sql = "UPDATE classe SET anno_corso = :anno_corso, sezione = :sezione,
                        anno_scolastico = :anno_scolastico, num_alunni = :num_alunni,
                        id_tipo_istituto = :id_tipo_istituto
                    WHERE id_classe = :id_classe";

            // Esegue la query con parametri + ID
            $this->executeQuery($sql, array_merge($this->toParams(), [':id_classe' => $this->id_classe]));
        }

        // Restituisce true (non gestisce errori esplicitamente)
        return true;
    }

    // Recupera una classe tramite ID con informazioni sul tipo di istituto
    public function findById(int $id): ?array {
        $stmt = $this->executeQuery(
            "SELECT c.*, t.nome_tipo, t.sigla FROM classe c
             JOIN tipo_istituto t ON c.id_tipo_istituto = t.id_tipo_istituto
             WHERE c.id_classe = :id",
            [':id' => $id]
        );

        // Recupera il risultato
        $result = $stmt->fetch();

        // Se non esiste restituisce null
        return $result ?: null;
    }

    // Recupera tutte le classi con il tipo di istituto
    public function findAll(): array {
        return $this->executeQuery(
            "SELECT c.*, t.nome_tipo, t.sigla FROM classe c
             JOIN tipo_istituto t ON c.id_tipo_istituto = t.id_tipo_istituto
             ORDER BY c.anno_scolastico DESC, c.anno_corso, c.sezione"
        )->fetchAll();
    }

    // Recupera tutte le classi di un determinato anno scolastico
    public function findByAnnoScolastico(string $anno): array {
        return $this->executeQuery(
            "SELECT c.*, t.nome_tipo FROM classe c
             JOIN tipo_istituto t ON c.id_tipo_istituto = t.id_tipo_istituto
             WHERE c.anno_scolastico = :anno ORDER BY c.anno_corso, c.sezione",
            [':anno' => $anno]
        )->fetchAll();
    }

    // Elimina una classe tramite ID
    public function delete(int $id): bool {
        $this->executeQuery("DELETE FROM classe WHERE id_classe = :id", [':id' => $id]);
        return true;
    }

    // Metodo privato per preparare i parametri delle query
    private function toParams(): array {
        return [
            ':anno_corso'       => $this->anno_corso,
            ':sezione'          => $this->sezione,
            ':anno_scolastico'  => $this->anno_scolastico,
            ':num_alunni'  => $this->num_alunni,
            ':id_tipo_istituto' => $this->id_tipo_istituto,
        ];
    }
}