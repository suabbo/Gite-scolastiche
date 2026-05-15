<?php
// ============================================================
//  dettaglio_viaggio.php — Vista completa di un viaggio
//
//  Accessibile tramite: dettaglio_viaggio.php?id=N
//  Mostra tutti i dettagli di un viaggio programmato:
//  - Informazioni generali (codice, stato, date, costo)
//  - Classi partecipanti (parte_cipa)
//  - Docenti confermati (viaggio_docenti_confermati)
//
//  ADMIN: può aggiungere/rimuovere classi e docenti
//  COORDINATORE/DOCENTE: solo visualizzazione
//
//  Fase C del workflow:
//  Viaggio creato → classi confermate → docenti confermati
// ============================================================
session_start();
if (!isset($_SESSION['utente'])) { header('Location: login.php'); exit; }
require_once __DIR__ . '/autoload.php';
require_once __DIR__ . '/auth.php';

$utente = $_SESSION['utente'];
$errore = '';
$successo = '';
$db = Database::getInstance();

$id_viaggio = (int)($_GET['id'] ?? 0);
if (!$id_viaggio) { header('Location: viaggi.php'); exit; }

// ── GESTIONE AZIONI — solo Admin e solo se viaggio non concluso ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['azione']) && isAdmin()) {

    // Carica lo stato del viaggio prima di eseguire azioni
    $stato_check = $db->prepare("SELECT stato_viaggio FROM viaggio_programmato WHERE id_viaggio=?");
    $stato_check->execute([$id_viaggio]);
    $stato_row = $stato_check->fetch();
    $viaggio_concluso = ($stato_row && $stato_row['stato_viaggio'] === 'concluso');

    if ($viaggio_concluso) {
        $errore = 'Non è possibile modificare un viaggio concluso.';
    } else {

    // Aggiungi classe al viaggio
    if ($_POST['azione'] === 'aggiungi_classe') {
        $id_classe = (int)$_POST['id_classe'];
        $esiste = $db->prepare("SELECT 1 FROM parte_cipa WHERE id_viaggio=? AND id_classe=?");
        $esiste->execute([$id_viaggio, $id_classe]);
        if ($esiste->fetch()) {
            $errore = 'Questa classe è già nel viaggio!';
        } else {
            $db->prepare("INSERT INTO parte_cipa (id_viaggio, id_classe, data_inizio) VALUES (?,?,CURDATE())")
                    ->execute([$id_viaggio, $id_classe]);
            $successo = 'Classe aggiunta al viaggio!';
        }
    }

    // Rimuovi classe dal viaggio
    if ($_POST['azione'] === 'rimuovi_classe') {
        $db->prepare("DELETE FROM parte_cipa WHERE id_viaggio=? AND id_classe=?")
                ->execute([$id_viaggio, (int)$_POST['id_classe']]);
        $successo = 'Classe rimossa dal viaggio.';
    }

    // Aggiungi docente confermato
    if ($_POST['azione'] === 'aggiungi_docente') {
        $id_utente_doc = (int)$_POST['id_utente_doc'];
        $ruolo_gita    = $_POST['ruolo_gita'];
        $note          = trim($_POST['note_doc'] ?? '');
        $esiste = $db->prepare("SELECT 1 FROM viaggio_docenti_confermati WHERE id_viaggio=? AND id_utente=?");
        $esiste->execute([$id_viaggio, $id_utente_doc]);
        if ($esiste->fetch()) {
            $errore = 'Questo docente è già nel viaggio!';
        } else {
            $db->prepare(
                    "INSERT INTO viaggio_docenti_confermati (id_viaggio, id_utente, ruolo_gita, note) VALUES (?,?,?,?)"
            )->execute([$id_viaggio, $id_utente_doc, $ruolo_gita, $note ?: null]);
            $successo = 'Docente confermato aggiunto!';
        }
    }

    // Rimuovi docente confermato
    if ($_POST['azione'] === 'rimuovi_docente') {
        $db->prepare("DELETE FROM viaggio_docenti_confermati WHERE id=?")->execute([(int)$_POST['id_doc']]);
        $successo = 'Docente rimosso.';
    }

    } // end if (!$viaggio_concluso)
}

// ── DATI ──
$viaggio = $db->prepare(
        "SELECT vp.*,
            COALESCE(vpr.titolo, vp.codice_pratica) as titolo,
            COALESCE(vp.destinazione, vpr.destinazione) as destinazione,
            vpr.costo_previsto,
            vpr.programma_dettagliato, vpr.nota_admin
     FROM viaggio_programmato vp
     LEFT JOIN viaggio_proposta vpr ON vp.id_proposta = vpr.id_proposta
     WHERE vp.id_viaggio = ?"
);
$viaggio->execute([$id_viaggio]);
$viaggio = $viaggio->fetch();
if (!$viaggio) { header('Location: viaggi.php'); exit; }

// Classi nel viaggio
$classi_viaggio = $db->prepare(
        "SELECT c.*, t.nome_tipo, pc.data_inizio
     FROM parte_cipa pc
     JOIN classe c ON pc.id_classe = c.id_classe
     LEFT JOIN tipo_istituto t ON c.id_tipo_istituto = t.id_tipo_istituto
     WHERE pc.id_viaggio = ?
     ORDER BY c.anno_corso, c.sezione"
);
$classi_viaggio->execute([$id_viaggio]);
$classi_viaggio = $classi_viaggio->fetchAll();

// Docenti confermati
$docenti_confermati = $db->prepare(
        "SELECT vdc.*, u.nome, u.cognome, u.email
     FROM viaggio_docenti_confermati vdc
     JOIN utente u ON vdc.id_utente = u.id_utente
     WHERE vdc.id_viaggio = ?
     ORDER BY vdc.ruolo_gita, u.cognome"
);
$docenti_confermati->execute([$id_viaggio]);
$docenti_confermati = $docenti_confermati->fetchAll();

// Classi disponibili (non ancora nel viaggio)
$id_classi_nel_viaggio = array_column($classi_viaggio, 'id_classe');
if (!empty($id_classi_nel_viaggio)) {
    $ph = implode(',', array_fill(0, count($id_classi_nel_viaggio), '?'));
    $stmt = $db->prepare("SELECT c.*, t.nome_tipo FROM classe c LEFT JOIN tipo_istituto t ON c.id_tipo_istituto=t.id_tipo_istituto WHERE c.id_classe NOT IN ($ph) ORDER BY c.anno_corso, c.sezione");
    $stmt->execute($id_classi_nel_viaggio);
} else {
    $stmt = $db->prepare("SELECT c.*, t.nome_tipo FROM classe c LEFT JOIN tipo_istituto t ON c.id_tipo_istituto=t.id_tipo_istituto ORDER BY c.anno_corso, c.sezione");
    $stmt->execute();
}
$classi_disponibili = $stmt->fetchAll();

// Docenti disponibili — prima quelli che insegnano in classi del viaggio, poi gli altri
$id_docenti_nel_viaggio = array_column($docenti_confermati, 'id_utente');
$id_classi_nel_viaggio  = array_column($classi_viaggio, 'id_classe');

if (!empty($id_classi_nel_viaggio)) {
    $ph_cls = implode(',', array_fill(0, count($id_classi_nel_viaggio), '?'));
    // Utenti che insegnano in quelle classi (nella tabella possiede)
    $stmt_doc = $db->prepare(
            "SELECT DISTINCT u.id_utente, u.nome, u.cognome, 1 as priorita
         FROM utente u
         JOIN possiede p ON u.id_utente = p.id_utente
         WHERE p.id_classe IN ($ph_cls) AND u.stato_attivo = 1
         UNION
         SELECT u.id_utente, u.nome, u.cognome, 0 as priorita
         FROM utente u
         WHERE u.stato_attivo = 1
         AND u.id_utente NOT IN (
             SELECT DISTINCT p2.id_utente FROM possiede p2 WHERE p2.id_classe IN ($ph_cls)
         )
         ORDER BY priorita DESC, cognome, nome"
    );
    $params_cls = array_merge($id_classi_nel_viaggio, $id_classi_nel_viaggio);
    $stmt_doc->execute($params_cls);
    $tutti_utenti = $stmt_doc->fetchAll();
} else {
    $tutti_utenti = $db->query("SELECT id_utente, nome, cognome, 0 as priorita FROM utente WHERE stato_attivo=1 ORDER BY cognome, nome")->fetchAll();
}
$docenti_disponibili = array_filter($tutti_utenti, fn($u) => !in_array($u['id_utente'], $id_docenti_nel_viaggio));

// Totale studenti
$tot_studenti = array_sum(array_column($classi_viaggio, 'num_alunni'));

$ruoli_gita = [
        'referente'      => ['label' => 'Referente',      'colore' => '#c9a84c', 'bg' => 'rgba(201,168,76,.15)'],
        'accompagnatore' => ['label' => 'Accompagnatore',  'colore' => '#4caf82', 'bg' => 'rgba(76,175,130,.15)'],
        'sostegno'       => ['label' => 'Sostegno',        'colore' => '#6495ed', 'bg' => 'rgba(100,149,237,.15)'],
];

$stati_colori = [
        'pianificato' => '#8a9bb5',
        'confermato'  => '#4caf82',
        'concluso'    => '#c9a84c',
        'annullato'   => '#e05c5c',
];
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dettaglio Viaggio — Gestionale Gite</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Instrument+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
        :root{--blu:#0a1628;--blu-mid:#112240;--blu-card:#0d1f3c;--oro:#c9a84c;--oro-light:#e8c97a;--bianco:#f0ede6;--grigio:#8a9bb5;--verde:#4caf82;--rosso:#e05c5c;--sidebar-w:260px}
        html,body{height:100%;background:var(--blu);color:var(--bianco);font-family:'Instrument Sans',sans-serif}
        .layout{display:flex;min-height:100vh}
        .sidebar{width:var(--sidebar-w);background:var(--blu-mid);border-right:1px solid rgba(201,168,76,.1);display:flex;flex-direction:column;position:fixed;top:0;left:0;bottom:0;z-index:100}
        .sidebar-logo{padding:28px 24px;border-bottom:1px solid rgba(201,168,76,.1);display:flex;align-items:center;gap:12px}
        .sidebar-logo-icon{width:38px;height:38px;background:rgba(201,168,76,.15);border:1px solid rgba(201,168,76,.3);border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:18px}
        .sidebar-logo-text{font-family:'Instrument Serif',serif;font-size:1rem;line-height:1.2}
        .sidebar-logo-text span{display:block;font-family:'Instrument Sans',sans-serif;font-size:.65rem;color:var(--grigio);letter-spacing:.12em;text-transform:uppercase;font-weight:300}
        .sidebar-nav{padding:20px 12px;flex:1}
        .nav-section{margin-bottom:28px}
        .nav-section-label{font-size:.65rem;letter-spacing:.15em;text-transform:uppercase;color:var(--grigio);padding:0 12px;margin-bottom:8px;opacity:.7}
        .nav-link{display:flex;align-items:center;gap:12px;padding:10px 12px;border-radius:8px;color:var(--grigio);text-decoration:none;font-size:.875rem;transition:all .2s;margin-bottom:2px}
        .nav-link:hover{background:rgba(201,168,76,.08);color:var(--bianco)}
        .nav-link.attivo{background:rgba(201,168,76,.12);color:var(--oro)}
        .nav-link .icona{width:20px;text-align:center}
        .sidebar-footer{padding:16px 12px;border-top:1px solid rgba(201,168,76,.1)}
        .utente-card{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:8px;background:rgba(255,255,255,.03)}
        .utente-avatar{width:34px;height:34px;background:rgba(201,168,76,.2);border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.8rem;font-weight:600;color:var(--oro);flex-shrink:0}
        .utente-info{flex:1;min-width:0}
        .utente-nome{font-size:.8rem;font-weight:500;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .utente-email{font-size:.7rem;color:var(--grigio);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .btn-logout{background:none;border:none;color:var(--grigio);cursor:pointer;font-size:1rem;padding:4px;transition:color .2s}
        .btn-logout:hover{color:var(--rosso)}
        .main{margin-left:var(--sidebar-w);flex:1}
        .topbar{padding:24px 36px;border-bottom:1px solid rgba(201,168,76,.08);display:flex;align-items:center;gap:16px}
        .topbar h1{font-family:'Instrument Serif',serif;font-size:1.6rem;font-weight:400}
        .topbar p{font-size:.85rem;color:var(--grigio);margin-top:2px}
        .contenuto{padding:32px 36px}
        .btn{padding:9px 20px;border-radius:8px;font-family:'Instrument Sans',sans-serif;font-size:.85rem;font-weight:500;cursor:pointer;transition:all .2s;text-decoration:none;display:inline-flex;align-items:center;gap:8px;border:none}
        .btn-primary{background:var(--oro);color:var(--blu)}
        .btn-primary:hover{background:var(--oro-light);transform:translateY(-1px)}
        .btn-outline{background:transparent;color:var(--grigio);border:1px solid rgba(138,155,181,.3)}
        .btn-outline:hover{border-color:var(--oro);color:var(--oro)}
        .btn-sm{padding:5px 12px;font-size:.78rem}
        .btn-danger{background:rgba(224,92,92,.15);color:var(--rosso);border:1px solid rgba(224,92,92,.2)}
        .btn-danger:hover{background:rgba(224,92,92,.25)}
        .messaggio{padding:12px 18px;border-radius:10px;font-size:.875rem;margin-bottom:24px;display:flex;align-items:center;gap:10px}
        .messaggio-ok{background:rgba(76,175,130,.1);border:1px solid rgba(76,175,130,.3);color:#4caf82}
        .messaggio-err{background:rgba(224,92,92,.1);border:1px solid rgba(224,92,92,.3);color:#f08080}
        .badge{padding:4px 12px;border-radius:20px;font-size:.72rem;font-weight:500}

        /* HEADER VIAGGIO */
        .viaggio-header{background:var(--blu-card);border:1px solid rgba(201,168,76,.15);border-radius:16px;padding:28px;margin-bottom:32px;position:relative;overflow:hidden}
        .viaggio-header::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;background:linear-gradient(90deg,var(--oro),transparent)}
        .viaggio-header-top{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:20px;gap:16px}
        .viaggio-titolo{font-family:'Instrument Serif',serif;font-size:1.8rem;font-weight:400;margin-bottom:6px}
        .viaggio-codice{font-size:.8rem;color:var(--grigio);font-family:monospace;background:rgba(255,255,255,.05);padding:3px 10px;border-radius:6px}
        .viaggio-stats{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:16px}
        .stat{background:rgba(255,255,255,.03);border-radius:10px;padding:14px 16px}
        .stat label{display:block;font-size:.68rem;text-transform:uppercase;letter-spacing:.1em;color:var(--grigio);margin-bottom:5px}
        .stat span{font-size:1.1rem;font-weight:500;color:var(--bianco)}

        /* GRIGLIA 2 COLONNE */
        .two-col{display:grid;grid-template-columns:1fr 1fr;gap:24px}
        @media(max-width:900px){.two-col{grid-template-columns:1fr}}

        /* SEZIONE */
        .sezione{background:var(--blu-card);border:1px solid rgba(201,168,76,.1);border-radius:12px;overflow:hidden}
        .sezione-header{padding:16px 20px;border-bottom:1px solid rgba(255,255,255,.05);display:flex;align-items:center;justify-content:space-between}
        .sezione-header h3{font-family:'Instrument Serif',serif;font-size:1.05rem;font-weight:400}
        .sezione-body{padding:0}

        .riga-item{display:flex;align-items:center;padding:12px 20px;border-bottom:1px solid rgba(255,255,255,.04);gap:12px;transition:background .15s}
        .riga-item:last-child{border-bottom:none}
        .riga-item:hover{background:rgba(255,255,255,.02)}
        .riga-info{flex:1;min-width:0}
        .riga-nome{font-size:.875rem;font-weight:500;margin-bottom:2px}
        .riga-sub{font-size:.75rem;color:var(--grigio)}
        .classe-badge{width:42px;height:42px;background:rgba(201,168,76,.12);border-radius:8px;display:flex;align-items:center;justify-content:center;font-family:'Instrument Serif',serif;font-size:1.1rem;color:var(--oro);flex-shrink:0}

        /* FORM INLINE */
        .sezione-form{padding:14px 20px;border-top:1px solid rgba(201,168,76,.1);background:rgba(201,168,76,.04);display:flex;gap:8px;flex-wrap:wrap;align-items:center}
        .form-select-sm{background:rgba(255,255,255,.06);border:1px solid rgba(201,168,76,.2);border-radius:8px;padding:7px 12px;font-size:.82rem;font-family:'Instrument Sans',sans-serif;color:var(--bianco);outline:none;flex:1;min-width:160px}
        .form-select-sm:focus{border-color:var(--oro)}
        .form-select-sm option{background:var(--blu-mid)}

        /* PROGRAMMA */
        .programma{background:var(--blu-card);border:1px solid rgba(201,168,76,.1);border-radius:12px;padding:24px;margin-top:24px}
        .programma h3{font-family:'Instrument Serif',serif;font-size:1.05rem;font-weight:400;margin-bottom:12px;color:var(--oro)}
        .programma p{font-size:.875rem;color:var(--grigio);line-height:1.7}

        .vuoto-sezione{padding:28px 20px;text-align:center;color:var(--grigio);font-size:.85rem;font-style:italic}

        @keyframes slideUp{from{opacity:0;transform:translateY(30px)}to{opacity:1;transform:translateY(0)}}
    </style>
</head>
<body>
<div class="layout">
    <aside class="sidebar">
        <div class="sidebar-logo">

            <img src="assets/logo_levi.png" alt="Istituto Primo Levi" style="height:48px;width:auto;object-fit:contain;filter:brightness(1.1)">
        </div>
        <nav class="sidebar-nav">
            <div class="nav-section">
                <div class="nav-section-label">Principale</div>
                <a href="dashboard.php" class="nav-link"><span class="icona">📊</span> Dashboard</a>
                <a href="proposte.php" class="nav-link"><span class="icona">📋</span> Proposte</a>
                <a href="adesioni.php" class="nav-link"><span class="icona">✋</span> Adesioni</a>
                <a href="viaggi.php" class="nav-link attivo"><span class="icona">✈️</span> Viaggi</a>
            </div>
            <?php if (isAdmin()): ?>
                <div class="nav-section">
                    <div class="nav-section-label">Gestione</div>
                    <a href="classi.php" class="nav-link"><span class="icona">🏫</span> Classi</a>
                    <a href="utenti.php" class="nav-link"><span class="icona">👥</span> Utenti</a>
                    <a href="mezzi.php" class="nav-link"><span class="icona">🚌</span> Mezzi di trasporto</a>
                </div>
            <?php endif; ?>
        </nav>
        <div class="sidebar-footer">
            <div class="utente-card">
                <div class="utente-avatar"><?= strtoupper(substr($utente['nome'],0,1).substr($utente['cognome'],0,1)) ?></div>
                <div class="utente-info">
                    <div class="utente-nome"><?= htmlspecialchars($utente['nome'].' '.$utente['cognome']) ?></div>
                    <div class="utente-email"><?= htmlspecialchars($utente['email']) ?></div>
                </div>
                <a href="logout.php" class="btn-logout">↩</a>
            </div>
        </div>
    </aside>

    <main class="main">
        <div class="topbar">
            <a href="viaggi.php" class="btn btn-outline btn-sm">← Viaggi</a>
            <div>
                <h1>Dettaglio viaggio</h1>
                <p><?= htmlspecialchars($viaggio['codice_pratica']) ?></p>
            </div>
        </div>

        <div class="contenuto">
            <?php if ($successo): ?>
                <div class="messaggio messaggio-ok">✓ <?= htmlspecialchars($successo) ?></div>
            <?php endif; ?>
            <?php if ($errore): ?>
                <div class="messaggio messaggio-err">⚠ <?= htmlspecialchars($errore) ?></div>
            <?php endif; ?>

            <!-- HEADER VIAGGIO -->
            <div class="viaggio-header">
                <div class="viaggio-header-top">
                    <div>
                        <div class="viaggio-titolo"><?= htmlspecialchars($viaggio['titolo'] ?? $viaggio['codice_pratica']) ?></div>
                        <span class="viaggio-codice"><?= htmlspecialchars($viaggio['codice_pratica']) ?></span>
                    </div>
                    <span class="badge" style="background:<?= $stati_colori[$viaggio['stato_viaggio']] ?>22;color:<?= $stati_colori[$viaggio['stato_viaggio']] ?>;flex-shrink:0">
                        <?= ucfirst($viaggio['stato_viaggio']) ?>
                    </span>
                </div>
                <div class="viaggio-stats">
                    <div class="stat">
                        <label>Destinazione</label>
                        <span>📍 <?= htmlspecialchars($viaggio['destinazione'] ?? '—') ?></span>
                    </div>
                    <?php if ($viaggio['data_part_reale']): ?>
                        <div class="stat">
                            <label>Partenza</label>
                            <span>📅 <?= date('d/m/Y', strtotime($viaggio['data_part_reale'])) ?></span>
                        </div>
                        <div class="stat">
                            <label>Ritorno</label>
                            <span>📅 <?= $viaggio['data_rit_reale'] ? date('d/m/Y', strtotime($viaggio['data_rit_reale'])) : '—' ?></span>
                        </div>
                    <?php endif; ?>
                    <div class="stat">
                        <label>Costo definitivo</label>
                        <span>💰 €<?= number_format($viaggio['costo_definitivo'], 2) ?></span>
                    </div>
                    <?php if ($viaggio['agenzia_viaggi']): ?>
                        <div class="stat">
                            <label>Agenzia</label>
                            <span>🏢 <?= htmlspecialchars($viaggio['agenzia_viaggi']) ?></span>
                        </div>
                    <?php endif; ?>
                    <div class="stat">
                        <label>Classi</label>
                        <span>🏫 <?= count($classi_viaggio) ?></span>
                    </div>
                    <div class="stat">
                        <label>Docenti</label>
                        <span>👤 <?= count($docenti_confermati) ?></span>
                    </div>
                </div>
            </div>

            <!-- GRIGLIA CLASSI + DOCENTI -->
            <?php if (isCoordinatore()): ?>
                <div style="background:rgba(138,155,181,.08);border:1px solid rgba(138,155,181,.2);border-radius:10px;padding:12px 18px;margin-bottom:20px;font-size:.85rem;color:var(--grigio);display:flex;align-items:center;gap:10px">
                    👁 <strong>Modalità sola lettura</strong> — puoi visualizzare i dettagli del viaggio ma non modificarli.
                </div>
            <?php endif; ?>
            <div class="two-col">

                <!-- CLASSI -->
                <div class="sezione">
                    <div class="sezione-header">
                        <h3>🏫 Classi partecipanti (<?= count($classi_viaggio) ?>)</h3>
                    </div>
                    <div class="sezione-body">
                        <?php if (empty($classi_viaggio)): ?>
                            <div class="vuoto-sezione">Nessuna classe aggiunta</div>
                        <?php else: ?>
                            <?php foreach ($classi_viaggio as $c): ?>
                                <div class="riga-item">
                                    <div class="classe-badge"><?= $c['anno_corso'] ?><?= htmlspecialchars($c['sezione']) ?></div>
                                    <div class="riga-info">
                                        <div class="riga-nome">Classe <?= $c['anno_corso'] ?><?= htmlspecialchars($c['sezione']) ?></div>
                                        <div class="riga-sub"><?= htmlspecialchars($c['anno_scolastico']) ?><?php if ($c['nome_tipo']): ?> · <?= htmlspecialchars($c['nome_tipo']) ?><?php endif; ?><?php if ($c['num_alunni']): ?> · <?= $c['num_alunni'] ?> alunni<?php endif; ?></div>
                                    </div>
                                    <?php if (isAdmin() && $viaggio['stato_viaggio'] !== 'concluso'): ?>
                                        <form method="POST" onsubmit="return confirm('Rimuovere questa classe?')">
                                            <input type="hidden" name="azione" value="rimuovi_classe">
                                            <input type="hidden" name="id_classe" value="<?= $c['id_classe'] ?>">
                                            <button class="btn btn-sm btn-danger">🗑</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <?php if (isAdmin() && !empty($classi_disponibili) && $viaggio['stato_viaggio'] !== 'concluso'): ?>
                        <form method="POST" class="sezione-form">
                            <input type="hidden" name="azione" value="aggiungi_classe">
                            <select name="id_classe" class="form-select-sm" required>
                                <option value="">— Aggiungi classe —</option>
                                <?php foreach ($classi_disponibili as $c): ?>
                                    <option value="<?= $c['id_classe'] ?>"><?= $c['anno_corso'] ?><?= htmlspecialchars($c['sezione']) ?><?= !empty($c['nome_tipo']) ? ' '.htmlspecialchars($c['nome_tipo']) : '' ?> (<?= htmlspecialchars($c['anno_scolastico']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-sm btn-primary">+ Aggiungi</button>
                        </form>
                    <?php endif; ?>
                </div>

                <!-- DOCENTI CONFERMATI — nascosto per i docenti -->
                <?php if (!isDocente()): ?>
                <div class="sezione">
                    <div class="sezione-header">
                        <h3>👤 Docenti confermati (<?= count($docenti_confermati) ?>)</h3>
                    </div>
                    <div class="sezione-body">
                        <?php if (empty($docenti_confermati)): ?>
                            <div class="vuoto-sezione">Nessun docente confermato</div>
                        <?php else: ?>
                            <?php foreach ($docenti_confermati as $d):
                                $rc = $ruoli_gita[$d['ruolo_gita']] ?? $ruoli_gita['accompagnatore'];
                                ?>
                                <div class="riga-item">
                                    <div style="width:38px;height:38px;border-radius:50%;background:<?= $rc['bg'] ?>;color:<?= $rc['colore'] ?>;display:flex;align-items:center;justify-content:center;font-size:.85rem;font-weight:600;flex-shrink:0">
                                        <?= strtoupper(substr($d['nome'],0,1).substr($d['cognome'],0,1)) ?>
                                    </div>
                                    <div class="riga-info">
                                        <div class="riga-nome"><?= htmlspecialchars($d['cognome'].' '.$d['nome']) ?></div>
                                        <div class="riga-sub">
                                            <span class="badge" style="background:<?= $rc['bg'] ?>;color:<?= $rc['colore'] ?>"><?= $rc['label'] ?></span>
                                            <?php if ($d['note']): ?> · <?= htmlspecialchars($d['note']) ?><?php endif; ?>
                                        </div>
                                    </div>
                                    <?php if (isAdmin() && $viaggio['stato_viaggio'] !== 'concluso'): ?>
                                        <form method="POST" onsubmit="return confirm('Rimuovere questo docente?')">
                                            <input type="hidden" name="azione" value="rimuovi_docente">
                                            <input type="hidden" name="id_doc" value="<?= $d['id'] ?>">
                                            <button class="btn btn-sm btn-danger">🗑</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <?php if (isAdmin() && !empty($docenti_disponibili) && $viaggio['stato_viaggio'] !== 'concluso'): ?>
                        <form method="POST" class="sezione-form">
                            <input type="hidden" name="azione" value="aggiungi_docente">
                            <select name="id_utente_doc" class="form-select-sm" required>
                                <option value="">— Scegli docente —</option>
                                <?php
                                $separatore_fatto = false;
                                foreach ($docenti_disponibili as $d):
                                    // Separatore visivo tra docenti della classe e gli altri
                                    if (!$separatore_fatto && !empty($id_classi_nel_viaggio) && ($d['priorita'] ?? 0) == 0):
                                        $separatore_fatto = true;
                                        ?>
                                        <option disabled>── Altri docenti ──</option>
                                    <?php endif; ?>
                                    <option value="<?= $d['id_utente'] ?>">
                                        <?= htmlspecialchars($d['cognome'].' '.$d['nome']) ?>
                                        <?= (!empty($id_classi_nel_viaggio) && ($d['priorita'] ?? 0) == 1) ? ' ★' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <select name="ruolo_gita" class="form-select-sm" style="flex:0;min-width:140px">
                                <option value="accompagnatore">Accompagnatore</option>
                                <option value="referente">Referente</option>
                                <option value="sostegno">Sostegno</option>
                            </select>
                            <input type="text" name="note_doc" class="form-select-sm" style="flex:0;min-width:130px" placeholder="Note (opz.)">
                            <button type="submit" class="btn btn-sm btn-primary">+ Aggiungi</button>
                        </form>
                    <?php endif; ?>
                </div>
                <?php endif; // !isDocente() ?>
            </div>

            <!-- PROGRAMMA -->
            <?php if (!empty($viaggio['programma_dettagliato'])): ?>
                <div class="programma">
                    <h3>📋 Programma dettagliato</h3>
                    <p><?= nl2br(htmlspecialchars($viaggio['programma_dettagliato'])) ?></p>
                </div>
            <?php endif; ?>

            <?php if (!empty($viaggio['nota_admin'])): ?>
                <div class="programma" style="margin-top:16px;border-color:rgba(224,92,92,.2)">
                    <h3 style="color:var(--rosso)">⚠ Note admin</h3>
                    <p><?= nl2br(htmlspecialchars($viaggio['nota_admin'])) ?></p>
                </div>
            <?php endif; ?>
        </div>
    </main>
</div>
</body>
</html>