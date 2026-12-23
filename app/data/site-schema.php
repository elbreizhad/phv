<?php
/**
 * Schéma partagé avec le site public NaturoVisio (dossier site/ du dépôt).
 *
 * - praticien_pages : la page publique de chaque praticien, éditée dans
 *   l'appli (menu « Ma page publique ») et affichée sur naturovisio.fr.
 *   Ne contient QUE des informations publiques.
 * - demandes_rdv : demandes de rendez-vous envoyées depuis le site public.
 *   Coordonnées + disponibilités uniquement : le formulaire public ne
 *   collecte volontairement aucune donnée de santé.
 *
 * Auto-réparé à chaque déploiement, comme les autres schémas.
 */
function syncSiteSchema(PDO $db): array
{
    $db->exec("CREATE TABLE IF NOT EXISTS praticien_pages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL UNIQUE,
        slug VARCHAR(80) NOT NULL UNIQUE,
        publie TINYINT(1) NOT NULL DEFAULT 0,
        nom_affiche VARCHAR(150) NOT NULL,
        titre VARCHAR(150) NOT NULL DEFAULT 'Naturopathe',
        accroche VARCHAR(255) NULL,
        presentation TEXT NULL,
        ville VARCHAR(100) NULL,
        email_public VARCHAR(255) NULL,
        telephone_public VARCHAR(30) NULL,
        duree_premiere VARCHAR(30) NOT NULL DEFAULT '1 h 15',
        prix_premiere VARCHAR(30) NULL,
        duree_suivi VARCHAR(30) NOT NULL DEFAULT '45 min',
        prix_suivi VARCHAR(30) NULL,
        certification VARCHAR(255) NULL,
        siret VARCHAR(20) NULL,
        themes VARCHAR(255) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $db->exec("CREATE TABLE IF NOT EXISTS demandes_rdv (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        prenom VARCHAR(100) NOT NULL,
        nom VARCHAR(100) NOT NULL,
        email VARCHAR(255) NOT NULL,
        telephone VARCHAR(30) NULL,
        type_seance VARCHAR(50) NOT NULL,
        theme VARCHAR(50) NULL,
        disponibilites VARCHAR(255) NOT NULL,
        message VARCHAR(500) NULL,
        client_id INT NULL,
        statut ENUM('nouvelle','traitee','archivee') NOT NULL DEFAULT 'nouvelle',
        ip_hash CHAR(64) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_user_statut (user_id, statut),
        INDEX idx_ip (ip_hash, created_at),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Liste d'attente : visiteurs à prévenir à l'ouverture des rendez-vous.
    // E-mail + thème d'intérêt seulement, aucune donnée de santé.
    $db->exec("CREATE TABLE IF NOT EXISTS liste_attente (
        id INT AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(255) NOT NULL UNIQUE,
        theme VARCHAR(30) NOT NULL DEFAULT 'autre',
        ip_hash CHAR(64) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        prevenu_at DATETIME NULL,
        INDEX idx_ip (ip_hash, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Candidatures « naturopathe fondateur » envoyées depuis /fondateurs.
    $db->exec("CREATE TABLE IF NOT EXISTS candidatures_fondateurs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        prenom VARCHAR(100) NOT NULL,
        nom VARCHAR(100) NOT NULL,
        email VARCHAR(255) NOT NULL,
        telephone VARCHAR(30) NULL,
        ville VARCHAR(100) NULL,
        specialites VARCHAR(255) NULL,
        formation VARCHAR(255) NULL,
        lien VARCHAR(255) NULL,
        message VARCHAR(1000) NULL,
        statut ENUM('nouvelle','contactee','acceptee','refusee') NOT NULL DEFAULT 'nouvelle',
        ip_hash CHAR(64) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_ip (ip_hash, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // « Relu par » : un naturopathe relecteur par article du site (slug).
    $db->exec("CREATE TABLE IF NOT EXISTS article_relecteurs (
        slug VARCHAR(120) NOT NULL PRIMARY KEY,
        user_id INT NOT NULL,
        relu_le DATE NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_user (user_id),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Tchat du site, relayé sur Telegram (includes/tchat.php du site).
    $db->exec("CREATE TABLE IF NOT EXISTS site_reglages (
        cle VARCHAR(60) NOT NULL PRIMARY KEY,
        valeur TEXT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS tchat_fils (
        id CHAR(16) NOT NULL PRIMARY KEY,
        prenom VARCHAR(60) NOT NULL,
        email VARCHAR(255) NULL,
        telephone VARCHAR(30) NULL,
        page VARCHAR(200) NULL,
        ip_hash CHAR(64) NULL,
        lu TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        maj_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        vu_at DATETIME NULL,
        equipe_at DATETIME NULL,
        INDEX idx_maj (maj_at),
        INDEX idx_ip (ip_hash, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS tchat_messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        fil_id CHAR(16) NOT NULL,
        de ENUM('visiteur','equipe') NOT NULL,
        texte TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_fil (fil_id, id),
        FOREIGN KEY (fil_id) REFERENCES tchat_fils(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS tchat_tg (
        message_id BIGINT NOT NULL PRIMARY KEY,
        fil_id CHAR(16) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (fil_id) REFERENCES tchat_fils(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Assistant IA et bulle d'aide de l'appli : réponses « ia », fils liés à un compte praticien.
    $cols = $db->query("SHOW COLUMNS FROM tchat_fils")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('origine', $cols, true)) {
        $db->exec("ALTER TABLE tchat_fils ADD COLUMN origine VARCHAR(10) NOT NULL DEFAULT 'site', ADD COLUMN user_id INT NULL, ADD INDEX idx_user (user_id, maj_at)");
    }
    $de = $db->query("SHOW COLUMNS FROM tchat_messages LIKE 'de'")->fetch();
    if ($de && strpos((string) $de['Type'], "'ia'") === false) {
        $db->exec("ALTER TABLE tchat_messages MODIFY de ENUM('visiteur','equipe','ia') NOT NULL");
    }

    // Page praticien par modules (constructeur) et demandes : séance choisie, lieu
    $colsPage = $db->query("SHOW COLUMNS FROM praticien_pages")->fetchAll(PDO::FETCH_COLUMN);
    foreach ([
        'blocs' => "MEDIUMTEXT NULL",
        'apparence' => "VARCHAR(500) NULL",
        'photo' => "VARCHAR(80) NULL",
        'modalites' => "VARCHAR(10) NOT NULL DEFAULT 'visio'",
        'apercu_jeton' => "CHAR(32) NULL",
    ] as $col => $def) {
        if (!in_array($col, $colsPage, true)) {
            $db->exec("ALTER TABLE praticien_pages ADD COLUMN $col $def");
        }
    }
    $colsDem = $db->query("SHOW COLUMNS FROM demandes_rdv")->fetchAll(PDO::FETCH_COLUMN);
    foreach (['offre' => "VARCHAR(80) NULL", 'lieu' => "VARCHAR(10) NULL"] as $col => $def) {
        if (!in_array($col, $colsDem, true)) {
            $db->exec("ALTER TABLE demandes_rdv ADD COLUMN $col $def");
        }
    }

    return ['Tables du site public vérifiées (praticien_pages, demandes_rdv, liste_attente, candidatures_fondateurs, article_relecteurs, site_reglages, tchat_fils, tchat_messages, tchat_tg).'];
}

/** Thèmes proposables sur une page praticien (clé => libellé). */
function siteThemes(): array
{
    return [
        'digestion' => 'Digestion',
        'energie'   => 'Fatigue & sommeil',
        'stress'    => 'Stress & émotions',
        'hormones'  => 'Hormones & féminin',
        'peau'      => 'Peau',
        'immunite'  => 'Immunité & inflammation',
    ];
}
