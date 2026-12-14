<?php
/**
 * Demandes de rendez-vous reçues depuis la page publique NaturoVisio.
 */
require_once __DIR__ . '/../data/site-schema.php';

$db = getDB();
$userId = currentUserId();

// Conservation limitée à 12 mois (engagement de la politique de confidentialité du site).
$db->prepare("DELETE FROM demandes_rdv WHERE user_id = ? AND created_at < (NOW() - INTERVAL 12 MONTH)")->execute([$userId]);

$filtre = getGet('statut', 'nouvelle');
$statuts = ['nouvelle' => 'Nouvelles', 'traitee' => 'Traitées', 'archivee' => 'Archivées'];
if (!isset($statuts[$filtre])) {
    $filtre = 'nouvelle';
}

$counts = array_fill_keys(array_keys($statuts), 0);
$c = $db->prepare("SELECT statut, COUNT(*) n FROM demandes_rdv WHERE user_id = ? GROUP BY statut");
$c->execute([$userId]);
foreach ($c->fetchAll() as $row) {
    $counts[$row['statut']] = (int) $row['n'];
}

$stmt = $db->prepare("SELECT * FROM demandes_rdv WHERE user_id = ? AND statut = ? ORDER BY created_at DESC LIMIT 200");
$stmt->execute([$userId, $filtre]);
$demandes = $stmt->fetchAll();

$themes = siteThemes() + ['general' => 'Hygiène de vie générale', 'autre' => 'Autre'];
$types = ['premiere' => 'Première séance', 'suivi' => 'Suivi'];

$pageStmt = $db->prepare("SELECT publie FROM praticien_pages WHERE user_id = ?");
$pageStmt->execute([$userId]);
$pagePubliee = (int) ($pageStmt->fetchColumn() ?: 0);
?>

<div class="page-header">
    <div>
        <h1>Demandes de RDV</h1>
        <p class="subtitle">Demandes envoyées depuis votre page publique NaturoVisio</p>
    </div>
</div>

<div class="page-body animate-in">
    <?php if (!$pagePubliee): ?>
        <div class="card mb-2"><div class="card-body">
            Votre page publique n'est pas encore en ligne : <a href="<?= url('ma-page-publique') ?>">configurez-la et publiez-la</a> pour recevoir des demandes.
        </div></div>
    <?php endif; ?>

    <div class="tabs mb-2">
        <?php foreach ($statuts as $k => $label): ?>
            <a class="tab-btn <?= $filtre === $k ? 'active' : '' ?>" href="<?= url('demandes', ['statut' => $k]) ?>" style="text-decoration:none"><?= e($label) ?> (<?= $counts[$k] ?>)</a>
        <?php endforeach; ?>
    </div>

    <?php if (!$demandes): ?>
        <div class="card"><div class="card-body empty-state">
            <p><?= e(['nouvelle' => 'Aucune nouvelle demande.', 'traitee' => 'Aucune demande traitée.', 'archivee' => 'Aucune demande archivée.'][$filtre]) ?></p>
        </div></div>
    <?php endif; ?>

    <?php foreach ($demandes as $d): ?>
        <div class="card mb-2">
            <div class="card-header">
                <h3><?= e($d['prenom'] . ' ' . $d['nom']) ?></h3>
                <span class="text-muted">Reçue <?= e(timeAgo($d['created_at'])) ?></span>
            </div>
            <div class="card-body">
                <p>
                    <strong><?= e($types[$d['type_seance']] ?? $d['type_seance']) ?></strong>
                    · <?= e($themes[$d['theme']] ?? (string) $d['theme']) ?><br>
                    <strong>Disponibilités :</strong> <?= e($d['disponibilites']) ?><br>
                    <strong>E-mail :</strong> <a href="mailto:<?= e($d['email']) ?>?subject=<?= rawurlencode('Votre demande de séance de naturopathie en visio') ?>"><?= e($d['email']) ?></a>
                    <?php if ($d['telephone']): ?><br><strong>Téléphone :</strong> <?= e($d['telephone']) ?><?php endif; ?>
                </p>
                <?php if ($d['message']): ?>
                    <p style="white-space:pre-line;background:var(--cream-100,#f6f6f2);padding:.8rem;border-radius:8px"><?= e($d['message']) ?></p>
                <?php endif; ?>
                <div class="d-flex" style="gap:.5rem;flex-wrap:wrap">
                    <a class="btn btn-primary btn-sm" href="<?= url('client-new', ['demande' => $d['id']]) ?>">Créer la fiche client</a>
                    <a class="btn btn-secondary btn-sm" href="<?= url('agenda') ?>">Ouvrir l'agenda</a>
                    <?php foreach (['traitee' => 'Marquer traitée', 'archivee' => 'Archiver', 'nouvelle' => 'Remettre en nouvelle'] as $s => $lib): ?>
                        <?php if ($s !== $d['statut']): ?>
                            <form method="POST" style="display:inline">
                                <input type="hidden" name="action" value="demande-statut">
                                <input type="hidden" name="demande_id" value="<?= (int) $d['id'] ?>">
                                <input type="hidden" name="statut" value="<?= $s ?>">
                                <input type="hidden" name="retour" value="<?= e($filtre) ?>">
                                <button type="submit" class="btn btn-secondary btn-sm"><?= $lib ?></button>
                            </form>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<style>
.tabs { display: flex; flex-wrap: wrap; gap: 0.5rem; border-bottom: 2px solid var(--cream-200); }
.tab-btn { padding: 0.7rem 1.2rem; font-weight: 500; color: var(--text-muted); border-bottom: 2px solid transparent; margin-bottom: -2px; }
.tab-btn:hover { color: var(--sage-600); }
.tab-btn.active { color: var(--sage-700); border-bottom-color: var(--sage-500); }
</style>
