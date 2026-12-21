<?php
/**
 * Bibliothèque reliée : le « PHV en cours » (dernier PHV ouvert par le
 * praticien), les liens entre rubriques (fiche pathologie ↔ ressources,
 * protocoles, recettes, produits) et l'envoi d'un élément dans le PHV en cours.
 *
 * Les alertes de sécurité tiennent compte de la fiche de la cliente du PHV en
 * cours (grossesse, allaitement, âge, traitements, allergies).
 */
require_once __DIR__ . '/recherche.php';

/** Mémorise le PHV ouvert (appelé par la page du PHV). */
function brDefinirPhvEnCours(int $consultId): void
{
    $_SESSION['phv_en_cours'] = $consultId;
}

function brOublierPhvEnCours(): void
{
    unset($_SESSION['phv_en_cours']);
}

/**
 * PHV en cours du praticien, ou null.
 * @return array{consultation_id:int, client_id:int, prenom:string, initiale:string, motif:string, date:string, profil:array}|null
 */
function brPhvEnCours(PDO $db, int $userId): ?array
{
    static $cache = null;
    $id = (int)($_SESSION['phv_en_cours'] ?? 0);
    if ($id <= 0) {
        return null;
    }
    if ($cache !== null && $cache['consultation_id'] === $id) {
        return $cache;
    }
    $c = phvBetaConsultation($db, $id, $userId);
    if (!$c) {
        brOublierPhvEnCours();
        return null;
    }
    return $cache = [
        'consultation_id' => $id,
        'client_id' => (int)$c['client_id'],
        'prenom' => (string)$c['client_prenom'],
        'initiale' => mb_substr((string)$c['client_nom'], 0, 1),
        'motif' => (string)($c['motif'] ?? ''),
        'date' => (string)($c['date_consultation'] ?? ''),
        'profil' => mmProfil($db, (int)$c['client_id'], $userId),
    ];
}

/** Nom affiché de la cliente du PHV en cours (prénom + initiale). */
function brNomCliente(array $phv): string
{
    return trim($phv['prenom'] . ' ' . ($phv['initiale'] !== '' ? $phv['initiale'] . '.' : ''));
}

/** Points de profil retenus pour les alertes, en clair (pour le bandeau). */
function brResumeProfil(array $profil): array
{
    $p = [];
    if ($profil['grossesse']) { $p[] = 'grossesse'; }
    if ($profil['allaitement']) { $p[] = 'allaitement'; }
    if ($profil['age'] !== null) { $p[] = $profil['age'] . ' ans'; }
    if ($profil['traitements'] !== '') { $p[] = 'traitement en cours'; }
    if ($profil['allergies'] !== '') { $p[] = 'allergies'; }
    return $p;
}

/** Niveau d'alerte d'une ressource pour la cliente du PHV en cours : 'fort', 'info' ou ''. */
function brNiveauAlerte(?array $phv, string $cleRessource): string
{
    if (!$phv) {
        return '';
    }
    $r = mmListe()[$cleRessource] ?? null;
    if (!$r) {
        return '';
    }
    $al = mmAlertes($r, $phv['profil']);
    return in_array('fort', array_column($al, 'niveau'), true) ? 'fort' : ($al ? 'info' : '');
}

/** Élément de l'index de recherche (type + clé), ou null. */
function brElement(PDO $db, int $userId, string $type, string $cle): ?array
{
    foreach (rechIndex($db, $userId) as $it) {
        if ($it['type'] === $type && $it['cle'] === $cle) {
            return $it;
        }
    }
    return null;
}

/**
 * Éléments reliés à une fiche pathologie ou une ressource.
 * @return array type => liste d'éléments (type, cle, nom, info, alerte)
 */
function brRelies(PDO $db, int $userId, string $type, string $cle, ?array $phv = null, int $parType = 6): array
{
    $res = [];
    $vus = [$type . '|' . $cle => true];
    $ajouter = static function (array $it) use (&$res, &$vus, $phv, $parType) {
        $k = $it['type'] . '|' . $it['cle'];
        if (isset($vus[$k]) || count($res[$it['type']] ?? []) >= $parType) {
            return;
        }
        $vus[$k] = true;
        $res[$it['type']][] = ['type' => $it['type'], 'cle' => $it['cle'], 'nom' => $it['nom'], 'info' => $it['info'],
            'alerte' => $it['type'] === 'ressource' ? brNiveauAlerte($phv, $it['cle']) : ''];
    };
    $items = rechIndex($db, $userId);

    if ($type === 'fiche') {
        $f = fbListe('pathologie', $userId)[$cle] ?? null;
        if (!$f) {
            return [];
        }
        // 1. Ressources citées dans la fiche (phyto, aroma, compléments…)
        $texte = implode("\n", array_map(fn($k) => (string)($f[$k] ?? ''), ['phytotherapie', 'aromatherapie', 'complements', 'conseils_alimentation', 'aliments_privilegier', 'conseils_stress', 'conseils_activite']));
        $norm = ' ' . rechNorm($texte) . ' ';
        foreach (mmListe() as $k => $r) {
            $court = rechNorm(mmNomCourt($r['nom']));
            if (mb_strlen($court) >= 4 && str_contains($norm, ' ' . $court . ' ')) {
                $it = ['type' => 'ressource', 'cle' => $k, 'nom' => $r['nom'], 'info' => trim((MM_SECTIONS[$r['section']] ?? $r['section']) . ' · ' . $r['categorie'], ' ·')];
                $ajouter($it);
            }
        }
        // 2. Le reste par le nom de la fiche (synonymes compris)
        foreach (rechChercher($items, $f['nom'], ['ressource', 'protocole', 'recette', 'produit', 'modele'], 40) as $it) {
            if ($it['score'] >= 2) {
                $ajouter($it);
            }
        }
    } elseif ($type === 'ressource') {
        $r = mmListe()[$cle] ?? null;
        if (!$r) {
            return [];
        }
        $court = rechNorm(mmNomCourt($r['nom']));
        // 1. Fiches pathologies qui citent cette ressource
        foreach (fbListe('pathologie', $userId) as $k => $f) {
            $t = ' ' . rechNorm(implode(' ', array_map(fn($c) => (string)($f[$c] ?? ''), ['phytotherapie', 'aromatherapie', 'complements', 'conseils_alimentation', 'aliments_privilegier']))) . ' ';
            if (mb_strlen($court) >= 4 && str_contains($t, ' ' . $court . ' ')) {
                $ajouter(['type' => 'fiche', 'cle' => $k, 'nom' => $f['nom'], 'info' => (string)($f['systeme'] ?? '')]);
            }
        }
        // 2. Produits, protocoles, recettes, ensembles de conseils qui la citent
        foreach (rechChercher($items, mmNomCourt($r['nom']), ['produit', 'protocole', 'recette', 'modele'], 20) as $it) {
            $ajouter($it);
        }
        // 3. Fiches pathologies proches de ses indications
        if (count($res['fiche'] ?? []) < 3 && trim((string)($r['indication'] ?? '')) !== '') {
            $premiere = trim(preg_split('/\R|,|;/u', (string)$r['indication'])[0]);
            foreach (rechChercher($items, $premiere, ['fiche'], 5) as $it) {
                if ($it['score'] >= 2) {
                    $ajouter($it);
                }
            }
        }
    } else {
        $it = brElement($db, $userId, $type, $cle);
        if ($it) {
            foreach (rechChercher($items, $it['nom'], ['fiche', 'ressource', 'protocole', 'recette', 'produit'], 20) as $x) {
                if ($x['score'] >= 2) {
                    $ajouter($x);
                }
            }
        }
    }
    // ordre d'affichage stable
    $ordre = array_flip(['fiche', 'ressource', 'protocole', 'recette', 'produit', 'modele']);
    uksort($res, fn($a, $b) => ($ordre[$a] ?? 9) <=> ($ordre[$b] ?? 9));
    return $res;
}

/** Lien vers la page d'un élément de la bibliothèque. */
function brLien(string $type, string $cle): string
{
    switch ($type) {
        case 'fiche': return url('fiche-view', ['cle' => $cle]);
        case 'ressource': return url('ressource-view', ['cle' => $cle]);
        case 'protocole': return url('protocole-edit', ['id' => $cle]);
        case 'recette': return url('recette-edit', ['id' => $cle]);
        case 'produit': return url('produit-edit', ['id' => $cle]);
        case 'modele': return url('phv-template-edit', ['id' => $cle]);
    }
    return url('ressources');
}

/**
 * Ajoute un élément au PHV en cours (à la suite des sections concernées,
 * sans doublon). Renvoie un message pour le praticien.
 * @throws RuntimeException
 */
function brEnvoyerAuPhv(PDO $db, int $userId, array $phv, string $type, string $cle): string
{
    $it = brElement($db, $userId, $type, $cle);
    if (!$it) {
        throw new RuntimeException('Élément introuvable dans votre bibliothèque.');
    }
    $contenu = phvBetaContenu($db, $phv['consultation_id']);
    $donnees = ['sections' => $contenu['sections'], 'produits' => $contenu['produits'], 'fiches' => $contenu['fiches']];
    $titres = phvBetaSections();
    $ajouts = [];

    if ($type === 'produit') {
        if (in_array((int)$cle, array_map('intval', array_column($donnees['produits'], 'id')), true)) {
            return '« ' . $it['nom'] . ' » est déjà dans le PHV de ' . rtrim(brNomCliente($phv), '.') . '.';
        }
        $donnees['produits'][] = ['id' => (int)$cle, 'posologie' => '', 'remarques' => ''];
        $ajouts[] = 'Compléments';
    } else {
        $insertion = $type === 'ressource' ? rechInsertion($it, mmListe()[$cle] ?? null)
            : ($type === 'fiche' ? rechInsertion($it, fbListe('pathologie', $userId)[$cle] ?? []) : rechInsertion($it));
        if ($type === 'fiche' && !in_array($it['nom'], $donnees['fiches'], true)) {
            $donnees['fiches'][] = $it['nom'];
        }
        foreach ($insertion as $sec => $texte) {
            $texte = trim((string)$texte);
            if (!isset($donnees['sections'][$sec]) || $texte === '') {
                continue;
            }
            $avant = (string)$donnees['sections'][$sec];
            if (str_contains($avant, $texte)) {
                continue;
            }
            $donnees['sections'][$sec] = trim($avant . "\n" . $texte);
            $ajouts[] = $titres[$sec][1] ?? $titres[$sec][0];
        }
        if (!$ajouts && $type !== 'fiche') {
            return '« ' . $it['nom'] . ' » est déjà dans le PHV de ' . brNomCliente($phv) . ' (ou n\'a rien à y ajouter).';
        }
    }
    phvBetaEnregistrer($db, $phv['consultation_id'], $userId, $donnees);
    $ajouts = array_values(array_unique($ajouts));
    return '« ' . $it['nom'] . ' » ajouté au PHV de ' . brNomCliente($phv)
        . ($ajouts ? ' (' . implode(', ', $ajouts) . ')' : ' (fiche liée)') . '. Vous pourrez l\'adapter dans le PHV.';
}

/** Petit bouton « + PHV » pour une liste (vide s'il n'y a pas de PHV en cours). */
function brBoutonPhv(?array $phv, string $type, string $cle, string $pageRetour): string
{
    if (!$phv) {
        return '';
    }
    return '<form method="POST" style="display:inline">'
        . '<input type="hidden" name="action" value="biblio-phv"><input type="hidden" name="op" value="envoyer">'
        . '<input type="hidden" name="type" value="' . e($type) . '"><input type="hidden" name="cle" value="' . e($cle) . '">'
        . '<input type="hidden" name="retour" value="' . e('page=' . $pageRetour) . '">'
        . '<button type="submit" class="btn btn-primary btn-sm" title="Ajouter au PHV de ' . e(brNomCliente($phv)) . '">+ PHV</button></form>';
}
