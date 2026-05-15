<?php
// ============================================================
//  mezzi.php — Gestione mezzi di trasporto
//
//  Accessibile SOLO all'Admin.
//  Permette di gestire i mezzi disponibili per le gite:
//  Pullman, Treno, Aereo, Nave, ecc.
//  Ogni mezzo ha: nome, capienza, fornitore, note.
//  L'icona viene assegnata automaticamente in base al nome.
// ============================================================
session_start();

if (!isset($_SESSION['utente'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/autoload.php';

$utente   = $_SESSION['utente'];
$errore   = '';
$successo = '';

// ── GESTIONE FORM ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['azione'])) {

    if ($_POST['azione'] === 'crea') {
        $nome_mezzo    = trim($_POST['nome_mezzo'] ?? '');
        $capienza       = intval($_POST['capienza'] ?? 0) ?: null;
        $fornitore      = trim($_POST['fornitore'] ?? '');
        $note           = trim($_POST['note'] ?? '');

        if (empty($nome_mezzo)) {
            $errore = 'Il nome del mezzo è obbligatorio.';
        } else {
            try {
                $db = Database::getInstance();
                $db->prepare(
                        "INSERT INTO mezzo_trasporto (nome_mezzo, capienza, fornitore, note)
                     VALUES (?, ?, ?, ?)"
                )->execute([
                        $nome_mezzo,
                        $capienza,
                        $fornitore ?: null,
                        $note ?: null
                ]);
                $successo = "Mezzo \"{$nome_mezzo}\" aggiunto con successo!";
            } catch (Exception $e) {
                $errore = 'Errore: ' . $e->getMessage();
            }
        }
    }

    if ($_POST['azione'] === 'elimina') {
        try {
            $id = (int)$_POST['id_mezzo'];
            Database::getInstance()->prepare("DELETE FROM mezzo_trasporto WHERE id_mezzo = ?")
                    ->execute([$id]);
            $successo = 'Mezzo eliminato.';
        } catch (Exception $e) {
            $errore = 'Impossibile eliminare: potrebbe essere in uso in una proposta.';
        }
    }
}

// ── DATI ──
$db = Database::getInstance();
$mezzi = $db->query("SELECT * FROM mezzo_trasporto ORDER BY nome_mezzo ASC")->fetchAll();

$mostra_form = isset($_GET['nuovo']) || (!empty($errore) && ($_POST['azione'] ?? '') === 'crea');

// Icone per tipo mezzo
function iconaMezzo(string $nome): string {
    $nome = strtolower($nome);
    if (str_contains($nome, 'pullman') || str_contains($nome, 'bus') || str_contains($nome, 'corriera')) return '🚌';
    if (str_contains($nome, 'treno') || str_contains($nome, 'ferrovi')) return '🚂';
    if (str_contains($nome, 'aereo') || str_contains($nome, 'volo') || str_contains($nome, 'aere')) return '✈️';
    if (str_contains($nome, 'nave') || str_contains($nome, 'traghett') || str_contains($nome, 'barca')) return '🚢';
    if (str_contains($nome, 'metro') || str_contains($nome, 'tram')) return '🚇';
    return '🚍';
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mezzi di Trasporto — Gestionale Gite</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Instrument+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        :root {
            --blu:#0a1628; --blu-mid:#112240; --blu-card:#0d1f3c;
            --oro:#c9a84c; --oro-light:#e8c97a; --bianco:#f0ede6;
            --grigio:#8a9bb5; --verde:#4caf82; --rosso:#e05c5c;
            --sidebar-w:260px;
        }
        html,body { height:100%; background:var(--blu); color:var(--bianco); font-family:'Instrument Sans',sans-serif; }
        .layout { display:flex; min-height:100vh; }

        /* SIDEBAR */
        .sidebar { width:var(--sidebar-w); background:var(--blu-mid); border-right:1px solid rgba(201,168,76,0.1); display:flex; flex-direction:column; position:fixed; top:0; left:0; bottom:0; z-index:100; }
        .sidebar-logo { padding:28px 24px; border-bottom:1px solid rgba(201,168,76,0.1); display:flex; align-items:center; gap:12px; }
        .sidebar-logo-icon { width:38px; height:38px; background:rgba(201,168,76,0.15); border:1px solid rgba(201,168,76,0.3); border-radius:8px; display:flex; align-items:center; justify-content:center; font-size:18px; }
        .sidebar-logo-text { font-family:'Instrument Serif',serif; font-size:1rem; line-height:1.2; }
        .sidebar-logo-text span { display:block; font-family:'Instrument Sans',sans-serif; font-size:0.65rem; color:var(--grigio); letter-spacing:0.12em; text-transform:uppercase; font-weight:300; }
        .sidebar-nav { padding:20px 12px; flex:1; }
        .nav-section { margin-bottom:28px; }
        .nav-section-label { font-size:0.65rem; letter-spacing:0.15em; text-transform:uppercase; color:var(--grigio); padding:0 12px; margin-bottom:8px; opacity:0.7; }
        .nav-link { display:flex; align-items:center; gap:12px; padding:10px 12px; border-radius:8px; color:var(--grigio); text-decoration:none; font-size:0.875rem; transition:all 0.2s; margin-bottom:2px; }
        .nav-link:hover { background:rgba(201,168,76,0.08); color:var(--bianco); }
        .nav-link.attivo { background:rgba(201,168,76,0.12); color:var(--oro); }
        .nav-link .icona { width:20px; text-align:center; }
        .sidebar-footer { padding:16px 12px; border-top:1px solid rgba(201,168,76,0.1); }
        .utente-card { display:flex; align-items:center; gap:10px; padding:10px 12px; border-radius:8px; background:rgba(255,255,255,0.03); }
        .utente-avatar { width:34px; height:34px; background:rgba(201,168,76,0.2); border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:0.8rem; font-weight:600; color:var(--oro); flex-shrink:0; }
        .utente-info { flex:1; min-width:0; }
        .utente-nome { font-size:0.8rem; font-weight:500; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .utente-email { font-size:0.7rem; color:var(--grigio); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .btn-logout { background:none; border:none; color:var(--grigio); cursor:pointer; font-size:1rem; padding:4px; transition:color 0.2s; }
        .btn-logout:hover { color:var(--rosso); }

        /* MAIN */
        .main { margin-left:var(--sidebar-w); flex:1; }
        .topbar { padding:24px 36px; border-bottom:1px solid rgba(201,168,76,0.08); display:flex; align-items:center; justify-content:space-between; }
        .topbar h1 { font-family:'Instrument Serif',serif; font-size:1.6rem; font-weight:400; }
        .topbar p { font-size:0.85rem; color:var(--grigio); margin-top:2px; }
        .contenuto { padding:32px 36px; }

        /* BOTTONI */
        .btn { padding:9px 20px; border-radius:8px; font-family:'Instrument Sans',sans-serif; font-size:0.85rem; font-weight:500; cursor:pointer; transition:all 0.2s; text-decoration:none; display:inline-flex; align-items:center; gap:8px; border:none; }
        .btn-primary { background:var(--oro); color:var(--blu); }
        .btn-primary:hover { background:var(--oro-light); transform:translateY(-1px); }
        .btn-outline { background:transparent; color:var(--grigio); border:1px solid rgba(138,155,181,0.3); }
        .btn-outline:hover { border-color:var(--oro); color:var(--oro); }
        .btn-sm { padding:5px 12px; font-size:0.78rem; }
        .btn-danger { background:rgba(224,92,92,0.15); color:var(--rosso); border:1px solid rgba(224,92,92,0.2); }
        .btn-danger:hover { background:rgba(224,92,92,0.25); }

        /* MESSAGGI */
        .messaggio { padding:12px 18px; border-radius:10px; font-size:0.875rem; margin-bottom:24px; display:flex; align-items:center; gap:10px; }
        .messaggio-ok { background:rgba(76,175,130,0.1); border:1px solid rgba(76,175,130,0.3); color:#4caf82; }
        .messaggio-err { background:rgba(224,92,92,0.1); border:1px solid rgba(224,92,92,0.3); color:#f08080; }

        /* GRIGLIA MEZZI */
        .mezzi-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(260px, 1fr)); gap:20px; }

        .mezzo-card { background:var(--blu-card); border:1px solid rgba(201,168,76,0.1); border-radius:12px; padding:24px; transition:all 0.2s; animation:fadeInUp 0.4s ease both; position:relative; overflow:hidden; }
        .mezzo-card::before { content:''; position:absolute; top:0; left:0; right:0; height:2px; background:linear-gradient(90deg, var(--oro), transparent); }
        .mezzo-card:hover { border-color:rgba(201,168,76,0.3); transform:translateY(-2px); }

        .mezzo-icona { font-size:2.5rem; margin-bottom:14px; display:block; }
        .mezzo-nome { font-family:'Instrument Serif',serif; font-size:1.2rem; margin-bottom:8px; }
        .mezzo-info { display:flex; flex-direction:column; gap:5px; margin-bottom:18px; }
        .mezzo-info-item { font-size:0.8rem; color:var(--grigio); display:flex; align-items:center; gap:8px; }
        .mezzo-info-item span { color:var(--bianco); }
        .mezzo-note { font-size:0.78rem; color:var(--grigio); font-style:italic; margin-bottom:16px; padding:10px 12px; background:rgba(255,255,255,0.03); border-radius:6px; border-left:2px solid rgba(201,168,76,0.2); }

        .mezzo-footer { display:flex; justify-content:flex-end; padding-top:14px; border-top:1px solid rgba(255,255,255,0.05); }

        /* VUOTO */
        .vuoto { text-align:center; padding:80px 20px; color:var(--grigio); }
        .vuoto-icona { font-size:3rem; margin-bottom:16px; opacity:0.5; }
        .vuoto p { font-size:0.95rem; margin-bottom:20px; }

        /* MODAL */
        .modal-overlay { position:fixed; inset:0; background:rgba(0,0,0,0.7); z-index:200; display:flex; align-items:center; justify-content:center; padding:20px; backdrop-filter:blur(4px); }
        .modal { background:var(--blu-mid); border:1px solid rgba(201,168,76,0.2); border-radius:16px; width:100%; max-width:480px; max-height:90vh; overflow-y:auto; animation:slideUp 0.3s ease; }
        .modal-header { padding:24px 28px; border-bottom:1px solid rgba(201,168,76,0.1); display:flex; align-items:center; justify-content:space-between; }
        .modal-header h2 { font-family:'Instrument Serif',serif; font-size:1.3rem; font-weight:400; }
        .modal-close { background:none; border:none; color:var(--grigio); font-size:1.4rem; cursor:pointer; padding:4px; line-height:1; transition:color 0.2s; }
        .modal-close:hover { color:var(--bianco); }
        .modal-body { padding:28px; }
        .modal-footer { padding:20px 28px; border-top:1px solid rgba(201,168,76,0.1); display:flex; justify-content:flex-end; gap:12px; }

        /* FORM */
        .form-gruppo { margin-bottom:20px; }
        .form-riga { display:grid; grid-template-columns:1fr 1fr; gap:16px; }
        .form-label { display:block; font-size:0.75rem; letter-spacing:0.1em; text-transform:uppercase; color:var(--grigio); margin-bottom:8px; }
        .form-input,.form-textarea { width:100%; background:rgba(255,255,255,0.04); border:1px solid rgba(201,168,76,0.2); border-radius:8px; padding:11px 14px; font-size:0.9rem; font-family:'Instrument Sans',sans-serif; color:var(--bianco); outline:none; transition:border-color 0.2s,box-shadow 0.2s; }
        .form-input:focus,.form-textarea:focus { border-color:var(--oro); box-shadow:0 0 0 3px rgba(201,168,76,0.1); }
        .form-input::placeholder,.form-textarea::placeholder { color:rgba(138,155,181,0.4); }
        .form-textarea { resize:vertical; min-height:80px; }

        /* PREVIEW ICONA */
        .icona-preview { text-align:center; padding:20px; background:rgba(201,168,76,0.05); border:1px solid rgba(201,168,76,0.1); border-radius:10px; margin-bottom:20px; }
        .icona-preview .emoji { font-size:3rem; display:block; margin-bottom:6px; }
        .icona-preview p { font-size:0.75rem; color:var(--grigio); }

        @keyframes fadeInUp { from{opacity:0;transform:translateY(16px)} to{opacity:1;transform:translateY(0)} }
        @keyframes slideUp { from{opacity:0;transform:translateY(30px)} to{opacity:1;transform:translateY(0)} }
    </style>
</head>
<body>
<div class="layout">

    <!-- SIDEBAR -->
    <aside class="sidebar">
        <div class="sidebar-logo">

            <img src="assets/logo_levi.png" alt="Istituto Primo Levi" style="height:48px;width:auto;object-fit:contain;filter:brightness(1.1)">
        </div>
        <nav class="sidebar-nav">
            <div class="nav-section">
                <div class="nav-section-label">Principale</div>
                <a href="dashboard.php" class="nav-link"><span class="icona">📊</span> Dashboard</a>
                <a href="proposte.php" class="nav-link"><span class="icona">📋</span> Proposte</a>
                <a href="viaggi.php" class="nav-link"><span class="icona">✈️</span> Viaggi</a>
            </div>
            <div class="nav-section">
                <div class="nav-section-label">Gestione</div>
                <a href="classi.php" class="nav-link"><span class="icona">🏫</span> Classi</a>
                <a href="utenti.php" class="nav-link"><span class="icona">👥</span> Utenti</a>
                <a href="mezzi.php" class="nav-link attivo"><span class="icona">🚌</span> Mezzi di trasporto</a>
            </div>
        </nav>
        <div class="sidebar-footer">
            <div class="utente-card">
                <div class="utente-avatar"><?= strtoupper(substr($utente['nome'],0,1).substr($utente['cognome'],0,1)) ?></div>
                <div class="utente-info">
                    <div class="utente-nome"><?= htmlspecialchars($utente['nome'].' '.$utente['cognome']) ?></div>
                    <div class="utente-ruolo"><?= htmlspecialchars($utente['nome_ruolo'] ?? nomeRuolo(getRuolo())) ?></div>                </div>
                <a href="logout.php" class="btn-logout" title="Esci">↩</a>
            </div>
        </div>
    </aside>

    <!-- MAIN -->
    <main class="main">
        <div class="topbar">
            <div>
                <h1>Mezzi di trasporto</h1>
                <p><?= count($mezzi) ?> mezzo<?= count($mezzi) !== 1 ? 'i' : '' ?> disponibile<?= count($mezzi) !== 1 ? 'i' : '' ?></p>
            </div>
            <button class="btn btn-primary" onclick="apriModal()">+ Nuovo mezzo</button>
        </div>

        <div class="contenuto">

            <?php if ($successo): ?>
                <div class="messaggio messaggio-ok">✓ <?= htmlspecialchars($successo) ?></div>
            <?php endif; ?>
            <?php if ($errore && ($_POST['azione'] ?? '') !== 'crea'): ?>
                <div class="messaggio messaggio-err">⚠ <?= htmlspecialchars($errore) ?></div>
            <?php endif; ?>

            <?php if (empty($mezzi)): ?>
                <div class="vuoto">
                    <div class="vuoto-icona">🚌</div>
                    <p>Nessun mezzo di trasporto registrato</p>
                    <button class="btn btn-primary" onclick="apriModal()">Aggiungi il primo mezzo</button>
                </div>
            <?php else: ?>
                <div class="mezzi-grid">
                    <?php foreach ($mezzi as $m): ?>
                        <div class="mezzo-card">
                            <span class="mezzo-icona"><?= iconaMezzo($m['nome_mezzo']) ?></span>
                            <div class="mezzo-nome"><?= htmlspecialchars($m['nome_mezzo']) ?></div>
                            <div class="mezzo-info">
                                <?php if (!empty($m['capienza'])): ?>
                                    <div class="mezzo-info-item">👥 Capienza: <span><?= $m['capienza'] ?> posti</span></div>
                                <?php endif; ?>
                                <?php if (!empty($m['fornitore'])): ?>
                                    <div class="mezzo-info-item">🏢 Fornitore: <span><?= htmlspecialchars($m['fornitore']) ?></span></div>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($m['note'])): ?>
                                <div class="mezzo-note"><?= htmlspecialchars($m['note']) ?></div>
                            <?php endif; ?>
                            <div class="mezzo-footer">
                                <form method="POST" onsubmit="return confirm('Eliminare questo mezzo?')">
                                    <input type="hidden" name="azione" value="elimina">
                                    <input type="hidden" name="id_mezzo" value="<?= $m['id_mezzo'] ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">🗑 Elimina</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>
</div>

<!-- MODAL -->
<div class="modal-overlay" id="modal" style="<?= $mostra_form ? '' : 'display:none' ?>" onclick="chiudiModalEsterno(event)">
    <div class="modal">
        <div class="modal-header">
            <h2>Nuovo mezzo di trasporto</h2>
            <button class="modal-close" onclick="chiudiModal()">✕</button>
        </div>
        <form method="POST">
            <input type="hidden" name="azione" value="crea">
            <div class="modal-body">

                <?php if ($errore && ($_POST['azione'] ?? '') === 'crea'): ?>
                    <div class="messaggio messaggio-err" style="margin-bottom:20px">⚠ <?= htmlspecialchars($errore) ?></div>
                <?php endif; ?>

                <!-- PREVIEW ICONA -->
                <div class="icona-preview">
                    <span class="emoji" id="preview-icona">🚍</span>
                    <p>L'icona si aggiorna automaticamente</p>
                </div>

                <div class="form-gruppo">
                    <label class="form-label">Nome mezzo *</label>
                    <input class="form-input" type="text" name="nome_mezzo" id="inp-nome"
                           placeholder="Es. Pullman, Treno, Aereo..."
                           value="<?= htmlspecialchars($_POST['nome_mezzo'] ?? '') ?>"
                           required oninput="aggiornaIcona(this.value)">
                </div>

                <div class="form-riga">
                    <div class="form-gruppo">
                        <label class="form-label">Capienza (posti)</label>
                        <input class="form-input" type="number" name="capienza" min="1" max="500"
                               placeholder="Es. 50"
                               value="<?= htmlspecialchars($_POST['capienza'] ?? '') ?>">
                    </div>
                    <div class="form-gruppo">
                        <label class="form-label">Fornitore</label>
                        <input class="form-input" type="text" name="fornitore"
                               placeholder="Es. FlixBus"
                               value="<?= htmlspecialchars($_POST['fornitore'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-gruppo">
                    <label class="form-label">Note</label>
                    <textarea class="form-textarea" name="note"
                              placeholder="Eventuali note aggiuntive..."><?= htmlspecialchars($_POST['note'] ?? '') ?></textarea>
                </div>

            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="chiudiModal()">Annulla</button>
                <button type="submit" class="btn btn-primary">Aggiungi mezzo →</button>
            </div>
        </form>
    </div>
</div>

<script>
    function aggiornaIcona(nome) {
        const n = nome.toLowerCase();
        let icona = '🚍';
        if (n.includes('pullman') || n.includes('bus') || n.includes('corriera')) icona = '🚌';
        else if (n.includes('treno') || n.includes('ferrovi')) icona = '🚂';
        else if (n.includes('aereo') || n.includes('volo') || n.includes('aere')) icona = '✈️';
        else if (n.includes('nave') || n.includes('traghett') || n.includes('barca')) icona = '🚢';
        else if (n.includes('metro') || n.includes('tram')) icona = '🚇';
        document.getElementById('preview-icona').textContent = icona;
    }
    function apriModal() {
        document.getElementById('modal').style.display = 'flex';
        document.body.style.overflow = 'hidden';
    }
    function chiudiModal() {
        document.getElementById('modal').style.display = 'none';
        document.body.style.overflow = '';
        if (window.location.search.includes('nuovo')) {
            history.replaceState({}, '', 'mezzi.php');
        }
    }
    function chiudiModalEsterno(e) {
        if (e.target === document.getElementById('modal')) chiudiModal();
    }
</script>
</body>
</html>