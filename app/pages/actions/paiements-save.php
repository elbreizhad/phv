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
    $modes = array_values(array_intersect($autorises, (array)($_POST['modes'] ?? [])));
    $moments = array_values(array_intersect(array_keys(payMoments()), (array)($_POST['moments'] ?? [])));
    $cabinet = array_values(array_intersect(array_keys(payMoyensCabinet()), (array)($_POST['cabinet'] ?? [])));
    $avertir = [];

    $lien = trim(getPost('lien_paiement'));
    if ($lien !== '' && (!filter_var($lien, FILTER_VALIDATE_URL) || !preg_match('#^https://#i', $lien) || strlen($lien) > 500)) {
        $avertir[] = 'Le lien de paiement doit être une adresse complète en https://.';
        $lien = null;
    }
    $ibanSaisi = trim(getPost('virement_iban'));
    $iban = $ibanSaisi === '' ? '' : payIbanValide($ibanSaisi);
    if ($iban === null) {
        $avertir[] = "L'IBAN saisi n'est pas valide (vérifiez les chiffres).";
    }
    $bic = strtoupper(preg_replace('/\s+/', '', getPost('virement_bic')));
    if ($bic !== '' && !preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $bic)) {
        $avertir[] = "Le BIC n'est pas valide (8 ou 11 caractères).";
        $bic = null;
    }
    $titulaire = mb_substr(trim(getPost('virement_titulaire')), 0, 140);

    // un moyen coché mais incomplet n'est pas proposé aux clientes
    if (in_array('lien', $modes, true) && !$lien) {
        $modes = array_values(array_diff($modes, ['lien']));
        $avertir[] = $lien === null ? 'Il n\'est donc pas proposé pour l\'instant.' : 'Lien de paiement non proposé : adresse manquante.';
    }
    if (in_array('virement', $modes, true) && (!$iban || $titulaire === '')) {
        $modes = array_values(array_diff($modes, ['virement']));
        $avertir[] = 'Virement non proposé : titulaire et IBAN valides nécessaires.';
    }
    if (in_array('stripe', $modes, true) && !$moments) {
        $moments = ['avant_visio'];
    }

    $champs = [
        'modes' => implode(',', $modes),
        'moments' => implode(',', $moments),
        'cabinet_moyens' => implode(',', $cabinet),
        'instructions' => mb_substr(trim(getPost('instructions')), 0, 1000),
        'virement_titulaire' => $titulaire,
    ];
    if ($lien !== null) {
        $champs['lien_paiement'] = $lien;
    }
    if ($iban !== null) {
        $champs['virement_iban'] = $iban;
    }
    if ($bic !== null) {
        $champs['virement_bic'] = $bic;
    }
    payPraticienMaj($db, $userId, $champs);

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
        $avertir[] = "Aucun moyen de paiement n'est proposé à vos clientes.";
    }
    // saisie refusée (lien, IBAN ou BIC invalide) : message en rouge
    flashSet($iban === null || $lien === null || $bic === null ? 'error' : 'success',
        'Moyens de paiement enregistrés.' . ($avertir ? ' ' . implode(' ', $avertir) : ''));
} catch (RuntimeException $e) {
    flashSet('error', $e->getMessage());
} catch (PDOException $e) {
    flashSet('error', "Les paiements ne sont pas encore installés sur le serveur : l'administrateur doit lancer le déploiement.");
}
redirect('paiements');
