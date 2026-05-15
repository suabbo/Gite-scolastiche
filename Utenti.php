<?php
session_start();
if (!isset($_SESSION['utente'])) { header('Location: login.php'); exit; }
require_once __DIR__ . '/autoload.php';
require_once __DIR__ . '/auth.php';

requireRuolo(RUOLO_ADMIN);

$utente   = $_SESSION['utente'];
$ruolo    = getRuolo();
$errore   = '';
$successo = '';
$db       = Database::getInstance();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['azione'])) {

    // ELIMINA UTENTE
    if ($_POST['azione'] === 'elimina') {
        $id = (int)$_POST['id_utente'];
        if ($id === (int)$utente['id_utente']) {
            $errore = 'Non puoi eliminare il tuo stesso account!';
        } else {
            try {
                $db->prepare("DELETE FROM utente WHERE id_utente = ?")->execute([$id]);
                $successo = 'Utente eliminato con successo.';
            } catch (Exception $e) {
                $errore = 'Impossibile eliminare: l\'utente ha dati collegati.';
            }
        }
    }

    // CAMBIA RUOLO
    if ($_POST['azione'] === 'cambia_ruolo') {
        $id        = (int)$_POST['id_utente'];
        $nuovo_ruolo = (int)$_POST['nuovo_ruolo'];
        if ($id === (int)$utente['id_utente']) {
            $errore = 'Non puoi cambiare il tuo stesso ruolo!';
        } elseif (in_array($nuovo_ruolo, [1,2,3])) {
            $db->prepare("UPDATE utente SET id_ruolo = ? WHERE id_utente = ?")->execute([$nuovo_ruolo, $id]);
            $nomi = [1=>'Amministratore', 2=>'Coordinatore', 3=>'Docente'];
            $successo = 'Ruolo aggiornato a ' . $nomi[$nuovo_ruolo] . '!';
        }
    }

    // TOGGLE ATTIVO/DISATTIVO
    if ($_POST['azione'] === 'toggle_stato') {
        $id = (int)$_POST['id_utente'];
        if ($id === (int)$utente['id_utente']) {
            $errore = 'Non puoi disattivare il tuo stesso account!';
        } else {
            $nuovo_stato = (int)$_POST['nuovo_stato'];
            $db->prepare("UPDATE utente SET stato_attivo = ? WHERE id_utente = ?")->execute([$nuovo_stato, $id]);
            $successo = $nuovo_stato ? 'Utente riattivato.' : 'Utente disattivato.';
        }
    }

    // CREA NUOVO UTENTE
    if ($_POST['azione'] === 'crea') {
        $nome     = trim($_POST['nome'] ?? '');
        $cognome  = trim($_POST['cognome'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $id_ruolo = (int)($_POST['id_ruolo'] ?? 3);
        if (!$nome || !$cognome || !$email || !$password) {
            $errore = 'Tutti i campi sono obbligatori.';
        } else {
            try {
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $db->prepare(
                        "INSERT INTO utente (nome, cognome, email, password_hash, id_ruolo, stato_attivo, data_creazione)
                     VALUES (?,?,?,?,?,1,NOW())"
                )->execute([$nome, $cognome, $email, $hash, $id_ruolo]);
                $successo = "Utente {$nome} {$cognome} creato!";
            } catch (Exception $e) {
                $errore = 'Email già esistente.';
            }
        }
    }
}

// ── DATI ──
$filtro_ruolo = $_GET['ruolo'] ?? '';
if ($filtro_ruolo) {
    $stmt = $db->prepare(
            "SELECT u.*, r.nome_ruolo FROM utente u
         JOIN ruolo r ON u.id_ruolo = r.id_ruolo
         WHERE u.id_ruolo = ? ORDER BY u.cognome, u.nome"
    );
    $stmt->execute([$filtro_ruolo]);
} else {
    $stmt = $db->query(
            "SELECT u.*, r.nome_ruolo FROM utente u
         JOIN ruolo r ON u.id_ruolo = r.id_ruolo
         ORDER BY u.cognome, u.nome"
    );
}
$lista_utenti = $stmt->fetchAll();

$contatori = $db->query(
        "SELECT r.id_ruolo, r.nome_ruolo, COUNT(u.id_utente) as tot
     FROM ruolo r LEFT JOIN utente u ON r.id_ruolo = u.id_ruolo
     GROUP BY r.id_ruolo, r.nome_ruolo ORDER BY r.id_ruolo"
)->fetchAll();

$pagina_attiva      = 'utenti';
$titolo_pagina      = 'Utenti';
$sottotitolo_pagina = 'Gestione utenti del sistema';
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Utenti — Gestionale Gite</title>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Instrument+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
        :root{--blu:#0a1628;--blu-mid:#112240;--blu-card:#0d1f3c;--oro:#c9a84c;--oro-light:#e8c97a;--bianco:#f0ede6;--grigio:#8a9bb5;--verde:#4caf82;--rosso:#e05c5c;--sidebar-w:260px}
        html,body{height:100%;background:var(--blu);color:var(--bianco);font-family:'Instrument Sans',sans-serif}
        .filtri{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
        .filtro-btn{padding:6px 14px;border-radius:20px;font-size:.8rem;text-decoration:none;border:1px solid rgba(201,168,76,.2);color:var(--grigio);transition:all .2s}
        .filtro-btn:hover,.filtro-btn.attivo{background:rgba(201,168,76,.12);color:var(--oro);border-color:var(--oro)}
        .tabella-wrap{background:var(--blu-card);border:1px solid rgba(201,168,76,.1);border-radius:12px;overflow:hidden}
        table{width:100%;border-collapse:collapse}
        th{padding:12px 16px;font-size:.72rem;text-transform:uppercase;color:var(--grigio);border-bottom:1px solid rgba(255,255,255,.06);text-align:left;font-weight:500}
        td{padding:10px 16px;font-size:.85rem;border-bottom:1px solid rgba(255,255,255,.04);vertical-align:middle}
        tr:last-child td{border-bottom:none}
        tr:hover td{background:rgba(255,255,255,.02)}
        .badge-ruolo{padding:3px 10px;border-radius:12px;font-size:.7rem;font-weight:500}
        .td-azioni{display:flex;gap:6px;flex-wrap:wrap;align-items:center}
        .stats-row{display:flex;gap:14px;margin-bottom:24px;flex-wrap:wrap}
        .stat-mini{background:var(--blu-card);border:1px solid rgba(201,168,76,.1);border-radius:10px;padding:14px 18px;min-width:110px}
        .stat-mini-num{font-family:'Instrument Serif',serif;font-size:1.6rem;line-height:1}
        .stat-mini-label{font-size:.72rem;color:var(--grigio);margin-top:3px}
        .cerca-wrap{position:relative;margin-bottom:16px}
        .cerca-input{width:100%;background:rgba(255,255,255,.04);border:1px solid rgba(201,168,76,.2);border-radius:8px;padding:10px 16px 10px 40px;font-size:.9rem;font-family:'Instrument Sans',sans-serif;color:var(--bianco);outline:none;transition:border-color .2s}
        .cerca-input:focus{border-color:var(--oro)}
        .cerca-input::placeholder{color:rgba(138,155,181,.4)}
        .cerca-icon{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:var(--grigio)}

        /* Select ruolo inline */
        .ruolo-select{background:transparent;border:1px solid rgba(201,168,76,.2);border-radius:6px;padding:4px 8px;font-size:.78rem;font-family:'Instrument Sans',sans-serif;color:var(--bianco);cursor:pointer;outline:none;transition:border-color .2s}
        .ruolo-select:hover{border-color:var(--oro)}
        .ruolo-select:focus{border-color:var(--oro)}
        .ruolo-select option{background:var(--blu-mid)}

        /* MODAL */
        .modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,.7);z-index:200;display:flex;align-items:center;justify-content:center;padding:20px;backdrop-filter:blur(4px)}
        .modal{background:var(--blu-mid);border:1px solid rgba(201,168,76,.2);border-radius:16px;width:100%;max-width:480px;max-height:90vh;overflow-y:auto;animation:slideUp .3s ease}
        .modal-header{padding:24px 28px;border-bottom:1px solid rgba(201,168,76,.1);display:flex;align-items:center;justify-content:space-between}
        .modal-header h2{font-family:'Instrument Serif',serif;font-size:1.3rem;font-weight:400}
        .modal-close{background:none;border:none;color:var(--grigio);font-size:1.4rem;cursor:pointer}
        .modal-body{padding:28px}
        .modal-footer{padding:20px 28px;border-top:1px solid rgba(201,168,76,.1);display:flex;justify-content:flex-end;gap:12px}
        .form-gruppo{margin-bottom:18px}
        .form-label{display:block;font-size:.75rem;letter-spacing:.1em;text-transform:uppercase;color:var(--grigio);margin-bottom:8px}
        .form-input,.form-select{width:100%;background:rgba(255,255,255,.04);border:1px solid rgba(201,168,76,.2);border-radius:8px;padding:11px 14px;font-size:.9rem;font-family:'Instrument Sans',sans-serif;color:var(--bianco);outline:none;transition:border-color .2s}
        .form-input:focus,.form-select:focus{border-color:var(--oro)}
        .form-input::placeholder{color:rgba(138,155,181,.4)}
        .form-select option{background:var(--blu-mid)}
        .form-row{display:grid;grid-template-columns:1fr 1fr;gap:16px}
        .info-box{background:rgba(201,168,76,.06);border:1px solid rgba(201,168,76,.15);border-radius:8px;padding:10px 14px;font-size:.8rem;color:var(--oro-light);margin-bottom:20px}
        @keyframes slideUp{from{opacity:0;transform:translateY(30px)}to{opacity:1;transform:translateY(0)}}
    </style>
</head>
<body>
<?php require_once __DIR__ . '/sidebar.php'; ?>

<div class="contenuto">
    <?php if ($successo): ?><div class="messaggio messaggio-ok">✓ <?= htmlspecialchars($successo) ?></div><?php endif; ?>
    <?php if ($errore): ?><div class="messaggio messaggio-err">⚠ <?= htmlspecialchars($errore) ?></div><?php endif; ?>

    <!-- STATISTICHE -->
    <div class="stats-row">
        <div class="stat-mini">
            <div class="stat-mini-num"><?= count($lista_utenti) ?></div>
            <div class="stat-mini-label">Totale</div>
        </div>
        <?php foreach ($contatori as $c):
            $col = match((int)$c['id_ruolo']) { 1=>'#c9a84c', 2=>'#4caf82', 3=>'#6495ed', default=>'#8a9bb5' };
            ?>
            <div class="stat-mini" style="border-color:<?= $col ?>33">
                <div class="stat-mini-num" style="color:<?= $col ?>"><?= $c['tot'] ?></div>
                <div class="stat-mini-label"><?= htmlspecialchars($c['nome_ruolo']) ?></div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- BARRA AZIONI -->
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;flex-wrap:wrap;gap:12px">
        <div class="filtri">
            <a href="utenti.php" class="filtro-btn <?= !$filtro_ruolo?'attivo':'' ?>">Tutti</a>
            <a href="utenti.php?ruolo=1" class="filtro-btn <?= $filtro_ruolo==='1'?'attivo':'' ?>">Amministratori</a>
            <a href="utenti.php?ruolo=2" class="filtro-btn <?= $filtro_ruolo==='2'?'attivo':'' ?>">Coordinatori</a>
            <a href="utenti.php?ruolo=3" class="filtro-btn <?= $filtro_ruolo==='3'?'attivo':'' ?>">Docenti</a>
        </div>
        <button class="btn btn-primary" onclick="document.getElementById('modal-crea').style.display='flex'">+ Nuovo utente</button>
    </div>

    <!-- INFO BOX -->
    <div class="info-box">
        💡 Per permettere a un docente di creare proposte, cambia il suo ruolo in <strong>Coordinatore</strong> usando il menu a tendina nella colonna "Ruolo".
    </div>

    <!-- CERCA -->
    <div class="cerca-wrap">
        <span class="cerca-icon">🔍</span>
        <input type="text" class="cerca-input" placeholder="Cerca per nome, cognome o email..." oninput="filtraTabella(this.value)">
    </div>

    <!-- TABELLA -->
    <div class="tabella-wrap">
        <table>
            <thead>
            <tr>
                <th>Nome</th>
                <th>Email</th>
                <th>Ruolo</th>
                <th>Stato</th>
                <th>Azioni</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($lista_utenti as $u):
                $col_ruolo = match((int)$u['id_ruolo']) { 1=>'#c9a84c', 2=>'#4caf82', 3=>'#6495ed', default=>'#8a9bb5' };
                $e_me = ((int)$u['id_utente'] === (int)$utente['id_utente']);
                ?>
                <tr class="riga-utente" data-search="<?= strtolower($u['nome'].' '.$u['cognome'].' '.$u['email'].' '.$u['nome_ruolo']) ?>">
                    <td>
                        <div style="display:flex;align-items:center;gap:10px">
                            <div style="width:32px;height:32px;border-radius:50%;background:<?= $col_ruolo ?>22;color:<?= $col_ruolo ?>;display:flex;align-items:center;justify-content:center;font-size:.75rem;font-weight:600;flex-shrink:0">
                                <?= strtoupper(substr($u['nome'],0,1).substr($u['cognome'],0,1)) ?>
                            </div>
                            <div>
                                <div><?= htmlspecialchars($u['cognome'].' '.$u['nome']) ?></div>
                                <?php if ($e_me): ?><div style="font-size:.7rem;color:var(--oro)">(account corrente)</div><?php endif; ?>
                            </div>
                        </div>
                    </td>
                    <td style="color:var(--grigio);font-size:.82rem"><?= htmlspecialchars($u['email']) ?></td>
                    <td>
                        <?php if ($e_me): ?>
                            <!-- Non si può cambiare il proprio ruolo -->
                            <span class="badge-ruolo" style="background:<?= $col_ruolo ?>22;color:<?= $col_ruolo ?>">
                                <?= htmlspecialchars($u['nome_ruolo']) ?>
                            </span>
                        <?php else: ?>
                            <!-- Select per cambiare ruolo inline -->
                            <form method="POST" id="form-ruolo-<?= $u['id_utente'] ?>">
                                <input type="hidden" name="azione" value="cambia_ruolo">
                                <input type="hidden" name="id_utente" value="<?= $u['id_utente'] ?>">
                                <select name="nuovo_ruolo" class="ruolo-select"
                                        style="background:<?= $col_ruolo ?>11;border-color:<?= $col_ruolo ?>44;color:<?= $col_ruolo ?>"
                                        onchange="cambiaRuolo(this, <?= $u['id_utente'] ?>, '<?= htmlspecialchars($u['cognome'].' '.$u['nome']) ?>')">
                                    <option value="1" <?= $u['id_ruolo']==1?'selected':'' ?>>👑 Amministratore</option>
                                    <option value="2" <?= $u['id_ruolo']==2?'selected':'' ?>>🎓 Coordinatore</option>
                                    <option value="3" <?= $u['id_ruolo']==3?'selected':'' ?>>👤 Docente</option>
                                </select>
                            </form>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($u['stato_attivo']): ?>
                            <span style="color:var(--verde);font-size:.82rem">✓ Attivo</span>
                        <?php else: ?>
                            <span style="color:var(--rosso);font-size:.82rem">✗ Disattivo</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if (!$e_me): ?>
                            <div class="td-azioni">
                                <!-- TOGGLE ATTIVO -->
                                <form method="POST" style="display:inline">
                                    <input type="hidden" name="azione" value="toggle_stato">
                                    <input type="hidden" name="id_utente" value="<?= $u['id_utente'] ?>">
                                    <input type="hidden" name="nuovo_stato" value="<?= $u['stato_attivo'] ? 0 : 1 ?>">
                                    <button class="btn btn-sm btn-outline" title="<?= $u['stato_attivo']?'Disattiva':'Riattiva' ?>">
                                        <?= $u['stato_attivo'] ? '⏸' : '▶' ?>
                                    </button>
                                </form>
                                <!-- ELIMINA -->
                                <form method="POST" style="display:inline"
                                      onsubmit="return confirm('Eliminare <?= htmlspecialchars($u['cognome'].' '.$u['nome']) ?>?\nQuesta azione non può essere annullata.')">
                                    <input type="hidden" name="azione" value="elimina">
                                    <input type="hidden" name="id_utente" value="<?= $u['id_utente'] ?>">
                                    <button class="btn btn-sm btn-danger">🗑</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
</main>
</div>

<!-- MODAL CREA UTENTE -->
<div class="modal-overlay" id="modal-crea" style="display:none" onclick="if(event.target===this)this.style.display='none'">
    <div class="modal">
        <div class="modal-header">
            <h2>Nuovo utente</h2>
            <button class="modal-close" onclick="document.getElementById('modal-crea').style.display='none'">✕</button>
        </div>
        <form method="POST">
            <input type="hidden" name="azione" value="crea">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-gruppo">
                        <label class="form-label">Nome *</label>
                        <input class="form-input" type="text" name="nome" placeholder="Mario" required>
                    </div>
                    <div class="form-gruppo">
                        <label class="form-label">Cognome *</label>
                        <input class="form-input" type="text" name="cognome" placeholder="Rossi" required>
                    </div>
                </div>
                <div class="form-gruppo">
                    <label class="form-label">Email *</label>
                    <input class="form-input" type="email" name="email" placeholder="mario.rossi@istitutolevi.edu.it" required>
                </div>
                <div class="form-gruppo">
                    <label class="form-label">Password *</label>
                    <input class="form-input" type="password" name="password" placeholder="Minimo 8 caratteri" required>
                </div>
                <div class="form-gruppo">
                    <label class="form-label">Ruolo *</label>
                    <select class="form-select" name="id_ruolo">
                        <option value="3">👤 Docente</option>
                        <option value="2">🎓 Coordinatore</option>
                        <option value="1">👑 Amministratore</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="document.getElementById('modal-crea').style.display='none'">Annulla</button>
                <button type="submit" class="btn btn-primary">Crea utente →</button>
            </div>
        </form>
    </div>
</div>

<script>
    function filtraTabella(testo) {
        const t = testo.toLowerCase();
        document.querySelectorAll('.riga-utente').forEach(r => {
            r.style.display = r.dataset.search.includes(t) ? '' : 'none';
        });
    }

    function cambiaRuolo(select, id, nome) {
        const nomi = {1:'Amministratore', 2:'Coordinatore', 3:'Docente'};
        const nuovoRuolo = select.value;
        if (confirm(`Cambiare il ruolo di ${nome} in "${nomi[nuovoRuolo]}"?`)) {
            document.getElementById('form-ruolo-' + id).submit();
        } else {
            // Annullato: ripristina il valore precedente
            select.form.reset();
            location.reload();
        }
    }
</script>
</body>
</html>