<?php
/**
 * Visio de la consultation bêta : liaison directe entre les deux navigateurs
 * (WebRTC). Le serveur ne sert qu'à les mettre en relation (signalisation par
 * messages courts relevés régulièrement) : ni l'image ni le son n'y passent,
 * et rien n'est enregistré.
 *
 * Transcription « chacun sa voix » : chaque navigateur transcrit son propre
 * micro ; le texte de la cliente arrive par le canal de données de la visio.
 */
require_once __DIR__ . '/questionnaires.php'; // appUrlAbsolue()

function syncVisioSchema(PDO $db): array
{
    $db->exec("CREATE TABLE IF NOT EXISTS visio_salles (
        id INT AUTO_INCREMENT PRIMARY KEY,
        consultation_id INT NOT NULL UNIQUE,
        user_id INT NOT NULL,
        token CHAR(32) NOT NULL UNIQUE,
        statut ENUM('ouverte','terminee') NOT NULL DEFAULT 'ouverte',
        client_arrive_at DATETIME NULL,
        client_vu_at DATETIME NULL,
        admise TINYINT(1) NOT NULL DEFAULT 0,
        accord_transcription TINYINT(1) NULL,
        accord_at DATETIME NULL,
        expire_at DATETIME NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS visio_signaux (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        salle_id INT NOT NULL,
        de ENUM('p','c') NOT NULL,
        type VARCHAR(20) NOT NULL,
        contenu MEDIUMTEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (salle_id, id),
        FOREIGN KEY (salle_id) REFERENCES visio_salles(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Poste (navigateur) qui tient l'appel, de chaque côté : un seul à la fois
    $cols = $db->query('SHOW COLUMNS FROM visio_salles')->fetchAll(PDO::FETCH_COLUMN);
    foreach (['poste_p' => 'VARCHAR(80) NULL', 'praticien_vu_at' => 'DATETIME NULL', 'poste_c' => 'VARCHAR(80) NULL'] as $col => $def) {
        if (!in_array($col, $cols, true)) {
            $db->exec("ALTER TABLE visio_salles ADD COLUMN $col $def");
        }
    }
    return ['Tables de la visio vérifiées (visio_salles, visio_signaux).'];
}

/** Réglage manuel sur le serveur (config/visio.php, VISIO_ICE_SERVERS) : prioritaire s'il existe. */
function visioFichierManuel(): ?array
{
    $fichier = __DIR__ . '/../config/visio.php';
    if (is_file($fichier)) {
        require_once $fichier;
    }
    return defined('VISIO_ICE_SERVERS') && is_array(VISIO_ICE_SERVERS) && VISIO_ICE_SERVERS ? VISIO_ICE_SERVERS : null;
}

/** Clé du relais Cloudflare (Administration > Visio), dans config/visio-relais.php : jamais dans Git. */
function visioRelaisConfig(): array
{
    $cfg = ['cle_id' => '', 'secret' => ''];
    $fichier = __DIR__ . '/../config/visio-relais.php';
    if (is_file($fichier)) {
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($fichier, true);
        }
        $lu = (static fn() => include $fichier)();
        if (is_array($lu)) {
            $cfg = array_merge($cfg, array_intersect_key($lu, $cfg));
        }
    }
    return array_map(static fn($v) => trim((string)$v), $cfg);
}

function visioRelaisPret(): bool
{
    $cfg = visioRelaisConfig();
    return $cfg['cle_id'] !== '' && $cfg['secret'] !== '' && function_exists('curl_init');
}

/** @throws RuntimeException */
function visioRelaisEnregistrer(array $cfg): void
{
    $dossier = __DIR__ . '/../config';
    $tmp = $dossier . '/visio-relais.php.tmp' . bin2hex(random_bytes(4));
    $contenu = "<?php\n// Relais de la visio (Administration > Visio). Ne jamais mettre ce fichier dans Git.\nreturn " . var_export($cfg, true) . ";\n";
    if (!is_writable($dossier) || file_put_contents($tmp, $contenu, LOCK_EX) === false || !rename($tmp, $dossier . '/visio-relais.php')) {
        @unlink($tmp);
        throw new RuntimeException("Impossible d'écrire config/visio-relais.php sur le serveur (droits du dossier config/).");
    }
    @chmod($dossier . '/visio-relais.php', 0640);
}

/**
 * Accès temporaires au relais : la clé ne quitte jamais le serveur, les
 * navigateurs ne reçoivent qu'un identifiant qui expire. Rien sur le client
 * ni la séance n'est envoyé à Cloudflare ici.
 * @throws RuntimeException
 */
function visioRelaisAcces(array $cfg, int $duree): array
{
    if ($cfg['cle_id'] === '' || $cfg['secret'] === '' || !function_exists('curl_init')) {
        throw new RuntimeException("Le relais n'est pas réglé.");
    }
    $ch = curl_init('https://rtc.live.cloudflare.com/v1/turn/keys/' . rawurlencode($cfg['cle_id']) . '/credentials/generate-ice-servers');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 5,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $cfg['secret'], 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['ttl' => $duree])]);
    $corps = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if (in_array($code, [400, 401, 403, 404], true)) {
        throw new RuntimeException("Cloudflare refuse la clé : vérifiez l'identifiant et le code secret.");
    }
    $serveurs = [];
    $relais = false;
    foreach ((array)(json_decode((string)$corps, true)['iceServers'] ?? []) as $s) {
        // le port 53 est bloqué par les navigateurs et ralentit la connexion
        $urls = array_values(array_filter((array)($s['urls'] ?? []), static fn($u) => is_string($u) && preg_match('/^(stun|turns?):(?!.*:53(\?|$))/', $u)));
        if ($urls) {
            $relais = $relais || !empty($s['credential']);
            $serveurs[] = ['urls' => $urls] + array_intersect_key($s, ['username' => 1, 'credential' => 1]);
        }
    }
    if ($code < 200 || $code > 299 || !$relais) {
        throw new RuntimeException('Cloudflare ne répond pas correctement (code ' . $code . '). Réessayez dans un instant.');
    }
    return $serveurs;
}

/** Serveurs de mise en relation donnés aux deux navigateurs. Relais en panne : l'appel part quand même en direct. */
function visioIceServers(): array
{
    if ($manuel = visioFichierManuel()) {
        return $manuel;
    }
    if (visioRelaisPret()) {
        try {
            return visioRelaisAcces(visioRelaisConfig(), 12 * 3600);
        } catch (RuntimeException $e) {
            error_log('Visio, relais indisponible : ' . $e->getMessage());
        }
    }
    return [['urls' => 'stun:stun.l.google.com:19302']];
}

function visioUrlClient(string $token): string
{
    return appUrlAbsolue() . '/index.php?page=visio&t=' . $token;
}

/** Salle de la consultation (créée si besoin quand $creer). */
function visioSalle(PDO $db, int $consultId, int $userId, bool $creer = false, ?string $expireAu = null): ?array
{
    // lien préparé à l'avance depuis l'agenda : valable jusqu'au lendemain du rendez-vous
    $expire = date('Y-m-d H:i:s', strtotime('+2 days'));
    if ($expireAu !== null && $expireAu > $expire) {
        $expire = $expireAu;
    }
    $st = $db->prepare("SELECT * FROM visio_salles WHERE consultation_id = ? AND user_id = ?");
    $st->execute([$consultId, $userId]);
    $s = $st->fetch() ?: null;
    if ($s && $creer && ($s['statut'] === 'terminee' || $s['expire_at'] < date('Y-m-d H:i:s'))) {
        // Rouverte : tout repart de zéro, sauf le lien, que le client a peut-être déjà reçu
        $db->prepare("DELETE FROM visio_signaux WHERE salle_id = ?")->execute([$s['id']]);
        $db->prepare("UPDATE visio_salles SET statut = 'ouverte', client_arrive_at = NULL, client_vu_at = NULL, admise = 0, accord_transcription = NULL, accord_at = NULL,
            poste_p = NULL, praticien_vu_at = NULL, poste_c = NULL, expire_at = ? WHERE id = ?")->execute([$expire, $s['id']]);
        return visioSalle($db, $consultId, $userId);
    }
    if (!$s && $creer) {
        $db->prepare("INSERT INTO visio_salles (consultation_id, user_id, token, expire_at) VALUES (?, ?, ?, ?)")
            ->execute([$consultId, $userId, bin2hex(random_bytes(16)), $expire]);
        return visioSalle($db, $consultId, $userId);
    }
    if ($s && $creer && $expireAu !== null && $s['expire_at'] < $expire) {
        $db->prepare("UPDATE visio_salles SET expire_at = ? WHERE id = ?")->execute([$expire, $s['id']]);
        $s['expire_at'] = $expire;
    }
    return $s;
}

/** Le rendez-vous de cette séance est-il annulé (et aucun autre prévu) ? */
function rdvVisioAnnule(PDO $db, int $consultId): bool
{
    $st = $db->prepare("SELECT COUNT(*) > 0 AND SUM(statut <> 'annule') = 0 FROM rendez_vous WHERE consultation_id = ?");
    $st->execute([$consultId]);
    return (bool)$st->fetchColumn();
}

/** Salle par le jeton de la cliente (null si inconnue ou expirée ; voir son statut si terminée). */
function visioSalleParToken(PDO $db, string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
        return null;
    }
    $st = $db->prepare("SELECT s.*, u.prenom AS praticien_prenom, u.nom AS praticien_nom, cl.prenom AS client_prenom
        FROM visio_salles s JOIN users u ON u.id = s.user_id
        JOIN consultations c ON c.id = s.consultation_id JOIN clients cl ON cl.id = c.client_id
        WHERE s.token = ? AND s.expire_at > NOW()");
    $st->execute([$token]);
    return $st->fetch() ?: null;
}

function visioSignal(PDO $db, int $salleId, string $de, string $type, $contenu = null): void
{
    $db->prepare("INSERT INTO visio_signaux (salle_id, de, type, contenu) VALUES (?, ?, ?, ?)")
        ->execute([$salleId, $de, $type, $contenu === null ? null : json_encode($contenu, JSON_UNESCAPED_UNICODE)]);
}

/** Messages de l'autre côté depuis $depuis. */
function visioSignaux(PDO $db, int $salleId, string $pour, int $depuis): array
{
    $st = $db->prepare("SELECT id, type, contenu FROM visio_signaux WHERE salle_id = ? AND de = ? AND id > ? ORDER BY id LIMIT 200");
    $st->execute([$salleId, $pour === 'p' ? 'c' : 'p', $depuis]);
    return array_map(fn($r) => ['id' => (int)$r['id'], 'type' => $r['type'], 'contenu' => $r['contenu'] === null ? null : json_decode($r['contenu'], true)], $st->fetchAll());
}

/** Identifiant de poste envoyé par la page (« navigateur » ou « navigateur.onglet »), nettoyé. */
function visioPoste($v): string
{
    return is_string($v) && preg_match('/^[a-z0-9]{6,36}(\.[a-z0-9]{4,36})?$/', $v) ? $v : '';
}

/** Client présent dans la salle ou dans l'appel (page ouverte il y a moins de 15 secondes) ? */
function visioClientPresent(array $s): bool
{
    return $s['client_arrive_at'] !== null && $s['client_vu_at'] && time() - strtotime($s['client_vu_at']) < 15;
}

/** En visio avec un client qui n'a pas accepté la transcription : aucun son ne doit être transcrit. */
function visioTranscriptionRefusee(PDO $db, int $consultId, int $userId): bool
{
    $st = $db->prepare("SELECT 1 FROM visio_salles WHERE consultation_id = ? AND user_id = ? AND statut = 'ouverte' AND admise = 1
        AND client_vu_at > NOW() - INTERVAL 30 SECOND AND COALESCE(accord_transcription, 0) = 0");
    $st->execute([$consultId, $userId]);
    return (bool)$st->fetchColumn();
}

/** État public de la salle, vu par l'un ou l'autre côté. */
function visioEtat(array $s): array
{
    return [
        'statut' => $s['statut'],
        'client_present' => visioClientPresent($s),
        'client_arrive_at' => $s['client_arrive_at'],
        'admise' => (bool)$s['admise'],
        'accord_transcription' => $s['accord_transcription'] === null ? null : (bool)$s['accord_transcription'],
        'accord_at' => $s['accord_at'],
        'paiement' => visioPaiement((int)$s['consultation_id']),
    ];
}

/** Règlement demandé pour la séance (affiché dans la salle d'attente de la cliente). */
function visioPaiement(int $consultId): ?array
{
    require_once __DIR__ . '/paiements.php';
    try {
        $pay = paySeanceConsultation(getDB(), $consultId);
    } catch (PDOException $e) {
        return null; // table créée au prochain déploiement
    }
    if (!$pay) {
        return null;
    }
    return ['statut' => $pay['statut'], 'montant' => payEuros((int)$pay['montant_cents']), 'libelle' => $pay['libelle'],
            'url' => url('payer', ['t' => $pay['token']])];
}

/** Conseils d'une fiche montrés à la cliente (pas de description ni de signes : aucun diagnostic). */
function visioFichePourCliente(string $nom): ?array
{
    $champs = [
        'conseils_alimentation' => 'Alimentation', 'aliments_privilegier' => 'À privilégier', 'aliments_eviter' => 'À limiter',
        'conseils_activite' => 'Activité', 'conseils_stress' => 'Gestion du stress', 'conseils_routine' => 'Au quotidien',
    ];
    foreach (getFichesPathologies() as $f) {
        if ($f['nom'] === $nom) {
            $sections = [];
            foreach ($champs as $k => $titre) {
                if (trim((string)($f[$k] ?? '')) !== '') {
                    $sections[] = ['titre' => $titre, 'texte' => trim((string)$f[$k])];
                }
            }
            // le nom de la fiche est celui d'un trouble de santé : il reste chez le praticien
            return ['titre' => 'Conseils pour votre quotidien', 'sections' => $sections];
        }
    }
    return null;
}
