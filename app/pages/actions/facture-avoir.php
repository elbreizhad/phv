<?php
/**
 * Action : annuler une facture émise en établissant un avoir.
 */
require_once __DIR__ . '/../../data/factures.php';
require_once __DIR__ . '/../../data/paiements.php';
$db = getDB();
$userId = currentUserId();
$factureId = (int)getPost('facture_id');
try {
    if (payFermerDemandes($db, $userId, $factureId)) {
        flashSet('warning', 'Le client vient de régler cette facture en ligne : elle n\'est pas annulée. Remboursez-le depuis Stripe si besoin, l\'avoir se fera tout seul.');
        redirect('facture-view', ['id' => $factureId]);
    }
    $avoir = factureAvoir($db, $factureId, $userId);
    flashSet('success', 'Facture annulée : voici son avoir, à remettre au client.');
    redirect('facture-view', ['id' => $avoir]);
} catch (RuntimeException $e) {
    flashSet('error', messageErreur($e));
} catch (PDOException $e) {
    error_log('Avoir : ' . $e->getMessage());
    flashSet('error', "L'avoir n'a pas pu être établi : réessayez.");
}
redirect('facture-view', ['id' => $factureId]);
