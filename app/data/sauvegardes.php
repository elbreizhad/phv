<?php
/**
 * Sauvegardes de la base (données de santé).
 *
 * - Une copie complète par jour, faite par l'appli elle-même (ou la tâche
 *   planifiée) et avant chaque déploiement, dans config/sauvegardes/ :
 *   dossier interdit depuis le web et ignoré par Git. Les 14 dernières sont gardées.
 * - Copie à emporter : un ZIP chiffré (AES-256) avec une phrase choisie par
 *   l'administrateur. Les copies du serveur ne protègent pas d'une perte du serveur.
 * - Restauration : le fichier import.sql du ZIP, déposé dans app/config/ sur
 *   une base vide, est repris au déploiement (voir data/db-import.php).
 */

const SAUVEGARDE_GARDER = 14;
const SAUVEGARDE_INTERVALLE = 20 * 3600;
const SAUVEGARDE_REESSAI = 3600;
// Contenu sans intérêt à restaurer : la table est recréée vide
const SAUVEGARDE_SANS_CONTENU = ['login_tentatives', 'visio_signaux'];

function sauvegardeDossier(): string
{
    return __DIR__ . '/../config/sauvegardes';
}

/** @return array liste [['nom','chemin','date','taille'], …], la plus récente d'abord */
function sauvegardeListe(): array
{
    $liste = [];
    foreach (glob(sauvegardeDossier() . '/base-*.sql.gz') ?: [] as $f) {
        $liste[] = ['nom' => basename($f), 'chemin' => $f, 'date' => (int)filemtime($f), 'taille' => (int)filesize($f)];
    }
    usort($liste, fn($a, $b) => [$b['date'], $b['nom']] <=> [$a['date'], $a['nom']]);
    return $liste;
}

function sauvegardeDue(int $intervalle = SAUVEGARDE_INTERVALLE): bool
{
    $derniere = sauvegardeListe()[0]['date'] ?? 0;
    if ($derniere > time() - $intervalle) {
        return false;
    }
    // après un échec, on ne réessaie pas à chaque page
    return (int)@filemtime(sauvegardeDossier() . '/.essai') < time() - SAUVEGARDE_REESSAI;
}

/** Fait la sauvegarde si la dernière est trop ancienne ; n'interrompt jamais l'appelant. */
function sauvegardeSiBesoin(int $intervalle = SAUVEGARDE_INTERVALLE): ?string
{
    if (!sauvegardeDue($intervalle)) {
        return null;
    }
    try {
        return sauvegardeCreer();
    } catch (Throwable $e) {
        error_log('Sauvegarde de la base : ' . $e->getMessage());
        return null;
    }
}

function sauvegardeEnFond(): void
{
    register_shutdown_function(static function () {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }
        sauvegardeSiBesoin();
    });
}

/**
 * Écrit une copie complète de la base et renvoie son nom.
 * @throws RuntimeException
 */
function sauvegardeCreer(): string
{
    $dossier = sauvegardeDossier();
    if (!is_dir($dossier) && !@mkdir($dossier, 0700, true)) {
        throw new RuntimeException('dossier config/sauvegardes impossible à créer');
    }
    @file_put_contents($dossier . '/.htaccess', "Require all denied\n");
    $verrou = @fopen($dossier . '/.essai', 'c');
    if (!$verrou || !flock($verrou, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('une sauvegarde est déjà en cours, ou le dossier est protégé en écriture');
    }
    @touch($dossier . '/.essai');
    clearstatcache();
    @set_time_limit(300);

    $nom = 'base-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.sql.gz';
    $tmp = $dossier . '/.' . $nom . '.tmp';
    try {
        $gz = @gzopen($tmp, 'wb6');
        if (!$gz) {
            throw new RuntimeException('fichier de sauvegarde impossible à créer');
        }
        @chmod($tmp, 0600);
        sauvegardeEcrire(static function (string $s) use ($gz): void {
            if (gzwrite($gz, $s) !== strlen($s)) {
                throw new RuntimeException('écriture incomplète (disque plein ?)');
            }
        });
        if (!gzclose($gz) || !rename($tmp, $dossier . '/' . $nom)) {
            throw new RuntimeException('fin d\'écriture impossible');
        }
    } catch (Throwable $e) {
        @unlink($tmp);
        throw $e;
    } finally {
        flock($verrou, LOCK_UN);
        fclose($verrou);
    }
    // Ménage : vieilles copies, et restes d'une écriture interrompue
    foreach (array_slice(sauvegardeListe(), SAUVEGARDE_GARDER) as $vieille) {
        @unlink($vieille['chemin']);
    }
    foreach (glob($dossier . '/{.base-*.tmp,export-*}', GLOB_BRACE) ?: [] as $f) {
        if (filemtime($f) < time() - 3600) {
            @unlink($f);
        }
    }
    return $nom;
}

/** Copie SQL cohérente (instantané), lue ligne à ligne sur sa propre connexion. */
function sauvegardeEcrire(callable $ecrire): void
{
    $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false,
    ]);
    $db->exec("SET time_zone = '+00:00'"); // dates lues et relues dans le même fuseau
    $db->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $db->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
    $tables = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('users', $tables, true)) {
        throw new RuntimeException('base encore vide');
    }
    $ecrire('-- Sauvegarde ' . date('Y-m-d H:i:s') . "\nSET NAMES " . DB_CHARSET . ";\nSET time_zone = '+00:00';\nSET FOREIGN_KEY_CHECKS = 0;\n");
    foreach ($tables as $t) {
        $q = '`' . str_replace('`', '``', $t) . '`';
        $creation = $db->query("SHOW CREATE TABLE $q")->fetchAll(PDO::FETCH_NUM)[0][1];
        $ecrire("\nDROP TABLE IF EXISTS $q;\n$creation;\n");
        if (in_array($t, SAUVEGARDE_SANS_CONTENU, true)) {
            continue;
        }
        $cols = $binaires = [];
        foreach ($db->query("SHOW COLUMNS FROM $q")->fetchAll(PDO::FETCH_ASSOC) as $c) {
            if (stripos($c['Extra'], 'VIRTUAL') !== false || stripos($c['Extra'], 'STORED') !== false || stripos($c['Extra'], 'PERSISTENT') !== false) {
                continue; // colonne calculée : recréée par la base
            }
            $binaires[] = preg_match('/blob|binary|^bit/i', $c['Type']) === 1;
            $cols[] = '`' . str_replace('`', '``', $c['Field']) . '`';
        }
        $entete = "INSERT INTO $q (" . implode(', ', $cols) . ") VALUES\n";
        $lot = '';
        $st = $db->query('SELECT ' . implode(', ', $cols) . " FROM $q");
        while ($ligne = $st->fetch(PDO::FETCH_NUM)) {
            foreach ($ligne as $i => $v) {
                $ligne[$i] = $v === null ? 'NULL' : ($binaires[$i] && $v !== '' ? '0x' . bin2hex((string)$v) : $db->quote((string)$v));
            }
            $lot .= ($lot === '' ? $entete : ",\n") . '(' . implode(',', $ligne) . ')';
            if (strlen($lot) > 400000) {
                $ecrire($lot . ";\n");
                $lot = '';
            }
        }
        $st->closeCursor();
        if ($lot !== '') {
            $ecrire($lot . ";\n");
        }
    }
    $ecrire("\nSET FOREIGN_KEY_CHECKS = 1;\n-- Fin de la sauvegarde\n");
}

/** ZIP chiffré (AES-256) d'une sauvegarde. @return string chemin temporaire, à supprimer après envoi */
function sauvegardeExporter(string $nom, string $phrase): string
{
    $source = array_column(sauvegardeListe(), 'chemin', 'nom')[$nom] ?? null;
    if ($source === null) {
        throw new RuntimeException('Sauvegarde introuvable.');
    }
    if (mb_strlen($phrase) < 12) {
        throw new RuntimeException('La phrase secrète doit faire au moins 12 caractères.');
    }
    if (!class_exists('ZipArchive') || !ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256)) {
        throw new RuntimeException('Ce serveur ne sait pas chiffrer un ZIP : récupérez le fichier dans app/config/sauvegardes par le gestionnaire de fichiers de l\'hébergeur.');
    }
    $base = sauvegardeDossier() . '/export-' . bin2hex(random_bytes(8));
    $sql = $base . '.sql';
    $zipF = $base . '.zip';
    try {
        $in = gzopen($source, 'rb');
        $out = fopen($sql, 'xb');
        @chmod($sql, 0600);
        while (!gzeof($in)) {
            $morceau = gzread($in, 1 << 20);
            if ($morceau === false || fwrite($out, $morceau) !== strlen($morceau)) {
                throw new RuntimeException('Copie incomplète (disque plein ?).');
            }
        }
        gzclose($in);
        fclose($out);
        $zip = new ZipArchive();
        if ($zip->open($zipF, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('ZIP impossible à créer.');
        }
        $zip->addFile($sql, 'import.sql');
        $zip->addFromString('LISEZMOI.txt', "Sauvegarde NaturoVisio ($nom)\r\n\r\nCe fichier contient des données de santé : gardez-le en lieu sûr.\r\n"
            . "Pour restaurer sur une base VIDE : déposez import.sql dans app/config/ sur le serveur, puis lancez le déploiement.\r\n");
        if (!$zip->setEncryptionName('import.sql', ZipArchive::EM_AES_256, $phrase) || !$zip->close()) {
            throw new RuntimeException('Chiffrement impossible.');
        }
        @chmod($zipF, 0600);
        return $zipF;
    } catch (Throwable $e) {
        @unlink($zipF);
        throw $e;
    } finally {
        @unlink($sql);
    }
}
