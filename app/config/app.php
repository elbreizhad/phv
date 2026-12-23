<?php
/**
 * Configuration générale de l'application
 */

// Heure de Paris partout, quel que soit le réglage du serveur (la base suit : voir dbHeureParis)
date_default_timezone_set('Europe/Paris');

define('APP_NAME', 'NaturoVisio');
define('APP_VERSION', '2.0.0');
define('APP_URL', ''); // Racine du site (vide = racine)
// Adresse publique de l'appli, utilisée dans les liens envoyés par e-mail
// (mot de passe oublié…) : jamais déduite de la requête, qui peut être falsifiée.
define('APP_URL_ABSOLUE', 'https://app.naturovisio.fr');

// Site public NaturoVisio (dossier site/ du dépôt) : utilisé pour afficher
// aux praticiens l'adresse de leur page publique.
define('SITE_PUBLIC_URL', 'https://naturovisio.fr');
// Date de la version des conditions et du contrat sur les données acceptée à l'inscription
// (à changer en même temps que SITE_JURIDIQUE_MAJ dans data/editeur.php du site)
define('CONDITIONS_VERSION', '2026-12-23');
define('SITE_PUBLIC_SUBDOMAINS', false); // doit correspondre à SITE_SUBDOMAINS du site

// Catégories de motifs de consultation
define('MOTIF_CATEGORIES', [
    'digestif' => 'Troubles digestifs',
    'stress_sommeil' => 'Stress / Sommeil',
    'hormonal' => 'Déséquilibre hormonal',
    'peau' => 'Problèmes de peau',
    'poids' => 'Gestion du poids',
    'immunitaire' => 'Immunité / Fatigue',
    'douleurs' => 'Douleurs articulaires / musculaires',
    'gyneco' => 'Troubles gynécologiques',
    'uro' => 'Troubles urinaires',
    'cardio' => 'Troubles cardiovasculaires',
    'respiratoire' => 'Troubles respiratoires',
    'sportif' => 'Accompagnement sportif',
    'general' => 'Bilan général / Prévention',
    'autre' => 'Autre',
]);

/** Catégorie devinée d'après le motif écrit (statistiques, quand elle n'a pas été choisie). */
function motifCategorie(string $motif): string
{
    foreach ([
        'gyneco' => 'r[eè]gles|menstru|endom[eé]tr|sopk|vagin|mycose|grossesse|allait',
        'hormonal' => 'thyro|hormon|m[eé]nopaus|pilule',
        'digestif' => 'dig[eè]r|digest|ventre|ballonn|transit|constip|diarrh|reflux|estomac|intestin|colon|foie|naus',
        'stress_sommeil' => 'stress|sommeil|insomn|anxi|angoiss|nerv|burn|surmen|dor[ms]|charge mentale',
        'peau' => 'peau|ecz[eé]ma|psorias|acn[eé]|urticaire|cheveu',
        'poids' => 'poids|maigri|mincir|kilos|surpoids|rétention',
        'uro' => 'urin|cystite|prostate',
        'cardio' => 'tension|cardio|\bc(oe|œ)ur|cholest|circulat|jambes lourdes',
        'respiratoire' => 'asthm|respir|sinus|bronch|allerg|rhume',
        'douleurs' => 'douleur|articul|arthro|muscul|tendin|migraine|mal de t[eê]te|\bdos\b',
        'immunitaire' => 'fatigu|immunit|[eé]nergie|infection|[eé]puis',
        'sportif' => '\bsport|marathon|course|entra[iî]nement',
        'general' => 'bilan|pr[eé]vention|g[eé]n[eé]ral|premi[eè]re|hygi[eè]ne de vie',
    ] as $cle => $motifs) {
        if (preg_match('/' . $motifs . '/iu', $motif)) {
            return $cle;
        }
    }
    return 'autre';
}

// Systèmes corporels pour le bilan
define('SYSTEMES', [
    'digestif' => 'Système digestif',
    'nerveux' => 'Système nerveux / Psycho-émotionnel',
    'endocrinien' => 'Système endocrinien',
    'cardio' => 'Système cardiovasculaire',
    'respiratoire' => 'Système respiratoire',
    'uro_genital' => 'Système uro-génital',
    'osteo' => 'Système ostéo-articulaire',
    'tegumentaire' => 'Peau / Phanères',
    'immunitaire' => 'Système immunitaire',
]);

// Mapping motif -> systèmes prioritaires à explorer
define('MOTIF_SYSTEMES_PRIORITAIRES', [
    'digestif' => ['digestif', 'nerveux', 'endocrinien'],
    'stress_sommeil' => ['nerveux', 'endocrinien', 'digestif'],
    'hormonal' => ['endocrinien', 'uro_genital', 'nerveux'],
    'peau' => ['tegumentaire', 'digestif', 'endocrinien'],
    'poids' => ['digestif', 'endocrinien', 'nerveux'],
    'immunitaire' => ['immunitaire', 'digestif', 'nerveux'],
    'douleurs' => ['osteo', 'nerveux', 'digestif'],
    'gyneco' => ['uro_genital', 'endocrinien', 'nerveux'],
    'uro' => ['uro_genital', 'digestif', 'immunitaire'],
    'cardio' => ['cardio', 'nerveux', 'digestif'],
    'respiratoire' => ['respiratoire', 'immunitaire', 'nerveux'],
    'sportif' => ['osteo', 'digestif', 'nerveux'],
    'general' => ['digestif', 'nerveux', 'endocrinien'],
    'autre' => ['digestif', 'nerveux', 'endocrinien'],
]);

// Étapes de la consultation
define('CONSULTATION_STEPS', [
    1 => ['slug' => 'accueil', 'label' => 'Accueil & Motif', 'icon' => 'clipboard-list'],
    2 => ['slug' => 'general', 'label' => 'Informations générales', 'icon' => 'user'],
    3 => ['slug' => 'mode-de-vie', 'label' => 'Mode de vie', 'icon' => 'heart'],
    4 => ['slug' => 'bilan', 'label' => 'Bilan systémique', 'icon' => 'activity'],
    5 => ['slug' => 'synthese', 'label' => 'Synthèse', 'icon' => 'search'],
    6 => ['slug' => 'phv', 'label' => 'Programme PHV', 'icon' => 'file-text'],
]);

// Trame V2 (basée sur Questionnaire_Naturopathie_Complet.docx - TaNaturo / ESN)
// 15 sections + étape PHV = 16 étapes
define('CONSULTATION_STEPS_V2', [
    1  => ['emoji' => '👁️',  'label' => 'Anthropométrie & Premières impressions'],
    2  => ['emoji' => '🎯',  'label' => 'Motif de consultation'],
    3  => ['emoji' => '👨‍👩‍👧', 'label' => 'Situation familiale & sociale'],
    4  => ['emoji' => '💼',  'label' => 'Vie professionnelle'],
    5  => ['emoji' => '🏥',  'label' => 'Antécédents personnels & familiaux'],
    6  => ['emoji' => '😴',  'label' => 'Sommeil & Énergie vitale'],
    7  => ['emoji' => '🏡',  'label' => 'Habitat & Activité physique'],
    8  => ['emoji' => '💧',  'label' => 'Hydratation'],
    9  => ['emoji' => '🥗',  'label' => 'Hygiène alimentaire'],
    10 => ['emoji' => '🫁',  'label' => 'Système digestif & Émonctoires'],
    11 => ['emoji' => '🧴',  'label' => 'Système tégumentaire'],
    12 => ['emoji' => '🫀',  'label' => 'Respiratoire / Cardio / Locomoteur / Urinaire'],
    13 => ['emoji' => '🧠',  'label' => 'Immunité & Système nerveux / émotionnel'],
    14 => ['emoji' => '🔬',  'label' => 'Système endocrinien & hormonal'],
    15 => ['emoji' => '🗺️',  'label' => 'Synthèse — Terrain & Priorités'],
    16 => ['emoji' => '🌿',  'label' => 'Programme PHV'],
]);

// Types de rendez-vous
/** NOW() et CURDATE() à l'heure de Paris : même décalage que PHP (heure d'été comprise). */
function dbHeureParis(PDO $db): void
{
    $db->exec("SET time_zone = '" . date('P') . "'");
}

define('RDV_TYPES', [
    'premiere_consultation' => ['label' => 'Première consultation', 'duree' => 90, 'couleur' => '#4a6741'],
    'suivi' => ['label' => 'Suivi', 'duree' => 60, 'couleur' => '#5a7a4c'],
    'telephone' => ['label' => 'Téléphone', 'duree' => 30, 'couleur' => '#4a7a9b'],
    'visio' => ['label' => 'Téléconsultation', 'duree' => 60, 'couleur' => '#6b4a9b'],
    'autre' => ['label' => 'Autre', 'duree' => 60, 'couleur' => '#7a8370'],
]);

// Statuts de rendez-vous
define('RDV_STATUTS', [
    'planifie' => ['label' => 'Planifié', 'badge' => 'badge-info'],
    'confirme' => ['label' => 'Confirmé', 'badge' => 'badge-success'],
    'en_cours' => ['label' => 'En cours', 'badge' => 'badge-warning'],
    'termine' => ['label' => 'Terminé', 'badge' => 'badge-sage'],
    'annule' => ['label' => 'Annulé', 'badge' => 'badge-danger'],
    'no_show' => ['label' => 'Absent', 'badge' => 'badge-danger'],
]);

// Statuts de factures
define('FACTURE_STATUTS', [
    'brouillon' => ['label' => 'Brouillon', 'badge' => 'badge-secondary'],
    'envoyee' => ['label' => 'Envoyée', 'badge' => 'badge-info'],
    'payee' => ['label' => 'Payée', 'badge' => 'badge-success'],
    'annulee' => ['label' => 'Annulée', 'badge' => 'badge-danger'],
    'en_retard' => ['label' => 'En retard', 'badge' => 'badge-warning'],
]);

// Modes de paiement
define('MODES_PAIEMENT', [
    'especes' => 'Espèces',
    'cheque' => 'Chèque',
    'cb' => 'Carte bancaire',
    'virement' => 'Virement',
    'autre' => 'Autre',
]);

// Types de protocoles
define('PROTOCOLE_TYPES', [
    'detox' => 'Détox',
    'remineralisation' => 'Reminéralisation',
    'immunite' => 'Immunité',
    'digestif' => 'Digestif',
    'stress' => 'Gestion du stress',
    'hormonal' => 'Équilibre hormonal',
    'peau' => 'Santé de la peau',
    'poids' => 'Gestion du poids',
    'autre' => 'Autre',
]);

// Types d'objectifs
define('OBJECTIF_TYPES', [
    'poids' => 'Poids',
    'stress' => 'Gestion du stress',
    'sommeil' => 'Qualité du sommeil',
    'energie' => 'Niveau d\'énergie',
    'alimentation' => 'Habitudes alimentaires',
    'activite' => 'Activité physique',
    'autre' => 'Autre',
]);
