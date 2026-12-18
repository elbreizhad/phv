<?php
/**
 * Catalogue produits du praticien : compléments, plantes, huiles essentielles…
 * Chaque produit a une photo, un lien (boutique, labo) et une posologie habituelle.
 * Sert à insérer les produits dans le PHV (photo + lien), et plus tard à l'IA,
 * qui ne pourra proposer QUE des produits de ce catalogue.
 * Auto-réparé à chaque déploiement.
 */
function syncProduitsSchema(PDO $db): array
{
    $db->exec("CREATE TABLE IF NOT EXISTS produits (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        nom VARCHAR(150) NOT NULL,
        laboratoire VARCHAR(150) NULL,
        categorie ENUM('complement','phyto','aroma','autre') NOT NULL DEFAULT 'complement',
        posologie VARCHAR(255) NULL,
        duree VARCHAR(150) NULL,
        lien VARCHAR(500) NULL,
        photo VARCHAR(255) NULL,
        fiches TEXT NULL,
        notes TEXT NULL,
        actif TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_user_cat (user_id, categorie),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    return ['Table du catalogue produits vérifiée (produits).'];
}

function produitCategories(): array
{
    return [
        'complement' => 'Complément alimentaire',
        'phyto'      => 'Phytothérapie',
        'aroma'      => 'Aromathérapie',
        'autre'      => 'Autre',
    ];
}

/** Dossier des photos d'un praticien (créé au besoin). */
function produitPhotoDir(int $userId): string
{
    $dir = dirname(__DIR__) . '/uploads/produits/' . $userId;
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

/** URL publique d'une photo, ou null. */
function produitPhotoUrl(?string $photo): ?string
{
    if (!$photo || !preg_match('#^produits/\d+/[a-f0-9]{24}\.(jpg|png|webp)$#', $photo)) {
        return null;
    }
    return APP_URL . '/uploads/' . $photo;
}
