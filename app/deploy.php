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

    $providedKey = $_GET['key'] ?? '';
    if (!hash_equals(DEPLOY_KEY, $providedKey)) {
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
function deployRun(string $targetDir): array {
    $log = [];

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

    $log[] = "Extraction de l'archive...";

    $tmpDir = sys_get_temp_dir() . '/deploy_extract_' . uniqid();
    mkdir($tmpDir);

    $zip = new ZipArchive();
    if ($zip->open($tmpZip) !== true) {
        throw new RuntimeException("Échec de l'ouverture de l'archive ZIP.");
    }
    $zip->extractTo($tmpDir);
    $zip->close();
    unlink($tmpZip);

    // GitHub extrait dans un sous-dossier du type "phv-main"
    $extractedFolders = glob($tmpDir . '/*', GLOB_ONLYDIR);
    if (empty($extractedFolders)) {
        throw new RuntimeException("Dossier extrait introuvable.");
    }
    $extractedRoot = $extractedFolders[0];
    $sourceDir = $extractedRoot . '/app';
    if (!is_dir($sourceDir)) {
        throw new RuntimeException("Le dossier 'app' est introuvable dans l'archive.");
    }

    // Dossiers/fichiers à ne jamais écraser lors du déploiement
    $excludeFromOverwrite = [
        'config/database.php',
        'config/deploy-config.php',
        'exports',
        'uploads',
    ];

    $log[] = "Copie des fichiers vers $targetDir...";
    deployCopyRecursive($sourceDir, $targetDir, $excludeFromOverwrite);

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
    foreach (['rgpd' => 'syncRgpdSchema', 'automatismes' => 'syncAutomatismesSchema', 'ia-quota' => 'syncIaQuotaSchema', 'fiches-biblio' => 'syncFichesBiblioSchema'] as $f => $fn) {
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
        $ancienneOrganisation = is_dir($extractedRoot . '/site');
        $siteSource = $ancienneOrganisation ? $extractedRoot . '/site' : $extractedRoot;
        // À la racine du dépôt, l'appli (installée à part) et les fichiers Git ne font pas partie du site
        $siteExclus = $ancienneOrganisation ? ['config/site-config.php']
            : ['config/site-config.php', 'app', '.git', '.github', '.gitignore', '.gitattributes'];
        if (!is_dir($siteTarget)) {
            @mkdir($siteTarget, 0755, true);
        }
        if (realpath($siteTarget) !== false && realpath($siteTarget) === realpath($targetDir)) {
            // Site et appli dans le même dossier : le site écraserait index.php et .htaccess de l'appli
            $log[] = "Attention : site public NON installé, son dossier ($siteTarget) est celui de l'appli. "
                . "L'appli doit être dans un sous-dossier app/ (public_html/app) et le déploiement lancé depuis app.naturovisio.fr/deploy.php.";
        } elseif (!is_file($siteSource . '/includes/bootstrap.php')) {
            $log[] = "Site public : absent de l'archive, ignoré.";
        } elseif (!is_dir($siteTarget) || !is_writable($siteTarget)) {
            $log[] = "Attention : site public non installé, le dossier $siteTarget n'existe pas ou n'est pas accessible en écriture.";
        } else {
            deployCopyRecursive($siteSource, $siteTarget, $siteExclus);
            $log[] = "Site public installé dans $siteTarget.";
            $siteConfig = $siteTarget . '/config/site-config.php';
            if (!file_exists($siteConfig) && copy($siteTarget . '/config/site-config.sample.php', $siteConfig)) {
                $log[] = "Configuration du site public créée (config/site-config.php) : pensez à compléter les mentions légales.";
            }
        }
    }

    $log[] = "Synchronisation des fiches pathologies en base...";
    try {
        require_once $targetDir . '/data/fiches-pathologies.php';
        $result = syncFichesPathologies(getDB());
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
    }

    $log[] = "Synchronisation des recettes en base...";
    try {
        if (!file_exists($targetDir . '/data/recettes.php')) {
            throw new RuntimeException('fichier data/recettes.php introuvable');
        }
        require_once $targetDir . '/data/recettes.php';
        $added = syncRecettesTypes(getDB());
        $log[] = empty($added)
            ? "Aucune nouvelle recette à ajouter (déjà à jour)."
            : "Recettes ajoutées en base (" . count($added) . ") : " . implode(', ', $added);
    } catch (Throwable $e) {
        $log[] = "Attention : la synchronisation des recettes a échoué (" . $e->getMessage() . ").";
    }

    $log[] = "Synchronisation des protocoles en base...";
    try {
        if (!file_exists($targetDir . '/data/protocoles.php')) {
            throw new RuntimeException('fichier data/protocoles.php introuvable');
        }
        require_once $targetDir . '/data/protocoles.php';
        $added = syncProtocoles(getDB());
        $log[] = empty($added)
            ? "Aucun nouveau protocole à ajouter (déjà à jour)."
            : "Protocoles ajoutés en base (" . count($added) . ") : " . implode(', ', $added);
    } catch (Throwable $e) {
        $log[] = "Attention : la synchronisation des protocoles a échoué (" . $e->getMessage() . ").";
    }

    $log[] = "Synchronisation des ressources (phytologie, aromatologie...) en base...";
    try {
        if (!file_exists($targetDir . '/data/ressources.php')) {
            throw new RuntimeException('fichier data/ressources.php introuvable');
        }
        require_once $targetDir . '/data/ressources.php';
        $result = syncRessources(getDB());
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
    }

    deployDeleteRecursive($tmpDir);

    $log[] = "Déploiement terminé avec succès.";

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
