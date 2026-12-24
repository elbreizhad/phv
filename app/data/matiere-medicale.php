<?php
/**
 * Matière médicale (section « Ressources ») branchée sur le parcours :
 * recherche, fiche et alertes de contre-indications croisées avec la fiche
 * de la cliente (grossesse, allaitement, âge, traitements, antécédents,
 * allergies). Utilisée dans le PHV, l'écran de séance et le brouillon IA.
 *
 * Les alertes sont des repères pour la naturopathe, jamais un avis médical :
 * elles signalent qu'un mot de la fiche de la cliente rejoint une
 * contre-indication ou une précaution de la plante / du complément.
 */
require_once __DIR__ . '/ressources.php';

const MM_SECTIONS = [
    'phytologie' => 'Phytologie',
    'aromatologie' => 'Aromatologie',
    'micronutrition' => 'Micronutrition',
    'mycotherapie' => 'Mycothérapie',
    'hydrologie' => 'Hydrologie',
    'stress' => 'Gestion du stress',
    'alimentation' => 'Alimentation',
    'activite_physique' => 'Activité physique',
];

/** Fiches de base (code), indexées par clé stable « section:n° ». */
function mmListeBase(): array
{
    static $liste = null;
    if ($liste !== null) {
        return $liste;
    }
    $sources = [
        'phytologie' => 'getRessourcesPhytologie', 'aromatologie' => 'getRessourcesAromatologie',
        'micronutrition' => 'getRessourcesMicronutrition', 'mycotherapie' => 'getRessourcesMycotherapie',
        'hydrologie' => 'getRessourcesHydrologie', 'stress' => 'getRessourcesStress',
        'alimentation' => 'getRessourcesAlimentation', 'activite_physique' => 'getRessourcesActivitePhysique',
    ];
    $liste = [];
    foreach ($sources as $section => $fn) {
        foreach (ressourcesAvecMaj($section, $fn()) as $i => $r) {
            $r['section'] = $section;
            $r['cle'] = $section . ':' . $i;
            $liste[$r['cle']] = $r;
        }
    }
    return $liste;
}

/** Fiches vues par le praticien connecté (base commune + les siennes, moins les masquées). */
function mmListe(): array
{
    require_once __DIR__ . '/fiches-biblio.php';
    return fbListe('matiere', fbUtilisateur());
}

/** Sections dont on peut insérer une fiche dans un PHV (le reste se consulte). */
function mmSectionsConseil(): array
{
    return ['phytologie', 'aromatologie', 'micronutrition', 'mycotherapie'];
}

function mmSansAccents(string $t): string
{
    $t = mb_strtolower($t, 'UTF-8');
    return strtr($t, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
        'ÿ' => 'y', 'œ' => 'oe', 'æ' => 'ae', '’' => "'"]);
}

/** Nom usuel (avant la parenthèse du nom latin). */
function mmNomCourt(string $nom): string
{
    return trim(preg_replace('/\s*\(.*$/u', '', $nom));
}

/** Recherche dans les ressources (moteur commun : accents, pluriels, fautes, synonymes). */
function mmRechercher(string $q, int $max = 12): array
{
    require_once __DIR__ . '/recherche.php';
    return array_column(rechChercher(rechIndex(getDB(), fbUtilisateur()), $q, ['ressource'], $max), 'cle');
}

require_once __DIR__ . '/precautions.php';
require_once __DIR__ . '/fiches-biblio.php';

/** Ce qui sert aux alertes, lu sur la fiche de la cliente. */
function mmProfil(PDO $db, int $clientId, int $userId): array
{
    $st = $db->prepare("SELECT * FROM clients WHERE id = ? AND user_id = ?");
    $st->execute([$clientId, $userId]);
    $c = $st->fetch() ?: [];
    $age = null;
    if (!empty($c['date_naissance'])) {
        $age = (int)(new DateTime($c['date_naissance']))->diff(new DateTime())->y;
    } elseif (!empty($c['age'])) {
        $age = (int)$c['age'];
    }
    // Cité à une séance ou dans un questionnaire sans être dans la fiche : compte aussi pour les alertes
    require_once __DIR__ . '/profil-sante.php';
    $reprise = $c ? santeReprise($db, $userId, $clientId) : [];
    $avec = static fn(string $col, string $champ, bool $ia = false): string => trim((string)($c[$col] ?? '') . "\n" . santeTexte($reprise, $champ, $ia));
    return [
        'grossesse' => !empty($c['grossesse']),
        'allaitement' => !empty($c['allaitement']),
        'age' => $age,
        'traitements' => $avec('traitements_en_cours', 'traitements'),
        'traitements_ia' => $avec('traitements_en_cours', 'traitements', true), // sans ce qui a été noté hors accord IA
        'antecedents' => $avec('antecedents_medicaux', 'antecedents'),
        'allergies' => trim((string)($c['allergies'] ?? '')),
    ];
}

/**
 * Situations repérées : [libellé, motif côté cliente, motif côté fiche].
 * Les motifs sont écrits sans accents (textes normalisés avant comparaison).
 */
function mmRegles(): array
{
    return [
        ['anticoagulant ou antiagrégant', '/' . PREC_ANTICOAG . '/', '/anticoag|fluidifi|antiagreg|antiplaquet|hemorrag|saignement|chirurgi/'],
        ['hypertension ou traitement de la tension', '/(?<!hypo)hypertens|hypertendu|\bhta\b|antihypertens|tension (arterielle )?elevee|\b\w{3,}(sartan|dipine)\b|\b(rami|perindo|enala|lisino|capto|quina|trandola|benaze|fosino)pril|\b(biso|ateno|metopro|nebivo|propano|celipro)\w*lol\b|coversyl|triatec|aprovel|tareg|atacand|kenzen|diuretique|furosemide|lasilix|indapamide|hydrochlorothiazide/', '/hypertension|\bhta\b|antihypertens/'],
        ['hypotension', '/hypotension|hypotendu|tension basse/', '/hypotension/'],
        ['antidépresseur ou anxiolytique', '/antidepress|\bisrs\b|sertraline|fluoxetine|prozac|paroxetine|deroxat|escitalopram|seroplex|citalopram|venlafaxine|effexor|duloxetine|lithium|benzodiazepine|anxiolytique|xanax|alprazolam|lexomil|bromazepam|zolpidem|zopiclone|stilnox|imovane|seresta|temesta|valium|cymbalta|laroxyl|amitriptyline|mirtazapine|zoloft|citalopram|somnifere/', '/antidepress|\bisrs\b|serotonin|\bimao\b|anxiolytique|benzodiazepine|sedatif|somnifere|psychotrope/'],
        ['cancer ou antécédent hormono-dépendant', '/cancer|tumeur|hormono|mastose|endometriose|fibrome/', '/hormono|cancer|oestrog|estrog|phyto-?oestrog/'],
        ['épilepsie', '/' . PREC_EPILEPSIE . '/', '/epilep|convuls|neurotox|cetone/'],
        ['thyroïde', '/thyro|levothyrox|euthyrox|euthyral|hashimoto|basedow|neomercazole/', '/thyro|iode/'],
        ['diabète', '/diabet|insulin|metformin|glucophage|hypoglycemiant|ozempic|trulicity|victoza|gliclazide|diamicron|januvia/', '/diabet|hypoglyc|glycem/'],
        ['contraception hormonale', '/pilule|contracept|sterilet hormonal|implant/', '/contracept|pilule/'],
        ['greffe ou immunosuppresseur', '/greffe|immunosupp|ciclosporine|tacrolimus|methotrexate|corticoid|cortison|prednis|solupred|cortancyl/', '/immunosupp|greffe|ciclosporine|cortico/'],
        ['maladie auto-immune', '/auto-?immun|lupus|polyarthrite|sclerose en plaques|crohn|rch|psoriasis/', '/auto-?immun|immunostimul/'],
        ['asthme', '/asthm/', '/asthm|bronchospasm/'],
        ['calculs ou obstruction des voies biliaires', '/calcul|lithiase|vesicule|biliaire/', '/calcul|lithiase|obstruction|biliaire/'],
        ['ulcère, gastrite ou reflux', '/ulcere|gastrite|reflux|rgo/', '/ulcere|gastrite|reflux/'],
        ['insuffisance rénale ou hépatique', '/insuffisance (renale|hepatique)|renale|hepati|cirrhose|dialyse/', '/insuffisance|renal|hepat/'],
        ['troubles cardiaques', '/cardiaque|arythmie|insuffisance cardiaque|digoxine|angor|infarctus|pacemaker/', '/cardiaque|digital|arythm|cardio/'],
        ['statine', '/\b\w{4,}statine|statine|crestor|tahor|zocor/', '/statine/'],
        ['chimiothérapie', '/chimio|radiotherap/', '/chimio|radiotherap|antioxyd/'],
    ];
}

/** Lignes de la fiche (contre-indications, posologie, notes) qui contiennent le motif. */
function mmLignesConcernees(array $r, string $motif, array $champs = ['contre_indications', 'notes', 'posologie']): array
{
    $lignes = [];
    foreach ($champs as $champ) {
        foreach (preg_split('/\R/u', (string)($r[$champ] ?? '')) as $l) {
            if (trim($l) !== '' && preg_match($motif, mmSansAccents($l))) {
                $lignes[] = trim($l);
            }
        }
    }
    return array_values(array_unique($lignes));
}

/**
 * Alertes d'une fiche pour cette cliente.
 * @return array liste de ['niveau' => 'fort'|'info', 'texte' => …]
 */
function mmAlertes(array $r, array $profil): array
{
    $al = [];
    $ajouter = static function (string $niveau, string $situation, array $lignes, bool $nuancer = true) use (&$al) {
        // « peut s'utiliser chez la femme enceinte de plus de 5 mois » : précaution, pas contre-indication
        if ($niveau === 'fort' && $nuancer && !preg_match('/contre-?indiqu|eviter|evitez|interdit|deconseill|proscri|jamais|ne pas|pas pendant|prudence|precaution|abortif|uterotoni|toxique|risque|surveill|avis medical|interaction|potentialis|attention/', mmSansAccents(implode(' ', $lignes)))) {
            $niveau = 'info';
        }
        // « Pas d'interactions majeures connues (sécuritaire avec psychotropes) » : rassurant, à vérifier seulement
        $tx = mmSansAccents(implode(' ', $lignes));
        if ($niveau === 'fort' && preg_match('/pas d.interactions?|aucune interaction|sans interaction|securitaire|compatible avec/', $tx)
            && !preg_match('/contre-?indiqu|eviter|evitez|interdit|deconseill|proscri|potentialis|surdosage|syndrome serotoninergique|diminue l.efficacite|risque/', $tx)) {
            $niveau = 'info';
        }
        $al[] = ['niveau' => $niveau, 'situation' => $situation, 'texte' => $situation . ' : « ' . implode(' / ', array_slice($lignes, 0, 2)) . ' »'];
    };
    if ($profil['grossesse'] && ($l = mmLignesConcernees($r, '/grossesse|enceinte|uterotoni|abortif|emmenagog/'))) {
        $ajouter('fort', 'Grossesse notée sur sa fiche', $l);
    }
    if ($profil['allaitement'] && ($l = mmLignesConcernees($r, '/allaitement|allaitante/'))) {
        $ajouter('fort', 'Allaitement noté sur sa fiche', $l);
    }
    if ($profil['age'] !== null && $profil['age'] < 16 && ($l = mmLignesConcernees($r, '/enfant|nourrisson|bebe|moins de \d+ ?ans|adolescent/'))) {
        $ajouter('fort', 'Client de ' . $profil['age'] . ' ans', $l);
    }
    if ($profil['age'] !== null && $profil['age'] >= 70 && ($l = mmLignesConcernees($r, '/personne agee|sujet age|senior/'))) {
        $ajouter('info', 'Client de ' . $profil['age'] . ' ans', $l);
    }
    $cliente = mmSansAccents($profil['traitements'] . "\n" . $profil['antecedents']);
    $trouve = false;
    foreach (mmRegles() as [$situation, $motifCliente, $motifFiche]) {
        if ($cliente !== '' && preg_match($motifCliente, $cliente) && ($l = mmLignesConcernees($r, $motifFiche, ['contre_indications']))) {
            // traitement de la cliente cité dans les contre-indications de la fiche : interaction, toujours en alerte forte
            $ajouter('fort', ucfirst($situation) . ' (fiche du client)', $l, false);
            $trouve = true;
        }
    }
    if ($profil['allergies'] !== '' && ($l = mmLignesConcernees($r, '/(?<!anti)allerg|asteracee|composee|apiacee|lamiacee/', ['contre_indications']))) {
        $ajouter('info', 'Allergies notées (' . mb_substr($profil['allergies'], 0, 60) . ')', $l);
    }
    if (!$trouve && $profil['traitements'] !== '' && ($l = mmLignesConcernees($r, '/medicament|traitement|interaction|avis medical/', ['contre_indications']))) {
        $ajouter('info', 'Traitement en cours : vérifier les interactions', $l);
    }
    return $al;
}

/** Fiche prête pour l'écran (champs utiles + alertes). */
function mmFiche(string $cle, ?array $profil): ?array
{
    $r = mmListe()[$cle] ?? null;
    if (!$r) {
        return null;
    }
    $champs = ['partie_utilisee' => 'Partie utilisée', 'description' => 'Description', 'indication' => 'Indications', 'proprietes' => 'Propriétés',
        'contre_indications' => 'Contre-indications et précautions', 'posologie' => 'Posologie', 'synergies' => 'Synergies',
        'sources_alimentaires' => 'Sources alimentaires', 'conseil_du_moment' => 'Conseil', 'notes' => 'Notes'];
    $blocs = [];
    foreach ($champs as $k => $lib) {
        if (trim((string)($r[$k] ?? '')) !== '') {
            $blocs[] = ['titre' => $lib, 'texte' => trim((string)$r[$k])];
        }
    }
    return [
        'cle' => $cle, 'nom' => $r['nom'], 'section' => MM_SECTIONS[$r['section']] ?? $r['section'], 'categorie' => $r['categorie'],
        'blocs' => $blocs, 'source' => trim((string)($r['source'] ?? '')), 'alertes' => $profil ? mmAlertes($r, $profil) : [],
        'insertion' => in_array($r['section'], mmSectionsConseil(), true) ? mmLignePhv($r) : null,
    ];
}

/** Ligne proposée pour le PHV : nom usuel, forme et posologie de la première forme citée. */
function mmLignePhv(array $r): string
{
    $poso = '';
    foreach (preg_split('/\R/u', (string)($r['posologie'] ?? '')) as $l) {
        if (trim($l) !== '') {
            $poso = trim($l);
            break;
        }
    }
    $prefixe = ['aromatologie' => 'Huile essentielle', 'micronutrition' => 'Complément', 'mycotherapie' => 'Champignon'][$r['section']] ?? 'Plante';
    return $prefixe . ' — ' . mmNomCourt($r['nom']) . ($poso !== '' ? ' : ' . $poso : '') . ' (durée et forme à préciser)';
}

/**
 * Fiches citées dans un texte (par nom usuel ou nom latin), pour l'IA et
 * les vérifications après coup.
 */
function mmCiteesDans(string $texte, ?array $sections = null, bool $avecMasquees = false): array
{
    // premiers mots trop courants pour désigner la plante à eux seuls
    static $courants = ['extrait', 'racine', 'feuille', 'graine', 'ecorce', 'bourgeon', 'souci', 'pensee', 'bourse', 'reine', 'verge', 'queue', 'griffe', 'bouillon',
        'champignon', 'criniere', 'eponge', 'petit', 'champ', 'vigne', 'actee', 'polypore', 'rose'];
    // précisions entre parenthèses qui ne sont pas un nom
    static $precisions = ['racine', 'racines', 'feuille', 'feuilles', 'graine', 'graines', 'ecorce', 'aubier', 'bourgeon', 'cardio', 'fleur', 'fleurs', 'parties aeriennes'];
    $t = ' ' . mmSansAccents($texte) . ' ';
    $res = [];
    foreach ($avecMasquees ? fbListe('matiere', fbUtilisateur(), true) : mmListe() as $cle => $r) {
        if ($sections && !in_array($r['section'], $sections, true)) {
            continue;
        }
        $court = preg_replace("/^(he|huile essentielle) d(e |')/", '', mmSansAccents(mmNomCourt($r['nom'])));
        $noms = array_map('trim', explode('/', $court));
        if (preg_match('/\(([^)]+)\)/u', $r['nom'], $m)) {
            $latin = mmSansAccents(trim(explode('/', $m[1])[0]));
            if (!in_array($latin, $precisions, true)) {
                $noms[] = $latin;
            }
        }
        // plantes et champignons : le premier mot suffit (« camomille » pour « Camomille matricaire »)
        $premier = preg_split('/[\s\-—,]+/u', $court)[0] ?? '';
        if (in_array($r['section'], ['phytologie', 'aromatologie', 'mycotherapie'], true) && mb_strlen($premier) >= 5
            && !in_array($premier, $courants, true)) {
            $noms[] = $premier;
        }
        foreach ($noms as $n) {
            if (mb_strlen($n) >= 4 && preg_match('/(?<![a-z])' . preg_quote($n, '/') . '(?![a-z])/u', $t)) {
                $res[$cle] = $r;
                break;
            }
        }
    }
    return $res;
}

/**
 * Vérification d'un programme pour un client : contre-indications des fiches
 * citées (même masquées), précautions connues et interactions.
 * @param list<string> $lignes
 * @return list<array{nom:string,niveau:string,situation:string,texte:string}>
 */
function mmVerifierLignes(array $lignes, array $profil): array
{
    $lignes = array_map('precautionSansExclus', $lignes);
    $out = [];
    $forts = [];
    foreach (mmCiteesDans(implode("\n", $lignes), mmSectionsConseil(), true) as $r) {
        $nom = mmNomCourt($r['nom']);
        foreach (mmAlertes($r, $profil) as $a) {
            $out[$nom . '|' . $a['situation']] ??= ['nom' => $nom, 'niveau' => $a['niveau'], 'situation' => $a['situation'], 'texte' => $a['texte']];
            if ($a['niveau'] === 'fort') {
                $forts[] = [mmSansAccents($r['nom']), mb_substr(mmSansAccents($a['situation']), 0, 9)];
            }
        }
    }
    foreach (precautionsTrouvees($lignes, $profil) as $p) {
        // déjà dit par la fiche elle-même, pour la même raison
        $debut = mb_substr(mmSansAccents($p['situation']), 0, 9);
        foreach ($forts as [$nomFiche, $sit]) {
            if ($sit === $debut && preg_match('~' . $p['motif'] . '~u', $nomFiche)) {
                continue 2;
            }
        }
        unset($p['motif']);
        $out[$p['nom'] . '|' . $p['situation']] ??= $p;
    }
    return array_values($out);
}
