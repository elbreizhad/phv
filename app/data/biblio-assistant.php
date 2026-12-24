<?php
/**
 * Assistant de la bibliothèque (formules Pro et Premium), affiché dans la
 * bibliothèque elle-même, et outils du PHV en cours (tiroir).
 *
 *  - Préparer un PHV : à partir des notes de séance, retient jusqu'à 3 fiches
 *    (avec la raison), complète le profil d'après les notes, propose des
 *    lignes à cocher (chacune avec sa source), écarte ce qui est contre-indiqué
 *    pour la cliente, puis envoie les lignes cochées au PHV.
 *    · avec l'IA : l'IA choisit les fiches et l'objectif (crédits) ;
 *    · sans IA : repérage par mots du quotidien, illimité et gratuit.
 *    Dans les deux cas, les lignes viennent de la bibliothèque du praticien.
 *  - Poser une question : réponse de l'IA tirée des extraits de la
 *    bibliothèque, avec les éléments cités en liens ; sans IA (ou sans
 *    crédit), recherche dans la bibliothèque.
 *  - Vérifier le PHV (sans crédit) et le réécrire en langage simple ligne à
 *    ligne (crédits), avec l'avant / après avant d'appliquer.
 *
 * Règles : données pseudonymisées (ni nom ni prénom, ni e-mail ni téléphone) ;
 * rien de la cliente n'est envoyé sans son accord recueilli en séance ; aucun
 * diagnostic ; les crédits ne sont décomptés qu'après une réponse utilisable ;
 * tout est une proposition que le praticien valide.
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
    $refus = iaRefusSeance(consultBetaCharger($db, $phv['consultation_id'], $userId));
    return $refus === null ? null : $refus . ' Recueillez-le sur l\'écran de séance pour utiliser l\'IA avec ce PHV.';
}

/* ------------------------------------------------------------------ */
/* Profil repéré dans les notes                                        */
/* ------------------------------------------------------------------ */

/** code => [libellé, motif dans les notes (sans accents), mot ajouté aux traitements pour les règles] */
function baProfils(): array
{
    return [
        'grossesse' => ['Grossesse', '/enceinte|grossesse/', ''],
        'allaitement' => ['Allaitement', '/allait/', ''],
        'antidep' => ['Antidépresseur ou anxiolytique', '/antidepress|\bisrs\b|sertraline|fluoxetine|prozac|paroxetine|deroxat|escitalopram|seroplex|citalopram|venlafaxine|effexor|duloxetine|anxiolyt|benzodiazepine|xanax|alprazolam|lexomil|somnifere|zolpidem/', 'antidepresseur'],
        'anticoag' => ['Anticoagulant ou antiagrégant', '/anticoag|antiagreg|kardegic|xarelto|eliquis|previscan|pradaxa|plavix|clopidogrel/', 'anticoagulant'],
        'hta' => ['Traitement de la tension', '/hypertens|\bhta\b|amlodipine|ramipril|perindopril|bisoprolol|losartan/', 'hypertension'],
        'antidiab' => ['Diabète', '/diabet|metformine|insuline/', 'diabete'],
        'thyro' => ['Thyroïde', '/levothyrox|euthyrox|thyroxine|hypothyro|hyperthyro|hashimoto|basedow/', 'thyroide'],
    ];
}

/** Codes de profil cités dans un texte. */
function baProfilDansTexte(string $texte): array
{
    $t = mmSansAccents($texte);
    return array_keys(array_filter(baProfils(), fn($p) => preg_match($p[1], $t)));
}

/** Codes déjà connus par la fiche de la cliente. */
function baProfilConnu(array $profil): array
{
    $codes = baProfilDansTexte($profil['traitements'] . "\n" . $profil['antecedents']);
    if ($profil['grossesse']) { $codes[] = 'grossesse'; }
    if ($profil['allaitement']) { $codes[] = 'allaitement'; }
    return array_values(array_unique($codes));
}

/** Profil de la fiche, complété par les codes repérés dans les notes. */
function baProfilEtendu(array $profil, array $codes): array
{
    foreach ($codes as $c) {
        if ($c === 'grossesse') { $profil['grossesse'] = true; }
        elseif ($c === 'allaitement') { $profil['allaitement'] = true; }
        elseif (($mot = baProfils()[$c][2] ?? '') !== '') { $profil['traitements'] = trim($profil['traitements'] . "\n" . $mot); }
    }
    return $profil;
}

/* ------------------------------------------------------------------ */
/* Préparer un PHV                                                     */
/* ------------------------------------------------------------------ */

/** Notes de séance de la consultation du PHV en cours (texte brut). */
function baNotesSeance(PDO $db, int $userId, array $phv): string
{
    require_once __DIR__ . '/consultation-beta.php';
    $seance = consultBetaCharger($db, $phv['consultation_id'], $userId);
    $l = [];
    foreach ($seance['notes'] as $n) {
        $t = trim((string)($n['texte'] ?? ''));
        if ($t !== '') {
            $l[] = $t;
        }
    }
    return implode("\n", $l);
}

/** Mots de médicaments retirés avant de chercher les fiches (« antidépresseur » ne doit pas trouver « Dépression »). */
function baSansMedicaments(string $t): string
{
    return preg_replace('/\b(anti-?\w+|anxiolytiques?|somniferes?|traitements?|medicaments?|sertraline|fluoxetine|paroxetine|escitalopram|levothyrox\w*|metformine|kardegic|xarelto|eliquis|previscan)\b/u', ' ', mmSansAccents($t));
}

/** Repérage sans IA : fiches par mots du quotidien, profil par mots-clés. */
function baAnalyseLocale(string $notes): array
{
    $fiches = [];
    foreach (phvBetaSuggestFiches(baSansMedicaments($notes), []) as $s) {
        $fiches[] = ['nom' => $s['fiche']['nom'], 'pourquoi' => $s['mots'] ? 'Mots repérés : ' . implode(', ', array_slice($s['mots'], 0, 3)) : ''];
        if (count($fiches) >= 3) {
            break;
        }
    }
    $objectif = $fiches ? 'Retrouver un meilleur équilibre : ' . mb_strtolower(implode(', ', array_map(fn($f) => mmNomCourt($f['nom']), $fiches))) : '';
    return ['fiches' => $fiches, 'profil' => baProfilDansTexte($notes), 'objectif' => $objectif];
}

/** Repérage par l'IA (fiches de la liste uniquement). @throws RuntimeException */
function baAnalyseIA(PDO $db, int $userId, string $notesPseudo): array
{
    $noms = array_values(array_map(fn($f) => $f['nom'], fbListe('pathologie', $userId)));
    $codes = [];
    foreach (baProfils() as $k => [$lib]) {
        $codes[] = "$k = $lib";
    }
    $consigne = "Tu aides une naturopathe à préparer un programme d'hygiène vitale (PHV). Tu ne poses aucun diagnostic et tu ne proposes que des fiches de la liste.\n\n"
        . "Notes de séance (pseudonymisées) :\n\"\"\"\n" . mb_substr($notesPseudo, 0, 6000) . "\n\"\"\"\n\n"
        . 'Fiches disponibles (noms exacts) : ' . implode(' | ', $noms) . "\n\n"
        . 'Codes de profil possibles : ' . implode(', ', $codes) . "\n\n"
        . "Au plus 3 fiches, de la plus pertinente à la moins pertinente, chacune avec une raison courte tirée des notes. "
        . "Profil : seulement ce qui est écrit dans les notes. Objectif : une phrase simple, sans diagnostic.";
    $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['fiches', 'profil', 'objectif'], 'properties' => [
        'fiches' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['nom', 'pourquoi'],
            'properties' => ['nom' => ['type' => 'string'], 'pourquoi' => ['type' => 'string']]]],
        'profil' => ['type' => 'array', 'items' => ['type' => 'string']],
        'objectif' => ['type' => 'string'],
    ]];
    $json = iaAppeler($userId, null, 'biblio_phv', $consigne, $schema, 'low', 2500);
    $permis = array_flip($noms);
    $fiches = [];
    foreach ((array)($json['fiches'] ?? []) as $f) {
        if (is_array($f) && isset($permis[(string)($f['nom'] ?? '')]) && count($fiches) < 3) {
            $fiches[] = ['nom' => (string)$f['nom'], 'pourquoi' => mb_substr(trim((string)($f['pourquoi'] ?? '')), 0, 200)];
        }
    }
    return ['fiches' => $fiches, 'profil' => array_values(array_intersect((array)($json['profil'] ?? []), array_keys(baProfils()))),
        'objectif' => mb_substr(trim((string)($json['objectif'] ?? '')), 0, 200)];
}

/** Lignes d'un champ de fiche (puces retirées). */
function baLignes(string $texte): array
{
    $l = [];
    foreach (preg_split('/\R/u', $texte) as $x) {
        $x = trim(preg_replace('/^[\-•*·–]\s*/u', '', trim($x)));
        if (mb_strlen($x) >= 3) {
            $l[] = $x;
        }
    }
    return $l;
}

/**
 * Construit la proposition à partir des fiches retenues : lignes à cocher
 * (rubrique, texte, source), produits du cabinet si possible, plantes
 * contre-indiquées écartées, recette et protocole de la bibliothèque.
 */
function baConstruire(PDO $db, int $userId, array $an, array $profil): array
{
    $parNom = [];
    foreach (fbListe('pathologie', $userId) as $cle => $f) {
        $parNom[$f['nom']] = $f + ['cle' => $cle];
    }
    $catalogue = [];
    try {
        $st = $db->prepare("SELECT id, nom, posologie FROM produits WHERE user_id = ? AND actif = 1");
        $st->execute([$userId]);
        foreach ($st->fetchAll() as $p) {
            $catalogue[] = $p + ['cles' => array_keys(mmCiteesDans((string)$p['nom']))];
        }
    } catch (PDOException $e) {
    }
    $lignes = $ecartes = [];
    $vus = [];
    $add = function (string $sec, string $texte, string $pourquoi, array $extra = []) use (&$lignes, &$vus) {
        $k = $sec . '|' . mb_strtolower($texte);
        $max = $sec === 'produits' ? 3 : 2;
        if ($texte === '' || isset($vus[$k]) || count($lignes) >= 14 || count(array_filter($lignes, fn($l) => $l['sec'] === $sec)) >= $max) {
            return;
        }
        $vus[$k] = true;
        $lignes[] = ['sec' => $sec, 'texte' => mb_substr($texte, 0, 400), 'pourquoi' => $pourquoi, 'ok' => true] + $extra;
    };
    if ($an['objectif'] !== '') {
        $add('objectifs', $an['objectif'], 'Résumé des notes');
    }
    $retenues = [];
    $proto = null;
    $items = rechIndex($db, $userId);
    foreach ($an['fiches'] as $rang => $x) {
        $f = $parNom[$x['nom']] ?? null;
        if (!$f) {
            continue;
        }
        $retenues[] = ['nom' => $f['nom'], 'cle' => $f['cle'], 'pourquoi' => $x['pourquoi']];
        $src = 'Fiche ' . mmNomCourt($f['nom']);
        foreach (phvBetaFicheMap() as $champ => $sec) {
            // fiche principale : 1 ligne par rubrique ; les suivantes ne complètent que les rubriques encore vides
            if ($rang > 0 && array_filter($lignes, fn($l) => $l['sec'] === $sec)) {
                continue;
            }
            foreach (array_slice(baLignes((string)($f[$champ] ?? '')), 0, 1) as $l) {
                $add($sec, $l, $src);
            }
        }
        // Plantes, huiles, compléments de la fiche : produit du cabinet si possible, sinon ligne de conseil
        $nb = 0;
        foreach (mmCiteesDans(($f['phytotherapie'] ?? '') . "\n" . ($f['complements'] ?? '') . "\n" . ($f['aromatherapie'] ?? '')) as $cleR => $r) {
            $al = mmVerifierLignes([$r['nom'] . ($r['section'] === 'micronutrition' ? ' en complément' : '')], $profil);
            $fort = array_values(array_filter($al, fn($a) => $a['niveau'] === 'fort'));
            if ($fort) {
                $ecartes[mmNomCourt($r['nom'])] = $fort[0]['texte'];
                continue;
            }
            if ($nb >= ($rang === 0 ? 3 : 1)) {
                continue;
            }
            $prod = null;
            foreach ($catalogue as $p) {
                if (in_array($cleR, $p['cles'], true)) {
                    $prod = $p;
                    break;
                }
            }
            if ($prod) {
                $add('produits', $prod['nom'] . ($prod['posologie'] ? ' : ' . $prod['posologie'] : ''), $src . ' · dans vos produits' . ($al ? ' · prudence : à vérifier' : ''), ['produit_id' => (int)$prod['id'], 'posologie' => (string)$prod['posologie']]);
            } else {
                $add('autres', mmLignePhv($r), $src . ($al ? ' · prudence : à vérifier' : ''), ['ressource' => $cleR]);
            }
            $nb++;
        }
        if ($rang === 0) {
            $nomCourt = mmNomCourt($f['nom']);
            foreach (rechChercher($items, $nomCourt, ['recette'], 1) as $re) {
                foreach (rechInsertion($re) as $sec => $t) {
                    $add($sec, $t, 'Recette de votre bibliothèque');
                }
            }
            $p = rechChercher($items, $nomCourt, ['protocole'], 1)[0] ?? null;
            if ($p && $p['score'] >= 2) {
                $proto = ['type' => 'protocole', 'cle' => $p['cle'], 'nom' => $p['nom']];
            }
        }
    }
    $ec = [];
    foreach ($ecartes as $nom => $pourquoi) {
        $ec[] = ['nom' => $nom, 'pourquoi' => $pourquoi];
    }
    return ['fiches' => $retenues, 'lignes' => $lignes, 'ecartes' => $ec, 'proto' => $proto];
}

/**
 * Préparer le PHV depuis les notes.
 * @return array proposition (fiches, lignes, ecartes, proto, source, ajout, credits, avertissement)
 * @throws RuntimeException
 */
function baPreparer(PDO $db, int $userId, array $phv, string $notes, bool $avecIa): array
{
    $notes = trim(mb_substr($notes, 0, 6000));
    if (mb_strlen($notes) < 10) {
        throw new RuntimeException('Écrivez quelques notes de séance (ou reprenez celles de la séance).');
    }
    $source = 'locale';
    $credits = 0;
    $avertissement = '';
    $an = null;
    if ($avecIa) {
        if ($refus = baRefusCliente($db, $userId, $phv)) {
            throw new RuntimeException($refus . ' Les suggestions sans IA restent possibles.');
        }
        if (!baIaDispo($userId)) {
            throw new RuntimeException("L'IA n'est pas disponible : utilisez les suggestions sans IA.");
        }
        $cout = iaPrixAction('biblio_phv');
        if (!iaPeutDebiter($db, $userId, $cout)) {
            throw new RuntimeException(iaMessageCreditsManquants($cout) . ' Les suggestions sans IA restent possibles, sans limite.');
        }
        $consultation = phvBetaConsultation($db, $phv['consultation_id'], $userId);
        $an = baAnalyseIA($db, $userId, iaPseudonymiser($notes, $consultation));
        if ($an['fiches']) {
            $source = 'ia';
            iaDebiter($db, $userId, 'biblio_phv', $cout, $phv['consultation_id'], 'Préparer un PHV');
            $credits = $cout;
        } else {
            $an = null;
            $avertissement = "L'IA n'a retenu aucune fiche : voici les suggestions sans IA (aucun crédit décompté).";
        }
    }
    $an = $an ?? baAnalyseLocale($notes);
    if (!$an['fiches']) {
        throw new RuntimeException('Aucune fiche ne correspond à ces notes. Ajoutez des mots du quotidien (sommeil, digestion, fatigue…).');
    }
    $connu = baProfilConnu($phv['profil']);
    $ajout = array_values(array_diff($an['profil'], $connu));
    $profil = baProfilEtendu($phv['profil'], $an['profil']);
    return baConstruire($db, $userId, $an, $profil) + ['source' => $source, 'ajout' => $ajout, 'credits' => $credits, 'avertissement' => $avertissement,
        'consultation_id' => $phv['consultation_id']];
}

/** Envoie au PHV les lignes cochées de la proposition. Renvoie le nombre de lignes ajoutées. */
function baEnvoyerLignes(PDO $db, int $userId, array $phv, array $prop, array $indexes): int
{
    $contenu = phvBetaContenu($db, $phv['consultation_id']);
    $donnees = ['sections' => $contenu['sections'], 'produits' => $contenu['produits'], 'fiches' => $contenu['fiches']];
    $n = 0;
    foreach ($indexes as $i) {
        $l = $prop['lignes'][(int)$i] ?? null;
        if (!$l) {
            continue;
        }
        if ($l['sec'] === 'produits' && !empty($l['produit_id'])) {
            if (!in_array((int)$l['produit_id'], array_map('intval', array_column($donnees['produits'], 'id')), true)) {
                $donnees['produits'][] = ['id' => (int)$l['produit_id'], 'posologie' => mb_substr((string)$l['posologie'], 0, 500), 'remarques' => ''];
                $n++;
            }
            continue;
        }
        if (!array_key_exists($l['sec'], $donnees['sections']) || str_contains((string)$donnees['sections'][$l['sec']], $l['texte'])) {
            continue;
        }
        $donnees['sections'][$l['sec']] = trim($donnees['sections'][$l['sec']] . "\n" . $l['texte']);
        $n++;
    }
    foreach ($prop['fiches'] as $f) {
        if (!in_array($f['nom'], $donnees['fiches'], true)) {
            $donnees['fiches'][] = $f['nom'];
        }
    }
    phvBetaEnregistrer($db, $phv['consultation_id'], $userId, $donnees);
    return $n;
}

/* ------------------------------------------------------------------ */
/* Poser une question                                                  */
/* ------------------------------------------------------------------ */

/** Extraits de la bibliothèque les plus proches d'un texte (pour fonder la réponse). */
function baExtraits(PDO $db, int $userId, string $texte, int $max = 10): array
{
    $res = [];
    foreach (rechChercher(rechIndex($db, $userId), mb_substr($texte, 0, 300), ['fiche', 'ressource', 'protocole', 'recette', 'modele', 'produit'], $max) as $it) {
        $corps = '';
        if ($it['type'] === 'ressource') {
            $r = mmListe()[$it['cle']] ?? [];
            foreach (['indication' => 'Indications', 'contre_indications' => 'Précautions', 'posologie' => 'Posologie'] as $k => $l) {
                if (trim((string)($r[$k] ?? '')) !== '') {
                    $corps .= "$l : " . mb_strimwidth(trim($r[$k]), 0, 500, '…') . "\n";
                }
            }
        } elseif ($it['type'] === 'fiche') {
            $f = fbListe('pathologie', $userId)[$it['cle']] ?? [];
            foreach (['description' => 'Description', 'conseils_alimentation' => 'Alimentation', 'conseils_stress' => 'Stress', 'conseils_routine' => 'Routine', 'phytotherapie' => 'Phytothérapie', 'complements' => 'Compléments'] as $k => $l) {
                if (trim((string)($f[$k] ?? '')) !== '') {
                    $corps .= "$l : " . mb_strimwidth(trim($f[$k]), 0, 400, '…') . "\n";
                }
            }
        } elseif (isset($it['biblio'])) {
            $corps = mb_strimwidth(trim($it['biblio']['voir']), 0, 600, '…');
        } elseif ($it['type'] === 'produit') {
            $corps = 'Produit du cabinet : ' . $it['info'];
        }
        $res[] = ['ref' => $it['type'] . ':' . $it['cle'], 'type' => $it['type'], 'cle' => $it['cle'], 'nom' => $it['nom'],
            'texte' => '### [' . $it['type'] . ':' . $it['cle'] . '] ' . RECH_TYPES[$it['type']] . ' — ' . $it['nom'] . "\n" . trim($corps)];
    }
    return $res;
}

/** Profil de la cliente, pseudonymisé, pour la consigne. */
function baProfilTexte(array $phv, ?array $consultation): string
{
    // nom retiré AVANT de couper le texte (un nom coupé ne serait plus reconnu)
    $sans = static fn(string $t, int $max): string => mb_strimwidth(iaPseudonymiser($t, $consultation ?: ['client_prenom' => $phv['prenom']]), 0, $max, '…');
    $p = $phv['profil'];
    $l = ['Client' . ($p['age'] !== null ? ' de ' . $p['age'] . ' ans' : '')];
    if ($p['grossesse']) { $l[] = 'enceinte'; }
    if ($p['allaitement']) { $l[] = 'allaite'; }
    $l[] = trim($p['traitements_ia']) !== '' ? 'traitements notés : ' . $sans($p['traitements_ia'], 300) : 'aucun traitement noté';
    if ($p['allergies'] !== '') { $l[] = 'allergies : ' . $sans($p['allergies'], 150); }
    return implode(' ; ', $l);
}

/** Puce d'un élément (avec la couleur d'alerte pour la cliente du PHV en cours). */
function baPuce(array $it, ?array $phv): array
{
    return ['type' => $it['type'], 'cle' => $it['cle'], 'nom' => $it['nom'], 'type_lib' => RECH_TYPES[$it['type']] ?? '',
        'alerte' => $it['type'] === 'ressource' ? brNiveauAlerte($phv, $it['cle']) : ''];
}

/**
 * Produits conseillés pour une question : produits du cabinet qui
 * contiennent une plante, une huile ou un complément cité (dans la réponse
 * ou les éléments reliés), puis ressources citées absentes du catalogue.
 * @return list<array{type:string,cle:string,nom:string,info:string,alerte:string,catalogue:bool}>
 */
function baProduitsConseilles(PDO $db, int $userId, string $texte, array $puces, ?array $phv): array
{
    $cles = array_keys(mmCiteesDans($texte));
    foreach ($puces as $p) {
        if ($p['type'] === 'ressource') {
            $cles[] = $p['cle'];
        }
    }
    $cles = array_values(array_unique($cles));
    $res = [];
    $vus = [];
    $alerte = static function (array $cs) use ($phv): string {
        $n = '';
        foreach ($cs as $c) {
            $a = brNiveauAlerte($phv, $c);
            if ($a === 'fort') {
                return 'fort';
            }
            $n = $a ?: $n;
        }
        return $n;
    };
    try {
        $st = $db->prepare("SELECT id, nom, laboratoire, posologie FROM produits WHERE user_id = ? AND actif = 1 ORDER BY nom");
        $st->execute([$userId]);
        $catalogue = $st->fetchAll();
    } catch (PDOException $e) {
        $catalogue = [];
    }
    $direct = array_map(fn($p) => (string)$p['cle'], array_filter($puces, fn($p) => $p['type'] === 'produit'));
    $couvertes = [];
    foreach ($catalogue as $p) {
        $sesCles = array_keys(mmCiteesDans((string)$p['nom']));
        $communes = array_intersect($sesCles, $cles);
        if (!$communes && !in_array((string)$p['id'], $direct, true)) {
            continue;
        }
        $couvertes = array_merge($couvertes, $communes);
        $info = trim(implode(' · ', array_filter([(string)($p['laboratoire'] ?? ''), (string)($p['posologie'] ?? '')])));
        $res[] = ['type' => 'produit', 'cle' => (string)$p['id'], 'nom' => (string)$p['nom'], 'info' => $info, 'alerte' => $alerte($sesCles), 'catalogue' => true];
        $vus['p' . $p['id']] = true;
    }
    $mm = mmListe();
    foreach ($cles as $c) {
        if (in_array($c, $couvertes, true) || !isset($mm[$c]) || !in_array($mm[$c]['section'] ?? '', mmSectionsConseil(), true)) {
            continue;
        }
        $res[] = ['type' => 'ressource', 'cle' => $c, 'nom' => mmNomCourt($mm[$c]['nom']), 'info' => MM_SECTIONS[$mm[$c]['section']] ?? '', 'alerte' => $alerte([$c]), 'catalogue' => false];
    }
    // les produits à écarter pour la cliente en dernier
    usort($res, fn($a, $b) => [$a['alerte'] === 'fort', !$a['catalogue']] <=> [$b['alerte'] === 'fort', !$b['catalogue']]);
    return array_slice($res, 0, 15);
}

/**
 * Question à la bibliothèque : réponse de l'IA si possible (crédits, accord
 * pour le contexte de la cliente), sinon recherche dans la bibliothèque.
 * @return array{texte:string, source:string, puces:list<array>, prudence:string, credits:int, note:string, question:string}
 * @throws RuntimeException
 */
function baQuestion(PDO $db, int $userId, string $question, ?array $phv): array
{
    $question = trim(mb_substr($question, 0, 600));
    if (mb_strlen($question) < 4) {
        throw new RuntimeException('Écrivez votre question (quelques mots suffisent).');
    }
    $consultation = $phv ? phvBetaConsultation($db, $phv['consultation_id'], $userId) : null;
    $q = $consultation ? iaPseudonymiser($question, $consultation) : $question;
    $extraits = baExtraits($db, $userId, $q);
    $base = ['question' => $question, 'prudence' => '', 'credits' => 0, 'note' => ''];
    $locale = function (string $note) use ($db, $userId, $extraits, $phv, $base) {
        $puces = array_map(fn($e) => baPuce($e, $phv), $extraits);
        return $base + ['source' => 'locale', 'note' => $note, 'puces' => $puces, 'produits' => baProduitsConseilles($db, $userId, '', $puces, $phv),
            'texte' => $puces ? 'Voici ce que votre bibliothèque contient sur ce sujet. Ouvrez les éléments ci-dessous' . ($phv ? ' ; les couleurs tiennent compte de la fiche de ' . rtrim(brNomCliente($phv), '.') . '.' : '.')
                : 'Rien dans votre bibliothèque ne correspond à cette question. Essayez d\'autres mots.'];
    };
    if (!$extraits) {
        return $locale('');
    }
    if (!baIaDispo($userId)) {
        return $locale('');
    }
    $cout = iaPrixAction('biblio_question');
    if (!iaPeutDebiter($db, $userId, $cout)) {
        return $locale('Crédits IA épuisés : recherche dans votre bibliothèque, sans IA.');
    }
    $avecProfil = $phv && baRefusCliente($db, $userId, $phv) === null;
    $consigne = "Question de la naturopathe : « $q »\n\n"
        . ($avecProfil ? 'Contexte (pseudonymisé) : ' . baProfilTexte($phv, $consultation) . "\n\n" : '')
        . "Réponds UNIQUEMENT à partir des extraits de SA bibliothèque ci-dessous ; si l'information n'y est pas, dis-le simplement. "
        . "Au plus 5 phrases, en français simple, sans diagnostic. Cite dans « references » les identifiants entre crochets des extraits utilisés. "
        . "Si une précaution concerne le contexte, mets-la dans « prudence » (sinon chaîne vide).\n\n"
        . implode("\n\n", array_column($extraits, 'texte'));
    $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['reponse', 'references', 'prudence'], 'properties' => [
        'reponse' => ['type' => 'string'], 'prudence' => ['type' => 'string'],
        'references' => ['type' => 'array', 'items' => ['type' => 'string']],
    ]];
    $json = iaAppeler($userId, null, 'biblio_question', $consigne, $schema, 'low', 2000);
    $reponse = trim((string)($json['reponse'] ?? ''));
    if ($reponse === '') {
        return $locale("L'IA n'a pas répondu : recherche dans votre bibliothèque (aucun crédit décompté).");
    }
    $parRef = array_column($extraits, null, 'ref');
    $puces = [];
    foreach ((array)($json['references'] ?? []) as $r) {
        if (isset($parRef[$r])) {
            $puces[] = baPuce($parRef[$r], $phv);
        }
    }
    iaDebiter($db, $userId, 'biblio_question', $cout, $phv['consultation_id'] ?? null, 'Question à la bibliothèque');
    $puces = $puces ?: array_map(fn($e) => baPuce($e, $phv), array_slice($extraits, 0, 5));
    return ['question' => $question, 'source' => 'ia', 'texte' => $reponse, 'puces' => $puces,
        'produits' => baProduitsConseilles($db, $userId, $reponse, $puces, $phv),
        'prudence' => trim((string)($json['prudence'] ?? '')), 'credits' => $cout,
        'note' => $phv ? ($avecProfil ? 'Contexte de ' . rtrim(brNomCliente($phv), '.') . ' pris en compte, sans son nom.' : 'Sans le contexte de ' . rtrim(brNomCliente($phv), '.') . ' (accord non recueilli en séance).') : ''];
}

/* ------------------------------------------------------------------ */
/* PHV en cours : lignes, vérification, langage simple                 */
/* ------------------------------------------------------------------ */

/** Lignes du PHV par rubrique, et produits (pour le tiroir). */
function baContenuPhv(PDO $db, int $userId, array $phv): array
{
    $contenu = phvBetaContenu($db, $phv['consultation_id']);
    $parts = [];
    foreach ($contenu['sections'] as $k => $t) {
        $l = array_values(array_filter(array_map('trim', preg_split('/\R/u', (string)$t)), fn($x) => $x !== ''));
        if ($l) {
            $parts[$k] = $l;
        }
    }
    $produits = [];
    $ids = array_map('intval', array_column($contenu['produits'], 'id'));
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $db->prepare("SELECT id, nom FROM produits WHERE user_id = ? AND id IN ($in)");
        $st->execute(array_merge([$userId], $ids));
        $noms = array_column($st->fetchAll(), 'nom', 'id');
        foreach ($contenu['produits'] as $p) {
            if (isset($noms[(int)$p['id']])) {
                $produits[] = ['id' => (int)$p['id'], 'nom' => $noms[(int)$p['id']], 'posologie' => trim((string)($p['posologie'] ?? ''))];
            }
        }
    }
    return ['parts' => $parts, 'produits' => $produits, 'fiches' => $contenu['fiches'],
        'nb' => array_sum(array_map('count', $parts)) + count($produits)];
}

/** Retire une ligne (texte exact) d'une rubrique, ou un produit. */
function baRetirer(PDO $db, int $userId, array $phv, string $sec, string $texte, int $produitId = 0): bool
{
    $contenu = phvBetaContenu($db, $phv['consultation_id']);
    $donnees = ['sections' => $contenu['sections'], 'produits' => $contenu['produits'], 'fiches' => $contenu['fiches']];
    if ($produitId > 0) {
        $avant = count($donnees['produits']);
        $donnees['produits'] = array_values(array_filter($donnees['produits'], fn($p) => (int)$p['id'] !== $produitId));
        $ok = count($donnees['produits']) < $avant;
    } else {
        if (!array_key_exists($sec, $donnees['sections'])) {
            return false;
        }
        $lignes = preg_split('/\R/u', (string)$donnees['sections'][$sec]);
        $i = array_search($texte, array_map('trim', $lignes), true);
        if ($i === false) {
            return false;
        }
        unset($lignes[$i]);
        $donnees['sections'][$sec] = trim(implode("\n", $lignes));
        $ok = true;
    }
    if ($ok) {
        phvBetaEnregistrer($db, $phv['consultation_id'], $userId, $donnees);
    }
    return $ok;
}

/**
 * Vérification sans IA.
 * @return list<array{niveau:string,texte:string}> niveau : fort | info | conseil | ok
 */
function baVerifierPhv(PDO $db, int $userId, array $phv): array
{
    $c = baContenuPhv($db, $userId, $phv);
    $titres = phvBetaSections();
    $nomC = rtrim(brNomCliente($phv), '.');
    $L = [];
    // 1. Contre-indications des plantes, huiles et compléments cités (lignes + produits)
    $lignesTout = [];
    foreach ($c['parts'] as $k => $ls) {
        foreach ($ls as $l) {
            $lignesTout[] = $l;
        }
    }
    foreach ($c['produits'] as $p) {
        $lignesTout[] = $p['nom'];
    }
    $compte = [];
    $citees = [];
    foreach ($lignesTout as $l) {
        foreach (mmCiteesDans($l) as $cle => $r) {
            $compte[$cle] = ($compte[$cle] ?? 0) + 1;
            $citees[$cle] = $r;
        }
    }
    // ce qui est noté « à limiter » n'est pas un conseil
    $conseils = array_column($c['produits'], 'nom');
    foreach ($c['parts'] as $k => $ls) {
        $conseils = $k === 'limiter' ? $conseils : array_merge($conseils, $ls);
    }
    foreach (mmVerifierLignes($conseils, $phv['profil']) as $a) {
        $L[] = ['niveau' => $a['niveau'], 'texte' => $a['nom'] . ' : ' . $a['texte']];
    }
    // 2. Effet sérotoninergique cumulé, doublons
    $sero = array_filter($citees, fn($r) => preg_match('/griffonia|millepertuis|safran|tryptophane|5.?htp|rhodiola/', mmSansAccents($r['nom'])));
    if (count($sero) >= 2) {
        $L[] = ['niveau' => 'info', 'texte' => 'Effet sérotoninergique cumulé possible : ' . implode(' + ', array_map(fn($r) => mmNomCourt($r['nom']), $sero))];
    }
    foreach ($compte as $cle => $n) {
        if ($n > 1) {
            $L[] = ['niveau' => 'info', 'texte' => 'Doublon : ' . mmNomCourt($citees[$cle]['nom']) . ' apparaît dans ' . $n . ' lignes'];
        }
    }
    // 3. Produits
    if (count($c['produits']) > 5) {
        $L[] = ['niveau' => 'info', 'texte' => count($c['produits']) . ' produits conseillés : pensez à prioriser pour l\'observance'];
    }
    foreach ($c['produits'] as $p) {
        if ($p['posologie'] === '') {
            $L[] = ['niveau' => 'conseil', 'texte' => 'Posologie et durée à préciser pour « ' . $p['nom'] . ' »'];
        }
    }
    // 4. Formulations à éviter, « à préciser »
    $motifs = [
        '/\b(gu[ée]ri[rst]?|gu[ée]rison)\b/iu' => 'promesse de guérison',
        '/\b(soigne[rz]?|traite[rz]? (votre|la|le|les))\b/iu' => 'vocabulaire de soin médical',
        '/\bdiagnosti/iu' => 'mot « diagnostic »',
        '/\b(arr[êe]te[rz]?|diminue[rz]?|remplace[rz]?)\b[^.\n]{0,40}\b(traitement|m[ée]dicament)/iu' => 'conseil sur un traitement médical',
    ];
    foreach ($c['parts'] as $k => $ls) {
        $lib = $titres[$k][1] ?? $titres[$k][0];
        foreach ($ls as $l) {
            foreach ($motifs as $re => $quoi) {
                if (preg_match($re, $l, $m)) {
                    $L[] = ['niveau' => 'info', 'texte' => 'Formulation dans « ' . $lib . ' » : ' . $quoi . ' (« ' . $m[0] . ' »). La naturopathie accompagne, elle ne soigne pas.'];
                }
            }
            if (str_contains($l, 'à préciser')) {
                $L[] = ['niveau' => 'conseil', 'texte' => 'Dans « ' . $lib . ' » : durée ou forme encore « à préciser »'];
            }
        }
    }
    // 5. Structure
    if (empty($c['parts']['objectifs'])) {
        $L[] = ['niveau' => 'conseil', 'texte' => 'Aucun objectif : le PHV sera plus parlant avec 1 ou 2 objectifs'];
    }
    if (!array_intersect_key($c['parts'], array_flip(['menu_petitdej', 'menu_dejeuner', 'menu_collation', 'menu_diner']))) {
        $L[] = ['niveau' => 'conseil', 'texte' => 'Menu type vide : une recette de votre bibliothèque peut aider'];
    }
    $p = $phv['profil'];
    if (!$p['grossesse'] && !$p['allaitement'] && $p['traitements'] === '' && $p['allergies'] === '') {
        $L[] = ['niveau' => 'conseil', 'texte' => 'La fiche de ' . $nomC . ' ne mentionne ni traitement, ni allergie, ni grossesse : si ce n\'est pas vérifié, complétez-la, les alertes en dépendent'];
    }
    $ordre = ['fort' => 0, 'info' => 1, 'conseil' => 2];
    usort($L, fn($a, $b) => $ordre[$a['niveau']] <=> $ordre[$b['niveau']]);
    return $L ?: [['niveau' => 'ok', 'texte' => 'Rien à signaler pour ' . $nomC . '.']];
}

/**
 * Langage simple, ligne à ligne (hors produits) : renvoie l'avant / après.
 * @return array{items:list<array{sec:string,avant:string,apres:string}>, credits:int}
 * @throws RuntimeException
 */
function baLangageSimple(PDO $db, int $userId, array $phv): array
{
    if ($refus = baRefusCliente($db, $userId, $phv)) {
        throw new RuntimeException($refus);
    }
    if (!baIaDispo($userId)) {
        throw new RuntimeException("L'IA n'est pas disponible pour le moment.");
    }
    $c = baContenuPhv($db, $userId, $phv);
    $lignes = [];
    foreach ($c['parts'] as $sec => $ls) {
        foreach ($ls as $l) {
            $lignes[] = ['sec' => $sec, 'avant' => $l];
        }
    }
    if (!$lignes) {
        throw new RuntimeException('Ajoutez d\'abord des conseils au PHV.');
    }
    $lignes = array_slice($lignes, 0, 80);
    $cout = iaPrixAction('langage_simple');
    if (!iaPeutDebiter($db, $userId, $cout)) {
        throw new RuntimeException(iaMessageCreditsManquants($cout));
    }
    $consultation = phvBetaConsultation($db, $phv['consultation_id'], $userId);
    $txt = [];
    foreach ($lignes as $i => $l) {
        $txt[] = $i . '. ' . iaPseudonymiser($l['avant'], $consultation);
    }
    $consigne = "Réécris chaque conseil d'un programme d'hygiène vitale pour qu'un client le comprenne facilement : phrases courtes, "
        . "vouvoiement, sans jargon, sans changer le sens ni les doses, sans rien ajouter. Pas de diagnostic. "
        . "Si une ligne est déjà simple, recopie-la telle quelle.\n\n" . implode("\n", $txt);
    $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['lignes'], 'properties' => [
        'lignes' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['i', 'texte'],
            'properties' => ['i' => ['type' => 'integer'], 'texte' => ['type' => 'string']]]],
    ]];
    $json = iaAppeler($userId, null, 'langage_simple', $consigne, $schema, 'low', 6000);
    $items = [];
    foreach ((array)($json['lignes'] ?? []) as $o) {
        $i = (int)($o['i'] ?? -1);
        $t = trim(mb_substr((string)($o['texte'] ?? ''), 0, 600));
        if (isset($lignes[$i]) && $t !== '' && $t !== $lignes[$i]['avant']) {
            $items[] = $lignes[$i] + ['apres' => $t];
        }
    }
    if (!$items) {
        throw new RuntimeException('Le PHV est déjà en langage simple : rien à changer (aucun crédit décompté).');
    }
    iaDebiter($db, $userId, 'langage_simple', $cout, $phv['consultation_id'], 'PHV en langage simple');
    return ['items' => $items, 'credits' => $cout, 'consultation_id' => $phv['consultation_id']];
}

/** Applique l'avant / après : chaque ligne d'origine est remplacée par sa version simple. */
function baAppliquerSimple(PDO $db, int $userId, array $phv, array $items): int
{
    $contenu = phvBetaContenu($db, $phv['consultation_id']);
    $sections = $contenu['sections'];
    $n = 0;
    foreach ($items as $it) {
        if (!array_key_exists($it['sec'], $sections)) {
            continue;
        }
        $lignes = preg_split('/\R/u', (string)$sections[$it['sec']]);
        foreach ($lignes as $j => $l) {
            if (trim($l) === $it['avant']) {
                $lignes[$j] = $it['apres'];
                $n++;
                break;
            }
        }
        $sections[$it['sec']] = implode("\n", $lignes);
    }
    phvBetaEnregistrer($db, $phv['consultation_id'], $userId, ['sections' => $sections, 'produits' => $contenu['produits'], 'fiches' => $contenu['fiches']]);
    return $n;
}
