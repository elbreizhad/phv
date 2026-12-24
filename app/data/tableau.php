<?php
/**
 * Tableau de bord : la journée (rendez-vous du jour), « À faire » (tâches traitables
 * sur place), recherche rapide et chiffres clés.
 * Les tâches écartées (« Marquer comme lu », « Plus tard ») sont notées dans tableau_vus.
 */

function tdbSchema(PDO $db): void
{
    $db->exec("CREATE TABLE IF NOT EXISTS tableau_vus (
        user_id INT NOT NULL,
        cle VARCHAR(60) NOT NULL,
        vu_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id, cle)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function tdbVus(PDO $db, int $uid): array
{
    try {
        $st = $db->prepare("SELECT cle FROM tableau_vus WHERE user_id = ?");
        $st->execute([$uid]);
        return array_fill_keys($st->fetchAll(PDO::FETCH_COLUMN), true);
    } catch (PDOException $e) {
        try {
            tdbSchema($db);
        } catch (PDOException $e2) {
        }
        return [];
    }
}

/** Requête tolérante : une table ou une colonne absente (pas encore déployée) donne une liste vide. */
function tdbLignes(PDO $db, string $sql, array $p): array
{
    try {
        $st = $db->prepare($sql);
        $st->execute($p);
        return $st->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

function tdbHeure(?string $t): string
{
    if (!$t) {
        return '';
    }
    [$h, $m] = array_map('intval', explode(':', $t));
    return $h . 'h' . str_pad((string)$m, 2, '0', STR_PAD_LEFT);
}

function tdbDateCourte(string $d): string
{
    $mois = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    $ts = strtotime($d);
    return (int)date('j', $ts) . ' ' . $mois[(int)date('n', $ts) - 1];
}

function tdbIlYa(string $d): string
{
    $j = (int)floor((strtotime(date('Y-m-d')) - strtotime(substr($d, 0, 10))) / 86400);
    if ($j <= 0) {
        return "aujourd'hui";
    }
    if ($j === 1) {
        return 'hier';
    }
    if ($j < 14) {
        return "il y a $j jours";
    }
    return 'il y a ' . (int)round($j / 7) . ' semaines';
}

function tdbMailto(string $email, string $sujet, string $corps): string
{
    return 'mailto:' . rawurlencode($email) . '?subject=' . rawurlencode($sujet) . '&body=' . rawurlencode($corps);
}

/** Rendez-vous des sept jours suivants (demain compris), les cinq premiers. */
function tdbProchains(PDO $db, int $uid): array
{
    require_once __DIR__ . '/reservation.php';
    $out = [];
    foreach (tdbLignes($db, "SELECT r.date_rdv, r.heure_debut, r.type_rdv, r.visio_enabled, r.titre, r.prestation_nom, r.statut, r.resa_etat, c.prenom, c.nom
            FROM rendez_vous r LEFT JOIN clients c ON c.id = r.client_id
            WHERE r.user_id = ? AND r.date_rdv > CURDATE() AND r.date_rdv <= CURDATE() + INTERVAL 7 DAY AND r.statut NOT IN ('annule', 'no_show')
            ORDER BY r.date_rdv, r.heure_debut LIMIT 5", [$uid]) as $r) {
        $out[] = ['date' => $r['date_rdv'],
            'quand' => ($r['date_rdv'] === date('Y-m-d', strtotime('tomorrow')) ? 'Demain' : ucfirst(resaDateFr($r['date_rdv'], false))) . ' à ' . tdbHeure($r['heure_debut']),
            'nom' => trim($r['prenom'] . ' ' . $r['nom']) ?: ($r['titre'] ?: 'Rendez-vous'),
            'quoi' => implode(' · ', array_filter([$r['prestation_nom'] ?: (RDV_TYPES[$r['type_rdv']]['label'] ?? ''), !empty($r['visio_enabled']) ? 'visio' : '',
                in_array($r['resa_etat'], ['nouvelle', 'attente'], true) ? 'à confirmer' : '']))];
    }
    return $out;
}

/** Rendez-vous du jour, avec ce qu'il faut savoir de la cliente et l'action utile. */
function tdbAujourdhui(PDO $db, int $uid, bool $visioOk): array
{
    $rdvs = tdbLignes($db, "SELECT r.id, r.client_id, r.titre, r.heure_debut, r.heure_fin, r.type_rdv, r.statut, r.lieu, r.consultation_id,
            r.visio_enabled, c.prenom, c.nom, c.date_naissance, c.profession, c.allergies, c.traitements_en_cours, c.grossesse, c.allaitement,
            co.statut AS consult_statut, co.motif
        FROM rendez_vous r
        LEFT JOIN clients c ON c.id = r.client_id AND c.user_id = r.user_id
        LEFT JOIN consultations co ON co.id = r.consultation_id AND co.user_id = r.user_id
        WHERE r.user_id = ? AND r.date_rdv = CURDATE() AND r.statut NOT IN ('annule', 'no_show')
        ORDER BY r.heure_debut", [$uid]);
    if (!$rdvs) {
        return [];
    }
    $clients = array_values(array_unique(array_filter(array_map(fn($r) => (int)$r['client_id'], $rdvs))));
    $histo = [];
    $quest = [];
    $phv = [];
    if ($clients) {
        $in = implode(',', array_fill(0, count($clients), '?'));
        foreach (tdbLignes($db, "SELECT client_id, COUNT(*) n, MAX(CASE WHEN date_consultation < CURDATE() THEN date_consultation END) derniere
                FROM consultations WHERE user_id = ? AND client_id IN ($in) GROUP BY client_id", array_merge([$uid], $clients)) as $h) {
            $histo[(int)$h['client_id']] = $h;
        }
        foreach (tdbLignes($db, "SELECT client_id, MAX(rempli_at) rempli, MAX(CASE WHEN rempli_at IS NULL AND expire_at > NOW() THEN id END) attente
                FROM questionnaires_cliente WHERE user_id = ? AND type = 'avant' AND client_id IN ($in) AND created_at > NOW() - INTERVAL 30 DAY
                GROUP BY client_id", array_merge([$uid], $clients)) as $q) {
            $quest[(int)$q['client_id']] = $q;
        }
    }
    $consults = array_values(array_filter(array_map(fn($r) => (int)$r['consultation_id'], $rdvs)));
    if ($consults) {
        $in = implode(',', array_fill(0, count($consults), '?'));
        foreach (tdbLignes($db, "SELECT consultation_id, partage_token FROM phv_beta WHERE user_id = ? AND consultation_id IN ($in)", array_merge([$uid], $consults)) as $p) {
            $phv[(int)$p['consultation_id']] = $p;
        }
    }
    $types = ['premiere_consultation' => 'Première séance', 'suivi' => 'Suivi', 'telephone' => 'Téléphone', 'visio' => 'Visio', 'autre' => 'Rendez-vous'];
    $out = [];
    foreach ($rdvs as $r) {
        $cid = (int)$r['client_id'];
        $consultId = (int)$r['consultation_id'];
        $visio = $r['type_rdv'] === 'visio' || !empty($r['visio_enabled']);
        $nom = $cid ? trim($r['prenom'] . ' ' . $r['nom']) : ($r['titre'] ?: 'Rendez-vous');
        $h = $histo[$cid] ?? null;
        $details = [$types[$r['type_rdv']] ?? 'Rendez-vous'];
        if (!in_array($r['type_rdv'], ['visio', 'telephone'], true)) {
            $details[] = $visio ? 'visio' : 'cabinet';
        }
        if (!empty($r['motif'])) {
            $details[] = mb_strtolower(mb_substr(trim($r['motif']), 0, 60));
        }
        // État et action
        $fini = $r['statut'] === 'termine' || ($r['consult_statut'] ?? '') === 'terminee';
        $etat = '';
        $action = null;
        if ($fini && $consultId) {
            $etat = 'Séance faite';
            $partage = !empty($phv[$consultId]['partage_token']);
            $action = ['libelle' => $partage ? 'Voir le PHV' : 'Rédiger le PHV', 'url' => url('phv-beta', ['id' => $consultId]), 'principal' => false];
        } elseif (!$cid) {
            $action = ['libelle' => "Voir dans l'agenda", 'url' => url('agenda', ['date' => date('Y-m-d')]), 'principal' => false];
        } elseif ($visio && $visioOk) {
            $action = ['libelle' => 'Lancer la visio', 'post' => ['action' => 'rdv-visio', 'rdv_id' => (int)$r['id'], 'quoi' => 'ouvrir'], 'principal' => false];
        } elseif ($consultId) {
            $action = ['libelle' => 'Reprendre la séance', 'url' => url('consultation-beta', ['id' => $consultId]), 'principal' => false];
        } else {
            $action = ['libelle' => 'Démarrer la séance', 'url' => url('consultation-new', ['client_id' => $cid, 'rdv_id' => (int)$r['id']]), 'principal' => false];
        }
        if (!$fini && $cid && isset($quest[$cid])) {
            $etat = $quest[$cid]['rempli'] ? 'Questionnaire reçu ✓' : ($quest[$cid]['attente'] ? 'Questionnaire non rempli' : '');
        }
        // Fiche au survol
        $age = $r['date_naissance'] ? (int)date_diff(date_create($r['date_naissance']), date_create('today'))->y : null;
        $alertes = [];
        foreach (['allergies' => 'Allergies', 'traitements_en_cours' => 'Traitement en cours'] as $col => $lib) {
            if (trim((string)$r[$col]) !== '') {
                $alertes[] = $lib . ' : ' . mb_substr(trim($r[$col]), 0, 120);
            }
        }
        if (!empty($r['grossesse'])) {
            $alertes[] = 'Grossesse';
        }
        if (!empty($r['allaitement'])) {
            $alertes[] = 'Allaitement';
        }
        $n = (int)($h['n'] ?? 0);
        $out[] = [
            'id' => (int)$r['id'], 'client_id' => $cid, 'nom' => $nom,
            'debut' => substr((string)$r['heure_debut'], 0, 5), 'fin' => substr((string)$r['heure_fin'], 0, 5),
            'heure' => tdbHeure($r['heure_debut']), 'details' => implode(' · ', $details), 'visio' => $visio,
            'fini' => $fini, 'etat' => $etat, 'action' => $action,
            'fiche' => $cid ? [
                'nom' => $nom,
                'infos' => implode(' · ', array_filter([$age ? $age . ' ans' : null, $r['profession'] ?: null])),
                'histo' => $n ? $n . ' séance' . ($n > 1 ? 's' : '') . ($h['derniere'] ? ' · dernière le ' . tdbDateCourte($h['derniere']) : '') : 'Première séance',
                'motif' => !empty($r['motif']) ? 'Motif : ' . mb_substr(trim($r['motif']), 0, 140) : '',
                'alertes' => $alertes,
                'url' => url('client-view', ['id' => $cid]),
            ] : null,
        ];
    }
    return $out;
}

/**
 * Tâches à traiter. Chaque tâche : cle, t (rdv|phv|fact|suivi), ic, titre, detail, actions[].
 * Action : libelle + (url | mailto | api {op, ...} avec annuler) ; principal = bouton plein.
 */
function tdbTaches(PDO $db, int $uid): array
{
    $vus = tdbVus($db, $uid);
    $t = [];
    require_once __DIR__ . '/formules.php';
    $pro = isAdmin() || formuleAuMoins($uid, 'pro'); // passé à Essentiel : la page des demandes ne s'ouvre plus
    // 0. Rendez-vous pris en ligne, à confirmer
    require_once __DIR__ . '/reservation.php';
    foreach (tdbLignes($db, "SELECT id, resa_prenom, resa_nom, date_rdv, heure_debut, prestation_nom, resa_lieu FROM rendez_vous
            WHERE user_id = ? AND resa_etat IN ('nouvelle', 'attente') AND statut = 'planifie' AND date_rdv >= CURDATE() ORDER BY date_rdv, heure_debut LIMIT 10", [$uid]) as $r) {
        $t[] = ['cle' => 'resa-' . $r['id'], 't' => 'rdv', 'ic' => '📅', 'titre' => 'Rendez-vous à confirmer · ' . trim($r['resa_prenom'] . ' ' . $r['resa_nom']),
            'detail' => resaDateFr($r['date_rdv'], false) . ' à ' . str_replace(':', 'h', substr($r['heure_debut'], 0, 5)) . ' · ' . $r['prestation_nom'] . ' · ' . mb_strtolower(RESA_LIEUX[$r['resa_lieu']] ?? ''),
            'actions' => [...($pro ? [['libelle' => 'Accepter ou refuser', 'principal' => true, 'url' => url('demandes')]] : []), ['libelle' => 'Voir la journée', 'url' => url('agenda', ['date' => $r['date_rdv'], 'vue' => 'jour'])]]];
    }
    // 1. Demandes de rendez-vous venues de la page publique
    foreach (!$pro ? [] : (tdbLignes($db, "SELECT id, prenom, nom, email, type_seance, disponibilites, message, created_at, offre, lieu
            FROM demandes_rdv WHERE user_id = ? AND statut = 'nouvelle' ORDER BY created_at DESC LIMIT 10", [$uid]) ?: tdbLignes($db,
            "SELECT id, prenom, nom, email, type_seance, disponibilites, message, created_at FROM demandes_rdv WHERE user_id = ? AND statut = 'nouvelle' ORDER BY created_at DESC LIMIT 10", [$uid])) as $d) {
        $nom = trim($d['prenom'] . ' ' . $d['nom']);
        $type = ($d['offre'] ?? '') ?: ($d['type_seance'] === 'suivi' ? 'suivi' : 'première séance');
        $t[] = ['cle' => 'dem-' . $d['id'], 't' => 'rdv', 'ic' => '📩', 'titre' => 'Demande de rendez-vous · ' . $nom,
            'detail' => implode(' · ', array_filter([$type, ($d['lieu'] ?? '') === 'cabinet' ? 'au cabinet' : (($d['lieu'] ?? '') === 'visio' ? 'en visio' : null),
                'disponibilités : ' . mb_substr($d['disponibilites'], 0, 90), tdbIlYa($d['created_at'])])),
            'actions' => [
                ['libelle' => 'Fixer le rendez-vous', 'principal' => true, 'url' => url('demandes') . '#dem-' . (int)$d['id']],
                ['libelle' => 'Répondre', 'mailto' => tdbMailto($d['email'], 'Votre demande de rendez-vous',
                    'Bonjour ' . $d['prenom'] . ",\n\nMerci pour votre demande. Je vous propose le créneau suivant : \n\nBien à vous,\n" . currentUserName())],
                ['libelle' => 'Marquer traitée', 'api' => ['op' => 'demande', 'id' => (int)$d['id'], 'statut' => 'traitee'],
                    'annuler' => ['op' => 'demande', 'id' => (int)$d['id'], 'statut' => 'nouvelle'], 'fait' => "Demande de $nom marquée comme traitée."],
            ]];
    }
    // 2. PHV pas encore envoyés (séances des 30 derniers jours)
    foreach (tdbLignes($db, "SELECT p.consultation_id, p.contenu, p.updated_at, c.prenom, c.nom
            FROM phv_beta p JOIN consultations co ON co.id = p.consultation_id AND co.user_id = p.user_id JOIN clients c ON c.id = co.client_id
            WHERE p.user_id = ? AND p.partage_token IS NULL AND co.date_consultation >= CURDATE() - INTERVAL 30 DAY
            ORDER BY p.updated_at DESC LIMIT 10", [$uid]) as $p) {
        $cle = 'phv-' . $p['consultation_id'] . '-' . substr(md5((string)$p['updated_at']), 0, 6);
        if (isset($vus[$cle])) {
            continue;
        }
        $ia = !empty((json_decode((string)$p['contenu'], true) ?: [])['ia']['a_verifier']);
        $t[] = ['cle' => $cle, 't' => 'phv', 'ic' => '🌿', 'titre' => ($ia ? 'Brouillon IA à relire · ' : 'PHV à valider · ') . trim($p['prenom'] . ' ' . $p['nom']),
            'detail' => 'Modifié ' . tdbIlYa($p['updated_at']) . ' · pas encore envoyé',
            'actions' => [
                ['libelle' => 'Relire et partager', 'principal' => true, 'url' => url('phv-beta', ['id' => (int)$p['consultation_id']])],
                ['libelle' => 'Plus tard', 'api' => ['op' => 'vu', 'cle' => $cle], 'annuler' => ['op' => 'pasvu', 'cle' => $cle], 'fait' => 'Retiré de la liste.'],
            ]];
    }
    // 3. Questionnaires reçus (avant séance, et suivis J+7 / J+21)
    require_once __DIR__ . '/questionnaires.php';
    require_once __DIR__ . '/consultation-beta.php';
    foreach (tdbLignes($db, "SELECT q.id, q.type, q.jour, q.rempli_at, q.reponses, q.client_id, c.prenom, c.nom, c.email,
                (SELECT MIN(r.date_rdv) FROM rendez_vous r WHERE r.user_id = q.user_id AND r.client_id = q.client_id AND r.date_rdv >= CURDATE() AND r.statut NOT IN ('annule','no_show')) AS prochain
            FROM questionnaires_cliente q JOIN clients c ON c.id = q.client_id
            WHERE q.user_id = ? AND q.rempli_at IS NOT NULL AND q.rempli_at > NOW() - INTERVAL 21 DAY
            ORDER BY q.rempli_at DESC LIMIT 15", [$uid]) as $q) {
        $cle = 'q-' . $q['id'];
        if (isset($vus[$cle])) {
            continue;
        }
        $nom = trim($q['prenom'] . ' ' . $q['nom']);
        $rep = json_decode((string)$q['reponses'], true) ?: [];
        $fait = ['op' => 'vu', 'cle' => $cle];
        $actions = [['libelle' => 'Lire', 'principal' => true, 'url' => url('client-view', ['id' => (int)$q['client_id']])],
            ['libelle' => 'Marquer comme lu', 'api' => $fait, 'annuler' => ['op' => 'pasvu', 'cle' => $cle], 'fait' => 'Marqué comme lu.']];
        // Signe d'alerte écrit par le client : mêmes règles fixes qu'en séance, tâche en tête de liste
        $alerte = current(array_filter(consultBetaAlertesTexte(questTexteLibre($q['type'], $rep)), fn($a) => $a[0] === 'medecin')) ?: null;
        if ($alerte) {
            $t[] = ['cle' => $cle, 't' => 'suivi', 'ic' => '⚠️', 'urgent' => true, 'titre' => 'À lire en priorité · ' . $nom,
                'detail' => $alerte[1] . ' : ' . lcfirst($alerte[2]) . ' « ' . mb_strimwidth(questTexteLibre($q['type'], $rep), 0, 140, '…') . ' »', 'actions' => array_merge($actions,
                    $q['email'] ? [['libelle' => 'Écrire', 'mailto' => tdbMailto($q['email'], 'Votre questionnaire', 'Bonjour ' . $q['prenom'] . ",\n\nJ'ai bien lu vos réponses. \n\nBien à vous,\n" . currentUserName())]] : [])];
            continue;
        }
        if ($q['type'] === 'suivi') {
            $mot = trim((string)($rep['textes']['commentaire'] ?? $rep['commentaire'] ?? ''));
            if ($q['email']) {
                $actions[] = ['libelle' => 'Répondre', 'mailto' => tdbMailto($q['email'], 'Votre suivi', 'Bonjour ' . $q['prenom'] . ",\n\nMerci pour votre retour.\n\nBien à vous,\n" . currentUserName())];
            }
            $t[] = ['cle' => $cle, 't' => 'suivi', 'ic' => '💬', 'titre' => 'Réponse au suivi' . ($q['jour'] ? ' J+' . (int)$q['jour'] : '') . ' · ' . $nom,
                'detail' => $mot !== '' ? '« ' . mb_substr($mot, 0, 140) . (mb_strlen($mot) > 140 ? '…' : '') . ' »' : 'Reçue ' . tdbIlYa($q['rempli_at']), 'actions' => $actions];
        } else {
            $t[] = ['cle' => $cle, 't' => 'suivi', 'ic' => '📝', 'titre' => 'Questionnaire reçu · ' . $nom,
                'detail' => 'Reçu ' . tdbIlYa($q['rempli_at']) . ($q['prochain'] ? ' · avant sa séance ' . ($q['prochain'] === date('Y-m-d') ? "d'aujourd'hui" : 'du ' . tdbDateCourte($q['prochain'])) : ''), 'actions' => $actions];
        }
    }
    // 4. Factures envoyées non payées depuis plus de 15 jours
    foreach (tdbLignes($db, "SELECT f.id, f.numero_facture, f.date_facture, f.statut, c.prenom, c.nom, c.email
            FROM factures f JOIN clients c ON c.id = f.client_id
            WHERE f.user_id = ? AND f.statut IN ('envoyee','en_retard') AND f.date_facture <= CURDATE() - INTERVAL 15 DAY
            ORDER BY f.date_facture LIMIT 10", [$uid]) as $f) {
        $nom = trim($f['prenom'] . ' ' . $f['nom']);
        $actions = [];
        if ($f['email']) {
            $actions[] = ['libelle' => 'Relancer', 'mailto' => tdbMailto($f['email'], 'Facture ' . $f['numero_facture'],
                'Bonjour ' . $f['prenom'] . ",\n\nSauf erreur de ma part, la facture " . $f['numero_facture'] . ' du ' . date('d/m/Y', strtotime($f['date_facture']))
                . " n'est pas encore réglée. Pourriez-vous y jeter un œil ?\n\nBien à vous,\n" . currentUserName())];
        }
        // page de la facture : moyen de paiement à choisir, lien envoyé au client fermé
        $actions[] = ['libelle' => 'Encaisser', 'url' => url('facture-view', ['id' => (int)$f['id']])];
        $t[] = ['cle' => 'fac-' . $f['id'], 't' => 'fact', 'ic' => '🧾', 'titre' => 'Facture impayée · ' . $nom,
            'detail' => 'N° ' . $f['numero_facture'] . ' du ' . tdbDateCourte($f['date_facture']) . ' · émise ' . tdbIlYa($f['date_facture']), 'actions' => $actions];
    }
    // 4 bis. Rendez-vous annulés déjà réglés : à rembourser (ou à reporter)
    foreach (tdbLignes($db, "SELECT p.id, p.facture_id, p.moyen, p.montant_cents, p.rembourse_cents, r.date_rdv, c.prenom, c.nom
            FROM paiements_seance p JOIN rendez_vous r ON r.user_id = p.user_id AND (r.id = p.rdv_id OR (p.rdv_id IS NULL AND r.consultation_id = p.consultation_id)) JOIN clients c ON c.id = p.client_id
            WHERE p.user_id = ? AND p.statut = 'paye' AND r.statut = 'annule' AND p.rembourse_cents < p.montant_cents AND p.payee_at > NOW() - INTERVAL 180 DAY
              AND NOT EXISTS (SELECT 1 FROM factures a WHERE a.avoir_de = p.facture_id)
            GROUP BY p.id ORDER BY p.id DESC LIMIT 10", [$uid]) as $p) {
        $cle = 'rmb-' . $p['id'];
        if (isset($vus[$cle])) {
            continue;
        }
        $t[] = ['cle' => $cle, 't' => 'fact', 'ic' => '💶', 'titre' => 'Rendez-vous annulé, déjà réglé · ' . trim($p['prenom'] . ' ' . $p['nom']),
            'detail' => number_format(((int)$p['montant_cents'] - (int)$p['rembourse_cents']) / 100, 2, ',', ' ') . ' € à rembourser ou à reporter · rendez-vous du ' . tdbDateCourte($p['date_rdv']) . ($p['moyen'] === 'stripe' ? ' · payé par carte : remboursez depuis Stripe' : ''),
            'actions' => array_merge($p['facture_id'] ? [['libelle' => 'Voir la facture', 'principal' => true, 'url' => url('facture-view', ['id' => (int)$p['facture_id']])]] : [],
                [['libelle' => 'C\'est réglé', 'api' => ['op' => 'vu', 'cle' => $cle], 'annuler' => ['op' => 'pasvu', 'cle' => $cle], 'fait' => 'Retiré de la liste.']])];
    }
    // Payé en ligne alors que la facture était déjà encaissée autrement
    foreach (tdbLignes($db, "SELECT p.id, p.facture_id, p.montant_cents, f.numero_facture, c.prenom, c.nom FROM paiements_seance p JOIN factures f ON f.id = p.facture_id JOIN clients c ON c.id = f.client_id
            WHERE p.user_id = ? AND p.statut = 'paye' AND p.moyen = 'stripe' AND p.stripe_paiement IS NOT NULL AND f.statut = 'payee' AND NOT (f.reference_paiement <=> LEFT(p.stripe_paiement, 100))
              AND p.payee_at > NOW() - INTERVAL 180 DAY LIMIT 10", [$uid]) as $p) {
        $cle = 'dbl-' . $p['id'];
        if (isset($vus[$cle])) {
            continue;
        }
        $t[] = ['cle' => $cle, 't' => 'fact', 'ic' => '💶', 'urgent' => true, 'titre' => 'Payé deux fois ? · ' . trim($p['prenom'] . ' ' . $p['nom']),
            'detail' => 'Facture ' . $p['numero_facture'] . ' déjà encaissée, et ' . number_format((int)$p['montant_cents'] / 100, 2, ',', ' ') . ' € payés par carte : vérifiez, puis remboursez la carte depuis Stripe si besoin.',
            'actions' => [['libelle' => 'Voir la facture', 'principal' => true, 'url' => url('facture-view', ['id' => (int)$p['facture_id']])],
                ['libelle' => 'C\'est réglé', 'api' => ['op' => 'vu', 'cle' => $cle], 'annuler' => ['op' => 'pasvu', 'cle' => $cle], 'fait' => 'Retiré de la liste.']]];
    }
    // 4 ter. E-mails automatiques qui n'ont pas pu partir après trois essais
    foreach (tdbLignes($db, "SELECT CONCAT('mail-', r.id, '-', DATE_FORMAT(r.date_rdv, '%y%m%d')) AS cle, 'Rappel non envoyé' AS quoi, r.date_rdv AS d, r.client_id, c.prenom, c.nom, c.email FROM rendez_vous r JOIN clients c ON c.id = r.client_id
            WHERE r.user_id = ? AND r.rappel_envoye = 2 AND r.statut IN ('planifie', 'confirme') AND r.date_rdv >= CURDATE()
            UNION ALL SELECT CONCAT('mail-', q.id, '-0'), IF(q.type = 'suivi', CONCAT('Questionnaire J+', q.jour, ' non envoyé'), 'Questionnaire avant séance non envoyé'), q.echeance, q.client_id, c.prenom, c.nom, c.email FROM questionnaires_cliente q JOIN clients c ON c.id = q.client_id
            WHERE q.user_id = ? AND q.essais >= 3 AND q.envoye_at IS NULL AND q.rempli_at IS NULL AND q.echeance >= CURDATE() - INTERVAL 10 DAY LIMIT 10", [$uid, $uid]) as $m) {
        if (isset($vus[$m['cle']])) {
            continue;
        }
        $t[] = ['cle' => $m['cle'], 't' => 'suivi', 'ic' => '✉️', 'titre' => $m['quoi'] . ' · ' . trim($m['prenom'] . ' ' . $m['nom']),
            'detail' => 'L\'e-mail n\'a pas pu partir (' . tdbDateCourte($m['d']) . ') : vérifiez l\'adresse ' . $m['email'] . ', ou prévenez le client autrement.',
            'actions' => [['libelle' => 'Fiche du client', 'principal' => true, 'url' => url('client-view', ['id' => (int)$m['client_id']])],
                ['libelle' => 'C\'est fait', 'api' => ['op' => 'vu', 'cle' => $m['cle']], 'annuler' => ['op' => 'pasvu', 'cle' => $m['cle']], 'fait' => 'Retiré de la liste.']]];
    }
    // 5. Clients à revoir : dernière séance il y a 6 à 16 semaines, rien de prévu
    foreach (tdbLignes($db, "SELECT c.id, c.prenom, c.nom, c.email, MAX(co.date_consultation) derniere
            FROM clients c JOIN consultations co ON co.client_id = c.id AND co.user_id = c.user_id
            WHERE c.user_id = ? AND c.archive_at IS NULL
            GROUP BY c.id, c.prenom, c.nom, c.email
            HAVING derniere BETWEEN CURDATE() - INTERVAL 16 WEEK AND CURDATE() - INTERVAL 6 WEEK
               AND NOT EXISTS (SELECT 1 FROM rendez_vous r WHERE r.user_id = ? AND r.client_id = c.id AND r.date_rdv >= CURDATE() AND r.statut NOT IN ('annule','no_show'))
            ORDER BY derniere LIMIT 6", [$uid, $uid]) as $c) {
        $cle = 'rev-' . $c['id'] . '-' . $c['derniere'];
        if (isset($vus[$cle])) {
            continue;
        }
        $actions = [];
        if ($c['email']) {
            $actions[] = ['libelle' => 'Proposer un suivi', 'mailto' => tdbMailto($c['email'], 'Où en êtes-vous ?',
                'Bonjour ' . $c['prenom'] . ",\n\nCela fait quelques semaines depuis notre dernière séance : comment allez-vous ? Si vous le souhaitez, nous pouvons faire le point lors d'une séance de suivi.\n\nBien à vous,\n" . currentUserName())];
        }
        $actions[] = ['libelle' => 'Fiche', 'url' => url('client-view', ['id' => (int)$c['id']])];
        $actions[] = ['libelle' => 'Plus tard', 'api' => ['op' => 'vu', 'cle' => $cle], 'annuler' => ['op' => 'pasvu', 'cle' => $cle], 'fait' => 'Retiré de la liste.'];
        $t[] = ['cle' => $cle, 't' => 'suivi', 'ic' => '⏳', 'titre' => 'À revoir · ' . trim($c['prenom'] . ' ' . $c['nom']),
            'detail' => 'Dernière séance ' . tdbIlYa($c['derniere']) . ' · pas de rendez-vous prévu', 'actions' => $actions];
    }
    usort($t, fn($a, $b) => !empty($b['urgent']) <=> !empty($a['urgent'])); // tri stable : le reste garde son ordre
    return $t;
}

/** Chiffres clés : clients, séances de la semaine, PHV en attente, PHV envoyés. */
function tdbChiffres(PDO $db, int $uid, int $phvAttente): array
{
    $n = function (string $sql) use ($db, $uid) {
        try {
            $st = $db->prepare($sql);
            $st->execute([$uid]);
            return (int)$st->fetchColumn();
        } catch (PDOException $e) {
            return 0;
        }
    };
    return [
        'clients' => $n("SELECT COUNT(*) FROM clients WHERE user_id = ? AND archive_at IS NULL"),
        'semaine' => $n("SELECT COUNT(*) FROM consultations WHERE user_id = ? AND YEARWEEK(date_consultation, 1) = YEARWEEK(CURDATE(), 1)")
            + $n("SELECT COUNT(*) FROM rendez_vous WHERE user_id = ? AND consultation_id IS NULL AND type_rdv <> 'autre' AND statut NOT IN ('annule', 'no_show') AND YEARWEEK(date_rdv, 1) = YEARWEEK(CURDATE(), 1)"),
        'attente' => $phvAttente,
        'envoyes' => $n("SELECT COUNT(*) FROM phv_beta WHERE user_id = ? AND partage_token IS NOT NULL"),
    ];
}

/** Recherche rapide : clients, bibliothèque (fiches, matière médicale, produits) et modèles de PHV. */
function tdbChercher(PDO $db, int $uid, string $q): array
{
    $norm = fn(string $s) => strtolower(trim(preg_replace('/[^a-z0-9 ]+/', ' ', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s))));
    $v = $norm($q);
    if (mb_strlen($v) < 2) {
        return [];
    }
    $out = [];
    $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], trim($q)) . '%';
    foreach (tdbLignes($db, "SELECT id, prenom, nom, profession FROM clients WHERE user_id = ? AND archive_at IS NULL
            AND (CONCAT(prenom, ' ', nom) LIKE ? OR CONCAT(nom, ' ', prenom) LIKE ? OR email LIKE ?) ORDER BY nom, prenom LIMIT 6", [$uid, $like, $like, $like]) as $c) {
        $out[] = ['g' => 'Clients', 'ic' => '👤', 'nom' => trim($c['prenom'] . ' ' . $c['nom']), 'info' => (string)$c['profession'], 'url' => url('client-view', ['id' => (int)$c['id']])];
    }
    $biblio = [];
    try {
        require_once __DIR__ . '/fiches-biblio.php';
        require_once __DIR__ . '/matiere-medicale.php';
        foreach (fbListe('pathologie', $uid) as $cle => $f) {
            if (str_contains($norm((string)$f['nom']), $v)) {
                $biblio[] = ['g' => 'Bibliothèque', 'ic' => '📚', 'nom' => $f['nom'], 'info' => 'fiche pathologie', 'url' => url('fiche-view', ['cle' => $cle])];
            }
        }
        foreach (fbListe('matiere', $uid) as $cle => $f) {
            if (str_contains($norm((string)$f['nom']), $v)) {
                $biblio[] = ['g' => 'Bibliothèque', 'ic' => '🌱', 'nom' => $f['nom'], 'info' => 'matière médicale', 'url' => url('ressource-view', ['cle' => $cle])];
            }
        }
    } catch (Throwable $e) {
    }
    foreach (tdbLignes($db, "SELECT id, nom, laboratoire FROM produits WHERE user_id = ? AND actif = 1 AND nom LIKE ? ORDER BY nom LIMIT 4", [$uid, $like]) as $p) {
        $biblio[] = ['g' => 'Bibliothèque', 'ic' => '💊', 'nom' => $p['nom'], 'info' => 'produit' . ($p['laboratoire'] ? ' · ' . $p['laboratoire'] : ''), 'url' => url('produit-edit', ['id' => (int)$p['id']])];
    }
    usort($biblio, fn($a, $b) => (int)!str_starts_with($norm($a['nom']), $v) <=> (int)!str_starts_with($norm($b['nom']), $v));
    $out = array_merge($out, array_slice($biblio, 0, 7));
    foreach (tdbLignes($db, "SELECT id, nom FROM phv_modeles WHERE user_id = ? AND nom LIKE ? ORDER BY nom LIMIT 4", [$uid, $like]) as $m) {
        $out[] = ['g' => 'Modèles de PHV', 'ic' => '🌿', 'nom' => $m['nom'], 'info' => 'modèle', 'url' => url('phv-beta', ['modele' => (int)$m['id']])];
    }
    return $out;
}
