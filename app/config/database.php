<?php
/**
 * Configuration de la base de données
 *
 * Modèle : sur le serveur, ce fichier contient les vrais identifiants et
 * n'est jamais écrasé par un déploiement. Ne jamais y committer de vrai
 * mot de passe (dépôt public).
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'nom_de_la_base');       // Nom de la base
define('DB_USER', 'utilisateur');         // Utilisateur
define('DB_PASS', 'mot_de_passe');
define('DB_CHARSET', 'utf8mb4');

function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            die('Erreur de connexion : ' . $e->getMessage());
        }
    }
    return $pdo;
}
