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
    return ['Tables de la visio vérifiées (visio_salles, visio_signaux).'];
}

/** Serveurs STUN/TURN : config/visio.php (VISIO_ICE_SERVERS) s'il existe, sinon un STUN public. */
function visioIceServers(): array
{
    $fichier = __DIR__ . '/../config/visio.php';
    if (file_exists($fichier)) {
        require_once $fichier;
    }
    if (defined('VISIO_ICE_SERVERS') && is_array(VISIO_ICE_SERVERS) && VISIO_ICE_SERVERS) {
        return VISIO_ICE_SERVERS;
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
        // nouvelle séance de visio : nouveau lien, tout repart de zéro
        $db->prepare("DELETE FROM visio_salles WHERE id = ?")->execute([$s['id']]);
        $s = null;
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

/** État public de la salle, vu par l'un ou l'autre côté. */
function visioEtat(array $s): array
{
    $vu = $s['client_vu_at'] ? strtotime($s['client_vu_at']) : 0;
    return [
        'statut' => $s['statut'],
        'client_present' => $s['client_arrive_at'] !== null && time() - $vu < 15,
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
            return ['titre' => $nom, 'sections' => $sections];
        }
    }
    return null;
}
