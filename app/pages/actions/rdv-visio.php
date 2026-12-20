<?php
/**
 * Agenda : visio intégrée d'un rendez-vous.
 *
 * Rattache au rendez-vous une consultation (écran de séance) et sa salle de
 * visio, puis :
 *  - quoi=ouvrir : ouvre l'écran de séance, la visio démarre d'elle-même ;
 *  - quoi=lien   : revient à l'agenda pour copier le lien de la cliente.
 * Le lien reste valable jusqu'au lendemain du rendez-vous.
 */
require_once __DIR__ . '/../../data/formules.php';
require_once __DIR__ . '/../../data/agenda.php';

$db = getDB();
$userId = currentUserId();
$rdvId = (int)getPost('rdv_id');
$quoi = getPost('quoi') === 'lien' ? 'lien' : 'ouvrir';

if (!formuleAuMoins($userId, 'pro')) {
    flashSet('error', 'La visio intégrée est comprise dans les formules Pro et Premium (page Abonnement).');
    redirect('agenda');
}

$st = $db->prepare("SELECT * FROM rendez_vous WHERE id = ? AND user_id = ?");
$st->execute([$rdvId, $userId]);
$rdv = $st->fetch();
if (!$rdv) {
    flashSet('error', 'Rendez-vous introuvable.');
    redirect('agenda');
}
$retour = ['date' => $rdv['date_rdv'], 'voir' => $rdvId];
if (!$rdv['client_id']) {
    flashSet('error', 'Choisissez d\'abord la cliente du rendez-vous (Modifier), la visio est rattachée à son dossier.');
    redirect('agenda', $retour);
}
if (in_array($rdv['statut'], ['annule', 'termine', 'no_show'], true)) {
    flashSet('error', 'Ce rendez-vous est clos : la visio n\'est plus disponible.');
    redirect('agenda', $retour);
}

try {
    $consultId = rdvPreparerVisio($db, $rdv, $userId);
} catch (PDOException $e) {
    flashSet('error', 'La visio n\'est pas encore prête (relancez le déploiement) ou une erreur est survenue.');
    redirect('agenda', $retour);
}

if ($quoi === 'ouvrir') {
    redirect('consultation-beta', ['id' => $consultId]);
}
flashSet('success', 'Lien de visio prêt : copiez-le pour la cliente.');
redirect('agenda', $retour);
