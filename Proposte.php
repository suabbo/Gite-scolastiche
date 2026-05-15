<?php
session_start();
if (!isset($_SESSION['utente'])) { header('Location: login.php'); exit; }
require_once __DIR__ . '/autoload.php';
require_once __DIR__ . '/auth.php';

$utente   = $_SESSION['utente'];
$ruolo    = getRuolo();
$errore   = '';
$successo = '';
$db       = Database::getInstance();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['azione'])) {

    // CREA PROPOSTA — Admin e Coordinatore
    if ($_POST['azione'] === 'crea' && (isAdmin() || isCoordinatore())) {
        $titolo    = trim($_POST['titolo'] ?? '');
        $dest      = trim($_POST['destinazione'] ?? '');
        $costo     = (float)($_POST['costo_previsto'] ?? 0);
        $data_p    = $_POST['data_part_prevista'] ?: null;
        $data_r    = $_POST['data_rit_prevista'] ?: null;
        $nota      = trim($_POST['nota_admin'] ?? '') ?: null;
        $programma = trim($_POST['programma_dettagliato'] ?? '') ?: null;
        $oggi      = date('Y-m-d');
        $classi_target = $_POST['classi_target'] ?? [];

        if (!$titolo || !$dest) {
            $errore = 'Titolo e destinazione sono obbligatori.';
        } elseif ($data_p && $data_p < $oggi) {
            $errore = 'La data di partenza non può essere nel passato.';
        } elseif ($data_r && $data_p && $data_r < $data_p) {
            $errore = 'La data di ritorno deve essere dopo la partenza.';
        } else {
            // Coordinatore crea in stato 'in_approvazione', admin crea in 'bozza'
            $stato_iniziale = isAdmin() ? 'bozza' : 'in_approvazione';
            $db->prepare(
                    "INSERT INTO viaggio_proposta (titolo, destinazione, costo_previsto, stato, data_part_prevista, data_rit_prevista, nota_admin, programma_dettagliato, id_utente)
                 VALUES (?,?,?,?,?,?,?,?,?)"
            )->execute([$titolo, $dest, $costo, $stato_iniziale, $data_p, $data_r, $nota, $programma, $utente['id_utente']]);
            $id_nuova = $db->lastInsertId();
            // Salva classi target e crea automaticamente adesione con 0 studenti
            foreach ($classi_target as $id_cls) {
                $db->prepare("INSERT IGNORE INTO target (id_proposta, id_classe) VALUES (?,?)")->execute([$id_nuova, (int)$id_cls]);
                $db->prepare("INSERT IGNORE INTO adesione_classe (id_utente, id_proposta, id_classe, numero_studenti_reali) VALUES (?,?,?,0)")->execute([$utente['id_utente'], $id_nuova, (int)$id_cls]);
            }
            $successo = isAdmin() ? 'Proposta creata con successo!' : 'Proposta inviata per approvazione!';
        }
    }

    // MODIFICA PROPOSTA — Admin su qualsiasi, Coordinatore solo proprie bozze/in_approvazione
    if ($_POST['azione'] === 'modifica' && (isAdmin() || isCoordinatore())) {
        $id_p      = (int)$_POST['id_proposta'];
        $titolo    = trim($_POST['titolo'] ?? '');
        $dest      = trim($_POST['destinazione'] ?? '');
        $costo     = (float)($_POST['costo_previsto'] ?? 0);
        $data_p    = $_POST['data_part_prevista'] ?: null;
        $data_r    = $_POST['data_rit_prevista'] ?: null;
        $nota      = trim($_POST['nota_admin'] ?? '') ?: null;
        $programma = trim($_POST['programma_dettagliato'] ?? '') ?: null;
        $classi_target = $_POST['classi_target'] ?? [];

        if (!$titolo || !$dest) {
            $errore = 'Titolo e destinazione sono obbligatori.';
        } else {
            if (isAdmin()) {
                $db->prepare("UPDATE viaggio_proposta SET titolo=?,destinazione=?,costo_previsto=?,data_part_prevista=?,data_rit_prevista=?,nota_admin=?,programma_dettagliato=? WHERE id_proposta=?")
                        ->execute([$titolo,$dest,$costo,$data_p,$data_r,$nota,$programma,$id_p]);
            } else {
                // Coordinatore: solo le proprie non ancora aperte/chiuse
                $db->prepare("UPDATE viaggio_proposta SET titolo=?,destinazione=?,costo_previsto=?,data_part_prevista=?,data_rit_prevista=?,programma_dettagliato=? WHERE id_proposta=? AND id_utente=? AND stato IN ('bozza','in_approvazione')")
                        ->execute([$titolo,$dest,$costo,$data_p,$data_r,$programma,$id_p,$utente['id_utente']]);
            }
            // Aggiorna classi target e sincronizza adesioni automatiche
            // Recupera le classi target precedenti
            $vecchie_target = $db->prepare("SELECT id_classe FROM target WHERE id_proposta=?");
            $vecchie_target->execute([$id_p]);
            $ids_vecchie = array_column($vecchie_target->fetchAll(), 'id_classe');
            $ids_nuove   = array_map('intval', $classi_target);

            // Classi rimosse dal target: rimuovi adesione automatica solo se ha 0 studenti e nessun accompagnatore
            foreach ($ids_vecchie as $id_cls_old) {
                if (!in_array($id_cls_old, $ids_nuove)) {
                    $db->prepare(
                        "DELETE FROM adesione_classe WHERE id_proposta=? AND id_classe=? AND numero_studenti_reali=0
                         AND id_adesione NOT IN (SELECT id_adesione FROM adesione_accompagnatori_suggeriti)"
                    )->execute([$id_p, $id_cls_old]);
                }
            }

            $db->prepare("DELETE FROM target WHERE id_proposta=?")->execute([$id_p]);
            foreach ($classi_target as $id_cls) {
                $id_cls = (int)$id_cls;
                $db->prepare("INSERT IGNORE INTO target (id_proposta, id_classe) VALUES (?,?)")->execute([$id_p, $id_cls]);
                // Controlla se esiste già un'adesione per questa classe in questa proposta
                $check = $db->prepare("SELECT COUNT(*) FROM adesione_classe WHERE id_proposta=? AND id_classe=?");
                $check->execute([$id_p, $id_cls]);
                if ((int)$check->fetchColumn() === 0) {
                    // Non esiste: inserisci con l'id_utente del creatore originale della proposta
                    $db->prepare(
                        "INSERT INTO adesione_classe (id_utente, id_proposta, id_classe, numero_studenti_reali)"
                        . " SELECT id_utente, ?, ?, 0 FROM viaggio_proposta WHERE id_proposta=?"
                    )->execute([$id_p, $id_cls, $id_p]);
                }
                // Se esiste già, non toccare nulla: i dati (studenti, note, ecc.) restano invariati
            }
            $successo = 'Proposta aggiornata!';
        }
    }

    // CAMBIA STATO — solo Admin (include in_approvazione → bozza/aperta)
    if ($_POST['azione'] === 'cambia_stato' && isAdmin()) {
        $id    = (int)$_POST['id_proposta'];
        $stato = $_POST['nuovo_stato'];
        if (in_array($stato, ['bozza','in_approvazione','aperta','chiusa','rifiutata'])) {
            if ($stato === 'rifiutata') {
                $nota_rifiuto = trim($_POST['nota_rifiuto'] ?? '') ?: null;
                $db->prepare("UPDATE viaggio_proposta SET stato='rifiutata', nota_rifiuto=? WHERE id_proposta=?")->execute([$nota_rifiuto, $id]);
            } else {
                $db->prepare("UPDATE viaggio_proposta SET stato=? WHERE id_proposta=?")->execute([$stato, $id]);
            }
            $successo = match($stato) {
                'aperta'         => 'Proposta aperta! I coordinatori possono ora aderire.',
                'chiusa'         => 'Adesioni chiuse.',
                'bozza'          => 'Proposta rimessa in bozza.',
                'in_approvazione'=> 'Proposta messa in approvazione.',
                'rifiutata'      => 'Proposta rifiutata.',
                default          => 'Stato aggiornato.',
            };
        }
    }

    // ELIMINA — Admin può eliminare qualsiasi proposta; Coordinatore solo le proprie
    if ($_POST['azione'] === 'elimina' && (isAdmin() || isCoordinatore())) {
        $id_proposta = (int)$_POST['id_proposta'];
        if (isAdmin()) {
            $db->prepare("DELETE FROM viaggio_proposta WHERE id_proposta=?")->execute([$id_proposta]);
            $successo = 'Proposta eliminata.';
        } else {
            // Coordinatore: può eliminare solo le proprie proposte in stato bozza/in_approvazione
            $stmt = $db->prepare("DELETE FROM viaggio_proposta WHERE id_proposta=? AND id_utente=? AND stato IN ('bozza','in_approvazione')");
            $stmt->execute([$id_proposta, $utente['id_utente']]);
            $successo = $stmt->rowCount() > 0 ? 'Proposta eliminata.' : 'Non puoi eliminare questa proposta.';
        }
    }
}

// ── DATI ──
$filtro_stato = $_GET['stato'] ?? '';

$sql_select = "SELECT vp.*,
    u.nome as creatore_nome, u.cognome as creatore_cognome,
    (SELECT COUNT(*) FROM adesione_classe ac WHERE ac.id_proposta = vp.id_proposta) as num_adesioni,
    (SELECT COUNT(DISTINCT ac.id_classe) FROM adesione_classe ac WHERE ac.id_proposta = vp.id_proposta) as num_classi_aderenti,
    (SELECT COALESCE(SUM(ac.numero_studenti_reali),0) FROM adesione_classe ac WHERE ac.id_proposta = vp.id_proposta) as tot_studenti
FROM viaggio_proposta vp
LEFT JOIN utente u ON vp.id_utente = u.id_utente";

if (isAdmin()) {
    // Admin: in "Tutte" esclude le rifiutate (hanno la loro sezione dedicata)
    if ($filtro_stato) {
        $where  = " WHERE vp.stato=?";
        $params = [$filtro_stato];
    } else {
        $where  = " WHERE vp.stato != 'rifiutata'";
        $params = [];
    }
    $stmt = $db->prepare($sql_select . $where . " ORDER BY vp.data_creazione DESC");
    $stmt->execute($params);

} elseif (isCoordinatore()) {
    // Coordinatore: le proprie + quelle aperte/chiuse con sue classi come target o con sua adesione
    // Le rifiutate: solo le proprie, solo nel filtro dedicato
    $stmt_cls = $db->prepare("SELECT id_classe FROM possiede WHERE id_utente=?");
    $stmt_cls->execute([$utente['id_utente']]);
    $mie_classi_ids = array_column($stmt_cls->fetchAll(), 'id_classe');

    if ($filtro_stato === 'rifiutata') {
        // Sezione rifiutate: solo le proprie proposte rifiutate
        $stmt = $db->prepare($sql_select . " WHERE vp.id_utente=? AND vp.stato='rifiutata' ORDER BY vp.data_creazione DESC");
        $stmt->execute([$utente['id_utente']]);
    } elseif (!empty($mie_classi_ids)) {
        $ph = implode(',', array_fill(0, count($mie_classi_ids), '?'));
        $params_full = array_merge(
                [$utente['id_utente']],  // proprie
                $mie_classi_ids,         // IN target
                $mie_classi_ids          // IN adesione
        );
        // Escludi rifiutate dal "Tutte" e dagli altri filtri
        $extra_stato = $filtro_stato ? " AND vp.stato=?" : " AND vp.stato != 'rifiutata'";
        if ($filtro_stato) $params_full[] = $filtro_stato;

        $stmt = $db->prepare(
                "$sql_select
             WHERE (
                 vp.id_utente = ?
                 OR vp.id_proposta IN (SELECT t.id_proposta FROM target t WHERE t.id_classe IN ($ph))
                 OR vp.id_proposta IN (SELECT ac.id_proposta FROM adesione_classe ac WHERE ac.id_classe IN ($ph))
             )$extra_stato
             ORDER BY vp.data_creazione DESC"
        );
        $stmt->execute($params_full);
    } else {
        // Nessuna classe assegnata: vede solo le proprie (escluse rifiutate dal Tutte)
        $extra_stato = $filtro_stato ? " AND vp.stato=?" : " AND vp.stato != 'rifiutata'";
        $params_base = $filtro_stato ? [$utente['id_utente'], $filtro_stato] : [$utente['id_utente']];
        $stmt = $db->prepare($sql_select . " WHERE vp.id_utente=?" . $extra_stato . " ORDER BY vp.data_creazione DESC");
        $stmt->execute($params_base);
    }

} elseif (isDocente()) {
    // Docente: vede solo le proposte approvate (chiuse) in cui la sua classe è nel target o ha aderito
    $stmt_cls = $db->prepare("SELECT id_classe FROM possiede WHERE id_utente=?");
    $stmt_cls->execute([$utente['id_utente']]);
    $mie_classi_ids = array_column($stmt_cls->fetchAll(), 'id_classe');

    if (!empty($mie_classi_ids)) {
        $ph = implode(',', array_fill(0, count($mie_classi_ids), '?'));
        $where_stato = $filtro_stato ? " AND vp.stato=?" : " AND vp.stato='chiusa'";
        $params = array_merge($mie_classi_ids, $mie_classi_ids, $filtro_stato ? [$filtro_stato] : []);
        $stmt = $db->prepare(
            "$sql_select
             WHERE (
                 vp.id_proposta IN (SELECT t.id_proposta FROM target t WHERE t.id_classe IN ($ph))
                 OR vp.id_proposta IN (SELECT ac.id_proposta FROM adesione_classe ac WHERE ac.id_classe IN ($ph))
             )$where_stato
             ORDER BY vp.data_creazione DESC"
        );
        $stmt->execute($params);
    } else {
        $stmt = $db->prepare($sql_select . " WHERE 1=0");
        $stmt->execute();
    }
} else {
    $stmt = $db->prepare($sql_select . " WHERE 1=0");
    $stmt->execute();
}
$proposte = $stmt->fetchAll();

$stati_info = [
        'bozza'           => ['label'=>'Bozza',           'colore'=>'#8a9bb5'],
        'in_approvazione' => ['label'=>'In approvazione', 'colore'=>'#c9a84c'],
        'aperta'          => ['label'=>'Aperta',          'colore'=>'#4caf82'],
        'chiusa'          => ['label'=>'Approvata',       'colore'=>'#4caf82'],
        'rifiutata'       => ['label'=>'Rifiutata',      'colore'=>'#e05c5c'],
];

// Tutte le classi (per il form crea/modifica)
$tutte_classi = $db->query("SELECT c.*, t.sigla FROM classe c LEFT JOIN tipo_istituto t ON c.id_tipo_istituto=t.id_tipo_istituto ORDER BY c.anno_corso, c.sezione")->fetchAll();

// Classi del coordinatore loggato
$mie_classi_coord = [];
if (isCoordinatore()) {
    $mie_classi_coord = $db->prepare("SELECT c.*, t.sigla FROM possiede p JOIN classe c ON p.id_classe=c.id_classe LEFT JOIN tipo_istituto t ON c.id_tipo_istituto=t.id_tipo_istituto WHERE p.id_utente=? ORDER BY c.anno_corso, c.sezione");
    $mie_classi_coord->execute([$utente['id_utente']]);
    $mie_classi_coord = $mie_classi_coord->fetchAll();
}

// Carica le classi target per ogni proposta
$target_map = [];
$tgt = $db->query("SELECT id_proposta, id_classe FROM target");
foreach ($tgt->fetchAll() as $row) {
    $target_map[$row['id_proposta']][] = $row['id_classe'];
}

$oggi_html = date('Y-m-d');
$pagina_attiva      = 'proposte';
$titolo_pagina      = 'Proposte di viaggio';
$sottotitolo_pagina = 'Gestisci le proposte per le gite scolastiche';
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Proposte — Gestionale Gite</title>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Instrument+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
        :root{--blu:#0a1628;--blu-mid:#112240;--blu-card:#0d1f3c;--oro:#c9a84c;--oro-light:#e8c97a;--bianco:#f0ede6;--grigio:#8a9bb5;--verde:#4caf82;--rosso:#e05c5c;--sidebar-w:260px}
        html,body{height:100%;background:var(--blu);color:var(--bianco);font-family:'Instrument Sans',sans-serif}
        .filtri{display:flex;gap:8px;margin-bottom:24px;flex-wrap:wrap}
        .filtro-btn{padding:7px 16px;border-radius:20px;font-size:.82rem;text-decoration:none;border:1px solid rgba(201,168,76,.2);color:var(--grigio);transition:all .2s}
        .filtro-btn:hover,.filtro-btn.attivo{background:rgba(201,168,76,.12);color:var(--oro);border-color:var(--oro)}
        .proposte-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(360px,1fr));gap:20px}
        .proposta-card{background:var(--blu-card);border:1px solid rgba(201,168,76,.1);border-radius:14px;overflow:hidden;transition:transform .2s,border-color .2s;animation:fadeInUp .4s ease both;display:flex;flex-direction:column}
        .proposta-card:hover{transform:translateY(-3px);border-color:rgba(201,168,76,.25)}
        .proposta-card-top{padding:20px;flex:1}
        .proposta-card-header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:10px}
        .proposta-titolo{font-family:'Instrument Serif',serif;font-size:1.15rem;line-height:1.3;margin-bottom:4px}
        .proposta-dest{font-size:.82rem;color:var(--grigio)}
        .proposta-meta{display:flex;flex-wrap:wrap;gap:10px;margin-top:12px;font-size:.78rem;color:var(--grigio)}
        .proposta-stats{display:flex;gap:10px;margin-top:14px;flex-wrap:wrap}
        .stat-pill{background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.07);border-radius:8px;padding:8px 14px;font-size:.78rem;text-align:center}
        .stat-pill strong{display:block;font-size:1.1rem;font-family:'Instrument Serif',serif;color:var(--bianco);margin-bottom:1px}
        .stat-pill span{color:var(--grigio)}
        .proposta-programma{margin-top:12px;padding-top:12px;border-top:1px solid rgba(255,255,255,.05);font-size:.78rem;color:var(--grigio);line-height:1.5;max-height:60px;overflow:hidden;position:relative}
        .proposta-programma::after{content:'';position:absolute;bottom:0;left:0;right:0;height:20px;background:linear-gradient(transparent,var(--blu-card))}
        .proposta-creatore{display:flex;align-items:center;gap:8px;margin-top:12px;padding-top:12px;border-top:1px solid rgba(255,255,255,.05);font-size:.78rem;color:var(--grigio)}
        .creatore-avatar{width:24px;height:24px;border-radius:50%;background:rgba(201,168,76,.2);color:var(--oro);display:flex;align-items:center;justify-content:center;font-size:.62rem;font-weight:600;flex-shrink:0}
        .proposta-card-bottom{padding:12px 20px;border-top:1px solid rgba(255,255,255,.05);display:flex;align-items:center;justify-content:flex-end;gap:6px;flex-wrap:wrap}
        .badge{padding:4px 12px;border-radius:20px;font-size:.72rem;font-weight:500}
        .vuoto{text-align:center;padding:60px 20px;color:var(--grigio)}
        .vuoto-icona{font-size:2.5rem;margin-bottom:12px;opacity:.5}
        .avviso{padding:10px 16px;border-radius:8px;font-size:.82rem;margin-bottom:20px}
        .avviso-coord{background:rgba(201,168,76,.08);border:1px solid rgba(201,168,76,.2);color:var(--oro-light)}
        .avviso-docente{background:rgba(100,149,237,.08);border:1px solid rgba(100,149,237,.2);color:#6495ed}
        .modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,.7);z-index:200;display:flex;align-items:center;justify-content:center;padding:20px;backdrop-filter:blur(4px)}
        .modal{background:var(--blu-mid);border:1px solid rgba(201,168,76,.2);border-radius:16px;width:100%;max-width:560px;max-height:90vh;overflow-y:auto;animation:slideUp .3s ease}
        .modal-header{padding:24px 28px;border-bottom:1px solid rgba(201,168,76,.1);display:flex;align-items:center;justify-content:space-between;gap:12px}
        .modal-header h2{font-family:'Instrument Serif',serif;font-size:1.3rem;font-weight:400}
        .modal-close{background:none;border:none;color:var(--grigio);font-size:1.4rem;cursor:pointer}
        .modal-body{padding:28px}
        .modal-footer{padding:20px 28px;border-top:1px solid rgba(201,168,76,.1);display:flex;justify-content:flex-end;gap:12px}
        .form-gruppo{margin-bottom:20px}
        .form-label{display:block;font-size:.75rem;letter-spacing:.1em;text-transform:uppercase;color:var(--grigio);margin-bottom:8px}
        .form-input,.form-select,.form-textarea{width:100%;background:rgba(255,255,255,.04);border:1px solid rgba(201,168,76,.2);border-radius:8px;padding:11px 14px;font-size:.9rem;font-family:'Instrument Sans',sans-serif;color:var(--bianco);outline:none;transition:border-color .2s}
        .form-input:focus,.form-select:focus,.form-textarea:focus{border-color:var(--oro)}
        .form-input::placeholder,.form-textarea::placeholder{color:rgba(138,155,181,.4)}
        .form-select option{background:var(--blu-mid)}
        .form-textarea{resize:vertical;min-height:80px}
        .form-row{display:grid;grid-template-columns:1fr 1fr;gap:16px}
        @keyframes slideUp{from{opacity:0;transform:translateY(30px)}to{opacity:1;transform:translateY(0)}}
        @keyframes fadeInUp{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}
    </style>
</head>
<body>
<?php require_once __DIR__ . '/sidebar.php'; ?>

<div class="contenuto">
    <?php if ($successo): ?><div class="messaggio messaggio-ok">✓ <?= htmlspecialchars($successo) ?></div><?php endif; ?>
    <?php if ($errore): ?><div class="messaggio messaggio-err">⚠ <?= htmlspecialchars($errore) ?></div><?php endif; ?>

    <?php if (isDocente()): ?>
        <div class="avviso avviso-docente">👁 Modalità sola lettura.</div>
    <?php elseif (isCoordinatore()): ?>
        <div class="avviso avviso-coord">🎓 Puoi visualizzare le proposte di viaggio e creare nuove proposte.</div>
    <?php endif; ?>

    <?php if (isAdmin() || isCoordinatore()): ?>
        <div style="display:flex;justify-content:flex-end;margin-bottom:20px">
            <button class="btn btn-primary" onclick="document.getElementById('modal-crea').style.display='flex';document.body.style.overflow='hidden'">+ Nuova proposta</button>
        </div>
    <?php endif; ?>

    <div class="filtri">
        <a href="proposte.php" class="filtro-btn <?= !$filtro_stato?'attivo':'' ?>">Tutte</a>
        <a href="proposte.php?stato=bozza" class="filtro-btn <?= $filtro_stato==='bozza'?'attivo':'' ?>">Bozze</a>
        <a href="proposte.php?stato=in_approvazione" class="filtro-btn <?= $filtro_stato==='in_approvazione'?'attivo':'' ?>">In approvazione</a>
        <a href="proposte.php?stato=aperta" class="filtro-btn <?= $filtro_stato==='aperta'?'attivo':'' ?>">Aperte</a>
        <a href="proposte.php?stato=chiusa" class="filtro-btn <?= $filtro_stato==='chiusa'?'attivo':'' ?>">Approvate</a>
        <?php if (isAdmin() || isCoordinatore()): ?><a href="proposte.php?stato=rifiutata" class="filtro-btn <?= $filtro_stato==='rifiutata'?'attivo':'' ?>" style="border-color:rgba(224,92,92,.3);<?= $filtro_stato==='rifiutata'?'color:var(--rosso);background:rgba(224,92,92,.08)':'' ?>">❌ Rifiutate</a><?php endif; ?>
    </div>

    <?php if (empty($proposte)): ?>
        <div class="vuoto">
            <div class="vuoto-icona">📋</div>
            <p>Nessuna proposta trovata</p>
            <?php if (isAdmin() || isCoordinatore()): ?>
                <button class="btn btn-primary" style="margin-top:16px" onclick="document.getElementById('modal-crea').style.display='flex';document.body.style.overflow='hidden'">Crea la prima proposta</button>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="proposte-grid">
            <?php foreach ($proposte as $p):
                $si = $stati_info[$p['stato']] ?? ['label'=>$p['stato'],'colore'=>'#8a9bb5'];
                ?>
                <div class="proposta-card">
                    <div class="proposta-card-top">
                        <div class="proposta-card-header">
                            <div style="flex:1;min-width:0">
                                <div class="proposta-titolo"><?= htmlspecialchars($p['titolo']) ?></div>
                                <div class="proposta-dest">📍 <?= htmlspecialchars($p['destinazione']) ?></div>
                            </div>
                            <span class="badge" style="background:<?= $si['colore'] ?>22;color:<?= $si['colore'] ?>;flex-shrink:0;margin-left:10px"><?= $si['label'] ?></span>
                        </div>

                        <div class="proposta-meta">
                            <span>💰 €<?= number_format($p['costo_previsto'],2) ?></span>
                            <?php if ($p['data_part_prevista']): ?>
                                <span>📅 <?= date('d/m/Y',strtotime($p['data_part_prevista'])) ?></span>
                                <?php if ($p['data_rit_prevista']): ?>
                                    <span>🏁 <?= date('d/m/Y',strtotime($p['data_rit_prevista'])) ?></span>
                                <?php endif; ?>
                            <?php endif; ?>
                            <span>🗓 Creata <?= date('d/m/Y',strtotime($p['data_creazione'])) ?></span>
                        </div>

                        <!-- STATISTICHE ADESIONI -->
                        <div class="proposta-stats">
                            <div class="stat-pill">
                                <strong><?= $p['num_classi_aderenti'] ?></strong>
                                <span>classi</span>
                            </div>
                            <div class="stat-pill">
                                <strong><?= $p['tot_studenti'] ?></strong>
                                <span>studenti</span>
                            </div>
                        </div>

                        <!-- NOTA RIFIUTO -->
                        <?php if ($p['stato'] === 'rifiutata' && !empty($p['nota_rifiuto'])): ?>
                            <div style="margin-top:12px;padding:10px 14px;background:rgba(224,92,92,.08);border:1px solid rgba(224,92,92,.2);border-radius:8px;font-size:.78rem;color:#f09090;line-height:1.5">
                                <strong style="display:block;margin-bottom:4px">Motivazione rifiuto:</strong>
                                <?= htmlspecialchars($p['nota_rifiuto']) ?>
                            </div>
                        <?php endif; ?>

                        <!-- PROGRAMMA -->
                        <?php if (!empty($p['programma_dettagliato'])): ?>
                            <div class="proposta-programma">📝 <?= htmlspecialchars($p['programma_dettagliato']) ?></div>
                        <?php endif; ?>

                        <!-- CREATORE -->
                        <?php if ($p['creatore_nome']): ?>
                            <div class="proposta-creatore">
                                <div class="creatore-avatar"><?= strtoupper(substr($p['creatore_nome'],0,1).substr($p['creatore_cognome'],0,1)) ?></div>
                                <span>Creata da <strong><?= htmlspecialchars($p['creatore_cognome'].' '.$p['creatore_nome']) ?></strong></span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="proposta-card-bottom">
                        <?php
                        $is_propria = isset($p['id_utente']) && (int)$p['id_utente'] === (int)$utente['id_utente'];
                        $classi_target_p = $target_map[$p['id_proposta']] ?? [];
                        if (isAdmin()):
                            ?>
                            <?php if ($p['stato'] === 'bozza'): ?>
                            <button class="btn btn-sm btn-outline" onclick="apriModifica(<?= htmlspecialchars(json_encode($p), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($classi_target_p), ENT_QUOTES) ?>)">✏️ Modifica</button>
                            <form method="POST" style="display:inline">
                                <input type="hidden" name="azione" value="cambia_stato">
                                <input type="hidden" name="id_proposta" value="<?= $p['id_proposta'] ?>">
                                <input type="hidden" name="nuovo_stato" value="aperta">
                                <button class="btn btn-sm" style="background:rgba(76,175,130,.15);color:var(--verde);border:1px solid rgba(76,175,130,.2)">✅ Apri adesioni</button>
                            </form>
                            <button class="btn btn-sm btn-danger" onclick="apriRifiuta(<?= $p['id_proposta'] ?>, '<?= htmlspecialchars($p['titolo'], ENT_QUOTES) ?>')">❌ Rifiuta</button>
                        <?php elseif ($p['stato'] === 'in_approvazione'): ?>
                            <button class="btn btn-sm btn-outline" onclick="apriModifica(<?= htmlspecialchars(json_encode($p), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($classi_target_p), ENT_QUOTES) ?>)">✏️ Modifica</button>
                            <form method="POST" style="display:inline">
                                <input type="hidden" name="azione" value="cambia_stato">
                                <input type="hidden" name="id_proposta" value="<?= $p['id_proposta'] ?>">
                                <input type="hidden" name="nuovo_stato" value="aperta">
                                <button class="btn btn-sm" style="background:rgba(76,175,130,.15);color:var(--verde);border:1px solid rgba(76,175,130,.2)">✅ Approva e apri</button>
                            </form>
                            <form method="POST" style="display:inline">
                                <input type="hidden" name="azione" value="cambia_stato">
                                <input type="hidden" name="id_proposta" value="<?= $p['id_proposta'] ?>">
                                <input type="hidden" name="nuovo_stato" value="bozza">
                                <button class="btn btn-sm btn-outline">↩ Rimanda in bozza</button>
                            </form>
                            <button class="btn btn-sm btn-danger" onclick="apriRifiuta(<?= $p['id_proposta'] ?>, '<?= htmlspecialchars($p['titolo'], ENT_QUOTES) ?>')">❌ Rifiuta</button>
                        <?php elseif ($p['stato'] === 'aperta'): ?>
                            <button class="btn btn-sm btn-outline" onclick="apriModifica(<?= htmlspecialchars(json_encode($p), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($classi_target_p), ENT_QUOTES) ?>)">✏️ Modifica</button>
                            <a href="adesioni.php?proposta=<?= $p['id_proposta'] ?>" class="btn btn-sm btn-outline">✋ Adesioni (<?= $p['num_classi_aderenti'] ?>)</a>
                            <form method="POST" style="display:inline">
                                <input type="hidden" name="azione" value="cambia_stato">
                                <input type="hidden" name="id_proposta" value="<?= $p['id_proposta'] ?>">
                                <input type="hidden" name="nuovo_stato" value="chiusa">
                                <button class="btn btn-sm btn-outline">✅ Approva proposta</button>
                            </form>
                            <button class="btn btn-sm btn-danger" onclick="apriRifiuta(<?= $p['id_proposta'] ?>, '<?= htmlspecialchars($p['titolo'], ENT_QUOTES) ?>')">❌ Rifiuta</button>
                        <?php elseif ($p['stato'] === 'chiusa'): ?>
                            <a href="adesioni.php?proposta=<?= $p['id_proposta'] ?>" class="btn btn-sm btn-outline">📋 Riepilogo</a>
                        <?php elseif ($p['stato'] === 'rifiutata'): ?>
                            <form method="POST" style="display:inline">
                                <input type="hidden" name="azione" value="cambia_stato">
                                <input type="hidden" name="id_proposta" value="<?= $p['id_proposta'] ?>">
                                <input type="hidden" name="nuovo_stato" value="bozza">
                                <button class="btn btn-sm btn-outline">↩ Rimetti in bozza</button>
                            </form>
                            <form method="POST" style="display:inline" onsubmit="return confirm('Eliminare definitivamente questa proposta? L\'operazione non è reversibile.')">
                                <input type="hidden" name="azione" value="elimina">
                                <input type="hidden" name="id_proposta" value="<?= $p['id_proposta'] ?>">
                                <button class="btn btn-sm btn-danger">🗑 Elimina</button>
                            </form>
                        <?php endif; ?>
                        <?php elseif (isCoordinatore()): ?>
                            <?php if ($p['stato'] === 'aperta'): ?>
                                <span style="font-size:.75rem;color:var(--verde)">✅ Aperta alle adesioni</span>
                            <?php elseif ($p['stato'] === 'chiusa'): ?>
                                <a href="adesioni.php?proposta=<?= $p['id_proposta'] ?>" class="btn btn-sm btn-outline">📋 Riepilogo</a>
                                <span style="font-size:.75rem;color:var(--verde);font-style:italic">✅ Proposta approvata</span>
                            <?php elseif (in_array($p['stato'], ['bozza','in_approvazione']) && $is_propria): ?>
                                <button class="btn btn-sm btn-outline" onclick="apriModifica(<?= htmlspecialchars(json_encode($p), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($classi_target_p), ENT_QUOTES) ?>)">✏️ Modifica</button>
                                <span style="font-size:.75rem;color:var(--oro);font-style:italic">⏳ In attesa di approvazione</span>
                            <?php elseif ($p['stato'] === 'rifiutata' && $is_propria): ?>
                                <span style="font-size:.75rem;color:var(--rosso);font-style:italic">❌ Proposta rifiutata dall'amministratore</span>
                            <?php endif; ?>
                            <?php if ($is_propria && in_array($p['stato'], ['bozza','in_approvazione'])): ?>
                                <form method="POST" style="display:inline" onsubmit="return confirm('Eliminare questa proposta?')">
                                    <input type="hidden" name="azione" value="elimina">
                                    <input type="hidden" name="id_proposta" value="<?= $p['id_proposta'] ?>">
                                    <button class="btn btn-sm btn-danger">🗑</button>
                                </form>
                            <?php endif; ?>
                        <?php elseif (isDocente()): ?>
                            <?php if ($p['stato'] === 'aperta'): ?>
                                <span style="font-size:.75rem;color:var(--verde)">✅ Aperta alle adesioni</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
</main>
</div>

<!-- MODAL CREA PROPOSTA — Admin e Coordinatore -->
<?php if (isAdmin() || isCoordinatore()):
    $classi_form = isAdmin() ? $tutte_classi : $mie_classi_coord;
    ?>
    <div class="modal-overlay" id="modal-crea" style="display:none" onclick="if(event.target===this){this.style.display='none';document.body.style.overflow=''}">
        <div class="modal">
            <div class="modal-header">
                <h2>Nuova proposta di viaggio</h2>
                <button class="modal-close" onclick="chiudiModal('modal-crea')">✕</button>
            </div>
            <form method="POST">
                <input type="hidden" name="azione" value="crea">
                <div class="modal-body">
                    <?php if ($errore): ?>
                        <div class="messaggio messaggio-err" style="margin-bottom:16px">⚠ <?= htmlspecialchars($errore) ?></div>
                    <?php endif; ?>
                    <div class="form-gruppo">
                        <label class="form-label">Titolo *</label>
                        <input class="form-input" type="text" name="titolo" placeholder="Es. Gita a Roma" required>
                    </div>
                    <div class="form-gruppo">
                        <label class="form-label">Destinazione *</label>
                        <input class="form-input" type="text" name="destinazione" placeholder="Es. Roma" required>
                    </div>
                    <div class="form-gruppo">
                        <label class="form-label">Costo previsto (€)</label>
                        <input class="form-input" type="number" name="costo_previsto" min="0" step="0.01" placeholder="0.00">
                    </div>
                    <div class="form-row">
                        <div class="form-gruppo">
                            <label class="form-label">Data partenza</label>
                            <input class="form-input" type="date" name="data_part_prevista" id="inp-partenza" min="<?= $oggi_html ?>">
                        </div>
                        <div class="form-gruppo">
                            <label class="form-label">Data ritorno</label>
                            <input class="form-input" type="date" name="data_rit_prevista" id="inp-ritorno" min="<?= $oggi_html ?>">
                        </div>
                    </div>
                    <?php if (!empty($classi_form)): ?>
                        <div class="form-gruppo">
                            <label class="form-label">Classi target (opzionale)</label>
                            <div style="display:flex;flex-wrap:wrap;gap:8px;background:rgba(255,255,255,.03);border:1px solid rgba(201,168,76,.2);border-radius:8px;padding:12px">
                                <?php foreach ($classi_form as $cl): ?>
                                    <label style="display:flex;align-items:center;gap:6px;font-size:.82rem;cursor:pointer;padding:4px 10px;border-radius:6px;border:1px solid rgba(255,255,255,.07);background:rgba(255,255,255,.03)">
                                        <input type="checkbox" name="classi_target[]" value="<?= $cl['id_classe'] ?>" style="accent-color:var(--oro)">
                                        <?= $cl['anno_corso'].$cl['sezione'] ?><?= $cl['sigla'] ? ' ('.$cl['sigla'].')' : '' ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    <div class="form-gruppo">
                        <label class="form-label">Programma dettagliato</label>
                        <textarea class="form-textarea" name="programma_dettagliato" placeholder="Descrivi il programma della gita..."></textarea>
                    </div>
                    <?php if (isAdmin()): ?>
                        <div class="form-gruppo">
                            <label class="form-label">Note admin</label>
                            <textarea class="form-textarea" name="nota_admin" placeholder="Note interne..."></textarea>
                        </div>
                        <div style="background:rgba(76,175,130,.06);border:1px solid rgba(76,175,130,.15);border-radius:8px;padding:10px 14px;font-size:.8rem;color:var(--verde)">
                            💡 Dopo aver creato la proposta, aprila con <strong>"Apri adesioni"</strong> per permettere ai coordinatori di aderire.
                        </div>
                    <?php else: ?>
                        <div style="background:rgba(100,149,237,.06);border:1px solid rgba(100,149,237,.2);border-radius:8px;padding:10px 14px;font-size:.8rem;color:#6495ed">
                            💡 La tua proposta sarà inviata in <strong>approvazione</strong> all'amministratore.
                        </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="chiudiModal('modal-crea')">Annulla</button>
                    <button type="submit" class="btn btn-primary">Crea proposta →</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL MODIFICA PROPOSTA -->
    <div class="modal-overlay" id="modal-modifica" style="display:none" onclick="if(event.target===this){this.style.display='none';document.body.style.overflow=''}">
        <div class="modal">
            <div class="modal-header">
                <h2>Modifica proposta</h2>
                <button class="modal-close" onclick="chiudiModal('modal-modifica')">✕</button>
            </div>
            <form method="POST">
                <input type="hidden" name="azione" value="modifica">
                <input type="hidden" name="id_proposta" id="mod-id">
                <div class="modal-body">
                    <div class="form-gruppo">
                        <label class="form-label">Titolo *</label>
                        <input class="form-input" type="text" name="titolo" id="mod-titolo" required>
                    </div>
                    <div class="form-gruppo">
                        <label class="form-label">Destinazione *</label>
                        <input class="form-input" type="text" name="destinazione" id="mod-dest" required>
                    </div>
                    <div class="form-gruppo">
                        <label class="form-label">Costo previsto (€)</label>
                        <input class="form-input" type="number" name="costo_previsto" id="mod-costo" min="0" step="0.01">
                    </div>
                    <div class="form-row">
                        <div class="form-gruppo">
                            <label class="form-label">Data partenza</label>
                            <input class="form-input" type="date" name="data_part_prevista" id="mod-partenza">
                        </div>
                        <div class="form-gruppo">
                            <label class="form-label">Data ritorno</label>
                            <input class="form-input" type="date" name="data_rit_prevista" id="mod-ritorno">
                        </div>
                    </div>
                    <?php if (!empty($classi_form)): ?>
                        <div class="form-gruppo">
                            <label class="form-label">Classi target</label>
                            <div id="mod-classi" style="display:flex;flex-wrap:wrap;gap:8px;background:rgba(255,255,255,.03);border:1px solid rgba(201,168,76,.2);border-radius:8px;padding:12px">
                                <?php foreach ($classi_form as $cl): ?>
                                    <label style="display:flex;align-items:center;gap:6px;font-size:.82rem;cursor:pointer;padding:4px 10px;border-radius:6px;border:1px solid rgba(255,255,255,.07);background:rgba(255,255,255,.03)">
                                        <input type="checkbox" name="classi_target[]" value="<?= $cl['id_classe'] ?>" class="mod-cls-check" data-id="<?= $cl['id_classe'] ?>" style="accent-color:var(--oro)">
                                        <?= $cl['anno_corso'].$cl['sezione'] ?><?= $cl['sigla'] ? ' ('.$cl['sigla'].')' : '' ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    <div class="form-gruppo">
                        <label class="form-label">Programma dettagliato</label>
                        <textarea class="form-textarea" name="programma_dettagliato" id="mod-programma"></textarea>
                    </div>
                    <?php if (isAdmin()): ?>
                        <div class="form-gruppo">
                            <label class="form-label">Note admin</label>
                            <textarea class="form-textarea" name="nota_admin" id="mod-nota"></textarea>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="chiudiModal('modal-modifica')">Annulla</button>
                    <button type="submit" class="btn btn-primary">Salva modifiche →</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<script>
    function chiudiModal(id){document.getElementById(id).style.display='none';document.body.style.overflow='';}
    function apriModifica(p, target) {
        document.getElementById('mod-id').value       = p.id_proposta;
        document.getElementById('mod-titolo').value   = p.titolo;
        document.getElementById('mod-dest').value     = p.destinazione;
        document.getElementById('mod-costo').value    = p.costo_previsto;
        document.getElementById('mod-partenza').value = p.data_part_prevista || '';
        document.getElementById('mod-ritorno').value  = p.data_rit_prevista  || '';
        const prog = document.getElementById('mod-programma');
        if (prog) prog.value = p.programma_dettagliato || '';
        const nota = document.getElementById('mod-nota');
        if (nota) nota.value = p.nota_admin || '';
        document.querySelectorAll('.mod-cls-check').forEach(cb => {
            cb.checked = target.includes(parseInt(cb.dataset.id));
        });
        document.getElementById('modal-modifica').style.display='flex';
        document.body.style.overflow='hidden';
    }
    document.getElementById('inp-partenza')?.addEventListener('change', function() {
        const r = document.getElementById('inp-ritorno');
        if (r) { r.min = this.value || '<?= $oggi_html ?>'; if (r.value && r.value < this.value) r.value = this.value; }
    });
    function apriRifiuta(id, titolo) {
        document.getElementById('rif-id').value = id;
        document.getElementById('rif-titolo').textContent = titolo;
        document.getElementById('rif-nota').value = '';
        document.getElementById('modal-rifiuta').style.display = 'flex';
        document.body.style.overflow = 'hidden';
        setTimeout(() => document.getElementById('rif-nota').focus(), 100);
    }
    <?php if ($errore && (isAdmin() || isCoordinatore())): ?>
    document.getElementById('modal-crea').style.display = 'flex';
    document.body.style.overflow = 'hidden';
    <?php endif; ?>
</script>

<?php if (isAdmin()): ?>
<!-- MODAL RIFIUTA PROPOSTA -->
<div class="modal-overlay" id="modal-rifiuta" style="display:none" onclick="if(event.target===this){this.style.display='none';document.body.style.overflow=''}">
    <div class="modal" style="max-width:440px">
        <div class="modal-header">
            <h2>Rifiuta proposta</h2>
            <button class="modal-close" onclick="chiudiModal('modal-rifiuta')">✕</button>
        </div>
        <form method="POST">
            <input type="hidden" name="azione" value="cambia_stato">
            <input type="hidden" name="nuovo_stato" value="rifiutata">
            <input type="hidden" name="id_proposta" id="rif-id">
            <div class="modal-body">
                <p style="font-size:.88rem;color:var(--grigio);margin-bottom:20px">Stai per rifiutare la proposta <strong id="rif-titolo" style="color:var(--bianco)"></strong>. Il coordinatore potrà vedere la motivazione.</p>
                <div class="form-gruppo">
                    <label class="form-label">Motivazione (opzionale)</label>
                    <textarea class="form-textarea" name="nota_rifiuto" id="rif-nota" placeholder="Es. Budget insufficiente, destinazione non idonea..." style="min-height:100px"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="chiudiModal('modal-rifiuta')">Annulla</button>
                <button type="submit" class="btn btn-danger">❌ Conferma rifiuto</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

</body>
</html>