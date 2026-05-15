<?php

// Classe che rappresenta un utente del sistema
class Utente extends BaseEntity {

    // ID dell'utente (chiave primaria)
    public ?int    $id_utente      = null;

    // Nome dell'utente
    public string  $nome           = '';

    // Cognome dell'utente
    public string  $cognome        = '';

    // Email dell'utente (usata anche per login)
    public string  $email          = '';

    // Password salvata in formato hash (sicurezza)
    public string  $password_hash  = '';

    // Stato dell'account (attivo/non attivo)
    public bool    $stato_attivo   = true;

    // Data di creazione dell'account
    public ?string $data_creazione = null;

    // Costruttore: inizializza i valori dell'oggetto
    public function __construct(
        ?int    $id_utente     = null,
        string  $nome          = '',
        string  $cognome       = '',
        string  $email         = '',
        string  $password_hash = '',
        bool    $stato_attivo  = true
    ) {
        parent::__construct(); // Inizializza la connessione al database

        // Assegna i valori alle proprietà
        $this->id_utente     = $id_utente;
        $this->nome          = $nome;
        $this->cognome       = $cognome;
        $this->email         = $email;
        $this->password_hash = $password_hash;
        $this->stato_attivo  = $stato_attivo;
    }

    // Imposta la password trasformandola in hash (bcrypt)
    public function setPassword(string $plainPassword): void {
        $this->password_hash = password_hash($plainPassword, PASSWORD_BCRYPT);
    }

    // Verifica se la password inserita corrisponde all'hash salvato
    public function verifyPassword(string $plainPassword): bool {
        return password_verify($plainPassword, $this->password_hash);
    }

    // Salva l'utente nel database (INSERT o UPDATE)
    public function save(): bool {

        // Se l'ID è null → nuovo utente → INSERT
        if ($this->id_utente === null) {
            $sql = "INSERT INTO utente (nome, cognome, email, password_hash, stato_attivo, data_creazione)
                    VALUES (:nome, :cognome, :email, :password_hash, :stato_attivo, NOW())";

            // Esegue la query
            $this->executeQuery($sql, $this->toParams());

            // Recupera l'ID generato automaticamente
            $this->id_utente = (int) $this->db->lastInsertId();

        } else {
            // Se esiste già → UPDATE del record
            $sql = "UPDATE utente SET nome = :nome, cognome = :cognome, email = :email,
                        password_hash = :password_hash, stato_attivo = :stato_attivo
                    WHERE id_utente = :id_utente";

            // Esegue la query con parametri + ID
            $this->executeQuery($sql, array_merge($this->toParams(), [':id_utente' => $this->id_utente]));
        }

        // Restituisce sempre true (nessuna gestione errori esplicita)
        return true;
    }

    // Recupera un utente tramite ID
    public function findById(int $id): ?array {
        $result = $this->executeQuery(
            "SELECT * FROM utente WHERE id_utente = :id",
            [':id' => $id]
        )->fetch();

        // Se non esiste restituisce null
        return $result ?: null;
    }

    // Recupera un utente tramite email (utile per login) con il ruolo associato
    public function findByEmail(string $email): ?array {
        $result = $this->executeQuery(
            "SELECT utente.*, ruolo.nome_ruolo FROM utente JOIN ruolo ON utente.id_ruolo = ruolo.id_ruolo WHERE utente.email = :email",
            [':email' => $email]
        )->fetch();

        // Se non esiste restituisce null
        return $result ?: null;
    }

    // Recupera tutti gli utenti (senza password) ordinati per cognome e nome
    public function findAll(): array {
        return $this->executeQuery(
            "SELECT id_utente, nome, cognome, email, stato_attivo, data_creazione
             FROM utente ORDER BY cognome, nome"
        )->fetchAll();
    }

    // Restituisce tutti i ruoli attivi dell'utente
    public function getRuoli(int $id_utente): array {
        return $this->executeQuery(
            "SELECT r.nome_ruolo, a.data_inizio, a.data_fine
             FROM assegnato a
             JOIN ruolo r ON a.id_ruolo = r.id_ruolo
             WHERE a.id_utente = :id AND (a.data_fine IS NULL OR a.data_fine >= CURDATE())
             ORDER BY a.data_inizio DESC",
            [':id' => $id_utente]
        )->fetchAll();
    }

    // Restituisce tutte le classi associate all'utente tramite la relazione POSSIEDE
    public function getClassi(int $id_utente): array {
        return $this->executeQuery(
            "SELECT c.*, p.tipo_ruolo, p.data_inizio, p.data_fine
             FROM possiede p
             JOIN classe c ON p.id_classe = c.id_classe
             WHERE p.id_utente = :id",
            [':id' => $id_utente]
        )->fetchAll();
    }

    // Elimina un utente tramite ID
    public function delete(int $id): bool {
        $this->executeQuery("DELETE FROM utente WHERE id_utente = :id", [':id' => $id]);
        return true;
    }

    // Metodo privato per preparare i parametri delle query
    private function toParams(): array {
        return [
            ':nome'          => $this->nome,
            ':cognome'       => $this->cognome,
            ':email'         => $this->email,
            ':password_hash' => $this->password_hash,
            ':stato_attivo'  => (int) $this->stato_attivo, // conversione boolean → int
        ];
    }
}