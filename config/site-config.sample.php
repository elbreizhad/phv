<?php
/**
 * Configuration du site public NaturoVisio.
 *
 * À copier en config/site-config.php sur le serveur puis à adapter.
 * config/site-config.php n'est jamais écrasé par un déploiement.
 */

// Base de données : la même que l'appli PHV. On réutilise directement les
// identifiants de l'appli quand on la trouve à côté du site :
//  - appli dans le sous-dossier app/ du site (naturovisio.fr + app.naturovisio.fr)
//  - site dans le sous-dossier site/ de l'appli (naturo.pertec.fr/site)
$appDbConfig = null;
foreach ([__DIR__ . '/../app/config/database.php', __DIR__ . '/../../config/database.php'] as $candidat) {
    if (file_exists($candidat)) {
        $appDbConfig = $candidat;
        break;
    }
}
if ($appDbConfig) {
    require_once $appDbConfig;
    define('SITE_DB_HOST', DB_HOST);
    define('SITE_DB_NAME', DB_NAME);
    define('SITE_DB_USER', DB_USER);
    define('SITE_DB_PASS', DB_PASS);
} else {
    // Site installé ailleurs (ex. naturovisio.fr) : idéalement un utilisateur
    // MySQL dédié avec seulement SELECT sur users, subscriptions,
    // praticien_pages et INSERT sur demandes_rdv.
    define('SITE_DB_HOST', 'localhost');
    define('SITE_DB_NAME', 'nom_de_la_base');
    define('SITE_DB_USER', 'utilisateur');
    define('SITE_DB_PASS', 'mot_de_passe');
}

// Adresse du site, sans / final. Exemples :
//   'https://naturovisio.fr'         (domaine définitif)
//   'https://naturo.pertec.fr/site'  (site dans le dossier de l'appli)
define('SITE_URL', 'https://naturovisio.fr');

// true : le site n'est pas référencé par Google (phase de test). À passer à
// false une fois le site validé, sinon Google ne l'indexera pas.
define('SITE_NOINDEX', true);

// true  : pages praticiens en sous-domaine (stephanie-perrin.naturovisio.fr)
//         nécessite un DNS *.naturovisio.fr et un certificat HTTPS couvrant
//         les sous-domaines. Impossible quand le site est dans un sous-dossier.
// false : pages praticiens en chemin (…/naturopathe/stephanie-perrin)
define('SITE_SUBDOMAINS', false);

// Adresse de l'appli praticien (lien « Espace praticien », e-mails).
define('SITE_APP_URL', 'https://app.naturovisio.fr');

// Expéditeur des e-mails de notification envoyés aux praticiens.
define('SITE_MAIL_FROM', 'NaturoVisio <ne-pas-repondre@naturovisio.fr>');

// Éditeur du site (mentions légales).
define('SITE_EDITEUR', '[Nom / raison sociale, adresse, SIRET]');
define('SITE_CONTACT', 'contact@naturovisio.fr');
define('SITE_HEBERGEUR', '[Hébergeur : raison sociale, adresse, téléphone]');
