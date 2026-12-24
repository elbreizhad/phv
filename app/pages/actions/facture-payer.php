<?php
/**
 * Action: Marquer une facture comme payée
 */
require_once __DIR__ . '/../../data/factures.php';
$db = getDB();
$userId = currentUserId();

$factureId = (int)getPost('facture_id');
$st = $db->prepare("SELECT numero_facture, statut, mode_paiement, montant_ttc, date_facture FROM factures WHERE id = ? AND user_id = ?");
$st->execute([$factureId, $userId]);
$facture = $st->fetch();
if (!$facture) {
    flashSet('error', 'Facture non trouvée.');
    redirect('factures');
}
if (in_array($facture['statut'], ['payee', 'annulee'], true) || (float)$facture['montant_ttc'] < 0) {
    flashSet('info', $facture['statut'] === 'payee' ? 'Cette facture est déjà payée.' : 'Cette facture est annulée.');
    redirect('facture-view', ['id' => $factureId]);
}
// Moyen choisi, sinon celui déjà noté sur la facture : jamais deviné
$modePaiement = isset(MODES_PAIEMENT[getPost('mode_paiement')]) ? getPost('mode_paiement') : (string)$facture['mode_paiement'];
$datePaiement = getPost('date_paiement') ?: date('Y-m-d');
if ($modePaiement === '' || !dateSaisie($datePaiement) || $datePaiement > date('Y-m-d')) {
    flashSet('error', $modePaiement === '' ? 'Indiquez comment le client a payé.' : "La date de paiement doit être celle d'aujourd'hui ou une date passée.");
    redirect('facture-view', ['id' => $factureId]);
}
if (factureEstProvisoire((string)$facture['numero_facture']) && ($manque = factureRefusEmission($facture) ?? factureManque($db, $userId)) !== null) {
    flashSet('error', $manque);
    redirect('facture-view', ['id' => $factureId]);
}

// Le lien de paiement en ligne est fermé : le client ne peut pas payer deux fois
require_once __DIR__ . '/../../data/paiements.php';
if ($recu = payReglementRecu($db, $userId, $factureId)) {
    factureAttribuerNumero($db, $factureId, $userId);
    payFacturerRegle($db, ['facture_id' => $factureId] + $recu);
    flashSet('warning', 'Le client avait déjà réglé ' . payEuros((int)$recu['montant_cents']) . ' le ' . formatDate(substr((string)$recu['payee_at'], 0, 10)) . ' : la facture est marquée payée à cette date. Ne l\'encaissez pas une seconde fois.');
    redirect('facture-view', ['id' => $factureId]);
}
payRelierFacture($db, $userId, $factureId);
$lien = paySeanceLiee($db, $userId, 'facture_id', $factureId);
if (payFermerDemandes($db, $userId, $factureId)) {
    flashSet('warning', 'Le client vient de régler cette facture en ligne : elle est déjà payée. Ne l\'encaissez pas une seconde fois.');
    redirect('facture-view', ['id' => $factureId]);
}

// une facture encaissée est émise : numéro définitif si elle était encore en brouillon
try {
    factureAttribuerNumero($db, $factureId, $userId);
} catch (Throwable $e) {
    flashSet('error', "Numérotation impossible : réessayez.");
    redirect('factures');
}
$db->prepare("UPDATE factures SET statut = 'payee', mode_paiement = ?, date_paiement = ?, reference_paiement = ? WHERE id = ? AND user_id = ? AND statut NOT IN ('payee', 'annulee')")
    ->execute([$modePaiement, $datePaiement, mb_substr(getPost('reference_paiement'), 0, 100), $factureId, $userId]);

flashSet('success', 'Facture marquée comme payée (' . mb_strtolower(MODES_PAIEMENT[$modePaiement]) . ').' . (($lien['statut'] ?? '') === 'a_payer' ? ' Le lien de règlement envoyé au client est fermé.' : ''));
redirect(getPost('retour') === 'facture-view' ? 'facture-view' : 'factures', getPost('retour') === 'facture-view' ? ['id' => $factureId] : []);
