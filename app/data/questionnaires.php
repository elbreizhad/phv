<?php
/**
 * Questionnaires remplis par la cliente, sans compte, depuis un lien à jeton :
 *  - « avant » : quelques jours avant la séance (préremplit les notes) ;
 *  - « suivi » : à J+7 et J+21 après la séance (courbes d'évolution).
 * Les réponses ne vont qu'à la praticienne ; aucune IA ici.
 */

function syncQuestionnairesSchema(PDO $db): array
{
    $db->exec("CREATE TABLE IF NOT EXISTS questionnaires_cliente (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        client_id INT NOT NULL,
        consultation_id INT NULL,
        type ENUM('avant','suivi') NOT NULL,
        jour SMALLINT NULL,
        token CHAR(32) NOT NULL UNIQUE,
        echeance DATE NULL,
        expire_at DATETIME NOT NULL,
        rempli_at DATETIME NULL,
        reponses JSON NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (client_id), INDEX (consultation_id),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
        FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    return ['Table des questionnaires cliente vérifiée (questionnaires_cliente).'];
}

/** Échelles de 1 à 10 (10 = très bien) : clé => [question, libellé court]. */
function questEchelles(): array
{
    return [
        'energie'   => ['Votre énergie dans la journée', 'Énergie'],
        'sommeil'   => ['La qualité de votre sommeil', 'Sommeil'],
        'digestion' => ['Votre confort digestif', 'Digestion'],
        'serenite'  => ['Votre sérénité (10 = pas de stress)', 'Sérénité'],
    ];
}

/** Questions ouvertes selon le type : clé => [question, repère de l'anamnèse lié]. */
function questTextes(string $type): array
{
    if ($type === 'suivi') {
        return ['commentaire' => ["Un mot sur ces derniers jours (ce qui va mieux, ce qui est difficile)", '']];
    }
    return [
        'changements'  => ["Qu'est-ce qui vous amène, ou qu'est-ce qui a changé depuis notre dernière séance ?", ''],
        'traitements'  => ['Traitements, compléments ou plantes que vous prenez en ce moment', 'traitements'],
        'attentes'     => ['Ce que vous attendez de cette séance', 'motif'],
    ];
}

/** Choix « conseils suivis » (questionnaire de suivi). */
function questSuivi(): array
{
    return ['tous' => 'Presque tous', 'partie' => 'Une partie', 'peu' => 'Peu'];
}

/** Adresse complète de l'appli (APP_URL est souvent vide = chemin relatif). */
function appUrlAbsolue(): string
{
    if (preg_match('#^https?://#', APP_URL)) {
        return rtrim(APP_URL, '/');
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $hote = preg_replace('/[^A-Za-z0-9.:-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $dossier = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    return ($https ? 'https' : 'http') . '://' . $hote . (APP_URL !== '' ? rtrim(APP_URL, '/') : $dossier);
}

function questUrl(string $token): string
{
    return appUrlAbsolue() . '/index.php?page=questionnaire&t=' . $token;
}

/** Crée un lien de questionnaire et renvoie son jeton. */
function questCreer(PDO $db, int $userId, int $clientId, ?int $consultId, string $type, ?int $jour = null, ?string $echeance = null, ?int $rdvId = null): string
{
    $token = bin2hex(random_bytes(16));
    $expire = date('Y-m-d H:i:s', strtotime(($echeance ?? 'today') . ' +30 days'));
    $db->prepare("INSERT INTO questionnaires_cliente (user_id, client_id, consultation_id, type, jour, token, echeance, expire_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
        ->execute([$userId, $clientId, $consultId, $type, $jour, $token, $echeance, $expire]);
    if ($rdvId) {
        $db->prepare('UPDATE questionnaires_cliente SET rdv_id = ? WHERE token = ?')->execute([$rdvId, $token]);
    }
    return $token;
}

/** Questionnaire public par jeton (null si inconnu ou expiré). */
function questParToken(PDO $db, string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
        return null;
    }
    $st = $db->prepare("SELECT q.*, u.prenom AS praticien_prenom, u.nom AS praticien_nom, cl.prenom AS client_prenom
        FROM questionnaires_cliente q JOIN users u ON u.id = q.user_id JOIN clients cl ON cl.id = q.client_id
        WHERE q.token = ? AND q.expire_at > NOW()");
    $st->execute([$token]);
    return $st->fetch() ?: null;
}

/** Ce que le client a écrit librement dans ses réponses (sans les notes de 1 à 10). */
function questTexteLibre(string $type, ?array $reponses): string
{
    return trim(implode("\n", array_filter(array_map(fn($k) => trim((string)($reponses[$k] ?? '')), array_keys(questTextes($type))), 'strlen')));
}

/** Questionnaires remplis par ce client, du plus récent au plus ancien. */
function questRemplis(PDO $db, int $userId, int $clientId): array
{
    try {
        $st = $db->prepare("SELECT id, type, jour, reponses, rempli_at FROM questionnaires_cliente
            WHERE user_id = ? AND client_id = ? AND rempli_at IS NOT NULL ORDER BY rempli_at DESC LIMIT 60");
        $st->execute([$userId, $clientId]);
        $lignes = $st->fetchAll();
    } catch (PDOException $e) {
        return []; // table créée à la prochaine mise à niveau
    }
    return array_map(static function (array $q): array {
        $q['reponses'] = json_decode((string)$q['reponses'], true) ?: [];
        $q['titre'] = $q['type'] === 'suivi' ? 'Suivi' . ($q['jour'] ? ' J+' . (int)$q['jour'] : '') : 'Avant la séance';
        return $q;
    }, $lignes);
}

/** Valide et enregistre les réponses (une seule fois). */
function questEnregistrer(PDO $db, array $q, array $post): bool
{
    $rep = [];
    foreach (array_keys(questEchelles()) as $k) {
        $v = (int)($post[$k] ?? 0);
        $rep[$k] = $v >= 1 && $v <= 10 ? $v : null;
    }
    foreach (array_keys(questTextes($q['type'])) as $k) {
        $rep[$k] = trim(mb_substr((string)($post[$k] ?? ''), 0, 2000));
    }
    if ($q['type'] === 'suivi') {
        $rep['conseils'] = isset(questSuivi()[$post['conseils'] ?? '']) ? $post['conseils'] : '';
    }
    if (array_filter($rep, static fn($v) => $v !== null && $v !== '') === []) {
        return false; // rien de rempli : le lien reste utilisable
    }
    $st = $db->prepare("UPDATE questionnaires_cliente SET reponses = ?, rempli_at = NOW() WHERE id = ? AND rempli_at IS NULL");
    $st->execute([json_encode($rep, JSON_UNESCAPED_UNICODE), $q['id']]);
    return $st->rowCount() > 0;
}

/**
 * Données affichées dans la consultation bêta : questionnaires de la séance
 * (avant + liens de suivi) et historique des réponses de la cliente.
 */
function questPourSeance(PDO $db, int $userId, int $clientId, int $consultId): array
{
    // Envoyé avant que la séance n'existe : on le rattache à celle du même rendez-vous ou du même jour
    try {
        $db->prepare("UPDATE questionnaires_cliente q
                JOIN rendez_vous r ON r.id = q.rdv_id AND r.user_id = q.user_id
                JOIN consultations c ON c.id = ? AND c.user_id = q.user_id AND c.client_id = q.client_id
                SET q.consultation_id = c.id
                WHERE q.user_id = ? AND q.client_id = ? AND q.type = 'avant' AND q.consultation_id IS NULL
                  AND (r.consultation_id = c.id OR (r.consultation_id IS NULL AND r.date_rdv = DATE(c.date_consultation)))")
            ->execute([$consultId, $userId, $clientId]);
    } catch (PDOException $e) {
        // colonne créée à la prochaine mise à niveau
    }
    $st = $db->prepare("SELECT q.*, c.date_consultation FROM questionnaires_cliente q
        LEFT JOIN consultations c ON c.id = q.consultation_id
        WHERE q.user_id = ? AND q.client_id = ? ORDER BY COALESCE(q.rempli_at, q.created_at)");
    $st->execute([$userId, $clientId]);
    $avant = null;
    $suivis = [];
    $historique = [];
    foreach ($st->fetchAll() as $q) {
        $rep = $q['reponses'] ? (json_decode($q['reponses'], true) ?: []) : null;
        $item = ['type' => $q['type'], 'jour' => $q['jour'] !== null ? (int)$q['jour'] : null, 'url' => questUrl($q['token']),
                 'echeance' => $q['echeance'], 'rempli_at' => $q['rempli_at'], 'expire' => $q['expire_at'] < date('Y-m-d H:i:s'), 'reponses' => $rep];
        if ((int)$q['consultation_id'] === $consultId) {
            if ($q['type'] === 'avant') {
                $avant = $item; // le plus récent l'emporte
            } else {
                $suivis[] = $item;
            }
        }
        if ($rep) {
            $historique[] = ['date' => substr((string)$q['rempli_at'], 0, 10), 'type' => $q['type'], 'jour' => $item['jour'],
                             'echelles' => array_intersect_key($rep, questEchelles()), 'conseils' => $rep['conseils'] ?? ''];
        }
    }
    usort($suivis, fn($a, $b) => $a['jour'] <=> $b['jour']);
    return ['avant' => $avant, 'suivis' => $suivis, 'historique' => array_slice($historique, -8)];
}
