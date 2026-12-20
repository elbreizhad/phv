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
const FI_IMPORTS_MOIS = 30;

/** Accès : IA configurée, et formule Pro ou plus (ou administration). */
function fiAcces(int $userId): bool
{
    return iaCle() !== null && iaConfig()['active'] && PHP_VERSION_ID >= 80100 && (isAdmin() || formuleAuMoins($userId, 'pro'));
}

function fiImportsMois(int $userId): int
{
    return iaUtilisationsMois($userId, 'import_fiche');
}

const FI_SYSTEME = "Tu ranges des documents de naturopathie (fiches de cours, monographies de plantes, fiches pathologies) dans les champs d'une bibliothèque de fiches. "
    . "Règles : recopie fidèlement le contenu du document, en français ; n'invente rien et ne complète pas avec tes propres connaissances ; "
    . "garde exactement les posologies, dosages, durées, contre-indications et précautions du document ; laisse vide un champ absent du document ; "
    . "garde les retours à la ligne entre les éléments d'une liste (un élément par ligne, sans puce) ; ignore les en-têtes, pieds de page, numéros de page et mentions de copyright.";

/**
 * Lit le PDF et crée les fiches dans le compte du praticien.
 * $typeVoulu : 'matiere', 'pathologie' ou 'auto'.
 * @return array clés des fiches créées, par type : [['type' => …, 'cle' => …, 'nom' => …], …]
 * @throws RuntimeException
 */
function fiImporterPdf(PDO $db, int $userId, string $chemin, string $typeVoulu, bool $commune = false): array
{
    if (!isAdmin() && fiImportsMois($userId) >= FI_IMPORTS_MOIS) {
        throw new RuntimeException('Limite de ' . FI_IMPORTS_MOIS . ' imports par mois atteinte. Elle se renouvelle le 1er du mois.');
    }
    $donnees = (string)file_get_contents($chemin);
    if (strlen($donnees) > FI_TAILLE_MAX || !str_starts_with($donnees, '%PDF')) {
        throw new RuntimeException('Fichier refusé : un PDF de 15 Mo maximum.');
    }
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
    $res = iaAppeler($userId, null, 'import_fiche', $consigne, $schema, 'low', 32000, $modele, [$doc], FI_SYSTEME);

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
        throw new RuntimeException("L'IA n'a trouvé aucune fiche dans ce document (PDF scanné illisible ou sans contenu de fiche ?).");
    }
    return $crees;
}
