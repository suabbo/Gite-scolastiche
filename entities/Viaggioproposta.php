<?php

// Classe che rappresenta una proposta di viaggio
class ViaggioProposta extends BaseEntity {

    // ID della proposta (chiave primaria)
    public ?int    $id_proposta          = null;

    // Titolo della proposta
    public string  $titolo               = '';

    // Destinazione del viaggio
    public string  $destinazione         = '';

    // Eventuali note amministrative
    public ?string $nota_admin           = null;

    // Costo previsto del viaggio
    public float   $costo_previsto       = 0.0;

    // Programma dettagliato del viaggio
    public ?string $programma_dettagliato = null;

    // Stato della proposta (workflow)
    // bozza → in_approvazione → aperta → chiusa
    public string  $stato                = 'bozza';

    // Transizioni di stato consentite (workflow controllato)
    private const TRANSIZIONI = [
        'bozza'           => ['in_approvazione'],
        'in_approvazione' => ['aperta', 'bozza'],
        'aperta'          => ['chiusa'],
        'chiusa'          => [],
    ];

    // Data di creazione della proposta
    public ?string $data_creazione       = null;

    // Data prevista di partenza
    public ?string $data_part_prevista   = null;

    // Data prevista di ritorno
    public ?string $data_rit_prevista    = null;

    // Costruttore: inizializza i valori dell'oggetto
    public function __construct(
        ?int    $id_proposta           = null,
        string  $titolo                = '',
        string  $destinazione          = '',
        float   $costo_previsto        = 0.0,
        string  $stato                 = 'bozza',
        ?string $data_part_prevista    = null,
        ?string $data_rit_prevista     = null,
        ?string $nota_admin            = null,
        ?string $programma_dettagliato = null
    ) {
        parent::__construct(); // Inizializza la connessione al database

        // Assegna i valori alle proprietà
        $this->id_proposta           = $id_proposta;
        $this->titolo                = $titolo;
        $this->destinazione          = $destinazione;
        $this->costo_previsto        = $costo_previsto;
        $this->stato                 = $stato;
        $this->data_part_prevista    = $data_part_prevista;
        $this->data_rit_prevista     = $data_rit_prevista;
        $this->nota_admin            = $nota_admin;
        $this->programma_dettagliato = $programma_dettagliato;
    }

    // Salva la proposta nel database (INSERT o UPDATE)
    public function save(): bool {

        // Se l'ID è null → nuova proposta → INSERT
        if ($this->id_proposta === null) {
            $sql = "INSERT INTO viaggio_proposta
                        (titolo, destinazione, costo_previsto, stato, data_part_prevista,
                         data_rit_prevista, nota_admin, programma_dettagliato, data_creazione)
                    VALUES
                        (:titolo, :destinazione, :costo_previsto, :stato, :data_part_prevista,
                         :data_rit_prevista, :nota_admin, :programma_dettagliato, NOW())";

            // Esegue la query
            $this->executeQuery($sql, $this->toParams());

            // Recupera l'ID generato automaticamente
            $this->id_proposta = (int) $this->db->lastInsertId();

        } else {
            // Se esiste già → UPDATE del record
            $sql = "UPDATE viaggio_proposta SET
                        titolo = :titolo, destinazione = :destinazione,
                        costo_previsto = :costo_previsto, stato = :stato,
                        data_part_prevista = :data_part_prevista,
                        data_rit_prevista = :data_rit_prevista,
                        nota_admin = :nota_admin,
                        programma_dettagliato = :programma_dettagliato
                    WHERE id_proposta = :id_proposta";

            // Esegue la query con parametri + ID
            $this->executeQuery($sql, array_merge($this->toParams(), [':id_proposta' => $this->id_proposta]));
        }

        // Restituisce sempre true
        return true;
    }

    // Recupera una proposta tramite ID
    public function findById(int $id): ?array {
        $result = $this->executeQuery(
            "SELECT * FROM viaggio_proposta WHERE id_proposta = :id",
            [':id' => $id]
        )->fetch();

        // Se non esiste restituisce null
        return $result ?: null;
    }

    // Recupera tutte le proposte ordinate per data di creazione
    public function findAll(): array {
        return $this->executeQuery(
            "SELECT * FROM viaggio_proposta ORDER BY data_creazione DESC"
        )->fetchAll();
    }

    // Recupera le proposte filtrate per stato
    public function findByStato(string $stato): array {
        return $this->executeQuery(
            "SELECT * FROM viaggio_proposta WHERE stato = :stato ORDER BY data_creazione DESC",
            [':stato' => $stato]
        )->fetchAll();
    }

    // Restituisce i mezzi di trasporto associati alla proposta
    public function getMezzi(int $id_proposta): array {
        return $this->executeQuery(
            "SELECT m.* FROM usa u
             JOIN mezzo_trasporto m ON u.id_mezzo = m.id_mezzo
             WHERE u.id_proposta = :id",
            [':id' => $id_proposta]
        )->fetchAll();
    }

    // Restituisce le adesioni alla proposta con dati utente
    public function getAdesioni(int $id_proposta): array {
        return $this->executeQuery(
            "SELECT a.*, u.nome, u.cognome, u.email
             FROM adesiona a
             JOIN utente u ON a.id_utente = u.id_utente
             WHERE a.id_proposta = :id",
            [':id' => $id_proposta]
        )->fetchAll();
    }

    // Cambia lo stato della proposta rispettando il workflow
    public function cambiaStato(string $nuovoStato): bool {

        // Recupera gli stati consentiti dalla situazione attuale
        $consentiti = self::TRANSIZIONI[$this->stato] ?? [];

        // Controlla se la transizione è valida
        if (!in_array($nuovoStato, $consentiti, true)) {
            throw new \LogicException(
                "Transizione non consentita: da '{$this->stato}' a '{$nuovoStato}'. " .
                "Stati consentiti: " . implode(', ', $consentiti ?: ['nessuno'])
            );
        }

        // Aggiorna lo stato
        $this->stato = $nuovoStato;

        // Salva il cambiamento nel database
        return $this->save();
    }

    /** Restituisce gli stati successivi possibili dal corrente */
    public function statiSuccessivi(): array {
        return self::TRANSIZIONI[$this->stato] ?? [];
    }

    // Elimina una proposta tramite ID
    public function delete(int $id): bool {
        $this->executeQuery("DELETE FROM viaggio_proposta WHERE id_proposta = :id", [':id' => $id]);
        return true;
    }

    // Metodo privato per preparare i parametri delle query
    private function toParams(): array {
        return [
            ':titolo'                => $this->titolo,
            ':destinazione'          => $this->destinazione,
            ':costo_previsto'        => $this->costo_previsto,
            ':stato'                 => $this->stato,
            ':data_part_prevista'    => $this->data_part_prevista,
            ':data_rit_prevista'     => $this->data_rit_prevista,
            ':nota_admin'            => $this->nota_admin,
            ':programma_dettagliato' => $this->programma_dettagliato,
        ];
    }
}