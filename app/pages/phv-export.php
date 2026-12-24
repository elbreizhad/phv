<?php
/**
 * Export du PHV en HTML imprimable (génération PDF via le navigateur Ctrl+P)
 * Version améliorée avec mise en page multi-pages et ressources intégrées
 */
$db = getDB();
$consultId = (int) getGet('id');
$userId = currentUserId();

$stmt = $db->prepare("
    SELECT c.*, cl.nom AS client_nom, cl.prenom AS client_prenom, cl.sexe AS client_sexe,
           cl.email AS client_email, cl.telephone AS client_telephone
    FROM consultations c
    JOIN clients cl ON c.client_id = cl.id
    WHERE c.id = ? AND c.user_id = ?
");
$stmt->execute([$consultId, $userId]);
$consultation = $stmt->fetch();
if (!$consultation) { exit('Consultation introuvable.'); }

// PHV
$phvStmt = $db->prepare("SELECT * FROM phv WHERE consultation_id = ?");
$phvStmt->execute([$consultId]);
$phv = $phvStmt->fetch();
if (!$phv) { exit('PHV non encore rédigé.'); }

// Synthèse
$synthStmt = $db->prepare("SELECT * FROM consultation_synthese WHERE consultation_id = ?");
$synthStmt->execute([$consultId]);
$synthese = $synthStmt->fetch();

// Praticien
$userStmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$userStmt->execute([$userId]);
$user = $userStmt->fetch();

$complements = json_decode($phv['complements'], true) ?: [];
$commentaires = json_decode($phv['commentaires_praticien'] ?? '{}', true) ?: [];

// Fonction pour remplacer les caractères problématiques dans le PDF
function fixPdfChars($text) {
    return str_replace(
        ['→', '←', '↑', '↓', '•'],
        ['▸', '◂', '▴', '▾', '●'],
        $text ?? ''
    );
}

// Récupérer les ressources sélectionnées (colonnes optionnelles)
$protocolesIds = [];
$recettesIds = [];
$pathologiesIds = [];
if (isset($phv['protocoles_ids'])) {
    $protocolesIds = json_decode($phv['protocoles_ids'] ?? '[]', true) ?: [];
}
if (isset($phv['recettes_ids'])) {
    $recettesIds = json_decode($phv['recettes_ids'] ?? '[]', true) ?: [];
}
if (isset($phv['pathologies_ids'])) {
    $pathologiesIds = json_decode($phv['pathologies_ids'] ?? '[]', true) ?: [];
}

// Charger les protocoles sélectionnés
$protocoles = [];
if (!empty($protocolesIds)) {
    try {
        $placeholders = implode(',', array_fill(0, count($protocolesIds), '?'));
        $protoStmt = $db->prepare("SELECT * FROM protocoles WHERE id IN ($placeholders) AND (user_id = ? OR user_id IS NULL)");
        $protoStmt->execute([...$protocolesIds, $userId]);
        $protocoles = $protoStmt->fetchAll();
    } catch (PDOException $e) {}
}

// Charger les recettes sélectionnées
$recettes = [];
if (!empty($recettesIds)) {
    try {
        $placeholders = implode(',', array_fill(0, count($recettesIds), '?'));
        $recStmt = $db->prepare("SELECT * FROM recettes WHERE id IN ($placeholders) AND (user_id = ? OR user_id IS NULL)");
        $recStmt->execute([...$recettesIds, $userId]);
        $recettes = $recStmt->fetchAll();
    } catch (PDOException $e) {}
}

// Charger les fiches pathologies sélectionnées
$pathologies = [];
if (!empty($pathologiesIds)) {
    try {
        $placeholders = implode(',', array_fill(0, count($pathologiesIds), '?'));
        $pathoStmt = $db->prepare("SELECT * FROM fiches_pathologies WHERE id IN ($placeholders)");
        $pathoStmt->execute($pathologiesIds);
        $pathologies = $pathoStmt->fetchAll();
    } catch (PDOException $e) {}
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>PHV_<?= e(strtolower($consultation['client_prenom']) . '_' . strtolower($consultation['client_nom']) . '_' . date('Y-m-d', strtotime($consultation['date_consultation']))) ?></title>
    <style>
@font-face{font-family:'Inter';font-style:normal;font-weight:100 900;font-display:swap;src:url('<?= APP_URL ?>/assets/fonts/inter-latin-ext-wght-normal.woff2') format('woff2');unicode-range:U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+0304,U+0308,U+0329,U+1D00-1DBF,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+20A0-20AB,U+20AD-20C0,U+2113,U+2C60-2C7F,U+A720-A7FF}
@font-face{font-family:'Inter';font-style:normal;font-weight:100 900;font-display:swap;src:url('<?= APP_URL ?>/assets/fonts/inter-latin-wght-normal.woff2') format('woff2');unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD}
@font-face{font-family:'Playfair Display';font-style:normal;font-weight:400 900;font-display:swap;src:url('<?= APP_URL ?>/assets/fonts/playfair-display-latin-ext-wght-normal.woff2') format('woff2');unicode-range:U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+0304,U+0308,U+0329,U+1D00-1DBF,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+20A0-20AB,U+20AD-20C0,U+2113,U+2C60-2C7F,U+A720-A7FF}
@font-face{font-family:'Playfair Display';font-style:normal;font-weight:400 900;font-display:swap;src:url('<?= APP_URL ?>/assets/fonts/playfair-display-latin-wght-normal.woff2') format('woff2');unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD}

        @page {
            size: A4;
            margin: 15mm 15mm 15mm 15mm;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Inter', sans-serif;
            color: #1a1f16;
            line-height: 1.5;
            font-size: 10pt;
            background: white;
        }

        .page {
            max-width: 210mm;
            min-height: 297mm;
            margin: 0 auto;
            padding: 15mm 20mm;
            background: white;
        }

        /* Page breaks */
        .page-break {
            page-break-before: always;
        }

        .avoid-break {
            page-break-inside: avoid;
        }

        /* Header */
        .phv-header {
            text-align: center;
            padding-bottom: 1rem;
            border-bottom: 3px solid #4a6741;
            margin-bottom: 1.5rem;
        }

        .phv-header h1 {
            font-family: 'Playfair Display', serif;
            font-size: 22pt;
            color: #4a6741;
            margin-bottom: 0.2rem;
        }

        .phv-header .subtitle {
            color: #7a8370;
            font-size: 9pt;
        }

        .client-info {
            display: flex;
            justify-content: space-between;
            padding: 0.8rem;
            background: #f4f7f2;
            border-radius: 6px;
            margin-bottom: 1.5rem;
            font-size: 9pt;
        }

        .client-info strong {
            color: #3b5234;
        }

        /* Sections */
        .section {
            margin-bottom: 1.2rem;
            page-break-inside: avoid;
        }

        .section-title {
            font-family: 'Playfair Display', serif;
            font-size: 12pt;
            color: #4a6741;
            padding-bottom: 0.3rem;
            border-bottom: 2px solid #c9d7c1;
            margin-bottom: 0.6rem;
            display: flex;
            align-items: center;
            gap: 0.4rem;
        }

        .section-title::before {
            content: '';
            width: 4px;
            height: 16px;
            background: #c4704b;
            border-radius: 2px;
        }

        .content {
            font-size: 9.5pt;
            line-height: 1.5;
        }

        .content p { margin-bottom: 0.4rem; }

        .two-cols {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.8rem;
            margin: 0.4rem 0;
        }

        .box-avoid {
            padding: 0.6rem;
            background: #fde8e6;
            border-radius: 5px;
            border-left: 3px solid #c45b4b;
            font-size: 9pt;
        }

        .box-favor {
            padding: 0.6rem;
            background: #e8f5ea;
            border-radius: 5px;
            border-left: 3px solid #4a9b5a;
            font-size: 9pt;
        }

        .box-avoid h4, .box-favor h4 {
            font-size: 8pt;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 0.2rem;
        }

        .box-avoid h4 { color: #c45b4b; }
        .box-favor h4 { color: #4a9b5a; }

        /* Objectifs du programme */
        .objectifs-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        .objectifs-list li {
            position: relative;
            padding-left: 1.1rem;
            margin-bottom: 0.3rem;
            font-size: 9.5pt;
        }
        .objectifs-list li::before {
            content: '•';
            position: absolute;
            left: 0;
            color: #c4704b;
            font-weight: bold;
        }

        /* Encadré d'alerte (points d'attention) */
        .box-warning {
            padding: 0.7rem 0.8rem;
            background: #fde3e3;
            border-left: 3px solid #c45b4b;
            border-radius: 5px;
            font-size: 9pt;
            color: #6d1f1f;
        }
        .box-warning h4 {
            font-size: 8.5pt;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #c45b4b;
            margin-bottom: 0.3rem;
        }

        /* Encadré soutien émotionnel / lien social */
        .box-soutien {
            padding: 0.7rem 0.8rem;
            background: #f1eaf5;
            border-left: 3px solid #7a5a9b;
            border-radius: 5px;
            font-size: 9pt;
            color: #4a3860;
        }
        .box-soutien h4 {
            font-size: 8.5pt;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #7a5a9b;
            margin-bottom: 0.3rem;
        }

        /* Prochain rendez-vous */
        .box-rdv {
            padding: 0.6rem 0.8rem;
            background: #f4f7f2;
            border-left: 3px solid #4a6741;
            border-radius: 5px;
            font-size: 9pt;
            color: #3b5234;
        }

        /* Tableau index glycémique */
        .ig-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 0.4rem;
            font-size: 8pt;
        }
        .ig-table th {
            padding: 0.35rem;
            text-align: left;
            color: white;
            font-size: 7.5pt;
        }
        .ig-table th.ig-bas { background: #4a9b5a; }
        .ig-table th.ig-modere { background: #d4a054; }
        .ig-table th.ig-eleve { background: #c45b4b; }
        .ig-table td {
            padding: 0.35rem;
            border-bottom: 1px solid #ebe3d5;
            vertical-align: top;
        }

        /* Commentaires praticien */
        .praticien-note {
            margin-top: 0.5rem;
            padding: 0.5rem 0.6rem;
            background: #f8f6f2;
            border-left: 3px solid #a85a3a;
            border-radius: 4px;
            font-size: 9pt;
            color: #6d3a28;
            font-style: italic;
        }
        .praticien-note::before {
            content: "Note du praticien : ";
            font-weight: 600;
            font-style: normal;
        }

        /* Compléments */
        .complement-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 0.4rem;
            font-size: 9pt;
        }

        .complement-table th {
            text-align: left;
            padding: 0.4rem;
            background: #f4f7f2;
            font-size: 8pt;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #4a5240;
            border-bottom: 2px solid #c9d7c1;
        }

        .complement-table td {
            padding: 0.4rem;
            border-bottom: 1px solid #ebe3d5;
        }

        /* Protocoles */
        .protocole-item {
            background: #fef9f3;
            border: 1px solid #e8ddd0;
            border-left: 4px solid #c4704b;
            border-radius: 6px;
            padding: 0.8rem;
            margin-bottom: 0.8rem;
            page-break-inside: avoid;
        }

        .protocole-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0.5rem;
        }

        .protocole-type {
            display: inline-block;
            padding: 2px 8px;
            background: #c4704b;
            color: white;
            font-size: 8pt;
            border-radius: 4px;
            text-transform: uppercase;
        }

        .protocole-name {
            font-size: 11pt;
            font-weight: 600;
            color: #3b5234;
        }

        .protocole-duree {
            font-size: 9pt;
            color: #7a8370;
        }

        .protocole-objectifs {
            font-size: 9pt;
            color: #555;
            margin-bottom: 0.5rem;
        }

        .phases-list {
            margin: 0.5rem 0;
        }

        .phase-item {
            display: flex;
            gap: 0.6rem;
            margin-bottom: 0.5rem;
            font-size: 9pt;
        }

        .phase-number {
            width: 22px;
            height: 22px;
            background: #4a6741;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 8pt;
            font-weight: bold;
            flex-shrink: 0;
        }

        .phase-content {
            flex: 1;
        }

        .phase-name {
            font-weight: 600;
            color: #3b5234;
        }

        .phase-actions {
            margin: 0.2rem 0 0 0;
            padding-left: 1rem;
            font-size: 8.5pt;
            color: #555;
        }

        .phase-actions li {
            margin-bottom: 0.1rem;
        }

        .protocole-complements {
            margin-top: 0.5rem;
            padding-top: 0.5rem;
            border-top: 1px dashed #e8ddd0;
        }

        .protocole-complements h5 {
            font-size: 9pt;
            color: #4a6741;
            margin-bottom: 0.3rem;
        }

        .protocole-complements ul {
            padding-left: 1rem;
            font-size: 8.5pt;
        }

        /* Recettes */
        .recettes-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.8rem;
        }

        .recette-item {
            background: #f0f7f0;
            border: 1px solid #c9d7c1;
            border-radius: 6px;
            padding: 0.8rem;
            page-break-inside: avoid;
        }

        .recette-header {
            margin-bottom: 0.5rem;
        }

        .recette-categorie {
            display: inline-block;
            padding: 2px 6px;
            background: #4a6741;
            color: white;
            font-size: 7pt;
            border-radius: 3px;
            text-transform: uppercase;
        }

        .recette-name {
            font-size: 10pt;
            font-weight: 600;
            color: #3b5234;
            margin-top: 0.3rem;
        }

        .recette-meta {
            font-size: 8pt;
            color: #7a8370;
            margin-bottom: 0.3rem;
        }

        .recette-regimes {
            display: flex;
            flex-wrap: wrap;
            gap: 0.2rem;
            margin-bottom: 0.5rem;
        }

        .regime-badge {
            padding: 1px 5px;
            background: #e8f5ea;
            color: #2e7d32;
            font-size: 7pt;
            border-radius: 3px;
        }

        .recette-section {
            margin-top: 0.5rem;
        }

        .recette-section h5 {
            font-size: 8pt;
            color: #4a6741;
            margin-bottom: 0.2rem;
        }

        .recette-section p {
            font-size: 8pt;
            line-height: 1.4;
            color: #444;
        }

        /* Fiches pathologies */
        .patho-item {
            background: #f5f9fc;
            border: 1px solid #b8d4e8;
            border-left: 4px solid #2196F3;
            border-radius: 6px;
            padding: 0.8rem;
            margin-bottom: 0.8rem;
            page-break-inside: avoid;
        }

        .patho-header {
            margin-bottom: 0.5rem;
        }

        .patho-systeme {
            display: inline-block;
            padding: 2px 6px;
            background: #2196F3;
            color: white;
            font-size: 7pt;
            border-radius: 3px;
            text-transform: uppercase;
        }

        .patho-name {
            font-size: 11pt;
            font-weight: 600;
            color: #1565c0;
            margin-top: 0.3rem;
        }

        .patho-description {
            font-size: 9pt;
            color: #555;
            margin-bottom: 0.5rem;
        }

        .patho-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.6rem;
        }

        .patho-col {
            background: white;
            padding: 0.5rem;
            border-radius: 4px;
        }

        .patho-col h5 {
            font-size: 8pt;
            color: #1976D2;
            margin-bottom: 0.2rem;
            text-transform: uppercase;
        }

        .patho-col p {
            font-size: 8pt;
            line-height: 1.4;
        }

        .patho-full {
            margin-top: 0.5rem;
        }

        /* Footer */
        .phv-footer {
            margin-top: 2rem;
            padding-top: 0.8rem;
            border-top: 1px solid #d9cebc;
            font-size: 8pt;
            color: #7a8370;
            text-align: center;
            line-height: 1.4;
        }

        .disclaimer {
            margin-top: 0.8rem;
            padding: 0.6rem;
            background: #fcf9f3;
            border-radius: 5px;
            font-size: 7pt;
            color: #7a8370;
            font-style: italic;
        }

        /* Page header for subsequent pages */
        .page-subheader {
            text-align: center;
            padding-bottom: 0.8rem;
            border-bottom: 2px solid #c9d7c1;
            margin-bottom: 1rem;
        }

        .page-subheader h2 {
            font-family: 'Playfair Display', serif;
            font-size: 16pt;
            color: #4a6741;
        }

        .page-subheader .client-name {
            font-size: 9pt;
            color: #7a8370;
        }

        /* Print styles */
        @media print {
            body {
                font-size: 9pt;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .page {
                padding: 10mm 15mm;
                max-width: none;
                min-height: auto;
            }
            .no-print { display: none !important; }
            .section { page-break-inside: avoid; }
            .protocole-item { page-break-inside: avoid; }
            .recette-item { page-break-inside: avoid; }
            .patho-item { page-break-inside: avoid; }
            .page-break { page-break-before: always; }
        }

        /* Bouton imprimer */
        .print-bar {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            background: #4a6741;
            color: white;
            padding: 0.6rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            z-index: 100;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .print-bar button {
            background: white;
            color: #4a6741;
            border: none;
            padding: 0.4rem 1.2rem;
            border-radius: 5px;
            font-weight: 600;
            cursor: pointer;
            font-family: 'Inter', sans-serif;
        }

        .print-bar + .page { margin-top: 50px; }

        @media print {
            .print-bar + .page { margin-top: 0; }
        }
    </style>
</head>
<body>
    <?php $autoPrint = isset($_GET['auto']) || !isset($_GET['preview']); ?>
    <div class="print-bar no-print">
        <span>Programme d'Hygiène Vitale - <?= e($consultation['client_prenom'] . ' ' . $consultation['client_nom']) ?></span>
        <div>
            <button type="button" onclick="window.print()">📄 Ré-ouvrir le dialogue PDF</button>
            <a href="<?= url('consultation-step6', ['id' => $consultId]) ?>" style="margin-left:.5rem;color:#fff;text-decoration:underline;">← Retour</a>
        </div>
    </div>

    <?php if ($autoPrint): ?>
    <script>
    // Déclenche automatiquement le dialogue d'impression/PDF
    // Chrome/Edge/Firefox/Safari proposent "Enregistrer au format PDF" par défaut
    window.addEventListener('load', function() {
        setTimeout(function() { window.print(); }, 500);
    });
    </script>
    <?php endif; ?>

    <!-- PAGE 1 : PHV Principal -->
    <div class="page">
        <!-- Header -->
        <div class="phv-header">
            <h1>Programme d'Hygiène Vitale</h1>
            <div class="subtitle">Conseils personnalisés en naturopathie</div>
        </div>

        <!-- Info client -->
        <div class="client-info">
            <div>
                <strong><?= e($consultation['client_prenom'] . ' ' . $consultation['client_nom']) ?></strong><br>
                Date : <?= formatDate($consultation['date_consultation']) ?>
            </div>
            <div style="text-align: right;">
                <strong><?= e($user['prenom'] . ' ' . $user['nom']) ?></strong><br>
                Praticien(ne) en naturopathie
            </div>
        </div>

        <!-- Objectifs du programme -->
        <?php if (!empty($phv['objectifs'])): ?>
        <div class="section">
            <div class="section-title">Objectifs</div>
            <div class="content">
                <ul class="objectifs-list">
                    <?php foreach (preg_split('/\r\n|\r|\n/', trim($phv['objectifs'])) as $ligne): ?>
                        <?php $ligne = trim($ligne, " \t\-•*"); ?>
                        <?php if ($ligne !== ''): ?>
                        <li><?= e($ligne) ?></li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
        <?php endif; ?>

        <!-- Alimentation -->
        <?php
        $conseilsAlimentaires = json_decode($phv['conseils_alimentaires'] ?? '', true);
        if (!is_array($conseilsAlimentaires)) { $conseilsAlimentaires = []; }
        ?>
        <?php if (!empty($conseilsAlimentaires) || $phv['alimentation'] || $phv['alimentation_eviter'] || $phv['alimentation_privilegier']): ?>
        <div class="section">
            <div class="section-title">Conseils alimentaires</div>
            <div class="content">
                <?php if (!empty($conseilsAlimentaires)): ?>
                    <?php foreach ($conseilsAlimentaires as $conseil): ?>
                        <?php $titre = trim($conseil['titre'] ?? ''); $texte = trim($conseil['texte'] ?? ''); ?>
                        <?php if ($titre !== '' || $texte !== ''): ?>
                        <p>
                            <?php if ($titre !== ''): ?><strong><?= e($titre) ?></strong><?= $texte !== '' ? ' — ' : '' ?><?php endif; ?>
                            <?= nl2br(e($texte)) ?>
                        </p>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php elseif ($phv['alimentation']): ?>
                    <p><?= nl2br(e($phv['alimentation'])) ?></p>
                <?php endif; ?>

                <?php if ($phv['alimentation_eviter'] || $phv['alimentation_privilegier']): ?>
                <div class="two-cols">
                    <?php if ($phv['alimentation_eviter']): ?>
                    <div class="box-avoid">
                        <h4>A limiter / éviter</h4>
                        <p><?= nl2br(e($phv['alimentation_eviter'])) ?></p>
                    </div>
                    <?php endif; ?>
                    <?php if ($phv['alimentation_privilegier']): ?>
                    <div class="box-favor">
                        <h4>A privilégier</h4>
                        <p><?= nl2br(e($phv['alimentation_privilegier'])) ?></p>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <?php if (!empty($phv['inclure_tableau_ig'])): ?>
                <div style="margin-top: 0.6rem;">
                    <h4 style="font-size: 8pt; text-transform: uppercase; letter-spacing: 1px; color: #4a6741; margin-bottom: 0.3rem;">Index glycémique - guide pratique</h4>
                    <table class="ig-table">
                        <thead>
                            <tr>
                                <th class="ig-bas">IG bas (&lt; 55) - à privilégier</th>
                                <th class="ig-modere">IG modéré (55-70)</th>
                                <th class="ig-eleve">IG élevé (&gt; 70) - à éviter</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td>Légumes verts, courgette, haricots verts, épinards, carotte crue</td><td>Riz blanc, pâtes bien cuites, betterave cuite</td><td>Pain blanc, baguette classique, farine blanche et de riz</td></tr>
                            <tr><td>Légumineuses : lentilles, pois chiches, haricots</td><td>Semoule, couscous, maïs en boîte</td><td>Riz soufflé, galettes de riz</td></tr>
                            <tr><td>Quinoa, orge, flocons d'avoine gros</td><td>Pain complet du commerce</td><td>Céréales sucrées du matin</td></tr>
                            <tr><td>Patate douce, potimarron</td><td>Ananas, melon, raisin, kiwi</td><td>Pomme de terre au four, purée</td></tr>
                            <tr><td>Pomme, poire, cerise, fraise, pêche</td><td>Pain au levain complet</td><td>Dates, fruits confits, jus de fruits</td></tr>
                            <tr><td>Chocolat noir ≥ 70 %, oléagineux</td><td>Crème glacée artisanale</td><td>Viennoiseries, gâteaux, biscuits industriels</td></tr>
                            <tr><td>Yaourt nature, fromage blanc</td><td>Banane peu mûre</td><td>Sodas, boissons sucrées</td></tr>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>

                <?php if (!empty($commentaires['alimentation'])): ?>
                    <div class="praticien-note"><?= nl2br(e($commentaires['alimentation'])) ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Menu type -->
        <?php
        $menuStructure = json_decode($phv['menu_structure'] ?? '', true);
        if (!is_array($menuStructure)) { $menuStructure = []; }
        ?>
        <?php if (!empty($menuStructure) || $phv['menu_type']): ?>
        <div class="section">
            <div class="section-title">Exemples de repas</div>
            <div class="content">
                <?php if (!empty($menuStructure)): ?>
                    <?php foreach ($menuStructure as $repas): ?>
                        <?php $nomRepas = trim($repas['nom_repas'] ?? ''); $contenu = trim($repas['contenu'] ?? ''); $astuce = trim($repas['astuce'] ?? ''); ?>
                        <?php if ($nomRepas !== '' || $contenu !== ''): ?>
                        <div style="margin-bottom: 0.6rem;">
                            <?php if ($nomRepas !== ''): ?>
                            <div style="font-weight: 600; color: #3b5234; font-size: 9.5pt; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 0.2rem;"><?= e($nomRepas) ?></div>
                            <?php endif; ?>
                            <?php if ($contenu !== ''): ?>
                            <p><?= nl2br(e($contenu)) ?></p>
                            <?php endif; ?>
                            <?php if ($astuce !== ''): ?>
                            <div class="praticien-note" style="border-left-color: #4a9b5a; color: #2e5c2e;"><?= nl2br(e($astuce)) ?></div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p><?= nl2br(e($phv['menu_type'])) ?></p>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Ressources externes -->
        <?php
        $ressourcesExternes = json_decode($phv['ressources_externes'] ?? '', true);
        if (!is_array($ressourcesExternes)) { $ressourcesExternes = []; }
        ?>
        <?php if (!empty($ressourcesExternes)): ?>
        <div class="section">
            <div class="section-title">Ressources recommandées</div>
            <div class="content">
                <?php foreach ($ressourcesExternes as $ressource): ?>
                    <?php $titre = trim($ressource['titre'] ?? ''); if ($titre === '') continue; ?>
                    <div style="margin-bottom: 0.5rem; padding: 0.5rem 0.6rem; background: #f8f6f2; border-radius: 5px;">
                        <?php if (!empty($ressource['type'])): ?><span style="font-size: 7.5pt; text-transform: uppercase; letter-spacing: 0.5px; color: #a85a3a; font-weight: 600;"><?= e($ressource['type']) ?></span><br><?php endif; ?>
                        <strong><?= e($titre) ?></strong>
                        <?php if (!empty($ressource['auteur'])): ?> — <?= e($ressource['auteur']) ?><?php endif; ?>
                        <?php if (!empty($ressource['description'])): ?><p style="margin-top: 0.2rem;"><?= nl2br(e($ressource['description'])) ?></p><?php endif; ?>
                        <?php if (!empty($ressource['lien'])): ?><p style="margin-top: 0.2rem; font-size: 8.5pt; word-break: break-all;"><?= e($ressource['lien']) ?></p><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Gestion du stress -->
        <?php if ($phv['gestion_stress']): ?>
        <div class="section">
            <div class="section-title">Gestion du stress & émotions</div>
            <div class="content">
                <p><?= nl2br(e($phv['gestion_stress'])) ?></p>
                <?php if (!empty($commentaires['stress'])): ?>
                    <div class="praticien-note"><?= nl2br(e($commentaires['stress'])) ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Soutien émotionnel / lien social -->
        <?php if (!empty($phv['soutien_emotionnel'])): ?>
        <div class="section">
            <div class="box-soutien">
                <h4>Soutien émotionnel</h4>
                <p><?= nl2br(e($phv['soutien_emotionnel'])) ?></p>
            </div>
        </div>
        <?php endif; ?>

        <!-- Activité physique -->
        <?php if ($phv['activite_physique']): ?>
        <div class="section">
            <div class="section-title">Activité physique</div>
            <div class="content">
                <p><?= nl2br(e($phv['activite_physique'])) ?></p>
                <?php if (!empty($commentaires['activite'])): ?>
                    <div class="praticien-note"><?= nl2br(e($commentaires['activite'])) ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Routines -->
        <?php if ($phv['routine_matin'] || $phv['routine_soir']): ?>
        <div class="section">
            <div class="section-title">Routines quotidiennes</div>
            <div class="content">
                <div class="two-cols">
                    <?php if ($phv['routine_matin']): ?>
                    <div>
                        <p><strong>Matin :</strong></p>
                        <p><?= nl2br(e(fixPdfChars($phv['routine_matin']))) ?></p>
                    </div>
                    <?php endif; ?>
                    <?php if ($phv['routine_soir']): ?>
                    <div>
                        <p><strong>Soir :</strong></p>
                        <p><?= nl2br(e(fixPdfChars($phv['routine_soir']))) ?></p>
                    </div>
                    <?php endif; ?>
                </div>
                <?php if (!empty($commentaires['routines'])): ?>
                    <div class="praticien-note"><?= nl2br(e($commentaires['routines'])) ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Soins naturels -->
        <?php if ($phv['soins_naturels']): ?>
        <div class="section">
            <div class="section-title">Soins naturels</div>
            <div class="content"><p><?= nl2br(e($phv['soins_naturels'])) ?></p></div>
        </div>
        <?php endif; ?>

        <!-- Compléments -->
        <?php if (!empty($complements)): ?>
        <?php $complementsDetailles = array_reduce($complements, fn($carry, $c) => $carry || !empty($c['moment']) || !empty($c['association']), false); ?>
        <div class="section">
            <div class="section-title">Compléments alimentaires</div>
            <div class="content">
                <table class="complement-table">
                    <thead>
                        <tr>
                            <th>Complément</th>
                            <th>Posologie</th>
                            <?php if ($complementsDetailles): ?>
                            <th>Moment</th>
                            <?php endif; ?>
                            <th>Durée</th>
                            <?php if ($complementsDetailles): ?>
                            <th>Association</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($complements as $c): ?>
                        <tr>
                            <td><strong><?= e($c['nom']) ?></strong></td>
                            <td><?= e($c['posologie']) ?></td>
                            <?php if ($complementsDetailles): ?>
                            <td><?= e($c['moment'] ?? '') ?></td>
                            <?php endif; ?>
                            <td><?= e($c['duree']) ?></td>
                            <?php if ($complementsDetailles): ?>
                            <td><?= e($c['association'] ?? '') ?></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if (!empty($commentaires['complements'])): ?>
                    <div class="praticien-note"><?= nl2br(e($commentaires['complements'])) ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Compléments alimentaires (texte libre) -->
        <?php if (!empty($phv['complements_texte'])): ?>
        <div class="section">
            <div class="section-title">Compléments alimentaires</div>
            <div class="content"><p><?= nl2br(e(fixPdfChars($phv['complements_texte']))) ?></p></div>
        </div>
        <?php endif; ?>

        <!-- Phytologie -->
        <?php if (!empty($phv['phytologie'])): ?>
        <div class="section">
            <div class="section-title">Phytologie</div>
            <div class="content"><p><?= nl2br(e(fixPdfChars($phv['phytologie']))) ?></p></div>
        </div>
        <?php endif; ?>

        <!-- Aromathérapie -->
        <?php if (!empty($phv['aromatherapie'])): ?>
        <div class="section">
            <div class="section-title">Aromathérapie</div>
            <div class="content"><p><?= nl2br(e(fixPdfChars($phv['aromatherapie']))) ?></p></div>
        </div>
        <?php endif; ?>

        <!-- Gemmothérapie -->
        <?php if (!empty($phv['gemmotherapie'])): ?>
        <div class="section">
            <div class="section-title">Gemmothérapie</div>
            <div class="content"><p><?= nl2br(e(fixPdfChars($phv['gemmotherapie']))) ?></p></div>
        </div>
        <?php endif; ?>

        <!-- Programme Détox / Protocole -->
        <?php if (!empty($phv['programme_detox'])): ?>
        <div class="section">
            <div class="section-title">Programme Détox / Protocole</div>
            <div class="content"><p><?= nl2br(e(fixPdfChars($phv['programme_detox']))) ?></p></div>
        </div>
        <?php endif; ?>

        <!-- Hydrologie -->
        <?php if (!empty($phv['hydrologie'])): ?>
        <div class="section">
            <div class="section-title">Hydrologie</div>
            <div class="content"><p><?= nl2br(e(fixPdfChars($phv['hydrologie']))) ?></p></div>
        </div>
        <?php endif; ?>

        <!-- Examens biologiques -->
        <?php if (!empty($phv['examens_bio'])): ?>
        <div class="section">
            <div class="section-title">Examens biologiques suggérés</div>
            <div class="content"><p><?= nl2br(e(fixPdfChars($phv['examens_bio']))) ?></p></div>
        </div>
        <?php endif; ?>

        <!-- Recommandations complémentaires -->
        <?php if ($phv['recommandations_complementaires']): ?>
        <div class="section">
            <div class="section-title">Recommandations complémentaires</div>
            <div class="content"><p><?= nl2br(e($phv['recommandations_complementaires'])) ?></p></div>
        </div>
        <?php endif; ?>

        <!-- Points d'attention -->
        <?php if (!empty($phv['points_attention'])): ?>
        <div class="section">
            <div class="box-warning">
                <h4>⚠ Point d'attention</h4>
                <p><?= nl2br(e($phv['points_attention'])) ?></p>
            </div>
        </div>
        <?php endif; ?>

        <!-- Prochain rendez-vous -->
        <?php if (!empty($phv['prochain_rdv']) || !empty($phv['prochain_rdv_notes'])): ?>
        <div class="section">
            <div class="box-rdv">
                <strong>Prochain rendez-vous</strong>
                <?php if (!empty($phv['prochain_rdv'])): ?>
                    <?= ' : ' . e(formatDate($phv['prochain_rdv'])) ?>
                <?php endif; ?>
                <?php if (!empty($phv['prochain_rdv_notes'])): ?>
                    <p style="margin-top: 0.3rem;"><?= nl2br(e($phv['prochain_rdv_notes'])) ?></p>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Footer page 1 si pas de ressources -->
        <?php if (empty($protocoles) && empty($recettes) && empty($pathologies)): ?>
        <div class="phv-footer">
            <p>
                <?= e($user['prenom'] . ' ' . $user['nom']) ?> - Praticien(ne) en naturopathie<br>
                <?php if ($user['email']): ?><?= e($user['email']) ?> | <?php endif; ?>
                <?php if ($user['telephone']): ?><?= e($user['telephone']) ?><?php endif; ?>
                <?php if ($user['siret']): ?><br>SIRET : <?= e($user['siret']) ?><?php endif; ?>
            </p>
            <div class="disclaimer">
                Les conseils prodigués dans ce document ne se substituent pas à un avis médical.
                La naturopathie est une approche complémentaire qui ne remplace en aucun cas un traitement médical.
                En cas de doute, consultez votre médecin traitant.
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- PAGE 2+ : Protocoles -->
    <?php if (!empty($protocoles)): ?>
    <div class="page page-break">
        <div class="page-subheader">
            <h2>Protocoles d'accompagnement</h2>
            <div class="client-name"><?= e($consultation['client_prenom'] . ' ' . $consultation['client_nom']) ?></div>
        </div>

        <?php foreach ($protocoles as $proto): ?>
        <div class="protocole-item avoid-break">
            <div class="protocole-header">
                <div>
                    <span class="protocole-type"><?= ucfirst(str_replace('_', ' ', $proto['type_protocole'])) ?></span>
                    <div class="protocole-name"><?= e($proto['nom']) ?></div>
                </div>
                <div class="protocole-duree"><?= $proto['duree_jours'] ?> jours</div>
            </div>

            <?php if (!empty($proto['objectifs'])): ?>
            <div class="protocole-objectifs">
                <strong>Objectifs :</strong> <?= e($proto['objectifs']) ?>
            </div>
            <?php endif; ?>

            <?php $phases = json_decode($proto['phases'] ?? '[]', true); ?>
            <?php if (!empty($phases)): ?>
            <div class="phases-list">
                <strong style="font-size: 9pt;">Phases du protocole :</strong>
                <?php foreach ($phases as $i => $phase): ?>
                <div class="phase-item">
                    <div class="phase-number"><?= $i + 1 ?></div>
                    <div class="phase-content">
                        <div class="phase-name"><?= e($phase['nom'] ?? 'Phase '.($i+1)) ?><?php if (!empty($phase['duree'])): ?> <span style="font-weight: normal; color: #888;">(<?= e($phase['duree']) ?>)</span><?php endif; ?></div>
                        <?php if (!empty($phase['actions'])): ?>
                        <ul class="phase-actions">
                            <?php foreach ($phase['actions'] as $action): ?>
                            <li><?= e($action) ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php $protoCompl = json_decode($proto['complements'] ?? '[]', true); ?>
            <?php if (!empty($protoCompl)): ?>
            <div class="protocole-complements">
                <h5>Compléments recommandés :</h5>
                <ul>
                    <?php foreach ($protoCompl as $c): ?>
                    <li><strong><?= e($c['nom']) ?></strong> - <?= e($c['posologie']) ?> <span style="color: #888;">(<?= e($c['duree']) ?>)</span></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>

            <?php if (!empty($proto['contre_indications'])): ?>
            <div style="margin-top: 0.5rem; padding: 0.4rem; background: #fff3e0; border-radius: 4px; font-size: 8pt;">
                <strong style="color: #e65100;">Précautions :</strong> <?= e($proto['contre_indications']) ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- PAGE 3+ : Fiches pathologies -->
    <?php if (!empty($pathologies)): ?>
    <div class="page page-break">
        <div class="page-subheader">
            <h2>Fiches d'information</h2>
            <div class="client-name"><?= e($consultation['client_prenom'] . ' ' . $consultation['client_nom']) ?></div>
        </div>

        <?php foreach ($pathologies as $patho): ?>
        <div class="patho-item avoid-break">
            <div class="patho-header">
                <span class="patho-systeme"><?= e($patho['systeme']) ?></span>
                <div class="patho-name"><?= e($patho['nom']) ?></div>
            </div>

            <?php if (!empty($patho['description'])): ?>
            <div class="patho-description"><?= e($patho['description']) ?></div>
            <?php endif; ?>

            <div class="patho-grid">
                <div class="patho-col">
                    <h5>Aliments à éviter</h5>
                    <p><?= nl2br(e($patho['aliments_eviter'])) ?></p>
                </div>
                <div class="patho-col">
                    <h5>Aliments à privilégier</h5>
                    <p><?= nl2br(e($patho['aliments_privilegier'])) ?></p>
                </div>
            </div>

            <div class="patho-grid">
                <div class="patho-col">
                    <h5>Compléments utiles</h5>
                    <p><?= nl2br(e($patho['complements'])) ?></p>
                </div>
                <div class="patho-col">
                    <h5>Phytothérapie</h5>
                    <p><?= nl2br(e($patho['phytotherapie'])) ?></p>
                </div>
            </div>

            <?php if (!empty($patho['aromatherapie'])): ?>
            <div class="patho-full">
                <div class="patho-col" style="background: #fff;">
                    <h5>Aromathérapie</h5>
                    <p><?= nl2br(e($patho['aromatherapie'])) ?></p>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- PAGE 4+ : Recettes -->
    <?php if (!empty($recettes)): ?>
    <div class="page page-break">
        <div class="page-subheader">
            <h2>Recettes recommandées</h2>
            <div class="client-name"><?= e($consultation['client_prenom'] . ' ' . $consultation['client_nom']) ?></div>
        </div>

        <div class="recettes-grid">
        <?php foreach ($recettes as $recette): ?>
            <div class="recette-item avoid-break">
                <div class="recette-header">
                    <span class="recette-categorie"><?= ucfirst(str_replace('_', ' ', $recette['categorie'])) ?></span>
                    <div class="recette-name"><?= e($recette['nom']) ?></div>
                    <div class="recette-meta">
                        <?= $recette['temps_preparation'] ?> min prépa<?php if ($recette['temps_cuisson']): ?> + <?= $recette['temps_cuisson'] ?> min cuisson<?php endif; ?>
                        • <?= $recette['portions'] ?> portions
                    </div>
                </div>

                <?php $regimes = json_decode($recette['regimes'] ?? '[]', true); ?>
                <?php if (!empty($regimes)): ?>
                <div class="recette-regimes">
                    <?php foreach ($regimes as $regime): ?>
                    <span class="regime-badge"><?= e($regime) ?></span>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <div class="recette-section">
                    <h5>Ingrédients</h5>
                    <p><?= nl2br(e($recette['ingredients'])) ?></p>
                </div>

                <div class="recette-section">
                    <h5>Préparation</h5>
                    <p><?= nl2br(e($recette['instructions'])) ?></p>
                </div>

                <?php if (!empty($recette['bienfaits'])): ?>
                <div class="recette-section" style="background: #e8f5e9; padding: 0.4rem; border-radius: 4px; margin-top: 0.4rem;">
                    <h5 style="color: #2e7d32;">Bienfaits</h5>
                    <p><?= e($recette['bienfaits']) ?></p>
                </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Footer final (sur dernière page) -->
    <?php if (!empty($protocoles) || !empty($recettes) || !empty($pathologies)): ?>
    <div class="page">
        <div class="phv-footer" style="margin-top: 0;">
            <p>
                <?= e($user['prenom'] . ' ' . $user['nom']) ?> - Praticien(ne) en naturopathie<br>
                <?php if ($user['email']): ?><?= e($user['email']) ?> | <?php endif; ?>
                <?php if ($user['telephone']): ?><?= e($user['telephone']) ?><?php endif; ?>
                <?php if ($user['siret']): ?><br>SIRET : <?= e($user['siret']) ?><?php endif; ?>
            </p>
            <div class="disclaimer">
                Les conseils prodigués dans ce document ne se substituent pas à un avis médical.
                La naturopathie est une approche complémentaire qui ne remplace en aucun cas un traitement médical.
                En cas de doute, consultez votre médecin traitant.
                Conformément au RGPD, vos données personnelles sont traitées de manière confidentielle.
            </div>
        </div>
    </div>
    <?php endif; ?>
</body>
</html>
