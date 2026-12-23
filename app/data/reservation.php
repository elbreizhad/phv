<?php
/**
 * Réservation en ligne : prestations, disponibilités, créneaux libres et prise
 * de rendez-vous.
 *
 * Partagé avec le site public (naturovisio.fr), qui n'a ni la session ni les
 * réglages de l'appli : ce fichier ne dépend que de PDO. Tout ce qui suit la
 * réservation (fiche client, e-mails, visio) est dans reservation-suite.php.
 *
 * Un créneau est libre s'il tient dans une plage d'ouverture, hors congés et
 * jours fériés, sans toucher un rendez-vous de l'agenda ni le temps réservé
 * après chaque séance (notes, pause).
 */

const RESA_FUSEAU = 'Europe/Paris';
const RESA_JOURS = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche'];
const RESA_LIEUX = ['visio' => 'En visio', 'cabinet' => 'Au cabinet', 'telephone' => 'Par téléphone'];
const RESA_PUBLICS = ['tous' => 'Tout le monde', 'nouveau' => 'Première venue', 'suivi' => 'Déjà venus'];
const RESA_PLAGES_LIEU = ['tous' => 'Partout', 'cabinet' => 'Au cabinet', 'distance' => 'À distance'];

function syncReservationSchema(PDO $db): array
{
    $ajouter = static function (string $table, array $colonnes) use ($db): array {
        $la = $db->query("SHOW COLUMNS FROM $table")->fetchAll(PDO::FETCH_COLUMN);
        $neuves = [];
        foreach ($colonnes as $c => $def) {
            if (!in_array($c, $la, true)) {
                $db->exec("ALTER TABLE $table ADD COLUMN $c $def");
                $neuves[] = $c;
            }
        }
        return $neuves;
    };
    // lieux vide : ceux de la page publique (visio, cabinet ou les deux)
    $ajouter('prestations', ['reservable' => 'TINYINT(1) NOT NULL DEFAULT 1', 'lieux' => 'VARCHAR(40) NULL',
        'public_vise' => "VARCHAR(10) NOT NULL DEFAULT 'tous'", 'pause_minutes' => 'INT NOT NULL DEFAULT 0']);
    // Les coordonnées (resa_*) ne servent que jusqu'à la confirmation : elles passent alors dans la fiche client.
    $neuves = $ajouter('rendez_vous', ['prestation_id' => 'INT NULL', 'prestation_nom' => 'VARCHAR(255) NULL', 'resa_token' => 'CHAR(32) NULL',
        'resa_etat' => 'VARCHAR(12) NULL', 'resa_lieu' => 'VARCHAR(10) NULL', 'resa_prenom' => 'VARCHAR(100) NULL', 'resa_nom' => 'VARCHAR(100) NULL',
        'resa_email' => 'VARCHAR(255) NULL', 'resa_telephone' => 'VARCHAR(20) NULL', 'resa_ip_hash' => 'CHAR(64) NULL']);
    if (in_array('resa_token', $neuves, true)) {
        $db->exec('ALTER TABLE rendez_vous ADD UNIQUE KEY uniq_resa_token (resa_token), ADD KEY idx_resa_etat (resa_etat), ADD KEY idx_resa_ip (resa_ip_hash, created_at)');
    }
    try {
        $ajouter('paiements_seance', ['rdv_id' => 'INT NULL']);
    } catch (PDOException $e) {
        // table des paiements pas encore créée : le prochain déploiement s'en charge
    }
    $db->exec("CREATE TABLE IF NOT EXISTS resa_reglages (
        user_id INT PRIMARY KEY,
        actif TINYINT(1) NOT NULL DEFAULT 0,
        validation TINYINT(1) NOT NULL DEFAULT 0,
        delai_heures INT NOT NULL DEFAULT 24,
        horizon_jours INT NOT NULL DEFAULT 60,
        pas_minutes INT NOT NULL DEFAULT 0,
        max_jour INT NOT NULL DEFAULT 0,
        annulation_heures INT NOT NULL DEFAULT 24,
        feries TINYINT(1) NOT NULL DEFAULT 0,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS resa_horaires (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        jour TINYINT NOT NULL,
        debut TIME NOT NULL,
        fin TIME NOT NULL,
        lieu VARCHAR(10) NOT NULL DEFAULT 'tous',
        INDEX idx_user (user_id, jour),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS resa_conges (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        debut DATE NOT NULL,
        fin DATE NOT NULL,
        INDEX idx_user (user_id, fin),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    return ['Réservation en ligne vérifiée (prestations, horaires, congés, règles).'];
}

function resaMaintenant(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone(RESA_FUSEAU));
}

function resaReglages(PDO $db, int $userId): array
{
    $st = $db->prepare('SELECT * FROM resa_reglages WHERE user_id = ?');
    $st->execute([$userId]);
    $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
    $defaut = ['actif' => 0, 'validation' => 0, 'delai_heures' => 24, 'horizon_jours' => 60, 'pas_minutes' => 0, 'max_jour' => 0, 'annulation_heures' => 24, 'feries' => 0];
    return array_map('intval', array_intersect_key($r, $defaut)) + $defaut;
}

/** Lieux d'une prestation : les siens, sinon ceux de la page publique. */
function resaLieuxDefaut(PDO $db, int $userId): array
{
    $st = $db->prepare('SELECT modalites FROM praticien_pages WHERE user_id = ?');
    $st->execute([$userId]);
    return ['cabinet' => ['cabinet'], 'mixte' => ['visio', 'cabinet']][(string)$st->fetchColumn()] ?? ['visio'];
}

/** Prestations actives ; $enLigne : seulement celles que les clients peuvent réserver. */
function resaPrestations(PDO $db, int $userId, bool $enLigne = true): array
{
    $st = $db->prepare('SELECT * FROM prestations WHERE user_id = ? AND actif = 1' . ($enLigne ? ' AND reservable = 1 AND duree_minutes >= 5' : '') . ' ORDER BY id');
    $st->execute([$userId]);
    $defaut = null;
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $lieux = array_values(array_intersect(array_keys(RESA_LIEUX), explode(',', (string)$p['lieux'])));
        $p['lieux'] = $lieux ?: ($defaut ??= resaLieuxDefaut($db, $userId));
        $out[] = $p;
    }
    return $out;
}

/** Plages d'ouverture : [jour => [['debut' => 'HH:MM', 'fin' => …, 'lieu' => …], …]]. */
function resaHoraires(PDO $db, int $userId): array
{
    $st = $db->prepare('SELECT jour, debut, fin, lieu FROM resa_horaires WHERE user_id = ? ORDER BY jour, debut');
    $st->execute([$userId]);
    $h = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $h[(int)$p['jour']][] = ['debut' => substr($p['debut'], 0, 5), 'fin' => substr($p['fin'], 0, 5), 'lieu' => $p['lieu']];
    }
    return $h;
}

/** La réservation en ligne est-elle allumée et utilisable (prestations et horaires remplis) ? */
function resaOuverte(PDO $db, int $userId): bool
{
    return resaReglages($db, $userId)['actif'] === 1 && resaHoraires($db, $userId) && resaPrestations($db, $userId);
}

function resaMinutes(string $heure): int
{
    return (int)substr($heure, 0, 2) * 60 + (int)substr($heure, 3, 2);
}

function resaHeure(int $minutes): string
{
    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
}

/** Jours fériés de métropole pour une année : ['AAAA-MM-JJ' => nom]. */
function resaFeries(int $annee): array
{
    static $cache = [];
    if (isset($cache[$annee])) {
        return $cache[$annee];
    }
    // Dimanche de Pâques (calcul grégorien de Meeus)
    $a = $annee % 19;
    $b = intdiv($annee, 100);
    $c = $annee % 100;
    $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
    $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
    $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $n = $h + $l - 7 * $m + 114;
    $paques = new DateTimeImmutable(sprintf('%d-%02d-%02d', $annee, intdiv($n, 31), $n % 31 + 1));
    $j = static fn(int $plus): string => $paques->modify("+$plus days")->format('Y-m-d');
    return $cache[$annee] = ["$annee-01-01" => 'Jour de l\'an', $j(1) => 'Lundi de Pâques', "$annee-05-01" => 'Fête du Travail', "$annee-05-08" => 'Victoire 1945',
        $j(39) => 'Ascension', $j(50) => 'Lundi de Pentecôte', "$annee-07-14" => 'Fête nationale', "$annee-08-15" => 'Assomption',
        "$annee-11-01" => 'Toussaint', "$annee-11-11" => 'Armistice 1918', "$annee-12-25" => 'Noël'];
}

/**
 * Heures de début possibles dans une journée, en minutes depuis minuit.
 * $pas = 0 : les séances s'enchaînent (durée + temps après la séance), et
 * reprennent juste après chaque rendez-vous ; sinon une heure de début toutes
 * les $pas minutes. Rien avant $min (délai de prévenance).
 * @param array $plages  [[début, fin], …]
 * @param array $occupes [[début, fin, temps après compris], …]
 */
function resaCreneauxJour(array $plages, array $occupes, int $duree, int $pause = 0, int $pas = 0, int $min = 0): array
{
    $out = [];
    foreach ($plages as [$debut, $fin]) {
        for ($t = $debut; $t + $duree <= $fin;) {
            $bloque = null;
            foreach ($occupes as [$od, $of]) {
                if ($t < $of && $t + $duree + $pause > $od) {
                    $bloque = max($bloque ?? 0, $of);
                }
            }
            if ($bloque === null) {
                if ($t >= $min) {
                    $out[$t] = $t;
                }
                $t += $pas ?: max(5, $duree + $pause);
            } elseif ($pas) {
                $t += $pas;
            } else {
                $t = max($t + 5, (int)(ceil($bloque / 5) * 5));
            }
        }
    }
    ksort($out);
    return array_values($out);
}

/**
 * Créneaux libres d'une prestation : ['AAAA-MM-JJ' => ['09:00', …]], jours vides omis.
 * Le délai de prévenance et l'horizon du praticien sont toujours respectés.
 */
function resaCreneaux(PDO $db, int $userId, array $prestation, string $lieu, string $du, int $jours, ?DateTimeImmutable $maintenant = null): array
{
    $r = resaReglages($db, $userId);
    $maintenant ??= resaMaintenant();
    $plusTot = $maintenant->modify('+' . $r['delai_heures'] . ' hours');
    $dernier = $maintenant->modify('+' . $r['horizon_jours'] . ' days')->format('Y-m-d');
    $debut = max($du, $plusTot->format('Y-m-d'));
    $fin = min((new DateTimeImmutable($du))->modify('+' . (max(1, $jours) - 1) . ' days')->format('Y-m-d'), $dernier);
    if ($debut > $fin || !in_array($lieu, $prestation['lieux'], true)) {
        return [];
    }
    $horaires = resaHoraires($db, $userId);

    $st = $db->prepare("SELECT r.date_rdv, r.heure_debut, r.heure_fin, COALESCE(p.pause_minutes, 0) AS pause
        FROM rendez_vous r LEFT JOIN prestations p ON p.id = r.prestation_id AND p.user_id = r.user_id
        WHERE r.user_id = ? AND r.statut <> 'annule' AND r.date_rdv BETWEEN ? AND ?");
    $st->execute([$userId, $debut, $fin]);
    $occupes = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $o) {
        $d = resaMinutes($o['heure_debut']);
        $occupes[$o['date_rdv']][] = [$d, max($d + 5, resaMinutes($o['heure_fin'])) + (int)$o['pause']];
    }
    $st = $db->prepare('SELECT debut, fin FROM resa_conges WHERE user_id = ? AND fin >= ? AND debut <= ?');
    $st->execute([$userId, $debut, $fin]);
    $conges = $st->fetchAll(PDO::FETCH_ASSOC);

    $out = [];
    for ($j = new DateTimeImmutable($debut); ($date = $j->format('Y-m-d')) <= $fin; $j = $j->modify('+1 day')) {
        if (!$r['feries'] && isset(resaFeries((int)$j->format('Y'))[$date])) {
            continue;
        }
        foreach ($conges as $c) {
            if ($date >= $c['debut'] && $date <= $c['fin']) {
                continue 2;
            }
        }
        if ($r['max_jour'] && count($occupes[$date] ?? []) >= $r['max_jour']) {
            continue;
        }
        $plages = [];
        foreach ($horaires[(int)$j->format('N')] ?? [] as $p) {
            if ($p['lieu'] === 'tous' || ($p['lieu'] === 'cabinet') === ($lieu === 'cabinet')) {
                $plages[] = [resaMinutes($p['debut']), resaMinutes($p['fin'])];
            }
        }
        $min = $date === $plusTot->format('Y-m-d') ? resaMinutes($plusTot->format('H:i')) : 0;
        $libres = resaCreneauxJour($plages, $occupes[$date] ?? [], (int)$prestation['duree_minutes'], (int)$prestation['pause_minutes'], $r['pas_minutes'], $min);
        if ($libres) {
            $out[$date] = array_map('resaHeure', $libres);
        }
    }
    return $out;
}

/** Une semaine de créneaux pour le site : ['du', 'au', 'jours' => […], 'prochain' => première date libre si la semaine est vide, 'dernier']. */
function resaSemaine(PDO $db, int $userId, array $prestation, string $lieu, string $du): array
{
    $auj = resaMaintenant();
    $horizon = resaReglages($db, $userId)['horizon_jours'];
    $dernier = $auj->modify("+$horizon days")->format('Y-m-d');
    $du = preg_match('/^\d{4}-\d{2}-\d{2}$/', $du) && $du >= $auj->format('Y-m-d') && $du <= $dernier && strtotime($du) ? $du : $auj->format('Y-m-d');
    $jours = resaCreneaux($db, $userId, $prestation, $lieu, $du, 7);
    $prochain = null;
    if (!$jours) {
        $prochain = array_key_first(resaCreneaux($db, $userId, $prestation, $lieu, $du, $horizon + 1));
    }
    return ['du' => $du, 'au' => (new DateTimeImmutable($du))->modify('+6 days')->format('Y-m-d'), 'jours' => (object)$jours, 'prochain' => $prochain, 'dernier' => $dernier];
}

/**
 * Prend un rendez-vous. Le créneau est revérifié sous verrou : deux personnes
 * ne peuvent pas obtenir le même. $qui : prenom, nom, email, telephone (déjà nettoyés).
 * @return string jeton du rendez-vous @throws RuntimeException message pour le visiteur
 */
function resaReserver(PDO $db, int $userId, int $prestationId, string $lieu, string $date, string $heure, array $qui, string $ipHash = ''): string
{
    if (!resaOuverte($db, $userId)) {
        throw new RuntimeException('La réservation en ligne est fermée pour le moment.');
    }
    $prestation = null;
    foreach (resaPrestations($db, $userId) as $p) {
        $prestation = (int)$p['id'] === $prestationId ? $p : $prestation;
    }
    if (!$prestation || !in_array($lieu, $prestation['lieux'], true)) {
        throw new RuntimeException('Cette séance n\'est plus proposée. Choisissez-en une autre.');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $heure)) {
        throw new RuntimeException('Choisissez un créneau.');
    }
    if ($lieu === 'telephone' && $qui['telephone'] === '') {
        throw new RuntimeException('Indiquez votre téléphone : la séance a lieu par téléphone.');
    }
    if ($ipHash !== '') {
        $st = $db->prepare('SELECT COUNT(*) FROM rendez_vous WHERE resa_ip_hash = ? AND created_at > NOW() - INTERVAL 1 HOUR');
        $st->execute([$ipHash]);
        if ((int)$st->fetchColumn() >= 5) {
            throw new RuntimeException('Trop de réservations depuis cette connexion. Réessayez dans une heure.');
        }
    }
    $st = $db->prepare("SELECT COUNT(*) FROM rendez_vous r LEFT JOIN clients c ON c.id = r.client_id
        WHERE r.user_id = ? AND r.resa_token IS NOT NULL AND r.statut IN ('planifie', 'confirme') AND r.date_rdv >= ? AND (r.resa_email = ? OR c.email = ?)");
    $st->execute([$userId, resaMaintenant()->format('Y-m-d'), $qui['email'], $qui['email']]);
    if ((int)$st->fetchColumn() >= 3) {
        throw new RuntimeException('Vous avez déjà trois rendez-vous à venir. Contactez directement votre naturopathe pour en ajouter.');
    }

    $verrou = 'nv_resa_' . $userId;
    $st = $db->prepare('SELECT GET_LOCK(?, 8)');
    $st->execute([$verrou]);
    if ((int)$st->fetchColumn() !== 1) {
        throw new RuntimeException('Réservation impossible à cet instant. Réessayez dans quelques secondes.');
    }
    try {
        if (!in_array($heure, resaCreneaux($db, $userId, $prestation, $lieu, $date, 1)[$date] ?? [], true)) {
            throw new RuntimeException('Ce créneau vient d\'être pris. Choisissez-en un autre.');
        }
        $jeton = bin2hex(random_bytes(16));
        $type = $lieu === 'telephone' ? 'telephone' : (resaPublic($prestation) === 'nouveau' || (resaPublic($prestation) === 'tous' && !resaConnu($db, $userId, $qui['email'])) ? 'premiere_consultation' : 'suivi');
        $db->prepare("INSERT INTO rendez_vous (user_id, titre, type_rdv, statut, date_rdv, heure_debut, heure_fin, duree_minutes, tarif, lieu, couleur, visio_enabled,
                prestation_id, prestation_nom, resa_token, resa_etat, resa_lieu, resa_prenom, resa_nom, resa_email, resa_telephone, resa_ip_hash)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'nouvelle', ?, ?, ?, ?, ?, ?)")
            ->execute([$userId, mb_substr($qui['prenom'] . ' ' . $qui['nom'], 0, 255), $type, resaReglages($db, $userId)['validation'] ? 'planifie' : 'confirme',
                $date, $heure, resaHeure(resaMinutes($heure) + (int)$prestation['duree_minutes']), (int)$prestation['duree_minutes'], $prestation['tarif'],
                RESA_LIEUX[$lieu], ['telephone' => '#4a7a9b', 'premiere_consultation' => '#4a6741', 'suivi' => '#5a7a4c'][$type], $lieu === 'visio' ? 1 : 0,
                $prestationId, $prestation['nom'], $jeton, $lieu, $qui['prenom'], $qui['nom'], $qui['email'], mb_substr($qui['telephone'], 0, 20) ?: null, $ipHash ?: null]);
        return $jeton;
    } finally {
        $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$verrou]);
    }
}

/** À qui s'adresse la séance : le réglage du praticien, sinon ce que dit son nom. 'nouveau' | 'suivi' | 'tous' */
function resaPublic(array $prestation): string
{
    if (($prestation['public_vise'] ?? 'tous') !== 'tous') {
        return $prestation['public_vise'];
    }
    $nom = mb_strtolower((string)$prestation['nom'], 'UTF-8');
    return preg_match('/premi[eè]r|1\s*[èe]re|découverte/u', $nom) ? 'nouveau' : (preg_match('/suivi/u', $nom) ? 'suivi' : 'tous');
}

/** Ce praticien a-t-il déjà vu quelqu'un avec cette adresse e-mail ? */
function resaConnu(PDO $db, int $userId, string $email): bool
{
    $st = $db->prepare('SELECT 1 FROM clients c JOIN consultations s ON s.client_id = c.id WHERE c.user_id = ? AND c.email = ? LIMIT 1');
    $st->execute([$userId, $email]);
    return (bool)$st->fetchColumn();
}

/** « 1 h 15 », « 45 min ». */
function resaDuree(int $min): string
{
    return $min < 60 ? $min . ' min' : intdiv($min, 60) . ' h' . ($min % 60 ? ' ' . str_pad((string)($min % 60), 2, '0', STR_PAD_LEFT) : '');
}

/** « 70 € », « 62,50 € », « Offert ». */
function resaPrix($tarif): string
{
    return (float)$tarif > 0 ? preg_replace('/,00$/', '', number_format((float)$tarif, 2, ',', ' ')) . ' €' : 'Offert';
}

/** « jeudi 7 janvier 2027 ». */
function resaDateFr(string $date, bool $annee = true): string
{
    $t = new DateTimeImmutable($date);
    $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $mois = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    return $jours[(int)$t->format('w')] . ' ' . ($t->format('j') === '1' ? '1er' : $t->format('j')) . ' ' . $mois[(int)$t->format('n')] . ($annee ? ' ' . $t->format('Y') : '');
}

/** Demandes de rendez-vous qui attendent une réponse : formulaire du site et réservations à confirmer. */
function resaNbDemandes(PDO $db, int $userId): int
{
    $n = 0;
    foreach (["SELECT COUNT(*) FROM demandes_rdv WHERE user_id = ? AND statut = 'nouvelle'",
        "SELECT COUNT(*) FROM rendez_vous WHERE user_id = ? AND resa_etat IN ('nouvelle', 'attente') AND statut = 'planifie' AND date_rdv >= CURDATE()"] as $q) {
        try {
            $st = $db->prepare($q);
            $st->execute([$userId]);
            $n += (int)$st->fetchColumn();
        } catch (PDOException $e) {
            // table ou colonne créée à la prochaine mise à niveau
        }
    }
    return $n;
}
