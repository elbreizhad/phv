<?php
/**
 * Quota IA Premium : nombre de séances par mois où l'IA (questions, brouillon
 * du PHV, transcription Voxtral) peut servir. Une séance déjà comptée ce
 * mois-ci reste utilisable sans limite ; les administrateurs n'ont pas de quota.
 * Réglage : Administration > IA (« Séances avec IA par mois », 0 = illimité).
 */

const IA_SEANCES_MOIS_DEFAUT = 30;
const IA_SEANCES_MOIS_PRO_DEFAUT = 10;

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
    return ['Quotas IA vérifiés (séances, imports).'];
}

/** Quota mensuel réglé (0 = illimité) : celui de Premium, ou celui de Pro si $userId est en Pro. */
function iaQuotaSeances(?int $userId = null): int
{
    $cfg = function_exists('iaConfig') ? iaConfig() : [];
    if ($userId !== null) {
        require_once __DIR__ . '/formules.php';
        if (formuleDe($userId) === 'pro') {
            return max(0, (int)($cfg['seances_mois_pro'] ?? IA_SEANCES_MOIS_PRO_DEFAUT));
        }
    }
    return max(0, (int)($cfg['seances_mois'] ?? IA_SEANCES_MOIS_DEFAUT));
}

/** Séances avec IA comptées ce mois-ci. */
function iaSeancesMois(PDO $db, int $userId): int
{
    try {
        // seules les séances du quota (pas celles prises sur les séances achetées)
        try {
            $st = $db->prepare("SELECT COUNT(*) FROM ia_seances WHERE user_id = ? AND mois = ? AND credit = 0");
            $st->execute([$userId, date('Y-m')]);
        } catch (PDOException $e) {
            $st = $db->prepare("SELECT COUNT(*) FROM ia_seances WHERE user_id = ? AND mois = ?");
            $st->execute([$userId, date('Y-m')]);
        }
        return (int)$st->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}

/**
 * Compte la séance (une fois par mois) ou refuse si le quota est atteint.
 * @throws RuntimeException
 */
function iaQuotaSeance(PDO $db, int $userId, ?int $consultId): void
{
    if (!$consultId || isAdmin()) {
        return;
    }
    $quota = iaQuotaSeances($userId);
    $mois = date('Y-m');
    try {
        $st = $db->prepare("SELECT 1 FROM ia_seances WHERE user_id = ? AND consultation_id = ? AND mois = ?");
        $st->execute([$userId, $consultId, $mois]);
        if ($st->fetchColumn()) {
            return;
        }
        $credit = 0;
        if ($quota > 0 && iaSeancesMois($db, $userId) >= $quota) {
            // quota du mois atteint : on prend sur les séances achetées, s'il en reste
            require_once __DIR__ . '/ia-credits.php';
            if (iaCreditsRestants($db, $userId) <= 0) {
                throw new RuntimeException("Vous avez utilisé l'IA sur $quota séances ce mois-ci (le maximum de votre formule). "
                    . "Ajoutez des séances depuis Mon compte › Abonnement, ou continuez sans IA. Le compteur repart le 1er du mois.");
            }
            $credit = 1;
        }
        $db->prepare("INSERT IGNORE INTO ia_seances (user_id, consultation_id, mois, credit) VALUES (?, ?, ?, ?)")
            ->execute([$userId, $consultId, $mois, $credit]);
    } catch (PDOException $e) {
        // table pas encore créée (déploiement à relancer) : on ne bloque pas
    }
}
