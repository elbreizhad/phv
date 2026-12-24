<?php
/**
 * Action : émettre un brouillon de facture (numéro définitif, « Envoyée »).
 */
require_once __DIR__ . '/../../data/factures.php';
$db = getDB();
$userId = currentUserId();
$factureId = (int)getPost('facture_id');
$st = $db->prepare('SELECT * FROM factures WHERE id = ? AND user_id = ?');
$st->execute([$factureId, $userId]);
$facture = $st->fetch();
if (!$facture) {
    flashSet('error', 'Facture non trouvée.');
    redirect('factures');
}
if ($facture['statut'] !== 'brouillon') {
    flashSet('info', 'Cette facture est déjà émise.');
    redirect('facture-view', ['id' => $factureId]);
}
if (($refus = factureRefusEmission($facture) ?? factureManque($db, $userId)) !== null) {
    flashSet('error', $refus);
    redirect('facture-view', ['id' => $factureId]);
}
try {
    $db->beginTransaction();
    $numero = factureAttribuerNumero($db, $factureId, $userId);
    $db->prepare("UPDATE factures SET statut = 'envoyee' WHERE id = ? AND user_id = ? AND statut = 'brouillon'")->execute([$factureId, $userId]);
    $db->commit();
    require_once __DIR__ . '/../../data/paiements.php';
    $recu = payReglementRecu($db, $userId, $factureId); // déjà réglée avant d'être émise : payée
    flashSet('success', "Facture $numero émise" . ($recu ? ' et marquée payée : le client avait déjà réglé ' . payEuros((int)$recu['montant_cents']) : '') . '. Remettez-la au client avec « Imprimer / PDF ».');
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('Émission de facture : ' . $e->getMessage());
    flashSet('error', 'Numérotation impossible : réessayez.');
}
redirect('facture-view', ['id' => $factureId]);
