<?php
/**
 * Générateur IA du constructeur de PHV (inclus par phv-beta-save, après l'enregistrement).
 * Brouillon complet : textes, produits du catalogue, blocs visuels utiles. Garde-fous :
 * formule Pro ou Premium, accord de la cliente recueilli en séance, données pseudonymisées,
 * uniquement la bibliothèque et le catalogue de la praticienne, contrôle des contre-indications,
 * brouillon « à vérifier » tant qu'il n'est pas validé. La version d'avant reste récupérable.
 */
require_once __DIR__ . '/../../data/ia.php';
require_once __DIR__ . '/../../data/consultation-beta.php';

$consultation = phvBetaConsultation($db, $consultId, $userId);
if (!iaAccesBrouillon($userId) && !(isAdmin() && iaCle() !== null && iaConfig()['active'])) {
    flashSet('error', "PHV enregistré. Le générateur IA est compris dans les formules Pro et Premium.");
    redirect('phv-beta', ['id' => $consultId]);
}
$seance = consultBetaCharger($db, $consultId, $userId);
if (($refus = iaRefusSeance($seance)) !== null) {
    flashSet('error', 'PHV enregistré, mais pas généré : ' . $refus . " Recueillez l'accord de la cliente sur l'écran de séance pour utiliser l'IA.");
    redirect('phv-beta', ['id' => $consultId]);
}
if (!iaSeanceDejaComptee($db, $userId, $consultId) && !iaPeutDebiter($db, $userId, iaPrixAction('seance'))) {
    flashSet('error', 'PHV enregistré, mais pas généré. ' . iaMessageCreditsManquants(iaPrixAction('seance')));
    redirect('phv-beta', ['id' => $consultId]);
}

$actuel = phvBetaContenu($db, $consultId);
// Fiches : celles retenues en séance et cochées dans le PHV ; à défaut, les mieux repérées d'après la consultation
$seance['fiches_retenues'] = array_values(array_unique(array_merge($seance['fiches_retenues'], $actuel['fiches'])));
if (!$seance['fiches_retenues']) {
    [$texte, $liees] = phvBetaTexteConsultation($db, $consultation);
    $seance['fiches_retenues'] = array_map(fn($x) => $x['fiche']['nom'], array_slice(phvBetaSuggestFiches($texte, $liees), 0, 2));
}
$options = [
    'style' => getPost('ia_style') === 'sobre' ? 'sobre' : 'illustre',
    'longueur' => getPost('ia_longueur') === 'essentiel' ? 'essentiel' : 'complet',
    'ton' => getPost('ia_ton') === 'tu' ? 'tu' : 'vous',
    'notes' => mb_substr(trim((string)getPost('ia_notes')), 0, 3000),
];

session_write_close(); // l'appel peut durer une minute : ne bloque pas les autres onglets
try {
    $brouillon = iaBrouillonPhv($db, $userId, $consultation, $seance, $options);
    $erreur = null;
} catch (RuntimeException $e) {
    $erreur = $e->getMessage();
}
session_start();
if ($erreur !== null) {
    flashSet('error', 'PHV enregistré, mais pas généré : ' . $erreur);
    redirect('phv-beta', ['id' => $consultId]);
}

// Prochain rendez-vous déjà fixé dans l'agenda : ajouté en fin de document
$rdv = phvBetaProchainRdv($db, $userId, (int)$consultation['client_id']);
if ($rdv['quand'] !== '') {
    $i = count(array_filter($brouillon['modules'], fn($m) => empty($m['masque'])));
    array_splice($brouillon['modules'], $i, 0, [['type' => 'rdv', 'd' => $rdv]]);
}
$brouillon['fiches'] = array_values(array_unique(array_merge($actuel['fiches'], $brouillon['fiches'])));
$brouillon['precedent'] = ['modules' => $actuel['modules'], 'sections' => $actuel['sections'], 'produits' => $actuel['produits'], 'le' => date('Y-m-d H:i:s')];
phvBetaEnregistrer($db, $consultId, $userId, $brouillon);
$nb = count(array_filter($brouillon['modules'], fn($m) => empty($m['masque'])));
flashSet('success', "Brouillon rédigé par l'IA ($nb blocs) : relisez chaque bloc, vérifiez les points signalés à droite, puis cochez « J'ai relu et validé ». Vous pouvez revenir à la version d'avant.");
redirect('phv-beta', ['id' => $consultId]);
