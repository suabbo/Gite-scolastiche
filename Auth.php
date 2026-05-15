<?php
require_once __DIR__ . '/autoload.php';
// ============================================================
//  auth.php — Gestione ruoli e permessi utente
//  Questo file viene incluso in TUTTE le pagine protette.
//  Definisce le costanti dei ruoli, le funzioni di controllo
//  accesso e le funzioni di utilità per badge e colori.
// ============================================================


// ── COSTANTI RUOLI ──────────────────────────────────────────
// Ogni ruolo ha un numero intero che corrisponde al valore
// della colonna id_ruolo nella tabella utente del database.
define('RUOLO_ADMIN',        1); // Amministratore: accesso completo
define('RUOLO_COORDINATORE', 2); // Coordinatore: gestisce le sue classi
define('RUOLO_DOCENTE',      3); // Docente: solo visualizzazione


// ── FUNZIONE: getRuolo() ────────────────────────────────────
// Restituisce l'id_ruolo dell'utente attualmente loggato.
// Legge il valore dalla sessione PHP ($_SESSION['utente']).
// Se non trova il ruolo (es. sessione vuota), restituisce
// RUOLO_DOCENTE come valore di default sicuro.
function getRuolo(): int {

    if (!isset($_SESSION['utente']['id_utente'])) {
        return RUOLO_DOCENTE;
    }

    // Legge il ruolo aggiornato dal database
    $utenteModel = new Utente();

    $utente = $utenteModel->findByEmail($_SESSION['utente']['email']);

    // Aggiorna la sessione
    $_SESSION['utente'] = $utente;

    return (int)$utente['id_ruolo'];
}


// ── FUNZIONI DI CONTROLLO RUOLO ────────────────────────────
// Queste funzioni restituiscono true o false e vengono usate
// nelle pagine PHP per mostrare o nascondere elementi:
// Esempio: if (isAdmin()) { mostra bottone elimina }

// Restituisce true solo se l'utente è Amministratore
function isAdmin(): bool {
    return getRuolo() === RUOLO_ADMIN;
}

// Restituisce true solo se l'utente è Coordinatore
function isCoordinatore(): bool {
    return getRuolo() === RUOLO_COORDINATORE;
}

// Restituisce true solo se l'utente è Docente
function isDocente(): bool {
    return getRuolo() === RUOLO_DOCENTE;
}

// Restituisce true se l'utente è Admin O Coordinatore.
// Usato per le sezioni visibili a entrambi (es. Adesioni).
function isAdminOrCoord(): bool {
    // I ruoli Admin e Coordinatore hanno id 1 e 2,
    // quindi basta controllare che sia <= 2
    return getRuolo() <= RUOLO_COORDINATORE;
}


// ── FUNZIONE: requireRuolo() ────────────────────────────────
// Blocca completamente l'accesso alla pagina se l'utente
// non ha uno dei ruoli passati come parametri.
// Uso: requireRuolo(RUOLO_ADMIN) — solo admin può accedere
// Uso: requireRuolo(RUOLO_ADMIN, RUOLO_COORDINATORE) — entrambi ok
// Se l'accesso è negato, mostra una pagina di errore 403
// e interrompe l'esecuzione con die().
function requireRuolo(int ...$ruoli): void {
    // Controlla se il ruolo corrente è nella lista dei ruoli ammessi
    if (!in_array(getRuolo(), $ruoli, true)) {
        // Imposta il codice HTTP 403 (Accesso negato)
        http_response_code(403);
        // Mostra messaggio di errore e blocca la pagina
        die('<div style="font-family:sans-serif;text-align:center;padding:60px;color:#e05c5c">
            <h2>⛔ Accesso negato</h2>
            <p>Non hai i permessi per accedere a questa sezione.</p>
            <a href="dashboard.php" style="color:#c9a84c">← Torna alla dashboard</a>
        </div>');
    }
}


// ── FUNZIONE: nomeRuolo() ───────────────────────────────────
// Converte l'id numerico del ruolo in un testo leggibile.
// Usata per mostrare "Amministratore", "Coordinatore" o
// "Docente" nell'interfaccia (es. nel menu dropdown in alto).
// match() è l'equivalente moderno di switch/case in PHP 8+.
function nomeRuolo(int $id): string {
    return match($id) {
        RUOLO_ADMIN        => 'Amministratore',
        RUOLO_COORDINATORE => 'Coordinatore',
        RUOLO_DOCENTE      => 'Docente',
        default            => 'Sconosciuto', // caso di sicurezza
    };
}


// ── FUNZIONE: coloreRuolo() ─────────────────────────────────
// Restituisce un colore esadecimale associato al ruolo.
// Usata per colorare badge, avatar e indicatori visivi:
// - Admin      → oro/giallo (#c9a84c)
// - Coordinatore → verde (#4caf82)
// - Docente    → blu (#6495ed)
function coloreRuolo(int $id): string {
    return match($id) {
        RUOLO_ADMIN        => '#c9a84c', // oro
        RUOLO_COORDINATORE => '#4caf82', // verde
        RUOLO_DOCENTE      => '#6495ed', // blu
        default            => '#8a9bb5', // grigio neutro
    };
}