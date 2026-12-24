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
    // règlement remis en main propre : « Remboursé » (par carte en ligne, Stripe le dira)
    $db->prepare("UPDATE paiements_seance SET statut = 'rembourse', rembourse_cents = montant_cents, rembourse_at = NOW() WHERE facture_id = ? AND user_id = ? AND statut = 'paye' AND moyen <> 'stripe'")
        ->execute([$factureId, $userId]);
    flashSet('success', 'Facture annulée : voici son avoir, à remettre au client.');
    redirect('facture-view', ['id' => $avoir]);
} catch (RuntimeException $e) {
    flashSet('error', messageErreur($e));
} catch (PDOException $e) {
    error_log('Avoir : ' . $e->getMessage());
    flashSet('error', "L'avoir n'a pas pu être établi : réessayez.");
}
redirect('facture-view', ['id' => $factureId]);
