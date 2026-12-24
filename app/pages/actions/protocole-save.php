<?php
/**
 * Action: Sauvegarder un protocole
 */
$db = getDB();
$userId = currentUserId();

$protocoleId = (int)getPost('protocole_id');
$nom = mb_substr(trim(getPost('nom')), 0, 200);
if ($nom === '') {
    flashSet('error', 'Donnez un nom avant d\'enregistrer.');
    redirect('protocoles');
}
$typeProtocole = getPost('type_protocole', 'autre');
$dureeJours = (int)getPost('duree_jours') ?: null;
$description = getPost('description');
$objectifs = getPost('objectifs');
$alimentation = getPost('alimentation');
$contreIndications = getPost('contre_indications');

// Phases
$phasesRaw = $_POST['phases'] ?? [];
$phases = [];
foreach ($phasesRaw as $phase) {
    // sans nom mais décrite : gardée sous « Phase 2 »
    if (is_array($phase) && (trim((string)($phase['nom'] ?? '')) !== '' || trim((string)($phase['description'] ?? '')) !== '')) {
        $phases[] = [
            'nom' => trim((string)($phase['nom'] ?? '')) ?: 'Phase ' . (count($phases) + 1),
            'duree' => (int)($phase['duree'] ?? 7),
            'description' => $phase['description'] ?? ''
        ];
    }
}
$phasesJson = !empty($phases) ? json_encode($phases) : null;

// Compléments
$complementsRaw = $_POST['complements'] ?? [];
$complements = [];
foreach ($complementsRaw as $comp) {
    if (is_array($comp) && trim(($comp['nom'] ?? '') . ($comp['posologie'] ?? '') . ($comp['duree'] ?? '')) !== '') {
        $complements[] = [
            'nom' => trim((string)($comp['nom'] ?? '')) ?: 'Complément à nommer',
            'posologie' => $comp['posologie'] ?? '',
            'duree' => $comp['duree'] ?? ''
        ];
    }
}
$complementsJson = !empty($complements) ? json_encode($complements) : null;

if ($protocoleId) {
    // Vérifier propriété
    $checkStmt = $db->prepare("SELECT id FROM protocoles WHERE id = ? AND user_id = ?");
    $checkStmt->execute([$protocoleId, $userId]);
    if (!$checkStmt->fetch()) {
        flashSet('error', 'Protocole non trouvé.');
        redirect('protocoles');
    }

    $stmt = $db->prepare("
        UPDATE protocoles SET
            nom = ?, type_protocole = ?, duree_jours = ?, description = ?, objectifs = ?,
            phases = ?, complements = ?, alimentation = ?, contre_indications = ?
        WHERE id = ? AND user_id = ?
    ");
    $stmt->execute([
        $nom, $typeProtocole, $dureeJours, $description, $objectifs,
        $phasesJson, $complementsJson, $alimentation, $contreIndications,
        $protocoleId, $userId
    ]);
    flashSet('success', 'Protocole modifié avec succès.');
} else {
    $stmt = $db->prepare("
        INSERT INTO protocoles (user_id, nom, type_protocole, duree_jours, description, objectifs, phases, complements, alimentation, contre_indications)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $userId, $nom, $typeProtocole, $dureeJours, $description, $objectifs,
        $phasesJson, $complementsJson, $alimentation, $contreIndications
    ]);
    flashSet('success', 'Protocole créé avec succès.');
}

redirect('protocoles');
