<?php
/**
 * Script de déploiement.
 * Utilisation : appeler cette URL avec la bonne clé pour mettre à jour le site
 * depuis GitHub, ex: https://tonsite.com/deploy.php?key=CHANGE_MOI
 *
 * Ne dépend que de config/deploy-config.php (jamais écrasé par un déploiement).
 * Ce fichier lui-même EST écrasé à chaque déploiement : les correctifs futurs
 * s'appliquent automatiquement.
 */

require_once __DIR__ . '/config/deploy-config.php';

// Le bloc ci-dessous ne s'exécute que si ce fichier est appelé directement
// (URL /deploy.php?key=...). Quand il est inclus par un autre script (ex: le
// bouton "Actualiser le site" des Paramètres), seules les fonctions ci-dessous
// sont chargées et cette section est ignorée.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    header('Content-Type: text/plain; charset=utf-8');

    $providedKey = is_string($_GET['key'] ?? null) ? $_GET['key'] : '';
    if (str_starts_with(DEPLOY_KEY, 'CHANGE_MOI') || !hash_equals(DEPLOY_KEY, $providedKey)) {
        http_response_code(403);
        exit("Accès refusé.\n");
    }

    try {
        foreach (deployRun(__DIR__) as $line) {
            echo $line . "\n";
        }
    } catch (Throwable $e) {
        http_response_code(500);
        echo "Erreur : " . $e->getMessage() . "\n";
    }
}

// ---- Fonctions ----

/**
 * Télécharge la dernière version du dépôt, l'installe par-dessus $targetDir
 * et synchronise les fiches pathologies en base.
 * @return string[] Lignes de log
 */
function deployRun(string $targetDir, bool $complet = false): array {
    $log = [];
    $debut = microtime(true);

    if (!class_exists('ZipArchive')) {
        throw new RuntimeException("L'extension PHP ZipArchive est requise.");
    }

    $log[] = "Téléchargement de la branche " . GITHUB_BRANCH . " depuis GitHub...";

    // L'API GitHub (zipball) accepte l'authentification par jeton, contrairement
    // au lien "archive/refs/heads/...zip" qui ne fonctionne que sur un dépôt public.
    $zipUrl = "https://api.github.com/repos/" . GITHUB_REPO . "/zipball/" . GITHUB_BRANCH;
    $tmpZip = tempnam(sys_get_temp_dir(), 'deploy_') . '.zip';

    $httpCode = 0;
    $zipContent = deployDownloadFile($zipUrl, GITHUB_TOKEN, $httpCode);
    if ($zipContent === false) {
        $raisons = [
            0   => "impossible de joindre GitHub depuis le serveur (réseau, pare-feu ou extension cURL)",
            401 => "jeton GitHub invalide ou expiré : générez-en un nouveau et mettez à jour GITHUB_TOKEN dans config/deploy-config.php",
            403 => "accès refusé : le jeton n'a pas le droit de lire ce dépôt (permission Contents en lecture), ou limite d'appels GitHub atteinte",
            404 => "dépôt ou branche introuvable (vérifiez GITHUB_REPO et GITHUB_BRANCH : " . GITHUB_BRANCH . "), ou jeton sans accès à ce dépôt privé",
        ];
        $raison = $raisons[$httpCode] ?? "réponse HTTP $httpCode";
        throw new RuntimeException("Échec du téléchargement depuis GitHub : $raison.");
    }
    file_put_contents($tmpZip, $zipContent);

    $zip = new ZipArchive();
    if ($zip->open($tmpZip) !== true) {
        @unlink($tmpZip);
        throw new RuntimeException("Échec de l'ouverture de l'archive ZIP.");
    }
    // GitHub range tout dans un dossier du type "depot-abc1234/"
    $racine = deployZipRacine($zip);
    if ($racine === '' || $zip->locateName($racine . 'app/index.php') === false) {
        $zip->close();
        @unlink($tmpZip);
        throw new RuntimeException("Le dossier 'app' est introuvable dans l'archive.");
    }

    // Dossiers/fichiers à ne jamais écraser lors du déploiement
    $excludeFromOverwrite = [
        'config/database.php',
        'config/deploy-config.php',
        'exports',
        'uploads',
    ];

    // Copie de la base avant toute modification (sauf si une copie a moins d'une heure)
    if (is_file($targetDir . '/data/sauvegardes.php')) {
        try {
            require_once $targetDir . '/config/database.php';
            require_once $targetDir . '/data/sauvegardes.php';
            $copie = sauvegardeSiBesoin(3600);
            $log[] = $copie ? "Base sauvegardée avant mise à jour ($copie)." : "Base : copie récente déjà présente, ou base encore vide (détail dans Administration > Système).";
        } catch (Throwable $e) {
            $log[] = "Attention : sauvegarde de la base impossible (" . $e->getMessage() . ").";
        }
    }

    // Seuls les fichiers modifiés sont écrits (comparaison taille + empreinte)
    $log[] = "Mise à jour des fichiers de l'appli dans $targetDir...";
    $res = deployInstallerDepuisZip($zip, $racine . 'app/', $targetDir, $excludeFromOverwrite);
    $log = array_merge($log, deployResumeCopie($res));

    require_once $targetDir . '/config/database.php';

    // Nouvel hébergement : restauration de la sauvegarde déposée à la main
    // dans config/import.sql (seulement si la base est encore vide).
    try {
        require_once $targetDir . '/data/db-import.php';
        $importLog = dbImportIfNeeded(getDB(), $targetDir);
        if ($importLog) {
            $log[] = "Restauration de la base depuis config/import.sql...";
            $log = array_merge($log, $importLog);
        }
    } catch (Throwable $e) {
        $log[] = "Attention : la restauration de la base a échoué (" . $e->getMessage() . ").";
    }

    $log[] = "Vérification du schéma de la table phv...";
    try {
        require_once $targetDir . '/data/phv-schema.php';
        $colonnesAjoutees = syncPhvSchema(getDB());
        $log[] = empty($colonnesAjoutees)
            ? "Schéma phv déjà à jour."
            : "Colonnes phv ajoutées (" . count($colonnesAjoutees) . ") : " . implode(', ', $colonnesAjoutees);
    } catch (Throwable $e) {
        $log[] = "Attention : la vérification du schéma phv a échoué (" . $e->getMessage() . ").";
    }

    $log[] = "Vérification du schéma multi-praticien (rôles, protocoles communs)...";
    try {
        require_once $targetDir . '/data/tenant-schema.php';
        $tenantChanges = syncTenantSchema(getDB());
        $log[] = empty($tenantChanges)
            ? "Schéma multi-praticien déjà à jour."
            : implode(' / ', $tenantChanges);
    } catch (Throwable $e) {
        $log[] = "Attention : la vérification du schéma multi-praticien a échoué (" . $e->getMessage() . ").";
    }

    $log[] = "Vérification du schéma des abonnements (packs, essais)...";
    try {
        require_once $targetDir . '/data/subscription-schema.php';
        $subscriptionChanges = syncSubscriptionSchema(getDB());
        $log[] = empty($subscriptionChanges)
            ? "Schéma abonnements déjà à jour."
            : implode(' / ', $subscriptionChanges);
    } catch (Throwable $e) {
        $log[] = "Attention : la vérification du schéma abonnements a échoué (" . $e->getMessage() . ").";
    }

    $log[] = "Vérification du schéma du site public (pages praticiens, demandes de RDV)...";
    try {
        require_once $targetDir . '/data/site-schema.php';
        $log = array_merge($log, syncSiteSchema(getDB()));
        require_once $targetDir . '/data/produits-schema.php';
        $log = array_merge($log, syncProduitsSchema(getDB()));
        require_once $targetDir . '/data/phv-beta.php';
        $log = array_merge($log, syncPhvBetaSchema(getDB()));
        require_once $targetDir . '/data/consultation-beta.php';
        $log = array_merge($log, syncConsultationBetaSchema(getDB()));
        require_once $targetDir . '/data/phv-style.php';
        $log = array_merge($log, syncPhvStyleSchema(getDB()));
        require_once $targetDir . '/data/questionnaires.php';
        $log = array_merge($log, syncQuestionnairesSchema(getDB()));
        require_once $targetDir . '/data/visio.php';
        $log = array_merge($log, syncVisioSchema(getDB()));
        require_once $targetDir . '/data/ia.php';
        $log = array_merge($log, syncIaSchema(getDB()));
        require_once $targetDir . '/data/paiements.php';
        $log = array_merge($log, syncPaiementsSchema(getDB()));
        require_once $targetDir . '/data/catalogue-complements.php';
        $log = array_merge($log, syncCatalogueSchema(getDB()));
        require_once $targetDir . '/data/formules.php';
        $log = array_merge($log, syncFormulesSchema(getDB()));
        require_once $targetDir . '/data/abonnements.php';
        $log = array_merge($log, syncAbonnementsSchema(getDB()));
        require_once $targetDir . '/data/comptes.php';
        $log = array_merge($log, syncComptesSchema(getDB()));
    } catch (Throwable $e) {
        $log[] = "Attention : la vérification du schéma du site public a échoué (" . $e->getMessage() . ").";
    }
    // Chacune séparément : un échec n'empêche pas les suivantes
    foreach (['demandes' => 'syncDemandesSchema', 'reservation' => 'syncReservationSchema', 'rgpd' => 'syncRgpdSchema', 'automatismes' => 'syncAutomatismesSchema', 'ia-quota' => 'syncIaQuotaSchema', 'ia-credits' => 'syncIaCreditsSchema', 'fiches-biblio' => 'syncFichesBiblioSchema'] as $f => $fn) {
        try {
            require_once $targetDir . '/data/' . $f . '.php';
            $log = array_merge($log, $fn(getDB()));
        } catch (Throwable $e) {
            $log[] = "Attention : $fn a échoué (" . $e->getMessage() . ").";
        }
    }

    // Site public NaturoVisio : à la racine du dépôt (comme sur le serveur :
    // site dans public_html, appli dans public_html/app) ; les archives plus
    // anciennes le rangeaient dans site/. Par défaut il est installé dans le
    // sous-dossier site/ de l'appli (ex. naturo.pertec.fr/site).
    // SITE_TARGET_DIR (config/deploy-config.php) permet de choisir un autre
    // dossier (ex. celui de naturovisio.fr), ou '' pour ne pas l'installer.
    $siteTarget = defined('SITE_TARGET_DIR') ? SITE_TARGET_DIR : $targetDir . '/site';
    if ($siteTarget !== '') {
        $ancienneOrganisation = $zip->locateName($racine . 'site/includes/bootstrap.php') !== false;
        $sitePrefixe = $ancienneOrganisation ? $racine . 'site/' : $racine;
        $siteExclus = $ancienneOrganisation ? ['config/site-config.php']
            : ['config/site-config.php', 'app', '.git', '.github', '.gitignore', '.gitattributes', 'demo-video'];
        if (!is_dir($siteTarget)) {
            @mkdir($siteTarget, 0755, true);
        }
        if (realpath($siteTarget) !== false && realpath($siteTarget) === realpath($targetDir)) {
            // Site et appli dans le même dossier : le site écraserait index.php et .htaccess de l'appli
            $log[] = "Attention : site public NON installé, son dossier ($siteTarget) est celui de l'appli. "
                . "L'appli doit être dans un sous-dossier app/ (public_html/app) et le déploiement lancé depuis app.naturovisio.fr/deploy.php.";
        } elseif ($zip->locateName($sitePrefixe . 'includes/bootstrap.php') === false) {
            $log[] = "Site public : absent de l'archive, ignoré.";
        } elseif (!is_dir($siteTarget) || !is_writable($siteTarget)) {
            $log[] = "Attention : site public non installé, le dossier $siteTarget n'existe pas ou n'est pas accessible en écriture.";
        } else {
            $resSite = deployInstallerDepuisZip($zip, $sitePrefixe, $siteTarget, $siteExclus);
            $log[] = "Site public installé dans $siteTarget.";
            $log = array_merge($log, deployResumeCopie($resSite));
            $siteConfig = $siteTarget . '/config/site-config.php';
            if (!file_exists($siteConfig) && copy($siteTarget . '/config/site-config.sample.php', $siteConfig)) {
                $log[] = "Configuration du site public créée (config/site-config.php) : pensez à compléter les mentions légales.";
            }
        }
    }

    $zip->close();
    @unlink($tmpZip);

    // Fiches, recettes, protocoles, ressources : resynchronisés seulement si
    // leurs fichiers ont changé depuis la dernière synchronisation réussie
    // (ou avec &complet=1). Chaque lot est écrit d'un coup (transaction).
    $fichiersDonnees = ['fiches-pathologies', 'recettes', 'protocoles', 'ressources'];
    $empreinte = '';
    foreach ($fichiersDonnees as $f) {
        $empreinte .= (string)@md5_file($targetDir . '/data/' . $f . '.php');
    }
    $empreinte = md5($empreinte);
    $repereDonnees = $targetDir . '/config/.deploy-donnees';
    if (!$complet && @file_get_contents($repereDonnees) === $empreinte) {
        $log[] = "Fiches, recettes, protocoles et ressources : inchangés, rien à synchroniser.";
        $log[] = sprintf("Déploiement terminé avec succès (%.1f s).", microtime(true) - $debut);
        return $log;
    }
    $donneesOk = true;

    $log[] = "Synchronisation des fiches pathologies en base...";
    try {
        require_once $targetDir . '/data/fiches-pathologies.php';
        $result = deployEnLot(getDB(), fn($db) => syncFichesPathologies($db));
        if (!empty($result['inserted'])) {
            $log[] = "Fiches ajoutées en base (" . count($result['inserted']) . ") : " . implode(', ', $result['inserted']);
        }
        if (!empty($result['updated'])) {
            $log[] = "Fiches mises à jour en base (" . count($result['updated']) . ") : " . implode(', ', $result['updated']);
        }
        if (empty($result['inserted']) && empty($result['updated'])) {
            $log[] = "Aucune fiche à synchroniser.";
        }
    } catch (Throwable $e) {
        $log[] = "Attention : la synchronisation des fiches a échoué (" . $e->getMessage() . ").";
        $donneesOk = false;
    }

    $log[] = "Synchronisation des recettes en base...";
    try {
        if (!file_exists($targetDir . '/data/recettes.php')) {
            throw new RuntimeException('fichier data/recettes.php introuvable');
        }
        require_once $targetDir . '/data/recettes.php';
        $added = deployEnLot(getDB(), fn($db) => syncRecettesTypes($db));
        $log[] = empty($added)
            ? "Aucune nouvelle recette à ajouter (déjà à jour)."
            : "Recettes ajoutées en base (" . count($added) . ") : " . implode(', ', $added);
    } catch (Throwable $e) {
        $log[] = "Attention : la synchronisation des recettes a échoué (" . $e->getMessage() . ").";
        $donneesOk = false;
    }

    $log[] = "Synchronisation des protocoles en base...";
    try {
        if (!file_exists($targetDir . '/data/protocoles.php')) {
            throw new RuntimeException('fichier data/protocoles.php introuvable');
        }
        require_once $targetDir . '/data/protocoles.php';
        $added = deployEnLot(getDB(), fn($db) => syncProtocoles($db));
        $log[] = empty($added)
            ? "Aucun nouveau protocole à ajouter (déjà à jour)."
            : "Protocoles ajoutés en base (" . count($added) . ") : " . implode(', ', $added);
    } catch (Throwable $e) {
        $log[] = "Attention : la synchronisation des protocoles a échoué (" . $e->getMessage() . ").";
        $donneesOk = false;
    }

    $log[] = "Synchronisation des ressources (phytologie, aromatologie...) en base...";
    try {
        if (!file_exists($targetDir . '/data/ressources.php')) {
            throw new RuntimeException('fichier data/ressources.php introuvable');
        }
        require_once $targetDir . '/data/ressources.php';
        ressourcesCreerTable(getDB());
        $result = deployEnLot(getDB(), fn($db) => syncRessources($db));
        if (!empty($result['inserted'])) {
            $log[] = "Ressources ajoutées en base (" . count($result['inserted']) . ")";
        }
        if (!empty($result['updated'])) {
            $log[] = "Ressources mises à jour en base (" . count($result['updated']) . ")";
        }
        if (empty($result['inserted']) && empty($result['updated'])) {
            $log[] = "Aucune ressource à synchroniser.";
        }
    } catch (Throwable $e) {
        $log[] = "Attention : la synchronisation des ressources a échoué (" . $e->getMessage() . ").";
        $donneesOk = false;
    }

    if ($donneesOk) {
        @file_put_contents($repereDonnees, $empreinte);
    }

    $log[] = sprintf("Déploiement terminé avec succès (%.1f s).", microtime(true) - $debut);

    return $log;
}

function deployDownloadFile(string $url, string $token = '', int &$httpCode = 0)
{
    $headers = ['User-Agent: php-deploy-script'];
    if ($token !== '') {
        $headers[] = 'Authorization: token ' . $token;
    }

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 120,
        ]);
        $content = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ok = $content !== false && $httpCode === 200;
        curl_close($ch);
        return $ok ? $content : false;
    }

    $context = stream_context_create([
        'http' => ['header' => implode("\r\n", $headers)],
    ]);
    $content = @file_get_contents($url, false, $context);
    // Après une redirection, plusieurs lignes de statut : la dernière fait foi.
    $statusLines = array_values(array_filter($http_response_header ?? [], fn($h) => str_starts_with($h, 'HTTP/')));
    if ($statusLines && preg_match('#HTTP/\S+\s+(\d{3})#', end($statusLines), $m)) {
        $httpCode = (int) $m[1];
    }
    return $content;
}

/** Dossier racine de l'archive GitHub (ex. "depot-abc1234/"). */
function deployZipRacine(ZipArchive $zip): string
{
    $premier = (string)$zip->getNameIndex(0);
    $pos = strpos($premier, '/');
    return $pos === false ? '' : substr($premier, 0, $pos + 1);
}

/**
 * Installe dans $cible les fichiers de l'archive situés sous $prefixe, en
 * n'écrivant que ceux qui diffèrent du fichier en place (taille ou CRC32).
 * Écriture via un fichier temporaire puis renommage : jamais de fichier PHP
 * à moitié écrit pendant qu'une page s'exécute.
 * @return array{ecrits: string[], inchanges: int, echecs: string[]}
 */
function deployInstallerDepuisZip(ZipArchive $zip, string $prefixe, string $cible, array $exclus): array
{
    $res = ['ecrits' => [], 'inchanges' => 0, 'echecs' => []];
    $lg = strlen($prefixe);
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $st = $zip->statIndex($i);
        if (!$st) {
            continue;
        }
        $nom = $st['name'];
        if (strncmp($nom, $prefixe, $lg) !== 0 || substr($nom, -1) === '/') {
            continue; // hors du dossier voulu, ou simple dossier
        }
        $rel = substr($nom, $lg);
        if ($rel === '' || strpos($rel, '..') !== false || $rel[0] === '/') {
            continue;
        }
        foreach ($exclus as $ex) {
            if ($rel === $ex || strncmp($rel, $ex . '/', strlen($ex) + 1) === 0) {
                continue 2;
            }
        }
        $dest = $cible . '/' . $rel;
        if (is_file($dest) && filesize($dest) === (int)$st['size']) {
            $crc = @hash_file('crc32b', $dest);
            if ($crc !== false && $crc === sprintf('%08x', $st['crc'] & 0xFFFFFFFF)) {
                $res['inchanges']++;
                continue;
            }
        }
        $dossier = dirname($dest);
        if (!is_dir($dossier) && !@mkdir($dossier, 0755, true) && !is_dir($dossier)) {
            $res['echecs'][] = $rel;
            continue;
        }
        $contenu = $zip->getFromIndex($i);
        $tmp = $dest . '.deploy-' . getmypid();
        if ($contenu === false || @file_put_contents($tmp, $contenu) !== strlen($contenu) || !@rename($tmp, $dest)) {
            @unlink($tmp);
            // Repli : écriture directe, comme les anciennes versions
            if ($contenu === false || @file_put_contents($dest, $contenu) !== strlen($contenu)) {
                $res['echecs'][] = $rel;
                continue;
            }
        }
        $res['ecrits'][] = $rel;
    }
    if (function_exists('opcache_invalidate')) {
        foreach ($res['ecrits'] as $rel) {
            if (substr($rel, -4) === '.php') {
                @opcache_invalidate($cible . '/' . $rel, true);
            }
        }
    }
    return $res;
}

/** Lignes de journal résumant une installation. */
function deployResumeCopie(array $res): array
{
    $n = count($res['ecrits']);
    $l = ["  $n fichier(s) mis à jour, " . $res['inchanges'] . " inchangé(s)."];
    if ($n > 0 && $n <= 40) {
        $l[] = '  ' . implode(', ', $res['ecrits']);
    }
    if ($res['echecs']) {
        $l[] = "  Attention : " . count($res['echecs']) . " fichier(s) non écrit(s) (droits ?) : " . implode(', ', array_slice($res['echecs'], 0, 20));
    }
    return $l;
}

/** Exécute une synchronisation en une seule transaction (beaucoup plus rapide). */
function deployEnLot(PDO $db, callable $fn)
{
    $db->beginTransaction();
    try {
        $r = $fn($db);
        if ($db->inTransaction()) {
            $db->commit();
        }
        return $r;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

function deployCopyRecursive(string $source, string $target, array $excludeFromOverwrite, string $relative = '')
{
    if (!is_dir($target)) {
        mkdir($target, 0755, true);
    }

    foreach (scandir($source) as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $relPath = $relative === '' ? $item : $relative . '/' . $item;
        if (in_array($relPath, $excludeFromOverwrite, true)) {
            continue;
        }

        $srcPath = $source . '/' . $item;
        $dstPath = $target . '/' . $item;

        if (is_dir($srcPath)) {
            deployCopyRecursive($srcPath, $dstPath, $excludeFromOverwrite, $relPath);
        } else {
            copy($srcPath, $dstPath);
        }
    }
}

function deployDeleteRecursive(string $dir)
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        is_dir($path) ? deployDeleteRecursive($path) : unlink($path);
    }
    rmdir($dir);
}
