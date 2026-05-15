<?php
session_start();
if (!isset($_SESSION['utente'])) { header('Location: login.php'); exit; }
require_once __DIR__ . '/autoload.php';
require_once __DIR__ . '/auth.php';

$utente = $_SESSION['utente'];
$ruolo  = getRuolo();

try {
    $db = Database::getInstance();

    // Classi dell'utente loggato (per coordinatore e docente)
    $mie_classi = [];
    $mie_classi_ids = [];
    if (isCoordinatore() || isDocente()) {
        $s = $db->prepare(
                "SELECT c.*, t.nome_tipo, t.sigla, p.tipo_ruolo
             FROM possiede p
             JOIN classe c ON p.id_classe = c.id_classe
             LEFT JOIN tipo_istituto t ON c.id_tipo_istituto = t.id_tipo_istituto
             WHERE p.id_utente = ?
             AND (p.data_fine IS NULL OR p.data_fine >= CURDATE())
             ORDER BY c.anno_corso, c.sezione"
        );
        $s->execute([$utente['id_utente']]);
        $mie_classi = $s->fetchAll();
        $mie_classi_ids = array_column($mie_classi, 'id_classe');
    }

    if (isAdmin()) {
        $tot_proposte      = $db->query("SELECT COUNT(*) FROM viaggio_proposta")->fetchColumn();
        $tot_viaggi        = $db->query("SELECT COUNT(*) FROM viaggio_programmato")->fetchColumn();
        $tot_classi        = $db->query("SELECT COUNT(*) FROM classe")->fetchColumn();
        $tot_utenti        = $db->query("SELECT COUNT(*) FROM utente")->fetchColumn();
        $proposte_aperte   = $db->query("SELECT COUNT(*) FROM viaggio_proposta WHERE stato='aperta'")->fetchColumn();
        $proposte_attesa   = $db->query("SELECT COUNT(*) FROM viaggio_proposta WHERE stato='in_approvazione'")->fetchColumn();
        $viaggi_confermati = $db->query("SELECT COUNT(*) FROM viaggio_programmato WHERE stato_viaggio='confermato'")->fetchColumn();
        $ultime_proposte   = $db->query("SELECT * FROM viaggio_proposta ORDER BY data_creazione DESC LIMIT 5")->fetchAll();
        $prossimi_viaggi   = $db->query(
                "SELECT vp.*, COALESCE(vpr.titolo, vp.codice_pratica) as titolo, COALESCE(vp.destinazione, vpr.destinazione) as destinazione
             FROM viaggio_programmato vp
             LEFT JOIN viaggio_proposta vpr ON vp.id_proposta = vpr.id_proposta
             WHERE vp.data_part_reale >= CURDATE() ORDER BY vp.data_part_reale ASC LIMIT 5"
        )->fetchAll();

    } elseif (isCoordinatore()) {
        $proposte_aperte   = $db->query("SELECT COUNT(*) FROM viaggio_proposta WHERE stato='aperta'")->fetchColumn();
        $proposte_attesa   = 0;
        $tot_proposte = $tot_viaggi = $tot_classi = $tot_utenti = $viaggi_confermati = 0;

        if (!empty($mie_classi_ids)) {
            $ph = implode(',', array_fill(0, count($mie_classi_ids), '?'));
            $s = $db->prepare("SELECT * FROM viaggio_proposta WHERE id_utente=? OR id_proposta IN (SELECT id_proposta FROM target WHERE id_classe IN ($ph)) ORDER BY data_creazione DESC LIMIT 5");
            $s->execute(array_merge([$utente['id_utente']], $mie_classi_ids));
            $ultime_proposte = $s->fetchAll();
            $s2 = $db->prepare(
                    "SELECT vp.*, COALESCE(vpr.titolo, vp.codice_pratica) as titolo, COALESCE(vp.destinazione, vpr.destinazione) as destinazione
                 FROM viaggio_programmato vp LEFT JOIN viaggio_proposta vpr ON vp.id_proposta = vpr.id_proposta
                 WHERE vp.data_part_reale >= CURDATE() ORDER BY vp.data_part_reale ASC LIMIT 5"
            );
            $s2->execute();
            $prossimi_viaggi = $s2->fetchAll();
        } else {
            $s = $db->prepare("SELECT * FROM viaggio_proposta WHERE id_utente=? ORDER BY data_creazione DESC LIMIT 5");
            $s->execute([$utente['id_utente']]);
            $ultime_proposte = $s->fetchAll();
            $prossimi_viaggi = [];
        }
        $proposte_in_attesa = [];

    } elseif (isDocente()) {
        $tot_proposte = $tot_viaggi = $tot_classi = $tot_utenti = 0;
        $proposte_aperte = $viaggi_confermati = $proposte_attesa = 0;
        $proposte_in_attesa = [];

        if (!empty($mie_classi_ids)) {
            $ph = implode(',', array_fill(0, count($mie_classi_ids), '?'));
            // Proposte: aperte/chiuse con sue classi come target o aderenti
            $s = $db->prepare(
                    "SELECT DISTINCT vp.* FROM viaggio_proposta vp
                 WHERE vp.stato IN ('aperta','chiusa')
                 AND (vp.id_proposta IN (SELECT t.id_proposta FROM target t WHERE t.id_classe IN ($ph))
                      OR vp.id_proposta IN (SELECT ac.id_proposta FROM adesione_classe ac WHERE ac.id_classe IN ($ph)))
                 ORDER BY vp.data_creazione DESC LIMIT 5"
            );
            $s->execute(array_merge($mie_classi_ids, $mie_classi_ids));
            $ultime_proposte = $s->fetchAll();
            // Viaggi: solo con sue classi partecipanti
            $s2 = $db->prepare(
                    "SELECT vp.*, COALESCE(vpr.titolo, vp.codice_pratica) as titolo, COALESCE(vp.destinazione, vpr.destinazione) as destinazione
                 FROM viaggio_programmato vp LEFT JOIN viaggio_proposta vpr ON vp.id_proposta = vpr.id_proposta
                 WHERE vp.data_part_reale >= CURDATE()
                 AND vp.id_viaggio IN (SELECT pc.id_viaggio FROM parte_cipa pc WHERE pc.id_classe IN ($ph))
                 ORDER BY vp.data_part_reale ASC LIMIT 5"
            );
            $s2->execute($mie_classi_ids);
            $prossimi_viaggi = $s2->fetchAll();
        } else {
            $ultime_proposte = [];
            $prossimi_viaggi = [];
        }
    } else {
        $tot_proposte = $tot_viaggi = $tot_classi = $tot_utenti = 0;
        $proposte_aperte = $viaggi_confermati = $proposte_attesa = 0;
        $ultime_proposte = $prossimi_viaggi = $proposte_in_attesa = [];
    }

    // Proposte in attesa di approvazione (per admin)
    $proposte_in_attesa = [];
    if (isAdmin() && $proposte_attesa > 0) {
        $proposte_in_attesa = $db->query(
                "SELECT * FROM viaggio_proposta WHERE stato='in_approvazione' ORDER BY data_creazione DESC LIMIT 3"
        )->fetchAll();
    }

} catch (Exception $e) {
    $tot_proposte = $tot_viaggi = $tot_classi = $tot_utenti = 0;
    $proposte_aperte = $viaggi_confermati = $proposte_attesa = 0;
    $ultime_proposte = $prossimi_viaggi = $mie_classi = $proposte_in_attesa = [];
}

$stati_colori = [
        'bozza'           => '#8a9bb5',
        'in_approvazione' => '#e8c97a',
        'aperta'          => '#4caf82',
        'chiusa'          => '#4caf82',
];

$pagina_attiva      = 'dashboard';
$titolo_pagina      = 'Dashboard';
$sottotitolo_pagina = 'Benvenuto nel gestionale gite scolastiche';
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — Gestionale Gite</title>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Instrument+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        .stats-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:20px;margin-bottom:36px}
        .stat-card{background:var(--blu-card);border:1px solid rgba(201,168,76,.1);border-radius:14px;padding:24px;position:relative;overflow:hidden;transition:transform .2s,border-color .2s}
        .stat-card:hover{transform:translateY(-2px);border-color:rgba(201,168,76,.25)}
        .stat-card::before{content:'';position:absolute;top:0;left:0;right:0;height:2px}
        .stat-card.oro::before{background:linear-gradient(90deg,var(--oro),transparent)}
        .stat-card.verde::before{background:linear-gradient(90deg,var(--verde),transparent)}
        .stat-card.blu-s::before{background:linear-gradient(90deg,#6495ed,transparent)}
        .stat-card.viola::before{background:linear-gradient(90deg,#a78bfa,transparent)}
        .stat-card.giallo::before{background:linear-gradient(90deg,#e8c97a,transparent)}
        .stat-num{font-family:'Instrument Serif',serif;font-size:2.4rem;line-height:1;margin-bottom:6px}
        .stat-label{font-size:.8rem;color:var(--grigio)}
        .stat-sub{font-size:.72rem;color:var(--grigio);margin-top:4px;opacity:.7}
        .stat-icon{position:absolute;top:20px;right:20px;font-size:1.6rem;opacity:.2}
        .sezione-titolo{font-family:'Instrument Serif',serif;font-size:1.1rem;font-weight:400;margin-bottom:14px;display:flex;align-items:center;gap:8px}
        .due-col{display:grid;grid-template-columns:1fr 1fr;gap:24px}
        @media(max-width:900px){.due-col{grid-template-columns:1fr}}
        .tabella-card{background:var(--blu-card);border:1px solid rgba(201,168,76,.1);border-radius:12px;overflow:hidden}
        .tabella-card table{width:100%;border-collapse:collapse}
        .tabella-card th{padding:12px 16px;font-size:.72rem;text-transform:uppercase;letter-spacing:.1em;color:var(--grigio);border-bottom:1px solid rgba(255,255,255,.06);text-align:left;font-weight:500}
        .tabella-card td{padding:12px 16px;font-size:.85rem;border-bottom:1px solid rgba(255,255,255,.04)}
        .tabella-card tr:last-child td{border-bottom:none}
        .tabella-card tr:hover td{background:rgba(255,255,255,.02)}
        .vuoto-tabella{padding:32px;text-align:center;color:var(--grigio);font-size:.85rem;font-style:italic}
        .avviso{border-radius:10px;padding:14px 18px;margin-bottom:24px;font-size:.875rem}
        .avviso-coord{background:rgba(201,168,76,.08);border:1px solid rgba(201,168,76,.2);color:var(--oro-light)}
        .avviso-docente{background:rgba(100,149,237,.08);border:1px solid rgba(100,149,237,.2);color:#6495ed}
        .avviso-admin{background:rgba(224,92,92,.08);border:1px solid rgba(224,92,92,.2);color:#f08080}
        .classi-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px;margin-bottom:28px}
        .classe-mini{background:var(--blu-card);border:1px solid rgba(201,168,76,.1);border-radius:10px;padding:16px;text-align:center;transition:all .2s}
        .classe-mini:hover{border-color:rgba(201,168,76,.3);transform:translateY(-2px)}
        .classe-mini-nome{font-family:'Instrument Serif',serif;font-size:1.8rem;color:var(--oro);line-height:1}
        .classe-mini-tipo{font-size:.7rem;color:var(--grigio);margin-top:4px;text-transform:uppercase;letter-spacing:.08em}
        .classe-mini-ruolo{font-size:.72rem;color:var(--verde);margin-top:6px}
        .attesa-card{background:rgba(232,201,122,.06);border:1px solid rgba(232,201,122,.2);border-radius:10px;padding:14px 18px;margin-bottom:10px;display:flex;align-items:center;justify-content:space-between;gap:12px}
        .attesa-card-info{flex:1}
        .attesa-card-titolo{font-size:.9rem;font-weight:500;margin-bottom:2px}
        .attesa-card-meta{font-size:.75rem;color:var(--grigio)}
    </style>
</head>
<body>
<?php require_once __DIR__ . '/sidebar.php'; ?>

<div class="contenuto">

    <?php if (isDocente()): ?>
        <div class="avviso avviso-docente">👁 Modalità <strong>Docente</strong> — puoi visualizzare proposte e viaggi.</div>
    <?php elseif (isCoordinatore()): ?>
        <div class="avviso avviso-coord">🎓 Modalità <strong>Coordinatore</strong> — puoi creare proposte e gestire le adesioni delle tue classi.</div>
    <?php endif; ?>

    <?php if (isAdmin() && $proposte_attesa > 0): ?>
        <div class="avviso avviso-admin">
            ⏳ Ci sono <strong><?= $proposte_attesa ?> proposta<?= $proposte_attesa > 1 ? 'e' : '' ?></strong> in attesa di approvazione.
            <a href="proposte.php?stato=in_approvazione" style="color:#f08080;margin-left:8px;font-weight:500">Vai alle proposte →</a>
        </div>
    <?php endif; ?>

    <!-- STATISTICHE -->
    <div class="stats-grid">
        <div class="stat-card oro">
            <div class="stat-icon">📋</div>
            <div class="stat-num"><?= $tot_proposte ?></div>
            <div class="stat-label">Proposte totali</div>
            <div class="stat-sub"><?= $proposte_aperte ?> aperte · <?= $proposte_attesa ?> in attesa</div>
        </div>
        <div class="stat-card verde">
            <div class="stat-icon">✈️</div>
            <div class="stat-num"><?= $tot_viaggi ?></div>
            <div class="stat-label">Viaggi programmati</div>
            <div class="stat-sub"><?= $viaggi_confermati ?> confermati</div>
        </div>
        <div class="stat-card blu-s">
            <div class="stat-icon">🏫</div>
            <div class="stat-num"><?= $tot_classi ?></div>
            <div class="stat-label">Classi registrate</div>
        </div>
        <?php if (isAdmin()): ?>
            <div class="stat-card viola">
                <div class="stat-icon">👥</div>
                <div class="stat-num"><?= $tot_utenti ?></div>
                <div class="stat-label">Utenti nel sistema</div>
            </div>
        <?php elseif (isCoordinatore() || isDocente()): ?>
            <div class="stat-card giallo">
                <div class="stat-icon">🏫</div>
                <div class="stat-num"><?= count($mie_classi) ?></div>
                <div class="stat-label">Le mie classi</div>
            </div>
        <?php endif; ?>
    </div>

    <?php if ((isCoordinatore() || isDocente()) && !empty($mie_classi)): ?>
        <h2 class="sezione-titolo">🏫 Le mie classi</h2>
        <div class="classi-grid">
            <?php foreach ($mie_classi as $c): ?>
                <div class="classe-mini">
                    <div class="classe-mini-nome"><?= htmlspecialchars($c['anno_corso'].$c['sezione']) ?></div>
                    <div class="classe-mini-tipo"><?= htmlspecialchars($c['sigla'] ?? $c['nome_tipo'] ?? '—') ?></div>
                    <div class="classe-mini-ruolo"><?= htmlspecialchars($c['tipo_ruolo'] ?? '') ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (isAdmin() && !empty($proposte_in_attesa)): ?>
        <h2 class="sezione-titolo" style="margin-bottom:12px">⏳ Proposte in attesa di approvazione</h2>
        <?php foreach ($proposte_in_attesa as $pa): ?>
            <div class="attesa-card">
                <div class="attesa-card-info">
                    <div class="attesa-card-titolo"><?= htmlspecialchars($pa['titolo']) ?></div>
                    <div class="attesa-card-meta">📍 <?= htmlspecialchars($pa['destinazione']) ?> · 💰 €<?= number_format($pa['costo_previsto'],2) ?></div>
                </div>
                <div style="display:flex;gap:6px">
                    <form method="POST" action="proposte.php">
                        <input type="hidden" name="azione" value="cambia_stato">
                        <input type="hidden" name="id_proposta" value="<?= $pa['id_proposta'] ?>">
                        <input type="hidden" name="nuovo_stato" value="aperta">
                        <button class="btn btn-sm" style="background:rgba(76,175,130,.15);color:var(--verde);border:1px solid rgba(76,175,130,.2)">✅ Approva</button>
                    </form>
                    <form method="POST" action="proposte.php" onsubmit="return confirm('Rifiutare?')">
                        <input type="hidden" name="azione" value="cambia_stato">
                        <input type="hidden" name="id_proposta" value="<?= $pa['id_proposta'] ?>">
                        <input type="hidden" name="nuovo_stato" value="bozza">
                        <button class="btn btn-sm btn-danger">❌ Rifiuta</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
        <div style="margin-bottom:28px"></div>
    <?php endif; ?>

    <!-- DUE TABELLE -->
    <div class="due-col">
        <div>
            <h2 class="sezione-titolo">📋 Ultime proposte</h2>
            <div class="tabella-card">
                <?php if (empty($ultime_proposte)): ?>
                    <div class="vuoto-tabella">Nessuna proposta</div>
                <?php else: ?>
                    <table>
                        <thead><tr><th>Titolo</th><th>Stato</th><th>Data</th></tr></thead>
                        <tbody>
                        <?php foreach ($ultime_proposte as $p): ?>
                            <tr>
                                <td><?= htmlspecialchars($p['titolo']) ?></td>
                                <td>
                                    <span class="badge" style="background:<?= ($stati_colori[$p['stato']] ?? '#8a9bb5') ?>22;color:<?= ($stati_colori[$p['stato']] ?? '#8a9bb5') ?>">
                                        <?php
                                        $stati_label = ['bozza'=>'Bozza','in_approvazione'=>'In approvazione','aperta'=>'Aperta','chiusa'=>'Approvata'];
                                        echo $stati_label[$p['stato']] ?? ucfirst(str_replace('_',' ',$p['stato']));
                                        ?>
                                    </span>
                                </td>
                                <td style="color:var(--grigio);font-size:.78rem"><?= date('d/m/Y',strtotime($p['data_creazione'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
        <div>
            <h2 class="sezione-titolo">✈️ Prossimi viaggi</h2>
            <div class="tabella-card">
                <?php if (empty($prossimi_viaggi)): ?>
                    <div class="vuoto-tabella">Nessun viaggio in programma</div>
                <?php else: ?>
                    <table>
                        <thead><tr><th>Viaggio</th><th>Partenza</th><th>Stato</th></tr></thead>
                        <tbody>
                        <?php foreach ($prossimi_viaggi as $v): ?>
                            <tr>
                                <td><?= htmlspecialchars($v['titolo'] ?? $v['codice_pratica']) ?></td>
                                <td style="font-size:.78rem;color:var(--grigio)"><?= date('d/m/Y',strtotime($v['data_part_reale'])) ?></td>
                        <?php
                        $stati_colori_viaggi = [
                            'pianificato' => ['bg'=>'rgba(138,155,181,.15)','fg'=>'#8a9bb5'],
                            'confermato'  => ['bg'=>'rgba(76,175,130,.15)', 'fg'=>'#4caf82'],
                            'concluso'    => ['bg'=>'rgba(201,168,76,.15)', 'fg'=>'#c9a84c'],
                            'annullato'   => ['bg'=>'rgba(224,92,92,.15)',  'fg'=>'#e05c5c'],
                        ];
                        $sc = $stati_colori_viaggi[$v['stato_viaggio']] ?? ['bg'=>'rgba(76,175,130,.15)','fg'=>'#4caf82'];
                        ?>
                                <td>
                                    <span class="badge" style="background:<?= $sc['bg'] ?>;color:<?= $sc['fg'] ?>"><?= ucfirst($v['stato_viaggio']) ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>
</main>
</div>
</body>
</html>