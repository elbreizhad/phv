<?php
/** Achat de séances IA supplémentaires : redirige vers la page de paiement Stripe. */
require_once __DIR__ . '/../../data/ia.php';
require_once __DIR__ . '/../../data/ia-credits.php';

$uid = currentUserId();
try {
    if (isAdmin() || !iaAccesBrouillon($uid)) {
        throw new RuntimeException("Les séances avec l'IA sont comprises dans les formules Pro et Premium.");
    }
    header('Location: ' . iaCreditsCheckout(getDB(), $uid, (string)getPost('offre')), true, 303);
    exit;
} catch (RuntimeException | PDOException $e) {
    flashSet('error', $e instanceof PDOException ? "L'achat n'est pas encore disponible : relancez le déploiement." : $e->getMessage());
}
redirect('abonnement');
