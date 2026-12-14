<?php
/**
 * Configuration du site public NaturoVisio.
 *
 * À copier en config/site-config.php sur le serveur puis à remplir.
 * config/site-config.php n'est jamais écrasé par un déploiement.
 */

// Base de données : la même que l'appli PHV. Idéalement un utilisateur MySQL
// dédié avec seulement :
//   SELECT sur users, subscriptions, praticien_pages
//   INSERT sur demandes_rdv
define('SITE_DB_HOST', 'localhost');
define('SITE_DB_NAME', 'nom_de_la_base');
define('SITE_DB_USER', 'utilisateur');
define('SITE_DB_PASS', 'mot_de_passe');

// Adresse du site, sans / final.
define('SITE_URL', 'https://naturovisio.fr');

// true  : pages praticiens en sous-domaine (stephanie-perrin.naturovisio.fr)
//         nécessite un DNS *.naturovisio.fr et un certificat HTTPS couvrant
//         les sous-domaines.
// false : pages praticiens en chemin (naturovisio.fr/naturopathe/stephanie-perrin)
define('SITE_SUBDOMAINS', false);

// Adresse de l'appli praticien (lien « Espace praticien »).
define('SITE_APP_URL', 'https://naturo.pertec.fr');

// Expéditeur des e-mails de notification envoyés aux praticiens.
define('SITE_MAIL_FROM', 'NaturoVisio <ne-pas-repondre@naturovisio.fr>');

// Éditeur du site (mentions légales).
define('SITE_EDITEUR', '[Nom / raison sociale, adresse, SIRET]');
define('SITE_CONTACT', 'contact@naturovisio.fr');
define('SITE_HEBERGEUR', '[Hébergeur : raison sociale, adresse, téléphone]');
