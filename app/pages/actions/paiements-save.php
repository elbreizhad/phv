<?php
/**
 * Praticien : enregistre ses moyens de paiement, puis (selon le bouton)
 * l'envoie s'inscrire chez Stripe ou relit l'état de son compte Stripe.
 * $action vient du routeur : paiements-save | stripe-connect | stripe-actualiser
 */
require_once __DIR__ . '/../../data/paiements.php';

$db = getDB();
$userId = currentUserId();
$cfg = payConfig();
$autorises = $cfg['modes_autorises'];

try {
    ['modes' => $modes, 'avertir' => $avertir, 'erreur' => $erreur] = payChoixEnregistrer($db, $userId, $_POST);

    if ($action === 'stripe-connect') {
        if (!payStripeDispo()) {
            flashSet('error', "Le paiement par carte n'est pas activé par l'administrateur.");
            redirect('paiements');
        }
        // on part chez Stripe (formulaire hébergé par Stripe), retour sur cette page
        header('Location: ' . stripeLienInscription($db, $userId), true, 303);
        exit;
    }
    if ($action === 'stripe-actualiser' && payStripeDispo()) {
        $etat = stripeActualiser($db, $userId);
        $avertir[] = $etat['pret'] ? 'Compte Stripe : prêt à encaisser.' : 'Compte Stripe : pas encore prêt.';
    }
    if ($modes === [] && $autorises) {
        $avertir[] = "Aucun moyen de paiement n'est proposé à vos clients.";
    }
    // saisie refusée (lien, IBAN ou BIC invalide) : message en rouge
    flashSet($erreur ? 'error' : 'success',
        'Moyens de paiement enregistrés.' . ($avertir ? ' ' . implode(' ', $avertir) : ''));
} catch (RuntimeException $e) {
    flashSet('error', messageErreur($e));
} catch (PDOException $e) {
    flashSet('error', "Les paiements ne sont pas encore installés sur le serveur : l'administrateur doit lancer le déploiement.");
}
redirect('paiements');
