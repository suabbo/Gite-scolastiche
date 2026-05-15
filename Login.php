<?php
// ============================================================
//  login.php — Pagina di accesso al sistema
//
//  Questa è la prima pagina che vede l'utente.
//  Gestisce:
//  1. Redirect automatico se l'utente è già loggato
//  2. Ricezione e validazione del form di login (POST)
//  3. Verifica della password con bcrypt (password_verify)
//  4. Salvataggio dei dati utente in sessione ($_SESSION)
//  5. Redirect alla dashboard dopo login riuscito
// ============================================================

// Avvia la sessione PHP — obbligatorio prima di usare $_SESSION
session_start();

// Se l'utente ha già una sessione attiva (è già loggato),
// lo manda direttamente alla dashboard senza mostrare il login
if (isset($_SESSION['utente'])) {
    header('Location: dashboard.php');
    exit; // Interrompe l'esecuzione del resto del file
}

// Variabile che conterrà il messaggio di errore da mostrare
$errore = '';

// ── GESTIONE FORM DI LOGIN ──────────────────────────────────
// Questo blocco viene eseguito solo quando l'utente clicca
// il bottone "Accedi" (metodo POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Legge i dati inviati dal form, rimuovendo spazi inutili
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Controlla che entrambi i campi siano stati compilati
    if (empty($email) || empty($password)) {
        $errore = 'Inserisci email e password.';
    } else {
        // Carica il sistema di autoloading delle classi
        require_once __DIR__ . '/autoload.php';

        // Crea un'istanza della classe Utente per cercare nel DB
        $utente = new Utente();

        // Cerca l'utente nel database tramite email
        // Restituisce un array con i dati utente, oppure false
        $dati = $utente->findByEmail($email);

        // Verifica la password usando password_verify():
        // Questo confronta la password inserita con l'hash bcrypt
        // salvato nel database in modo sicuro (non in chiaro!)
        if ($dati && password_verify($password, $dati['password_hash'])) {

            // Login riuscito! Salva i dati utente nella sessione.
            // Da questo momento $_SESSION['utente'] è disponibile
            // in tutte le pagine finché l'utente non fa logout.
            $_SESSION['utente'] = $dati;

            // Manda l'utente alla dashboard
            header('Location: dashboard.php');
            exit;
        } else {
            // Password errata o email non trovata
            $errore = 'Email o password non corretti.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accedi — Gestionale Gite</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <!-- Font Google: DM Serif Display per i titoli, DM Sans per il testo -->
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display:ital@0;1&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
    <style>
        /* Reset CSS: rimuove margini e padding predefiniti del browser */
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        /* Variabili CSS: colori riutilizzabili in tutto il file */
        :root {
            --blu:       #0a1628; /* sfondo principale scuro */
            --blu-mid:   #112240; /* sfondo sidebar/card */
            --blu-card:  #0d1f3c; /* sfondo card */
            --oro:       #c9a84c; /* colore principale oro */
            --oro-light: #e8c97a; /* oro più chiaro per hover */
            --bianco:    #f0ede6; /* testo principale */
            --grigio:    #8a9bb5; /* testo secondario */
            --errore:    #e05c5c; /* colore rosso per errori */
        }

        html, body {
            height: 100%;
            background-color: var(--blu);
            color: var(--bianco);
            font-family: 'DM Sans', sans-serif;
            font-weight: 300;
        }

        /* Sfondo animato con gradienti radiali e griglia sottile */
        body::before {
            content: '';
            position: fixed;
            inset: 0; /* equivale a top:0; right:0; bottom:0; left:0 */
            background:
                /* Alone dorato in alto a sinistra */
                    radial-gradient(ellipse 80% 60% at 15% 20%, rgba(201,168,76,0.08) 0%, transparent 60%),
                        /* Griglia orizzontale sottile */
                    repeating-linear-gradient(
                            0deg,
                            transparent, transparent 60px,
                            rgba(201,168,76,0.025) 60px, rgba(201,168,76,0.025) 61px
                    ),
                        /* Griglia verticale sottile */
                    repeating-linear-gradient(
                            90deg,
                            transparent, transparent 60px,
                            rgba(201,168,76,0.025) 60px, rgba(201,168,76,0.025) 61px
                    );
            pointer-events: none; /* Non blocca i click */
            z-index: 0;
        }

        /* Layout a due colonne: sinistra (presentazione) + destra (form) */
        .pagina {
            position: relative;
            z-index: 1;
            min-height: 100vh;
            display: grid;
            grid-template-columns: 1fr 1fr; /* due colonne uguali */
        }

        /* ── LATO SINISTRO ── */
        .lato-sx {
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 80px 70px;
            border-right: 1px solid rgba(201,168,76,0.15);
            /* Animazione: entra da sinistra */
            animation: fadeInLeft 0.9s ease both;
        }

        /* Contenitore logo in alto a sinistra */
        .logo {
            display: flex;
            align-items: center;
            gap: 14px;
            margin-bottom: 80px;
        }

        /* Immagine logo della scuola */
        .logo-icona {
            height: 64px;
            display: flex;
            align-items: center;
        }
        .logo-icona img {
            height: 64px;
            width: auto;
            object-fit: contain;
            filter: brightness(1.1); /* leggermente più luminoso */
        }

        /* Titolo principale hero */
        .hero-titolo {
            font-family: 'DM Serif Display', serif;
            font-size: clamp(2.4rem, 4vw, 3.6rem); /* dimensione fluida */
            line-height: 1.15;
            color: var(--bianco);
            margin-bottom: 24px;
        }

        /* em = corsivo dorato nel titolo */
        .hero-titolo em {
            font-style: italic;
            color: var(--oro);
        }

        /* Testo descrittivo sotto il titolo */
        .hero-testo {
            font-size: 1rem;
            color: var(--grigio);
            line-height: 1.75;
            max-width: 400px;
            margin-bottom: 60px;
        }

        /* Lista features con pallini dorati */
        .features { display: flex; flex-direction: column; gap: 20px; }
        .feature {
            display: flex;
            align-items: center;
            gap: 16px;
            opacity: 0;
            /* Animazione ritardata per effetto a cascata */
            animation: fadeInUp 0.6s ease both;
        }
        .feature:nth-child(1) { animation-delay: 0.4s; }
        .feature:nth-child(2) { animation-delay: 0.55s; }
        .feature:nth-child(3) { animation-delay: 0.7s; }

        /* Pallino dorato delle feature */
        .feature-dot {
            width: 8px; height: 8px;
            border-radius: 50%;
            background: var(--oro);
            flex-shrink: 0;
        }
        .feature-label { font-size: 0.9rem; color: var(--grigio); }

        /* ── LATO DESTRO (FORM) ── */
        .lato-dx {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 60px 70px;
            animation: fadeInRight 0.9s ease both;
        }

        /* Card del form di login */
        .card { width: 100%; max-width: 420px; }
        .card-header { margin-bottom: 48px; }
        .card-header h2 {
            font-family: 'DM Serif Display', serif;
            font-size: 2rem;
            color: var(--bianco);
            margin-bottom: 8px;
        }
        .card-header p { font-size: 0.9rem; color: var(--grigio); }

        /* Gruppo form: label + input */
        .form-gruppo { margin-bottom: 24px; position: relative; }
        .form-label {
            display: block;
            font-size: 0.75rem;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: var(--grigio);
            margin-bottom: 10px;
        }

        /* Stile input di testo */
        .form-input {
            width: 100%;
            background: rgba(255,255,255,0.04);
            border: 1px solid rgba(201,168,76,0.2);
            border-radius: 10px;
            padding: 14px 18px;
            font-size: 0.95rem;
            font-family: 'DM Sans', sans-serif;
            color: var(--bianco);
            outline: none;
            transition: border-color 0.25s, background 0.25s, box-shadow 0.25s;
        }
        .form-input::placeholder { color: rgba(138,155,181,0.5); }
        /* Effetto focus: bordo dorato e ombra */
        .form-input:focus {
            border-color: var(--oro);
            background: rgba(201,168,76,0.06);
            box-shadow: 0 0 0 3px rgba(201,168,76,0.1);
        }
        /* Input in stato errore: bordo rosso */
        .form-input.errore-input { border-color: var(--errore); }

        /* Bottone mostra/nascondi password */
        .campo-password { position: relative; }
        .toggle-pw {
            position: absolute;
            right: 14px; top: 50%;
            transform: translateY(-50%);
            background: none; border: none;
            cursor: pointer;
            color: var(--grigio);
            font-size: 1.1rem;
            transition: color 0.2s;
        }
        .toggle-pw:hover { color: var(--oro); }

        /* Box messaggio errore login */
        .messaggio-errore {
            background: rgba(224,92,92,0.1);
            border: 1px solid rgba(224,92,92,0.3);
            border-radius: 10px;
            padding: 12px 16px;
            font-size: 0.875rem;
            color: #f08080;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Bottone di login principale */
        .btn-login {
            width: 100%;
            padding: 15px;
            background: var(--oro);
            color: var(--blu);
            border: none;
            border-radius: 10px;
            font-family: 'DM Sans', sans-serif;
            font-size: 0.95rem;
            font-weight: 500;
            cursor: pointer;
            transition: background 0.25s, transform 0.15s, box-shadow 0.25s;
            margin-top: 8px;
        }
        .btn-login:hover {
            background: var(--oro-light);
            transform: translateY(-1px); /* si alza leggermente */
            box-shadow: 0 8px 24px rgba(201,168,76,0.25);
        }

        /* Divisore "oppure" tra bottone e footer */
        .divisore {
            display: flex; align-items: center; gap: 16px;
            margin: 32px 0;
            color: rgba(138,155,181,0.4);
            font-size: 0.8rem;
        }
        .divisore::before, .divisore::after {
            content: ''; flex: 1;
            height: 1px;
            background: rgba(201,168,76,0.15);
        }

        /* Footer del form con link */
        .form-footer {
            text-align: center;
            font-size: 0.85rem;
            color: var(--grigio);
        }
        .form-footer a { color: var(--oro); text-decoration: none; font-weight: 500; }
        .form-footer a:hover { text-decoration: underline; }

        /* Copyright fisso in basso al centro */
        .copyright {
            position: fixed;
            bottom: 24px; left: 50%;
            transform: translateX(-50%);
            font-size: 0.75rem;
            color: rgba(138,155,181,0.35);
            letter-spacing: 0.08em;
            white-space: nowrap;
        }

        /* ── ANIMAZIONI ── */
        @keyframes fadeInLeft {
            from { opacity: 0; transform: translateX(-30px); }
            to   { opacity: 1; transform: translateX(0); }
        }
        @keyframes fadeInRight {
            from { opacity: 0; transform: translateX(30px); }
            to   { opacity: 1; transform: translateX(0); }
        }
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(16px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        /* Responsive: su mobile nasconde il lato sinistro */
        @media (max-width: 768px) {
            .pagina { grid-template-columns: 1fr; }
            .lato-sx { display: none; }
            .lato-dx { padding: 40px 28px; }
        }
    </style>
</head>
<body>

<div class="pagina">

    <!-- ── LATO SINISTRO: presentazione del sistema ── -->
    <div class="lato-sx">
        <div class="logo">
            <div class="logo-icona">
                <!-- Logo dell'istituto preso dalla cartella assets -->
                <img src="assets/logo_levi.png" alt="Istituto Primo Levi Vignola">
            </div>
        </div>

        <!-- Titolo principale con testo corsivo dorato -->
        <h1 class="hero-titolo">
            Organizza le<br>
            <em>gite scolastiche</em><br>
            con facilità.
        </h1>

        <p class="hero-testo">
            Dalla proposta al viaggio confermato, gestisci ogni fase
            del processo in un'unica piattaforma sicura e intuitiva.
        </p>

        <!-- Lista delle funzionalità principali -->
        <div class="features">
            <div class="feature">
                <div class="feature-dot"></div>
                <span class="feature-label">Proponi e approva viaggi d'istruzione</span>
            </div>
            <div class="feature">
                <div class="feature-dot"></div>
                <span class="feature-label">Gestisci adesioni di classi e docenti</span>
            </div>
            <div class="feature">
                <div class="feature-dot"></div>
                <span class="feature-label">Storico completo per ogni anno scolastico</span>
            </div>
        </div>
    </div>

    <!-- ── LATO DESTRO: form di login ── -->
    <div class="lato-dx">
        <div class="card">

            <div class="card-header">
                <h2>Bentornato</h2>
                <p>Accedi al tuo account per continuare</p>
            </div>

            <!-- Mostra il messaggio di errore se presente -->
            <?php if ($errore): ?>
                <div class="messaggio-errore">
                    <span>⚠</span> <?= htmlspecialchars($errore) ?>
                </div>
            <?php endif; ?>

            <!-- Form di login: invia i dati con metodo POST a se stesso -->
            <form method="POST" action="">

                <!-- Campo email -->
                <div class="form-gruppo">
                    <label class="form-label" for="email">Email</label>
                    <input
                            class="form-input <?= $errore ? 'errore-input' : '' ?>"
                            type="email"
                            id="email"
                            name="email"
                            placeholder="nome@istitutolevi.edu.it"
                            value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                            autocomplete="email"
                            required
                    >
                </div>

                <!-- Campo password con bottone mostra/nascondi -->
                <div class="form-gruppo">
                    <label class="form-label" for="password">Password</label>
                    <div class="campo-password">
                        <input
                                class="form-input <?= $errore ? 'errore-input' : '' ?>"
                                type="password"
                                id="password"
                                name="password"
                                placeholder="••••••••"
                                autocomplete="current-password"
                                required
                        >
                        <!-- Bottone occhio per mostrare/nascondere la password -->
                        <button type="button" class="toggle-pw" onclick="togglePassword()">👁</button>
                    </div>
                </div>

                <button type="submit" class="btn-login">Accedi →</button>

            </form>

            <div class="divisore">oppure</div>

            <div class="form-footer">
                Non hai un account?
                <a href="#">Contatta l'amministratore</a>
            </div>

        </div>
    </div>

</div>

<!-- Copyright in fondo alla pagina -->
<p class="copyright">© <?= date('Y') ?> Istituto Primo Levi Vignola</p>

<script>
    // Funzione che alterna il tipo dell'input password
    // tra 'password' (testo nascosto) e 'text' (testo visibile)
    function togglePassword() {
        const input = document.getElementById('password');
        input.type = input.type === 'password' ? 'text' : 'password';
    }

    // Mette il cursore automaticamente nel campo email all'apertura
    document.getElementById('email').focus();
</script>

</body>
</html>