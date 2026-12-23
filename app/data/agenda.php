<?php
/**
 * Agenda : visio intégrée d'un rendez-vous et e-mail de confirmation à la
 * cliente.
 */
require_once __DIR__ . '/visio.php';
require_once __DIR__ . '/consultation-beta.php';

/**
 * Rattache au rendez-vous une consultation (écran de séance) et sa salle de
 * visio, valable jusqu'au lendemain du rendez-vous. Renvoie l'id de la
 * consultation. Le rendez-vous doit avoir une cliente.
 */
function rdvPreparerVisio(PDO $db, array $rdv, int $userId): int
{
    $rdvId = (int)$rdv['id'];
    $dejaEnTransaction = $db->inTransaction();
    if (!$dejaEnTransaction) {
        $db->beginTransaction();
    }
    try {
        $consultId = 0;
        if (!empty($rdv['consultation_id'])) {
            $st = $db->prepare("SELECT id FROM consultations WHERE id = ? AND user_id = ? AND client_id = ?");
            $st->execute([(int)$rdv['consultation_id'], $userId, (int)$rdv['client_id']]);
            $consultId = (int)$st->fetchColumn();
        }
        if (!$consultId) {
            $st = $db->prepare("SELECT COUNT(*) FROM consultations WHERE user_id = ? AND client_id = ?");
            $st->execute([$userId, (int)$rdv['client_id']]);
            $typeSeance = ((int)$st->fetchColumn() === 0 && $rdv['type_rdv'] !== 'suivi') ? 'premiere' : 'suivi';
            $motif = RDV_TYPES[$rdv['type_rdv']]['label'] ?? 'Consultation';
            $db->prepare("INSERT INTO consultations (client_id, user_id, motif, date_consultation, type_seance, statut, current_step) VALUES (?, ?, ?, ?, ?, 'en_cours', 1)")
                ->execute([(int)$rdv['client_id'], $userId, $motif, $rdv['date_rdv'], $typeSeance]);
            $consultId = (int)$db->lastInsertId();
            $db->prepare("UPDATE rendez_vous SET consultation_id = ? WHERE id = ? AND user_id = ?")->execute([$consultId, $rdvId, $userId]);
        }
        consultBetaCreer($db, $consultId, $userId);
        $db->prepare("UPDATE rendez_vous SET visio_enabled = 1 WHERE id = ? AND user_id = ?")->execute([$rdvId, $userId]);
        $finRdv = $rdv['date_rdv'] . ' ' . ($rdv['heure_fin'] ?: '23:59:00');
        visioSalle($db, $consultId, $userId, true, date('Y-m-d 23:59:59', strtotime($finRdv . ' +1 day')));
        if (!$dejaEnTransaction) {
            $db->commit();
        }
        return $consultId;
    } catch (Throwable $e) {
        if (!$dejaEnTransaction && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

/** Lien de visio de la cliente pour ce rendez-vous (null s'il n'est pas prêt). */
function rdvLienVisio(PDO $db, array $rdv, int $userId): ?string
{
    if (empty($rdv['consultation_id'])) {
        return null;
    }
    try {
        $s = visioSalle($db, (int)$rdv['consultation_id'], $userId);
    } catch (PDOException $e) {
        return null;
    }
    return ($s && $s['statut'] !== 'terminee' && $s['expire_at'] > date('Y-m-d H:i:s')) ? visioUrlClient($s['token']) : null;
}

/**
 * E-mail de confirmation du rendez-vous à la cliente (avec le lien de visio
 * s'il y en a un). Renvoie un message d'état pour le praticien.
 */
function rdvEnvoyerConfirmation(PDO $db, int $rdvId, int $userId, bool $modification, bool $rappel = false, bool $avecVisio = true): string
{
    require_once __DIR__ . '/email.php';
    if (!emailPret()) {
        return "La confirmation n'a pas été envoyée : l'envoi d'e-mails n'est pas encore configuré.";
    }
    $st = $db->prepare("SELECT r.*, c.prenom AS client_prenom, c.nom AS client_nom, c.email AS client_email
        FROM rendez_vous r JOIN clients c ON c.id = r.client_id AND c.user_id = r.user_id
        WHERE r.id = ? AND r.user_id = ?");
    $st->execute([$rdvId, $userId]);
    $rdv = $st->fetch();
    if (!$rdv || !emailAdresseValide((string)$rdv['client_email'])) {
        return "La confirmation n'a pas été envoyée : le client n'a pas d'adresse e-mail valide dans sa fiche.";
    }
    $st = $db->prepare("SELECT prenom, nom, email FROM users WHERE id = ?");
    $st->execute([$userId]);
    $p = $st->fetch() ?: ['prenom' => '', 'nom' => '', 'email' => ''];
    $nomPraticien = trim($p['prenom'] . ' ' . $p['nom']);

    $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $mois = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $t = strtotime($rdv['date_rdv']);
    $quand = $jours[(int)date('w', $t)] . ' ' . (int)date('j', $t) . ' ' . $mois[(int)date('n', $t)] . ' ' . date('Y', $t)
        . ' à ' . str_replace(':', 'h', substr((string)$rdv['heure_debut'], 0, 5));

    $lien = ($avecVisio && !empty($rdv['visio_enabled'])) ? rdvLienVisio($db, $rdv, $userId) : null;
    $jeton = (string)($rdv['resa_token'] ?? ''); // pris en ligne : le client a sa page de rendez-vous
    $paragraphes = [
        'Bonjour ' . $rdv['client_prenom'] . ',',
        ($rappel ? 'Petit rappel : votre' : ($modification ? 'Votre rendez-vous a été modifié. Votre' : 'Votre')) . ' rendez-vous avec ' . $nomPraticien . ' est prévu le ' . $quand
            . ' (' . (($rdv['prestation_nom'] ?? '') ?: (RDV_TYPES[$rdv['type_rdv']]['label'] ?? 'consultation')) . ', ' . (int)$rdv['duree_minutes'] . ' minutes).',
    ];
    if ($lien) {
        $paragraphes[] = 'La séance a lieu en visio. Le jour venu, ouvrez le lien ci-dessous quelques minutes avant l\'heure : pas de compte ni d\'application à installer, un téléphone, une tablette ou un ordinateur avec micro et caméra suffit. Vous patienterez en salle d\'attente jusqu\'à ce que ' . $nomPraticien . ' vous fasse entrer.';
    } elseif ($jeton !== '' && !empty($rdv['visio_enabled'])) {
        $paragraphes[] = 'La séance a lieu en visio, sans compte ni application à installer. Le jour venu, le bouton pour rejoindre la séance sera sur la page de votre rendez-vous, ci-dessous.';
    } elseif ($jeton !== '' && ($rdv['resa_lieu'] ?? '') === 'telephone') {
        $paragraphes[] = 'La séance a lieu par téléphone : ' . $nomPraticien . ' vous appelle au numéro indiqué.';
    } elseif (!empty($rdv['lieu']) && $rdv['type_rdv'] !== 'telephone') {
        $paragraphes[] = 'Lieu : ' . $rdv['lieu'] . '.';
    }
    $page = $jeton !== '' ? appUrlAbsolue() . '/index.php?page=rdv-client&t=' . $jeton : null;
    $paragraphes[] = 'Un empêchement ? ' . ($page ? 'Annulez depuis la page de votre rendez-vous' . ($lien ? ' (' . $page . ')' : '') . ', ou répondez à ce message.' : 'Répondez simplement à ce message.');

    $ok = emailEnvoyer((string)$rdv['client_email'],
        ($rappel ? 'Rappel : votre rendez-vous' : ($modification ? 'Rendez-vous modifié' : 'Confirmation de votre rendez-vous')) . ' du ' . date('d/m/Y', $t),
        emailGabarit($rappel ? 'Votre rendez-vous approche' : ($modification ? 'Rendez-vous modifié' : 'Votre rendez-vous est confirmé'), $paragraphes,
            $lien ? ['texte' => 'Rejoindre la visio', 'url' => $lien] : ($page ? ['texte' => 'Voir mon rendez-vous', 'url' => $page] : null),
            'Message envoyé par ' . APP_NAME . ' pour ' . $nomPraticien . '.'),
        [
            'nom_destinataire' => trim($rdv['client_prenom'] . ' ' . $rdv['client_nom']),
            'nom_expediteur' => $nomPraticien !== '' ? $nomPraticien . ' via ' . APP_NAME : APP_NAME,
            'repondre_a' => (string)$p['email'],
        ]);
    if ($rappel) {
        return $ok ? 'Rappel envoyé.' : 'Échec du rappel.';
    }
    return $ok ? 'Confirmation envoyée par e-mail à ' . $rdv['client_email'] . '.' : "L'envoi de la confirmation a échoué : réessayez plus tard.";
}
