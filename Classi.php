<?php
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
        $anno_corso       = intval($_POST['anno_corso'] ?? 0);
        $sezione          = strtoupper(trim($_POST['sezione'] ?? ''));
        $anno_scolastico  = trim($_POST['anno_scolastico'] ?? '');
        $id_tipo_istituto = intval($_POST['id_tipo_istituto'] ?? 0) ?: null;
        $num_alunni       = intval($_POST['num_alunni'] ?? 0);

        if (!$anno_corso || empty($sezione) || empty($anno_scolastico)) {
            $errore = 'Anno corso, sezione e anno scolastico sono obbligatori.';
        } else {
            try {
                $classe = new Classe(
                        null, $anno_corso, $sezione, $anno_scolastico,
                        $id_tipo_istituto, $num_alunni ?: null
                );
                $classe->save();
                $successo = "Classe {$anno_corso}{$sezione} ({$anno_scolastico}) creata con successo!";
            } catch (Exception $e) {
                $errore = 'Errore: ' . $e->getMessage();
            }
        }
    }

    if ($_POST['azione'] === 'modifica') {
        $id               = (int)$_POST['id_classe'];
        $anno_corso       = intval($_POST['anno_corso'] ?? 0);
        $sezione          = strtoupper(trim($_POST['sezione'] ?? ''));
        $anno_scolastico  = trim($_POST['anno_scolastico'] ?? '');
        $id_tipo_istituto = intval($_POST['id_tipo_istituto'] ?? 0) ?: null;
        $num_alunni       = intval($_POST['num_alunni'] ?? 0) ?: null;
        try {
            $db = Database::getInstance();
            $db->prepare(
                    "UPDATE classe SET anno_corso=?, sezione=?, anno_scolastico=?, id_tipo_istituto=?, num_alunni=? WHERE id_classe=?"
            )->execute([$anno_corso, $sezione, $anno_scolastico, $id_tipo_istituto, $num_alunni, $id]);
            $successo = "Classe {$anno_corso}{$sezione} modificata con successo!";
        } catch (Exception $e) {
            $errore = 'Errore: ' . $e->getMessage();
        }
    }

    if ($_POST['azione'] === 'elimina') {
        try {
            (new Classe())->delete((int)$_POST['id_classe']);
            $successo = 'Classe eliminata.';
        } catch (Exception $e) {
            $errore = 'Impossibile eliminare: ' . $e->getMessage();
        }
    }
}

// ── DATI ──
$db = Database::getInstance();

$filtro_anno = $_GET['anno'] ?? '';
$sql = "SELECT c.*, t.nome_tipo
        FROM classe c
        LEFT JOIN tipo_istituto t ON c.id_tipo_istituto = t.id_tipo_istituto";
if ($filtro_anno) {
    $sql .= " WHERE c.anno_scolastico = " . $db->quote($filtro_anno);
}
$sql .= " ORDER BY c.anno_scolastico DESC, c.anno_corso ASC, c.sezione ASC";
$classi = $db->query($sql)->fetchAll();

// Anni scolastici disponibili per filtro
$anni_scolastici = $db->query(
        "SELECT DISTINCT anno_scolastico FROM classe ORDER BY anno_scolastico DESC"
)->fetchAll(PDO::FETCH_COLUMN);

// Tipi istituto per il form
$tipi_istituto = (new TipoIstituto())->findAll();

$mostra_form = isset($_GET['nuova']) || (!empty($errore) && ($_POST['azione'] ?? '') === 'crea');

// Genera suggerimento anno scolastico corrente
$anno_corrente = date('Y');
$mese = date('n');
$anno_scolastico_corrente = $mese >= 9
        ? $anno_corrente . '/' . ($anno_corrente + 1)
        : ($anno_corrente - 1) . '/' . $anno_corrente;

// Raggruppa per anno scolastico
$classi_per_anno = [];
foreach ($classi as $c) {
    $classi_per_anno[$c['anno_scolastico']][] = $c;
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Classi — Gestionale Gite</title>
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

        /* FILTRI */
        .filtri { display:flex; gap:10px; margin-bottom:28px; flex-wrap:wrap; align-items:center; }
        .filtro-btn { padding:7px 16px; border-radius:20px; font-size:0.8rem; cursor:pointer; text-decoration:none; border:1px solid rgba(201,168,76,0.2); color:var(--grigio); transition:all 0.2s; }
        .filtro-btn:hover,.filtro-btn.attivo { background:rgba(201,168,76,0.12); color:var(--oro); border-color:var(--oro); }

        /* ANNO SCOLASTICO HEADER */
        .anno-header { display:flex; align-items:center; gap:16px; margin-bottom:16px; margin-top:32px; }
        .anno-header:first-of-type { margin-top:0; }
        .anno-titolo { font-family:'Instrument Serif',serif; font-size:1.1rem; color:var(--oro); }
        .anno-linea { flex:1; height:1px; background:rgba(201,168,76,0.15); }
        .anno-count { font-size:0.75rem; color:var(--grigio); }

        /* GRIGLIA CLASSI */
        .classi-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(180px, 1fr)); gap:14px; margin-bottom:8px; }

        .classe-card { background:var(--blu-card); border:1px solid rgba(201,168,76,0.1); border-radius:12px; padding:20px; text-align:center; transition:all 0.2s; position:relative; animation:fadeInUp 0.4s ease both; }
        .classe-card:hover { border-color:rgba(201,168,76,0.3); transform:translateY(-2px); }

        .classe-nome { font-family:'Instrument Serif',serif; font-size:2rem; color:var(--bianco); line-height:1; margin-bottom:6px; }
        .classe-sezione { font-size:0.75rem; color:var(--grigio); text-transform:uppercase; letter-spacing:0.1em; margin-bottom:12px; }
        .classe-tipo { font-size:0.75rem; color:var(--oro); background:rgba(201,168,76,0.1); padding:3px 10px; border-radius:20px; display:inline-block; margin-bottom:12px; }
        .classe-alunni { font-size:0.8rem; color:var(--grigio); }
        .classe-alunni span { color:var(--bianco); font-weight:500; }

        .classe-elimina { position:absolute; top:8px; right:8px; background:none; border:none; color:transparent; font-size:0.85rem; cursor:pointer; transition:color 0.2s; padding:4px; border-radius:4px; }
        .classe-card:hover .classe-elimina { color:var(--grigio); }
        .classe-elimina:hover { color:var(--rosso) !important; }
        .classe-modifica-btn { display:none; margin-top:10px; width:100%; padding:6px; background:rgba(201,168,76,.1); border:1px solid rgba(201,168,76,.2); border-radius:8px; color:var(--oro); font-size:.78rem; cursor:pointer; font-family:'Instrument Sans',sans-serif; transition:all .2s; }
        .classe-card:hover .classe-modifica-btn { display:block; }
        .classe-modifica-btn:hover { background:rgba(201,168,76,.2); }

        /* VUOTO */
        .vuoto { text-align:center; padding:80px 20px; color:var(--grigio); }
        .vuoto-icona { font-size:3rem; margin-bottom:16px; opacity:0.5; }
        .vuoto p { font-size:0.95rem; margin-bottom:20px; }

        /* MODAL */
        .modal-overlay { position:fixed; inset:0; background:rgba(0,0,0,0.7); z-index:200; display:flex; align-items:center; justify-content:center; padding:20px; backdrop-filter:blur(4px); }
        .modal { background:var(--blu-mid); border:1px solid rgba(201,168,76,0.2); border-radius:16px; width:100%; max-width:520px; max-height:90vh; overflow-y:auto; animation:slideUp 0.3s ease; }
        .modal-header { padding:24px 28px; border-bottom:1px solid rgba(201,168,76,0.1); display:flex; align-items:center; justify-content:space-between; }
        .modal-header h2 { font-family:'Instrument Serif',serif; font-size:1.3rem; font-weight:400; }
        .modal-close { background:none; border:none; color:var(--grigio); font-size:1.4rem; cursor:pointer; padding:4px; line-height:1; transition:color 0.2s; }
        .modal-close:hover { color:var(--bianco); }
        .modal-body { padding:28px; }
        .modal-footer { padding:20px 28px; border-top:1px solid rgba(201,168,76,0.1); display:flex; justify-content:flex-end; gap:12px; }

        /* FORM */
        .form-gruppo { margin-bottom:20px; }
        .form-riga { display:grid; grid-template-columns:1fr 1fr; gap:16px; }
        .form-riga-3 { display:grid; grid-template-columns:1fr 1fr 1fr; gap:16px; }
        .form-label { display:block; font-size:0.75rem; letter-spacing:0.1em; text-transform:uppercase; color:var(--grigio); margin-bottom:8px; }
        .form-input,.form-select { width:100%; background:rgba(255,255,255,0.04); border:1px solid rgba(201,168,76,0.2); border-radius:8px; padding:11px 14px; font-size:0.9rem; font-family:'Instrument Sans',sans-serif; color:var(--bianco); outline:none; transition:border-color 0.2s,box-shadow 0.2s; }
        .form-input:focus,.form-select:focus { border-color:var(--oro); box-shadow:0 0 0 3px rgba(201,168,76,0.1); }
        .form-input::placeholder { color:rgba(138,155,181,0.4); }
        .form-select option { background:var(--blu-mid); }

        /* PREVIEW CLASSE */
        .classe-preview { background:rgba(201,168,76,0.06); border:1px solid rgba(201,168,76,0.15); border-radius:10px; padding:16px; text-align:center; margin-bottom:20px; }
        .preview-nome { font-family:'Instrument Serif',serif; font-size:2.5rem; color:var(--oro); line-height:1; }
        .preview-label { font-size:0.75rem; color:var(--grigio); margin-top:4px; }

        @keyframes fadeIn { from{opacity:0} to{opacity:1} }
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
                <a href="classi.php" class="nav-link attivo"><span class="icona">🏫</span> Classi</a>
                <a href="utenti.php" class="nav-link"><span class="icona">👥</span> Utenti</a>
                <a href="mezzi.php" class="nav-link"><span class="icona">🚌</span> Mezzi di trasporto</a>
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
                <h1>Classi</h1>
                <p><?= count($classi) ?> class<?= count($classi) !== 1 ? 'i' : 'e' ?> registrat<?= count($classi) !== 1 ? 'e' : 'a' ?></p>
            </div>
            <button class="btn btn-primary" onclick="apriModal()">+ Nuova classe</button>
        </div>

        <div class="contenuto">

            <?php if ($successo): ?>
                <div class="messaggio messaggio-ok">✓ <?= htmlspecialchars($successo) ?></div>
            <?php endif; ?>
            <?php if ($errore && ($_POST['azione'] ?? '') !== 'crea'): ?>
                <div class="messaggio messaggio-err">⚠ <?= htmlspecialchars($errore) ?></div>
            <?php endif; ?>

            <!-- FILTRI ANNO -->
            <?php if (!empty($anni_scolastici)): ?>
                <div class="filtri">
                    <span style="font-size:0.8rem;color:var(--grigio)">Anno scolastico:</span>
                    <a href="classi.php" class="filtro-btn <?= !$filtro_anno ? 'attivo' : '' ?>">Tutti</a>
                    <?php foreach ($anni_scolastici as $anno): ?>
                        <a href="classi.php?anno=<?= urlencode($anno) ?>" class="filtro-btn <?= $filtro_anno === $anno ? 'attivo' : '' ?>">
                            <?= htmlspecialchars($anno) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- LISTA CLASSI -->
            <?php if (empty($classi)): ?>
                <div class="vuoto">
                    <div class="vuoto-icona">🏫</div>
                    <p>Nessuna classe registrata</p>
                    <button class="btn btn-primary" onclick="apriModal()">Aggiungi la prima classe</button>
                </div>
            <?php else: ?>
                <?php foreach ($classi_per_anno as $anno => $lista): ?>
                    <div class="anno-header">
                        <div class="anno-titolo">Anno scolastico <?= htmlspecialchars($anno) ?></div>
                        <div class="anno-linea"></div>
                        <div class="anno-count"><?= count($lista) ?> class<?= count($lista) !== 1 ? 'i' : 'e' ?></div>
                    </div>
                    <div class="classi-grid">
                        <?php foreach ($lista as $c): ?>
                            <div class="classe-card">
                                <form method="POST" style="display:inline" onsubmit="return confirm('Eliminare questa classe?')">
                                    <input type="hidden" name="azione" value="elimina">
                                    <input type="hidden" name="id_classe" value="<?= $c['id_classe'] ?>">
                                    <button type="submit" class="classe-elimina" title="Elimina">✕</button>
                                </form>
                                <div class="classe-nome"><?= $c['anno_corso'] ?><?= htmlspecialchars($c['sezione']) ?></div>
                                <div class="classe-sezione">Sezione <?= htmlspecialchars($c['sezione']) ?></div>
                                <?php if (!empty($c['nome_tipo'])): ?>
                                    <div class="classe-tipo"><?= htmlspecialchars($c['nome_tipo']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($c['num_alunni'])): ?>
                                    <div class="classe-alunni"><span><?= $c['num_alunni'] ?></span> alunni</div>
                                <?php endif; ?>
                                <!-- Bottone modifica appare all'hover -->
                                <button class="classe-modifica-btn"
                                        onclick="apriModifica(<?= $c['id_classe'] ?>, <?= $c['anno_corso'] ?>, '<?= htmlspecialchars($c['sezione']) ?>', '<?= htmlspecialchars($c['anno_scolastico']) ?>', <?= $c['id_tipo_istituto'] ?? 'null' ?>, <?= $c['num_alunni'] ?? 0 ?>)"
                                >✏️ Modifica</button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </main>
</div>

<!-- MODAL -->
<div class="modal-overlay" id="modal" style="<?= $mostra_form ? '' : 'display:none' ?>" onclick="chiudiModalEsterno(event)">
    <div class="modal">
        <div class="modal-header">
            <h2>Nuova classe</h2>
            <button class="modal-close" onclick="chiudiModal()">✕</button>
        </div>
        <form method="POST">
            <input type="hidden" name="azione" value="crea">
            <div class="modal-body">

                <?php if ($errore && ($_POST['azione'] ?? '') === 'crea'): ?>
                    <div class="messaggio messaggio-err" style="margin-bottom:20px">⚠ <?= htmlspecialchars($errore) ?></div>
                <?php endif; ?>

                <!-- PREVIEW -->
                <div class="classe-preview">
                    <div class="preview-nome" id="preview-nome">—</div>
                    <div class="preview-label">Anteprima classe</div>
                </div>

                <div class="form-riga-3">
                    <div class="form-gruppo">
                        <label class="form-label">Anno corso *</label>
                        <select class="form-select" name="anno_corso" id="inp-anno" required onchange="aggiornaPreview()">
                            <option value="">—</option>
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <option value="<?= $i ?>" <?= ($_POST['anno_corso'] ?? '') == $i ? 'selected' : '' ?>><?= $i ?>°</option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="form-gruppo">
                        <label class="form-label">Sezione *</label>
                        <input class="form-input" type="text" name="sezione" id="inp-sezione" maxlength="2" placeholder="A" value="<?= htmlspecialchars($_POST['sezione'] ?? '') ?>" required oninput="aggiornaPreview()" style="text-transform:uppercase">
                    </div>
                    <div class="form-gruppo">
                        <label class="form-label">N° alunni</label>
                        <input class="form-input" type="number" name="num_alunni" min="1" max="40" placeholder="25" value="<?= htmlspecialchars($_POST['num_alunni'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-gruppo">
                    <label class="form-label">Anno scolastico *</label>
                    <input class="form-input" type="text" name="anno_scolastico" placeholder="Es. <?= $anno_scolastico_corrente ?>" value="<?= htmlspecialchars($_POST['anno_scolastico'] ?? $anno_scolastico_corrente) ?>" required>
                </div>

                <?php if (!empty($tipi_istituto)): ?>
                    <div class="form-gruppo">
                        <label class="form-label">Tipo istituto</label>
                        <select class="form-select" name="id_tipo_istituto">
                            <option value="">— Non specificato —</option>
                            <?php foreach ($tipi_istituto as $t): ?>
                                <option value="<?= $t['id_tipo_istituto'] ?>" <?= ($_POST['id_tipo_istituto'] ?? '') == $t['id_tipo_istituto'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($t['nome_tipo_istituto']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="chiudiModal()">Annulla</button>
                <button type="submit" class="btn btn-primary">Aggiungi classe →</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL MODIFICA CLASSE -->
<div class="modal-overlay" id="modal-modifica" style="display:none" onclick="if(event.target===this)chiudiModifica()">
    <div class="modal">
        <div class="modal-header">
            <h2>Modifica classe</h2>
            <button class="modal-close" onclick="chiudiModifica()">✕</button>
        </div>
        <form method="POST">
            <input type="hidden" name="azione" value="modifica">
            <input type="hidden" name="id_classe" id="mod-id">
            <div class="modal-body">
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;margin-bottom:20px">
                    <div>
                        <label class="form-label">Anno corso *</label>
                        <select class="form-select" name="anno_corso" id="mod-anno-corso">
                            <?php for($i=1;$i<=5;$i++): ?>
                                <option value="<?= $i ?>"><?= $i ?>°</option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Sezione *</label>
                        <input class="form-input" type="text" name="sezione" id="mod-sezione" maxlength="2" required>
                    </div>
                    <div>
                        <label class="form-label">N° alunni</label>
                        <input class="form-input" type="number" name="num_alunni" id="mod-num-alunni" min="1" max="40">
                    </div>
                </div>
                <div style="margin-bottom:20px">
                    <label class="form-label">Anno scolastico *</label>
                    <input class="form-input" type="text" name="anno_scolastico" id="mod-anno-scolastico" placeholder="Es. 2025/2026" required>
                </div>
                <div>
                    <label class="form-label">Tipo istituto</label>
                    <select class="form-select" name="id_tipo_istituto" id="mod-tipo">
                        <option value="">— Non specificato —</option>
                        <?php foreach ($tipi_istituto as $t): ?>
                            <option value="<?= $t['id_tipo_istituto'] ?>"><?= htmlspecialchars($t['nome_tipo']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="chiudiModifica()">Annulla</button>
                <button type="submit" class="btn btn-primary">Salva modifiche →</button>
            </div>
        </form>
    </div>
</div>

<script>
    function aggiornaPreview() {
        const anno    = document.getElementById('inp-anno').value;
        const sezione = document.getElementById('inp-sezione').value.toUpperCase();
        document.getElementById('preview-nome').textContent =
            (anno && sezione) ? anno + sezione : '—';
    }
    function apriModal() {
        document.getElementById('modal').style.display = 'flex';
        document.body.style.overflow = 'hidden';
        aggiornaPreview();
    }
    function chiudiModal() {
        document.getElementById('modal').style.display = 'none';
        document.body.style.overflow = '';
        if (window.location.search.includes('nuova')) {
            history.replaceState({}, '', 'classi.php');
        }
    }
    function chiudiModalEsterno(e) {
        if (e.target === document.getElementById('modal')) chiudiModal();
    }

    // Apre il modal di modifica precompilando tutti i campi
    function apriModifica(id, annCorso, sezione, annoScol, idTipo, numAlunni) {
        document.getElementById('mod-id').value              = id;
        document.getElementById('mod-anno-corso').value      = annCorso;
        document.getElementById('mod-sezione').value         = sezione;
        document.getElementById('mod-anno-scolastico').value = annoScol;
        document.getElementById('mod-num-alunni').value      = numAlunni || '';
        document.getElementById('mod-tipo').value            = idTipo || '';
        document.getElementById('modal-modifica').style.display = 'flex';
        document.body.style.overflow = 'hidden';
    }
    function chiudiModifica() {
        document.getElementById('modal-modifica').style.display = 'none';
        document.body.style.overflow = '';
    }
</script>
</body>
</html>