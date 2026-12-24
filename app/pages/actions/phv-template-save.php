<?php
/**
 * Action: Sauvegarder un template PHV
 */
$db = getDB();
$userId = currentUserId();

$templateId = (int)getPost('template_id');
$nom = mb_substr(trim(getPost('nom')), 0, 200);
if ($nom === '') {
    flashSet('error', 'Donnez un nom avant d\'enregistrer.');
    redirect('phv-templates');
}
$motifCategorie = getPost('motif_categorie') ?: null;
$description = getPost('description');
$alimentation = getPost('alimentation');
$alimentationEviter = getPost('alimentation_eviter');
$alimentationPrivilegier = getPost('alimentation_privilegier');
$menuType = getPost('menu_type');
$activitePhysique = getPost('activite_physique');
$gestionStress = getPost('gestion_stress');
$routineMatin = getPost('routine_matin');
$routineSoir = getPost('routine_soir');
// Compléments saisis ligne par ligne -> JSON [{nom, posologie, duree}]
$compNoms = (array)($_POST['comp_nom'] ?? []);
$compPoso = (array)($_POST['comp_posologie'] ?? []);
$compDuree = (array)($_POST['comp_duree'] ?? []);
$liste = [];
foreach ($compNoms as $i => $n) {
    $n = mb_substr(trim((string)$n), 0, 200);
    if ($n === '') {
        if (trim(($compPoso[$i] ?? '') . ($compDuree[$i] ?? '')) === '') {
            continue;
        }
        $n = 'Complément à nommer';
    }
    $liste[] = [
        'nom' => $n,
        'posologie' => mb_substr(trim((string)($compPoso[$i] ?? '')), 0, 200),
        'duree' => mb_substr(trim((string)($compDuree[$i] ?? '')), 0, 100),
    ];
}
$complements = $liste ? json_encode($liste, JSON_UNESCAPED_UNICODE) : null;
$soinsNaturels = getPost('soins_naturels');
$recommandations = getPost('recommandations_complementaires');

if ($templateId) {
    // Vérifier propriété
    $checkStmt = $db->prepare("SELECT id FROM phv_templates WHERE id = ? AND user_id = ?");
    $checkStmt->execute([$templateId, $userId]);
    if (!$checkStmt->fetch()) {
        flashSet('error', 'Modèle introuvable.');
        redirect('phv-templates');
    }

    $stmt = $db->prepare("
        UPDATE phv_templates SET
            nom = ?, motif_categorie = ?, description = ?,
            alimentation = ?, alimentation_eviter = ?, alimentation_privilegier = ?, menu_type = ?,
            activite_physique = ?, gestion_stress = ?, routine_matin = ?, routine_soir = ?,
            complements = ?, soins_naturels = ?, recommandations_complementaires = ?
        WHERE id = ? AND user_id = ?
    ");
    $stmt->execute([
        $nom, $motifCategorie, $description,
        $alimentation, $alimentationEviter, $alimentationPrivilegier, $menuType,
        $activitePhysique, $gestionStress, $routineMatin, $routineSoir,
        $complements, $soinsNaturels, $recommandations,
        $templateId, $userId
    ]);
    flashSet('success', 'Ensemble de conseils enregistré.');
} else {
    $stmt = $db->prepare("
        INSERT INTO phv_templates (user_id, nom, motif_categorie, description, alimentation, alimentation_eviter, alimentation_privilegier, menu_type, activite_physique, gestion_stress, routine_matin, routine_soir, complements, soins_naturels, recommandations_complementaires)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $userId, $nom, $motifCategorie, $description,
        $alimentation, $alimentationEviter, $alimentationPrivilegier, $menuType,
        $activitePhysique, $gestionStress, $routineMatin, $routineSoir,
        $complements, $soinsNaturels, $recommandations
    ]);
    flashSet('success', 'Ensemble de conseils ajouté à votre bibliothèque.');
}

redirect('phv-templates');
