<?php
// sidebar.php — Componente condiviso: Sidebar + Topbar

// Legge i dati COMPLETI dell'utente loggato dalla sessione
$utente = $_SESSION['utente'];

// Ottiene il ruolo numerico dell'utente tramite auth.php
$ruolo  = getRuolo();

// Valore di default per la pagina attiva
$pagina_attiva = $pagina_attiva ?? '';
?>

<style>
    *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}

    :root{
        --blu:#0a1628;
        --blu-mid:#112240;
        --blu-card:#0d1f3c;
        --oro:#c9a84c;
        --oro-light:#e8c97a;
        --bianco:#f0ede6;
        --grigio:#8a9bb5;
        --verde:#4caf82;
        --rosso:#e05c5c;
        --sidebar-w:260px;
    }

    html,body{height:100%;background:var(--blu);color:var(--bianco);font-family:'Instrument Sans',sans-serif}
    .layout{display:flex;min-height:100vh}

    .sidebar{width:var(--sidebar-w);background:var(--blu-mid);border-right:1px solid rgba(201,168,76,.1);display:flex;flex-direction:column;position:fixed;top:0;left:0;bottom:0;z-index:100}
    .sidebar-logo{padding:16px 12px;border-bottom:1px solid rgba(201,168,76,.1);display:flex;justify-content:center;align-items:center}
    .sidebar-logo img{height:52px;width:auto;object-fit:contain}
    .sidebar-nav{padding:20px 12px;flex:1;overflow-y:auto}
    .nav-section{margin-bottom:24px}
    .nav-section-label{font-size:.65rem;letter-spacing:.15em;text-transform:uppercase;color:var(--grigio);padding:0 12px;margin-bottom:8px;opacity:.7}
    .nav-link{display:flex;align-items:center;gap:12px;padding:10px 12px;border-radius:8px;color:var(--grigio);text-decoration:none;font-size:.875rem;transition:all .2s;margin-bottom:2px}
    .nav-link:hover{background:rgba(201,168,76,.08);color:var(--bianco)}
    .nav-link.attivo{background:rgba(201,168,76,.12);color:var(--oro)}
    .nav-link .icona{width:20px;text-align:center;font-size:1rem}

    .main{margin-left:var(--sidebar-w);flex:1;display:flex;flex-direction:column}

    .topbar{padding:0 36px;height:64px;border-bottom:1px solid rgba(201,168,76,.08);display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;background:var(--blu);z-index:50}
    .topbar-titolo h1{font-family:'Instrument Serif',serif;font-size:1.4rem;font-weight:400}
    .topbar-titolo p{font-size:.8rem;color:var(--grigio);margin-top:1px}

    /* PROFILO */
    .profilo-wrap{position:relative}
    .profilo-btn{display:flex;align-items:center;gap:10px;padding:8px 14px;border-radius:10px;cursor:pointer;border:1px solid rgba(201,168,76,.15);background:rgba(255,255,255,.03);transition:all .2s;user-select:none}
    .profilo-btn:hover{background:rgba(201,168,76,.08);border-color:rgba(201,168,76,.3)}
    .profilo-avatar{width:34px;height:34px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.8rem;font-weight:600;flex-shrink:0}
    .profilo-info{text-align:left}
    .profilo-nome{font-size:.85rem;font-weight:500;line-height:1.2}
    .profilo-ruolo{font-size:.7rem;color:var(--grigio)}
    .profilo-chevron{font-size:.7rem;color:var(--grigio);transition:transform .2s;margin-left:4px}
    .profilo-btn.aperto .profilo-chevron{transform:rotate(180deg)}

    /* DROPDOWN */
    .profilo-dropdown{position:absolute;top:calc(100% + 8px);right:0;width:240px;background:var(--blu-mid);border:1px solid rgba(201,168,76,.2);border-radius:12px;overflow:hidden;box-shadow:0 8px 32px rgba(0,0,0,.4);z-index:200;animation:dropDown .2s ease;display:none}
    .profilo-dropdown.visibile{display:block}
    .dropdown-header{padding:14px 16px;border-bottom:1px solid rgba(201,168,76,.1);background:rgba(201,168,76,.05)}
    .dropdown-header-nome{font-weight:500;font-size:.9rem;margin-bottom:2px}
    .dropdown-header-email{font-size:.75rem;color:var(--grigio);word-break:break-all}
    .dropdown-header-badge{display:inline-block;margin-top:6px;padding:2px 10px;border-radius:12px;font-size:.7rem;font-weight:500}
    .dropdown-sep{height:1px;background:rgba(201,168,76,.08);margin:4px 0}
    .dropdown-item{display:flex;align-items:center;gap:10px;padding:10px 16px;font-size:.85rem;color:var(--grigio);text-decoration:none;cursor:pointer;transition:background .15s;border:none;background:none;width:100%;font-family:'Instrument Sans',sans-serif}
    .dropdown-item:hover{background:rgba(255,255,255,.05);color:var(--bianco)}
    .dropdown-item.rosso:hover{background:rgba(224,92,92,.1);color:var(--rosso)}
    .dropdown-item-icon{width:20px;text-align:center}

    .contenuto{padding:28px 36px;flex:1}

    .btn{padding:9px 20px;border-radius:8px;font-family:'Instrument Sans',sans-serif;font-size:.85rem;font-weight:500;cursor:pointer;transition:all .2s;text-decoration:none;display:inline-flex;align-items:center;gap:8px;border:none}
    .btn-primary{background:var(--oro);color:var(--blu)}
    .btn-primary:hover{background:var(--oro-light);transform:translateY(-1px)}
    .btn-outline{background:transparent;color:var(--grigio);border:1px solid rgba(138,155,181,.3)}
    .btn-outline:hover{border-color:var(--oro);color:var(--oro)}
    .btn-sm{padding:5px 12px;font-size:.78rem}
    .btn-danger{background:rgba(224,92,92,.15);color:var(--rosso);border:1px solid rgba(224,92,92,.2)}
    .btn-danger:hover{background:rgba(224,92,92,.25)}
    .btn-verde{background:rgba(76,175,130,.15);color:var(--verde);border:1px solid rgba(76,175,130,.2)}

    .badge{padding:3px 10px;border-radius:12px;font-size:.72rem;font-weight:500}
    .messaggio{padding:12px 18px;border-radius:10px;font-size:.875rem;margin-bottom:24px;display:flex;align-items:center;gap:10px}
    .messaggio-ok{background:rgba(76,175,130,.1);border:1px solid rgba(76,175,130,.3);color:#4caf82}
    .messaggio-err{background:rgba(224,92,92,.1);border:1px solid rgba(224,92,92,.3);color:#f08080}
    .readonly-notice{background:rgba(100,149,237,.08);border:1px solid rgba(100,149,237,.2);border-radius:8px;padding:10px 16px;font-size:.82rem;color:#6495ed;margin-bottom:20px}

    @keyframes dropDown{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)}}
    @keyframes fadeInUp{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}
    @keyframes slideUp{from{opacity:0;transform:translateY(30px)}to{opacity:1;transform:translateY(0)}}
</style>

<div class="layout">

    <!-- SIDEBAR -->
    <aside class="sidebar">
        <div class="sidebar-logo">
            <img src="assets/logo_levi.png" alt="Istituto Primo Levi Vignola">
        </div>
        <nav class="sidebar-nav">
            <div class="nav-section">
                <div class="nav-section-label">Principale</div>
                <a href="dashboard.php" class="nav-link <?= $pagina_attiva==='dashboard' ? 'attivo' : '' ?>">
                    <span class="icona">📊</span> Dashboard
                </a>
                <a href="proposte.php" class="nav-link <?= $pagina_attiva==='proposte' ? 'attivo' : '' ?>">
                    <span class="icona">📋</span> Proposte
                </a>
                <?php if (isAdminOrCoord()): ?>
                    <a href="adesioni.php" class="nav-link <?= $pagina_attiva==='adesioni' ? 'attivo' : '' ?>">
                        <span class="icona">✋</span> Adesioni
                    </a>
                <?php endif; ?>
                <a href="viaggi.php" class="nav-link <?= $pagina_attiva==='viaggi' ? 'attivo' : '' ?>">
                    <span class="icona">✈️</span> Viaggi
                </a>
            </div>
            <?php if (isAdmin()): ?>
                <div class="nav-section">
                    <div class="nav-section-label">Gestione</div>
                    <a href="classi.php" class="nav-link <?= $pagina_attiva==='classi' ? 'attivo' : '' ?>">
                        <span class="icona">🏫</span> Classi
                    </a>
                    <a href="utenti.php" class="nav-link <?= $pagina_attiva==='utenti' ? 'attivo' : '' ?>">
                        <span class="icona">👥</span> Utenti
                    </a>
                    <a href="mezzi.php" class="nav-link <?= $pagina_attiva==='mezzi' ? 'attivo' : '' ?>">
                        <span class="icona">🚌</span> Mezzi
                    </a>
                </div>
            <?php endif; ?>
        </nav>
    </aside>

    <!-- MAIN -->
    <main class="main">
        <div class="topbar">
            <div class="topbar-titolo">
                <h1><?= $titolo_pagina ?? 'Gestionale Gite' ?></h1>
                <?php if (!empty($sottotitolo_pagina)): ?>
                    <p><?= $sottotitolo_pagina ?></p>
                <?php endif; ?>
            </div>

            <!-- PROFILO IN ALTO A DESTRA -->
            <div class="profilo-wrap">
                <div class="profilo-btn" id="profilo-btn" onclick="toggleDropdown()">
                    <div class="profilo-avatar" style="background:<?= coloreRuolo($ruolo) ?>22;color:<?= coloreRuolo($ruolo) ?>">
                        <?= strtoupper(substr($utente['nome'],0,1) . substr($utente['cognome'],0,1)) ?>
                    </div>
                    <div class="profilo-info">
                        <div class="profilo-nome"><?= htmlspecialchars($utente['nome'].' '.$utente['cognome']) ?></div>
                        <div class="profilo-ruolo"><?= htmlspecialchars(nomeRuolo($ruolo)) ?></div>
                    </div>
                    <span class="profilo-chevron">▼</span>
                </div>

                <!-- DROPDOWN -->
                <div class="profilo-dropdown" id="profilo-dropdown">
                    <div class="dropdown-header">
                        <div class="dropdown-header-nome"><?= htmlspecialchars($utente['nome'].' '.$utente['cognome']) ?></div>
                        <div class="dropdown-header-email"><?= htmlspecialchars($utente['email']) ?></div>
                        <span class="dropdown-header-badge" style="background:<?= coloreRuolo($ruolo) ?>22;color:<?= coloreRuolo($ruolo) ?>">
                            <?= htmlspecialchars(nomeRuolo($ruolo)) ?>
                        </span>
                    </div>
                    <div class="dropdown-sep"></div>
                    <a href="dashboard.php" class="dropdown-item">
                        <span class="dropdown-item-icon">📊</span> Dashboard
                    </a>
                    <div class="dropdown-sep"></div>
                    <a href="logout.php" class="dropdown-item rosso">
                        <span class="dropdown-item-icon">↩</span> Esci / Cambia utente
                    </a>
                </div>
            </div>
        </div>

        <script>
            function toggleDropdown() {
                const btn = document.getElementById('profilo-btn');
                const dd  = document.getElementById('profilo-dropdown');
                btn.classList.toggle('aperto');
                dd.classList.toggle('visibile');
            }
            document.addEventListener('click', function(e) {
                const wrap = document.querySelector('.profilo-wrap');
                if (!wrap.contains(e.target)) {
                    document.getElementById('profilo-btn').classList.remove('aperto');
                    document.getElementById('profilo-dropdown').classList.remove('visibile');
                }
            });
        </script>