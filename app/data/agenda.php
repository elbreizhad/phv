<?php
/**
 * Agenda : visio intégrée d'un rendez-vous et e-mail de confirmation à la
 * cliente.
 */
require_once __DIR__ . '/visio.php';
require_once __DIR__ . '/consultation-beta.php';
require_once __DIR__ . '/reservation.php'; // resaDuree()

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
            $motif = ($rdv['prestation_nom'] ?? '') ?: (RDV_TYPES[$rdv['type_rdv']]['label'] ?? 'Consultation');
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
        require_once __DIR__ . '/paiements.php';
        payRelierSeance($db, $userId, $consultId);
        return $consultId;
    } catch (Throwable $e) {
        if (!$dejaEnTransaction && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

/**
 * Rendez-vous annulé : le lien de visio et la demande de règlement encore
 * ouverte sont fermés. Renvoie le règlement déjà reçu, à rembourser (ou null).
 */
function rdvFermerSuites(PDO $db, int $rdvId, int $userId): ?array
{
    require_once __DIR__ . '/paiements.php';
    try {
        $db->prepare("UPDATE visio_salles s JOIN rendez_vous r ON r.consultation_id = s.consultation_id AND r.user_id = s.user_id SET s.statut = 'terminee'
            WHERE r.id = ? AND r.user_id = ? AND r.statut = 'annule'
              AND NOT EXISTS (SELECT 1 FROM rendez_vous a WHERE a.consultation_id = r.consultation_id AND a.statut IN ('planifie', 'confirme'))")->execute([$rdvId, $userId]);
    } catch (PDOException $e) {
        // tables de visio pas encore créées
    }
    foreach (payDuRdv($db, $userId, $rdvId, 'a_payer') as $p) {
        if (!payFermerSession($db, $p)) { // true : le client venait de payer
            $db->prepare("UPDATE paiements_seance SET statut = 'annule' WHERE id = ? AND statut = 'a_payer'")->execute([$p['id']]);
        }
    }
    return payCumul(payDuRdv($db, $userId, $rdvId, 'paye'));
}

/** « Le client avait réglé … » : quoi faire de l'argent déjà reçu. */
function rdvTexteRembourser(array $pay): string
{
    return 'Le client avait déjà réglé ' . payEuros((int)$pay['montant_cents'] - (int)($pay['rembourse_cents'] ?? 0)) . ' : si vous le remboursez, '
        . ($pay['moyen'] === 'stripe' ? 'faites-le depuis votre compte Stripe, l\'avoir se fera tout seul.' : 'notez-le avec « Rembourser (avoir) » sur sa facture.');
}

/** Séance déjà rattachée à ce rendez-vous (0 : aucune). */
function rdvSeance(PDO $db, int $rdvId, int $userId, int $clientId): int
{
    $st = $db->prepare('SELECT c.id FROM rendez_vous r JOIN consultations c ON c.id = r.consultation_id AND c.user_id = r.user_id AND c.client_id = r.client_id
        WHERE r.id = ? AND r.user_id = ? AND r.client_id = ?');
    $st->execute([$rdvId, $userId, $clientId]);
    return (int)$st->fetchColumn();
}

/** Séance encore ouverte d'un rendez-vous d'aujourd'hui de ce client : ['id', 'heure_debut'] ou null. */
function rdvSeanceDuJour(PDO $db, int $userId, int $clientId): ?array
{
    $st = $db->prepare("SELECT c.id, r.heure_debut FROM rendez_vous r JOIN consultations c ON c.id = r.consultation_id AND c.user_id = r.user_id AND c.client_id = r.client_id
        WHERE r.user_id = ? AND r.client_id = ? AND r.date_rdv = CURDATE() AND r.statut IN ('planifie', 'confirme') AND c.statut = 'en_cours' ORDER BY r.heure_debut LIMIT 1");
    $st->execute([$userId, $clientId]);
    return $st->fetch() ?: null;
}

/** La visio de ce rendez-vous a-t-elle déjà eu lieu (raccrochée par le praticien) ? */
function rdvVisioFaite(PDO $db, array $rdv): bool
{
    if (empty($rdv['consultation_id'])) {
        return false;
    }
    $st = $db->prepare("SELECT statut FROM visio_salles WHERE consultation_id = ? AND user_id = ?");
    $st->execute([(int)$rdv['consultation_id'], (int)$rdv['user_id']]);
    return $st->fetchColumn() === 'terminee';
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
    try { // même nom que sur sa page publique
        $st = $db->prepare("SELECT nom_affiche FROM praticien_pages WHERE user_id = ?");
        $st->execute([$userId]);
        $nomPraticien = trim((string)$st->fetchColumn()) ?: $nomPraticien;
    } catch (PDOException $e) {
    }

    $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $mois = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $t = strtotime($rdv['date_rdv']);
    $quand = $jours[(int)date('w', $t)] . ' ' . (int)date('j', $t) . ' ' . $mois[(int)date('n', $t)] . ' ' . date('Y', $t)
        . ' à ' . str_replace(':', 'h', substr((string)$rdv['heure_debut'], 0, 5)) . (!empty($rdv['visio_enabled']) ? ', heure de Paris' : '');

    $lien = ($avecVisio && !empty($rdv['visio_enabled'])) ? rdvLienVisio($db, $rdv, $userId) : null;
    $jeton = (string)($rdv['resa_token'] ?? ''); // pris en ligne : le client a sa page de rendez-vous
    $paragraphes = [
        'Bonjour ' . $rdv['client_prenom'] . ',',
        ($rappel ? 'Petit rappel : votre' : ($modification ? 'Votre rendez-vous a été modifié. Votre' : 'Votre')) . ' rendez-vous avec ' . $nomPraticien . ' est prévu le ' . $quand
            . ' (' . (($rdv['prestation_nom'] ?? '') ?: (RDV_TYPES[$rdv['type_rdv']]['label'] ?? 'consultation')) . ', ' . resaDuree((int)$rdv['duree_minutes']) . ').',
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
    if (!$rappel && $rdv['tarif'] !== null && $rdv['tarif'] !== '') {
        $paragraphes[] = (float)$rdv['tarif'] > 0 ? 'Tarif : ' . resaPrix($rdv['tarif']) . '.' : 'Cette séance vous est offerte.';
    }
    $page = $jeton !== '' ? appUrlAbsolue() . '/index.php?page=rdv-client&t=' . $jeton : null;
    require_once __DIR__ . '/reservation-suite.php';
    $annulable = $page && resaAnnulable($db, $rdv); // sinon la page refuserait l'annulation promise
    $paragraphes[] = 'Un empêchement ? ' . ($annulable ? 'Annulez depuis la page de votre rendez-vous' . ($lien ? ' (' . $page . ')' : '') . ', ou répondez à ce message.' : 'Répondez simplement à ce message.');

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

/**
 * Envoie au client le questionnaire « avant séance » d'un rendez-vous (créé au
 * besoin ; le même lien repart s'il n'est pas encore rempli).
 * @return string|null message d'erreur, ou null si l'e-mail est parti
 */
function rdvEnvoyerQuestionnaire(PDO $db, int $rdvId, int $userId): ?string
{
    require_once __DIR__ . '/email.php';
    require_once __DIR__ . '/questionnaires.php';
    require_once __DIR__ . '/comptes.php';
    if (!emailPret()) {
        return "L'envoi d'e-mails n'est pas encore configuré.";
    }
    $st = $db->prepare("SELECT r.*, c.prenom AS client_prenom, c.nom AS client_nom, c.email AS client_email, u.prenom AS p_prenom, u.nom AS p_nom, u.email AS p_email
        FROM rendez_vous r JOIN clients c ON c.id = r.client_id AND c.user_id = r.user_id JOIN users u ON u.id = r.user_id WHERE r.id = ? AND r.user_id = ?");
    $st->execute([$rdvId, $userId]);
    $r = $st->fetch();
    if (!$r || !emailAdresseValide((string)$r['client_email'])) {
        return "Le client n'a pas d'adresse e-mail valide dans sa fiche.";
    }
    $consultId = (int)$r['consultation_id'] ?: null;
    $st = $db->prepare("SELECT id, token, rempli_at FROM questionnaires_cliente WHERE user_id = ? AND client_id = ? AND type = 'avant'
        AND (rdv_id = ? OR (consultation_id IS NOT NULL AND consultation_id = ?)) AND expire_at > NOW() ORDER BY rempli_at IS NULL, id DESC LIMIT 1");
    $st->execute([$userId, (int)$r['client_id'], $rdvId, $consultId]);
    $q = $st->fetch();
    if ($q && $q['rempli_at']) {
        return 'Le client a déjà rempli ce questionnaire.';
    }
    $token = $q ? $q['token'] : questCreer($db, $userId, (int)$r['client_id'], $consultId, 'avant', null, $r['date_rdv'], $rdvId);
    $db->prepare('UPDATE questionnaires_cliente SET envoye_at = NOW() WHERE token = ?')->execute([$token]);
    $nomP = trim($r['p_prenom'] . ' ' . $r['p_nom']);
    $ok = emailEnvoyer((string)$r['client_email'], 'Avant votre séance : quelques questions', emailGabarit('Préparons votre séance', [
        'Bonjour ' . $r['client_prenom'] . ',',
        'Votre séance avec ' . $nomP . ' a lieu le ' . resaDateFr($r['date_rdv']) . ' à ' . str_replace(':', 'h', substr((string)$r['heure_debut'], 0, 5)) . '. Pour la préparer, ' . $nomP . ' vous propose un court questionnaire (2 minutes) : énergie, sommeil, digestion, traitements en cours et attentes.',
        'Vos réponses ne vont qu\'à ' . $nomP . '.',
    ], ['texte' => 'Répondre au questionnaire', 'url' => rtrim(compteUrlBase(), '/') . '/index.php?page=questionnaire&t=' . $token], 'Message envoyé par ' . APP_NAME . ' pour ' . $nomP . '.'), [
        'nom_destinataire' => trim($r['client_prenom'] . ' ' . $r['client_nom']),
        'nom_expediteur' => $nomP !== '' ? $nomP . ' via ' . APP_NAME : APP_NAME,
        'repondre_a' => (string)$r['p_email'],
    ]);
    if (!$ok) {
        $db->prepare('UPDATE questionnaires_cliente SET envoye_at = NULL, essais = essais + 1 WHERE token = ?')->execute([$token]); // l'agenda ne doit pas dire « envoyé »
        return "L'envoi a échoué : réessayez plus tard.";
    }
    return null;
}

/**
 * Passe à « Terminé » les rendez-vous dont la séance est faite (PHV commencé
 * ou envoyé) ou dont l'heure de fin est passée depuis deux heures. Le
 * praticien peut ensuite indiquer une absence.
 */
function rdvCloturer(PDO $db, ?int $userId = null): void
{
    try {
        $db->prepare("UPDATE rendez_vous r LEFT JOIN consultations c ON c.id = r.consultation_id SET r.statut = 'termine'
            WHERE r.statut IN ('planifie', 'confirme', 'en_cours') AND COALESCE(r.resa_etat, '') NOT IN ('nouvelle', 'attente')
              AND (c.statut IN ('phv', 'terminee') OR TIMESTAMP(r.date_rdv, r.heure_fin) < NOW() - INTERVAL 2 HOUR)" . ($userId ? ' AND r.user_id = ?' : ''))
            ->execute($userId ? [$userId] : []);
    } catch (PDOException $e) {
        // colonnes créées à la prochaine mise à niveau
    }
}
