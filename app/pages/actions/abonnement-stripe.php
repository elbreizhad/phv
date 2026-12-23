<?php
/**
 * Actions du praticien sur son abonnement : souscrire (page de paiement
 * Stripe) ou ouvrir l'espace client Stripe.
 */
require_once __DIR__ . '/../../data/abonnements.php';

try {
    $db = getDB();
    $url = getPost('action') === 'abonnement-portail'
        ? aboPortail($db, currentUserId(), (string)getPost('but'))
        : aboCheckout($db, currentUserId(), (string)getPost('formule'), (string)getPost('periodicite', 'mensuel'));
    header('Location: ' . $url, true, 303);
    exit;
} catch (RuntimeException $e) {
    flashSet('error', messageErreur($e));
}
redirect('abonnement');
