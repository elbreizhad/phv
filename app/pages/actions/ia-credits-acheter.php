<?php
/** Achat de crédits IA (à l'unité, quantité choisie, ou en pack) : redirige vers la page de paiement Stripe. */
require_once __DIR__ . '/../../data/ia.php';
require_once __DIR__ . '/../../data/ia-credits.php';

$uid = currentUserId();
try {
    if (!isAdmin() && !hasActiveSubscription($uid)) {
        throw new RuntimeException('Les crédits servent avec un abonnement en cours : choisissez d\'abord une formule.');
    }
    if (isAdmin() || !iaAccesBrouillon($uid)) {
        throw new RuntimeException("Les crédits IA sont réservés aux formules Pro et Premium.");
    }
    header('Location: ' . iaCreditsCheckout(getDB(), $uid, (string)getPost('offre'), (int)getPost('quantite')), true, 303);
    exit;
} catch (RuntimeException | PDOException $e) {
    flashSet('error', $e instanceof PDOException ? "L'achat n'est pas encore disponible : relancez le déploiement." : $e->getMessage());
}
redirect('abonnement');
