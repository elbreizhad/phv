<?php
/**
 * Précautions bien connues des plantes, huiles essentielles et compléments,
 * vérifiées même si la fiche de la bibliothèque n'en parle pas (ou est masquée).
 *
 * Contenu fixe (pas d'IA), volontairement court. Il complète les fiches et la
 * base d'interactions (interactions.php), il ne les remplace pas.
 *
 * À FAIRE RELIRE par une personne professionnelle de santé.
 *
 * Chaque entrée : [nom affiché, motif du produit, situation, motif côté client
 * ('' pour grossesse / allaitement / enfant), niveau, texte].
 * Motifs sans accents, en minuscules.
 */
require_once __DIR__ . '/interactions.php';

const PREC_ANTICOAG = 'anticoag|antiagreg|\bavk\b|warfarin|coumadin|previscan|fluindion|sintrom|acenocoumarol|kardegic|aspirin|aspegic|xarelto|rivaroxaban|eliquis|apixaban|pradaxa|dabigatran|clopidogrel|plavix|brilique|ticagrelor|efient|prasugrel|heparin|lovenox|enoxaparin|innohep';
const PREC_EPILEPSIE = 'epilep|convuls|depakin|valpro|lamictal|lamotrigin|keppra|levetiracetam|tegretol|carbamazepin|gardenal|phenobarbital|rivotril|urbanyl|topiramat|epitomax';

function precautionsConnues(): array
{
    $he = '(\bhe\b|huiles? essentielles?)[^.\n]{0,40}';
    $cetones = 'hysope|thuya|absinthe|armoise|tanaisie|sauge officinale|aspic|stoechade|menthe poivree|cedre|eucalyptus globulus|camphr';
    $heCetones = $he . '(' . $cetones . ')|(romarin|lavande)[^.\n]{0,20}camphr';
    $avk = '\bavk\b|anti-?vitamines? k|warfarin|coumadin|previscan|fluindion|sintrom|acenocoumarol';
    $hormono = 'hormono-?depend|cancer[^.\n]{0,25}(sein|ovaire|uterus|endometre)|(sein|ovaire|uterus)[^.\n]{0,25}cancer|tamoxif|letrozol|anastrozol|hormonotherapie';
    $biliaire = 'calcul[^.\n]{0,20}(biliaire|vesicul)|vesicul|lithiase biliaire|voies biliaires|cholecyst';
    return [
        // --- anticoagulants, antiagrégants ---
        ['Vitamine K', 'vitamine k ?[12]?\b|menaquinone|phylloquinone', 'traitement par antivitamine K', $avk, 'fort', "La vitamine K s'oppose à l'effet du traitement : ne pas en proposer sans l'accord du médecin."],
        ['Ail', "(cures?|gelules?|complements?|extraits?|ampoules?|capsules?)[^.\n]{0,15}(?<![a-z])ail(?![a-z])|(?<![a-z])ail (noir|vieilli|en (gelule|cure|capsule|extrait|complement))", 'anticoagulant ou antiagrégant', PREC_ANTICOAG, 'fort', "En cure ou en complément, l'ail peut augmenter le risque de saignement. L'usage en cuisine reste possible."],
        ['Saule, reine-des-prés', 'saule|reine[- ]des[- ]pres|gaultherie', 'anticoagulant ou antiagrégant', PREC_ANTICOAG, 'fort', "Contient des dérivés proches de l'aspirine : risque de saignement augmenté."],
        ['Mélilot, vigne rouge, harpagophytum', 'melilot|vigne rouge|harpagophytum|griffe du diable', 'anticoagulant ou antiagrégant', PREC_ANTICOAG, 'fort', "Risque de saignement ou d'interaction : avis médical avant de le proposer."],
        ['Oméga-3, vitamine E, gingembre', "(omega[- ]?3|huile de poisson|vitamine e\b|gingembre)[^.\n]{0,40}(gelule|capsule|complement|mg|extrait|cure)|(gelules?|capsules?|complements?|cures?)[^.\n]{0,20}(omega|vitamine e\b|gingembre)", 'anticoagulant ou antiagrégant', PREC_ANTICOAG, 'info', "À forte dose, peut augmenter le risque de saignement : avis médical."],
        // --- grossesse, allaitement ---
        ['Sauge officinale', '\bsauge\b(?! sclaree)', 'grossesse', '', 'fort', "Déconseillée pendant la grossesse (thuyone), en tisane comme en huile essentielle."],
        ['Sauge officinale', '\bsauge\b(?! sclaree)', 'allaitement', '', 'fort', "Peut réduire la production de lait : à éviter pendant l'allaitement."],
        ['Absinthe, armoise, thuya, tanaisie', 'absinthe|armoise|thuya|tanaisie', 'grossesse', '', 'fort', "Contre-indiqué pendant la grossesse."],
        ['Gattilier, actée, framboisier', 'gattilier|actee a grappes|cimicifuga|feuilles? de framboisier', 'grossesse', '', 'fort', "À éviter pendant la grossesse sans l'avis de la personne qui la suit."],
        ['Réglisse', 'reglisse|glycyrrhiz', 'grossesse', '', 'fort', "Déconseillée pendant la grossesse."],
        ['Millepertuis', 'millepertuis|hypericum', 'grossesse', '', 'fort', "Déconseillé pendant la grossesse, faute de données suffisantes."],
        ['Laxatifs anthracéniques', '\bsene\b|bourdaine|cascara|nerprun|latex d.aloe', 'grossesse', '', 'fort', "Contre-indiqué pendant la grossesse."],
        ['Huiles essentielles à cétones', $heCetones, 'grossesse', '', 'fort', "Contre-indiquées pendant la grossesse."],
        ['Huiles essentielles à cétones', $heCetones, 'allaitement', '', 'fort', "Contre-indiquées pendant l'allaitement."],
        ['Huiles essentielles', '\bhe\b|huiles? essentielles?', 'grossesse', '', 'info', "À n'utiliser pendant la grossesse qu'avec un avis médical."],
        // --- enfant ---
        ['Huiles essentielles à cétones, menthe poivrée, eucalyptus', $heCetones . '|' . $he . '(menthe|eucalyptus)', 'enfant', '', 'fort', "Contre-indiquées chez l'enfant (risque neurologique et respiratoire)."],
        ['Huiles essentielles', '\bhe\b|huiles? essentielles?', 'enfant', '', 'info', "Usage chez l'enfant à valider avec un médecin ou un pharmacien."],
        // --- épilepsie ---
        ['Huiles essentielles à cétones', $heCetones, 'épilepsie', PREC_EPILEPSIE, 'fort', "Peuvent déclencher des convulsions : contre-indiquées."],
        ['Sauge officinale, absinthe, armoise', '\bsauge\b(?! sclaree)|absinthe|armoise|thuya', 'épilepsie', PREC_EPILEPSIE, 'fort', "Contient de la thuyone, qui peut favoriser les convulsions."],
        // --- hormones, bile, thyroïde, tension, statines, asthme ---
        ['Plantes à action hormonale', 'gattilier|\bsoja\b|isoflavon|trefle rouge|houblon|actee a grappes|cimicifuga|\bsauge\b|shatavari', 'cancer hormono-dépendant', $hormono, 'fort', "Action hormonale possible : ne pas proposer sans l'accord de l'équipe d'oncologie."],
        ['Gattilier', 'gattilier|vitex', 'contraception hormonale', 'pilule|contracep|implant contracep|sterilet hormonal|anneau vaginal', 'info', "Peut interférer avec un traitement hormonal : avis médical."],
        ['Plantes de la bile', "curcum|artichaut|radis noir|boldo|romarin|pissenlit|chelidoine", 'calculs ou obstruction biliaires', $biliaire, 'fort', "Stimule la bile : contre-indiqué en cas de calculs ou d'obstruction, sauf avis médical."],
        ['Algues et iode', 'fucus|laminaire|\balgues?\b|kelp|\biode\b|varech', 'trouble ou traitement de la thyroïde', 'thyroid|levothyrox|thyrox|euthyral|hashimoto|basedow|neomercazole', 'fort', "Apport d'iode : peut déséquilibrer la thyroïde ou son traitement."],
        ['Ginseng, éleuthérocoque, guarana', 'ginseng|eleutherocoque|guarana', 'hypertension', 'hypertens|hypertendu|\bhta\b', 'info', "Stimulant : à éviter si la tension n'est pas équilibrée."],
        ['Levure de riz rouge', 'levure de riz rouge|monacolin', 'traitement par statine', '\b\w{4,}statin|crestor|tahor|zocor', 'fort', "Contient une substance identique à une statine : ne pas associer."],
        ['Huiles essentielles', '\bhe\b|huiles? essentielles?', 'asthme', 'asthm', 'info', "Diffusion et inhalation à éviter sans avis médical."],
    ];
}

/**
 * Retire ce qui est cité pour être écarté (« éviter la réglisse », « sans millepertuis ») :
 * ce n'est pas un conseil. S'arrête à la première virgule ou au premier « et », pour ne
 * jamais masquer un vrai conseil placé plus loin.
 */
function precautionSansExclus(string $ligne): string
{
    $l = str_replace('’', "'", mmSansAccents($ligne));
    $l = preg_replace("~\\b(evite[rz]?|supprime[rz]?|arrete[rz]?|(ne |n')?(prenez |prendre )?(pas|jamais) (de |d'))(?! ?(de |d')?(depass|oubli|arret))((?!\\bet\\b)[^,.;:\\n]){0,80}~u", ' ', $l) ?? $l;
    return preg_replace("~\\bsans (de |d')?\\w+~u", ' ', $l) ?? $l;
}

/**
 * Précautions et interactions déclenchées par des lignes de conseils pour ce profil.
 * @param list<string> $lignes textes du programme
 * @return list<array{nom:string,niveau:string,situation:string,texte:string}>
 */
function precautionsTrouvees(array $lignes, array $profil): array
{
    $lignes = array_map('precautionSansExclus', $lignes);
    $client = mmSansAccents($profil['traitements'] . "\n" . $profil['antecedents']);
    $cite = static function (string $motif) use ($lignes): bool {
        foreach ($lignes as $l) {
            if (preg_match('~' . $motif . '~u', $l)) {
                return true;
            }
        }
        return false;
    };
    $out = [];
    foreach (precautionsConnues() as [$nom, $produit, $situation, $motifClient, $niveau, $texte]) {
        $concerne = match ($situation) {
            'grossesse' => $profil['grossesse'],
            'allaitement' => $profil['allaitement'],
            'enfant' => $profil['age'] !== null && $profil['age'] < 12,
            default => preg_match('~' . $motifClient . '~u', $client) === 1,
        };
        if ($concerne && $cite($produit)) {
            $out[] = ['nom' => $nom, 'niveau' => $niveau, 'situation' => ucfirst($situation), 'texte' => ucfirst($situation) . ' : ' . $texte, 'motif' => $produit];
        }
    }
    foreach (interactionsBase() as $i) {
        if (trim($profil['traitements']) === '' && $i[0] === 'charbon-fibres') {
            continue;
        }
        $medic = $i[0] === 'charbon-fibres' ? '' : $i[4]; // « à distance de tout médicament » : un traitement suffit
        if (($medic === '' || preg_match('~' . $medic . '~u', $client)) && $cite($i[2])) {
            $out[] = ['nom' => $i[1], 'niveau' => 'fort', 'situation' => $i[3], 'texte' => $i[3] . ' : ' . $i[5] . ' ' . $i[6], 'motif' => $i[2]];
        }
    }
    return $out;
}
