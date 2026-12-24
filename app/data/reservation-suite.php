<?php
/**
 * Suite d'une réservation en ligne, côté appli : e-mails, fiche client,
 * acceptation, annulation.
 *
 * Le site enregistre le rendez-vous (resa_etat « nouvelle ») puis envoie le
 * visiteur sur la page « rdv-client » de l'appli, qui termine le travail. S'il
 * ferme la page avant, les envois automatiques le font au passage suivant.
 *
 * resa_etat : nouvelle -> attente (à confirmer par le praticien) ou confirmee ;
 * puis refusee, ou annulee.
 */
require_once __DIR__ . '/reservation.php';
require_once __DIR__ . '/agenda.php';
require_once __DIR__ . '/questionnaires.php';
require_once __DIR__ . '/email.php';

function resaUrlClient(string $jeton): string
{
    return appUrlAbsolue() . '/index.php?page=rdv-client&t=' . $jeton;
}

/** Rendez-vous pris en ligne, d'après le jeton du client (avec le praticien et ses coordonnées). */
function resaParJeton(PDO $db, string $jeton): ?array
{
    if (!preg_match('/^[a-f0-9]{32}$/', $jeton)) {
        return null;
    }
    $st = $db->prepare("SELECT r.*, u.prenom AS praticien_prenom, u.nom AS praticien_nom, u.email AS praticien_email, u.role, u.formule, u.ia_premium,
            pp.nom_affiche, pp.email_public, pp.telephone_public, pp.slug, pp.publie
        FROM rendez_vous r JOIN users u ON u.id = r.user_id LEFT JOIN praticien_pages pp ON pp.user_id = r.user_id WHERE r.resa_token = ?");
    $st->execute([$jeton]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

function resaDuPraticien(PDO $db, int $userId, int $rdvId): ?array
{
    $st = $db->prepare('SELECT resa_token FROM rendez_vous WHERE id = ? AND user_id = ?');
    $st->execute([$rdvId, $userId]);
    return resaParJeton($db, (string)$st->fetchColumn());
}

function resaQuand(array $rdv): string
{
    return resaDateFr($rdv['date_rdv']) . ' à ' . str_replace(':', 'h', substr((string)$rdv['heure_debut'], 0, 5));
}

function resaPraticienNom(array $rdv): string
{
    return trim((string)($rdv['nom_affiche'] ?? '')) ?: trim($rdv['praticien_prenom'] . ' ' . $rdv['praticien_nom']);
}

/** Heure du rendez-vous passée ? */
function resaPasse(array $rdv): bool
{
    return $rdv['date_rdv'] . ' ' . $rdv['heure_debut'] <= resaMaintenant()->format('Y-m-d H:i:s');
}

/** Rendez-vous terminé (heure de fin passée) ? */
function resaTermine(array $rdv): bool
{
    return $rdv['date_rdv'] . ' ' . $rdv['heure_fin'] <= resaMaintenant()->format('Y-m-d H:i:s');
}

/** Le client peut-il encore annuler lui-même ? */
function resaAnnulable(PDO $db, array $rdv): bool
{
    if (!in_array($rdv['resa_etat'], ['nouvelle', 'attente', 'confirmee'], true) || !in_array($rdv['statut'], ['planifie', 'confirme'], true)) {
        return false;
    }
    $limite = resaMaintenant()->modify('+' . resaReglages($db, (int)$rdv['user_id'])['annulation_heures'] . ' hours')->format('Y-m-d H:i:s');
    return !resaPasse($rdv) && ($rdv['resa_etat'] !== 'confirmee' || $rdv['date_rdv'] . ' ' . $rdv['heure_debut'] > $limite);
}

/** Message au client, au nom du praticien. */
function resaEcrireClient(array $rdv, string $email, string $titre, array $paragraphes, ?array $bouton = null): bool
{
    $nom = resaPraticienNom($rdv);
    return emailEnvoyer($email, $titre . ' : ' . date('d/m/Y', strtotime($rdv['date_rdv'])), emailGabarit($titre, $paragraphes, $bouton, 'Message envoyé par ' . APP_NAME . ' pour ' . $nom . '.'),
        ['nom_expediteur' => $nom . ' via ' . APP_NAME, 'repondre_a' => (string)$rdv['praticien_email']]);
}

/** Message au praticien : ni nom ni coordonnées du client (il les lit dans l'appli). */
function resaEcrirePraticien(array $rdv, string $titre, string $texte, string $page, array $params = []): void
{
    emailEnvoyer((string)$rdv['praticien_email'], $titre, emailGabarit($titre, ['Bonjour ' . $rdv['praticien_prenom'] . ',', $texte],
        ['texte' => 'Ouvrir l\'appli', 'url' => appUrlAbsolue() . '/index.php?' . http_build_query(['page' => $page] + $params)]));
}

/** Coordonnées à jour du client : la réservation, puis sa fiche une fois créée. */
function resaEmailClient(PDO $db, array $rdv): string
{
    if ((string)$rdv['resa_email'] !== '') {
        return $rdv['resa_email'];
    }
    $st = $db->prepare('SELECT email FROM clients WHERE id = ? AND user_id = ?');
    $st->execute([(int)$rdv['client_id'], (int)$rdv['user_id']]);
    return (string)$st->fetchColumn();
}

/** Premier traitement d'une réservation : fait une seule fois, même si deux pages l'appellent. */
function resaFinaliser(PDO $db, array $rdv): void
{
    if ($rdv['resa_etat'] !== 'nouvelle') {
        return;
    }
    $attente = $rdv['statut'] === 'planifie';
    $st = $db->prepare("UPDATE rendez_vous SET resa_etat = ? WHERE id = ? AND resa_etat = 'nouvelle'");
    $st->execute([$attente ? 'attente' : 'confirmee', (int)$rdv['id']]);
    if (!$st->rowCount()) {
        return;
    }
    $quoi = 'Le ' . resaQuand($rdv) . ' : ' . $rdv['prestation_nom'] . ' (' . mb_strtolower(RESA_LIEUX[$rdv['resa_lieu']] ?? '') . ').';
    if (!$attente) {
        $inconnu = $rdv['type_rdv'] === 'suivi' && !resaConnu($db, (int)$rdv['user_id'], (string)$rdv['resa_email']);
        resaConfirmer($db, $rdv);
        resaEcrirePraticien($rdv, 'Nouveau rendez-vous réservé en ligne', $quoi . ' Il est dans votre agenda.' . ($inconnu ? ' À noter : une séance de suivi a été choisie, mais aucune séance passée n\'est enregistrée avec cette adresse e-mail.' : ''), 'agenda', ['date' => $rdv['date_rdv'], 'vue' => 'jour']);
        return;
    }
    resaEcrireClient($rdv, $rdv['resa_email'], 'Votre demande de rendez-vous est bien reçue', ['Bonjour ' . $rdv['resa_prenom'] . ',',
        $quoi, resaPraticienNom($rdv) . ' doit encore confirmer ce rendez-vous : vous recevrez un e-mail. Le créneau vous est réservé en attendant.'],
        ['texte' => 'Voir ou annuler ma demande', 'url' => resaUrlClient($rdv['resa_token'])]);
    resaEcrirePraticien($rdv, 'Un rendez-vous à confirmer', $quoi . ' Acceptez ou refusez : le client attend votre réponse.', 'demandes');
}

/** Fiche client du rendez-vous : la même personne (nom, prénom et e-mail identiques), sinon une nouvelle fiche. */
function resaClient(PDO $db, array $rdv): int
{
    if ($rdv['client_id']) {
        return (int)$rdv['client_id'];
    }
    $uid = (int)$rdv['user_id'];
    $st = $db->prepare('SELECT id FROM clients WHERE user_id = ? AND email = ? AND nom = ? AND prenom = ? AND archive_at IS NULL ORDER BY id LIMIT 1');
    $st->execute([$uid, $rdv['resa_email'], $rdv['resa_nom'], $rdv['resa_prenom']]);
    $id = (int)$st->fetchColumn();
    if (!$id) {
        $db->prepare('INSERT INTO clients (user_id, nom, prenom, email, telephone, notes) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$uid, $rdv['resa_nom'], $rdv['resa_prenom'], $rdv['resa_email'], $rdv['resa_telephone'], 'Fiche créée par la réservation en ligne le ' . resaMaintenant()->format('d/m/Y') . '.']);
        $id = (int)$db->lastInsertId();
    }
    return $id;
}

/** Nom et adresse du cabinet, sur une ligne. */
function resaAdresseCabinet(PDO $db, int $userId): string
{
    require_once __DIR__ . '/adresses.php';
    $st = $db->prepare('SELECT * FROM user_settings WHERE user_id = ?');
    $st->execute([$userId]);
    $reg = $st->fetch() ?: [];
    $adresse = trim(preg_replace('/\s*\R\s*/u', ', ', (string)($reg['adresse_cabinet'] ?? '')));
    return mb_substr($adresse !== '' ? trim(($reg['nom_cabinet'] ?? '') . ', ' . $adresse, ', ') : 'Au cabinet', 0, 255);
}

/** Rendez-vous confirmé : fiche client, puis e-mail de confirmation. Renvoie l'état de l'envoi. */
function resaConfirmer(PDO $db, array $rdv): string
{
    $uid = (int)$rdv['user_id'];
    $lieu = $rdv['resa_lieu'] === 'cabinet' ? resaAdresseCabinet($db, $uid) : (RESA_LIEUX[$rdv['resa_lieu']] ?? '');
    $db->beginTransaction();
    try {
        // Un seul passage, et jamais après une annulation arrivée entre-temps
        $st = $db->prepare("SELECT client_id, resa_email FROM rendez_vous WHERE id = ? AND statut IN ('planifie', 'confirme') AND resa_etat IN ('attente', 'confirmee') FOR UPDATE");
        $st->execute([(int)$rdv['id']]);
        $etat = $st->fetch(PDO::FETCH_ASSOC);
        if (!$etat || (string)$etat['resa_email'] === '') {
            $db->rollBack();
            return $etat ? 'Rendez-vous déjà confirmé.' : 'Ce rendez-vous vient d\'être annulé.';
        }
        $client = resaClient($db, ['client_id' => $etat['client_id']] + $rdv);
        $db->prepare("UPDATE rendez_vous SET client_id = ?, statut = 'confirme', resa_etat = 'confirmee', lieu = ?, resa_prenom = NULL, resa_nom = NULL, resa_email = NULL, resa_telephone = NULL WHERE id = ?")
            ->execute([$client, $lieu, (int)$rdv['id']]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
    return rdvEnvoyerConfirmation($db, (int)$rdv['id'], $uid, false);
}

/** Annule : le créneau redevient libre et l'autre partie est prévenue. $par : 'client' ou 'praticien'. */
function resaAnnuler(PDO $db, array $rdv, string $par): bool
{
    $attente = in_array($rdv['resa_etat'], ['nouvelle', 'attente'], true);
    $email = resaEmailClient($db, $rdv);
    $st = $db->prepare("UPDATE rendez_vous SET statut = 'annule', resa_etat = ? WHERE id = ? AND statut IN ('planifie', 'confirme')");
    $st->execute([$par === 'praticien' && $attente ? 'refusee' : 'annulee', (int)$rdv['id']]);
    if (!$st->rowCount()) {
        return false;
    }
    $regle = rdvFermerSuites($db, (int)$rdv['id'], (int)$rdv['user_id']);
    $texteRegle = $regle ? 'Vous aviez réglé ' . payEuros((int)$regle['montant_cents']) . ' : pour le remboursement ou un report, voyez avec ' . resaPraticienNom($rdv) . ' en répondant à ce message.' : '';
    $quand = resaQuand($rdv);
    if ($par === 'client') {
        resaEcrirePraticien($rdv, 'Rendez-vous annulé par le client', "Le rendez-vous du $quand (" . $rdv['prestation_nom'] . ') est annulé. Le créneau est de nouveau proposé en ligne.' . ($regle ? ' ' . rdvTexteRembourser($regle) : ''), 'agenda', ['date' => $rdv['date_rdv'], 'vue' => 'jour']);
        if ($email !== '') {
            resaEcrireClient($rdv, $email, 'Votre rendez-vous est annulé', ['Bonjour,', "Votre rendez-vous du $quand avec " . resaPraticienNom($rdv) . ' est annulé, comme demandé.', ...($texteRegle !== '' ? [$texteRegle] : [])]);
        }
    } elseif ($email !== '' && !resaPasse($rdv)) {
        resaEcrireClient($rdv, $email, $attente ? 'Votre demande de rendez-vous n\'a pas pu être acceptée' : 'Votre rendez-vous est annulé', ['Bonjour,',
            $attente ? resaPraticienNom($rdv) . " n'est pas disponible le $quand." : 'Votre rendez-vous du ' . $quand . ' avec ' . resaPraticienNom($rdv) . ' est annulé.',
            ...($texteRegle !== '' ? [$texteRegle] : []), 'Vous pouvez choisir un autre créneau, ou répondre à ce message.'],
            $rdv['slug'] && $rdv['publie'] ? ['texte' => 'Choisir un autre créneau', 'url' => resaUrlPage($rdv['slug'])] : null);
    }
    return true;
}

function resaUrlPage(string $slug): string
{
    require_once __DIR__ . '/site-public.php';
    return pagePubliqueUrl($slug) . '#reserver';
}

/** Règlement proposé à la réservation : lien « payer », ou null si le praticien ne le propose pas à ce moment. */
function resaLienReglement(PDO $db, array $rdv): ?array
{
    require_once __DIR__ . '/paiements.php';
    try {
        $uid = (int)$rdv['user_id'];
        $st = $db->prepare("SELECT * FROM paiements_seance WHERE rdv_id = ? AND user_id = ? AND statut <> 'annule' ORDER BY id DESC LIMIT 1");
        $st->execute([(int)$rdv['id'], $uid]);
        if ($pay = $st->fetch()) {
            return $pay;
        }
        if (!empty($rdv['consultation_id']) && ($pay = paySeanceConsultation($db, (int)$rdv['consultation_id']))) {
            return $pay; // déjà demandé dans la séance
        }
        $p = payPraticien($db, $uid);
        $cents = (int)round((float)$rdv['tarif'] * 100);
        if ($cents < 100 || $rdv['resa_etat'] !== 'confirmee' || resaPasse($rdv) || !in_array('reservation', $p['moments'], true) || !payPraticienActif($p)) {
            return null;
        }
        return paySeanceCreer($db, $uid, ['libelle' => $rdv['prestation_nom'] . ' du ' . date('d/m/Y', strtotime($rdv['date_rdv'])), 'montant_cents' => $cents, 'contexte' => 'reservation',
            'origine' => 'site', 'client_id' => $rdv['client_id'], 'consultation_id' => $rdv['consultation_id'] ?? null, 'rdv_id' => (int)$rdv['id'], 'email' => resaEmailClient($db, $rdv)]);
    } catch (PDOException | RuntimeException $e) {
        error_log('Règlement à la réservation : ' . $e->getMessage());
        return null;
    }
}

/** Réservations à confirmer par le praticien, les plus proches d'abord. */
function resaEnAttente(PDO $db, int $userId): array
{
    try {
        $st = $db->prepare("SELECT * FROM rendez_vous WHERE user_id = ? AND resa_etat IN ('nouvelle', 'attente') AND statut = 'planifie' AND date_rdv >= ? ORDER BY date_rdv, heure_debut");
        $st->execute([$userId, resaMaintenant()->format('Y-m-d')]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return []; // colonnes créées à la prochaine mise à niveau
    }
}

/** Appelé par les envois automatiques : réservations dont le visiteur a fermé la page trop tôt. */
function resaRattraper(PDO $db): void
{
    foreach ($db->query("SELECT resa_token FROM rendez_vous WHERE resa_etat = 'nouvelle' AND created_at < NOW() - INTERVAL 2 MINUTE LIMIT 50")->fetchAll(PDO::FETCH_COLUMN) as $jeton) {
        try {
            if ($rdv = resaParJeton($db, $jeton)) {
                resaFinaliser($db, $rdv);
            }
        } catch (Throwable $e) {
            error_log('Réservation à terminer : ' . $e->getMessage());
        }
    }
}
