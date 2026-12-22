<?php
/**
 * Catalogue produits du praticien (photo, lien, posologie habituelle)
 */
require_once __DIR__ . '/../data/produits-schema.php';

$db = getDB();
$userId = currentUserId();
$categories = produitCategories();

$categorie = getGet('categorie', '');
$recherche = trim(getGet('q', ''));

$where = ['user_id = ?'];
$params = [$userId];
if ($categorie && isset($categories[$categorie])) {
    $where[] = 'categorie = ?';
    $params[] = $categorie;
}
if ($recherche !== '') {
    $where[] = '(nom LIKE ? OR laboratoire LIKE ? OR fiches LIKE ?)';
    array_push($params, "%$recherche%", "%$recherche%", "%$recherche%");
}

$produits = [];
try {
    $st = $db->prepare('SELECT * FROM produits WHERE ' . implode(' AND ', $where) . ' ORDER BY actif DESC, categorie, nom');
    $st->execute($params);
    $produits = $st->fetchAll();
} catch (PDOException $e) {
    // Table pas encore créée : elle le sera au prochain déploiement
}
require_once __DIR__ . '/../data/biblio-reliee.php';
$brPhvListe = brPhvEnCours(getDB(), (int)currentUserId());
?>
<style>
.produits-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:1rem}
.produit-card .card-body{display:flex;gap:1rem;align-items:flex-start}
.produit-photo{flex:none;width:84px;height:84px;border-radius:10px;object-fit:contain;background:#f5f7f4;border:1px solid var(--border-color,#e5e7eb)}
.produit-photo.vide{display:flex;align-items:center;justify-content:center;color:#5f6b6b;font-size:.75rem;text-align:center}
.produit-card h4{margin:.2rem 0;font-size:1rem}
.produit-card .actions{display:flex;gap:.5rem;flex-wrap:wrap;margin-top:.5rem}
.produit-card.inactif{opacity:.55}
</style>

<div class="page-header">
    <div>
        <h1>Produits</h1>
        <p class="subtitle">Votre catalogue : photo, lien et posologie, à insérer dans les PHV</p>
    </div>
    <a href="<?= url('produit-edit') ?>" class="btn btn-primary">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        Nouveau produit
    </a>
</div>

<div class="page-body animate-in">
    <div class="card mb-2">
        <div class="card-body">
            <form method="GET" class="d-flex gap-1 align-center flex-wrap">
                <input type="hidden" name="page" value="produits">
                <input type="text" name="q" class="form-control" placeholder="Rechercher un produit, un labo, une fiche…" value="<?= e($recherche) ?>" style="flex:1;min-width:200px;">
                <select name="categorie" aria-label="Catégorie" class="form-control" style="width:auto;">
                    <option value="">Toutes catégories</option>
                    <?php foreach ($categories as $k => $l): ?>
                        <option value="<?= $k ?>" <?= $categorie === $k ? 'selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-secondary">Filtrer</button>
            </form>
        </div>
    </div>

    <?php
    require_once __DIR__ . '/../data/catalogue-complements.php';
    $nbOfficiel = catNombre($db);
    if ($nbOfficiel > 0):
    ?>
    <details class="card mb-2" <?= !$produits ? 'open' : '' ?>>
        <summary class="card-header" style="cursor:pointer"><h3 style="display:inline">Catalogue officiel</h3>
            <span class="text-sm text-muted">— <?= number_format($nbOfficiel, 0, ',', ' ') ?> compléments déclarés en France : ajoutez-les en un clic, puis complétez photo et lien</span></summary>
        <div class="card-body">
            <?php $catMode = 'produits'; $catConsultId = 0; include __DIR__ . '/../includes/catalogue-recherche.php'; ?>
        </div>
    </details>
    <?php endif; ?>

    <?php if (!$produits): ?>
        <div class="card"><div class="card-body"><div class="empty-state">
            <h3><?= ($recherche || $categorie) ? 'Aucun produit trouvé' : 'Votre catalogue est vide' ?></h3>
            <p>Ajoutez les produits que vous conseillez le plus souvent, avec leur photo et le lien où les acheter. Vous pourrez ensuite les insérer dans vos PHV.</p>
            <a href="<?= url('produit-edit') ?>" class="btn btn-primary">Ajouter un produit</a>
        </div></div></div>
    <?php else: ?>
        <div class="produits-grid">
            <?php foreach ($produits as $p):
                $img = produitPhotoUrl($p['photo']);
                $fiches = $p['fiches'] ? (json_decode($p['fiches'], true) ?: []) : [];
            ?>
                <div class="card produit-card <?= $p['actif'] ? '' : 'inactif' ?>">
                    <div class="card-body">
                        <?php if ($img): ?>
                            <img class="produit-photo" src="<?= e($img) ?>" alt="<?= e($p['nom']) ?>" loading="lazy">
                        <?php else: ?>
                            <div class="produit-photo vide">Pas de photo</div>
                        <?php endif; ?>
                        <div style="min-width:0">
                            <span class="badge badge-sage"><?= e($categories[$p['categorie']] ?? $p['categorie']) ?></span>
                            <?php if (!$p['actif']): ?><span class="badge">Masqué</span><?php endif; ?>
                            <h4><?= e($p['nom']) ?></h4>
                            <?php if ($p['laboratoire']): ?><div class="text-sm text-muted"><?= e($p['laboratoire']) ?></div><?php endif; ?>
                            <?php if ($p['posologie']): ?><div class="text-sm"><?= e($p['posologie']) ?></div><?php endif; ?>
                            <?php if ($fiches): ?><div class="text-sm text-muted">Fiches : <?= e(implode(', ', array_slice($fiches, 0, 3))) ?><?= count($fiches) > 3 ? '…' : '' ?></div><?php endif; ?>
                            <div class="actions">
                                <?php if ($p['actif']): ?><?= brBoutonPhv($brPhvListe, 'produit', (string)$p['id'], 'produits') ?><?php endif; ?>
                                <a href="<?= url('produit-edit', ['id' => $p['id']]) ?>" class="btn btn-secondary btn-sm">Modifier</a>
                                <?php if ($p['lien']): ?><a href="<?= e($p['lien']) ?>" class="btn btn-secondary btn-sm" target="_blank" rel="noopener noreferrer">Voir le lien</a><?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
