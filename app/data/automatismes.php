<?php
/**
 * Envois automatiques par e-mail, au nom du praticien :
 *  - rappel du rendez-vous la veille (avec le lien de visio s'il est en visio) ;
 *  - questionnaire « avant séance », dans les trois jours qui précèdent le rendez-vous ;
 *  - questionnaires de suivi à J+7 et J+21 : les liens sont créés quand le
 *    PHV a été partagé avec la cliente, puis envoyés le jour venu.
 *
 *  - rappels de fin d'essai au praticien (7 jours avant, 2 jours avant, et à la fin).
 * Il efface aussi, une fois par jour, ce dont la durée de conservation annoncée est passée.
 *
 * Déclenchement : une tâche planifiée de l'hébergeur appelle
 * index.php?page=automatismes&cle=… (conseillé, toutes les heures) ; à
 * défaut, l'appli fait le tour elle-même au plus toutes les 30 minutes quand
 * quelqu'un l'utilise.
 * Chaque praticien peut couper l'un ou l'autre dans Réglages. Rien n'est
 * envoyé pour un compte sans abonnement en cours, ni la nuit (21 h – 8 h).
 */
require_once __DIR__ . '/email.php';

const AUTO_INTERVALLE_MIN = 30;
const AUTO_ESSAIS = 3; // un e-mail refusé est retenté aux passages suivants, puis signalé au praticien

function syncAutomatismesSchema(PDO $db): array
{
    $msgs = [];
    $cols = $db->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('auto_rappel', $cols, true)) {
        $db->exec("ALTER TABLE users ADD COLUMN auto_rappel TINYINT(1) NOT NULL DEFAULT 1, ADD COLUMN auto_suivi TINYINT(1) NOT NULL DEFAULT 1");
        $msgs[] = 'Colonnes users.auto_rappel / auto_suivi ajoutées (envois automatiques).';
    }
    if (!in_array('auto_avant', $cols, true)) {
        $db->exec("ALTER TABLE users ADD COLUMN auto_avant TINYINT(1) NOT NULL DEFAULT 1");
        $msgs[] = 'Colonne users.auto_avant ajoutée (questionnaire avant séance).';
    }
    require_once __DIR__ . '/questionnaires.php';
    syncQuestionnairesSchema($db);
    $cols = $db->query("SHOW COLUMNS FROM questionnaires_cliente")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('envoye_at', $cols, true)) {
        $db->exec("ALTER TABLE questionnaires_cliente ADD COLUMN envoye_at DATETIME NULL");
        $msgs[] = 'Colonne questionnaires_cliente.envoye_at ajoutée.';
    }
    if (!in_array('rdv_id', $cols, true)) {
        $db->exec("ALTER TABLE questionnaires_cliente ADD COLUMN rdv_id INT NULL, ADD INDEX (rdv_id)");
        $msgs[] = 'Colonne questionnaires_cliente.rdv_id ajoutée.';
    }
    if (!in_array('essais', $cols, true)) {
        $db->exec("ALTER TABLE questionnaires_cliente ADD COLUMN essais TINYINT NOT NULL DEFAULT 0");
    }
    if (!in_array('rappel_essais', $db->query("SHOW COLUMNS FROM rendez_vous")->fetchAll(PDO::FETCH_COLUMN), true)) {
        $db->exec("ALTER TABLE rendez_vous ADD COLUMN rappel_essais TINYINT NOT NULL DEFAULT 0");
    }
    $db->exec("CREATE TABLE IF NOT EXISTS automatismes_etat (
        cle VARCHAR(40) PRIMARY KEY,
        valeur VARCHAR(255) NULL,
        maj_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $msgs[] = 'Envois automatiques vérifiés.';
    return $msgs;
}

function autoEtat(PDO $db, string $cle): ?array
{
    try {
        $st = $db->prepare("SELECT valeur, maj_at FROM automatismes_etat WHERE cle = ?");
        $st->execute([$cle]);
        return $st->fetch() ?: null;
    } catch (PDOException $e) {
        return null;
    }
}

function autoNoterEtat(PDO $db, string $cle, string $valeur): void
{
    $db->prepare("INSERT INTO automatismes_etat (cle, valeur, maj_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur), maj_at = NOW()")
        ->execute([$cle, $valeur]);
}

/** Clé secrète de l'adresse appelée par la tâche planifiée (créée au besoin). */
function autoCleCron(): string
{
    $cfg = emailConfig();
    if (!preg_match('/^[a-f0-9]{32}$/', (string)($cfg['cron_cle'] ?? ''))) {
        $cfg['cron_cle'] = bin2hex(random_bytes(16));
        emailEnregistrerConfig($cfg);
    }
    return $cfg['cron_cle'];
}

/** Comptes pour lesquels on envoie (abonnement en cours ou administrateur). */
function autoSqlComptesActifs(string $alias = 'u'): string
{
    return "($alias.actif = 1 AND ($alias.role = 'admin' OR EXISTS (SELECT 1 FROM subscriptions s WHERE s.user_id = $alias.id
        AND s.statut IN ('essai','actif') AND (s.date_fin IS NULL OR s.date_fin >= CURDATE()))))";
}

/** Formule Pro ou plus, lue en base (pas dans la session : peut tourner sans connexion). */
function autoComptePro(array $u): bool
{
    return ($u['role'] ?? '') === 'admin' || (int)($u['ia_premium'] ?? 0) === 1 || ($u['formule'] ?? null) !== 'essentiel';
}

/**
 * Fait le tour des envois dus. $force : ignore l'intervalle minimal.
 * @return array compte rendu ['rappels' => n, 'suivis' => n, 'liens' => n, 'echecs' => n] ou ['saute' => raison]
 */
function autoExecuter(PDO $db, bool $force = false): array
{
    autoPurger($db);
    require_once __DIR__ . '/agenda.php';
    rdvCloturer($db);
    if (!emailPret()) {
        return ['saute' => 'envoi d\'e-mails non configuré'];
    }
    $dernier = autoEtat($db, 'dernier_passage');
    if (!$force && $dernier && strtotime($dernier['maj_at']) > time() - AUTO_INTERVALLE_MIN * 60) {
        return ['saute' => 'passage récent'];
    }
    // Verrou : un seul passage à la fois
    if (!(int)$db->query("SELECT GET_LOCK('naturovisio_automatismes', 0)")->fetchColumn()) {
        return ['saute' => 'passage déjà en cours'];
    }
    $cr = ['rappels' => 0, 'avant' => 0, 'suivis' => 0, 'liens' => 0, 'essais' => 0, 'echecs' => 0];
    try {
        autoNoterEtat($db, 'dernier_passage', '');
        $heure = (int)date('G');
        $journee = $heure >= 8 && $heure < 21;
        try {
            require_once __DIR__ . '/reservation-suite.php';
            resaRattraper($db);
        } catch (PDOException $e) {
            // colonnes de la réservation pas encore créées
        }
        $cr['liens'] = autoCreerLiensSuivi($db);
        if ($journee) {
            autoEnvoyerRappels($db, $cr);
            autoEnvoyerAvant($db, $cr);
            autoEnvoyerSuivis($db, $cr);
            autoRappelerFinEssai($db, $cr);
        }
        autoNoterEtat($db, 'dernier_compte_rendu', json_encode($cr));
    } finally {
        $db->query("SELECT RELEASE_LOCK('naturovisio_automatismes')");
    }
    return $cr;
}

/** Liens J+7 / J+21 pour les PHV partagés des 21 derniers jours qui n'en ont pas. */
function autoCreerLiensSuivi(PDO $db): int
{
    require_once __DIR__ . '/questionnaires.php';
    $st = $db->query("SELECT c.id, c.user_id, c.client_id, c.date_consultation
        FROM consultations c
        JOIN phv_beta p ON p.consultation_id = c.id AND p.partage_token IS NOT NULL
        JOIN users u ON u.id = c.user_id
        WHERE u.auto_suivi = 1 AND " . autoSqlComptesActifs('u') . "
          AND c.date_consultation >= CURDATE() - INTERVAL 21 DAY
          AND NOT EXISTS (SELECT 1 FROM questionnaires_cliente q WHERE q.consultation_id = c.id AND q.type = 'suivi')
        LIMIT 200");
    $n = 0;
    foreach ($st->fetchAll() as $c) {
        $date = substr((string)$c['date_consultation'], 0, 10);
        foreach ([7, 21] as $j) {
            questCreer($db, (int)$c['user_id'], (int)$c['client_id'], (int)$c['id'], 'suivi', $j, date('Y-m-d', strtotime("$date +$j days")));
            $n++;
        }
    }
    return $n;
}

/** Rappel des rendez-vous qui ont lieu dans les 2 à 30 prochaines heures. */
function autoEnvoyerRappels(PDO $db, array &$cr): void
{
    require_once __DIR__ . '/agenda.php';
    $st = $db->query("SELECT r.*, u.role, u.formule, u.ia_premium
        FROM rendez_vous r
        JOIN users u ON u.id = r.user_id
        JOIN clients c ON c.id = r.client_id AND c.user_id = r.user_id
        WHERE r.rappel_envoye = 0 AND r.statut IN ('planifie','confirme') AND COALESCE(r.resa_etat, '') NOT IN ('nouvelle','attente')
          AND (r.resa_token IS NULL OR r.created_at < NOW() - INTERVAL 24 HOUR) -- réservé à l'instant : la confirmation suffit
          AND u.auto_rappel = 1 AND " . autoSqlComptesActifs('u') . "
          AND c.email IS NOT NULL AND c.email <> ''
          AND TIMESTAMP(r.date_rdv, r.heure_debut) BETWEEN NOW() + INTERVAL 2 HOUR AND NOW() + INTERVAL 30 HOUR
        LIMIT 200");
    foreach ($st->fetchAll() as $rdv) {
        $uid = (int)$rdv['user_id'];
        // marqué d'abord : si la page s'arrête en route, pas de rappel en double
        $db->prepare("UPDATE rendez_vous SET rappel_envoye = 1, rappel_date = NOW() WHERE id = ?")->execute([$rdv['id']]);
        try {
            if (!empty($rdv['visio_enabled']) && autoComptePro($rdv) && !rdvLienVisio($db, $rdv, $uid)) {
                rdvPreparerVisio($db, $rdv, $uid);
            }
            $msg = rdvEnvoyerConfirmation($db, (int)$rdv['id'], $uid, false, true, autoComptePro($rdv));
            $parti = str_starts_with($msg, 'Rappel envoyé');
        } catch (Throwable $e) {
            $parti = false;
            error_log('Rappel de rendez-vous non envoyé (rdv ' . (int)$rdv['id'] . ') : ' . get_class($e));
        }
        if ($parti) {
            $cr['rappels']++;
        } else {
            // retenté au prochain passage ; 2 : abandonné, le tableau de bord le dit
            $cr['echecs']++;
            $db->prepare('UPDATE rendez_vous SET rappel_essais = rappel_essais + 1, rappel_envoye = IF(rappel_essais >= ?, 2, 0), rappel_date = NULL WHERE id = ?')->execute([AUTO_ESSAIS, $rdv['id']]);
        }
    }
}

/**
 * Questionnaire « avant séance » des rendez-vous des trois prochains jours
 * (ou tout de suite si le rendez-vous est pris plus tard), une seule fois.
 */
function autoEnvoyerAvant(PDO $db, array &$cr): void
{
    require_once __DIR__ . '/agenda.php';
    $st = $db->query("SELECT r.id, r.user_id, r.client_id
        FROM rendez_vous r
        JOIN users u ON u.id = r.user_id
        JOIN clients c ON c.id = r.client_id AND c.user_id = r.user_id
        LEFT JOIN consultations co ON co.id = r.consultation_id
        WHERE r.statut IN ('planifie','confirme') AND COALESCE(r.resa_etat, '') NOT IN ('nouvelle','attente') AND r.type_rdv <> 'autre'
          AND u.auto_avant = 1 AND " . autoSqlComptesActifs('u') . "
          AND c.email IS NOT NULL AND c.email <> ''
          AND TIMESTAMP(r.date_rdv, r.heure_debut) BETWEEN NOW() + INTERVAL 2 HOUR AND NOW() + INTERVAL 72 HOUR
          AND (co.id IS NULL OR co.statut = 'en_cours')
          AND NOT EXISTS (SELECT 1 FROM questionnaires_cliente q WHERE q.user_id = r.user_id AND q.client_id = r.client_id AND q.type = 'avant'
              AND ((q.rdv_id = r.id AND NOT (q.envoye_at IS NULL AND q.rempli_at IS NULL AND q.essais BETWEEN 1 AND " . (AUTO_ESSAIS - 1) . "))
                OR (q.consultation_id IS NOT NULL AND q.consultation_id = r.consultation_id AND NOT (q.envoye_at IS NULL AND q.rempli_at IS NULL AND q.essais BETWEEN 1 AND " . (AUTO_ESSAIS - 1) . "))
                -- un envoi raté n'est pas un questionnaire reçu
                OR (q.created_at > NOW() - INTERVAL 5 DAY AND NOT (q.envoye_at IS NULL AND q.rempli_at IS NULL AND q.essais > 0))))
        ORDER BY r.date_rdv, r.heure_debut LIMIT 200");
    $servis = []; // deux rendez-vous rapprochés : un seul questionnaire par client et par passage
    foreach ($st->fetchAll() as $r) {
        if (isset($servis[$r['user_id'] . '-' . $r['client_id']])) {
            continue;
        }
        $servis[$r['user_id'] . '-' . $r['client_id']] = true;
        try {
            rdvEnvoyerQuestionnaire($db, (int)$r['id'], (int)$r['user_id']) === null ? $cr['avant']++ : $cr['echecs']++;
        } catch (Throwable $e) {
            $cr['echecs']++;
            error_log('Questionnaire avant séance non envoyé (rdv ' . (int)$r['id'] . ') : ' . get_class($e));
        }
    }
}

/** Questionnaires de suivi arrivés à échéance et pas encore envoyés. */
function autoEnvoyerSuivis(PDO $db, array &$cr): void
{
    require_once __DIR__ . '/questionnaires.php';
    $st = $db->query("SELECT q.id, q.token, q.jour, q.user_id, c.prenom AS client_prenom, c.nom AS client_nom, c.email AS client_email,
            u.prenom AS p_prenom, u.nom AS p_nom, u.email AS p_email
        FROM questionnaires_cliente q
        JOIN clients c ON c.id = q.client_id AND c.user_id = q.user_id
        JOIN users u ON u.id = q.user_id
        JOIN phv_beta p ON p.consultation_id = q.consultation_id AND p.partage_token IS NOT NULL -- programme retiré : plus de suivi
        WHERE q.type = 'suivi' AND q.essais < " . AUTO_ESSAIS . " AND q.envoye_at IS NULL AND q.rempli_at IS NULL
          AND q.echeance <= CURDATE() AND q.echeance >= CURDATE() - INTERVAL 5 DAY AND q.expire_at > NOW()
          AND u.auto_suivi = 1 AND " . autoSqlComptesActifs('u') . "
          AND c.email IS NOT NULL AND c.email <> ''
        LIMIT 200");
    foreach ($st->fetchAll() as $q) {
        $db->prepare("UPDATE questionnaires_cliente SET envoye_at = NOW() WHERE id = ?")->execute([$q['id']]);
        $nomP = trim($q['p_prenom'] . ' ' . $q['p_nom']);
        $lien = rtrim(compteUrlBaseAuto(), '/') . '/index.php?page=questionnaire&t=' . $q['token'];
        $ok = emailEnvoyer((string)$q['client_email'], 'Comment allez-vous depuis notre séance ?', emailGabarit('Comment allez-vous ?', [
            'Bonjour ' . $q['client_prenom'] . ',',
            'Cela fait ' . ((int)$q['jour'] === 7 ? 'une semaine' : 'trois semaines') . ' que nous nous sommes vus. Pour suivre votre évolution, ' . $nomP . ' vous propose un court questionnaire (2 minutes) : énergie, sommeil, digestion, sérénité et conseils suivis.',
            'Vos réponses ne vont qu\'à ' . $nomP . '.',
        ], ['texte' => 'Répondre au questionnaire', 'url' => $lien], 'Message envoyé par ' . APP_NAME . ' pour ' . $nomP . '.'), [
            'nom_destinataire' => trim($q['client_prenom'] . ' ' . $q['client_nom']),
            'nom_expediteur' => $nomP !== '' ? $nomP . ' via ' . APP_NAME : APP_NAME,
            'repondre_a' => (string)$q['p_email'],
        ]);
        if (!$ok) {
            $db->prepare('UPDATE questionnaires_cliente SET envoye_at = NULL, essais = essais + 1 WHERE id = ?')->execute([$q['id']]);
        }
        $ok ? $cr['suivis']++ : $cr['echecs']++;
    }
}

/**
 * Durées de conservation annoncées dans les mentions légales du site :
 * demandes de rendez-vous et candidatures 12 mois, liste d'attente 3 mois
 * après l'e-mail d'ouverture.
 */
function autoPurger(PDO $db, bool $force = false): void
{
    $dernier = autoEtat($db, 'purge');
    if (!$force && $dernier && strtotime($dernier['maj_at']) > time() - 86400) {
        return;
    }
    foreach ([
        "DELETE FROM demandes_rdv WHERE created_at < NOW() - INTERVAL 12 MONTH",
        "DELETE FROM rendez_vous WHERE resa_token IS NOT NULL AND client_id IS NULL AND created_at < NOW() - INTERVAL 12 MONTH",
        "UPDATE rendez_vous SET resa_ip_hash = NULL WHERE resa_ip_hash IS NOT NULL AND created_at < NOW() - INTERVAL 1 DAY",
        "DELETE FROM candidatures_fondateurs WHERE statut <> 'acceptee' AND created_at < NOW() - INTERVAL 12 MONTH",
        "UPDATE trial_codes SET invite_prenom = NULL, invite_email = NULL WHERE invite_email IS NOT NULL AND created_at < NOW() - INTERVAL 12 MONTH",
        "UPDATE trial_codes SET invite_prenom = NULL WHERE invite_prenom IS NOT NULL AND created_at < NOW() - INTERVAL 12 MONTH",
        "DELETE FROM liste_attente WHERE prevenu_at IS NOT NULL AND prevenu_at < NOW() - INTERVAL 3 MONTH",
    ] as $sql) {
        try {
            $db->exec($sql);
        } catch (PDOException $e) {
            // table du site pas encore créée
        }
    }
    try {
        autoNoterEtat($db, 'purge', '');
    } catch (PDOException $e) {
    }
}

/**
 * Fin d'essai : prévenir le praticien 7 jours avant, 2 jours avant, puis quand
 * l'essai sans carte est terminé. Un seul message par étape et par essai.
 */
function autoRappelerFinEssai(PDO $db, array &$cr): void
{
    require_once __DIR__ . '/abonnements.php';
    $st = $db->query("SELECT s.user_id, s.date_debut, s.statut, u.prenom, u.nom, u.email,
            (s.stripe_statut = 'trialing') AS stripe,
            CASE WHEN s.stripe_statut = 'trialing' THEN s.prochain_prelevement ELSE s.date_fin END AS fin
        FROM subscriptions s JOIN users u ON u.id = s.user_id
        WHERE u.actif = 1 AND u.role <> 'admin' AND u.email <> '' AND s.fin_programmee = 0
          AND ((s.stripe_statut = 'trialing' AND s.prochain_prelevement BETWEEN CURDATE() AND CURDATE() + INTERVAL 7 DAY)
            OR (s.stripe_abonnement IS NULL AND s.statut IN ('essai','expire') AND s.date_fin BETWEEN CURDATE() - INTERVAL 3 DAY AND CURDATE() + INTERVAL 7 DAY))
        LIMIT 200");
    foreach ($st->fetchAll() as $s) {
        $jours = (int)round((strtotime($s['fin']) - strtotime(date('Y-m-d'))) / 86400);
        if ($jours < 0 && $s['stripe']) {
            continue;
        }
        $etape = $jours < 0 ? 'fin' : ($jours <= 2 ? '2' : '7');
        if ($etape === '7' && strtotime((string)$s['date_debut']) > strtotime($s['fin'] . ' -10 days')) {
            continue; // essai très court : le rappel de l'avant-veille suffit
        }
        $cle = 'essai-' . (int)$s['user_id'];
        // « fin|étape » : parti ; « fin|étape|n » : n essais ratés, retenté aux passages suivants
        $avant = (string)(autoEtat($db, $cle)['valeur'] ?? '');
        $essais = preg_match('/^' . preg_quote($s['fin'] . '|' . $etape, '/') . '\|(\d+)$/', $avant, $m) ? (int)$m[1] : 0;
        if ($avant === $s['fin'] . '|' . $etape || $essais >= AUTO_ESSAIS) {
            continue;
        }
        autoNoterEtat($db, $cle, $s['fin'] . '|' . $etape);
        $date = date('d/m/Y', strtotime($s['fin']));
        $carte = $s['stripe'] && aboConfig()['carte_a_l_essai'];
        if ($etape === 'fin') {
            $titre = 'Votre essai est terminé';
            $textes = ["Votre essai de " . APP_NAME . " s'est terminé le $date.",
                'Vos dossiers sont conservés : vous pouvez toujours les consulter et les exporter, ainsi que vos factures. Pour ajouter ou modifier, choisissez une formule.'];
        } else {
            $titre = 'Votre essai se termine le ' . $date;
            $textes = [$carte
                ? "Votre abonnement commencera ce jour-là, avec le premier prélèvement. Vous préférez arrêter ? Résiliez avant cette date depuis la page « Abonnement » : rien ne sera prélevé."
                : ($s['stripe'] ? "Pour continuer sans coupure, ajoutez votre carte depuis la page « Abonnement »." : "Pour continuer sans coupure, choisissez votre formule depuis la page « Abonnement »."),
                "Sans abonnement, vos dossiers et vos factures restent consultables et exportables, mais vous ne pourrez plus les modifier."];
        }
        $ok = emailEnvoyer((string)$s['email'], $titre, emailGabarit($titre, array_merge(['Bonjour ' . $s['prenom'] . ','], $textes),
            ['texte' => 'Ouvrir mon abonnement', 'url' => rtrim(compteUrlBaseAuto(), '/') . '/index.php?page=abonnement']),
            ['nom_destinataire' => trim($s['prenom'] . ' ' . $s['nom'])]);
        if (!$ok) {
            autoNoterEtat($db, $cle, $s['fin'] . '|' . $etape . '|' . ($essais + 1));
        }
        $ok ? $cr['essais']++ : $cr['echecs']++;
    }
}

/** Adresse de base des liens envoyés (indépendante de la requête en cours). */
function compteUrlBaseAuto(): string
{
    require_once __DIR__ . '/comptes.php';
    return compteUrlBase();
}

/** Lancé en fin de requête (sans ralentir la page) si le dernier passage est ancien. */
function autoPasserEnFond(): void
{
    register_shutdown_function(static function () {
        // Libère la session tout de suite : sinon le clic suivant de la
        // praticienne (même session) attendrait la fin des envois.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }
        try {
            autoExecuter(getDB());
        } catch (Throwable $e) {
            error_log('Envois automatiques : ' . get_class($e));
        }
    });
}
