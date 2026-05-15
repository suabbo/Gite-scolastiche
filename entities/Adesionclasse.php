<?php

// Classe che rappresenta un'adesione di una classe a una proposta
class AdesionClasse extends BaseEntity {

    // ID dell'adesione (chiave primaria)
    public ?int $id_adesione         = null;

    // ID dell'utente che ha fatto la richiesta
    public int  $id_utente           = 0;

    // ID della proposta di viaggio
    public int  $id_proposta         = 0;

    // Numero reale di studenti partecipanti
    public int  $numero_studenti_reali = 0;

    // Data dell'adesione
    public ?string $data_adesione    = null;

    // Costruttore: inizializza i valori dell'oggetto
    public function __construct(
        ?int   $id_adesione           = null,
        int    $id_utente             = 0,
        int    $id_proposta           = 0,
        int    $numero_studenti_reali = 0
    ) {
        parent::__construct(); // Richiama il costruttore della classe base (connessione DB, ecc.)

        // Assegnazione dei valori alle proprietà
        $this->id_adesione           = $id_adesione;
        $this->id_utente             = $id_utente;
        $this->id_proposta           = $id_proposta;
        $this->numero_studenti_reali = $numero_studenti_reali;
    }

    // Salva l'oggetto nel database (INSERT se nuovo, UPDATE se esistente)
    public function save(): bool {

        // Se l'ID è null → nuovo record → INSERT
        if ($this->id_adesione === null) {
            $sql = "INSERT INTO adesione_classe (id_utente, id_proposta, numero_studenti_reali, data_adesione)
                    VALUES (:id_utente, :id_proposta, :numero_studenti_reali, NOW())";

            // Esegue la query con i parametri
            $this->executeQuery($sql, $this->toParams());

            // Recupera l'ID generato automaticamente
            $this->id_adesione = (int) $this->db->lastInsertId();

        } else {
            // Se l'ID esiste → UPDATE del record
            $sql = "UPDATE adesione_classe SET
                        id_utente = :id_utente, id_proposta = :id_proposta,
                        numero_studenti_reali = :numero_studenti_reali
                    WHERE id_adesione = :id_adesione";

            // Esegue la query unendo i parametri con l'ID
            $this->executeQuery($sql, array_merge($this->toParams(), [':id_adesione' => $this->id_adesione]));
        }

        // Restituisce sempre true (non gestisce errori esplicitamente)
        return true;
    }

    // Recupera una singola adesione tramite ID con dati aggiuntivi (utente e proposta)
    public function findById(int $id): ?array {
        $result = $this->executeQuery(
            "SELECT ac.*, u.nome, u.cognome, vp.titolo, vp.destinazione
             FROM adesione_classe ac
             JOIN utente u ON ac.id_utente = u.id_utente
             JOIN viaggio_proposta vp ON ac.id_proposta = vp.id_proposta
             WHERE ac.id_adesione = :id",
            [':id' => $id]
        )->fetch();

        // Se non trova risultati restituisce null
        return $result ?: null;
    }

    // Recupera tutte le adesioni con dati utente e proposta
    public function findAll(): array {
        return $this->executeQuery(
            "SELECT ac.*, u.nome, u.cognome, vp.titolo, vp.destinazione
             FROM adesione_classe ac
             JOIN utente u ON ac.id_utente = u.id_utente
             JOIN viaggio_proposta vp ON ac.id_proposta = vp.id_proposta
             ORDER BY ac.data_adesione DESC"
        )->fetchAll();
    }

    // Recupera tutte le adesioni per una specifica proposta
    public function findByProposta(int $id_proposta): array {
        return $this->executeQuery(
            "SELECT ac.*, u.nome, u.cognome, u.email
             FROM adesione_classe ac
             JOIN utente u ON ac.id_utente = u.id_utente
             WHERE ac.id_proposta = :id ORDER BY ac.data_adesione",
            [':id' => $id_proposta]
        )->fetchAll();
    }

    // Calcola il totale degli studenti per una proposta
    public function getTotaleStudenti(int $id_proposta): int {
        $result = $this->executeQuery(
            "SELECT SUM(numero_studenti_reali) as totale
             FROM adesione_classe WHERE id_proposta = :id",
            [':id' => $id_proposta]
        )->fetch();

        // Se il risultato è null restituisce 0
        return (int) ($result['totale'] ?? 0);
    }

    // Elimina un'adesione dal database tramite ID
    public function delete(int $id): bool {
        $this->executeQuery("DELETE FROM adesione_classe WHERE id_adesione = :id", [':id' => $id]);
        return true;
    }

    // Metodo privato per preparare i parametri da passare alle query
    private function toParams(): array {
        return [
            ':id_utente'             => $this->id_utente,
            ':id_proposta'           => $this->id_proposta,
            ':numero_studenti_reali' => $this->numero_studenti_reali,
        ];
    }
}