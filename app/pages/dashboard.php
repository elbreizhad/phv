<?php
require_once __DIR__ . '/../data/consultation-beta.php';
$db = getDB();
$userId = currentUserId();
$betaIds = consultBetaIds($db, $userId);

// Stats
$totalClients = $db->prepare('SELECT COUNT(*) FROM clients WHERE user_id = ? AND archive_at IS NULL');
$totalClients->execute([$userId]);
$nbClients = $totalClients->fetchColumn();

$totalConsultations = $db->prepare('SELECT COUNT(*) FROM consultations WHERE user_id = ?');
$totalConsultations->execute([$userId]);
$nbConsultations = $totalConsultations->fetchColumn();

$enCours = $db->prepare("SELECT COUNT(*) FROM consultations WHERE user_id = ? AND statut != 'terminee'");
$enCours->execute([$userId]);
$nbEnCours = $enCours->fetchColumn();

$terminees = $db->prepare("SELECT COUNT(*) FROM consultations WHERE user_id = ? AND statut = 'terminee'");
$terminees->execute([$userId]);
$nbTerminees = $terminees->fetchColumn();

// Dernières consultations avec détection V2 (trame_version OU présence v2_step%)
try {
    $recentConsult = $db->prepare("
        SELECT c.*, cl.nom AS client_nom, cl.prenom AS client_prenom,
            CASE WHEN c.trame_version = 'v2'
                 OR EXISTS (SELECT 1 FROM consultation_reponses r WHERE r.consultation_id = c.id AND r.section LIKE 'v2_step%')
            THEN 'v2' ELSE 'v1' END AS resolved_trame
        FROM consultations c
        JOIN clients cl ON c.client_id = cl.id
        WHERE c.user_id = ?
        ORDER BY c.updated_at DESC
        LIMIT 5
    ");
    $recentConsult->execute([$userId]);
    $dernieres = $recentConsult->fetchAll();
} catch (PDOException $e) {
    $fallback = $db->prepare("SELECT c.*, cl.nom AS client_nom, cl.prenom AS client_prenom, 'v1' AS resolved_trame FROM consultations c JOIN clients cl ON c.client_id = cl.id WHERE c.user_id = ? ORDER BY c.updated_at DESC LIMIT 5");
    $fallback->execute([$userId]);
    $dernieres = $fallback->fetchAll();
}

$cabinetStmt = $db->prepare("SELECT nom_cabinet FROM user_settings WHERE user_id = ?");
$cabinetStmt->execute([$userId]);
$cabinetRenseigne = trim((string) $cabinetStmt->fetchColumn()) !== '';

$premiersPas = [
    ['done' => $cabinetRenseigne, 'titre' => 'Renseigner votre cabinet', 'texte' => "Nom, adresse, SIRET : ils apparaissent sur vos PHV et vos factures.", 'lien' => url('parametres'), 'bouton' => 'Paramètres'],
    ['done' => $nbClients > 0, 'titre' => 'Ajouter votre premier client', 'texte' => "Sa fiche regroupe ensuite toutes ses consultations, mesures et factures.", 'lien' => url('client-new'), 'bouton' => 'Nouveau client'],
    ['done' => $nbConsultations > 0, 'titre' => 'Démarrer une séance', 'texte' => "Prenez vos notes pendant l'échange (à la main ou avec l'aide de l'IA), et retenez les fiches utiles.", 'lien' => url('consultation-new'), 'bouton' => 'Nouvelle séance'],
    ['done' => $nbTerminees > 0, 'titre' => 'Rédiger et partager le PHV', 'texte' => "Cliquez sur « Rédiger le PHV » : le programme d'hygiène vitale est préparé à partir de vos notes. Relisez-le, puis « Valider et partager » pour l'envoyer à votre client.", 'lien' => null, 'bouton' => null],
];
$afficherPremiersPas = (int) $nbTerminees === 0;

// Derniers clients
$recentClients = $db->prepare("SELECT * FROM clients WHERE user_id = ? AND archive_at IS NULL ORDER BY created_at DESC LIMIT 5");
$recentClients->execute([$userId]);
$dernClients = $recentClients->fetchAll();
?>

<div class="page-header">
    <div>
        <h1>Tableau de bord</h1>
        <p class="subtitle">Bienvenue, <?= e(currentUserName()) ?></p>
    </div>
    <a href="<?= url('client-new') ?>" class="btn btn-primary">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="16" height="16"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        Nouveau client
    </a>
</div>

<div class="page-body animate-in">
    <?php
    require_once __DIR__ . '/../data/ia.php';
    if (!isAdmin() && iaAccesBrouillon($userId) && iaCreditsMois($userId) > 0):
        require_once __DIR__ . '/../data/ia-credits.php';
        $dbS = iaSolde($db, $userId); $dbQuota = $dbS['mois']; $dbUtil = $dbS['utilises']; $dbReste = (int)$dbS['reste_mois']; $dbCredits = $dbS['achetes'];
        $dbBas = $dbReste <= max(10, (int)round($dbQuota * 0.15));
        $dbCouleur = $dbReste <= 0 ? '#c0392b' : ($dbBas ? '#c4704b' : 'var(--sage-500, #6b8f5e)');
    ?>
    <div class="card mb-3">
        <div class="card-body" style="display:flex;gap:1rem;align-items:center;flex-wrap:wrap">
            <div style="flex:1;min-width:220px">
                <strong>Crédits IA : <?= (int)$dbReste ?> sur <?= (int)$dbQuota ?> restants ce mois-ci</strong>
                <div style="height:10px;background:#eef1ec;border-radius:999px;margin:.5rem 0 .3rem;overflow:hidden" role="progressbar" aria-label="Crédits IA utilisés ce mois-ci" aria-valuemin="0" aria-valuemax="<?= (int)$dbQuota ?>" aria-valuenow="<?= (int)$dbUtil ?>">
                    <div style="height:100%;width:<?= min(100, (int)round(100 * $dbUtil / $dbQuota)) ?>%;background:<?= $dbCouleur ?>"></div>
                </div>
                <p class="text-sm text-muted" style="margin:0"><?= $dbReste > 0 ? '' : ($dbCredits > 0 ? 'Crédits du mois utilisés : vos crédits achetés prennent le relais. ' : 'Crédits du mois utilisés : vos séances continuent sans IA. ') ?>Les crédits de votre formule repartent le 1er du mois.<?= $dbCredits > 0 ? ' Crédits achetés disponibles : <strong>' . (int)$dbCredits . '</strong>.' : '' ?></p>
            </div>
            <?php if ($dbBas): ?><div class="d-flex gap-1" style="flex-wrap:wrap">
                <?php if (iaCreditsDispo()): ?><a href="<?= url('abonnement') ?>#ia-credits" class="btn btn-primary btn-sm">Ajouter des crédits</a><?php endif; ?>
                <?php if (formuleDe($userId) === 'pro'): ?><a href="<?= url('abonnement') ?>" class="btn btn-outline btn-sm">Passer en Premium (<?= (int)iaConfig()['credits_mois'] ?> crédits)</a><?php endif; ?>
            </div><?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
    <?php if ($afficherPremiersPas): ?>
    <div class="card mb-3">
        <div class="card-header">
            <h3>Premiers pas</h3>
            <span class="text-sm text-muted"><?= count(array_filter($premiersPas, fn($p) => $p['done'])) ?> / <?= count($premiersPas) ?> étapes</span>
        </div>
        <div class="card-body">
            <p class="text-muted mb-2">Le parcours type : <strong>client → séance (vos notes) → Rédiger le PHV → Valider et partager</strong>. Ce guide disparaît dès votre premier PHV finalisé.</p>
            <ol style="list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:.8rem;">
                <?php foreach ($premiersPas as $i => $etape): ?>
                <li style="display:flex;gap:.8rem;align-items:flex-start;<?= $etape['done'] ? 'opacity:.6;' : '' ?>">
                    <span style="flex:0 0 28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:600;font-size:.85rem;<?= $etape['done'] ? 'background:var(--sage-500, #6b8f5e);color:#fff;' : 'background:var(--cream-100, #f3efe6);color:var(--text-muted, #777);' ?>">
                        <?= $etape['done'] ? '✓' : $i + 1 ?>
                    </span>
                    <div style="flex:1;min-width:0;">
                        <strong><?= e($etape['titre']) ?></strong>
                        <p class="text-sm text-muted" style="margin:.15rem 0 0;"><?= e($etape['texte']) ?></p>
                    </div>
                    <?php if (!$etape['done'] && $etape['lien']): ?>
                        <a href="<?= $etape['lien'] ?>" class="btn btn-outline btn-sm"><?= e($etape['bouton']) ?></a>
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ol>
        </div>
    </div>
    <?php endif; ?>

    <!-- Stats -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon green">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
            </div>
            <div class="stat-info">
                <h3><?= $nbClients ?></h3>
                <p>Clients</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon terra">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
            </div>
            <div class="stat-info">
                <h3><?= $nbConsultations ?></h3>
                <p>Consultations</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon gold">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            </div>
            <div class="stat-info">
                <h3><?= $nbEnCours ?></h3>
                <p>En cours</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon brun">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><polyline points="20 6 9 17 4 12"/></svg>
            </div>
            <div class="stat-info">
                <h3><?= $nbTerminees ?></h3>
                <p>Terminées</p>
            </div>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem;">
        <!-- Dernières consultations -->
        <div class="card">
            <div class="card-header">
                <h3>Consultations récentes</h3>
            </div>
            <div class="card-body" style="padding: 0;">
                <?php if (empty($dernieres)): ?>
                    <div class="empty-state" style="padding: 2rem;">
                        <p>Aucune consultation pour le moment.</p>
                        <a href="<?= url('clients') ?>" class="btn btn-outline btn-sm">Voir les clients</a>
                    </div>
                <?php else: ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Client</th>
                                <th>Motif</th>
                                <th>Statut</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($dernieres as $c): ?>
                            <?php
                            $stepPage = 'consultation-step' . $c['current_step'];
                            $statusBadge = match($c['statut']) {
                                'terminee' => 'badge-success',
                                'en_cours', 'questionnaire' => 'badge-warning',
                                'synthese' => 'badge-info',
                                'phv' => 'badge-sage',
                                default => 'badge-warning',
                            };
                            $statusLabel = match($c['statut']) {
                                'terminee' => 'Terminée',
                                'en_cours' => 'En cours',
                                'questionnaire' => 'Questionnaire',
                                'synthese' => 'Synthèse',
                                'phv' => 'PHV',
                                default => $c['statut'],
                            };
                            ?>
                            <tr>
                                <td><strong><?= e($c['client_prenom'] . ' ' . $c['client_nom']) ?></strong></td>
                                <td class="text-sm text-muted"><?= e(mb_strimwidth($c['motif'], 0, 40, '...')) ?></td>
                                <td><span class="badge <?= $statusBadge ?>"><?= $statusLabel ?></span></td>
                                <td style="display:flex;gap:.3rem;">
                                    <?php
                                    $isV2 = ($c['resolved_trame'] ?? 'v1') === 'v2';
                                    if ($isV2) {
                                        if ($c['statut'] === 'phv' || $c['statut'] === 'terminee') {
                                            $continueUrl = url('consultation-step6', ['id' => $c['id']]);
                                        } else {
                                            $continueUrl = url('consultation-v2', ['id' => $c['id'], 'step' => max(1, min(15, (int)$c['current_step']))]);
                                        }
                                    } else {
                                        $continueUrl = url($stepPage, ['id' => $c['id']]);
                                    }
                                    if (isset($betaIds[(int)$c['id']])) {
                                        $continueUrl = url('consultation-beta', ['id' => $c['id']]);
                                    }
                                    ?>
                                    <a href="<?= $continueUrl ?>" class="btn btn-outline btn-sm">Continuer</a>
                                    <form method="POST" action="<?= url('dashboard') ?>" style="display:inline;" onsubmit="return confirm('Supprimer cette consultation ?');">
                                        <input type="hidden" name="action" value="consultation-delete">
                                        <input type="hidden" name="consultation_id" value="<?= $c['id'] ?>">
                                        <input type="hidden" name="return_to" value="dashboard">
                                        <button type="submit" class="btn btn-sm" style="background:#fee;color:#d85a3d;border:1px solid #f5c5b8;" title="Supprimer">🗑</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- Derniers clients -->
        <div class="card">
            <div class="card-header">
                <h3>Derniers clients</h3>
                <a href="<?= url('client-new') ?>" class="btn btn-outline btn-sm">Ajouter</a>
            </div>
            <div class="card-body" style="padding: 0;">
                <?php if (empty($dernClients)): ?>
                    <div class="empty-state" style="padding: 2rem;">
                        <p>Aucun client enregistré.</p>
                        <a href="<?= url('client-new') ?>" class="btn btn-primary btn-sm">Ajouter un client</a>
                    </div>
                <?php else: ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Nom</th>
                                <th>Profession</th>
                                <th>Ajouté</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($dernClients as $cl): ?>
                            <tr>
                                <td><strong><?= e($cl['prenom'] . ' ' . $cl['nom']) ?></strong></td>
                                <td class="text-sm text-muted"><?= e($cl['profession'] ?: '-') ?></td>
                                <td class="text-sm text-muted"><?= timeAgo($cl['created_at']) ?></td>
                                <td>
                                    <a href="<?= url('client-view', ['id' => $cl['id']]) ?>" class="btn btn-outline btn-sm">Voir</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
