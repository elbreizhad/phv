<?php
/**
 * Action : supprimer une facture brouillon (une facture émise ne se supprime pas)
 */
$db = getDB();
$userId = currentUserId();
$factureId = (int) getPost('facture_id');

$stmt = $db->prepare("SELECT statut FROM factures WHERE id = ? AND user_id = ?");
$stmt->execute([$factureId, $userId]);
$statut = $stmt->fetchColumn();

if ($statut === false) {
    flashSet('error', 'Facture non trouvée.');
    redirect('factures');
}
if ($statut !== 'brouillon') {
    flashSet('error', 'Seules les factures en brouillon peuvent être supprimées.');
    redirect('facture-view', ['id' => $factureId]);
}

$db->beginTransaction();
$db->prepare("DELETE FROM facture_lignes WHERE facture_id = ?")->execute([$factureId]);
$db->prepare("DELETE FROM factures WHERE id = ? AND user_id = ?")->execute([$factureId, $userId]);
$db->commit();

flashSet('success', 'Brouillon de facture supprimé.');
redirect('factures');
