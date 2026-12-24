<?php
/**
 * Crédits IA.
 *
 * Chaque formule donne des crédits par mois (Pro, Premium) ; le praticien peut
 * en acheter en plus (ils n'expirent pas et servent une fois les crédits du
 * mois épuisés). Chaque action a un prix fixe en crédits, connu d'avance :
 *  - séance avec l'IA (transcription, questions, brouillon du PHV…) : comptée
 *    une seule fois par consultation et par mois ;
 *  - assistant de la bibliothèque : question, préparation d'un PHV, langage simple ;
 *  - import de document : selon le nombre de pages.
 * Les tokens réels restent suivis dans ia_journal (coûts, côté administration).
 * Les administrateurs ne consomment pas de crédits.
 * Réglages : Administration › IA.
 */

const IA_CREDITS_MOIS_DEFAUT = 300;      // Premium
const IA_CREDITS_MOIS_PRO_DEFAUT = 100;  // Pro
const IA_CREDITS_PAR_SEANCE = 10;        // conversion des anciens réglages en séances

function syncIaQuotaSchema(PDO $db): array
{
    $db->exec("CREATE TABLE IF NOT EXISTS ia_seances (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        consultation_id INT NOT NULL,
        mois CHAR(7) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_seance (user_id, consultation_id, mois),
        KEY idx_mois (user_id, mois)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS ia_imports (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        pages INT NOT NULL,
        fiches INT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_user (user_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Mouvements de crédits : une ligne par débit (source quota du mois ou crédits achetés)
    $db->exec("CREATE TABLE IF NOT EXISTS ia_mouvements (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        mois CHAR(7) NOT NULL,
        action VARCHAR(30) NOT NULL,
        credits INT NOT NULL,
        source VARCHAR(6) NOT NULL DEFAULT 'quota',
        consultation_id INT NULL,
        detail VARCHAR(160) NOT NULL DEFAULT '',
        ref VARCHAR(40) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_ref (ref),
        KEY idx_mois (user_id, mois, source),
        KEY idx_seance (user_id, consultation_id, mois, action)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $log = ['Crédits IA vérifiés (mouvements, séances, imports).'];
    // Reprise des séances déjà comptées avec l'ancien système (une fois : ref unique)
    try {
        $cols = $db->query("SHOW COLUMNS FROM ia_seances")->fetchAll(PDO::FETCH_COLUMN);
        $colCredit = in_array('credit', $cols, true) ? "IF(credit = 1, 'achat', 'quota')" : "'quota'";
        $n = $db->exec("INSERT IGNORE INTO ia_mouvements (user_id, mois, action, credits, source, consultation_id, detail, ref, created_at)
            SELECT user_id, mois, 'seance', " . IA_CREDITS_PAR_SEANCE . ", $colCredit, consultation_id, 'Séance (reprise)', CONCAT('seance:', id), created_at FROM ia_seances");
        if ($n) {
            $log[] = "$n séance(s) IA reprise(s) en crédits.";
        }
    } catch (PDOException $e) {
    }
    return $log;
}

/** Barème : action => [libellé, crédits]. */
function iaBareme(): array
{
    $c = function_exists('iaConfig') ? iaConfig() : [];
    return [
        'seance' => ["Séance avec l'IA (transcription, questions, brouillon du PHV), comptée une fois par consultation", (int)($c['cout_seance'] ?? 10)],
        'biblio_question' => ['Question à la bibliothèque', (int)($c['cout_biblio_question'] ?? 1)],
        'biblio_phv' => ['Préparer un PHV depuis vos notes', (int)($c['cout_biblio_phv'] ?? 3)],
        'langage_simple' => ['PHV réécrit en langage simple', (int)($c['cout_langage_simple'] ?? 1)],
        'reservation' => ['Réservation en ligne préparée par l\'IA', (int)($c['cout_reservation'] ?? 2)],
        'import' => ['Import de document : 1 crédit par ' . max(1, (int)($c['import_pages_par_credit'] ?? 2)) . ' page' . (max(1, (int)($c['import_pages_par_credit'] ?? 2)) > 1 ? 's' : ''), 0],
    ];
}

/** Prix d'une action en crédits. */
function iaPrixAction(string $action): int
{
    return max(0, (int)(iaBareme()[$action][1] ?? 1));
}

/** Prix d'un import de $pages pages. */
function iaPrixImport(int $pages): int
{
    $par = max(1, (int)(iaConfig()['import_pages_par_credit'] ?? 2));
    return max(1, (int)ceil(max(1, $pages) / $par));
}

/** Crédits compris chaque mois dans la formule (0 = illimité). */
function iaCreditsMois(?int $userId = null): int
{
    $cfg = function_exists('iaConfig') ? iaConfig() : [];
    if ($userId !== null) {
        require_once __DIR__ . '/formules.php';
        $f = formuleDe($userId);
        if ($f === 'essentiel') {
            return 0;
        }
        if ($f === 'pro') {
            return max(0, (int)($cfg['credits_mois_pro'] ?? IA_CREDITS_MOIS_PRO_DEFAUT));
        }
    }
    return max(0, (int)($cfg['credits_mois'] ?? IA_CREDITS_MOIS_DEFAUT));
}

/** Crédits du mois déjà utilisés (hors crédits achetés). */
function iaCreditsUtilisesMois(PDO $db, int $userId): int
{
    try {
        $st = $db->prepare("SELECT COALESCE(SUM(credits), 0) FROM ia_mouvements WHERE user_id = ? AND mois = ? AND source = 'quota'");
        $st->execute([$userId, date('Y-m')]);
        return (int)$st->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}

/** Crédits achetés et pas encore utilisés (ils n'expirent pas). */
function iaCreditsRestants(PDO $db, int $userId): int
{
    try {
        $st = $db->prepare("SELECT COALESCE(SUM(COALESCE(credits, seances * " . IA_CREDITS_PAR_SEANCE . ")), 0) FROM ia_credits WHERE user_id = ? AND statut = 'paye'");
        $st->execute([$userId]);
        $achetes = (int)$st->fetchColumn();
        if ($achetes === 0) {
            return 0;
        }
        $st = $db->prepare("SELECT COALESCE(SUM(credits), 0) FROM ia_mouvements WHERE user_id = ? AND source = 'achat'");
        $st->execute([$userId]);
        return max(0, $achetes - (int)$st->fetchColumn());
    } catch (PDOException $e) {
        return 0; // tables pas encore créées
    }
}

/**
 * Solde complet : ['mois' => crédits du mois (0 = illimité), 'utilises' => …,
 * 'reste_mois' => … (null = illimité), 'achetes' => …, 'disponibles' => … (null = illimité)].
 */
function iaSolde(PDO $db, int $userId): array
{
    $mois = iaCreditsMois($userId);
    $util = iaCreditsUtilisesMois($db, $userId);
    $ach = iaCreditsRestants($db, $userId);
    require_once __DIR__ . '/formules.php';
    if (!isAdmin() && formuleDe($userId) === 'essentiel') {
        // Essentiel : pas d'IA, ni crédits du mois ni crédits achetés utilisables.
        return ['mois' => 0, 'utilises' => $util, 'reste_mois' => 0, 'achetes' => $ach, 'disponibles' => 0];
    }
    // 0 crédit réglé par l'admin pour une formule avec IA = illimité.
    $reste = $mois > 0 ? max(0, $mois - $util) : null;
    return ['mois' => $mois, 'utilises' => $util, 'reste_mois' => $reste, 'achetes' => $ach,
            'disponibles' => $reste === null ? null : $reste + $ach];
}

/** Assez de crédits pour une action de $credits ? */
function iaPeutDebiter(PDO $db, int $userId, int $credits): bool
{
    if (isAdmin() || $credits <= 0) {
        return true;
    }
    $s = iaSolde($db, $userId);
    return $s['disponibles'] === null || $s['disponibles'] >= $credits;
}

/** Message quand les crédits manquent. */
function iaMessageCreditsManquants(int $credits): string
{
    return "Il vous faut $credits crédit" . ($credits > 1 ? 's' : '') . " IA pour cette action et votre solde ne suffit pas. "
        . "Ajoutez des crédits depuis Réglages › Abonnement, ou continuez sans IA. Les crédits de votre formule repartent le 1er du mois.";
}

/**
 * Débite $credits : d'abord les crédits du mois, puis les crédits achetés.
 * @throws RuntimeException si le solde ne suffit pas
 */
function iaDebiter(PDO $db, int $userId, string $action, int $credits, ?int $consultId = null, string $detail = ''): void
{
    if (isAdmin() || $credits <= 0) {
        return;
    }
    $s = iaSolde($db, $userId);
    if ($s['disponibles'] !== null && $s['disponibles'] < $credits) {
        throw new RuntimeException(iaMessageCreditsManquants($credits));
    }
    $duMois = $s['reste_mois'] === null ? $credits : min($credits, $s['reste_mois']);
    $achat = $credits - $duMois;
    $ins = $db->prepare("INSERT INTO ia_mouvements (user_id, mois, action, credits, source, consultation_id, detail) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $detail = mb_substr($detail, 0, 160);
    if ($duMois > 0) {
        $ins->execute([$userId, date('Y-m'), $action, $duMois, 'quota', $consultId, $detail]);
    }
    if ($achat > 0) {
        $ins->execute([$userId, date('Y-m'), $action, $achat, 'achat', $consultId, $detail]);
    }
}

/**
 * Avant l'appel : la séance est-elle déjà comptée, sinon reste-t-il assez de crédits ?
 * Rien n'est débité ici : un service en panne ne coûte rien.
 * @throws RuntimeException
 */
function iaSeancePossible(PDO $db, int $userId, ?int $consultId): void
{
    if (!$consultId || isAdmin() || iaSeanceDejaComptee($db, $userId, $consultId)) {
        return;
    }
    try {
        $s = iaSolde($db, $userId);
    } catch (PDOException $e) {
        return; // table pas encore créée : on ne bloque pas
    }
    if ($s['disponibles'] !== null && $s['disponibles'] < iaPrixAction('seance')) {
        throw new RuntimeException(iaMessageCreditsManquants(iaPrixAction('seance')));
    }
}

/**
 * Séance avec l'IA (appelée après une réponse réussie) : débitée une seule fois par consultation et par mois,
 * quel que soit le nombre de transcriptions, questions ou brouillons, même
 * lancés au même instant depuis deux appareils.
 */
function iaQuotaSeance(PDO $db, int $userId, ?int $consultId): void
{
    if (!$consultId || isAdmin()) {
        return;
    }
    $verrou = 'nv-ia-' . $userId;
    try {
        $db->prepare('SELECT GET_LOCK(?, 10)')->execute([$verrou]);
        if (!iaSeanceDejaComptee($db, $userId, $consultId)) {
            iaDebiter($db, $userId, 'seance', iaPrixAction('seance'), $consultId, 'Séance');
        }
    } catch (PDOException | RuntimeException $e) {
        // table pas encore créée, ou derniers crédits partis pendant l'appel : la réponse déjà obtenue est donnée
        error_log('Débit de la séance IA : ' . $e->getMessage());
    } finally {
        try {
            $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$verrou]);
        } catch (PDOException $e) {
        }
    }
}

/** Séance déjà débitée ce mois-ci ? (pour afficher « déjà comptée ») */
function iaSeanceDejaComptee(PDO $db, int $userId, int $consultId): bool
{
    try {
        $st = $db->prepare("SELECT 1 FROM ia_mouvements WHERE user_id = ? AND consultation_id = ? AND mois = ? AND action = 'seance' LIMIT 1");
        $st->execute([$userId, $consultId, date('Y-m')]);
        return (bool)$st->fetchColumn();
    } catch (PDOException $e) {
        return false;
    }
}

/** Derniers mouvements du praticien (les plus récents d'abord). */
function iaMouvements(PDO $db, int $userId, int $limite = 15): array
{
    try {
        $st = $db->prepare("SELECT action, SUM(credits) credits, MIN(detail) detail, MAX(created_at) quand FROM ia_mouvements WHERE user_id = ?
            GROUP BY action, consultation_id, DATE(created_at), IF(consultation_id IS NULL, id, 0) ORDER BY quand DESC LIMIT " . (int)$limite);
        $st->execute([$userId]);
        return $st->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

/** Libellé court d'une action. */
function iaLibelleAction(string $action): string
{
    return ['seance' => 'Séance avec l\'IA', 'biblio_question' => 'Question à la bibliothèque', 'biblio_phv' => 'PHV préparé depuis les notes',
            'langage_simple' => 'Langage simple', 'reservation' => 'Réservation en ligne préparée', 'import' => 'Import de document'][$action] ?? $action;
}
