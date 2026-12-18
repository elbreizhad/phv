<?php
/**
 * Modèle de configuration de l'IA (pack Premium).
 *
 * Sur le serveur : copier ce fichier en config/ia.php et y mettre la clé API
 * Anthropic (console.anthropic.com > API Keys). config/ia.php n'est jamais
 * dans Git (dépôt public) ni écrasé par un déploiement, et le dossier
 * config/ n'est pas accessible depuis le web.
 * Sans config/ia.php, l'IA est simplement désactivée.
 */
define('ANTHROPIC_API_KEY', '');
