<?php
/**
 * Assistant de la bibliothèque (formules Pro et Premium).
 *
 *  - Vérifier le PHV : règles locales, sans IA et sans crédit (contre-indications
 *    selon la fiche de la cliente, posologies et objectifs manquants,
 *    formulations à éviter).
 *  - Poser une question à la bibliothèque (crédits) : réponse fondée sur les
 *    extraits de la bibliothèque du praticien uniquement.
 *  - Préparer un PHV depuis des notes, réécrire le PHV en langage simple (crédits).
 *
 * Règles : données pseudonymisées (ni nom ni prénom, ni e-mail ni téléphone) ;
 * rien de la cliente n'est envoyé sans son accord recueilli en séance ; aucun
 * diagnostic ; les crédits ne sont décomptés qu'après une réponse utilisable ;
 * tout est une proposition que le praticien relit avant de l'appliquer.
 */
require_once __DIR__ . '/biblio-reliee.php';
require_once __DIR__ . '/ia.php';

/** Accès à l'assistant (vérification comprise) : Pro et Premium. */
function baAcces(int $userId): bool
{
    require_once __DIR__ . '/formules.php';
    return isAdmin() || formuleAuMoins($userId, 'pro');
}

/** Les actions IA sont-elles possibles (clé, IA active, formule) ? */
function baIaDispo(int $userId): bool
{
    return iaAccesBrouillon($userId) || (isAdmin() && iaCle() !== null && iaConfig()['active']);
}

/** Pourquoi les données de la cliente ne peuvent pas partir à l'IA (null = elles le peuvent). */
function baRefusCliente(PDO $db, int $userId, array $phv): ?string
{
    require_once __DIR__ . '/consultation-beta.php';
    $seance = consultBetaCharger($db, $phv['consultation_id'], $userId);
    $refus = iaRefusSeance($seance);
    return $refus === null ? null : $refus . ' Recueillez-le sur l\'écran de séance pour utiliser l\'IA avec ce PHV.';
}

/* ------------------------------------------------------------------ */
/* Vérification du PHV (sans IA)                                       */
/* ------------------------------------------------------------------ */

/**
 * @return array{alertes: list<array{niveau:string,titre:string,texte:string}>, conseils: list<string>, bons: list<string>}
 */
function baVerifierPhv(PDO $db, int $userId, array $phv): array
{
    $contenu = phvBetaContenu($db, $phv['consultation_id']);
    $sections = $contenu['sections'];
    $titres = phvBetaSections();
    $alertes = [];
    $conseils = [];
    $bons = [];

    // Produits du PHV (catalogue du praticien)
    $produits = [];
    $ids = array_map('intval', array_column($contenu['produits'], 'id'));
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $db->prepare("SELECT id, nom FROM produits WHERE user_id = ? AND id IN ($in)");
        $st->execute(array_merge([$userId], $ids));
        $noms = array_column($st->fetchAll(), 'nom', 'id');
        foreach ($contenu['produits'] as $p) {
            if (isset($noms[(int)$p['id']])) {
                $produits[] = ['nom' => $noms[(int)$p['id']], 'posologie' => trim((string)($p['posologie'] ?? ''))];
            }
        }
    }

    // 1. Contre-indications : plantes, huiles, compléments cités (texte + produits)
    $texte = implode("\n", $sections) . "\n" . implode("\n", array_column($produits, 'nom'));
    $citees = mmCiteesDans($texte);
    foreach ($citees as $r) {
        foreach (mmAlertes($r, $phv['profil']) as $a) {
            $alertes[] = ['niveau' => $a['niveau'], 'titre' => mmNomCourt($r['nom']), 'texte' => $a['texte']];
        }
    }
    usort($alertes, fn($a, $b) => ($a['niveau'] === 'fort' ? 0 : 1) <=> ($b['niveau'] === 'fort' ? 0 : 1));
    if ($citees && !$alertes) {
        $bons[] = count($citees) . ' plante' . (count($citees) > 1 ? 's, huiles ou compléments repérés' : ', huile ou complément repéré')
            . ' : rien de signalé d\'après la fiche de ' . brNomCliente($phv) . '.';
    }
    $p = $phv['profil'];
    if (!$p['grossesse'] && !$p['allaitement'] && $p['traitements'] === '' && $p['allergies'] === '') {
        $conseils[] = 'La fiche de ' . brNomCliente($phv) . ' ne mentionne ni traitement, ni allergie, ni grossesse : si ce n\'est pas vérifié, complétez-la, les alertes en dépendent.';
    }

    // 2. Produits sans posologie
    foreach ($produits as $pr) {
        if ($pr['posologie'] === '') {
            $conseils[] = 'Précisez la posologie et la durée de « ' . $pr['nom'] . ' ».';
        }
    }
    // 3. Mentions « à préciser » laissées par l'insertion depuis la bibliothèque
    foreach ($sections as $k => $t) {
        if (str_contains((string)$t, 'à préciser')) {
            $conseils[] = 'Dans « ' . ($titres[$k][1] ?? $titres[$k][0]) . ' », une durée ou une forme reste « à préciser ».';
        }
    }
    // 4. Structure
    if (trim((string)$sections['objectifs']) === '') {
        $conseils[] = 'Ajoutez au moins un objectif : la cliente comprend mieux le pourquoi de ses conseils.';
    } else {
        $bons[] = 'Objectifs renseignés.';
    }
    $remplies = count(array_filter($sections, fn($t) => trim((string)$t) !== ''));
    if ($remplies < 3) {
        $conseils[] = 'Le PHV est encore court (' . $remplies . ' rubrique' . ($remplies > 1 ? 's' : '') . ' remplie' . ($remplies > 1 ? 's' : '') . ').';
    }
    $lignes = 0;
    foreach ($sections as $t) {
        $lignes += count(array_filter(preg_split('/\R/u', (string)$t), fn($l) => trim($l) !== ''));
    }
    if ($lignes > 45) {
        $conseils[] = 'Le PHV compte ' . $lignes . ' lignes : pensez à garder l\'essentiel pour qu\'il reste facile à suivre (3 à 5 changements prioritaires).';
    }
    // 5. Formulations à éviter (allégations, diagnostic, traitement)
    $motifs = [
        '/\b(gu[ée]ri[rst]?|gu[ée]rison)\b/iu' => 'promesse de guérison',
        '/\b(soigne[rz]?|traite[rz]? (votre|la|le|les))\b/iu' => 'vocabulaire de soin médical',
        '/\bdiagnosti/iu' => 'mot « diagnostic »',
        '/\b(arr[êe]te[rz]?|diminue[rz]?|remplace[rz]?)\b[^.\n]{0,40}\b(traitement|m[ée]dicament)/iu' => 'conseil sur un traitement médical',
    ];
    foreach ($sections as $k => $t) {
        foreach ($motifs as $re => $lib) {
            if (preg_match($re, (string)$t, $m)) {
                $alertes[] = ['niveau' => 'info', 'titre' => 'Formulation', 'texte' => 'Dans « ' . ($titres[$k][1] ?? $titres[$k][0]) . ' » : ' . $lib . ' (« ' . $m[0] . ' »). La naturopathie accompagne et ne remplace pas le suivi médical.'];
            }
        }
    }
    if (!array_filter($alertes, fn($a) => $a['titre'] === 'Formulation')) {
        $bons[] = 'Aucune formulation médicale repérée.';
    }
    return ['alertes' => $alertes, 'conseils' => array_values(array_unique($conseils)), 'bons' => $bons];
}

/* ------------------------------------------------------------------ */
/* Actions IA (en crédits)                                             */
/* ------------------------------------------------------------------ */

/** Extraits de la bibliothèque les plus proches d'un texte (pour fonder la réponse). */
function baExtraits(PDO $db, int $userId, string $texte, int $max = 8): array
{
    $res = [];
    foreach (rechChercher(rechIndex($db, $userId), mb_substr($texte, 0, 300), ['fiche', 'ressource', 'protocole', 'recette', 'modele', 'produit'], $max) as $it) {
        $corps = '';
        if ($it['type'] === 'ressource') {
            $r = mmListe()[$it['cle']] ?? [];
            foreach (['indication' => 'Indications', 'contre_indications' => 'Précautions', 'posologie' => 'Posologie'] as $k => $l) {
                if (trim((string)($r[$k] ?? '')) !== '') {
                    $corps .= "$l : " . mb_strimwidth(trim($r[$k]), 0, 600, '…') . "\n";
                }
            }
        } elseif ($it['type'] === 'fiche') {
            $f = fbListe('pathologie', $userId)[$it['cle']] ?? [];
            foreach (['description' => 'Description', 'conseils_alimentation' => 'Alimentation', 'conseils_stress' => 'Stress', 'conseils_routine' => 'Routine', 'phytotherapie' => 'Phytothérapie'] as $k => $l) {
                if (trim((string)($f[$k] ?? '')) !== '') {
                    $corps .= "$l : " . mb_strimwidth(trim($f[$k]), 0, 500, '…') . "\n";
                }
            }
        } elseif (isset($it['biblio'])) {
            $corps = mb_strimwidth(trim($it['biblio']['voir']), 0, 800, '…');
        }
        $res[] = ['ref' => $it['type'] . ':' . $it['cle'], 'type' => $it['type'], 'cle' => $it['cle'], 'nom' => $it['nom'],
            'texte' => '### [' . $it['type'] . ':' . $it['cle'] . '] ' . RECH_TYPES[$it['type']] . ' — ' . $it['nom'] . "\n" . trim($corps)];
    }
    return $res;
}

/** Profil de la cliente, pseudonymisé, pour la consigne. */
function baProfilTexte(array $phv): string
{
    $p = $phv['profil'];
    $l = ['Cliente' . ($p['age'] !== null ? ' de ' . $p['age'] . ' ans' : '')];
    if ($p['grossesse']) { $l[] = 'enceinte'; }
    if ($p['allaitement']) { $l[] = 'allaite'; }
    $t = trim($p['traitements']) !== '' ? 'traitements notés : ' . mb_strimwidth($p['traitements'], 0, 300, '…') : 'aucun traitement noté';
    $l[] = $t;
    if ($p['allergies'] !== '') { $l[] = 'allergies : ' . mb_strimwidth($p['allergies'], 0, 150, '…'); }
    return implode(' ; ', $l);
}

/** Débite après une réponse utilisable ; jamais d'erreur bloquante si l'écriture échoue. */
function baDebiter(PDO $db, int $userId, string $action, int $credits, ?int $consultId, string $detail): void
{
    try {
        iaDebiter($db, $userId, $action, $credits, $consultId, $detail);
    } catch (RuntimeException | PDOException $e) {
        // solde vérifié juste avant : rien à faire de plus
    }
}

/** Vérifie solde et accès avant un appel. @throws RuntimeException */
function baAvant(PDO $db, int $userId, string $action): int
{
    if (!baIaDispo($userId)) {
        throw new RuntimeException("L'assistant IA est compris dans les formules Pro et Premium.");
    }
    $cout = iaPrixAction($action);
    if (!iaPeutDebiter($db, $userId, $cout)) {
        throw new RuntimeException(iaMessageCreditsManquants($cout));
    }
    return $cout;
}

/**
 * Question à la bibliothèque. Le profil de la cliente du PHV en cours n'est
 * joint que si elle a donné son accord.
 * @return array{reponse:string, references:list<array{type:string,cle:string,nom:string}>, prudence:string, avec_profil:bool, credits:int}
 * @throws RuntimeException
 */
function baQuestion(PDO $db, int $userId, string $question, ?array $phv): array
{
    $question = trim(mb_substr($question, 0, 600));
    if (mb_strlen($question) < 4) {
        throw new RuntimeException('Écrivez votre question (quelques mots suffisent).');
    }
    $cout = baAvant($db, $userId, 'biblio_question');
    $avecProfil = $phv && baRefusCliente($db, $userId, $phv) === null;
    $consultation = $phv ? phvBetaConsultation($db, $phv['consultation_id'], $userId) : null;
    $q = $consultation ? iaPseudonymiser($question, $consultation) : $question;
    $extraits = baExtraits($db, $userId, $q);
    if (!$extraits) {
        throw new RuntimeException('Rien dans votre bibliothèque ne correspond à cette question : reformulez-la (aucun crédit décompté).');
    }
    $consigne = "Question de la naturopathe : « $q »\n\n"
        . ($avecProfil ? 'Contexte (pseudonymisé) : ' . baProfilTexte($phv) . "\n\n" : '')
        . "Réponds UNIQUEMENT à partir des extraits de SA bibliothèque ci-dessous ; si l'information n'y est pas, dis-le simplement. "
        . "Réponse courte (5 à 10 lignes), concrète, sans diagnostic. Cite dans « references » les identifiants entre crochets des extraits utilisés. "
        . "Si une précaution concerne le contexte, mets-la dans « prudence » (sinon chaîne vide).\n\n"
        . implode("\n\n", array_column($extraits, 'texte'));
    $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['reponse', 'references', 'prudence'], 'properties' => [
        'reponse' => ['type' => 'string'], 'prudence' => ['type' => 'string'],
        'references' => ['type' => 'array', 'items' => ['type' => 'string']],
    ]];
    $json = iaAppeler($userId, null, 'biblio_question', $consigne, $schema, 'low', 2000);
    $refs = [];
    $parRef = array_column($extraits, null, 'ref');
    foreach ((array)($json['references'] ?? []) as $r) {
        if (isset($parRef[$r])) {
            $refs[] = ['type' => $parRef[$r]['type'], 'cle' => $parRef[$r]['cle'], 'nom' => $parRef[$r]['nom']];
        }
    }
    baDebiter($db, $userId, 'biblio_question', $cout, $phv['consultation_id'] ?? null, 'Question à la bibliothèque');
    return ['reponse' => trim((string)($json['reponse'] ?? '')), 'references' => $refs, 'prudence' => trim((string)($json['prudence'] ?? '')),
        'avec_profil' => $avecProfil, 'credits' => $cout];
}

/** Schéma « sections du PHV » commun aux deux actions de rédaction. */
function baSchemaSections(): array
{
    $props = [];
    foreach (array_keys(phvBetaSections()) as $k) {
        $props[$k] = ['type' => 'string'];
    }
    return ['type' => 'object', 'additionalProperties' => false, 'required' => ['sections', 'remarque'], 'properties' => [
        'sections' => ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($props), 'properties' => $props],
        'remarque' => ['type' => 'string'],
    ]];
}

/** Liste des sections pour la consigne. */
function baSectionsTexte(): string
{
    $l = [];
    foreach (phvBetaSections() as $k => [$t, $s]) {
        $l[] = "- $k : $t" . ($s ? " › $s" : '');
    }
    return implode("\n", $l);
}

/** Nettoie la réponse : sections connues, texte borné. */
function baNettoyerSections(array $json): array
{
    $out = [];
    foreach (array_keys(phvBetaSections()) as $k) {
        $out[$k] = mb_substr(trim((string)($json['sections'][$k] ?? '')), 0, 6000);
    }
    return $out;
}

/**
 * Prépare un PHV à partir des notes du praticien et de sa bibliothèque.
 * @return array{sections:array, remarque:string, credits:int}
 * @throws RuntimeException
 */
function baPreparerPhv(PDO $db, int $userId, array $phv, string $notes): array
{
    $notes = trim(mb_substr($notes, 0, 4000));
    if (mb_strlen($notes) < 15) {
        throw new RuntimeException('Notez en quelques lignes ce que vous voulez proposer (objectifs, pistes, contexte).');
    }
    if ($refus = baRefusCliente($db, $userId, $phv)) {
        throw new RuntimeException($refus);
    }
    $cout = baAvant($db, $userId, 'biblio_phv');
    $consultation = phvBetaConsultation($db, $phv['consultation_id'], $userId);
    $notesP = iaPseudonymiser($notes, $consultation);
    $extraits = baExtraits($db, $userId, $notesP . ' ' . $phv['motif'], 10);
    $consigne = "Prépare un brouillon de programme d'hygiène de vie (PHV) à partir des notes de la naturopathe et de SA bibliothèque.\n"
        . 'Contexte (pseudonymisé) : ' . baProfilTexte($phv) . ($phv['motif'] !== '' ? ' ; motif de consultation : ' . $phv['motif'] : '') . "\n\n"
        . "Notes de la naturopathe :\n$notesP\n\n"
        . "Rubriques du PHV (une ligne = une puce ; chaîne vide si rien à proposer) :\n" . baSectionsTexte() . "\n\n"
        . "Appuie-toi sur les extraits ci-dessous ; n'ajoute aucune plante ni aucun complément concerné par une précaution du contexte. "
        . "Phrases courtes, à la deuxième personne, sans diagnostic. Dans « remarque », signale en une ou deux phrases ce que la naturopathe doit vérifier.\n\n"
        . implode("\n\n", array_column($extraits, 'texte'));
    $json = iaAppeler($userId, null, 'biblio_phv', $consigne, baSchemaSections(), 'medium', 6000);
    $sections = baNettoyerSections($json);
    if (!array_filter($sections)) {
        throw new RuntimeException("L'IA n'a rien proposé : précisez vos notes (aucun crédit décompté).");
    }
    baDebiter($db, $userId, 'biblio_phv', $cout, $phv['consultation_id'], 'Préparer un PHV');
    return ['sections' => $sections, 'remarque' => trim((string)($json['remarque'] ?? '')), 'credits' => $cout];
}

/**
 * Réécrit le PHV en langage simple (même contenu, mots du quotidien).
 * @return array{sections:array, remarque:string, credits:int}
 * @throws RuntimeException
 */
function baLangageSimple(PDO $db, int $userId, array $phv): array
{
    if ($refus = baRefusCliente($db, $userId, $phv)) {
        throw new RuntimeException($refus);
    }
    $contenu = phvBetaContenu($db, $phv['consultation_id']);
    if (!array_filter($contenu['sections'], fn($t) => trim((string)$t) !== '')) {
        throw new RuntimeException('Le PHV est encore vide : rédigez-le d\'abord.');
    }
    $cout = baAvant($db, $userId, 'langage_simple');
    $consultation = phvBetaConsultation($db, $phv['consultation_id'], $userId);
    $actuel = [];
    foreach ($contenu['sections'] as $k => $t) {
        $actuel[] = "[$k]\n" . iaPseudonymiser((string)$t, $consultation);
    }
    $consigne = "Réécris ce programme d'hygiène de vie en langage simple pour la cliente : mots du quotidien, phrases courtes, "
        . "à la deuxième personne, chaleureux. Garde EXACTEMENT le même contenu et les mêmes quantités : n'ajoute rien, ne retire rien. "
        . "Garde une ligne par conseil. Une rubrique vide reste vide. Dans « remarque », mentionne en une phrase un terme que tu as dû garder tel quel (sinon chaîne vide).\n\n"
        . implode("\n\n", $actuel);
    $json = iaAppeler($userId, null, 'langage_simple', $consigne, baSchemaSections(), 'low', 6000);
    $sections = baNettoyerSections($json);
    // une rubrique vide à l'origine le reste
    foreach ($contenu['sections'] as $k => $t) {
        if (trim((string)$t) === '') {
            $sections[$k] = '';
        }
    }
    if (!array_filter($sections)) {
        throw new RuntimeException("L'IA n'a rien renvoyé (aucun crédit décompté). Réessayez.");
    }
    baDebiter($db, $userId, 'langage_simple', $cout, $phv['consultation_id'], 'PHV en langage simple');
    return ['sections' => $sections, 'remarque' => trim((string)($json['remarque'] ?? '')), 'credits' => $cout];
}
