<?php
/**
 * Réglages de l'IA (pack Premium).
 *
 * Inutile de créer ce fichier à la main : tout se règle dans
 * Administration > IA, qui écrit config/ia.php sur le serveur.
 * config/ia.php n'est jamais dans Git (dépôt public) ni écrasé par un
 * déploiement, et le dossier config/ n'est pas accessible depuis le web.
 * Sans clé, l'IA est simplement désactivée.
 */
return [
    'cle' => '',                // clé API Anthropic (sk-ant-…)
    'active' => true,           // interrupteur général
    'plafond_brouillons' => 0,  // par praticien et par mois, 0 = illimité
    'plafond_questions' => 0,   // par praticien et par mois, 0 = illimité
    'taux_eur' => 0.92,         // conversion $ -> € pour l'estimation des coûts
    'modele_questions' => 'claude-haiku-5-5',  // questions en séance (rapide)
    'modele_brouillon' => 'claude-sonnet-5-5', // brouillon du PHV (claude-opus-5-5 pour le plus fin)
];
