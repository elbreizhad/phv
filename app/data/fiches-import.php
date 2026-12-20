<?php
/**
 * Import d'une fiche (ou de plusieurs) depuis un PDF : l'IA lit le document
 * et le range dans les champs de la bibliothèque. Les fiches créées sont
 * marquées « à relire » jusqu'à ce que le praticien les enregistre.
 * Le PDF n'est pas conservé.
 */
require_once __DIR__ . '/ia.php';
require_once __DIR__ . '/fiches-biblio.php';
require_once __DIR__ . '/matiere-medicale.php';
require_once __DIR__ . '/formules.php';

const FI_TAILLE_MAX = 15 * 1024 * 1024;
const FI_PAGES_MAX = 40;
const FI_DUREE_ATTENTE = 1800; // un PDF analysé attend la confirmation 30 minutes au plus

/** Accès : IA configurée, et formule Pro ou plus (ou administration). */
function fiAcces(int $userId): bool
{
    return iaCle() !== null && iaConfig()['active'] && PHP_VERSION_ID >= 80100 && (isAdmin() || formuleAuMoins($userId, 'pro'));
}

/** Quota mensuel d'import en pages (0 = illimité ; administration : illimité). */
function fiQuotaPages(): int
{
    return isAdmin() ? 0 : (int)iaConfig()['import_pages_mois'];
}

function fiPagesMois(PDO $db, int $userId): int
{
    try {
        $st = $db->prepare("SELECT COALESCE(SUM(pages), 0) FROM ia_imports WHERE user_id = ? AND created_at >= ?");
        $st->execute([$userId, date('Y-m-01 00:00:00')]);
        return (int)$st->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}

/** Pages restantes ce mois-ci (null = illimité). */
function fiPagesRestantes(PDO $db, int $userId): ?int
{
    $q = fiQuotaPages();
    return $q > 0 ? max(0, $q - fiPagesMois($db, $userId)) : null;
}

/**
 * Nombre de pages d'un PDF, lu dans sa structure (sans outil externe).
 * @return array [pages, exact] ; si la structure est compressée, estimation d'après la taille.
 */
function fiCompterPages(string $donnees): array
{
    $max = 0;
    if (preg_match_all('#/Type\s*/Pages\b[^>]*?/Count\s+(\d+)#s', $donnees, $m)) {
        $max = max(array_map('intval', $m[1]));
    }
    if (preg_match_all('#/Count\s+(\d+)[^>]*?/Type\s*/Pages\b#s', $donnees, $m)) {
        $max = max($max, ...array_map('intval', $m[1]));
    }
    $feuilles = preg_match_all('#/Type\s*/Page(?![a-zA-Z])#', $donnees);
    $pages = max($max, (int)$feuilles);
    if ($pages > 0) {
        return [$pages, true];
    }
    return [max(1, (int)ceil(strlen($donnees) / 150000)), false];
}

/** Coût estimé (dollars) d'un import, pour l'administration. */
function fiCoutEstime(int $pages, string $modele): float
{
    return iaCout(2500 + 3000 * $pages, 1500 + 700 * $pages, $modele);
}

/** Modèle et usage selon la longueur du document. */
function fiModele(int $pages): array
{
    $long = $pages > (int)iaConfig()['import_seuil_pages'];
    return $long ? ['import_fiche_long', iaConfig()['modele_import_long']] : ['import_fiche', iaConfig()['modele_import']];
}

/**
 * Étape 1 : contrôle le PDF, compte ses pages et le met de côté en attendant
 * la confirmation (fichier temporaire hors du site, référencé en session).
 * @throws RuntimeException
 */
function fiPreparer(PDO $db, int $userId, string $tmp, string $nomFichier, string $type, bool $commune): array
{
    fiAnnuler();
    foreach (glob(rtrim(sys_get_temp_dir(), '/') . '/nv-import-*.pdf') ?: [] as $vieux) {
        if (@filemtime($vieux) < time() - 2 * FI_DUREE_ATTENTE) {
            @unlink($vieux); // imports abandonnés
        }
    }
    $donnees = (string)file_get_contents($tmp);
    if (strlen($donnees) > FI_TAILLE_MAX || !str_starts_with($donnees, '%PDF')) {
        throw new RuntimeException('Fichier refusé : un PDF de 15 Mo maximum.');
    }
    [$pages, $exact] = fiCompterPages($donnees);
    if ($pages > FI_PAGES_MAX) {
        throw new RuntimeException("Ce document fait $pages pages : l'import est limité à " . FI_PAGES_MAX . " pages par fichier. Découpez-le (par exemple une plante ou un chapitre par fichier) puis importez chaque partie.");
    }
    $reste = fiPagesRestantes($db, $userId);
    if ($reste !== null && $pages > $reste) {
        throw new RuntimeException("Ce document fait $pages pages mais il vous reste $reste page(s) d'import ce mois-ci (quota de " . fiQuotaPages() . " pages, renouvelé le 1er du mois).");
    }
    $chemin = rtrim(sys_get_temp_dir(), '/') . '/nv-import-' . bin2hex(random_bytes(16)) . '.pdf';
    if (!@move_uploaded_file($tmp, $chemin) && !@rename($tmp, $chemin)) {
        throw new RuntimeException("Impossible de préparer le fichier. Réessayez.");
    }
    @chmod($chemin, 0600);
    [, $modele] = fiModele($pages);
    $attente = ['chemin' => $chemin, 'nom' => mb_substr($nomFichier, 0, 120), 'pages' => $pages, 'exact' => $exact, 'type' => $type,
        'commune' => $commune, 'user' => $userId, 'expire' => time() + FI_DUREE_ATTENTE, 'modele' => $modele];
    $_SESSION['fiche_import'] = $attente;
    return $attente;
}

/** Import en attente de confirmation pour ce praticien, ou null. */
function fiEnAttente(int $userId): ?array
{
    $a = $_SESSION['fiche_import'] ?? null;
    if (!$a || $a['user'] !== $userId || $a['expire'] < time() || !is_file($a['chemin'])) {
        if ($a) {
            fiAnnuler();
        }
        return null;
    }
    return $a;
}

function fiAnnuler(): void
{
    $a = $_SESSION['fiche_import'] ?? null;
    if ($a && !empty($a['chemin']) && str_starts_with(basename($a['chemin']), 'nv-import-')) {
        @unlink($a['chemin']);
    }
    unset($_SESSION['fiche_import']);
}

const FI_SYSTEME = "Tu ranges des documents de naturopathie (fiches de cours, monographies de plantes, fiches pathologies) dans les champs d'une bibliothèque de fiches. "
    . "Règles : recopie fidèlement le contenu du document, en français ; n'invente rien et ne complète pas avec tes propres connaissances ; "
    . "garde exactement les posologies, dosages, durées, contre-indications et précautions du document ; laisse vide un champ absent du document ; "
    . "garde les retours à la ligne entre les éléments d'une liste (un élément par ligne, sans puce) ; ignore les en-têtes, pieds de page, numéros de page et mentions de copyright.";

/**
 * Étape 2 : l'IA lit le PDF mis de côté et crée les fiches. Les pages ne
 * sont décomptées du quota que si l'import réussit.
 * @return array fiches créées : [['type' => …, 'cle' => …, 'nom' => …], …]
 * @throws RuntimeException
 */
function fiImporterPdf(PDO $db, int $userId, array $attente): array
{
    $reste = fiPagesRestantes($db, $userId);
    if ($reste !== null && $attente['pages'] > $reste) {
        throw new RuntimeException("Il ne vous reste que $reste page(s) d'import ce mois-ci.");
    }
    $donnees = (string)file_get_contents($attente['chemin']);
    $typeVoulu = $attente['type'];
    $commune = (bool)$attente['commune'];
    [$usage] = fiModele((int)$attente['pages']);
    $champsM = fbChamps('matiere');
    $champsP = fbChamps('pathologie');
    $tousChamps = array_unique(array_merge(array_keys($champsM), array_keys($champsP)));
    $descM = [];
    foreach ($champsM as $k => $l) { $descM[] = "$k ($l)"; }
    $descP = [];
    foreach ($champsP as $k => $l) { $descP[] = "$k ($l)"; }
    $sections = [];
    foreach (MM_SECTIONS as $k => $l) { $sections[] = "$k ($l)"; }
    $systemes = array_values(array_unique(array_filter(array_column(fbListe('pathologie', $userId), 'systeme'))));

    $consigne = "Range le document PDF ci-joint en fiches.\n\n"
        . "Deux types de fiches :\n"
        . "- matiere : une plante, une huile essentielle, un complément, un champignon, une technique (matière médicale). "
        . "groupe = une de ces sections : " . implode(', ', $sections) . " ; categorie = la sphère ou famille (ex. Sphère nerveuse). "
        . "Champs utiles : " . implode(', ', $descM) . ".\n"
        . "- pathologie : un trouble ou une pathologie et sa prise en charge naturopathique. groupe = le système concerné, de préférence parmi : "
        . implode(', ', $systemes) . " ; categorie vide. Champs utiles : " . implode(', ', $descP) . ".\n\n"
        . ($typeVoulu === 'auto' ? "Choisis le type de chaque fiche selon son contenu.\n" : "Toutes les fiches sont du type « $typeVoulu ».\n")
        . "Si le document décrit plusieurs plantes ou pathologies distinctes, fais une fiche par sujet (20 au maximum). "
        . "Les champs qui ne correspondent pas au type restent vides. Le nom est le nom usuel, suivi du nom latin entre parenthèses pour une plante s'il est donné. "
        . "Dans source, recopie la référence du document si elle apparaît (titre, auteur, éditeur ou organisme, année), sinon le nom du fichier « " . str_replace('"', '', $attente['nom']) . " ». "
        . "Dans remarque, signale en une phrase ce qui t'a paru incertain ou illisible (ou laisse vide).";

    $propsChamps = [];
    foreach ($tousChamps as $k) {
        $propsChamps[$k] = ['type' => 'string'];
    }
    $schema = [
        'type' => 'object',
        'properties' => [
            'fiches' => ['type' => 'array', 'items' => [
                'type' => 'object',
                'properties' => [
                    'type' => ['type' => 'string', 'enum' => $typeVoulu === 'auto' ? ['matiere', 'pathologie'] : [$typeVoulu]],
                    'nom' => ['type' => 'string'],
                    'groupe' => ['type' => 'string'],
                    'categorie' => ['type' => 'string'],
                    'champs' => ['type' => 'object', 'properties' => $propsChamps, 'required' => $tousChamps, 'additionalProperties' => false],
                    'remarque' => ['type' => 'string'],
                ],
                'required' => ['type', 'nom', 'groupe', 'categorie', 'champs', 'remarque'],
                'additionalProperties' => false,
            ]],
        ],
        'required' => ['fiches'],
        'additionalProperties' => false,
    ];
    $doc = ['type' => 'document', 'source' => ['type' => 'base64', 'mediaType' => 'application/pdf', 'data' => base64_encode($donnees)]];
    $res = iaAppeler($userId, null, $usage, $consigne, $schema, 'low', 32000, $modele, [$doc], FI_SYSTEME);

    $crees = [];
    foreach (array_slice((array)($res['fiches'] ?? []), 0, 20) as $f) {
        $type = ($f['type'] ?? '') === 'pathologie' ? 'pathologie' : 'matiere';
        if ($typeVoulu !== 'auto') {
            $type = $typeVoulu;
        }
        $nom = trim((string)($f['nom'] ?? ''));
        if ($nom === '') {
            continue;
        }
        $groupe = trim((string)($f['groupe'] ?? ''));
        if ($type === 'matiere' && !isset(MM_SECTIONS[$groupe])) {
            $groupe = 'phytologie';
        }
        $data = ['nom' => $nom, 'groupe' => $groupe, 'categorie' => $type === 'matiere' ? trim((string)($f['categorie'] ?? '')) : ''];
        foreach (array_keys(fbChamps($type)) as $k) {
            $data[$k] = (string)($f['champs'][$k] ?? '');
        }
        if (trim((string)($f['remarque'] ?? '')) !== '') {
            $data['notes'] = trim($data['notes'] . "\n\nÀ vérifier (import) : " . trim($f['remarque']));
        }
        $cle = fbEnregistrer($db, $type, $commune ? null : $userId, null, $data, 'pdf', true);
        $crees[] = ['type' => $type, 'cle' => $cle, 'nom' => $nom];
    }
    if (!$crees) {
        throw new RuntimeException("L'IA n'a trouvé aucune fiche dans ce document (PDF scanné illisible ou sans contenu de fiche ?). Aucune page n'a été décomptée.");
    }
    try {
        $db->prepare("INSERT INTO ia_imports (user_id, pages, fiches) VALUES (?, ?, ?)")->execute([$userId, (int)$attente['pages'], count($crees)]);
    } catch (PDOException $e) {
    }
    return $crees;
}
