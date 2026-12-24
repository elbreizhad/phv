<?php
/**
 * Praticien : crée un lien de règlement (depuis une facture ou une demande
 * de RDV), ou met à jour un règlement (réglé à la main, annulé).
 * $action vient du routeur : paiement-demander | paiement-maj
 */
require_once __DIR__ . '/../../data/paiements.php';
require_once __DIR__ . '/../../data/factures.php';

$db = getDB();
$userId = currentUserId();
$retour = getPost('retour') === 'demandes' ? 'demandes' : (getPost('retour') === 'facture-view' ? 'facture-view' : 'reglements');
$params = $retour === 'facture-view' ? ['id' => (int)getPost('facture_id')] : ($retour === 'demandes' ? ['statut' => getPost('statut_retour') ?: 'nouvelle'] : []);

try {
    if ($action === 'paiement-maj') {
        $pay = paySeanceParId($db, (int)getPost('paiement_id'));
        if (!$pay || (int)$pay['user_id'] !== $userId) {
            throw new RuntimeException('Règlement introuvable.');
        }
        $quoi = getPost('quoi');
        if (in_array($quoi, ['annuler', 'paye'], true) && payFermerSession($db, $pay)) {
            flashSet('success', 'Le client vient de régler en ligne : le règlement est enregistré' . paySeanceBilan($db, (int)$pay['id']));
        } elseif ($quoi === 'annuler' && $pay['statut'] === 'a_payer') {
            $db->prepare("UPDATE paiements_seance SET statut = 'annule' WHERE id = ?")->execute([$pay['id']]);
            flashSet('success', 'Demande de règlement annulée : le lien ne permet plus de payer.');
        } elseif ($quoi === 'paye' && $pay['statut'] === 'a_payer') {
            $moyen = in_array(getPost('moyen'), ['virement', 'especes', 'cheque', 'carte', 'lien'], true) ? getPost('moyen') : 'autre';
            paySeanceMarquerPaye($db, $pay, $moyen);
            flashSet('success', 'Règlement noté comme reçu' . paySeanceBilan($db, (int)$pay['id']));
        }
        redirect($retour, $params);
    }

    // paiement-demander
    $p = payPraticien($db, $userId);
    if (!payPraticienActif($p)) {
        flashSet('error', "Choisissez d'abord vos moyens de paiement (Réglages › Moyens de paiement).");
        redirect('paiements');
    }
    $montant = (int)round((float)str_replace(',', '.', getPost('montant')) * 100);
    if ($pid = (int)getPost('prestation_id')) {
        $st = $db->prepare("SELECT nom, tarif FROM prestations WHERE id = ? AND user_id = ?");
        $st->execute([$pid, $userId]);
        if ($pr = $st->fetch()) {
            $montant = (int)round((float)$pr['tarif'] * 100);
            $libellePrestation = $pr['nom'];
        }
    }

    if ($fid = (int)getPost('facture_id')) {
        $st = $db->prepare("SELECT f.*, c.email FROM factures f JOIN clients c ON c.id = f.client_id WHERE f.id = ? AND f.user_id = ?");
        $st->execute([$fid, $userId]);
        $f = $st->fetch();
        if (!$f || in_array($f['statut'], ['payee', 'annulee'], true)) {
            throw new RuntimeException('Cette facture ne peut plus être réglée en ligne.');
        }
        if (($refus = factureRefusEmission($f)) !== null) {
            throw new RuntimeException($refus);
        }
        if (factureEstProvisoire($f['numero_facture'])) {
            // Demander le règlement revient à émettre la facture : numéro définitif.
            if (($manque = factureManque($db, $userId)) !== null) {
                throw new RuntimeException($manque);
            }
            $f['numero_facture'] = factureAttribuerNumero($db, (int)$f['id'], $userId);
            if ($f['statut'] === 'brouillon') {
                $db->prepare("UPDATE factures SET statut = 'envoyee' WHERE id = ? AND user_id = ?")->execute([$f['id'], $userId]);
            }
        }
        if (payReglementRecu($db, $userId, (int)$f['id'])) {
            throw new RuntimeException('Le client a déjà réglé cette facture : elle est marquée payée.');
        }
        payRelierFacture($db, $userId, (int)$f['id']); // demande déjà envoyée pendant la visio : la même, pas une deuxième
        paySeanceCreer($db, $userId, ['libelle' => 'Facture ' . factureNumeroAffiche($f['numero_facture']), 'montant_cents' => (int)round((float)$f['montant_ttc'] * 100),
            'contexte' => 'apres', 'client_id' => $f['client_id'], 'consultation_id' => $f['consultation_id'], 'facture_id' => $f['id'], 'email' => $f['email']]);
        flashSet('success', 'Lien de règlement prêt : copiez-le ou envoyez-le par e-mail.');
    } elseif ($did = (int)getPost('demande_id')) {
        $st = $db->prepare("SELECT * FROM demandes_rdv WHERE id = ? AND user_id = ?");
        $st->execute([$did, $userId]);
        $d = $st->fetch();
        if (!$d) {
            throw new RuntimeException('Demande introuvable.');
        }
        // cliente venue par naturovisio.fr : commission « site »
        paySeanceCreer($db, $userId, ['libelle' => $libellePrestation ?? 'Séance de naturopathie', 'montant_cents' => $montant,
            'contexte' => 'reservation', 'origine' => 'site', 'demande_id' => $d['id'], 'email' => $d['email']]);
        flashSet('success', 'Lien de règlement prêt : envoyez-le avec la confirmation du rendez-vous.');
    }
} catch (RuntimeException $e) {
    flashSet('error', messageErreur($e));
} catch (PDOException $e) {
    flashSet('error', "Les paiements ne sont pas encore installés sur le serveur : l'administrateur doit lancer le déploiement.");
}
redirect($retour, $params);
