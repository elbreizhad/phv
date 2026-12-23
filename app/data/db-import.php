<?php
/**
 * Import d'une sauvegarde SQL (export phpMyAdmin) au déploiement, pour
 * remettre l'appli en ligne sur un nouvel hébergement.
 *
 * Le fichier est déposé À LA MAIN sur le serveur (jamais dans le dépôt Git :
 * il contient des données de santé) à l'emplacement config/import.sql de
 * l'appli, protégé par .htaccess. Il est supprimé après un import réussi.
 *
 * Sécurité des données : l'import n'a lieu QUE si la base n'a pas encore de
 * table `users` (base neuve). Une base déjà en service n'est jamais écrasée.
 */

/** Chemin du fichier d'import attendu. */
function dbImportPath(string $appDir): string
{
    return $appDir . '/config/import.sql';
}

/**
 * @return string[] lignes de log (vide si aucun fichier à importer)
 */
function dbImportIfNeeded(PDO $db, string $appDir): array
{
    $file = dbImportPath($appDir);
    if (!is_file($file)) {
        return [];
    }

    if ($db->query("SHOW TABLES LIKE 'users'")->fetch()) {
        return ["Import ignoré : la base contient déjà des données (table users). "
              . "Supprimez config/import.sql du serveur (il contient des données de santé)."];
    }

    $sql = file_get_contents($file);
    if ($sql === false || trim($sql) === '') {
        return ["Attention : config/import.sql est vide ou illisible, import ignoré."];
    }
    if (substr($sql, 0, 3) === "\xEF\xBB\xBF") {
        $sql = substr($sql, 3);
    }

    $statements = dbImportSplit($sql);

    // Tables créées par la sauvegarde : si une étape précédente du déploiement
    // les a déjà créées (vides ou presque, la base n'ayant pas d'utilisateurs),
    // on les retire pour laisser la sauvegarde les recréer à l'identique.
    $tables = [];
    foreach ($statements as $st) {
        if (preg_match('/^\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_]+)`?/i', $st, $m)) {
            $tables[] = $m[1];
        }
    }
    if (!$tables) {
        return ["Attention : config/import.sql ne contient aucune table, import ignoré."];
    }

    $fuseau = $db->query('SELECT @@session.time_zone')->fetchColumn();
    $db->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        foreach ($tables as $t) {
            $db->exec('DROP TABLE IF EXISTS `' . $t . '`');
        }
        $n = 0;
        foreach ($statements as $st) {
            // Transactions de l'export gérées ici : chaque instruction est appliquée.
            if (preg_match('/^\s*(START\s+TRANSACTION|BEGIN|COMMIT)\s*$/i', $st)) {
                continue;
            }
            // L'export peut viser l'ancienne base par son nom : on reste sur la base configurée.
            if (preg_match('/^\s*(USE\s|CREATE\s+DATABASE)/i', $st)) {
                continue;
            }
            $db->exec($st);
            $n++;
        }
    } catch (Throwable $e) {
        $db->exec('SET FOREIGN_KEY_CHECKS = 1');
        $db->exec('SET time_zone = ' . $db->quote($fuseau));
        return ["ERREUR pendant l'import de config/import.sql : " . $e->getMessage()
              . " — le fichier est conservé, corrigez puis relancez le déploiement."];
    }
    $db->exec('SET FOREIGN_KEY_CHECKS = 1');
    $db->exec('SET time_zone = ' . $db->quote($fuseau)); // la sauvegarde a pu le changer

    $nbUsers = (int) $db->query("SELECT COUNT(*) FROM users")->fetchColumn();
    @unlink($file);

    return [
        "Sauvegarde importée : " . count($tables) . " tables, $n instructions, $nbUsers compte(s) utilisateur.",
        is_file($file)
            ? "Attention : impossible de supprimer config/import.sql, supprimez-le à la main (données de santé)."
            : "Fichier config/import.sql supprimé du serveur.",
    ];
}

/**
 * Découpe un script SQL en instructions, en respectant les chaînes, les
 * identifiants entre accents graves et les commentaires.
 * Les commentaires conditionnels MySQL du type "/*!40101 ... *\/" sont
 * conservés (ce sont des instructions).
 */
function dbImportSplit(string $sql): array
{
    $out = [];
    $cur = '';
    $len = strlen($sql);
    $quote = null;

    for ($i = 0; $i < $len; $i++) {
        $c = $sql[$i];

        if ($quote !== null) {
            $cur .= $c;
            if ($c === '\\' && $quote !== '`' && $i + 1 < $len) {
                $cur .= $sql[++$i];
            } elseif ($c === $quote) {
                if ($i + 1 < $len && $sql[$i + 1] === $quote) {
                    $cur .= $sql[++$i]; // guillemet doublé
                } else {
                    $quote = null;
                }
            }
            continue;
        }

        if ($c === "'" || $c === '"' || $c === '`') {
            $quote = $c;
            $cur .= $c;
            continue;
        }

        // Commentaire ligne : "-- " ou "#"
        if (($c === '-' && substr($sql, $i, 3) === '-- ') || ($c === '-' && substr($sql, $i, 3) === "--\n") || $c === '#') {
            $eol = strpos($sql, "\n", $i);
            $i = $eol === false ? $len : $eol;
            $cur .= "\n";
            continue;
        }

        // Commentaire bloc (sauf commentaire conditionnel /*! ... */)
        if ($c === '/' && $i + 1 < $len && $sql[$i + 1] === '*' && ($i + 2 >= $len || $sql[$i + 2] !== '!')) {
            $end = strpos($sql, '*/', $i + 2);
            $i = $end === false ? $len : $end + 1;
            continue;
        }

        if ($c === ';') {
            if (trim($cur) !== '') {
                $out[] = trim($cur);
            }
            $cur = '';
            continue;
        }

        $cur .= $c;
    }
    if (trim($cur) !== '') {
        $out[] = trim($cur);
    }
    return $out;
}
