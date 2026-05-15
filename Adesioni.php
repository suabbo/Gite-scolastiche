<?php
session_start();
if (!isset($_SESSION['utente'])) { header('Location: login.php'); exit; }
require_once __DIR__ . '/autoload.php';
require_once __DIR__ . '/auth.php';

requireRuolo(RUOLO_ADMIN, RUOLO_COORDINATORE);

$utente  = $_SESSION['utente'];
$ruolo   = getRuolo();
$errore  = '';
$successo = '';
$db      = Database::getInstance();

// ── AZIONI — solo Admin ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['azione']) && isAdmin()) {

    // Blocca tutto se la proposta è già approvata (chiusa)
    $id_prop_check = (int)($_POST['id_proposta'] ?? $_POST['id_adesione'] ?? 0);
    $stato_prop_check = '';
    if ($id_prop_check) {
        // Ricava lo stato dalla proposta, o tramite adesione
        if (isset($_POST['id_proposta'])) {
            $r = $db->prepare("SELECT stato FROM viaggio_proposta WHERE id_proposta=?");
            $r->execute([$id_prop_check]);
        } else {
            // id_adesione → risali alla proposta
            $r = $db->prepare("SELECT vp.stato FROM viaggio_proposta vp JOIN adesione_classe ac ON ac.id_proposta=vp.id_proposta WHERE ac.id_adesione=?");
            $r->execute([$id_prop_check]);
        }
        $stato_prop_check = ($r->fetch())['stato'] ?? '';
    }
    if ($stato_prop_check === 'chiusa') {
        $errore = 'Questa proposta è approvata e non può più essere modificata.';
    } else {

        // ADERISCI con una classe (coordinatore o admin)
        if ($_POST['azione'] === 'aderisci') {
            $id_proposta  = (int)$_POST['id_proposta'];
            $id_classe    = (int)$_POST['id_classe'];
            $num_studenti = (int)$_POST['numero_studenti_reali'];
            $note         = trim($_POST['note'] ?? '');

            // Coordinatore può aggiungere solo le sue classi
            if (isCoordinatore()) {
                $check = $db->prepare("SELECT id_classe FROM possiede WHERE id_utente=? AND id_classe=?");
                $check->execute([$utente['id_utente'], $id_classe]);
                if (!$check->fetch()) {
                    $errore = 'Non puoi aggiungere classi che non sono tue!';
                }
            }

            if (!$errore) {
                $esiste = $db->prepare("SELECT id_adesione FROM adesione_classe WHERE id_proposta=? AND id_classe=?");
                $esiste->execute([$id_proposta, $id_classe]);
                if ($esiste->fetch()) {
                    $errore = 'Questa classe ha già aderito a questa proposta!';
                } else {
                    $db->prepare(
                            "INSERT INTO adesione_classe (id_utente, id_proposta, id_classe, numero_studenti_reali, note)
                     VALUES (?,?,?,?,?)"
                    )->execute([$utente['id_utente'], $id_proposta, $id_classe, $num_studenti, $note ?: null]);
                    $successo = 'Adesione aggiunta con successo!';
                }
            }
        }

        // RIMUOVI ADESIONE (admin o il coordinatore che l'ha creata)
        if ($_POST['azione'] === 'rimuovi') {
            $id_adesione = (int)$_POST['id_adesione'];
            if (isAdmin()) {
                $db->prepare("DELETE FROM adesione_classe WHERE id_adesione=?")->execute([$id_adesione]);
                $successo = 'Adesione rimossa.';
            } elseif (isCoordinatore()) {
                // Il coordinatore può rimuovere solo le sue adesioni
                $db->prepare("DELETE FROM adesione_classe WHERE id_adesione=? AND id_utente=?")->execute([$id_adesione, $utente['id_utente']]);
                $successo = 'Adesione rimossa.';
            }
        }

        // MODIFICA NUMERO STUDENTI
        if ($_POST['azione'] === 'modifica_studenti') {
            $id_adesione  = (int)$_POST['id_adesione'];
            $num_studenti = (int)$_POST['numero_studenti_reali'];
            $note         = trim($_POST['note'] ?? '');
            $db->prepare("UPDATE adesione_classe SET numero_studenti_reali=?, note=? WHERE id_adesione=?")
               ->execute([$num_studenti, $note ?: null, $id_adesione]);
            $successo = 'Adesione aggiornata!';
        }

        // SUGGERISCI ACCOMPAGNATORE
        if ($_POST['azione'] === 'suggerisci') {
            $id_adesione   = (int)$_POST['id_adesione'];
            $id_utente_doc = (int)$_POST['id_utente_doc'];
            $nota          = trim($_POST['nota_doc'] ?? '');
            $esiste = $db->prepare("SELECT id FROM adesione_accompagnatori_suggeriti WHERE id_adesione=? AND id_utente=?");
            $esiste->execute([$id_adesione, $id_utente_doc]);
            if ($esiste->fetch()) {
                $errore = 'Docente già suggerito!';
            } else {
                $db->prepare("INSERT INTO adesione_accompagnatori_suggeriti (id_adesione, id_utente, nota) VALUES (?,?,?)")
                        ->execute([$id_adesione, $id_utente_doc, $nota ?: null]);
                $successo = 'Accompagnatore suggerito!';
            }
        }

        // RIMUOVI ACCOMPAGNATORE
        if ($_POST['azione'] === 'rimuovi_suggerito') {
            $db->prepare("DELETE FROM adesione_accompagnatori_suggeriti WHERE id=?")->execute([(int)$_POST['id_suggerito']]);
            $successo = 'Accompagnatore rimosso.';
        }

    } // fine blocco stato_prop_check !== chiusa
}

// ── DATI ──
$id_proposta_sel = (int)($_GET['proposta'] ?? 0);

// Proposte visibili per adesioni:
// Admin: aperte e chiuse
// Coordinatore: aperte (per aderire) + quelle in cui ha già aderito (chiuse)
if (isAdmin()) {
    // Admin: vede solo le proposte ancora aperte (non chiuse/completate)
    // Le proposte chiuse si vedono solo via "Riepilogo" da proposte.php
    $id_proposta_get = (int)($_GET['proposta'] ?? 0);
    $proposta_get_stato = '';
    if ($id_proposta_get) {
        $r_stato = $db->prepare("SELECT stato FROM viaggio_proposta WHERE id_proposta=?");
        $r_stato->execute([$id_proposta_get]);
        $proposta_get_stato = ($r_stato->fetch())['stato'] ?? '';
    }
    // Se arriva con ?proposta=N e la proposta è chiusa, mostrala (riepilogo da proposte)
    // ma non includerla nella sidebar delle tabs
    $proposte_vis = $db->query(
            "SELECT vp.*,
                (SELECT COUNT(DISTINCT ac.id_classe) FROM adesione_classe ac WHERE ac.id_proposta = vp.id_proposta) as num_classi,
                (SELECT COALESCE(SUM(ac.numero_studenti_reali),0) FROM adesione_classe ac WHERE ac.id_proposta = vp.id_proposta) as tot_studenti
         FROM viaggio_proposta vp WHERE vp.stato = 'aperta' ORDER BY vp.titolo"
    )->fetchAll();
} else {
    // Coordinatore: vede solo le proposte aperte in cui la sua classe partecipa o ha aderito
    $stmt_cls_coord = $db->prepare("SELECT id_classe FROM possiede WHERE id_utente=?");
    $stmt_cls_coord->execute([$utente['id_utente']]);
    $mie_classi_coord_ids = array_column($stmt_cls_coord->fetchAll(), 'id_classe');

    if (!empty($mie_classi_coord_ids)) {
        $ph_coord = implode(',', array_fill(0, count($mie_classi_coord_ids), '?'));
        $stmt_pv = $db->prepare(
            "SELECT DISTINCT vp.*,
                (SELECT COUNT(DISTINCT ac2.id_classe) FROM adesione_classe ac2 WHERE ac2.id_proposta = vp.id_proposta) as num_classi,
                (SELECT COALESCE(SUM(ac2.numero_studenti_reali),0) FROM adesione_classe ac2 WHERE ac2.id_proposta = vp.id_proposta) as tot_studenti
             FROM viaggio_proposta vp
             WHERE vp.stato = 'aperta'
             AND (
                 vp.id_proposta IN (SELECT t.id_proposta FROM target t WHERE t.id_classe IN ($ph_coord))
                 OR vp.id_proposta IN (SELECT ac.id_proposta FROM adesione_classe ac WHERE ac.id_classe IN ($ph_coord))
                 OR vp.id_utente = ?
             )
             ORDER BY vp.titolo"
        );
        $stmt_pv->execute(array_merge($mie_classi_coord_ids, $mie_classi_coord_ids, [$utente['id_utente']]));
        $proposte_vis = $stmt_pv->fetchAll();
    } else {
        $stmt_pv = $db->prepare(
            "SELECT DISTINCT vp.*,
                (SELECT COUNT(DISTINCT ac2.id_classe) FROM adesione_classe ac2 WHERE ac2.id_proposta = vp.id_proposta) as num_classi,
                (SELECT COALESCE(SUM(ac2.numero_studenti_reali),0) FROM adesione_classe ac2 WHERE ac2.id_proposta = vp.id_proposta) as tot_studenti
             FROM viaggio_proposta vp
             WHERE vp.stato = 'aperta' AND vp.id_utente = ?
             ORDER BY vp.titolo"
        );
        $stmt_pv->execute([$utente['id_utente']]);
        $proposte_vis = $stmt_pv->fetchAll();
    }
}

if (!$id_proposta_sel && !empty($proposte_vis)) {
    $id_proposta_sel = (int)$proposte_vis[0]['id_proposta'];
}

// Se admin arriva con ?proposta=N e la proposta è chiusa (riepilogo da proposte), caricala comunque
if (isAdmin() && $id_proposta_sel && !in_array($id_proposta_sel, array_column($proposte_vis, 'id_proposta'))) {
    $r_check = $db->prepare("SELECT stato FROM viaggio_proposta WHERE id_proposta=?");
    $r_check->execute([$id_proposta_sel]);
    $stato_check_riep = ($r_check->fetch())['stato'] ?? '';
    if ($stato_check_riep !== 'chiusa') {
        $id_proposta_sel = !empty($proposte_vis) ? (int)$proposte_vis[0]['id_proposta'] : 0;
    }
}

$proposta_corrente = null;
$adesioni          = [];
$mie_classi_disponibili = []; // per coordinatore: sue classi non ancora aderenti

if ($id_proposta_sel) {
    $proposta_corrente = $db->prepare(
            "SELECT vp.*,
                (SELECT COUNT(DISTINCT ac.id_classe) FROM adesione_classe ac WHERE ac.id_proposta = vp.id_proposta) as num_classi,
                (SELECT COALESCE(SUM(ac.numero_studenti_reali),0) FROM adesione_classe ac WHERE ac.id_proposta = vp.id_proposta) as tot_studenti
         FROM viaggio_proposta vp WHERE vp.id_proposta=?"
    );
    $proposta_corrente->execute([$id_proposta_sel]);
    $proposta_corrente = $proposta_corrente->fetch();

    // Tutte le adesioni per questa proposta
    $stmt_ad = $db->prepare(
            "SELECT ac.*, c.anno_corso, c.sezione, c.anno_scolastico, c.num_alunni,
                t.nome_tipo, t.sigla,
                u.nome as coord_nome, u.cognome as coord_cognome
         FROM adesione_classe ac
         LEFT JOIN classe c ON ac.id_classe = c.id_classe
         LEFT JOIN tipo_istituto t ON c.id_tipo_istituto = t.id_tipo_istituto
         LEFT JOIN utente u ON ac.id_utente = u.id_utente
         WHERE ac.id_proposta = ?
         ORDER BY c.anno_corso, c.sezione"
    );
    $stmt_ad->execute([$id_proposta_sel]);
    $adesioni = $stmt_ad->fetchAll();

    // Accompagnatori per ogni adesione
    foreach ($adesioni as &$ad) {
        $sug = $db->prepare(
                "SELECT aas.*, u.nome, u.cognome
             FROM adesione_accompagnatori_suggeriti aas
             JOIN utente u ON aas.id_utente = u.id_utente
             WHERE aas.id_adesione = ?"
        );
        $sug->execute([$ad['id_adesione']]);
        $ad['suggeriti'] = $sug->fetchAll();
    }
    unset($ad);

    // Classi già aderenti
    $id_classi_aderenti = array_column($adesioni, 'id_classe');

    // Classi disponibili per aggiungere adesione
    if (isCoordinatore()) {
        // Solo le classi del coordinatore non ancora aderenti
        $sql_c = "SELECT c.*, t.nome_tipo, t.sigla FROM possiede p
                  JOIN classe c ON p.id_classe = c.id_classe
                  LEFT JOIN tipo_istituto t ON c.id_tipo_istituto = t.id_tipo_istituto
                  WHERE p.id_utente = ?";
        $params = [$utente['id_utente']];
        if (!empty($id_classi_aderenti)) {
            $pl = implode(',', array_fill(0, count($id_classi_aderenti), '?'));
            $sql_c .= " AND c.id_classe NOT IN ($pl)";
            $params = array_merge($params, $id_classi_aderenti);
        }
        $sql_c .= " ORDER BY c.anno_corso, c.sezione";
        $stmt_c = $db->prepare($sql_c);
        $stmt_c->execute($params);
        $mie_classi_disponibili = $stmt_c->fetchAll();
    } else {
        // Admin: tutte le classi non ancora aderenti
        if (!empty($id_classi_aderenti)) {
            $pl = implode(',', array_fill(0, count($id_classi_aderenti), '?'));
            $stmt_c = $db->prepare(
                    "SELECT c.*, t.nome_tipo, t.sigla FROM classe c
                 LEFT JOIN tipo_istituto t ON c.id_tipo_istituto = t.id_tipo_istituto
                 WHERE c.id_classe NOT IN ($pl) ORDER BY c.anno_corso, c.sezione"
            );
            $stmt_c->execute($id_classi_aderenti);
        } else {
            $stmt_c = $db->query(
                    "SELECT c.*, t.nome_tipo, t.sigla FROM classe c
                 LEFT JOIN tipo_istituto t ON c.id_tipo_istituto = t.id_tipo_istituto
                 ORDER BY c.anno_corso, c.sezione"
            );
        }
        $mie_classi_disponibili = $stmt_c->fetchAll();
    }
}

// Docenti: prima quelli che insegnano nelle classi già aderenti, poi gli altri
if (!empty($id_classi_aderenti)) {
    $ph_doc = implode(',', array_fill(0, count($id_classi_aderenti), '?'));
    $stmt_doc = $db->prepare(
            "SELECT DISTINCT u.id_utente, u.nome, u.cognome, 1 as priorita
         FROM utente u JOIN possiede p ON u.id_utente = p.id_utente
         WHERE p.id_classe IN ($ph_doc) AND u.stato_attivo = 1
         UNION
         SELECT u.id_utente, u.nome, u.cognome, 0 as priorita
         FROM utente u
         WHERE u.stato_attivo = 1
         AND u.id_utente NOT IN (
             SELECT DISTINCT p2.id_utente FROM possiede p2 WHERE p2.id_classe IN ($ph_doc)
         )
         ORDER BY priorita DESC, cognome, nome"
    );
    $stmt_doc->execute(array_merge($id_classi_aderenti, $id_classi_aderenti));
    $tutti_docenti = $stmt_doc->fetchAll();
} else {
    $tutti_docenti = $db->query(
            "SELECT id_utente, nome, cognome, 0 as priorita FROM utente WHERE stato_attivo=1 ORDER BY cognome, nome"
    )->fetchAll();
}

$pagina_attiva      = 'adesioni';
$titolo_pagina      = 'Adesioni classi';
$sottotitolo_pagina = 'Gestisci le adesioni alle proposte';
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Adesioni — Gestionale Gite</title>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Instrument+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
        :root{--blu:#0a1628;--blu-mid:#112240;--blu-card:#0d1f3c;--oro:#c9a84c;--oro-light:#e8c97a;--bianco:#f0ede6;--grigio:#8a9bb5;--verde:#4caf82;--rosso:#e05c5c;--sidebar-w:260px}
        html,body{height:100%;background:var(--blu);color:var(--bianco);font-family:'Instrument Sans',sans-serif}

        .proposta-tabs{display:flex;gap:10px;margin-bottom:28px;flex-wrap:wrap}
        .proposta-tab{padding:10px 20px;border-radius:12px;font-size:.85rem;text-decoration:none;border:1px solid rgba(201,168,76,.2);color:var(--grigio);transition:all .2s;display:flex;flex-direction:column;gap:3px}
        .proposta-tab:hover{background:rgba(201,168,76,.08);color:var(--bianco)}
        .proposta-tab.attivo{background:rgba(201,168,76,.12);color:var(--oro);border-color:var(--oro)}
        .proposta-tab-nome{font-weight:500}
        .proposta-tab-sub{font-size:.72rem;opacity:.7}

        .proposta-detail{background:var(--blu-card);border:1px solid rgba(201,168,76,.2);border-radius:14px;padding:24px;margin-bottom:24px;position:relative;overflow:hidden}
        .proposta-detail::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;background:linear-gradient(90deg,var(--oro),transparent)}
        .proposta-detail-title{font-family:'Instrument Serif',serif;font-size:1.5rem;margin-bottom:6px}
        .proposta-detail-meta{display:flex;gap:12px;flex-wrap:wrap;margin-top:16px}
        .detail-item{background:rgba(255,255,255,.04);border-radius:8px;padding:10px 14px;min-width:100px}
        .detail-item label{display:block;font-size:.68rem;text-transform:uppercase;letter-spacing:.1em;color:var(--grigio);margin-bottom:4px}
        .detail-item span{font-size:.9rem;font-weight:500}
        .detail-item.verde{background:rgba(76,175,130,.08);border:1px solid rgba(76,175,130,.15)}
        .detail-item.verde span{color:var(--verde)}

        .adesioni-lista{display:flex;flex-direction:column;gap:12px}
        .adesione-card{background:var(--blu-card);border:1px solid rgba(201,168,76,.1);border-radius:12px;overflow:hidden;transition:border-color .2s}
        .adesione-card:hover{border-color:rgba(201,168,76,.25)}
        .adesione-header{padding:16px 20px;display:flex;align-items:center;justify-content:space-between;cursor:pointer;user-select:none}
        .adesione-header:hover{background:rgba(255,255,255,.02)}
        .adesione-sx{display:flex;align-items:center;gap:14px}
        .adesione-badge{width:48px;height:48px;border-radius:10px;background:rgba(201,168,76,.1);border:1px solid rgba(201,168,76,.2);display:flex;align-items:center;justify-content:center;font-family:'Instrument Serif',serif;font-size:1.2rem;color:var(--oro);flex-shrink:0}
        .adesione-nome{font-size:.95rem;font-weight:500;margin-bottom:3px}
        .adesione-meta{font-size:.75rem;color:var(--grigio);display:flex;gap:10px;flex-wrap:wrap}
        .adesione-dx{display:flex;align-items:center;gap:10px}
        .adesione-num{background:rgba(255,255,255,.04);border-radius:6px;padding:4px 10px;font-size:.75rem;text-align:center}
        .adesione-num strong{display:block;font-size:.95rem;color:var(--bianco)}
        .chevron{color:var(--grigio);transition:transform .2s;font-size:.75rem}
        .adesione-card.aperta .chevron{transform:rotate(180deg)}

        .adesione-body{display:none;padding:16px 20px;border-top:1px solid rgba(255,255,255,.05)}
        .adesione-card.aperta .adesione-body{display:block}

        .accomp-section{margin-top:14px}
        .accomp-title{font-size:.75rem;text-transform:uppercase;letter-spacing:.1em;color:var(--grigio);margin-bottom:8px}
        .accomp-lista{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:10px}
        .accomp-tag{display:flex;align-items:center;gap:8px;background:rgba(76,175,130,.1);border:1px solid rgba(76,175,130,.2);color:var(--verde);padding:5px 12px;border-radius:8px;font-size:.78rem}
        .accomp-remove{background:none;border:none;color:rgba(76,175,130,.5);cursor:pointer;font-size:.85rem;padding:0;line-height:1;transition:color .2s}
        .accomp-remove:hover{color:var(--rosso)}
        .accomp-form{display:flex;gap:8px;flex-wrap:wrap;align-items:center;padding-top:10px;border-top:1px solid rgba(255,255,255,.04)}
        .form-select-sm{background:rgba(255,255,255,.04);border:1px solid rgba(201,168,76,.2);border-radius:8px;padding:7px 12px;font-size:.82rem;font-family:'Instrument Sans',sans-serif;color:var(--bianco);outline:none}
        .form-select-sm option{background:var(--blu-mid)}
        .form-input-sm{background:rgba(255,255,255,.04);border:1px solid rgba(201,168,76,.2);border-radius:8px;padding:7px 12px;font-size:.82rem;font-family:'Instrument Sans',sans-serif;color:var(--bianco);outline:none;width:150px}
        .form-input-sm::placeholder{color:rgba(138,155,181,.4)}

        .modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,.7);z-index:200;display:flex;align-items:center;justify-content:center;padding:20px;backdrop-filter:blur(4px)}
        .modal{background:var(--blu-mid);border:1px solid rgba(201,168,76,.2);border-radius:16px;width:100%;max-width:500px;max-height:90vh;overflow-y:auto;animation:slideUp .3s ease}
        .modal-header{padding:24px 28px;border-bottom:1px solid rgba(201,168,76,.1);display:flex;align-items:center;justify-content:space-between}
        .modal-header h2{font-family:'Instrument Serif',serif;font-size:1.3rem;font-weight:400}
        .modal-close{background:none;border:none;color:var(--grigio);font-size:1.4rem;cursor:pointer}
        .modal-body{padding:28px}
        .modal-footer{padding:20px 28px;border-top:1px solid rgba(201,168,76,.1);display:flex;justify-content:flex-end;gap:12px}
        .form-gruppo{margin-bottom:18px}
        .form-label{display:block;font-size:.75rem;letter-spacing:.1em;text-transform:uppercase;color:var(--grigio);margin-bottom:8px}
        .form-input,.form-select,.form-textarea{width:100%;background:rgba(255,255,255,.04);border:1px solid rgba(201,168,76,.2);border-radius:8px;padding:11px 14px;font-size:.9rem;font-family:'Instrument Sans',sans-serif;color:var(--bianco);outline:none;transition:border-color .2s}
        .form-input:focus,.form-select:focus,.form-textarea:focus{border-color:var(--oro)}
        .form-input::placeholder,.form-textarea::placeholder{color:rgba(138,155,181,.4)}
        .form-select option{background:var(--blu-mid)}
        .form-textarea{resize:vertical;min-height:70px}

        .vuoto{text-align:center;padding:50px 20px;color:var(--grigio)}
        .vuoto-icona{font-size:2.5rem;margin-bottom:12px;opacity:.5}
        .avviso-coord{background:rgba(201,168,76,.08);border:1px solid rgba(201,168,76,.2);border-radius:8px;padding:10px 16px;font-size:.82rem;color:var(--oro-light);margin-bottom:16px}

        @keyframes slideUp{from{opacity:0;transform:translateY(30px)}to{opacity:1;transform:translateY(0)}}
        @keyframes fadeInUp{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}
    </style>
</head>
<body>
<?php require_once __DIR__ . '/sidebar.php'; ?>

<div class="contenuto">
    <?php if ($successo): ?><div class="messaggio messaggio-ok">✓ <?= htmlspecialchars($successo) ?></div><?php endif; ?>
    <?php if ($errore): ?><div class="messaggio messaggio-err">⚠ <?= htmlspecialchars($errore) ?></div><?php endif; ?>

    <?php if (empty($proposte_vis)): ?>
        <div class="vuoto">
            <div class="vuoto-icona">📋</div>
            <p>Nessuna proposta aperta al momento.</p>
            <a href="proposte.php" class="btn btn-primary" style="margin-top:20px">Vai alle proposte →</a>
        </div>
    <?php else: ?>

        <!-- TABS PROPOSTE -->
        <div class="proposta-tabs">
            <?php foreach ($proposte_vis as $pr): ?>
                <a href="adesioni.php?proposta=<?= $pr['id_proposta'] ?>"
                   class="proposta-tab <?= $id_proposta_sel == $pr['id_proposta'] ? 'attivo' : '' ?>">
                    <span class="proposta-tab-nome"><?= htmlspecialchars($pr['titolo']) ?></span>
                    <span class="proposta-tab-sub">🏫 <?= $pr['num_classi'] ?> classi · 👥 <?= $pr['tot_studenti'] ?> studenti</span>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($proposta_corrente): ?>

            <!-- BANNER SOLA LETTURA (proposta approvata) -->
            <?php if ($proposta_corrente['stato'] === 'chiusa'): ?>
                <div style="background:rgba(76,175,130,.08);border:1px solid rgba(76,175,130,.25);border-radius:10px;padding:12px 18px;margin-bottom:20px;font-size:.85rem;color:var(--verde);display:flex;align-items:center;gap:10px">
                    ✅ <strong>Proposta approvata</strong> — Visualizzazione in sola lettura. Non è più possibile modificare adesioni o accompagnatori.
                </div>
            <?php endif; ?>

            <!-- DETTAGLIO PROPOSTA -->
            <div class="proposta-detail">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:12px">
                    <div>
                        <div class="proposta-detail-title"><?= htmlspecialchars($proposta_corrente['titolo']) ?></div>
                        <div style="font-size:.85rem;color:var(--grigio)">📍 <?= htmlspecialchars($proposta_corrente['destinazione']) ?></div>
                    </div>
                    <div style="display:flex;gap:8px;flex-wrap:wrap">
                        <?php if (isAdmin() && $proposta_corrente['stato'] === 'aperta' && !empty($mie_classi_disponibili)): ?>
                            <button class="btn btn-primary btn-sm" onclick="apriModal()">+ Aggiungi adesione</button>
                        <?php endif; ?>
                        <a href="proposte.php" class="btn btn-outline btn-sm">← Proposte</a>
                    </div>
                </div>
                <div class="proposta-detail-meta">
                    <div class="detail-item">
                        <label>Costo previsto</label>
                        <span>💰 €<?= number_format($proposta_corrente['costo_previsto'],2) ?></span>
                    </div>
                    <?php if ($proposta_corrente['data_part_prevista']): ?>
                        <div class="detail-item">
                            <label>Partenza</label>
                            <span>📅 <?= date('d/m/Y',strtotime($proposta_corrente['data_part_prevista'])) ?></span>
                        </div>
                        <div class="detail-item">
                            <label>Ritorno</label>
                            <span>🏁 <?= date('d/m/Y',strtotime($proposta_corrente['data_rit_prevista'])) ?></span>
                        </div>
                    <?php endif; ?>
                    <div class="detail-item verde">
                        <label>Classi aderenti</label>
                        <span>🏫 <?= $proposta_corrente['num_classi'] ?></span>
                    </div>
                    <div class="detail-item verde">
                        <label>Studenti totali</label>
                        <span>👥 <?= $proposta_corrente['tot_studenti'] ?></span>
                    </div>
                </div>
                <?php if (!empty($proposta_corrente['programma_dettagliato'])): ?>
                    <div style="margin-top:14px;padding-top:14px;border-top:1px solid rgba(255,255,255,.06);font-size:.83rem;color:var(--grigio);line-height:1.6">
                        📝 <?= nl2br(htmlspecialchars($proposta_corrente['programma_dettagliato'])) ?>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (isCoordinatore()): ?>
                <div class="avviso-coord">👁 Stai visualizzando le adesioni in modalità sola lettura.</div>
            <?php endif; ?>

            <!-- LISTA ADESIONI -->
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px">
                <h2 style="font-family:'Instrument Serif',serif;font-size:1.1rem;font-weight:400">
                    Classi aderenti (<?= count($adesioni) ?>)
                </h2>
                <?php if (!empty($adesioni)): ?>
                    <span style="font-size:.75rem;color:var(--grigio)">Clicca per espandere i dettagli</span>
                <?php endif; ?>
            </div>

            <?php if (empty($adesioni)): ?>
                <div class="vuoto" style="padding:40px 20px">
                    <div class="vuoto-icona">🏫</div>
                    <p>Nessuna classe ha ancora aderito</p>
                    <?php if ($proposta_corrente['stato'] === 'aperta' && !empty($mie_classi_disponibili)): ?>
                        <button class="btn btn-primary" style="margin-top:16px" onclick="apriModal()">+ Aggiungi la prima adesione</button>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="adesioni-lista">
                    <?php foreach ($adesioni as $i => $ad): ?>
                        <div class="adesione-card" id="card-<?= $ad['id_adesione'] ?>" style="animation:fadeInUp .3s ease <?= $i*0.04 ?>s both">
                            <div class="adesione-header" onclick="toggleCard(<?= $ad['id_adesione'] ?>)">
                                <div class="adesione-sx">
                                    <div class="adesione-badge"><?= $ad['anno_corso'].$ad['sezione'] ?></div>
                                    <div>
                                        <div class="adesione-nome">
                                            Classe <?= $ad['anno_corso'] ?><?= htmlspecialchars($ad['sezione']) ?>
                                            <?php if ($ad['sigla']): ?><span style="font-size:.75rem;color:var(--grigio);font-weight:400"> <?= htmlspecialchars($ad['sigla']) ?></span><?php endif; ?>
                                        </div>
                                        <div class="adesione-meta">
                                            <?php if ($ad['nome_tipo']): ?><span>🏛 <?= htmlspecialchars($ad['nome_tipo']) ?></span><?php endif; ?>
                                            <span>👤 <?= htmlspecialchars($ad['coord_cognome'].' '.$ad['coord_nome']) ?></span>
                                            <span>🗓 <?= date('d/m/Y',strtotime($ad['data_adesione'])) ?></span>
                                        </div>
                                    </div>
                                </div>
                                <div class="adesione-dx">
                                    <div class="adesione-num" style="<?= $ad['numero_studenti_reali'] == 0 ? 'background:rgba(232,201,122,.1);border:1px solid rgba(232,201,122,.3)' : '' ?>">
                                        <strong style="<?= $ad['numero_studenti_reali'] == 0 ? 'color:var(--oro)' : '' ?>"><?= $ad['numero_studenti_reali'] ?></strong>
                                        <span style="<?= $ad['numero_studenti_reali'] == 0 ? 'color:var(--oro)' : '' ?>">studenti<?= $ad['numero_studenti_reali'] == 0 ? ' ⚠' : '' ?></span>
                                    </div>
                                    <div class="adesione-num">
                                        <strong><?= count($ad['suggeriti']) ?></strong>
                                        accomp.
                                    </div>
                                    <span class="chevron">▼</span>
                                </div>
                            </div>

                            <div class="adesione-body">
                                <!-- MODIFICA STUDENTI — admin può modificare inline -->
                                <?php if (isAdmin() && $proposta_corrente['stato'] !== 'chiusa'): ?>
                                    <form method="POST" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px;background:rgba(201,168,76,.05);border:1px solid rgba(201,168,76,.15);border-radius:8px;padding:12px 14px">
                                        <input type="hidden" name="azione" value="modifica_studenti">
                                        <input type="hidden" name="id_adesione" value="<?= $ad['id_adesione'] ?>">
                                        <div style="flex:1;min-width:120px">
                                            <div style="font-size:.66rem;color:var(--grigio);text-transform:uppercase;letter-spacing:.08em;margin-bottom:4px">Studenti partecipanti<?php if ($ad['num_alunni']): ?> (max <?= $ad['num_alunni'] ?>)<?php endif; ?></div>
                                            <input type="number" name="numero_studenti_reali" value="<?= $ad['numero_studenti_reali'] ?>" min="0" max="<?= $ad['num_alunni'] ?: 99 ?>" class="form-select-sm" style="width:90px" required>
                                        </div>
                                        <div style="flex:2;min-width:160px">
                                            <div style="font-size:.66rem;color:var(--grigio);text-transform:uppercase;letter-spacing:.08em;margin-bottom:4px">Note</div>
                                            <input type="text" name="note" value="<?= htmlspecialchars($ad['note'] ?? '') ?>" placeholder="Note (opzionale)" class="form-select-sm" style="width:100%">
                                        </div>
                                        <div style="padding-top:16px">
                                            <button type="submit" class="btn btn-sm btn-primary">💾 Salva</button>
                                        </div>
                                    </form>
                                <?php else: ?>
                                    <div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:14px">
                                        <div style="background:rgba(255,255,255,.04);border-radius:7px;padding:8px 12px;font-size:.8rem">
                                            <div style="font-size:.66rem;color:var(--grigio);text-transform:uppercase;letter-spacing:.08em;margin-bottom:2px">Studenti partecipanti</div>
                                            <strong><?= $ad['numero_studenti_reali'] ?></strong>
                                            <?php if ($ad['num_alunni']): ?><span style="color:var(--grigio);font-size:.75rem"> / <?= $ad['num_alunni'] ?> totali</span><?php endif; ?>
                                        </div>
                                        <?php if ($ad['note']): ?>
                                            <div style="background:rgba(255,255,255,.04);border-radius:7px;padding:8px 12px;font-size:.8rem;flex:1">
                                                <div style="font-size:.66rem;color:var(--grigio);text-transform:uppercase;letter-spacing:.08em;margin-bottom:2px">Note</div>
                                                <?= htmlspecialchars($ad['note']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <!-- ACCOMPAGNATORI -->
                                <div class="accomp-section">
                                    <div class="accomp-title">Accompagnatori suggeriti</div>
                                    <div class="accomp-lista">
                                        <?php if (empty($ad['suggeriti'])): ?>
                                            <span style="font-size:.78rem;color:var(--grigio);font-style:italic">Nessuno suggerito</span>
                                        <?php else: ?>
                                            <?php foreach ($ad['suggeriti'] as $s): ?>
                                                <div class="accomp-tag">
                                                    👤 <?= htmlspecialchars($s['cognome'].' '.$s['nome']) ?>
                                                    <?php if ($s['nota']): ?><span style="opacity:.6;font-size:.72rem">(<?= htmlspecialchars($s['nota']) ?>)</span><?php endif; ?>
                                                    <?php if ($proposta_corrente['stato'] !== 'chiusa' && isAdmin()): ?>
                                                        <form method="POST" style="display:inline">
                                                            <input type="hidden" name="azione" value="rimuovi_suggerito">
                                                            <input type="hidden" name="id_suggerito" value="<?= $s['id'] ?>">
                                                            <button type="submit" class="accomp-remove">✕</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($proposta_corrente['stato'] !== 'chiusa' && isAdmin()): ?>
                                        <form method="POST" class="accomp-form">
                                            <input type="hidden" name="azione" value="suggerisci">
                                            <input type="hidden" name="id_adesione" value="<?= $ad['id_adesione'] ?>">
                                            <select name="id_utente_doc" class="form-select-sm" required>
                                                <option value="">— Scegli docente —</option>
                                                <?php
                                                $sep_fatto = false;
                                                foreach ($tutti_docenti as $d):
                                                    if (!$sep_fatto && ($d['priorita'] ?? 0) == 0 && !empty($id_classi_aderenti)):
                                                        $sep_fatto = true;
                                                        ?>
                                                        <option disabled>── Altri docenti ──</option>
                                                    <?php endif; ?>
                                                    <option value="<?= $d['id_utente'] ?>">
                                                        <?= htmlspecialchars($d['cognome'].' '.$d['nome']) ?>
                                                        <?= (!empty($id_classi_aderenti) && ($d['priorita'] ?? 0) == 1) ? ' ★' : '' ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <input type="text" name="nota_doc" class="form-input-sm" placeholder="Ruolo (es. Sostegno)">
                                            <button type="submit" class="btn btn-sm btn-verde">+ Suggerisci</button>
                                        </form>
                                    <?php endif; ?>
                                </div>

                                <!-- RIMUOVI -->
                                <?php
                                $posso_rimuovere = isAdmin();
                                if ($posso_rimuovere && $proposta_corrente['stato'] === 'aperta'):
                                    ?>
                                    <div style="margin-top:14px;padding-top:14px;border-top:1px solid rgba(255,255,255,.05)">
                                        <form method="POST" onsubmit="return confirm('Rimuovere l\'adesione della classe <?= $ad['anno_corso'].$ad['sezione'] ?>?')">
                                            <input type="hidden" name="azione" value="rimuovi">
                                            <input type="hidden" name="id_adesione" value="<?= $ad['id_adesione'] ?>">
                                            <button class="btn btn-sm btn-danger">🗑 Rimuovi adesione</button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</div>
</main>
</div>

<!-- MODAL AGGIUNGI ADESIONE -->
<?php if (isAdmin() && $proposta_corrente && $proposta_corrente['stato'] === 'aperta' && !empty($mie_classi_disponibili)): ?>
    <div class="modal-overlay" id="modal" style="display:none" onclick="if(event.target===this){this.style.display='none';document.body.style.overflow=''}">
        <div class="modal">
            <div class="modal-header">
                <h2>Aggiungi adesione</h2>
                <button class="modal-close" onclick="chiudiModal()">✕</button>
            </div>
            <form method="POST">
                <input type="hidden" name="azione" value="aderisci">
                <input type="hidden" name="id_proposta" value="<?= $id_proposta_sel ?>">
                <div class="modal-body">
                    <div class="form-gruppo">
                        <label class="form-label"><?= isCoordinatore() ? 'La tua classe *' : 'Classe *' ?></label>
                        <select class="form-select" name="id_classe" required>
                            <option value="">— Seleziona classe —</option>
                            <?php foreach ($mie_classi_disponibili as $c): ?>
                                <option value="<?= $c['id_classe'] ?>">
                                    <?= $c['anno_corso'].$c['sezione'] ?>
                                    <?= $c['sigla'] ? '('.$c['sigla'].')' : '' ?>
                                    — <?= htmlspecialchars($c['anno_scolastico'] ?? '2025/2026') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-gruppo">
                        <label class="form-label">Numero studenti partecipanti *</label>
                        <input class="form-input" type="number" name="numero_studenti_reali" min="1" max="40" placeholder="Es. 22" required>
                    </div>
                    <div class="form-gruppo">
                        <label class="form-label">Note (opzionale)</label>
                        <textarea class="form-textarea" name="note" placeholder="Esigenze particolari, allergie, ecc..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="chiudiModal()">Annulla</button>
                    <button type="submit" class="btn btn-primary">Conferma adesione →</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<script>
    function apriModal(){document.getElementById('modal').style.display='flex';document.body.style.overflow='hidden'}
    function chiudiModal(){document.getElementById('modal').style.display='none';document.body.style.overflow=''}
    function toggleCard(id){document.getElementById('card-'+id).classList.toggle('aperta')}
</script>
</body>
</html>