<?php
// ============================================================
//
//  Mostra tutti i viaggi con filtri per stato.
//  ADMIN: può creare, cambiare stato ed eliminare viaggi.
//         Il workflow è: pianificato → confermato → concluso
//         oppure: pianificato/confermato → annullato
//  COORDINATORE/DOCENTE: solo visualizzazione + link dettaglio
//
//  Ogni viaggio è collegato opzionalmente a una proposta
//  tramite id_proposta (la proposta deve essere in stato 'chiusa').
// ============================================================
session_start();
if (!isset($_SESSION['utente'])) { header('Location: login.php'); exit; }
require_once __DIR__ . '/autoload.php';
require_once __DIR__ . '/auth.php';

$utente  = $_SESSION['utente'];
$ruolo   = getRuolo();
$errore  = '';
$successo = '';
$db = Database::getInstance();

// ── AZIONI (solo Admin) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['azione']) && isAdmin()) {

    if ($_POST['azione'] === 'crea') {
        $codice_pratica   = trim($_POST['codice_pratica'] ?? '');
        $id_proposta      = intval($_POST['id_proposta'] ?? 0) ?: null;
        $agenzia_viaggi   = trim($_POST['agenzia_viaggi'] ?? '');
        $costo_definitivo = floatval($_POST['costo_definitivo'] ?? 0);
        $data_part_reale  = $_POST['data_part_reale'] ?: null;
        $data_rit_reale   = $_POST['data_rit_reale'] ?: null;
        $destinazione_lib = trim($_POST['destinazione_libera'] ?? '') ?: null;

        if (empty($codice_pratica)) {
            $errore = 'Il codice pratica è obbligatorio.';
        } else {
            try {
                $db->prepare(
                        "INSERT INTO viaggio_programmato (id_proposta, codice_pratica, destinazione, stato_viaggio, agenzia_viaggi, costo_definitivo, data_part_reale, data_rit_reale)
                     VALUES (?,?,?,'pianificato',?,?,?,?)"
                )->execute([$id_proposta, $codice_pratica, $destinazione_lib, $agenzia_viaggi ?: null, $costo_definitivo, $data_part_reale, $data_rit_reale]);
                $successo = 'Viaggio creato con successo!';
            } catch (Exception $e) {
                $errore = 'Codice pratica già esistente.';
            }
        }
    }

    if ($_POST['azione'] === 'cambia_stato') {
        $id = (int)$_POST['id_viaggio'];
        $nuovo_stato = $_POST['nuovo_stato'];
        $stati_validi = ['pianificato','confermato','concluso','annullato'];
        if (in_array($nuovo_stato, $stati_validi)) {
            $db->prepare("UPDATE viaggio_programmato SET stato_viaggio=? WHERE id_viaggio=?")->execute([$nuovo_stato, $id]);
            $successo = 'Stato aggiornato!';
        }
    }

    if ($_POST['azione'] === 'elimina') {
        $db->prepare("DELETE FROM viaggio_programmato WHERE id_viaggio=?")->execute([(int)$_POST['id_viaggio']]);
        $successo = 'Viaggio eliminato.';
    }
}

// ── DATI ──
$filtro = $_GET['stato'] ?? '';
$sql_viaggi = "SELECT vp.*, COALESCE(vpr.titolo, vp.codice_pratica) as titolo, COALESCE(vp.destinazione, vpr.destinazione) as destinazione
               FROM viaggio_programmato vp
               LEFT JOIN viaggio_proposta vpr ON vp.id_proposta = vpr.id_proposta";

if (isAdmin()) {
    // Admin vede tutto
    if ($filtro) {
        $stmt = $db->prepare($sql_viaggi . " WHERE vp.stato_viaggio=? ORDER BY vp.data_part_reale DESC");
        $stmt->execute([$filtro]);
    } else {
        $stmt = $db->query($sql_viaggi . " ORDER BY vp.data_part_reale DESC");
    }
} elseif (isCoordinatore()) {
    // Coordinatore: solo viaggi in cui partecipa almeno una sua classe
    $stmt_cls_v = $db->prepare("SELECT id_classe FROM possiede WHERE id_utente=?");
    $stmt_cls_v->execute([$utente['id_utente']]);
    $mie_classi_ids_v = array_column($stmt_cls_v->fetchAll(), 'id_classe');

    if (!empty($mie_classi_ids_v)) {
        $ph_v = implode(',', array_fill(0, count($mie_classi_ids_v), '?'));
        $where_stato_v = $filtro ? " AND vp.stato_viaggio=?" : "";
        $params_v = array_merge($mie_classi_ids_v, $filtro ? [$filtro] : []);
        $stmt = $db->prepare(
            "$sql_viaggi
             WHERE vp.id_viaggio IN (SELECT pc.id_viaggio FROM parte_cipa pc WHERE pc.id_classe IN ($ph_v))
             $where_stato_v ORDER BY vp.data_part_reale DESC"
        );
        $stmt->execute($params_v);
    } else {
        $stmt = $db->prepare($sql_viaggi . " WHERE 1=0");
        $stmt->execute();
    }
} elseif (isDocente()) {
    // Docente: solo viaggi in cui partecipa almeno una sua classe
    $stmt_cls = $db->prepare("SELECT id_classe FROM possiede WHERE id_utente=?");
    $stmt_cls->execute([$utente['id_utente']]);
    $mie_classi_ids = array_column($stmt_cls->fetchAll(), 'id_classe');

    if (!empty($mie_classi_ids)) {
        $ph = implode(',', array_fill(0, count($mie_classi_ids), '?'));
        $where_stato = $filtro ? " AND vp.stato_viaggio=?" : "";
        $params = array_merge($mie_classi_ids, $filtro ? [$filtro] : []);
        $stmt = $db->prepare(
                "$sql_viaggi
             WHERE vp.id_viaggio IN (SELECT pc.id_viaggio FROM parte_cipa pc WHERE pc.id_classe IN ($ph))
             $where_stato ORDER BY vp.data_part_reale DESC"
        );
        $stmt->execute($params);
    } else {
        $stmt = $db->prepare($sql_viaggi . " WHERE 1=0");
        $stmt->execute();
    }
} else {
    $stmt = $db->prepare($sql_viaggi . " WHERE 1=0");
    $stmt->execute();
}
$viaggi = $stmt->fetchAll();

$proposte_chiuse = $db->query(
        "SELECT id_proposta, titolo, destinazione FROM viaggio_proposta WHERE stato='chiusa' ORDER BY titolo"
)->fetchAll();

$stati_colori = [
        'pianificato' => ['bg'=>'rgba(138,155,181,.15)','fg'=>'#8a9bb5'],
        'confermato'  => ['bg'=>'rgba(76,175,130,.15)', 'fg'=>'#4caf82'],
        'concluso'    => ['bg'=>'rgba(201,168,76,.15)', 'fg'=>'#c9a84c'],
        'annullato'   => ['bg'=>'rgba(224,92,92,.15)',  'fg'=>'#e05c5c'],
];

$transizioni_viaggio = [
        'pianificato' => ['confermato'=>'Conferma','annullato'=>'Annulla'],
        'confermato'  => ['concluso'=>'Segna concluso','annullato'=>'Annulla'],
        'concluso'    => [],
        'annullato'   => [],
];

$pagina_attiva      = 'viaggi';
$titolo_pagina      = 'Viaggi programmati';
$sottotitolo_pagina = count($viaggi) . ' viaggi trovati';
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Viaggi — Gestionale Gite</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Instrument+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        .filtri{display:flex;gap:10px;margin-bottom:24px;flex-wrap:wrap}
        .filtro-btn{padding:7px 16px;border-radius:20px;font-size:.8rem;text-decoration:none;border:1px solid rgba(201,168,76,.2);color:var(--grigio);transition:all .2s}
        .filtro-btn:hover,.filtro-btn.attivo{background:rgba(201,168,76,.12);color:var(--oro);border-color:var(--oro)}
        .tabella-wrap{background:var(--blu-card);border:1px solid rgba(201,168,76,.1);border-radius:12px;overflow:hidden}
        table{width:100%;border-collapse:collapse}
        thead{background:rgba(201,168,76,.06)}
        th{padding:14px 20px;font-size:.72rem;letter-spacing:.1em;text-transform:uppercase;color:var(--grigio);font-weight:500;text-align:left;border-bottom:1px solid rgba(201,168,76,.1)}
        td{padding:14px 20px;font-size:.875rem;border-bottom:1px solid rgba(255,255,255,.04);vertical-align:middle}
        tr:last-child td{border-bottom:none}
        tr:hover td{background:rgba(255,255,255,.02)}
        .td-titolo{font-weight:500;margin-bottom:3px}
        .td-sub{font-size:.75rem;color:var(--grigio)}
        .td-azioni{display:flex;gap:6px;flex-wrap:wrap}
        .badge{padding:4px 12px;border-radius:20px;font-size:.7rem;font-weight:500}
        .vuoto{text-align:center;padding:80px 20px;color:var(--grigio)}
        .vuoto-icona{font-size:3rem;margin-bottom:16px;opacity:.5}
        .modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,.7);z-index:200;display:flex;align-items:center;justify-content:center;padding:20px;backdrop-filter:blur(4px)}
        .modal{background:var(--blu-mid);border:1px solid rgba(201,168,76,.2);border-radius:16px;width:100%;max-width:600px;max-height:90vh;overflow-y:auto}
        .modal-header{padding:24px 28px;border-bottom:1px solid rgba(201,168,76,.1);display:flex;align-items:center;justify-content:space-between}
        .modal-header h2{font-family:'Instrument Serif',serif;font-size:1.3rem;font-weight:400}
        .modal-close{background:none;border:none;color:var(--grigio);font-size:1.4rem;cursor:pointer}
        .modal-body{padding:28px}
        .modal-footer{padding:20px 28px;border-top:1px solid rgba(201,168,76,.1);display:flex;justify-content:flex-end;gap:12px}
        .form-gruppo{margin-bottom:20px}
        .form-riga{display:grid;grid-template-columns:1fr 1fr;gap:16px}
        .form-label{display:block;font-size:.75rem;letter-spacing:.1em;text-transform:uppercase;color:var(--grigio);margin-bottom:8px}
        .form-input,.form-select{width:100%;background:rgba(255,255,255,.04);border:1px solid rgba(201,168,76,.2);border-radius:8px;padding:11px 14px;font-size:.9rem;font-family:'Instrument Sans',sans-serif;color:var(--bianco);outline:none;transition:border-color .2s}
        .form-input:focus,.form-select:focus{border-color:var(--oro)}
        .form-input::placeholder{color:rgba(138,155,181,.4)}
        .form-select option{background:var(--blu-mid)}
    </style>
</head>
<body>
<?php require_once __DIR__ . '/sidebar.php'; ?>

<div class="contenuto">
    <?php if ($successo): ?><div class="messaggio messaggio-ok">✓ <?= htmlspecialchars($successo) ?></div><?php endif; ?>
    <?php if ($errore): ?><div class="messaggio messaggio-err">⚠ <?= htmlspecialchars($errore) ?></div><?php endif; ?>

    <?php if (!isAdmin()): ?>
        <div class="readonly-notice">👁 Stai visualizzando in modalità sola lettura.</div>
    <?php endif; ?>

    <?php if (isAdmin()): ?>
        <div style="display:flex;justify-content:flex-end;margin-bottom:20px">
            <button class="btn btn-primary" onclick="document.getElementById('modal').style.display='flex'">+ Nuovo viaggio</button>
        </div>
    <?php endif; ?>

    <div class="filtri">
        <a href="viaggi.php" class="filtro-btn <?= !$filtro?'attivo':'' ?>">Tutti</a>
        <a href="viaggi.php?stato=pianificato" class="filtro-btn <?= $filtro==='pianificato'?'attivo':'' ?>">Pianificati</a>
        <a href="viaggi.php?stato=confermato" class="filtro-btn <?= $filtro==='confermato'?'attivo':'' ?>">Confermati</a>
        <a href="viaggi.php?stato=concluso" class="filtro-btn <?= $filtro==='concluso'?'attivo':'' ?>">Conclusi</a>
        <a href="viaggi.php?stato=annullato" class="filtro-btn <?= $filtro==='annullato'?'attivo':'' ?>">Annullati</a>
    </div>

    <?php if (empty($viaggi)): ?>
        <div class="vuoto">
            <div class="vuoto-icona">✈️</div>
            <p>Nessun viaggio programmato</p>
            <?php if (isAdmin()): ?>
                <button class="btn btn-primary" onclick="document.getElementById('modal').style.display='flex'">Crea il primo viaggio</button>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="tabella-wrap">
            <table>
                <thead>
                <tr>
                    <th>Viaggio</th><th>Date</th><th>Agenzia</th><th>Costo</th><th>Stato</th><th>Azioni</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($viaggi as $v): ?>
                    <tr>
                        <td>
                            <div class="td-titolo"><?= htmlspecialchars($v['titolo'] ?? $v['codice_pratica']) ?></div>
                            <div class="td-sub">📋 <?= htmlspecialchars($v['codice_pratica']) ?><?php if ($v['destinazione']): ?> · 📍 <?= htmlspecialchars($v['destinazione']) ?><?php endif; ?></div>
                        </td>
                        <td>
                            <?php if ($v['data_part_reale']): ?>
                                <div><?= date('d/m/Y',strtotime($v['data_part_reale'])) ?></div>
                                <div class="td-sub">→ <?= $v['data_rit_reale'] ? date('d/m/Y',strtotime($v['data_rit_reale'])) : '?' ?></div>
                            <?php else: ?><span class="td-sub">—</span><?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($v['agenzia_viaggi'] ?: '—') ?></td>
                        <td>€<?= number_format($v['costo_definitivo'],2) ?></td>
                        <td><span class="badge" style="background:<?= $stati_colori[$v['stato_viaggio']]['bg'] ?>;color:<?= $stati_colori[$v['stato_viaggio']]['fg'] ?>"><?= ucfirst($v['stato_viaggio']) ?></span></td>
                        <td>
                            <div class="td-azioni">
                                <a href="dettaglio_viaggio.php?id=<?= $v['id_viaggio'] ?>" class="btn btn-sm btn-outline">
                                    <?php if (isAdmin()): ?>
                                        <?= $v['stato_viaggio'] === 'concluso' ? '👁 Dettaglio' : '✏️ Modifica' ?>
                                    <?php else: ?>
                                        👁 Dettaglio
                                    <?php endif; ?>
                                </a>
                                <?php if (isAdmin()): ?>
                                    <?php foreach ($transizioni_viaggio[$v['stato_viaggio']] as $stato_target => $label): ?>
                                        <form method="POST" style="display:inline">
                                            <input type="hidden" name="azione" value="cambia_stato">
                                            <input type="hidden" name="id_viaggio" value="<?= $v['id_viaggio'] ?>">
                                            <input type="hidden" name="nuovo_stato" value="<?= $stato_target ?>">
                                            <button class="btn btn-sm <?= $stato_target==='annullato'?'btn-danger':'btn-verde' ?>"><?= $label ?></button>
                                        </form>
                                    <?php endforeach; ?>
                                    <form method="POST" style="display:inline" onsubmit="return confirm('Eliminare?')">
                                        <input type="hidden" name="azione" value="elimina">
                                        <input type="hidden" name="id_viaggio" value="<?= $v['id_viaggio'] ?>">
                                        <button class="btn btn-sm btn-danger">🗑</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
</main>
</div>

<?php if (isAdmin()): ?>
    <div class="modal-overlay" id="modal" style="display:none" onclick="if(event.target===this)this.style.display='none'">
        <div class="modal">
            <div class="modal-header">
                <h2>Nuovo viaggio programmato</h2>
                <button class="modal-close" onclick="document.getElementById('modal').style.display='none'">✕</button>
            </div>
            <form method="POST">
                <input type="hidden" name="azione" value="crea">
                <div class="modal-body">
                    <div class="form-gruppo">
                        <label class="form-label">Codice pratica *</label>
                        <input class="form-input" type="text" name="codice_pratica" placeholder="Es. PRATICA-2025-001" required>
                    </div>
                    <?php if (!empty($proposte_chiuse)): ?>
                        <div class="form-gruppo">
                            <label class="form-label">Proposta di riferimento</label>
                            <select class="form-select" name="id_proposta" id="sel-proposta" onchange="toggleDest()">
                                <option value="">— Nessuna (viaggio libero) —</option>
                                <?php foreach ($proposte_chiuse as $pr): ?>
                                    <option value="<?= $pr['id_proposta'] ?>"><?= htmlspecialchars($pr['titolo']) ?> — <?= htmlspecialchars($pr['destinazione']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div class="form-gruppo" id="campo-dest" <?= !empty($proposte_chiuse) ? 'style="display:none"' : '' ?>>
                        <label class="form-label">Destinazione *</label>
                        <input class="form-input" type="text" name="destinazione_libera" id="inp-dest-lib" placeholder="Es. Roma, Firenze...">
                    </div>
                    <div class="form-gruppo">
                        <label class="form-label">Agenzia viaggi</label>
                        <input class="form-input" type="text" name="agenzia_viaggi" placeholder="Es. Agenzia Roma Srl">
                    </div>
                    <div class="form-gruppo">
                        <label class="form-label">Costo definitivo (€)</label>
                        <input class="form-input" type="number" name="costo_definitivo" step="0.01" min="0" placeholder="0.00">
                    </div>
                    <div class="form-riga">
                        <div class="form-gruppo">
                            <label class="form-label">Data partenza</label>
                            <input class="form-input" type="date" name="data_part_reale">
                        </div>
                        <div class="form-gruppo">
                            <label class="form-label">Data ritorno</label>
                            <input class="form-input" type="date" name="data_rit_reale">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="document.getElementById('modal').style.display='none'">Annulla</button>
                    <button type="submit" class="btn btn-primary">Crea viaggio →</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>
</body>
<script>
    function toggleDest() {
        const sel = document.getElementById('sel-proposta');
        const campo = document.getElementById('campo-dest');
        const inp = document.getElementById('inp-dest-lib');
        if (!sel || !campo) return;
        const hasProposta = sel.value !== '';
        campo.style.display = hasProposta ? 'none' : '';
        if (inp) inp.required = !hasProposta;
    }
</script>
</html>