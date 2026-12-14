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
        statut ENUM('nouvelle','traitee','archivee') NOT NULL DEFAULT 'nouvelle',
        ip_hash CHAR(64) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_user_statut (user_id, statut),
        INDEX idx_ip (ip_hash, created_at),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    return ['Tables du site public vérifiées (praticien_pages, demandes_rdv).'];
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
