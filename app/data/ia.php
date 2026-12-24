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
 * Réglages (clé API, activation, plafonds) : Administration > IA, enregistrés
 * dans config/ia.php sur le serveur (jamais dans Git, jamais servi par le web).
 */
require_once __DIR__ . '/consultation-beta.php';
require_once __DIR__ . '/ia-quota.php';

/**
 * Modèles proposés dans Administration > IA, choisis séparément pour les
 * questions et pour le brouillon du PHV.
 * id => [libellé, prix entrée, prix sortie ($ par million de tokens, réflexion
 * comprise dans la sortie), repli automatique côté Anthropic en cas de refus, description]
 * (Haiku 5.5 : tarif valable jusqu'à 100 000 tokens par demande, bien au-delà de nos usages.)
 */
function iaModeles(): array
{
    return [
        'claude-opus-5-6'   => ['Claude Opus 5.6', 4.0, 20.0, true, "Nouvelle version d'Opus, même tarif. Demande une conservation de 30 jours chez Anthropic : vérifiez votre information RGPD avant de le choisir."],
        'claude-sonnet-5-6' => ['Claude Sonnet 5.6', 2.0, 10.0, true, "Nouvelle version de Sonnet, même tarif. À essayer sur un brouillon de PHV avant de l'adopter."],
        'claude-opus-5-5'   => ['Claude Opus 5.5', 4.0, 20.0, true, "Le plus fin et le plus prudent ; le plus lent et le plus cher."],
        'claude-sonnet-5-5' => ['Claude Sonnet 5.5', 2.0, 10.0, true, "Très proche d'Opus pour la rédaction, deux fois moins cher."],
        'claude-haiku-5-5'  => ['Claude Haiku 5.5', 0.10, 0.50, false, "Très rapide et presque gratuit, moins fin : idéal pour les questions en séance."],
    ];
}

/** Modèle réglé pour un usage ('questions' ou 'brouillon_phv'). */
function iaModele(string $usage): string
{
    // la synthèse d'ouverture est une petite tâche : même modèle (économique) que les questions
    return iaConfig()[['questions' => 'modele_questions', 'synthese' => 'modele_questions', 'biblio_question' => 'modele_questions', 'correction' => 'modele_corrections', 'import_fiche' => 'modele_import', 'import_fiche_long' => 'modele_import_long'][$usage] ?? 'modele_brouillon'];
}

/** Libellé lisible d'un identifiant de modèle. */
function iaModeleNom(string $id): string
{
    return iaModeles()[$id][0] ?? $id;
}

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

/** Réglages par défaut (modifiables dans Administration > IA). */
function iaReglagesDefaut(): array
{
    return ['cle' => '', 'active' => true, 'plafond_brouillons' => 0, 'plafond_questions' => 0,
            // Crédits IA compris chaque mois (0 = illimité) et barème en crédits
            'credits_mois' => IA_CREDITS_MOIS_DEFAUT, 'credits_mois_pro' => IA_CREDITS_MOIS_PRO_DEFAUT,
            'cout_seance' => 10, 'cout_biblio_question' => 1, 'cout_biblio_phv' => 3, 'cout_langage_simple' => 1, 'cout_reservation' => 2, 'import_pages_par_credit' => 2,
            // Crédits achetés en plus (euros TTC) : prix d'un crédit à l'unité, minimum par achat, et un pack
            'credit_prix_eur' => 0.2, 'credit_min_achat' => 10, 'credit_pack_credits' => 100, 'credit_pack_eur' => 15, 'taux_eur' => 0.92,
            // Anciens réglages en séances (lus seulement pour la conversion)
            'seances_mois' => 0, 'seances_mois_pro' => 0, 'credit_unite_eur' => 0, 'credit_pack_nb' => 0,
            // Mix conseillé : Haiku (rapide, quasi gratuit) en séance, Sonnet pour rédiger
            'modele_questions' => 'claude-haiku-5-5', 'modele_brouillon' => 'claude-sonnet-5-5',
            'modele_corrections' => 'claude-haiku-5-5',
            // Import de fiches PDF : Haiku pour les documents courts, Sonnet au-delà du seuil
            'modele_import' => 'claude-haiku-5-5', 'modele_import_long' => 'claude-sonnet-5-5', 'import_seuil_pages' => 15,
            // Transcription : navigateur (gratuit) ou Mistral Voxtral (serveur)
            'transcription' => 'navigateur', 'cle_mistral' => '', 'modele_transcription' => 'voxtral-mini-transcribe-3', 'plafond_minutes' => 0];
}

/**
 * Réglages lus dans config/ia.php (hors du web, jamais dans Git).
 * Deux formats acceptés : « return [...] » (écrit par l'admin) ou l'ancien
 * « define('ANTHROPIC_API_KEY', ...) ».
 */
function iaConfig(bool $relire = false): array
{
    static $cache = null;
    if ($cache !== null && !$relire) {
        return $cache;
    }
    $cfg = iaReglagesDefaut();
    $fichier = __DIR__ . '/../config/ia.php';
    if (is_file($fichier)) {
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($fichier, true);
        }
        $lu = defined('ANTHROPIC_API_KEY') ? null : (static fn() => include $fichier)();
        if (is_array($lu)) {
            $cfg = array_merge($cfg, array_intersect_key($lu, $cfg));
        } elseif (defined('ANTHROPIC_API_KEY')) {
            $cfg['cle'] = (string)ANTHROPIC_API_KEY;
        }
    }
    $cfg['cle'] = trim((string)$cfg['cle']);
    $cfg['active'] = (bool)$cfg['active'];
    $cfg['plafond_brouillons'] = max(0, (int)$cfg['plafond_brouillons']);
    $cfg['plafond_questions'] = max(0, (int)$cfg['plafond_questions']);
    $cfg['plafond_minutes'] = max(0, (int)$cfg['plafond_minutes']);
    // Conversion des anciens réglages en séances (avant le passage aux crédits)
    if (is_array($lu ?? null)) {
        $parSeance = IA_CREDITS_PAR_SEANCE;
        if (!isset($lu['credits_mois']) && isset($lu['seances_mois'])) {
            $cfg['credits_mois'] = (int)$lu['seances_mois'] * $parSeance;
        }
        if (!isset($lu['credits_mois_pro']) && isset($lu['seances_mois_pro'])) {
            $cfg['credits_mois_pro'] = (int)$lu['seances_mois_pro'] * $parSeance;
        }
        if (!isset($lu['credit_prix_eur']) && (float)($lu['credit_unite_eur'] ?? 0) > 0) {
            $cfg['credit_prix_eur'] = round((float)$lu['credit_unite_eur'] / $parSeance, 2);
        }
        if (!isset($lu['credit_pack_credits']) && isset($lu['credit_pack_nb'])) {
            $cfg['credit_pack_credits'] = (int)$lu['credit_pack_nb'] * $parSeance;
        }
    }
    unset($cfg['seances_mois'], $cfg['seances_mois_pro'], $cfg['credit_unite_eur'], $cfg['credit_pack_nb']);
    foreach (['credits_mois', 'credits_mois_pro', 'cout_seance', 'cout_biblio_question', 'cout_biblio_phv', 'cout_langage_simple', 'cout_reservation', 'credit_min_achat', 'credit_pack_credits'] as $k) {
        $cfg[$k] = max(0, (int)$cfg[$k]);
    }
    $cfg['import_pages_par_credit'] = max(1, (int)$cfg['import_pages_par_credit']);
    $cfg['credit_prix_eur'] = max(0, round((float)$cfg['credit_prix_eur'], 2));
    $cfg['credit_pack_eur'] = max(0, round((float)$cfg['credit_pack_eur'], 2));
    $cfg['cle_mistral'] = trim((string)$cfg['cle_mistral']);
    $cfg['transcription'] = $cfg['transcription'] === 'voxtral' ? 'voxtral' : 'navigateur';
    if (!preg_match('/^voxtral-[a-z0-9-]{3,60}$/', (string)$cfg['modele_transcription'])) {
        $cfg['modele_transcription'] = iaReglagesDefaut()['modele_transcription'];
    }
    $cfg['taux_eur'] = (float)$cfg['taux_eur'] > 0 ? (float)$cfg['taux_eur'] : 0.92;
    $cfg['import_seuil_pages'] = max(1, (int)$cfg['import_seuil_pages']);
    foreach (['modele_questions', 'modele_brouillon', 'modele_corrections', 'modele_import', 'modele_import_long'] as $k) {
        if (!isset(iaModeles()[$cfg[$k]])) {
            $cfg[$k] = iaReglagesDefaut()[$k];
        }
    }
    return $cache = $cfg;
}

/** Enregistre les réglages dans config/ia.php. @throws RuntimeException */
function iaEnregistrerConfig(array $cfg): void
{
    $cfg = array_merge(iaReglagesDefaut(), array_intersect_key($cfg, iaReglagesDefaut()));
    unset($cfg['seances_mois'], $cfg['seances_mois_pro'], $cfg['credit_unite_eur'], $cfg['credit_pack_nb']);
    $dossier = __DIR__ . '/../config';
    $fichier = $dossier . '/ia.php';
    $contenu = "<?php\n// Réglages de l'IA (Administration > IA). Ne jamais mettre ce fichier dans Git.\nreturn " . var_export($cfg, true) . ";\n";
    $tmp = $dossier . '/ia.php.tmp' . bin2hex(random_bytes(4));
    if (!is_writable($dossier) || file_put_contents($tmp, $contenu, LOCK_EX) === false || !rename($tmp, $fichier)) {
        @unlink($tmp);
        throw new RuntimeException("Impossible d'écrire config/ia.php sur le serveur (droits du dossier config/).");
    }
    @chmod($fichier, 0640);
    iaConfig(true);
}

/** Clé API (null = IA non configurée). */
function iaCle(): ?string
{
    $cle = iaConfig()['cle'];
    return $cle !== '' ? $cle : null;
}

/** Clé masquée pour l'affichage (…abcd). */
function iaCleMasquee(): string
{
    $cle = iaCle();
    return $cle === null ? '' : substr($cle, 0, 7) . '…' . substr($cle, -4);
}

/** Le praticien a-t-il accès à l'IA ? (clé configurée, IA activée, Premium ou administrateur) */
function iaAcces(int $userId): bool
{
    if (iaCle() === null || !iaConfig()['active'] || PHP_VERSION_ID < 80100) {
        return false;
    }
    return iaPremium($userId);
}

/**
 * Brouillon du PHV par l'IA : formules Pro et Premium (payé en crédits IA).
 * Les autres outils IA (questions, relecture, synthèse, import PDF) restent Premium.
 */
function iaAccesBrouillon(int $userId): bool
{
    if (iaCle() === null || !iaConfig()['active'] || PHP_VERSION_ID < 80100) {
        return false;
    }
    require_once __DIR__ . '/formules.php';
    return formuleAuMoins($userId, 'pro');
}

/** Administrateur, ou praticien avec l'accès IA Premium. */
function iaPremium(int $userId): bool
{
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

/** Utilisations réussies ce mois-ci, par type. */
function iaUtilisationsMois(int $userId, string $usage): int
{
    try {
        $st = getDB()->prepare("SELECT COUNT(*) FROM ia_journal WHERE user_id = ? AND usage_type = ? AND statut = 'ok' AND created_at >= ?");
        $st->execute([$userId, $usage, date('Y-m-01 00:00:00')]);
        return (int)$st->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}

/** Vérifie le plafond mensuel du praticien (les administrateurs n'en ont pas). @throws RuntimeException */
function iaVerifierPlafond(int $userId, string $usage): void
{
    if (isAdmin()) {
        return;
    }
    $plafond = ['brouillon_phv' => iaConfig()['plafond_brouillons'], 'questions' => iaConfig()['plafond_questions']][$usage] ?? 0;
    if ($plafond > 0 && iaUtilisationsMois($userId, $usage) >= $plafond) {
        throw new RuntimeException('Plafond mensuel atteint (' . $plafond . ($usage === 'brouillon_phv' ? ' brouillons' : ' suggestions de questions')
            . ' par mois). Il se renouvelle le 1er du mois ; contactez l\'administrateur pour l\'augmenter.');
    }
}

/** Coût estimé en dollars. */
function iaCout(int $entree, int $sortie, string $modele): float
{
    // transcription : $entree = secondes d'audio
    if (strpos($modele, 'voxtral') === 0) {
        $prix = function_exists('voxModeles') ? (voxModeles()[$modele][1] ?? 0.004) : 0.004;
        return $entree / 60 * $prix;
    }
    // modèle inconnu (ancien, ou repli d'Anthropic) : tarif Opus, le plus prudent
    [, $prixEntree, $prixSortie] = iaModeles()[$modele] ?? iaModeles()['claude-opus-5-5'];
    return $entree / 1e6 * $prixEntree + $sortie / 1e6 * $prixSortie;
}

/** Pourquoi l'IA ne peut pas être utilisée pour cette séance (null = elle peut). */
function iaRefusSeance(array $seance): ?string
{
    if (($seance['mode'] ?? '') === 'sans_ia') {
        return 'Séance en mode « Sans IA ».';
    }
    if (empty($seance['consentement_at'])) {
        return "L'accord du client n'a pas été recueilli.";
    }
    return null;
}

/** Remplace les nom et prénom de la cliente (et e-mails, téléphones) avant envoi. */
function iaPseudonymiser(string $texte, array $consultation): string
{
    $texte = preg_replace('/[\w.+-]+@[\w-]+\.[\w.-]+/u', '[e-mail]', $texte);
    $texte = preg_replace('/(?:(?:\+|\b00)33[\s.-]?(?:\(0\)[\s.-]?)?|\b0)[1-9](?:[\s.-]?\d{2}){4}/u', '[téléphone]', $texte);
    $prenom = trim((string)($consultation['client_prenom'] ?? ''));
    $nom = trim((string)($consultation['client_nom'] ?? ''));
    // « Prénom Nom » / « Nom Prénom » d'abord, puis chacun seul
    $formes = array_filter([$prenom !== '' && $nom !== '' ? "$prenom $nom" : '', $prenom !== '' && $nom !== '' ? "$nom $prenom" : '', $prenom, $nom],
        fn($m) => mb_strlen($m) >= 2);
    // Nom composé cité en partie (« Mme Durand » pour « Durand-Martin »)
    foreach ([$prenom, $nom] as $entier) {
        $morceaux = preg_split('/[\s-]+/u', $entier) ?: [];
        if (count($morceaux) > 1) {
            foreach ($morceaux as $m) {
                if (mb_strlen($m) >= 3 && !in_array(mb_strtolower($m), ['des', 'del', 'les', 'van', 'von', 'der', 'den', 'ben', 'bin', 'dos', 'saint', 'sainte'], true)) {
                    $formes[] = $m;
                }
            }
        }
    }
    foreach ($formes as $mot) {
        $texte = preg_replace('/(?<![\p{L}])' . iaMotifNom($mot) . '(?![\p{L}])/iu', 'le client', $texte) ?? $texte;
    }
    // Adresse de la fiche recopiée dans une note : ligne par ligne (« 12 rue des Lilas », « 35000 Rennes »)
    foreach (preg_split('/[\r\n,;]+/', (string)($consultation['client_adresse'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $bout) {
        if (mb_strlen($bout = trim($bout)) >= 6 && preg_match('/\d/', $bout)) {
            $texte = preg_replace('/(?<![\p{L}\d])' . iaMotifNom($bout) . '(?![\p{L}\d])/iu', '[adresse]', $texte) ?? $texte;
        }
    }
    return $texte;
}

/** Lettres d'un nom, avec ou sans accents : « Leroy » pour « Léroy », et l'inverse. */
function iaMotifNom(string $mot): string
{
    static $variantes = ['a' => 'aàáâãäå', 'c' => 'cç', 'e' => 'eèéêë', 'i' => 'iìíîï', 'n' => 'nñ', 'o' => 'oòóôõö', 'u' => 'uùúûü', 'y' => 'yýÿ'];
    $motif = '';
    foreach (mb_str_split(preg_replace('/[\s-]+/u', ' ', mb_strtolower($mot))) as $l) {
        if ($l === ' ') {
            $motif .= '[\s-]+';
        } elseif (in_array($l, ["'", '’'], true)) {
            $motif .= "['’\s]?";
        } else {
            $base = array_filter($variantes, fn($v) => mb_strpos($v, $l) !== false);
            $motif .= $base ? '[' . reset($base) . ']' : preg_quote($l, '/');
        }
    }
    return $motif;
}

/** Mots des allergies de la fiche que l'on retrouve dans le programme (« arachide », « camomille »…). */
function iaAllergiesCitees(string $programme, string $allergies): array
{
    require_once __DIR__ . '/matiere-medicale.php';
    $lignes = mmSansAccents(implode("\n", array_map('precautionSansExclus', explode("\n", $programme))));
    $neutres = ['allergie', 'allergies', 'allergique', 'intolerance', 'intolerances', 'intolerant', 'intolerante', 'aucune', 'aucun', 'connue', 'connues', 'connu',
        'neant', 'saisonniere', 'saisonnieres', 'severe', 'legere', 'forte', 'suspectee', 'avec', 'sans', 'dans', 'depuis', 'fruit', 'fruits', 'produit', 'produits',
        'aliment', 'aliments', 'alimentaire', 'alimentaires', 'huile', 'huiles', 'plante', 'plantes', 'type', 'reaction', 'enfance', 'cutanee', 'peau', 'signale', 'signalee'];
    $trouves = [];
    foreach (preg_split('/[^\p{L}]+/u', $allergies, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $mot) {
        $m = rtrim(mmSansAccents($mot), 'sx');
        if (mb_strlen($m) < 4 || in_array(mmSansAccents($mot), $neutres, true)) {
            continue;
        }
        if (preg_match('/\b' . preg_quote($m, '/') . '[sx]?\b/', $lignes)) {
            $trouves[$m] = mb_strtolower($mot);
        }
    }
    return array_values($trouves);
}

/** Contexte de la séance commun aux deux usages (pseudonymisé). */
function iaContexteSeance(array $consultation, array $seance, ?int $limiteOral = null): string
{
    // Transcription orale : pour les questions, seule la fin de séance compte (coût maîtrisé).
    $notes = $seance['notes'];
    if ($limiteOral !== null) {
        $total = 0;
        for ($i = count($notes) - 1; $i >= 0; $i--) {
            if (($notes[$i]['source'] ?? '') !== 'voix') {
                continue;
            }
            if ($total >= $limiteOral) {
                unset($notes[$i]);
                continue;
            }
            $total += mb_strlen($notes[$i]['texte']);
        }
        $notes = array_values($notes);
    }
    $oral = in_array('voix', array_column($notes, 'source'), true);
    $age = phvBetaAge($consultation['client_dob'] ?? null);
    $lignes = [
        'Client : ' . ($age !== null ? $age . ' ans' : 'âge non renseigné')
            . (!empty($consultation['client_profession']) ? ', ' . $consultation['client_profession'] : ''),
        'Type de séance : ' . (($consultation['type_seance'] ?? '') === 'suivi' ? 'suivi' : 'première consultation'),
        'Motif : ' . ($consultation['motif'] ?: 'non renseigné'),
        'Traitements (fiche client) : ' . (($consultation['client_traitements'] ?? '') ?: 'non renseignés'),
        'Antécédents (fiche client) : ' . (($consultation['client_antecedents'] ?? '') ?: 'non renseignés'),
        'Allergies (fiche client) : ' . (($consultation['client_allergies'] ?? '') ?: 'non renseignées'),
    ];
    if (!empty($consultation['client_grossesse'])) { $lignes[] = 'Grossesse en cours.'; }
    if (!empty($consultation['client_allaitement'])) { $lignes[] = 'Allaitement en cours.'; }
    $reprises = santeTexte($consultation['client_reprise'] ?? [], null, true);
    if ($reprises !== '') {
        $lignes[] = "Traitements et antécédents cités à une séance précédente ou dans un questionnaire (toujours à prendre en compte ; à faire confirmer) :\n- " . str_replace("\n", "\n- ", $reprises);
    }
    // Séance précédente : programme donné et réponses du client depuis
    $prec = !empty($consultation['id']) && !empty($consultation['user_id']) ? consultBetaPrecedente(getDB(), (int)$consultation['user_id'], $consultation) : null;
    if ($prec) {
        $lignes[] = '';
        $lignes[] = 'Séance précédente (le programme à écrire la prolonge : garder ce qui marche, adapter le reste) :';
        $lignes[] = implode("\n", iaTextePrecedente($prec));
    }
    $lignes[] = '';
    $lignes[] = 'Notes de séance (horodatées) :';
    if ($oral) {
        $lignes[] = '(Les lignes « oral » sont la transcription automatique de la séance. Qui parle (naturopathe ou cliente) est deviné automatiquement et peut être faux ; des mots peuvent être mal reconnus. Une question de la naturopathe n\'est pas une information sur le client : ne retiens que ce que le client dit ou confirme. Les autres lignes sont les notes tapées par la naturopathe.)';
    }
    if (array_filter(array_column($notes, 'cle'))) {
        $lignes[] = '(Les lignes marquées ★ sont des moments clés signalés par la naturopathe : elles sont prioritaires.)';
    }
    $themes = consultBetaReperes();
    foreach ($notes as $n) {
        $theme = isset($themes[$n['theme'] ?? '']) ? '[' . $themes[$n['theme']][0] . '] ' : '';
        $lignes[] = '- ' . (!empty($n['cle']) ? '★ ' : '') . substr((string)$n['t'], 11, 5) . ' ' . (($n['source'] ?? '') === 'voix' ? (($n['qui'] ?? '') === 'naturo' ? '(oral, naturopathe) ' : '(oral, cliente) ') : '') . $theme . $n['texte'];
    }
    if (!$notes) {
        $lignes[] = '(aucune note pour l\'instant)';
    }
    // Alertes de sécurité détectées par les règles fixes
    $texte = consultBetaNormaliser(implode("\n", array_merge(
        array_column(array_filter($seance['notes'], fn($n) => ($n['qui'] ?? '') !== 'naturo'), 'texte'),
        [(string)$consultation['motif'], (string)($consultation['client_sante'] ?? '')]
    )));
    $alertes = [];
    foreach (consultBetaAlertes() as [$niveau, $titre, $conduite, $motif]) {
        if (consultBetaCite($motif, $texte)) {
            $alertes[] = '- ' . ($niveau === 'medecin' ? 'ORIENTER VERS UN MÉDECIN' : 'VIGILANCE') . " — $titre : $conduite";
        }
    }
    foreach (interactionsTrouvees($texte) as $i) {
        $alertes[] = "- INTERACTION — {$i[1]} et {$i[3]} : {$i[5]} {$i[6]}";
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
function iaClient(?string $cle = null): Anthropic\Client
{
    require_once __DIR__ . '/../lib/anthropic/vendor/autoload.php';
    return new Anthropic\Client(
        apiKey: $cle ?? iaCle(),
        requestOptions: ['transporter' => new GuzzleHttp\Client(['timeout' => 170, 'connect_timeout' => 15]), 'maxRetries' => 0], // reprise décidée dans iaAppeler()
    );
}

/**
 * Teste la clé sans rien générer (lecture de la fiche du modèle : gratuit).
 * @return string message pour l'administrateur
 * @throws RuntimeException
 */
function iaTesterCle(string $cle): string
{
    if (PHP_VERSION_ID < 80100) {
        throw new RuntimeException('PHP ' . PHP_VERSION . ' sur le serveur : l\'IA demande PHP 8.1 ou plus (à changer dans le panneau de l\'hébergeur).');
    }
    try {
        $noms = [];
        foreach (array_unique([iaConfig()['modele_questions'], iaConfig()['modele_brouillon']]) as $id) {
            $noms[] = iaClient($cle)->models->retrieve($id)->displayName;
        }
        return 'Clé valide : ' . implode(' et ', $noms) . (count($noms) > 1 ? ' sont accessibles.' : ' est accessible.');
    } catch (Anthropic\Core\Exceptions\AuthenticationException | Anthropic\Core\Exceptions\PermissionDeniedException $e) {
        throw new RuntimeException('Clé refusée par Anthropic (invalide, révoquée ou sans accès à ce modèle).');
    } catch (Anthropic\Core\Exceptions\APIStatusException $e) {
        throw new RuntimeException('Réponse inattendue d\'Anthropic (erreur ' . $e->getCode() . ').');
    } catch (Anthropic\Core\Exceptions\APIConnectionException $e) {
        throw new RuntimeException('Impossible de joindre api.anthropic.com depuis le serveur.');
    }
}

/**
 * Appel à Claude avec sortie JSON imposée par un schéma. $utile dit si la réponse
 * contient vraiment quelque chose : sinon c'est un échec, et rien n'est débité.
 * @return array données décodées
 * @throws RuntimeException message lisible par la praticienne
 */
function iaAppeler(int $userId, ?int $consultId, string $usage, string $consigne, array $schema, string $effort, int $maxTokens, ?string &$modeleUtilise = null, array $documents = [], ?string $systeme = null, ?callable $utile = null): array
{
    iaVerifierPlafond($userId, $usage);
    iaSeancePossible(getDB(), $userId, $consultId);
    @set_time_limit(240);
    $statut = 'erreur';
    $entree = $sortie = 0;
    $modele = $modeleUtilise = iaModele($usage);
    $params = [
        'model' => $modele,
        'maxTokens' => $maxTokens,
        'system' => $systeme ?? IA_REGLES,
        // documents joints (PDF) avant la consigne
        'messages' => [['role' => 'user', 'content' => $documents ? array_merge($documents, [['type' => 'text', 'text' => $consigne]]) : $consigne]],
        'thinking' => ['type' => 'adaptive'],
        'outputConfig' => ['effort' => $effort, 'format' => ['type' => 'json_schema', 'schema' => $schema]],
    ];
    if (iaModeles()[$modele][3]) {
        // En cas de refus, Anthropic relance lui-même sur un modèle adapté
        $params['fallbacks'] = 'default';
        $params['betas'] = ['server-side-fallback-2026-07-01'];
    }
    try {
        $debut = microtime(true);
        try {
            $message = iaClient()->beta->messages->create(...$params);
        } catch (Anthropic\Core\Exceptions\APIStatusException $e) {
            // Service surchargé qui répond tout de suite : un second essai. Jamais après une longue attente.
            if (microtime(true) - $debut > 20 || !in_array((int)$e->status, [429, 500, 502, 503, 529], true)) {
                throw $e;
            }
            sleep(3);
            $message = iaClient()->beta->messages->create(...$params);
        }
        $modele = $modeleUtilise = (string)($message->model ?? $modele) ?: $modele;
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
        if ($utile && !$utile($json)) {
            $statut = 'vide';
            throw new RuntimeException("L'IA n'a rien proposé cette fois. Ajoutez des notes ou des fiches, puis réessayez : aucun crédit n'a été compté.");
        }
        $statut = 'ok';
        iaQuotaSeance(getDB(), $userId, $consultId);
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
                ->execute([$userId, $consultId, $usage, $modele, $entree, $sortie, $statut]);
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
    $consigne = iaContexteSeance($consultation, $seance, 12000) . "\n\n"
        . 'Repères de l\'anamnèse pas encore abordés : ' . ($manquants ? implode(', ', $manquants) : 'aucun') . "\n\n"
        . "Propose 2 ou 3 questions, courtes et ouvertes, que la naturopathe peut poser maintenant au client pour compléter l'anamnèse. "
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
    $res = iaAppeler($userId, (int)$consultation['id'], 'questions', $consigne, $schema, 'low', 8000, utile: static fn(array $j): bool => is_array($j['questions'] ?? null) && $j['questions'] !== []);
    $out = [];
    foreach (array_slice((array)($res['questions'] ?? []), 0, 3) as $q) {
        if (!empty($q['question'])) {
            $out[] = ['question' => (string)$q['question'], 'repere' => isset($reperes[$q['repere'] ?? '']) ? $q['repere'] : '',
                      'pourquoi' => (string)($q['pourquoi'] ?? '')];
        }
    }
    return $out;
}

/** La séance précédente en quelques lignes : objectifs, conseils, fiches, moments clés, réponses au suivi. */
function iaTextePrecedente(array $prec): array
{
    $echelles = questEchelles();
    $txt = ["Séance précédente du " . $prec['date'] . " — motif : " . ($prec['motif'] ?: 'non renseigné')];
    if ($prec['objectifs']) { $txt[] = 'Objectifs fixés : ' . implode(' ; ', $prec['objectifs']); }
    if ($prec['conseils']) { $txt[] = 'Principaux conseils donnés : ' . implode(' ; ', $prec['conseils']); }
    if ($prec['fiches']) { $txt[] = 'Fiches utilisées : ' . implode(', ', $prec['fiches']); }
    // Notes d'une séance sans accord pour l'IA : jamais envoyées
    if ($prec['cles'] && $prec['accord']) { $txt[] = 'Moments clés notés : ' . implode(' ; ', $prec['cles']); }
    foreach ($prec['suivis'] as $q) {
        $r = $q['reponses'];
        $notes = [];
        foreach ($echelles as $k => [, $l]) {
            if (!empty($r[$k])) { $notes[] = "$l {$r[$k]}/10"; }
        }
        $txt[] = "Suivi J+{$q['jour']} : " . implode(', ', $notes) . (!empty($r['conseils']) ? ' ; conseils suivis : ' . (questSuivi()[$r['conseils']] ?? '') : '')
            . (!empty($r['commentaire']) ? ' ; commentaire : « ' . $r['commentaire'] . ' »' : '');
    }
    return $txt;
}

/**
 * Synthèse d'ouverture : la séance précédente et le suivi, en 5 lignes au plus,
 * pour démarrer la séance sans relire tout le dossier. Pseudonymisé, sans diagnostic.
 * @return string[] lignes
 */
function iaSynthese(int $userId, array $consultation, array $prec): array
{
    $txt = iaTextePrecedente($prec);
    $age = phvBetaAge($consultation['client_dob'] ?? null);
    $consigne = 'Client : ' . ($age !== null ? "$age ans" : 'âge non renseigné') . (!empty($consultation['client_profession']) ? ', ' . $consultation['client_profession'] : '') . "\n"
        . "Motif de la séance d'aujourd'hui : " . ($consultation['motif'] ?: 'non renseigné') . "\n\n"
        . implode("\n", $txt) . "\n\n"
        . "Écris pour la naturopathe une synthèse d'ouverture de 3 à 5 lignes courtes : ce qui avait été conseillé, ce que le client a pu suivre, ce qui a évolué d'après le suivi, et un ou deux points à explorer aujourd'hui. "
        . "N'invente rien : si une information manque, ne la mentionne pas.";
    $schema = ['type' => 'object', 'properties' => ['lignes' => ['type' => 'array', 'items' => ['type' => 'string']]], 'required' => ['lignes'], 'additionalProperties' => false];
    $res = iaAppeler($userId, (int)$consultation['id'], 'synthese', iaPseudonymiser($consigne, $consultation), $schema, 'low', 3000);
    return array_slice(array_values(array_filter(array_map('strval', (array)($res['lignes'] ?? [])), 'strlen')), 0, 5);
}

/**
 * À la fin : brouillon du PHV bêta d'après les notes et les fiches retenues.
 * @return array contenu au format phv_beta (sections, produits, fiches, ia)
 */
function iaBrouillonPhv(PDO $db, int $userId, array $consultation, array $seance, array $options = []): array
{
    // $options (générateur du constructeur) : style illustre|sobre, longueur essentiel|complet, ton vous|tu, notes (précisions)
    $composer = !empty($options);
    $tu = ($options['ton'] ?? 'vous') === 'tu';
    $illustre = ($options['style'] ?? 'illustre') !== 'sobre';
    $essentiel = ($options['longueur'] ?? 'complet') === 'essentiel';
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

    // Matière médicale : contre-indications et posologies de référence des
    // plantes et compléments cités dans les fiches retenues et le catalogue
    require_once __DIR__ . '/matiere-medicale.php';
    $refTxt = [];
    $citees = mmCiteesDans(implode("\n", $fichesTxt) . "\n" . implode("\n", array_column($catalogue, 'nom')), mmSectionsConseil());
    // Ressources retenues en séance (« Retenir pour le PHV ») : à intégrer au brouillon
    $retTxt = [];
    foreach ($seance['ressources_retenues'] ?? [] as $rr) {
        $r = mmListe()[$rr['cle'] ?? ''] ?? null;
        if (!$r) {
            continue;
        }
        $retTxt[] = '- ' . mmNomCourt($r['nom']) . ' (' . (MM_SECTIONS[$r['section']] ?? $r['section']) . ')'
            . ' : ' . str_replace("\n", ' ; ', mb_substr(trim((string)($r['conseil_du_moment'] ?: $r['posologie'])), 0, 300));
        if (in_array($r['section'], mmSectionsConseil(), true) && !in_array($r, $citees, true)) {
            $citees[] = $r;
        }
    }
    foreach (array_slice($citees, 0, 25) as $r) {
        $refTxt[] = '- ' . mmNomCourt($r['nom']) . ' : contre-indications / précautions : ' . str_replace("\n", ' ; ', trim((string)$r['contre_indications']) ?: 'aucune notée')
            . ' | posologie de référence : ' . str_replace("\n", ' ; ', mb_substr(trim((string)$r['posologie']), 0, 300));
    }

    $descSections = [];
    foreach ($sections as $k => [$titre, $sous, $aide]) {
        $descSections[] = "- $k : $titre" . ($sous ? " — $sous" : '') . ($aide ? " ($aide)" : '');
    }

    $consigne = iaContexteSeance($consultation, $seance) . "\n\n"
        . "Fiches pathologies retenues par la naturopathe (base de travail) :\n" . ($fichesTxt ? implode("\n\n", $fichesTxt) : '(aucune)') . "\n\n"
        . "Catalogue de produits de la naturopathe (les SEULS produits que tu peux proposer, par leur id) :\n" . ($catTxt ? implode("\n", $catTxt) : '(catalogue vide : ne propose aucun produit)') . "\n\n"
        . ($retTxt ? "Ressources retenues en séance par la naturopathe (à intégrer au PHV dans la section adaptée, sauf contre-indication) :\n" . implode("\n", $retTxt) . "\n\n" : '')
        . ($refTxt ? "Matière médicale de la naturopathe (contre-indications et posologies de référence, à respecter) :\n" . implode("\n", $refTxt) . "\n\n" : '')
        . "Sections du programme d'hygiène vitale (PHV) :\n" . implode("\n", $descSections) . "\n\n"
        . "Rédige le brouillon du PHV de ce client, à partir des notes de séance et des fiches retenues, adapté à sa situation (pas une copie des fiches), en partant d'abord des moments clés ★ s'il y en a. "
        . (!empty($options['notes']) ? "Précisions de la naturopathe pour ce programme :\n" . iaPseudonymiser(mb_substr((string)$options['notes'], 0, 3000), $consultation) . "\n\n" : '')
        . "Chaque section est une liste de lignes courtes (une ligne = une puce), adressées au client en la " . ($tu ? 'tutoyant' : 'vouvoyant') . ", concrètes et réalistes ; une section peut rester vide. "
        . ($essentiel ? "Version essentielle : 3 lignes au plus par section, seulement l'essentiel ; laisse le menu type vide sauf s'il est indispensable. " : '')
        . "Les menus types sont des exemples de repas. "
        . "Produits : 0 à 5 produits du catalogue, choisis pour le motif et compatibles avec les alertes ; reprends ou adapte la posologie habituelle ; si rien ne convient, aucun produit. "
        . "Dans points_a_verifier, liste ce que la naturopathe doit vérifier avant de remettre le document (interactions, informations manquantes, choix incertains)."
        . ($composer ? "\n\nMise en page (composition) : donne l'ordre du document, élément par élément. Les parties habituelles sont : " . implode(', ', array_keys(phvBetaGroupes()))
            . " (leur contenu vient des sections ; n'inclus une partie que si ses sections ne sont pas vides, et « produits » seulement s'il y a des produits). "
            . ($illustre
                ? "Tu peux ajouter quelques blocs visuels, UNIQUEMENT s'ils servent vraiment ce client d'après les notes (2 à 5 au total, jamais tous) : "
                  . "priorites (3 éléments courts dans a : ses 3 priorités) ; journee (journée type : a = heure comme « 7 h 30 », b = ce qu'elle fait) ; "
                  . "assiette (a = famille d'aliments, n = pourcentage, total 100) ; eau (nombre = verres par jour conseillés, note = conseil progressif) ; "
                  . "cure (nombre = semaines, éléments : a = produit choisi ci-dessus ou « Pause », n = semaine de début, m = semaine de fin) ; "
                  . "suivi (nombre = semaines, 2 à 4 semaines ; a = habitude à cocher chaque jour) ; remplacer (a = habitude actuelle, b = remplacement) ; "
                  . "courses (a = aliment à acheter, d'après les conseils et le menu). Les champs inutilisés d'un élément restent vides (\"\") ou à 0. "
                : "Style sobre : aucun bloc visuel, seulement les parties habituelles. ")
            . "Pour une partie habituelle, laisse titre, elements, nombre et note vides." : '');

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
    $typesVisuels = ['priorites', 'journee', 'assiette', 'eau', 'cure', 'suivi', 'remplacer', 'courses'];
    if ($composer) {
        $schema['properties']['composition'] = [
            'type' => 'array',
            'items' => [
                'type' => 'object',
                'properties' => [
                    'type' => ['type' => 'string', 'enum' => array_merge(array_keys(phvBetaGroupes()), $illustre ? $typesVisuels : [])],
                    'titre' => ['type' => 'string'],
                    'elements' => ['type' => 'array', 'items' => ['type' => 'object',
                        'properties' => ['a' => ['type' => 'string'], 'b' => ['type' => 'string'], 'n' => ['type' => 'integer'], 'm' => ['type' => 'integer']],
                        'required' => ['a', 'b', 'n', 'm'], 'additionalProperties' => false]],
                    'nombre' => ['type' => 'integer'],
                    'note' => ['type' => 'string'],
                ],
                'required' => ['type', 'titre', 'elements', 'nombre', 'note'],
                'additionalProperties' => false,
            ],
        ];
        $schema['required'][] = 'composition';
    }

    $res = iaAppeler($userId, (int)$consultation['id'], 'brouillon_phv', $consigne, $schema, 'medium', 16000, $modeleUtilise, [], null,
        static fn(array $j) => trim(implode('', array_map(fn($s) => implode('', array_filter((array)$s, 'is_string')), (array)($j['sections'] ?? [])))) !== '');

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
    // Contrôle après coup : plantes et compléments du brouillon croisés avec la fiche de la cliente
    $texteBrouillon = implode("\n", $out['sections']) . "\n" . implode("\n", array_map(fn($p) => $catalogue[$p['id']]['nom'] . ' ' . $p['remarques'], $out['produits']));
    $profil = mmProfil($db, (int)$consultation['client_id'], $userId);
    foreach (mmVerifierLignes(explode("\n", $texteBrouillon), $profil) as $a) {
        if ($a['niveau'] === 'fort' || str_starts_with(mb_strtolower((string)$a['situation']), 'allergi')) {
            $points[] = 'Contre-indication possible — ' . $a['nom'] . ' : ' . $a['texte'];
        }
    }
    foreach (iaAllergiesCitees($texteBrouillon, $profil['allergies']) as $mot) {
        $points[] = "Allergie notée dans la fiche (« $mot ») : le programme cite ce mot. Vérifiez la ligne concernée.";
    }
    $points = array_values(array_unique($points));
    $out['ia'] = ['genere_at' => date('Y-m-d H:i:s'), 'modele' => $modeleUtilise, 'a_verifier' => true, 'points' => $points];
    if ($composer) {
        $out['modules'] = iaCompositionModules((array)($res['composition'] ?? []), $illustre ? $typesVisuels : []);
    }
    return $out;
}

/** Composition proposée par l'IA => modules du PHV (blocs marqués « IA », données nettoyées). */
function iaCompositionModules(array $composition, array $visuelsAutorises): array
{
    $groupes = phvBetaGroupes();
    $modules = [];
    $vus = [];
    foreach (array_slice($composition, 0, 30) as $c) {
        $type = (string)($c['type'] ?? '');
        $el = array_values(array_filter((array)($c['elements'] ?? []), 'is_array'));
        $a = fn($x) => (string)($x['a'] ?? '');
        if (isset($groupes[$type])) {
            if (!isset($vus[$type])) {
                $modules[] = ['type' => 'std', 'cle' => $type, 'ia' => true];
                $vus[$type] = true;
            }
            continue;
        }
        if (!in_array($type, $visuelsAutorises, true) || isset($vus[$type])) {
            continue; // un seul bloc de chaque sorte
        }
        $d = match ($type) {
            'journee' => ['items' => array_map(fn($x) => ['h' => $a($x), 't' => (string)($x['b'] ?? '')], $el)],
            'assiette' => ['parts' => array_map(fn($x) => ['n' => $a($x), 'p' => (int)($x['n'] ?? 0)], $el)],
            'eau' => ['verres' => (int)($c['nombre'] ?? 8), 'note' => (string)($c['note'] ?? '')],
            'cure' => ['semaines' => (int)($c['nombre'] ?? 4), 'items' => array_map(fn($x) => ['n' => $a($x), 'de' => (int)($x['n'] ?? 1), 'a' => (int)($x['m'] ?? 1)], $el)],
            'suivi' => ['semaines' => (int)($c['nombre'] ?? 4), 'items' => array_map($a, $el)],
            'remplacer' => ['items' => array_map(fn($x) => [$a($x), (string)($x['b'] ?? '')], $el)],
            default => ['items' => array_map($a, $el)], // priorites, courses
        };
        $d = phvBetaNettoyerDonnees($type, $d);
        $vide = match ($type) {
            'assiette' => !$d['parts'],
            'eau' => false,
            default => empty($d['items']),
        };
        if ($vide) {
            continue;
        }
        $vus[$type] = true;
        $modules[] = ['type' => $type, 'titre' => mb_substr(trim((string)($c['titre'] ?? '')), 0, 150), 'd' => $d, 'ia' => true];
    }
    // Parties habituelles non citées : gardées, mais masquées (le texte reste modifiable)
    foreach (array_keys($groupes) as $cle) {
        if (!isset($vus[$cle])) {
            $modules[] = ['type' => 'std', 'cle' => $cle, 'masque' => true];
        }
    }
    return $modules;
}

/**
 * Noms de médicaments courants en France : la reconnaissance vocale les
 * déforme souvent (« lévo tirox », « car des gics »…). Sert d'indice à l'IA
 * qui relit la transcription ; liste indicative, non exhaustive.
 */
function iaMedicamentsCourants(): array
{
    return ['Levothyrox', 'Euthyrox', 'L-Thyroxine', 'Kardégic', 'Aspirine', 'Plavix', 'Eliquis', 'Xarelto', 'Préviscan', 'Coumadine',
        'Doliprane', 'Dafalgan', 'Efferalgan', 'Advil', 'Nurofen', 'Ibuprofène', 'Voltarène', 'Profénid', 'Tramadol', 'Lamaline', 'Antadys',
        'Spasfon', 'Débridat', 'Météospasmyl', 'Gaviscon', 'Inexium', 'Mopral', 'Oméprazole', 'Pantoprazole', 'Ésoméprazole', 'Smecta',
        'Imodium', 'Duphalac', 'Movicol', 'Forlax', 'Microlax', 'Metformine', 'Glucophage', 'Ozempic', 'Trulicity', 'Insuline',
        'Tahor', 'Crestor', 'Atorvastatine', 'Rosuvastatine', 'Simvastatine', 'Ramipril', 'Amlodipine', 'Bisoprolol', 'Lasilix',
        'Lexomil', 'Xanax', 'Témesta', 'Seresta', 'Atarax', 'Stilnox', 'Imovane', 'Zolpidem', 'Deroxat', 'Paroxétine', 'Sertraline',
        'Zoloft', 'Seroplex', 'Escitalopram', 'Prozac', 'Fluoxétine', 'Effexor', 'Venlafaxine', 'Lyrica', 'Lithium', 'Dépakine',
        'Lamictal', 'Ritaline', 'Ventoline', 'Seretide', 'Symbicort', 'Aerius', 'Cétirizine', 'Zyrtec', 'Cortisone', 'Prednisolone',
        'Solupred', 'Utrogestan', 'Duphaston', 'Lutéran', 'Lutényl', 'Androcur', 'Provames', 'Oestrodose', 'Dostinex', 'Optimizette',
        'Leeloo', 'Mirena', 'Tamoxifène', 'Létrozole', 'Prolia', 'Fosamax', 'Uvedose', 'Zymad', 'Tardyferon', 'Fumafer',
        'Spéciafoldine', 'Magné B6', 'Allopurinol', 'Zyloric', 'Colchicine', 'Euphytose', 'Tanakan', 'Sinemet', 'Modopar', 'Donépézil',
        'Roaccutane', 'Isotrétinoïne', 'Doxycycline', 'Amoxicilline', 'Augmentin'];
}

/**
 * Pendant la transcription : relit les dernières lignes orales et propose des
 * corrections de mots mal reconnus (médicaments, plantes, compléments,
 * termes de naturopathie), dans le contexte de la séance.
 * @param string[] $ids notes orales à relire
 * @return array [['id','avant','apres','categorie','raison'], …]
 */
function iaCorrections(PDO $db, int $userId, array $consultation, array $seance, array $ids): array
{
    $oral = [];
    foreach ($seance['notes'] as $n) {
        if (($n['source'] ?? '') === 'voix' && in_array($n['id'], $ids, true)) {
            $oral[$n['id']] = $n;
        }
    }
    $oral = array_slice($oral, -15, null, true);
    if (!$oral) {
        return [];
    }
    $lignes = [];
    foreach ($oral as $id => $n) {
        $lignes[] = "[$id] " . (($n['qui'] ?? '') === 'naturo' ? 'Naturopathe' : 'Cliente') . ' : ' . iaPseudonymiser($n['texte'], $consultation);
    }

    // Vocabulaire de référence : ce que la séance et le site connaissent déjà
    require_once __DIR__ . '/ressources.php';
    $vocab = [];
    foreach (['getRessourcesPhytologie', 'getRessourcesAromatologie', 'getRessourcesMicronutrition', 'getRessourcesMycotherapie'] as $fn) {
        foreach ($fn() as $item) {
            $vocab[] = (string)$item['nom'];
        }
    }
    $produits = [];
    try {
        $st = $db->prepare("SELECT nom, laboratoire FROM produits WHERE user_id = ? AND actif = 1");
        $st->execute([$userId]);
        foreach ($st->fetchAll() as $p) {
            $produits[] = trim($p['nom'] . ($p['laboratoire'] ? ' (' . $p['laboratoire'] . ')' : ''));
        }
    } catch (PDOException $e) {
    }

    $ps = static fn(string $t): string => iaPseudonymiser($t, $consultation); // la fiche peut contenir son nom
    $consigne = "Contexte : consultation de naturopathie en France, transcrite en direct par la reconnaissance vocale du navigateur. "
        . "Cette reconnaissance déforme souvent les noms de médicaments, de plantes, d'huiles essentielles, de compléments alimentaires "
        . "et les termes de santé ou de naturopathie (émonctoires, terrain, cure, drainage, microbiote, cohérence cardiaque…), "
        . "en les découpant en mots courants qui se prononcent pareil.\n\n"
        . "Traitements connus : " . ($ps(trim(($consultation['client_traitements'] ?? '') . "\n" . santeTexte($consultation['client_reprise'] ?? [], 'traitements', true))) ?: 'non renseignés') . "\n"
        . "Antécédents notés sur la fiche : " . ($ps((string)($consultation['client_antecedents'] ?? '')) ?: 'non renseignés') . "\n"
        . "Motif : " . ($ps((string)$consultation['motif']) ?: 'non renseigné') . "\n\n"
        . "Produits du catalogue de la naturopathe : " . ($produits ? implode(', ', $produits) : 'aucun') . "\n"
        . "Plantes, huiles essentielles, micronutriments et champignons connus : " . implode(', ', $vocab) . "\n"
        . "Médicaments courants : " . implode(', ', iaMedicamentsCourants()) . "\n"
        . "Fiches de naturopathie : " . implode(', ', array_column(getFichesPathologies(), 'nom')) . "\n\n"
        . "Lignes de la transcription à relire (identifiant entre crochets) :\n" . implode("\n", $lignes) . "\n\n"
        . "Repère les mots mal reconnus et propose leur orthographe correcte, en priorité les noms de médicaments, plantes, "
        . "huiles essentielles, compléments et termes de santé. Ne propose une correction que si le sens de la phrase et le contexte "
        . "de la séance la rendent très probable ; dans le doute, abstiens-toi. Ne reformule pas, ne corrige ni la ponctuation ni "
        . "la grammaire du langage parlé. Pour chaque correction : l'identifiant de la ligne, le passage fautif recopié EXACTEMENT "
        . "comme il apparaît dans la ligne (le plus court possible), le remplacement, la catégorie et une raison en quelques mots. "
        . "Aucune correction n'est une réponse valable.";
    $schema = [
        'type' => 'object',
        'properties' => [
            'corrections' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'string', 'enum' => array_keys($oral)],
                        'avant' => ['type' => 'string'],
                        'apres' => ['type' => 'string'],
                        'categorie' => ['type' => 'string', 'enum' => ['medicament', 'plante', 'huile_essentielle', 'complement', 'pathologie', 'terme', 'autre']],
                        'raison' => ['type' => 'string'],
                    ],
                    'required' => ['id', 'avant', 'apres', 'categorie', 'raison'],
                    'additionalProperties' => false,
                ],
            ],
        ],
        'required' => ['corrections'],
        'additionalProperties' => false,
    ];
    $res = iaAppeler($userId, (int)$consultation['id'], 'correction', $consigne, $schema, 'low', 4000);
    $out = [];
    foreach ((array)($res['corrections'] ?? []) as $c) {
        $id = (string)($c['id'] ?? '');
        $avant = trim((string)($c['avant'] ?? ''));
        $apres = trim((string)($c['apres'] ?? ''));
        // Le passage doit exister tel quel dans la note d'origine (non pseudonymisée)
        if (!isset($oral[$id]) || $avant === '' || $apres === '' || mb_strtolower($avant) === mb_strtolower($apres)
            || mb_strlen($apres) > 80 || mb_stripos($oral[$id]['texte'], $avant) === false) {
            continue;
        }
        $out[] = ['id' => $id, 'avant' => $avant, 'apres' => $apres, 'categorie' => (string)$c['categorie'], 'raison' => mb_substr((string)($c['raison'] ?? ''), 0, 200)];
        if (count($out) >= 8) {
            break;
        }
    }
    return $out;
}
