<?php

// Definisce la costante BASE_PATH come la directory corrente del progetto
define('BASE_PATH', __DIR__);

// Include la classe di connessione al database
require_once BASE_PATH . '/config/Database.php';

// Classe base astratta da cui ereditano tutte le entità
require_once BASE_PATH . '/entities/Baseentity.php';

// Entità: Classe scolastica
require_once BASE_PATH . '/entities/Classe.php';

// Entità: Ruolo utente (admin, docente, ecc.)
require_once BASE_PATH . '/entities/Ruolo.php';

// Entità: Utente del sistema
require_once BASE_PATH . '/entities/Utente.php';

// Entità: Mezzo di trasporto
require_once BASE_PATH . '/entities/Mezzotraporto.php';

// Entità: Tipo di istituto scolastico
require_once BASE_PATH . '/entities/Tipoistituto.php';

// Entità: Adesione alla classe
require_once BASE_PATH . '/entities/Adesionclasse.php';

// Entità: Viaggio programmato (effettivo)
require_once BASE_PATH . '/entities/ViaggioProgrammato.php';

// Entità: Proposta di viaggio
require_once BASE_PATH . '/entities/Viaggioproposta.php';

// File che gestisce le relazioni tra entità
require_once BASE_PATH . '/relations/Relations.php';