<?php
/**
 * Action: Marquer une facture comme payée
 */
require_once __DIR__ . '/../../data/factures.php';
$db = getDB();
$userId = currentUserId();

$factureId = (int)getPost('facture_id');
$modePaiement = getPost('mode_paiement', 'especes');
$datePaiement = getPost('date_paiement', date('Y-m-d'));
$reference = getPost('reference_paiement', '');

$st = $db->prepare("SELECT numero_facture FROM factures WHERE id = ? AND user_id = ?");
$st->execute([$factureId, $userId]);
if (factureEstProvisoire((string)$st->fetchColumn()) && ($manque = factureManque($db, $userId)) !== null) {
    flashSet('error', $manque);
    redirect('facture-view', ['id' => $factureId]);
}

// une facture encaissée est émise : numéro définitif si elle était encore en brouillon
try {
    factureAttribuerNumero($db, $factureId, $userId);
} catch (Throwable $e) {
    flashSet('error', "Numérotation impossible : réessayez.");
    redirect('factures');
}
$stmt = $db->prepare("
    UPDATE factures
    SET statut = 'payee', mode_paiement = COALESCE(?, mode_paiement), date_paiement = ?, reference_paiement = ?
    WHERE id = ? AND user_id = ?
");
$stmt->execute([$modePaiement, $datePaiement, $reference, $factureId, $userId]);

flashSet('success', 'Facture marquée comme payée.');
redirect('factures');
