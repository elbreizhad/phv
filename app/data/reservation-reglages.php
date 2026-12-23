<?php
/**
 * Réglages de la réservation en ligne, côté praticien : horaires, congés,
 * règles, et l'assistant (avec ou sans IA) qui prépare le tout. L'assistant
 * n'enregistre rien : il remplit une proposition que le praticien relit,
 * corrige et valide.
 */
require_once __DIR__ . '/reservation.php';

const RESA_DELAIS = [0 => 'Aucun', 2 => '2 heures avant', 12 => '12 heures avant', 24 => '1 jour avant', 48 => '2 jours avant', 72 => '3 jours avant', 168 => '1 semaine avant'];
const RESA_HORIZONS = [14 => '2 semaines', 30 => '1 mois', 60 => '2 mois', 90 => '3 mois', 180 => '6 mois'];
const RESA_PAS = [0 => 'Qui s\'enchaînent (conseillé)', 15 => 'Toutes les 15 minutes', 30 => 'Toutes les 30 minutes', 60 => 'Toutes les heures'];
const RESA_ANNULATIONS = [0 => 'Jusqu\'à l\'heure du rendez-vous', 12 => '12 heures avant', 24 => '1 jour avant', 48 => '2 jours avant', 72 => '3 jours avant'];

/** Valeur proposée la plus proche. */
function resaProche(array $choix, int $v): int
{
    $cles = array_keys($choix);
    usort($cles, static fn($a, $b) => abs($a - $v) <=> abs($b - $v));
    return $cles[0];
}

/**
 * Horaires saisis ([jour][] = [debut, fin, lieu]) ; lignes vides ignorées.
 * @throws RuntimeException message lisible
 */
function resaHorairesLire($in): array
{
    $out = [];
    foreach (RESA_JOURS as $j => $nom) {
        $plages = [];
        foreach (array_slice(is_array($in) && is_array($in[$j] ?? null) ? $in[$j] : [], 0, 8) as $p) {
            [$d, $f] = [substr((string)($p['debut'] ?? ''), 0, 5), substr((string)($p['fin'] ?? ''), 0, 5)];
            if ($d === '' && $f === '') {
                continue;
            }
            $ok = '/^([01]\d|2[0-3]):[0-5]\d$/';
            if (!preg_match($ok, $d) || !preg_match($ok, $f) || $d >= $f) {
                throw new RuntimeException("$nom : la fin de chaque plage doit être après son début.");
            }
            $plages[] = ['debut' => $d, 'fin' => $f, 'lieu' => isset(RESA_PLAGES_LIEU[$p['lieu'] ?? '']) ? $p['lieu'] : 'tous'];
        }
        usort($plages, static fn($a, $b) => $a['debut'] <=> $b['debut']);
        foreach ($plages as $i => $p) {
            foreach (array_slice($plages, $i + 1) as $q) {
                // à la même heure, « cabinet » et « à distance » peuvent être proposés tous les deux
                if ($q['debut'] < $p['fin'] && ($p['lieu'] === $q['lieu'] || $p['lieu'] === 'tous' || $q['lieu'] === 'tous')) {
                    throw new RuntimeException("$nom : deux plages se chevauchent ({$p['debut']}–{$p['fin']} et {$q['debut']}–{$q['fin']}).");
                }
            }
        }
        if ($plages) {
            $out[$j] = $plages;
        }
    }
    return $out;
}

function resaHorairesEnregistrer(PDO $db, int $userId, array $horaires): void
{
    $dedans = $db->inTransaction();
    $dedans || $db->beginTransaction();
    try {
        $db->prepare('DELETE FROM resa_horaires WHERE user_id = ?')->execute([$userId]);
        $st = $db->prepare('INSERT INTO resa_horaires (user_id, jour, debut, fin, lieu) VALUES (?, ?, ?, ?, ?)');
        foreach ($horaires as $j => $plages) {
            foreach ($plages as $p) {
                $st->execute([$userId, $j, $p['debut'], $p['fin'], $p['lieu']]);
            }
        }
        $dedans || $db->commit();
    } catch (Throwable $e) {
        $dedans || $db->rollBack();
        throw $e;
    }
}

/** Règles saisies, ramenées aux choix proposés. */
function resaReglesLire(array $in): array
{
    return ['validation' => empty($in['validation']) ? 0 : 1, 'feries' => empty($in['feries']) ? 0 : 1,
        'delai_heures' => resaProche(RESA_DELAIS, (int)($in['delai_heures'] ?? 24)), 'horizon_jours' => resaProche(RESA_HORIZONS, (int)($in['horizon_jours'] ?? 60)),
        'pas_minutes' => resaProche(RESA_PAS, (int)($in['pas_minutes'] ?? 0)), 'max_jour' => max(0, min(20, (int)($in['max_jour'] ?? 0))),
        'annulation_heures' => resaProche(RESA_ANNULATIONS, (int)($in['annulation_heures'] ?? 24))];
}

/** Enregistre seulement ces règles (noms fixes, jamais saisis). */
function resaReglesEnregistrer(PDO $db, int $userId, array $regles): void
{
    $cols = array_keys($regles);
    $db->prepare('INSERT INTO resa_reglages (user_id, ' . implode(', ', $cols) . ') VALUES (?' . str_repeat(', ?', count($cols)) . ')
        ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(fn($c) => "$c = VALUES($c)", $cols)))->execute([$userId, ...array_values($regles)]);
}

/**
 * Semaine type, sans aucun rendez-vous : combien de fois chaque prestation
 * tient-elle dans les horaires ? [id => nombre]
 */
function resaCapacite(array $prestations, array $horaires, array $regles): array
{
    $out = [];
    foreach ($prestations as $p) {
        $n = 0;
        foreach ($horaires as $plages) {
            $jour = [];
            foreach ($plages as $h) {
                if ($h['lieu'] === 'tous' || array_filter($p['lieux'], static fn($l) => ($h['lieu'] === 'cabinet') === ($l === 'cabinet'))) {
                    $jour[] = [resaMinutes($h['debut']), resaMinutes($h['fin'])];
                }
            }
            $c = count(resaCreneauxJour($jour, [], (int)$p['duree_minutes'], (int)$p['pause_minutes']));
            $n += $regles['max_jour'] ? min($regles['max_jour'], $c) : $c;
        }
        $out[(int)$p['id']] = $n;
    }
    return $out;
}

/** « 3 jours, 18 h » par semaine. */
function resaHorairesResume(array $horaires): string
{
    $min = 0;
    foreach ($horaires as $plages) {
        foreach ($plages as $p) {
            $min += resaMinutes($p['fin']) - resaMinutes($p['debut']);
        }
    }
    return $horaires ? count($horaires) . ' jour' . (count($horaires) > 1 ? 's' : '') . ', ' . resaDuree($min) : '';
}

// ---------------------------------------------------------------------------
// Assistant
// ---------------------------------------------------------------------------

/** Modèles de semaine prêts à l'emploi, sans IA : clé => [nom, détail, horaires]. */
function resaModeles(): array
{
    $semaine = static fn(array $jours, array $plages): array => array_fill_keys($jours, array_map(static fn($p) => ['debut' => $p[0], 'fin' => $p[1], 'lieu' => 'tous'], $plages));
    return [
        'plein' => ['Temps plein', 'Du lundi au vendredi, 9 h – 12 h 30 et 14 h – 18 h', $semaine([1, 2, 3, 4, 5], [['09:00', '12:30'], ['14:00', '18:00']])],
        'partiel' => ['Deux jours par semaine', 'Mardi et jeudi, 9 h – 12 h 30 et 14 h – 18 h', $semaine([2, 4], [['09:00', '12:30'], ['14:00', '18:00']])],
        'soir' => ['En plus d\'un emploi', 'Trois soirs, 18 h – 20 h 30, et le samedi matin', $semaine([1, 2, 4], [['18:00', '20:30']]) + $semaine([6], [['09:00', '12:30']])],
    ];
}

/** Proposition de départ : ce qui est déjà réglé, complété par deux séances courantes s'il n'y en a aucune. */
function resaBrouillonBase(PDO $db, int $userId): array
{
    $p = [];
    foreach (resaPrestations($db, $userId, false) as $x) {
        $p[] = ['id' => (int)$x['id'], 'nom' => $x['nom'], 'description' => (string)$x['description'], 'duree' => (int)$x['duree_minutes'], 'tarif' => (float)$x['tarif'],
            'pause' => (int)$x['pause_minutes'], 'lieux' => $x['lieux'], 'public' => $x['public_vise'], 'reservable' => (bool)$x['reservable']];
    }
    if (!$p) {
        $lieux = resaLieuxDefaut($db, $userId);
        $p = [['id' => 0, 'nom' => 'Première séance', 'description' => '', 'duree' => 75, 'tarif' => null, 'pause' => 15, 'lieux' => $lieux, 'public' => 'nouveau', 'reservable' => true],
            ['id' => 0, 'nom' => 'Séance de suivi', 'description' => '', 'duree' => 45, 'tarif' => null, 'pause' => 15, 'lieux' => $lieux, 'public' => 'suivi', 'reservable' => true]];
    }
    $horaires = resaHoraires($db, $userId);
    if (!$horaires) {
        // Première configuration : un quart d'heure entre deux clients, et chaque séance à son public
        foreach ($p as &$x) {
            $x['pause'] = $x['pause'] ?: 15;
            $x['public'] = resaPublic(['public_vise' => $x['public'], 'nom' => $x['nom']]);
        }
        unset($x);
    }
    return ['prestations' => $p, 'horaires' => $horaires, 'regles' => array_diff_key(resaReglages($db, $userId), ['actif' => 1]), 'remarques' => [], 'source' => 'modele'];
}

/** @throws RuntimeException */
function resaBrouillonModele(PDO $db, int $userId, string $cle): array
{
    $m = resaModeles()[$cle] ?? null;
    if (!$m) {
        throw new RuntimeException('Choisissez un modèle.');
    }
    return ['horaires' => $m[2]] + resaBrouillonBase($db, $userId);
}

/**
 * Proposition de l'IA d'après la description du praticien et ses réglages
 * actuels. Aucune donnée de client n'est envoyée. @throws RuntimeException
 */
function resaBrouillonIa(PDO $db, int $userId, string $texte): array
{
    $texte = trim(mb_substr($texte, 0, 2000));
    if (mb_strlen($texte) < 15) {
        throw new RuntimeException('Décrivez votre activité en une ou deux phrases : séances, durées, tarifs, jours où vous recevez.');
    }
    if (!iaAccesBrouillon($userId)) {
        throw new RuntimeException('L\'IA n\'est pas disponible. Partez d\'un modèle : vous ajusterez ensuite.');
    }
    $cout = iaPrixAction('reservation');
    if (!iaPeutDebiter($db, $userId, $cout)) {
        throw new RuntimeException(iaMessageCreditsManquants($cout));
    }
    $base = resaBrouillonBase($db, $userId);
    $existe = array_filter($base['prestations'], static fn($p) => $p['id'] > 0);
    $actuel = ['prestations' => array_values($existe), 'horaires' => $base['horaires'], 'regles' => $base['regles']];
    $consigne = "Réglages actuels (JSON ; jours : 1 = lundi … 7 = dimanche) :\n" . json_encode($actuel, JSON_UNESCAPED_UNICODE)
        . "\n\nLieux habituels : " . implode(', ', resaLieuxDefaut($db, $userId))
        . "\n\nDemande du naturopathe :\n« " . iaPseudonymiser($texte, []) . " »\n\n"
        . "Prépare la réservation en ligne complète qui en découle.";
    $systeme = <<<TXT
Tu aides un naturopathe, en France, à régler sa prise de rendez-vous en ligne : prestations, durées, horaires, règles. Tu écris en français, simplement. Le naturopathe relit et corrige ta proposition avant de l'enregistrer.
Règles :
- La demande peut décrire une activité entière ou une simple modification. Garde tout ce que la demande ne change pas, dans les réglages actuels ; reprends l'id des prestations existantes, mets 0 pour une nouvelle. Ne crée pas de doublon.
- Tarif : jamais inventé. Reprends celui donné, ou calcule-le si le naturopathe donne de quoi le faire (tarif horaire, revenu visé) et explique le calcul dans « remarques ». Sinon, null.
- Durée : le temps réel avec le client. « pause » : le temps pris après la séance (notes, programme à rédiger, aération), 0 à 60 minutes. Si la demande n'en parle pas, propose 15 minutes et dis-le.
- Si la durée n'est pas donnée : 75 à 90 minutes pour une première séance, 45 à 60 pour un suivi, et dis-le.
- « public » : « nouveau » pour une première séance, « suivi » pour une séance réservée aux clients déjà venus, sinon « tous ».
- Horaires : plages d'ouverture par jour, sans chevauchement, avec la pause déjeuner. « lieu » : « cabinet » ou « distance » (visio, téléphone) seulement si le naturopathe distingue des jours ou des heures selon le lieu, sinon « tous ». Si aucun jour n'est donné et qu'aucun horaire n'existe, propose une semaine raisonnable et dis-le.
- Vérifie que les plages contiennent un nombre entier de séances avec leur pause ; signale dans « remarques » un temps perdu important et comment l'éviter.
- « remarques » : 1 à 4 phrases courtes, utiles, sur ce que tu as supposé, calculé ou ce qu'il reste à compléter. Aucune promesse de santé dans les noms et descriptions.
TXT;
    $entier = ['type' => 'integer'];
    $objet = static fn(array $props): array => ['type' => 'object', 'properties' => $props, 'required' => array_keys($props), 'additionalProperties' => false];
    $liste = static fn(array $items): array => ['type' => 'array', 'items' => $items];
    $schema = $objet([
        'prestations' => $liste($objet(['id' => $entier, 'nom' => ['type' => 'string'], 'description' => ['type' => 'string'], 'duree' => $entier,
            'tarif' => ['anyOf' => [['type' => 'number'], ['type' => 'null']]], 'pause' => $entier, 'lieux' => $liste(['type' => 'string', 'enum' => array_keys(RESA_LIEUX)]),
            'public' => ['type' => 'string', 'enum' => array_keys(RESA_PUBLICS)], 'reservable' => ['type' => 'boolean']])),
        'horaires' => $liste($objet(['jour' => ['type' => 'integer', 'enum' => array_keys(RESA_JOURS)], 'debut' => ['type' => 'string', 'description' => 'HH:MM'],
            'fin' => ['type' => 'string', 'description' => 'HH:MM'], 'lieu' => ['type' => 'string', 'enum' => array_keys(RESA_PLAGES_LIEU)]])),
        'regles' => $objet(['validation' => ['type' => 'boolean', 'description' => 'vrai : le naturopathe confirme chaque rendez-vous'], 'delai_heures' => ['type' => 'integer', 'enum' => array_keys(RESA_DELAIS)],
            'horizon_jours' => ['type' => 'integer', 'enum' => array_keys(RESA_HORIZONS)], 'pas_minutes' => ['type' => 'integer', 'enum' => array_keys(RESA_PAS)],
            'max_jour' => ['type' => 'integer', 'description' => 'rendez-vous par jour au plus, 0 : sans limite'], 'annulation_heures' => ['type' => 'integer', 'enum' => array_keys(RESA_ANNULATIONS)],
            'feries' => ['type' => 'boolean', 'description' => 'vrai : ouvert les jours fériés']]),
        'remarques' => $liste(['type' => 'string']),
    ]);
    $modele = null;
    $r = iaAppeler($userId, null, 'reservation', $consigne, $schema, 'medium', 10000, $modele, [], $systeme);
    $connus = array_column($existe, null, 'id');
    $prestations = [];
    foreach (array_slice((array)($r['prestations'] ?? []), 0, 20) as $p) {
        $nom = trim(mb_substr((string)($p['nom'] ?? ''), 0, 255));
        if ($nom === '') {
            continue;
        }
        $id = isset($connus[(int)($p['id'] ?? 0)]) ? (int)$p['id'] : 0;
        unset($connus[$id]);
        $prestations[] = ['id' => $id, 'nom' => $nom, 'description' => trim(mb_substr((string)($p['description'] ?? ''), 0, 1000)),
            'duree' => max(5, min(480, (int)($p['duree'] ?? 60))), 'tarif' => is_numeric($p['tarif'] ?? null) && $p['tarif'] >= 0 ? round((float)$p['tarif'], 2) : null,
            'pause' => max(0, min(120, (int)($p['pause'] ?? 0))), 'lieux' => array_values(array_intersect(array_keys(RESA_LIEUX), (array)($p['lieux'] ?? []))) ?: resaLieuxDefaut($db, $userId),
            'public' => isset(RESA_PUBLICS[$p['public'] ?? '']) ? $p['public'] : 'tous', 'reservable' => !empty($p['reservable'])];
    }
    // Une prestation existante oubliée par l'IA reste telle quelle : jamais supprimée en silence
    $prestations = array_merge($prestations, array_values($connus));
    if (!$prestations) {
        throw new RuntimeException('L\'IA n\'a rien pu proposer. Précisez vos séances, ou partez d\'un modèle.');
    }
    $brut = [];
    foreach ((array)($r['horaires'] ?? []) as $h) {
        $brut[(int)($h['jour'] ?? 0)][] = $h;
    }
    $remarques = array_slice(array_filter(array_map(static fn($t) => trim(mb_substr((string)$t, 0, 400)), (array)($r['remarques'] ?? []))), 0, 5);
    try {
        $horaires = resaHorairesLire($brut);
    } catch (RuntimeException $e) {
        $horaires = $base['horaires'];
        $remarques[] = 'Les horaires proposés n\'étaient pas utilisables (' . $e->getMessage() . ') : vérifiez-les ci-dessous.';
    }
    iaDebiter($db, $userId, 'reservation', $cout, null, 'Réservation en ligne préparée');
    return ['prestations' => $prestations, 'horaires' => $horaires, 'regles' => resaReglesLire((array)($r['regles'] ?? [])), 'remarques' => $remarques, 'source' => 'ia', 'demande' => $texte];
}

/** Formulaire de relecture renvoyé : même forme qu'une proposition, sans contrôle (pour le réafficher s'il est refusé). */
function resaBrouillonSaisi(array $in): array
{
    $p = [];
    foreach (array_slice((array)($in['p'] ?? []), 0, 30) as $x) {
        $x = (array)$x;
        $p[] = ['id' => (int)($x['id'] ?? 0), 'nom' => trim(mb_substr((string)($x['nom'] ?? ''), 0, 255)), 'description' => trim(mb_substr((string)($x['description'] ?? ''), 0, 1000)),
            'duree' => (int)($x['duree'] ?? 0), 'tarif' => trim((string)($x['tarif'] ?? '')), 'pause' => (int)($x['pause'] ?? 0),
            'lieux' => array_values(array_intersect(array_keys(RESA_LIEUX), (array)($x['lieux'] ?? []))),
            'public' => isset(RESA_PUBLICS[$x['public'] ?? '']) ? $x['public'] : 'tous', 'reservable' => !empty($x['reservable'])];
    }
    return ['prestations' => $p, 'horaires' => is_array($in['h'] ?? null) ? $in['h'] : [], 'regles' => resaReglesLire((array)($in['r'] ?? [])), 'remarques' => [], 'source' => 'saisie'];
}

/** Enregistre la proposition relue et allume la réservation si demandé. @throws RuntimeException */
function resaBrouillonAppliquer(PDO $db, int $userId, array $b, bool $activer): void
{
    $lignes = [];
    foreach ($b['prestations'] as $p) {
        if ($p['nom'] === '' && !$p['id']) {
            continue;
        }
        $lignes[] = [$p['id'], resaPrestationLire($p)];
    }
    if (!$lignes) {
        throw new RuntimeException('Ajoutez au moins une séance.');
    }
    $horaires = resaHorairesLire($b['horaires']);
    if (!$horaires) {
        throw new RuntimeException('Indiquez au moins un jour où vous recevez.');
    }
    $db->beginTransaction();
    try {
        foreach ($lignes as [$id, $v]) {
            resaPrestationEnregistrer($db, $userId, $id, $v);
        }
        resaHorairesEnregistrer($db, $userId, $horaires);
        resaReglesEnregistrer($db, $userId, $b['regles'] + ($activer ? ['actif' => 1] : []));
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

/** Contrôle une prestation saisie ; renvoie colonne => valeur. @throws RuntimeException */
function resaPrestationLire(array $p): array
{
    $nom = trim(mb_substr((string)$p['nom'], 0, 255));
    if ($nom === '') {
        throw new RuntimeException('Donnez un nom à cette séance.');
    }
    $tarif = reglagesTarif((string)$p['tarif']);
    if ($tarif === null) {
        throw new RuntimeException('Tarif de « ' . $nom . ' » : écrivez un montant, par exemple 70 ou 62,50 (0 si la séance est offerte).');
    }
    if ($p['duree'] < 5 || $p['duree'] > 480) {
        throw new RuntimeException('Durée de « ' . $nom . ' » : entre 5 et 480 minutes.');
    }
    if ($p['pause'] < 0 || $p['pause'] > 240) {
        throw new RuntimeException('Temps après « ' . $nom . ' » : entre 0 et 240 minutes.');
    }
    if ($p['reservable'] && !$p['lieux']) {
        throw new RuntimeException('Où a lieu « ' . $nom . ' » ? Cochez visio, cabinet ou téléphone.');
    }
    return ['nom' => $nom, 'description' => trim((string)$p['description']), 'duree_minutes' => (int)$p['duree'], 'tarif' => $tarif, 'pause_minutes' => (int)$p['pause'],
        'lieux' => $p['lieux'] ? implode(',', $p['lieux']) : null, 'public_vise' => $p['public'], 'reservable' => $p['reservable'] ? 1 : 0];
}

function resaPrestationEnregistrer(PDO $db, int $userId, int $id, array $v): void
{
    $cols = array_keys($v);
    $id ? $db->prepare('UPDATE prestations SET ' . implode(', ', array_map(fn($c) => "$c = ?", $cols)) . ' WHERE id = ? AND user_id = ?')->execute([...array_values($v), $id, $userId])
        : $db->prepare('INSERT INTO prestations (' . implode(', ', $cols) . ', user_id) VALUES (' . str_repeat('?, ', count($cols)) . '?)')->execute([...array_values($v), $userId]);
}

// ---------------------------------------------------------------------------
// Affichage partagé (Horaires, relecture d'une proposition)
// ---------------------------------------------------------------------------

/** Une plage d'ouverture : début, fin, lieu, retirer. */
function resaPlageLigne(string $jour, string $i, array $p, bool $avecLieu): string
{
    $n = 'h[' . $jour . '][' . $i . ']';
    $o = '';
    foreach (RESA_PLAGES_LIEU as $k => $l) {
        $o .= '<option value="' . $k . '"' . (($p['lieu'] ?? 'tous') === $k ? ' selected' : '') . '>' . e($l) . '</option>';
    }
    return '<div class="rh-plage"><input type="time" name="' . $n . '[debut]" value="' . e((string)($p['debut'] ?? '')) . '" aria-label="Début"><span aria-hidden="true">–</span>'
        . '<input type="time" name="' . $n . '[fin]" value="' . e((string)($p['fin'] ?? '')) . '" aria-label="Fin">'
        . '<select name="' . $n . '[lieu]" aria-label="Où"' . ($avecLieu ? '' : ' hidden') . '>' . $o . '</select>'
        . '<button type="button" class="rh-retirer" aria-label="Retirer cette plage">×</button></div>';
}

/** Les sept jours, avec ajout et retrait de plages (assets/js/reservation.js). */
function resaHorairesChamps(array $horaires, bool $avecLieu): string
{
    $h = '<div class="ios-groupe rh" data-horaires>';
    foreach (RESA_JOURS as $j => $nom) {
        $h .= '<div class="ios-ligne rh-jour" data-jour="' . $j . '"><span class="rh-nom">' . $nom . '</span><div class="rh-plages">';
        foreach (array_values((array)($horaires[$j] ?? [])) as $i => $p) {
            $h .= resaPlageLigne((string)$j, (string)$i, (array)$p, $avecLieu);
        }
        $h .= '<span class="rh-ferme">Fermé</span></div><button type="button" class="rh-ajout" aria-label="Ajouter une plage le ' . mb_strtolower($nom) . '">+</button></div>';
    }
    return $h . '</div><template id="rhModele">' . resaPlageLigne('__j__', '__i__', [], $avecLieu) . '</template>';
}

/** Règles : listes et interrupteurs ($pre : préfixe des champs, ex. « r »). */
function resaReglesChamps(array $r, string $pre = ''): string
{
    $n = static fn(string $c): string => $pre === '' ? $c : $pre . '[' . $c . ']';
    $max = [0 => 'Sans limite'];
    for ($i = 1; $i <= 12; $i++) {
        $max[$i] = $i . ' rendez-vous';
    }
    $max[$r['max_jour']] ??= $r['max_jour'] . ' rendez-vous';
    return '<div class="ios-groupe">'
        . reglagesInter('guide', '#4a6741', 'Je confirme chaque rendez-vous', $n('validation'), (bool)$r['validation'])
        . reglagesInter('agenda', '#b54a3a', 'Ouvert les jours fériés', $n('feries'), (bool)$r['feries'])
        . '</div><p class="ios-note">Sans confirmation de votre part, le rendez-vous est pris tout de suite et le client reçoit son e-mail.</p><div class="ios-groupe">'
        . reglagesListe($n('delai_heures'), 'Réserver au plus tard', RESA_DELAIS, (string)$r['delai_heures'])
        . reglagesListe($n('horizon_jours'), 'Agenda ouvert sur', RESA_HORIZONS, (string)$r['horizon_jours'])
        . reglagesListe($n('annulation_heures'), 'Annuler en ligne', RESA_ANNULATIONS, (string)$r['annulation_heures'])
        . '</div><div class="ios-groupe">'
        . reglagesListe($n('pas_minutes'), 'Heures proposées', RESA_PAS, (string)$r['pas_minutes'])
        . reglagesListe($n('max_jour'), 'Par jour, au plus', $max, (string)$r['max_jour'])
        . '</div><p class="ios-note">« Qui s\'enchaînent » : la séance suivante commence dès que la précédente et votre temps après sont finis, sans trou dans la journée.</p>';
}
