<?php
/**
 * Configuration du déploiement automatique depuis GitHub.
 * Ce fichier n'est jamais écrasé par un déploiement (voir deploy-logic.php).
 */

define('DEPLOY_KEY', 'CHANGE_MOI_PAR_UNE_CLE_SECRETE_LONGUE');
define('GITHUB_REPO', 'elbreizhad/phv');
define('GITHUB_BRANCH', 'main');
// Dépôt privé : jeton d'accès GitHub (Settings > Developer settings > Personal access tokens,
// droit "repo" en lecture suffit).
define('GITHUB_TOKEN', 'CHANGE_MOI_PAR_TON_TOKEN_GITHUB');

// Site public NaturoVisio : installé par défaut dans le sous-dossier site/
// de l'appli. Organisation naturovisio.fr (site à la racine de public_html,
// appli dans public_html/app) : décommenter la ligne ci-dessous, qui vise le
// dossier parent de l'appli. '' pour ne pas installer le site.
// define('SITE_TARGET_DIR', dirname(__DIR__, 2));
