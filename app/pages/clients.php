<?php
$db = getDB();
$userId = currentUserId();

$search = getGet('search');
$tri = getGet('tri') === 'nom' ? 'nom' : 'recent';
$parPage = 50;
$pageNum = max(1, (int) getGet('p', '1'));

$where = 'c.user_id = ? AND c.archive_at IS NULL';
$params = [$userId];
if ($search !== '') {
    $where .= ' AND (c.nom LIKE ? OR c.prenom LIKE ? OR c.email LIKE ? OR c.telephone LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}

$countStmt = $db->prepare("SELECT COUNT(*) FROM clients c WHERE $where");
$countStmt->execute($params);
$totalClients = (int) $countStmt->fetchColumn();
$nbPages = max(1, (int) ceil($totalClients / $parPage));
$pageNum = min($pageNum, $nbPages);
$offset = ($pageNum - 1) * $parPage;

$orderBy = ($tri === 'nom' || $search !== '') ? 'c.nom, c.prenom' : 'c.created_at DESC';
$stmt = $db->prepare("
    SELECT c.*, (SELECT COUNT(*) FROM consultations co WHERE co.client_id = c.id) AS nb_consult
    FROM clients c
    WHERE $where
    ORDER BY $orderBy
    LIMIT $parPage OFFSET $offset
");
$stmt->execute($params);
$clients = $stmt->fetchAll();
$baseParams = array_filter(['search' => $search, 'tri' => $tri === 'nom' ? 'nom' : '']);
?>

<div class="page-header">
    <div>
        <h1>Clients</h1>
        <p class="subtitle"><?= $totalClients ?> client<?= $totalClients > 1 ? 's' : '' ?><?= $search !== '' ? ' trouvé' . ($totalClients > 1 ? 's' : '') : ' enregistré' . ($totalClients > 1 ? 's' : '') ?></p>
    </div>
    <a href="<?= url('client-new') ?>" class="btn btn-primary">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        Nouveau client
    </a>
</div>

<div class="page-body animate-in">
    <!-- Recherche -->
    <div class="card mb-3">
        <div class="card-body" style="padding: 0.8rem 1.5rem;">
            <form method="GET" action="<?= APP_URL ?>/index.php" style="display:flex;gap:0.8rem;align-items:center;flex-wrap:wrap;">
                <input type="hidden" name="page" value="clients">
                <input type="text" name="search" class="form-control" placeholder="Nom, prénom, email ou téléphone..." value="<?= e($search) ?>" style="max-width: 350px;">
                <select name="tri" class="form-control" style="max-width: 200px;" onchange="this.form.submit()">
                    <option value="">Plus récents d'abord</option>
                    <option value="nom" <?= $tri === 'nom' ? 'selected' : '' ?>>Ordre alphabétique</option>
                </select>
                <button type="submit" class="btn btn-outline btn-sm">Rechercher</button>
                <?php if ($search): ?>
                    <a href="<?= url('clients') ?>" class="btn btn-secondary btn-sm">Effacer</a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <!-- Liste -->
    <div class="card">
        <div class="card-body" style="padding:0;">
            <?php if (empty($clients)): ?>
                <div class="empty-state">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                    <?php if ($search !== ''): ?>
                    <h3>Aucun résultat</h3>
                    <p>Aucun client ne correspond à « <?= e($search) ?> ».</p>
                    <a href="<?= url('clients') ?>" class="btn btn-outline">Voir tous les clients</a>
                    <?php else: ?>
                    <h3>Aucun client</h3>
                    <p>Commencez par ajouter votre premier client.</p>
                    <a href="<?= url('client-new') ?>" class="btn btn-primary">Ajouter un client</a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Nom</th>
                            <th>Age</th>
                            <th>Profession</th>
                            <th>Telephone</th>
                            <th>Consultations</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($clients as $cl):
                        $nbConsult = (int) $cl['nb_consult'];
                    ?>
                        <tr>
                            <td>
                                <strong><?= e($cl['prenom'] . ' ' . $cl['nom']) ?></strong>
                                <?php if ($cl['email']): ?>
                                    <br><span class="text-sm text-muted"><?= e($cl['email']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= $cl['age'] ? $cl['age'] . ' ans' : '-' ?></td>
                            <td class="text-muted"><?= e($cl['profession'] ?: '-') ?></td>
                            <td class="text-muted"><?= e($cl['telephone'] ?: '-') ?></td>
                            <td>
                                <span class="badge badge-sage"><?= $nbConsult ?></span>
                            </td>
                            <td class="actions">
                                <a href="<?= url('client-view', ['id' => $cl['id']]) ?>" class="btn btn-outline btn-sm">Voir</a>
                                <a href="<?= url('consultation-new', ['client_id' => $cl['id']]) ?>" class="btn btn-terra btn-sm">Consultation</a>
                                <form method="POST" action="<?= url('clients') ?>" style="display:inline;" onsubmit="return confirm('Supprimer définitivement <?= e(addslashes($cl['prenom'] . ' ' . $cl['nom'])) ?> et TOUTES ses données (<?= $nbConsult ?> consultation<?= $nbConsult > 1 ? 's' : '' ?>, factures, mesures) ?\n\nCette action est irréversible.');">
                                    <input type="hidden" name="action" value="client-delete">
                                    <input type="hidden" name="client_id" value="<?= $cl['id'] ?>">
                                    <button type="submit" class="btn btn-sm" style="background:#fdecea;color:#c0392b;border:1px solid #f5b7b1;font-weight:500;" title="Supprimer le client">Supprimer</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if ($nbPages > 1): ?>
                <div style="display:flex;justify-content:space-between;align-items:center;padding:.8rem 1.5rem;border-top:1px solid var(--cream-200, #eee);flex-wrap:wrap;gap:.5rem;">
                    <span class="text-sm text-muted">Page <?= $pageNum ?> / <?= $nbPages ?></span>
                    <div style="display:flex;gap:.5rem;">
                        <?php if ($pageNum > 1): ?>
                            <a href="<?= url('clients', $baseParams + ['p' => $pageNum - 1]) ?>" class="btn btn-outline btn-sm">← Précédents</a>
                        <?php endif; ?>
                        <?php if ($pageNum < $nbPages): ?>
                            <a href="<?= url('clients', $baseParams + ['p' => $pageNum + 1]) ?>" class="btn btn-outline btn-sm">Suivants →</a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
