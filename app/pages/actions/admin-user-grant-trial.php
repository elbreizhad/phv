<?php
/**
 * Action admin : accorder directement une période d'essai à un praticien,
 * sans passer par un code.
 */
$db = getDB();
$targetId = (int) getPost('user_id');
$jours = max(1, min(365, (int) getPost('jours', '30')));

$userStmt = $db->prepare("SELECT prenom, nom, role FROM users WHERE id = ?");
$userStmt->execute([$targetId]);
$target = $userStmt->fetch();
if (!$target || $target['role'] === 'admin') {
    flashSet('error', 'Praticien introuvable.');
    redirect('admin-users');
}

$dateFin = date('Y-m-d', strtotime("+$jours days"));
$db->prepare("
    INSERT INTO subscriptions (user_id, plan_id, statut, date_debut, date_fin, source)
    VALUES (?, NULL, 'essai', CURDATE(), ?, 'admin')
    ON DUPLICATE KEY UPDATE plan_id = NULL, statut = 'essai', date_debut = CURDATE(), date_fin = VALUES(date_fin), source = 'admin'
")->execute([$targetId, $dateFin]);

flashSet('success', "Essai accordé à {$target['prenom']} {$target['nom']} jusqu'au " . formatDate($dateFin) . '.');
redirect('admin-user-edit', ['id' => $targetId]);
