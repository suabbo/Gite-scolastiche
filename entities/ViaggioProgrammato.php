<?php

// Classe che rappresenta un viaggio programmato (derivato da una proposta)
class ViaggioProgrammato extends BaseEntity {

    // ID del viaggio programmato (chiave primaria)
    public ?int    $id_viaggio       = null;

    // ID della proposta da cui deriva il viaggio (relazione DIVENTA)
    public ?int    $id_proposta      = null;

    // Codice pratica del viaggio (identificativo amministrativo)
    public string  $codice_pratica   = '';

    // Stato del viaggio (pianificato, confermato, concluso, annullato)
    public string  $stato_viaggio    = 'pianificato';

    // Nome dell'agenzia di viaggi
    public string  $agenzia_viaggi   = '';

    // Costo definitivo del viaggio
    public float   $costo_definitivo = 0.0;

    // Data reale di partenza
    public ?string $data_part_reale  = null;

    // Data reale di ritorno
    public ?string $data_rit_reale   = null;

    // Costruttore: inizializza i valori dell'oggetto
    public function __construct(
        ?int    $id_viaggio       = null,
        ?int    $id_proposta      = null,
        string  $codice_pratica   = '',
        string  $stato_viaggio    = 'pianificato',
        string  $agenzia_viaggi   = '',
        float   $costo_definitivo = 0.0,
        ?string $data_part_reale  = null,
        ?string $data_rit_reale   = null
    ) {
        parent::__construct(); // Inizializza la connessione al database

        // Assegna i valori alle proprietà
        $this->id_viaggio       = $id_viaggio;
        $this->id_proposta      = $id_proposta;
        $this->codice_pratica   = $codice_pratica;
        $this->stato_viaggio    = $stato_viaggio;
        $this->agenzia_viaggi   = $agenzia_viaggi;
        $this->costo_definitivo = $costo_definitivo;
        $this->data_part_reale  = $data_part_reale;
        $this->data_rit_reale   = $data_rit_reale;
    }

    // Salva il viaggio nel database (INSERT o UPDATE)
    public function save(): bool {

        // Se l'ID è null → nuovo viaggio → INSERT
        if ($this->id_viaggio === null) {
            $sql = "INSERT INTO viaggio_programmato
                        (id_proposta, codice_pratica, stato_viaggio, agenzia_viaggi,
                         costo_definitivo, data_part_reale, data_rit_reale)
                    VALUES
                        (:id_proposta, :codice_pratica, :stato_viaggio, :agenzia_viaggi,
                         :costo_definitivo, :data_part_reale, :data_rit_reale)";

            // Esegue la query
            $this->executeQuery($sql, $this->toParams());

            // Recupera l'ID generato automaticamente
            $this->id_viaggio = (int) $this->db->lastInsertId();

        } else {
            // Se esiste già → UPDATE del record
            $sql = "UPDATE viaggio_programmato SET
                        id_proposta = :id_proposta, codice_pratica = :codice_pratica,
                        stato_viaggio = :stato_viaggio, agenzia_viaggi = :agenzia_viaggi,
                        costo_definitivo = :costo_definitivo,
                        data_part_reale = :data_part_reale, data_rit_reale = :data_rit_reale
                    WHERE id_viaggio = :id_viaggio";

            // Esegue la query con parametri + ID
            $this->executeQuery($sql, array_merge($this->toParams(), [':id_viaggio' => $this->id_viaggio]));
        }

        // Restituisce sempre true
        return true;
    }

    // Recupera un viaggio tramite ID con dati della proposta collegata
    public function findById(int $id): ?array {
        $result = $this->executeQuery(
            "SELECT vp.*, vpr.titolo, vpr.destinazione, vpr.data_part_prevista, vpr.data_rit_prevista
             FROM viaggio_programmato vp
             LEFT JOIN viaggio_proposta vpr ON vp.id_proposta = vpr.id_proposta
             WHERE vp.id_viaggio = :id",
            [':id' => $id]
        )->fetch();

        // Se non esiste restituisce null
        return $result ?: null;
    }

    // Recupera tutti i viaggi programmati con dati base della proposta
    public function findAll(): array {
        return $this->executeQuery(
            "SELECT vp.*, vpr.titolo, vpr.destinazione
             FROM viaggio_programmato vp
             LEFT JOIN viaggio_proposta vpr ON vp.id_proposta = vpr.id_proposta
             ORDER BY vp.data_part_reale DESC"
        )->fetchAll();
    }

    // Recupera i viaggi filtrati per stato
    public function findByStato(string $stato): array {
        return $this->executeQuery(
            "SELECT vp.*, vpr.titolo, vpr.destinazione
             FROM viaggio_programmato vp
             LEFT JOIN viaggio_proposta vpr ON vp.id_proposta = vpr.id_proposta
             WHERE vp.stato_viaggio = :stato ORDER BY vp.data_part_reale",
            [':stato' => $stato]
        )->fetchAll();
    }

    // Restituisce le classi che partecipano al viaggio
    public function getClassiPartecipanti(int $id_viaggio): array {
        return $this->executeQuery(
            "SELECT c.*, pc.data_inizio
             FROM parte_cipa pc
             JOIN classe c ON pc.id_classe = c.id_classe
             WHERE pc.id_viaggio = :id",
            [':id' => $id_viaggio]
        )->fetchAll();
    }

    // Elimina un viaggio programmato tramite ID
    public function delete(int $id): bool {
        $this->executeQuery("DELETE FROM viaggio_programmato WHERE id_viaggio = :id", [':id' => $id]);
        return true;
    }

    // Metodo privato per preparare i parametri delle query
    private function toParams(): array {
        return [
            ':id_proposta'      => $this->id_proposta,
            ':codice_pratica'   => $this->codice_pratica,
            ':stato_viaggio'    => $this->stato_viaggio,
            ':agenzia_viaggi'   => $this->agenzia_viaggi,
            ':costo_definitivo' => $this->costo_definitivo,
            ':data_part_reale'  => $this->data_part_reale,
            ':data_rit_reale'   => $this->data_rit_reale,
        ];
    }
}