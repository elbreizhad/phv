<?php
/**
 * Adresse du cabinet en trois champs réutilisables : rue, code postal, ville.
 * user_settings.adresse_cabinet reste l'adresse complète, recomposée à chaque
 * enregistrement : factures et PHV continuent de la lire.
 */

/** Ajoute les colonnes et découpe les adresses déjà saisies, quand c'est sans ambiguïté. */
function syncAdresseSchema(PDO $db): array
{
    $cols = $db->query('SHOW COLUMNS FROM user_settings')->fetchAll(PDO::FETCH_COLUMN);
    if (in_array('ville_cabinet', $cols, true)) {
        return [];
    }
    $db->exec('ALTER TABLE user_settings ADD COLUMN rue_cabinet VARCHAR(255) NULL, ADD COLUMN code_postal_cabinet VARCHAR(10) NULL, ADD COLUMN ville_cabinet VARCHAR(100) NULL');
    $maj = $db->prepare('UPDATE user_settings SET rue_cabinet = ?, code_postal_cabinet = ?, ville_cabinet = ? WHERE id = ?');
    $n = 0;
    foreach ($db->query("SELECT id, adresse_cabinet FROM user_settings WHERE COALESCE(adresse_cabinet, '') <> ''")->fetchAll() as $l) {
        $a = adresseDecouper((string)$l['adresse_cabinet']);
        if ($a['code_postal'] !== '' && mb_strlen($a['rue']) <= 255 && mb_strlen($a['ville']) <= 100) {
            $maj->execute([$a['rue'], $a['code_postal'], $a['ville'], $l['id']]);
            $n++;
        }
    }
    return ["user_settings : rue, code postal et ville séparés ($n adresse(s) reprise(s))"];
}

/** « 1 rue X 27000 Évreux » en rue, code postal, ville (tout dans rue si le code postal est introuvable). */
function adresseDecouper(string $adresse): array
{
    $adresse = trim($adresse);
    if (preg_match('/^(.*)(?<!\d)(\d{5})[\s,]+(\p{L}[^\r\n,]*?)(?:[\s,]+France)?[\s,.]*$/su', $adresse, $m)) {
        return ['rue' => trim($m[1], " \t\r\n,;-"), 'code_postal' => $m[2], 'ville' => trim($m[3])];
    }
    return ['rue' => $adresse, 'code_postal' => '', 'ville' => ''];
}

function adresseComposer(string $rue, string $codePostal, string $ville): string
{
    return trim($rue . "\n" . trim($codePostal . ' ' . $ville));
}

/** Les trois champs du praticien, pour les formulaires et les réutilisations. */
function adresseCabinet(array $reglages, array $user = []): array
{
    if (trim((string)($reglages['code_postal_cabinet'] ?? '')) !== '') {
        return ['rue' => (string)$reglages['rue_cabinet'], 'code_postal' => (string)$reglages['code_postal_cabinet'], 'ville' => (string)$reglages['ville_cabinet']];
    }
    return adresseDecouper(trim((string)($reglages['adresse_cabinet'] ?? '')) ?: (string)($user['adresse'] ?? ''));
}
