<?php
/**
 * Consultation bêta : écran utilisé PENDANT la séance (notes rapides
 * horodatées, repères de l'anamnèse, alertes de sécurité, fiches suggérées),
 * puis passage au PHV bêta. Aucune IA à ce stade : tout repose sur des
 * mots-clés et des règles fixes.
 * Totalement séparé du parcours classique (questionnaire, table phv).
 */
require_once __DIR__ . '/phv-beta.php';
require_once __DIR__ . '/interactions.php';
require_once __DIR__ . '/questionnaires.php';

function syncConsultationBetaSchema(PDO $db): array
{
    $db->exec("CREATE TABLE IF NOT EXISTS consultation_beta (
        id INT AUTO_INCREMENT PRIMARY KEY,
        consultation_id INT NOT NULL UNIQUE,
        user_id INT NOT NULL,
        mode ENUM('transcription','notes','sans_ia') NOT NULL DEFAULT 'notes',
        consentement_at DATETIME NULL,
        consentement_detail VARCHAR(255) NULL,
        notes JSON NULL,
        reperes JSON NULL,
        fiches_retenues JSON NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $log = ['Table de la consultation bêta vérifiée (consultation_beta).'];
    // Absente du script d'installation : la fiche cliente plantait sur une base neuve
    if (!$db->query("SHOW COLUMNS FROM consultations LIKE 'trame_version'")->fetch()) {
        $db->exec("ALTER TABLE consultations ADD COLUMN trame_version ENUM('v1', 'v2') NOT NULL DEFAULT 'v1'");
        $log[] = 'Colonne consultations.trame_version ajoutée.';
    }
    $colonnes = [
        'phase'    => "VARCHAR(20) NULL AFTER fiches_retenues",
        'debut_at' => "DATETIME NULL AFTER phase",
        'ressources_retenues' => "TEXT NULL AFTER debut_at",
    ];
    foreach ($colonnes as $col => $def) {
        if (!$db->query("SHOW COLUMNS FROM consultation_beta LIKE " . $db->quote($col))->fetch()) {
            $db->exec("ALTER TABLE consultation_beta ADD COLUMN $col $def");
            $log[] = "Colonne consultation_beta.$col ajoutée.";
        }
    }
    return $log;
}

/** Déroulé de la séance : clé => [libellé, durée indicative en minutes]. */
function consultBetaPhases(): array
{
    return [
        'accueil'  => ['Accueil', 5],
        'anamnese' => ['Anamnèse', 35],
        'bilan'    => ['Bilan', 10],
        'conseils' => ['Conseils', 20],
        'cloture'  => ['Clôture', 5],
    ];
}

/** Modes de prise de notes : clé => [libellé, texte de l'accord demandé à la cliente (null = aucun)]. */
function consultBetaModes(): array
{
    require_once __DIR__ . '/transcription.php';
    // 255 caractères au plus : le texte accepté est gardé avec la date de l'accord
    $outil = voxActif() ? 'Mistral, société française' : "reconnaissance vocale du navigateur";
    return [
        'transcription' => ['Transcription', "Le client accepte que la séance soit transcrite (" . $outil . ", audio non conservé) et que le texte, sans son nom ni ses coordonnées, soit traité par l'IA d'Anthropic, société américaine."],
        'notes'         => ['Notes rapides', "Le client accepte que les notes de séance, sans son nom ni ses coordonnées, soient traitées par l'IA d'Anthropic, société américaine."],
        'sans_ia'       => ['Sans IA', null],
    ];
}

/**
 * Repères de l'anamnèse : clé => [libellé, raccourci (null = pas de bouton), mots-clés].
 * Les mots-clés sont écrits sans accents, en minuscules : ils sont cherchés au
 * début d'un mot, dans le texte des notes débarrassé de ses accents.
 */
function consultBetaReperes(): array
{
    return [
        'motif'        => ['Motif', null, ['motif', 'consulte pour', 'vient pour', 'souhaite', 'objectif', 'attente']],
        'antecedents'  => ['Antécédents', 'Antécédents', ['antecedent', 'opere', 'operation', 'chirurgi', 'hospitalis', 'accident', 'diagnostiqu', 'cancer', 'enfance']],
        'traitements'  => ['Traitements', 'Traitements', ['traitement', 'medicament', 'ordonnance', 'comprime', 'pilule', 'levothyrox', 'kardegic', 'anticoagul', 'complement', 'gelule', 'supplement']],
        'sommeil'      => ['Sommeil', 'Sommeil', ['sommeil', 'dort', 'dormir', 'endorm', 'insomn', 'reveil', 'nuit', 'sieste', 'cauchemar', 'couche']],
        'digestion'    => ['Digestion', 'Digestion', ['digest', 'ballonn', 'gaz', 'transit', 'constip', 'diarrh', 'reflux', 'brulure', 'ventre', 'nausee', 'colique', 'estomac']],
        'alimentation' => ['Alimentation', 'Alimentation', ['aliment', 'mange', 'repas', 'petit-dej', 'petit dej', 'dejeuner', 'diner', 'grignot', 'sucre', 'cafe', 'viande', 'legume', 'fruit', 'gluten', 'laitage', 'regime']],
        'hydratation'  => ['Hydratation', 'Hydratation', ['hydrat', 'boit', 'boire', 'eau', 'tisane', 'soif', 'litre']],
        'activite'     => ['Activité physique', 'Activité', ['sport', 'activite physique', 'marche', 'course', 'velo', 'yoga', 'natation', 'sedentaire', 'muscu', 'pilates', 'gym']],
        'stress'       => ['Stress / émotions', 'Stress', ['stress', 'angoiss', 'anxi', 'emotion', 'colere', 'triste', 'pleur', 'deprim', 'burn', 'moral', 'irritab', 'rumin', 'charge mentale', 'nerveu']],
        'hormonal'     => ['Cycle hormonal', 'Cycle', ['cycle', 'regles', 'menstru', 'menopaus', 'premenstru', 'ovul', 'endometri', 'sopk', 'thyroid', 'libido', 'bouffee', 'grossesse', 'contracep']],
        'peau'         => ['Peau', 'Peau', ['peau', 'eczema', 'acne', 'psoriasis', 'demangeaison', 'prurit', 'bouton', 'cheveu', 'ongle', 'urticaire', 'cutane']],
        'energie'      => ['Énergie', 'Énergie', ['energie', 'fatigu', 'epuis', 'coup de pompe', 'vitalite', 'tonus', 'las']],
        'elimination'  => ['Élimination', 'Élimination', ['elimin', 'urine', 'uriner', 'selles', 'transpir', 'sueur', 'rein', 'foie', 'emonct', 'miction']],
    ];
}

/**
 * Alertes de sécurité, par règles fixes (pas d'IA, pas de diagnostic) :
 * [niveau, titre, conduite à tenir, expression cherchée dans le texte sans accents].
 * niveau « medecin » = orienter vers un médecin ; « vigilance » = prudence
 * sur les plantes et compléments.
 */
function consultBetaAlertes(): array
{
    return [
        ['medecin', 'Sang dans les selles ou les urines',
            "Ne pas retarder l'avis médical.",
            'sang[^.\n]{0,40}(selle|urine|pipi)|(selle|urine)s?[^.\n]{0,40}sang|rectorragi|hematuri|melena|selles noires'],
        ['medecin', 'Saignements',
            "Saignements signalés : ne pas retarder l'avis médical, surtout avec un anticoagulant ou un antiagrégant.",
            'saigne|hemorragi|epistaxis'],
        ['medecin', 'Fièvre',
            "Fièvre signalée : orienter vers un médecin si elle est inexpliquée ou persistante.",
            'fievre|febrile'],
        ['medecin', 'Amaigrissement',
            "Perte de poids : orienter vers un médecin si elle est inexpliquée (sans changement d'alimentation ou d'activité).",
            'amaigri|maigri|perte de poids|perdu \d+ ?(kg|kilo)'],
        ['vigilance', 'Thyroïde / Levothyrox',
            "Vigilance plantes et compléments : pas d'apports iodés (algues, fucus) ni de plantes agissant sur la thyroïde sans avis du médecin ; espacer fer, calcium et magnésium d'au moins 4 h du Levothyrox.",
            'levothyrox|thyrox|euthyral|thyroid|hypothyro|hyperthyro|hashimoto|basedow'],
        ['vigilance', 'Antécédent de cancer du sein',
            "Vigilance : aucune plante ni complément à action œstrogénique (soja, trèfle rouge, houblon, sauge, lin en compléments…) ; faire valider tout complément par l'équipe d'oncologie (interactions avec l'hormonothérapie).",
            'cancer[^.\n]{0,25}sein|sein[^.\n]{0,25}cancer|tamoxif|letrozol|anastrozol|hormonotherapie'],
        ['vigilance', 'Vésicule biliaire',
            "Vigilance : prudence avec les plantes cholérétiques et cholagogues (radis noir, artichaut, desmodium, boldo, curcuma à forte dose), surtout en cas de calculs ; avis médical.",
            'vesicul|biliaire|cholecyst|lithiase'],
        ['vigilance', 'Anticoagulant / antiagrégant',
            "Risque de saignement et d'interactions : éviter ou faire valider ginkgo, curcuma et ail en compléments, oméga-3 et vitamine E à forte dose, saule, reine-des-prés, harpagophytum, millepertuis.",
            'kardegic|aspirine|anticoagul|antiagreg|previscan|fluindione|coumadine|warfarin|sintrom|acenocoumarol|xarelto|rivaroxaban|eliquis|apixaban|pradaxa|dabigatran|plavix|clopidogrel|heparine|lovenox'],
    ];
}

/** Situations de la fiche du client, à surveiller pendant toute la séance (même forme que ci-dessus). */
function consultBetaAlertesFiche(): array
{
    return [
        ['vigilance', 'Grossesse ou allaitement',
            "Pas d'huile essentielle, de plante ni de complément sans avis médical ou de la sage-femme (sauge, armoise, réglisse, gattilier, millepertuis…) ; ni jeûne, ni cure détox.",
            'grossesse en cours|allaitement en cours|enceinte|\ballait(e|ante|er)\b'],
        ['vigilance', 'Allergies',
            "Vérifier chaque plante, huile et complément : astéracées (camomille, échinacée, calendula) si allergie aux pollens ; saule et reine-des-prés si allergie à l'aspirine ; produits de la ruche.",
            'allergies notees|allergique|allergies? (a|au|aux) '],
    ];
}

/**
 * Le motif est-il cité dans ce texte (déjà normalisé), hors négation ?
 * « Pas de fièvre », « aucun saignement » ne déclenchent rien.
 */
function consultBetaCite(string $motif, string $texte): bool
{
    if ($texte === '' || !preg_match_all('~' . $motif . '~u', $texte, $m, PREG_OFFSET_CAPTURE)) {
        return false;
    }
    foreach ($m[0] as [$mot, $pos]) {
        $avant = substr($texte, max(0, $pos - 40), min(40, $pos));
        if (!preg_match("~(\bpas|\bjamais|\babsence)\s+(eu\s+)?(de\s+|d(?:'|’)\s*)$|\b(aucune?|sans|ni)\s+(de\s+)?$~", $avant)) {
            return true;
        }
    }
    return false;
}

/**
 * Règles déclenchées par un texte (réponses d'un questionnaire) : les mêmes
 * qu'en séance, « médecin » d'abord. Renvoie [[niveau, titre, conduite], …].
 */
function consultBetaAlertesTexte(string $texte): array
{
    $t = consultBetaNormaliser($texte);
    $out = [];
    foreach (consultBetaAlertes() as [$niveau, $titre, $conduite, $motif]) {
        if (consultBetaCite($motif, $t)) {
            $out[] = [$niveau, $titre, $conduite];
        }
    }
    usort($out, fn($a, $b) => ($b[0] === 'medecin') <=> ($a[0] === 'medecin'));
    return $out;
}

/** Texte sans accents, en minuscules (même règle que la page, côté navigateur). */
function consultBetaNormaliser(string $texte): string
{
    $t = mb_strtolower($texte);
    if (class_exists('Normalizer')) {
        $t = preg_replace('/\p{Mn}+/u', '', Normalizer::normalize($t, Normalizer::FORM_D));
    } else {
        $t = strtr($t, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ÿ' => 'y', 'œ' => 'oe', 'æ' => 'ae']);
    }
    return $t;
}

/** Enregistrement de la séance (ou valeurs par défaut s'il n'existe pas encore). */
function consultBetaCharger(PDO $db, int $consultId, int $userId): array
{
    $st = $db->prepare("SELECT * FROM consultation_beta WHERE consultation_id = ? AND user_id = ?");
    $st->execute([$consultId, $userId]);
    $row = $st->fetch();
    if (!$row) {
        return ['existe' => false, 'mode' => 'notes', 'consentement_at' => null, 'consentement_detail' => null,
                'notes' => [], 'reperes' => [], 'fiches_retenues' => [], 'ressources_retenues' => [], 'phase' => null, 'debut_at' => null, 'updated_at' => null];
    }
    return [
        'existe' => true,
        'mode' => $row['mode'],
        'consentement_at' => $row['consentement_at'],
        'consentement_detail' => $row['consentement_detail'],
        'notes' => json_decode((string)$row['notes'], true) ?: [],
        'reperes' => json_decode((string)$row['reperes'], true) ?: [],
        'fiches_retenues' => json_decode((string)$row['fiches_retenues'], true) ?: [],
        'ressources_retenues' => json_decode((string)($row['ressources_retenues'] ?? ''), true) ?: [],
        'phase' => $row['phase'] ?? null,
        'debut_at' => $row['debut_at'] ?? null,
        'updated_at' => $row['updated_at'],
    ];
}

/** Crée la ligne de séance si besoin (appelé à la création de la consultation). */
function consultBetaCreer(PDO $db, int $consultId, int $userId): void
{
    $db->prepare("INSERT IGNORE INTO consultation_beta (consultation_id, user_id, mode, notes, reperes, fiches_retenues) VALUES (?, ?, 'notes', '[]', '{}', '[]')")
        ->execute([$consultId, $userId]);
}

/**
 * Enregistre l'état envoyé par la page. Les notes sont FUSIONNÉES avec celles
 * déjà en base (seules les notes explicitement supprimées disparaissent) :
 * un envoi incomplet, depuis un autre onglet ou après une coupure réseau, ne
 * peut donc pas effacer de notes.
 * @return array état enregistré
 */
function consultBetaEnregistrer(PDO $db, int $consultId, int $userId, array $in, int $essai = 1): array
{
    // Deux appareils qui enregistrent au même instant passent l'un après l'autre : la fusion relit toujours la dernière version.
    // La consultation est réservée d'abord, sinon les deux s'attendent mutuellement.
    $db->beginTransaction();
    try {
        $db->prepare('SELECT 1 FROM consultations WHERE id = ? FOR UPDATE')->execute([$consultId]);
        consultBetaCreer($db, $consultId, $userId);
        $db->prepare('SELECT 1 FROM consultation_beta WHERE consultation_id = ? FOR UPDATE')->execute([$consultId]);
        $etat = consultBetaFusionner($db, $consultId, $userId, $in);
        if ($db->inTransaction()) {
            $db->commit();
        }
        return $etat;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        if ($essai < 3 && $e instanceof PDOException && in_array((int)($e->errorInfo[1] ?? 0), [1205, 1213], true)) {
            return consultBetaEnregistrer($db, $consultId, $userId, $in, $essai + 1); // base occupée : nouvel essai
        }
        throw $e;
    }
}

function consultBetaFusionner(PDO $db, int $consultId, int $userId, array $in): array
{
    $actuel = consultBetaCharger($db, $consultId, $userId);
    $modes = consultBetaModes();
    $mode = isset($modes[$in['mode'] ?? '']) ? $in['mode'] : $actuel['mode'];
    $themes = consultBetaReperes();
    $phases = consultBetaPhases();
    $phase = isset($phases[$in['phase'] ?? '']) ? $in['phase'] : $actuel['phase'];
    $debut = $actuel['debut_at'];
    if ($debut === null && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string)($in['debut'] ?? ''))) {
        $debut = $in['debut'];
    }

    // --- notes : fusion par identifiant ---
    $notes = [];
    foreach ($actuel['notes'] as $n) {
        if (isset($n['id'])) {
            $notes[$n['id']] = $n;
        }
    }
    foreach ((array)($in['notes'] ?? []) as $n) {
        if (!is_array($n)) {
            continue;
        }
        $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($n['id'] ?? ''));
        $texte = trim(mb_substr((string)($n['texte'] ?? ''), 0, 4000));
        if ($id === '' || $texte === '') {
            continue;
        }
        $t = (string)($n['t'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $t)) {
            $t = $notes[$id]['t'] ?? date('Y-m-d H:i:s');
        }
        // Même note réécrite autrement dans un autre onglet : les deux versions restent
        $enBase = (string)($notes[$id]['texte'] ?? '');
        $vue = isset($n['avant']) ? trim((string)$n['avant']) : null;
        if ($vue !== null && $enBase !== '' && $enBase !== $vue && !str_contains($texte, $enBase) && !str_contains($enBase, $texte)) {
            $copie = mb_substr($id, 0, 30) . '-v' . substr(md5($enBase), 0, 6);
            $notes[$copie] = ['id' => $copie] + $notes[$id];
        }
        $theme = (string)($n['theme'] ?? '');
        $notes[mb_substr($id, 0, 40)] = ['id' => mb_substr($id, 0, 40), 't' => $t, 'texte' => $texte, 'theme' => isset($themes[$theme]) ? $theme : '',
            'source' => ($n['source'] ?? '') === 'voix' ? 'voix' : '',
            // oral : qui parle (deviné par la page, corrigeable) ; « naturo » = vos questions
            'qui' => ($n['source'] ?? '') === 'voix' && in_array($n['qui'] ?? '', ['naturo', 'cliente'], true) ? $n['qui'] : '',
            // moment clé (étoile) et temps de la séance où la note a été prise
            'cle' => !empty($n['cle']),
            'phase' => isset($phases[$n['phase'] ?? '']) ? $n['phase'] : ''];
    }
    foreach ((array)($in['supprimees'] ?? []) as $id) {
        unset($notes[(string)$id]);
    }
    $notes = array_values($notes);
    usort($notes, fn($a, $b) => [$a['t'], $a['id']] <=> [$b['t'], $b['id']]);
    $notes = array_slice($notes, 0, 1000);

    // --- repères : état coché + origine (auto / manuel) ---
    $reperes = [];
    // page qui n'a pas touché aux repères : ceux réglés à la main dans un autre onglet restent
    $gardes = array_key_exists('reperes_modifies', $in) && !$in['reperes_modifies']
        ? array_filter($actuel['reperes'], fn($r) => ($r['source'] ?? '') === 'manuel') : [];
    foreach ((array)($in['reperes'] ?? $actuel['reperes']) as $k => $r) {
        if (isset($themes[$k]) && is_array($r)) {
            $reperes[$k] = ['coche' => !empty($r['coche']), 'source' => ($r['source'] ?? '') === 'manuel' ? 'manuel' : 'auto'];
        }
    }
    $reperes = array_merge($reperes, $gardes);

    // --- fiches retenues : uniquement des fiches existantes ---
    $noms = array_column(getFichesPathologies(), 'nom');
    $fiches = array_values(array_unique(array_filter(
        array_map('strval', (array)($in['fiches'] ?? $actuel['fiches_retenues'])),
        fn($n) => in_array($n, $noms, true)
    )));
    $fiches = array_slice($fiches, 0, 20);

    // --- accord de la cliente : horodaté la première fois, effacé s'il est retiré ---
    $consentAt = $actuel['consentement_at'];
    $consentDetail = $actuel['consentement_detail'];
    $accord = array_key_exists('consentement', $in) ? !empty($in['consentement']) : $consentAt !== null;
    if ($mode === 'sans_ia' || !$accord) {
        $consentAt = null;
        $consentDetail = null;
    } elseif ($consentAt === null || $actuel['mode'] !== $mode) { // un accord déjà donné garde le texte lu ce jour-là
        $consentAt = date('Y-m-d H:i:s');
        $consentDetail = $modes[$mode][1];
    }

    $json = fn($v) => json_encode($v, JSON_UNESCAPED_UNICODE);
    $notesJson = $json($notes);
    $reperesJson = $json((object)$reperes);
    $fichesJson = $json($fiches);
    if ($actuel['existe']) {
        $db->prepare("UPDATE consultation_beta SET mode = ?, consentement_at = ?, consentement_detail = ?, notes = ?, reperes = ?, fiches_retenues = ?, phase = ?, debut_at = ?
                      WHERE consultation_id = ? AND user_id = ?")
            ->execute([$mode, $consentAt, $consentDetail, $notesJson, $reperesJson, $fichesJson, $phase, $debut, $consultId, $userId]);
    } else {
        $db->prepare("INSERT INTO consultation_beta (consultation_id, user_id, mode, consentement_at, consentement_detail, notes, reperes, fiches_retenues, phase, debut_at)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$consultId, $userId, $mode, $consentAt, $consentDetail, $notesJson, $reperesJson, $fichesJson, $phase, $debut]);
    }
    // --- ressources retenues pour le PHV final : [{cle, nom}] de fiches existantes ---
    $ressources = $actuel['ressources_retenues'];
    if (array_key_exists('ressources', $in)) {
        require_once __DIR__ . '/matiere-medicale.php';
        $existantes = mmListe();
        $ressources = [];
        foreach ((array)$in['ressources'] as $r) {
            $cle = is_array($r) ? (string)($r['cle'] ?? '') : '';
            if (isset($existantes[$cle]) && !isset($ressources[$cle])) {
                $ressources[$cle] = ['cle' => $cle, 'nom' => $existantes[$cle]['nom']];
            }
        }
        $ressources = array_slice(array_values($ressources), 0, 30);
        try {
            $db->prepare("UPDATE consultation_beta SET ressources_retenues = ? WHERE consultation_id = ? AND user_id = ?")
                ->execute([$json($ressources), $consultId, $userId]);
        } catch (PDOException $e) {
            // colonne créée au prochain chargement (mise à niveau automatique)
        }
    }

    // La consultation remonte en tête des listes (« mis à jour »).
    $db->prepare("UPDATE consultations SET updated_at = NOW() WHERE id = ? AND user_id = ?")->execute([$consultId, $userId]);

    return ['mode' => $mode, 'consentement_at' => $consentAt, 'consentement_detail' => $consentDetail,
            'phase' => $phase, 'debut_at' => $debut, 'notes' => $notes, 'reperes' => $reperes, 'fiches_retenues' => $fiches, 'ressources_retenues' => $ressources];
}

/** Fiches suggérées d'après la consultation (motif, fiche client) et les notes de séance. */
function consultBetaSuggestions(PDO $db, array $consultation): array
{
    [$texte, $liees] = phvBetaTexteConsultation($db, $consultation);
    $out = [];
    foreach (phvBetaSuggestFiches($texte, $liees) as $s) {
        $out[] = ['nom' => $s['fiche']['nom'], 'systeme' => (string)($s['fiche']['systeme'] ?? ''),
                  'pourquoi' => $s['score'] >= 100 ? 'Reliée au motif' : 'Repéré : ' . implode(', ', $s['mots'])];
    }
    return $out;
}

/** Ids des consultations menées en mode bêta (pour les liens « Continuer » des listes). */
function consultBetaIds(PDO $db, int $userId): array
{
    try {
        $st = $db->prepare("SELECT consultation_id FROM consultation_beta WHERE user_id = ?");
        $st->execute([$userId]);
        return array_fill_keys(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)), true);
    } catch (PDOException $e) {
        return []; // table pas encore créée
    }
}

/** Découpe un conseil de fiche en lignes (même règle que le bouton « Insérer ses conseils » du PHV bêta). */
function consultBetaLignes(string $texte): array
{
    $lignes = preg_split('/(?<=[.;!?])\s+(?=[A-ZÀ-ÖØ-Þ0-9])/u', trim($texte)) ?: [];
    return array_values(array_filter(array_map(fn($l) => preg_replace('/[.;]$/u', '', trim($l)), $lignes), 'strlen'));
}

/**
 * Pré-remplit le PHV bêta avec les fiches retenues en séance : la fiche est
 * cochée et ses conseils sont ajoutés aux sections (sans doublon). Les fiches
 * déjà présentes dans le PHV bêta ne sont pas réinsérées : rien de ce que la
 * praticienne a déjà rédigé n'est modifié ni supprimé.
 * @return int nombre de fiches ajoutées
 */
function consultBetaPreremplirPhv(PDO $db, int $consultId, int $userId, array $fichesRetenues): int
{
    $contenu = phvBetaContenu($db, $consultId);
    $parNom = [];
    foreach (getFichesPathologies() as $f) {
        $parNom[$f['nom']] = $f;
    }
    $ajoutees = 0;
    foreach ($fichesRetenues as $nom) {
        if (!isset($parNom[$nom]) || in_array($nom, $contenu['fiches'], true)) {
            continue;
        }
        foreach (phvBetaFicheMap() as $champ => $sec) {
            $existantes = array_map('trim', explode("\n", (string)$contenu['sections'][$sec]));
            $nouvelles = array_diff(consultBetaLignes((string)($parNom[$nom][$champ] ?? '')), $existantes);
            if ($nouvelles) {
                $contenu['sections'][$sec] = trim(trim((string)$contenu['sections'][$sec]) . "\n" . implode("\n", $nouvelles));
            }
        }
        $contenu['fiches'][] = $nom;
        $ajoutees++;
    }
    if ($ajoutees === 0 && !$contenu['nouveau']) {
        return 0;
    }
    phvBetaEnregistrer($db, $consultId, $userId, ['sections' => $contenu['sections'], 'produits' => array_values($contenu['produits']), 'fiches' => array_values($contenu['fiches'])]);
    return $ajoutees;
}

/**
 * Synthèse d'ouverture : ce qui s'est passé depuis la séance précédente de la
 * cliente (motif, objectifs et conseils du PHV, moments clés, réponses de suivi).
 * Sans IA : simple rassemblement des données déjà saisies. null si première séance.
 */
function consultBetaPrecedente(PDO $db, int $userId, array $consultation): ?array
{
    $st = $db->prepare("SELECT id, date_consultation, motif FROM consultations
        WHERE user_id = ? AND client_id = ? AND id <> ? AND (date_consultation < ? OR (date_consultation = ? AND id < ?))
        ORDER BY date_consultation DESC, id DESC LIMIT 1");
    $d = $consultation['date_consultation'];
    $st->execute([$userId, (int)$consultation['client_id'], (int)$consultation['id'], $d, $d, (int)$consultation['id']]);
    $prec = $st->fetch();
    if (!$prec) {
        return null;
    }
    $pid = (int)$prec['id'];
    $out = ['date' => substr((string)$prec['date_consultation'], 0, 10), 'motif' => (string)$prec['motif'],
            'objectifs' => [], 'conseils' => [], 'cles' => [], 'fiches' => [], 'suivis' => [], 'accord' => false, 'id' => $pid, 'phv' => false];
    try {
        $st = $db->prepare("SELECT contenu FROM phv_beta WHERE consultation_id = ? AND user_id = ?");
        $st->execute([$pid, $userId]);
        if ($c = json_decode((string)$st->fetchColumn(), true)) {
            $lignes = fn($t) => array_values(array_filter(array_map(fn($l) => mb_strimwidth(ltrim(trim($l), "-•* \t"), 0, 160, '…'), preg_split('/\R/u', (string)$t)), 'strlen'));
            $out['phv'] = true;
            $out['objectifs'] = array_slice($lignes($c['sections']['objectifs'] ?? ''), 0, 6);
            foreach (['rappels', 'activite', 'stress', 'routine_soir', 'autres'] as $k) {
                $out['conseils'] = array_merge($out['conseils'], array_slice($lignes($c['sections'][$k] ?? ''), 0, 2));
            }
            $out['conseils'] = array_slice($out['conseils'], 0, 8);
            $out['fiches'] = array_values((array)($c['fiches'] ?? []));
        }
        $s = consultBetaCharger($db, $pid, $userId);
        $out['accord'] = $s['consentement_at'] !== null;
        foreach ($s['notes'] as $n) {
            if (!empty($n['cle'])) {
                $out['cles'][] = mb_strimwidth($n['texte'], 0, 160, '…');
            }
        }
        $out['cles'] = array_slice($out['cles'], 0, 6);
        $st = $db->prepare("SELECT jour, reponses, rempli_at FROM questionnaires_cliente WHERE consultation_id = ? AND user_id = ? AND type = 'suivi' AND reponses IS NOT NULL ORDER BY jour");
        $st->execute([$pid, $userId]);
        foreach ($st->fetchAll() as $q) {
            $out['suivis'][] = ['jour' => (int)$q['jour'], 'reponses' => json_decode($q['reponses'], true) ?: []];
        }
    } catch (PDOException $e) {
        // tables pas encore créées : on garde ce qu'on a
    }
    return $out;
}

/** Séances préparées à l'avance (rappel, lien de visio) et pas encore commencées : [id => true, ou « annulee » si son rendez-vous l'est]. */
function consultBetaAVenir(PDO $db, int $userId): array
{
    try {
        $st = $db->prepare("SELECT c.id, (SELECT COUNT(*) > 0 AND SUM(r.statut <> 'annule') = 0 FROM rendez_vous r WHERE r.consultation_id = c.id)
            FROM consultations c JOIN consultation_beta b ON b.consultation_id = c.id
            WHERE c.user_id = ? AND c.statut = 'en_cours' AND c.date_consultation >= CURDATE() AND b.debut_at IS NULL AND COALESCE(JSON_LENGTH(b.notes), 0) = 0");
        $st->execute([$userId]);
        return array_map(static fn($annulee) => $annulee ? 'annulee' : true, $st->fetchAll(PDO::FETCH_KEY_PAIR));
    } catch (PDOException $e) {
        return [];
    }
}

/** Statut à afficher : [libellé, classe du badge, texte du bouton]. */
function consultStatut(string $statut, bool|string $aVenir = false): array
{
    return match (true) {
        $aVenir === 'annulee' => ['Annulée', 'badge-secondary', 'Voir'],
        (bool)$aVenir => ['Prévue', 'badge-info', 'Préparer'],
        $statut === 'terminee' => ['Terminée', 'badge-success', 'Voir'],
        $statut === 'phv' => ['PHV à envoyer', 'badge-sage', 'Continuer le PHV'],
        $statut === 'synthese' => ['Synthèse', 'badge-info', 'Continuer'],
        $statut === 'questionnaire' => ['Questionnaire', 'badge-warning', 'Continuer'],
        default => ['En cours', 'badge-warning', 'Continuer'],
    };
}
