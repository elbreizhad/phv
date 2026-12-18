<?php
/**
 * IA (Claude, pack Premium) pour la consultation bêta :
 *  - pendant la séance : 2 ou 3 questions à poser ;
 *  - à la fin : brouillon du PHV bêta, à relire et valider par la praticienne.
 *
 * Règles appliquées ici, côté serveur :
 *  - données pseudonymisées : ni nom ni prénom (remplacés dans les notes),
 *    seulement l'âge et la profession ;
 *  - accord de la cliente obligatoire (horodaté sur l'écran de séance) ;
 *  - aucun diagnostic (consigne donnée au modèle) ;
 *  - produits : uniquement ceux du catalogue du praticien (identifiants
 *    inconnus supprimés après la réponse) ;
 *  - le brouillon est marqué « à vérifier » jusqu'à validation.
 *
 * Clé API : fichier config/ia.php sur le serveur (jamais dans Git) :
 *   <?php define('ANTHROPIC_API_KEY', 'sk-ant-...');
 */
require_once __DIR__ . '/consultation-beta.php';

const IA_MODELE = 'claude-opus-5-5';

function syncIaSchema(PDO $db): array
{
    $log = [];
    $cols = $db->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('ia_premium', $cols, true)) {
        $db->exec("ALTER TABLE users ADD COLUMN ia_premium TINYINT(1) NOT NULL DEFAULT 0");
        $log[] = 'users.ia_premium ajoutée (accès IA Premium)';
    }
    $db->exec("CREATE TABLE IF NOT EXISTS ia_journal (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        consultation_id INT NULL,
        usage_type VARCHAR(30) NOT NULL,
        modele VARCHAR(60) NOT NULL,
        tokens_entree INT NOT NULL DEFAULT 0,
        tokens_sortie INT NOT NULL DEFAULT 0,
        statut VARCHAR(30) NOT NULL DEFAULT 'ok',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (user_id, created_at),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $log[] = 'Table du journal IA vérifiée (ia_journal).';
    return $log;
}

/** Clé API lue dans config/ia.php (absente = IA désactivée). */
function iaCle(): ?string
{
    $fichier = __DIR__ . '/../config/ia.php';
    if (!defined('ANTHROPIC_API_KEY') && is_file($fichier)) {
        require_once $fichier;
    }
    $cle = defined('ANTHROPIC_API_KEY') ? trim((string)ANTHROPIC_API_KEY) : '';
    return $cle !== '' ? $cle : null;
}

/** Le praticien a-t-il accès à l'IA ? (clé configurée + Premium, ou administrateur) */
function iaAcces(int $userId): bool
{
    if (iaCle() === null || PHP_VERSION_ID < 80100) {
        return false;
    }
    if (isAdmin()) {
        return true;
    }
    try {
        $st = getDB()->prepare("SELECT ia_premium FROM users WHERE id = ?");
        $st->execute([$userId]);
        return (int)$st->fetchColumn() === 1;
    } catch (PDOException $e) {
        return false; // colonne pas encore créée
    }
}

/** Pourquoi l'IA ne peut pas être utilisée pour cette séance (null = elle peut). */
function iaRefusSeance(array $seance): ?string
{
    if (($seance['mode'] ?? '') === 'sans_ia') {
        return 'Séance en mode « Sans IA ».';
    }
    if (empty($seance['consentement_at'])) {
        return "L'accord de la cliente n'a pas été recueilli.";
    }
    return null;
}

/** Remplace les nom et prénom de la cliente (et e-mails, téléphones) avant envoi. */
function iaPseudonymiser(string $texte, array $consultation): string
{
    $texte = preg_replace('/[\w.+-]+@[\w-]+\.[\w.-]+/u', '[e-mail]', $texte);
    $texte = preg_replace('/(?:\+33\s?|0)[1-9](?:[\s.-]?\d{2}){4}/', '[téléphone]', $texte);
    $prenom = trim((string)($consultation['client_prenom'] ?? ''));
    $nom = trim((string)($consultation['client_nom'] ?? ''));
    // « Prénom Nom » / « Nom Prénom » d'abord, puis chacun seul
    $formes = array_filter([$prenom !== '' && $nom !== '' ? "$prenom $nom" : '', $prenom !== '' && $nom !== '' ? "$nom $prenom" : '', $prenom, $nom],
        fn($m) => mb_strlen($m) >= 2);
    foreach ($formes as $mot) {
        $motif = preg_replace('/\s+/', '\\s+', preg_quote($mot, '/'));
        $texte = preg_replace('/(?<![\p{L}])' . $motif . '(?![\p{L}])/iu', 'la cliente', $texte);
    }
    return $texte;
}

/** Contexte de la séance commun aux deux usages (pseudonymisé). */
function iaContexteSeance(array $consultation, array $seance): string
{
    $age = phvBetaAge($consultation['client_dob'] ?? null);
    $lignes = [
        'Cliente : ' . ($age !== null ? $age . ' ans' : 'âge non renseigné')
            . (!empty($consultation['client_profession']) ? ', ' . $consultation['client_profession'] : ''),
        'Type de séance : ' . (($consultation['type_seance'] ?? '') === 'suivi' ? 'suivi' : 'première consultation'),
        'Motif : ' . ($consultation['motif'] ?: 'non renseigné'),
        'Traitements (fiche client) : ' . (($consultation['client_traitements'] ?? '') ?: 'non renseignés'),
        'Antécédents (fiche client) : ' . (($consultation['client_antecedents'] ?? '') ?: 'non renseignés'),
        '',
        'Notes de séance (horodatées) :',
    ];
    $themes = consultBetaReperes();
    foreach ($seance['notes'] as $n) {
        $theme = isset($themes[$n['theme'] ?? '']) ? '[' . $themes[$n['theme']][0] . '] ' : '';
        $lignes[] = '- ' . substr((string)$n['t'], 11, 5) . ' ' . $theme . $n['texte'];
    }
    if (!$seance['notes']) {
        $lignes[] = '(aucune note pour l\'instant)';
    }
    // Alertes de sécurité détectées par les règles fixes
    $texte = consultBetaNormaliser(implode("\n", array_merge(
        array_column($seance['notes'], 'texte'),
        [(string)$consultation['motif'], (string)($consultation['client_traitements'] ?? ''), (string)($consultation['client_antecedents'] ?? '')]
    )));
    $alertes = [];
    foreach (consultBetaAlertes() as [$niveau, $titre, $conduite, $motif]) {
        if (preg_match('/' . str_replace('/', '\/', $motif) . '/u', $texte)) {
            $alertes[] = '- ' . ($niveau === 'medecin' ? 'ORIENTER VERS UN MÉDECIN' : 'VIGILANCE') . " — $titre : $conduite";
        }
    }
    if ($alertes) {
        $lignes[] = '';
        $lignes[] = 'Alertes de sécurité repérées (à respecter impérativement) :';
        $lignes = array_merge($lignes, $alertes);
    }
    return iaPseudonymiser(implode("\n", $lignes), $consultation);
}

const IA_REGLES = <<<TXT
Tu assistes une naturopathe certifiée pendant et après ses consultations, en France. Tu écris en français.
Règles impératives :
- Tu ne poses jamais de diagnostic et ne nommes jamais une maladie comme certaine ; tu restes dans l'hygiène de vie (alimentation, activité, sommeil, gestion du stress, routines).
- La naturopathie complète le suivi médical et ne le remplace jamais : aucun conseil d'arrêter ou de modifier un traitement.
- Si une alerte de sécurité est indiquée, tu la respectes : orientation médicale rappelée, aucune plante ni aucun complément concerné par une vigilance.
- Les données sont pseudonymisées : n'invente aucun nom.
- Tout ce que tu produis est un brouillon que la naturopathe relit et valide.
TXT;

/** Client SDK Anthropic (SDK embarqué dans lib/anthropic). */
function iaClient(): Anthropic\Client
{
    require_once __DIR__ . '/../lib/anthropic/vendor/autoload.php';
    return new Anthropic\Client(
        apiKey: iaCle(),
        requestOptions: ['transporter' => new GuzzleHttp\Client(['timeout' => 170, 'connect_timeout' => 15]), 'maxRetries' => 1],
    );
}

/**
 * Appel à Claude avec sortie JSON imposée par un schéma.
 * @return array données décodées
 * @throws RuntimeException message lisible par la praticienne
 */
function iaAppeler(int $userId, ?int $consultId, string $usage, string $consigne, array $schema, string $effort, int $maxTokens): array
{
    @set_time_limit(240);
    $statut = 'erreur';
    $entree = $sortie = 0;
    try {
        $message = iaClient()->beta->messages->create(
            model: IA_MODELE,
            maxTokens: $maxTokens,
            system: IA_REGLES,
            messages: [['role' => 'user', 'content' => $consigne]],
            thinking: ['type' => 'adaptive'],
            outputConfig: ['effort' => $effort, 'format' => ['type' => 'json_schema', 'schema' => $schema]],
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01'],
        );
        $entree = (int)$message->usage->inputTokens;
        $sortie = (int)$message->usage->outputTokens;
        if ($message->stopReason === 'refusal') {
            $statut = 'refus';
            throw new RuntimeException("L'IA a refusé cette demande. Rédigez ce passage vous-même.");
        }
        if ($message->stopReason === 'max_tokens') {
            $statut = 'tronque';
            throw new RuntimeException("La réponse de l'IA a été coupée (trop longue). Réessayez avec moins de fiches retenues.");
        }
        $json = null;
        foreach ($message->content as $bloc) {
            if ($bloc->type === 'text') {
                $json = json_decode($bloc->text, true);
                break;
            }
        }
        if (!is_array($json)) {
            throw new RuntimeException("Réponse de l'IA illisible. Réessayez.");
        }
        $statut = 'ok';
        return $json;
    } catch (Anthropic\Core\Exceptions\AuthenticationException | Anthropic\Core\Exceptions\PermissionDeniedException $e) {
        throw new RuntimeException("Clé API refusée : vérifiez config/ia.php sur le serveur.");
    } catch (Anthropic\Core\Exceptions\RateLimitException $e) {
        $statut = 'limite';
        throw new RuntimeException("Trop de demandes à l'IA en même temps : réessayez dans une minute.");
    } catch (Anthropic\Core\Exceptions\APIStatusException $e) {
        throw new RuntimeException("Service IA indisponible pour le moment (erreur " . $e->getCode() . "). Réessayez plus tard.");
    } catch (Anthropic\Core\Exceptions\APIConnectionException $e) {
        throw new RuntimeException("Impossible de joindre le service IA (connexion ou délai dépassé). Réessayez.");
    } finally {
        try {
            getDB()->prepare("INSERT INTO ia_journal (user_id, consultation_id, usage_type, modele, tokens_entree, tokens_sortie, statut) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([$userId, $consultId, $usage, IA_MODELE, $entree, $sortie, $statut]);
        } catch (PDOException $e) {
        }
    }
}

/** Pendant la séance : 2 ou 3 questions à poser. @return array [['question','repere','pourquoi'], …] */
function iaQuestions(int $userId, array $consultation, array $seance): array
{
    $reperes = consultBetaReperes();
    $manquants = [];
    foreach ($reperes as $k => [$label]) {
        if (empty($seance['reperes'][$k]['coche'])) {
            $manquants[] = "$k ($label)";
        }
    }
    $consigne = iaContexteSeance($consultation, $seance) . "\n\n"
        . 'Repères de l\'anamnèse pas encore abordés : ' . ($manquants ? implode(', ', $manquants) : 'aucun') . "\n\n"
        . "Propose 2 ou 3 questions, courtes et ouvertes, que la naturopathe peut poser maintenant à la cliente pour compléter l'anamnèse. "
        . "Priorité aux repères pas encore abordés qui ont un lien avec le motif, puis aux points des notes à préciser. "
        . "Formule-les comme la naturopathe les dirait (vouvoiement). Pour chacune, indique le repère concerné (sa clé) et, en une phrase, pourquoi la poser.";
    $schema = [
        'type' => 'object',
        'properties' => [
            'questions' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'question' => ['type' => 'string'],
                        'repere' => ['type' => 'string', 'enum' => array_keys($reperes)],
                        'pourquoi' => ['type' => 'string'],
                    ],
                    'required' => ['question', 'repere', 'pourquoi'],
                    'additionalProperties' => false,
                ],
            ],
        ],
        'required' => ['questions'],
        'additionalProperties' => false,
    ];
    $res = iaAppeler($userId, (int)$consultation['id'], 'questions', $consigne, $schema, 'low', 8000);
    $out = [];
    foreach (array_slice((array)($res['questions'] ?? []), 0, 3) as $q) {
        if (!empty($q['question'])) {
            $out[] = ['question' => (string)$q['question'], 'repere' => isset($reperes[$q['repere'] ?? '']) ? $q['repere'] : '',
                      'pourquoi' => (string)($q['pourquoi'] ?? '')];
        }
    }
    return $out;
}

/**
 * À la fin : brouillon du PHV bêta d'après les notes et les fiches retenues.
 * @return array contenu au format phv_beta (sections, produits, fiches, ia)
 */
function iaBrouillonPhv(PDO $db, int $userId, array $consultation, array $seance): array
{
    $sections = phvBetaSections();
    $champs = ['description' => 'Description', 'conseils_alimentation' => 'Conseils alimentation', 'aliments_eviter' => 'Aliments à éviter',
        'aliments_privilegier' => 'Aliments à privilégier', 'conseils_activite' => 'Activité', 'conseils_stress' => 'Stress',
        'conseils_routine' => 'Routine', 'complements' => 'Compléments', 'phytotherapie' => 'Phytothérapie', 'aromatherapie' => 'Aromathérapie', 'notes' => 'Notes'];
    $fichesTxt = [];
    foreach (getFichesPathologies() as $f) {
        if (in_array($f['nom'], $seance['fiches_retenues'], true)) {
            $bloc = ['### ' . $f['nom']];
            foreach ($champs as $c => $l) {
                if (!empty($f[$c])) {
                    $bloc[] = "$l : " . $f[$c];
                }
            }
            $fichesTxt[] = implode("\n", $bloc);
        }
    }

    // Catalogue du praticien : seule source de produits autorisée
    $catalogue = [];
    $st = $db->prepare("SELECT id, nom, laboratoire, categorie, posologie, duree, fiches FROM produits WHERE user_id = ? AND actif = 1 ORDER BY categorie, nom");
    $st->execute([$userId]);
    foreach ($st->fetchAll() as $p) {
        $catalogue[(int)$p['id']] = $p;
    }
    $catTxt = [];
    foreach ($catalogue as $id => $p) {
        $liees = $p['fiches'] ? implode(', ', json_decode($p['fiches'], true) ?: []) : '';
        $catTxt[] = "- id $id : {$p['nom']}" . ($p['laboratoire'] ? " ({$p['laboratoire']})" : '') . " [{$p['categorie']}]"
            . ($p['posologie'] ? " ; posologie habituelle : {$p['posologie']}" : '') . ($p['duree'] ? " ; durée : {$p['duree']}" : '')
            . ($liees ? " ; fiches liées : $liees" : '');
    }

    $descSections = [];
    foreach ($sections as $k => [$titre, $sous, $aide]) {
        $descSections[] = "- $k : $titre" . ($sous ? " — $sous" : '') . ($aide ? " ($aide)" : '');
    }

    $consigne = iaContexteSeance($consultation, $seance) . "\n\n"
        . "Fiches pathologies retenues par la naturopathe (base de travail) :\n" . ($fichesTxt ? implode("\n\n", $fichesTxt) : '(aucune)') . "\n\n"
        . "Catalogue de produits de la naturopathe (les SEULS produits que tu peux proposer, par leur id) :\n" . ($catTxt ? implode("\n", $catTxt) : '(catalogue vide : ne propose aucun produit)') . "\n\n"
        . "Sections du programme d'hygiène de vie (PHV) :\n" . implode("\n", $descSections) . "\n\n"
        . "Rédige le brouillon du PHV de cette cliente, à partir des notes de séance et des fiches retenues, adapté à sa situation (pas une copie des fiches). "
        . "Chaque section est une liste de lignes courtes (une ligne = une puce), adressées à la cliente en la vouvoyant, concrètes et réalistes ; une section peut rester vide. "
        . "Les menus types sont des exemples de repas. "
        . "Produits : 0 à 5 produits du catalogue, choisis pour le motif et compatibles avec les alertes ; reprends ou adapte la posologie habituelle ; si rien ne convient, aucun produit. "
        . "Dans points_a_verifier, liste ce que la naturopathe doit vérifier avant de remettre le document (interactions, informations manquantes, choix incertains).";

    $propsSections = [];
    foreach (array_keys($sections) as $k) {
        $propsSections[$k] = ['type' => 'array', 'items' => ['type' => 'string']];
    }
    $schema = [
        'type' => 'object',
        'properties' => [
            'sections' => ['type' => 'object', 'properties' => $propsSections, 'required' => array_keys($sections), 'additionalProperties' => false],
            'produits' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => ['id' => ['type' => 'integer'], 'posologie' => ['type' => 'string'], 'remarques' => ['type' => 'string']],
                    'required' => ['id', 'posologie', 'remarques'],
                    'additionalProperties' => false,
                ],
            ],
            'points_a_verifier' => ['type' => 'array', 'items' => ['type' => 'string']],
        ],
        'required' => ['sections', 'produits', 'points_a_verifier'],
        'additionalProperties' => false,
    ];

    $res = iaAppeler($userId, (int)$consultation['id'], 'brouillon_phv', $consigne, $schema, 'medium', 16000);

    $out = ['sections' => [], 'produits' => [], 'fiches' => array_values($seance['fiches_retenues'])];
    foreach (array_keys($sections) as $k) {
        $lignes = array_filter(array_map(fn($l) => trim(str_replace(["\r", "\n"], ' ', (string)$l)), (array)($res['sections'][$k] ?? [])), 'strlen');
        $out['sections'][$k] = mb_substr(implode("\n", $lignes), 0, 20000);
    }
    // Identifiants inconnus (hors catalogue du praticien) supprimés
    $retires = 0;
    foreach ((array)($res['produits'] ?? []) as $p) {
        $id = (int)($p['id'] ?? 0);
        if (!isset($catalogue[$id]) || in_array($id, array_column($out['produits'], 'id'), true)) {
            $retires++;
            continue;
        }
        $out['produits'][] = ['id' => $id, 'posologie' => mb_substr(trim((string)($p['posologie'] ?? '')), 0, 500),
                              'remarques' => mb_substr(trim((string)($p['remarques'] ?? '')), 0, 500)];
    }
    $points = array_values(array_filter(array_map(fn($s) => mb_substr(trim((string)$s), 0, 500), (array)($res['points_a_verifier'] ?? [])), 'strlen'));
    if ($retires) {
        $points[] = "$retires produit(s) proposé(s) hors de votre catalogue ont été retirés.";
    }
    $out['ia'] = ['genere_at' => date('Y-m-d H:i:s'), 'modele' => IA_MODELE, 'a_verifier' => true, 'points' => $points];
    return $out;
}
