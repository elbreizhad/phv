<?php
/** Facturation > Règlements : paiements demandés aux clients et leur état. */
require_once __DIR__ . '/../data/paiements.php';
$db = getDB();
$userId = currentUserId();
$reglements = [];
$actif = false;
$parPage = 50;
$nPage = max(1, min(10000, (int)getGet('p', 1)));
$suite = false;
try {
    $st = $db->prepare("SELECT p.*, c.prenom AS c_prenom, c.nom AS c_nom, d.prenom AS d_prenom, d.nom AS d_nom, COALESCE(c.email, d.email, p.email) AS email_cliente
        FROM paiements_seance p LEFT JOIN clients c ON c.id = p.client_id LEFT JOIN demandes_rdv d ON d.id = p.demande_id
        WHERE p.user_id = ? ORDER BY p.id DESC LIMIT " . ($parPage + 1) . ' OFFSET ' . ($nPage - 1) * $parPage);
    $st->execute([$userId]);
    $reglements = $st->fetchAll();
    $suite = count($reglements) > $parPage;
    $reglements = array_slice($reglements, 0, $parPage);
    $actif = payPraticienActif(payPraticien($db, $userId));
} catch (PDOException $e) {
    // tables créées au prochain déploiement
}
?>
<div class="page-header">
    <div>
        <h1>Facturation</h1>
        <p class="subtitle">Les règlements demandés à vos clients</p>
    </div>
</div>

<div class="page-body animate-in">
    <?= facturationOnglets('reglements') ?>
    <?php if (!$actif): ?>
        <div class="alert alert-info mb-2"><span>Choisissez d'abord comment vos clients vous règlent : <a href="<?= url('paiements') ?>">Réglages › Moyens de paiement</a>.</span></div>
    <?php endif; ?>
    <div class="card mb-2">
        <div class="card-body">
            <?php if (empty($reglements) && $nPage > 1): ?>
                <p class="text-muted" style="margin:0">Pas de règlement plus ancien.</p>
            <?php elseif (empty($reglements)): ?>
                <p class="text-muted" style="margin:0">Aucun règlement demandé pour l'instant. Vous pouvez en demander un depuis la visio (salle d'attente), une facture ou une demande de rendez-vous.</p>
            <?php else: ?>
                <?php foreach ($reglements as $r):
                    $qui = trim(($r['c_prenom'] ?? $r['d_prenom'] ?? '') . ' ' . ($r['c_nom'] ?? $r['d_nom'] ?? '')); ?>
                    <div style="border-top:1px solid var(--cream-200,#eee);padding:.75rem 0">
                        <p class="text-sm text-muted" style="margin:0 0 .25rem"><?= e(date('d/m/Y', strtotime($r['created_at']))) ?><?= $qui !== '' ? ' · ' . e($qui) : '' ?>
                            · <?= e(payMoments()[$r['contexte']][0] ?? $r['contexte']) ?><?= $r['origine'] === 'site' ? ' · venue par le site' : '' ?>
                            <?= $r['commission_cents'] > 0 && $r['statut'] === 'paye' ? ' · commission ' . e(payEuros((int)$r['commission_cents'])) : '' ?></p>
                        <?= payBlocLien($r, $r['email_cliente'] ?: null, ['retour' => 'reglements']) ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            <?php if ($nPage > 1 || $suite): ?>
                <nav class="d-flex gap-1" style="justify-content:space-between;margin-top:1rem" aria-label="Pages">
                    <span><?php if ($nPage > 1): ?><a class="btn btn-outline btn-sm" href="<?= url('reglements', ['p' => $nPage - 1]) ?>">← Plus récents</a><?php endif; ?></span>
                    <span><?php if ($suite): ?><a class="btn btn-outline btn-sm" href="<?= url('reglements', ['p' => $nPage + 1]) ?>">Plus anciens →</a><?php endif; ?></span>
                </nav>
            <?php endif; ?>
        </div>
    </div>
</div>
