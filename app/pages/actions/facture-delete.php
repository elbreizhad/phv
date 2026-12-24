<?php
/**
 * Action : supprimer une facture brouillon (une facture émise ne se supprime pas)
 */
$db = getDB();
$userId = currentUserId();
$factureId = (int) getPost('facture_id');

// verrou : une facture en cours d'émission dans un autre onglet n'est plus un brouillon
$db->beginTransaction();
$stmt = $db->prepare("SELECT statut FROM factures WHERE id = ? AND user_id = ? FOR UPDATE");
$stmt->execute([$factureId, $userId]);
$statut = $stmt->fetchColumn();

if ($statut !== 'brouillon') {
    $db->rollBack();
}
if ($statut === false) {
    flashSet('error', 'Facture non trouvée.');
    redirect('factures');
}
if ($statut !== 'brouillon') {
    flashSet('error', 'Seules les factures en brouillon peuvent être supprimées.');
    redirect('facture-view', ['id' => $factureId]);
}

$db->prepare("DELETE FROM facture_lignes WHERE facture_id = ?")->execute([$factureId]);
$db->prepare("DELETE FROM factures WHERE id = ? AND user_id = ?")->execute([$factureId, $userId]);
try { // le règlement déjà reçu reste, prêt pour la prochaine facture de cette séance
    $db->prepare('UPDATE paiements_seance SET facture_id = NULL WHERE facture_id = ? AND user_id = ?')->execute([$factureId, $userId]);
} catch (PDOException $e) {
    // table créée à la prochaine mise à niveau
}
$db->commit();

flashSet('success', 'Brouillon de facture supprimé.');
redirect('factures');
