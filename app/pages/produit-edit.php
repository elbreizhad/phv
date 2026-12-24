<?php
/**
 * Création / modification d'un produit du catalogue
 */
require_once __DIR__ . '/../data/produits-schema.php';
require_once __DIR__ . '/../data/fiches-pathologies.php';

$db = getDB();
$userId = currentUserId();
$categories = produitCategories();
$produitId = (int)getGet('id');

$p = ['nom' => '', 'laboratoire' => '', 'categorie' => 'complement', 'posologie' => '', 'duree' => '', 'lien' => '', 'photo' => null, 'fiches' => null, 'notes' => '', 'actif' => 1];
if ($produitId) {
    $st = $db->prepare('SELECT * FROM produits WHERE id = ? AND user_id = ?');
    $st->execute([$produitId, $userId]);
    $p = $st->fetch();
    if (!$p) {
        flashSet('error', 'Produit introuvable.');
        redirect('produits');
    }
}
$saisie = saisieReprise('produit'); // refusée : remise telle quelle
if ($saisie) {
    $p = array_merge($p, array_intersect_key(array_filter($saisie, 'is_scalar'), array_flip(['nom', 'laboratoire', 'categorie', 'posologie', 'duree', 'lien', 'notes'])),
        ['actif' => ($saisie['actif'] ?? '') === '1' ? 1 : 0, 'fiches' => json_encode(array_values(array_filter((array)($saisie['fiches'] ?? []), 'is_string')))]);
}
$fichesProduit = $p['fiches'] ? (json_decode($p['fiches'], true) ?: []) : [];

// Fiches pathologies regroupées par système, pour relier le produit
$parSysteme = [];
foreach (getFichesPathologies() as $f) {
    $parSysteme[$f['systeme']][] = $f['nom'];
}
ksort($parSysteme);
$img = produitPhotoUrl($p['photo']);
?>

<div class="page-header">
    <div>
        <h1><?= $produitId ? 'Modifier le produit' : 'Nouveau produit' ?></h1>
        <p class="subtitle"><?= $produitId ? e($p['nom']) : 'Ajoutez un produit à votre catalogue' ?></p>
    </div>
    <a href="<?= url('produits') ?>" class="btn btn-secondary">Retour</a>
</div>

<div class="page-body animate-in">
    <form method="POST" action="<?= url('produits') ?>" enctype="multipart/form-data">
        <input type="hidden" name="action" value="produit-save">
        <input type="hidden" name="produit_id" value="<?= $produitId ?>">

        <div class="card mb-2">
            <div class="card-header"><h3>Produit</h3></div>
            <div class="card-body">
                <div class="form-row">
                    <div class="form-group" style="flex:2;">
                        <label class="form-label" for="nom">Nom du produit <span class="required">*</span></label>
                        <input type="text" id="nom" name="nom" class="form-control" maxlength="150" required value="<?= e($p['nom']) ?>" placeholder="ex. Magnésium bisglycinate + B6">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="categorie">Catégorie</label>
                        <select id="categorie" name="categorie" class="form-control">
                            <?php foreach ($categories as $k => $l): ?>
                                <option value="<?= $k ?>" <?= $p['categorie'] === $k ? 'selected' : '' ?>><?= e($l) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="laboratoire">Laboratoire / marque</label>
                        <input type="text" id="laboratoire" name="laboratoire" class="form-control" maxlength="150" value="<?= e($p['laboratoire'] ?? '') ?>">
                    </div>
                    <div class="form-group" style="flex:2;">
                        <label class="form-label" for="lien">Lien vers le produit</label>
                        <input type="url" id="lien" name="lien" class="form-control" maxlength="500" value="<?= e($p['lien'] ?? '') ?>" placeholder="https://…">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group" style="flex:2;">
                        <label class="form-label" for="posologie">Posologie habituelle</label>
                        <input type="text" id="posologie" name="posologie" class="form-control" maxlength="255" value="<?= e($p['posologie'] ?? '') ?>" placeholder="ex. 2 gélules matin et soir, au repas">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="duree">Durée / remarques</label>
                        <input type="text" id="duree" name="duree" class="form-control" maxlength="150" value="<?= e($p['duree'] ?? '') ?>" placeholder="ex. Cure de 2 à 3 mois">
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-2">
            <div class="card-header"><h3>Photo</h3></div>
            <div class="card-body d-flex gap-1 align-center flex-wrap">
                <?php if ($img): ?>
                    <img src="<?= e($img) ?>" alt="" style="width:110px;height:110px;object-fit:contain;border-radius:10px;border:1px solid #e5e7eb;background:#f5f7f4">
                <?php endif; ?>
                <div>
                    <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="form-control" aria-label="Photo du produit"
                        onchange="const f=this.files[0];if(f&&f.size>8*1024*1024){alert('Cette photo dépasse 8 Mo : choisissez-en une plus légère.');this.value=''}">
                    <p class="text-sm text-muted" style="margin:.4rem 0 0">JPEG, PNG ou WebP, 8 Mo maximum. Elle apparaîtra dans le PHV remis au client.</p>
                    <?php if ($img): ?>
                        <label class="text-sm" style="display:block;margin-top:.4rem"><input type="checkbox" name="supprimer_photo" value="1"> Retirer la photo actuelle</label>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="card mb-2">
            <div class="card-header"><h3>Fiches pathologies liées</h3></div>
            <div class="card-body">
                <p class="text-sm text-muted" style="margin-top:0">Cochez les fiches pour lesquelles vous conseillez ce produit : il sera proposé quand ces fiches seront utilisées dans un PHV.</p>
                <?php foreach ($parSysteme as $systeme => $noms): ?>
                    <details <?= array_intersect($noms, $fichesProduit) ? 'open' : '' ?> style="margin-bottom:.5rem">
                        <summary style="cursor:pointer;font-weight:600"><?= e($systeme) ?></summary>
                        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:.25rem .75rem;padding:.5rem 0 0 .5rem">
                            <?php foreach ($noms as $n): ?>
                                <label class="text-sm"><input type="checkbox" name="fiches[]" value="<?= e($n) ?>" <?= in_array($n, $fichesProduit, true) ? 'checked' : '' ?>> <?= e($n) ?></label>
                            <?php endforeach; ?>
                        </div>
                    </details>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card mb-2">
            <div class="card-body">
                <div class="form-group">
                    <label class="form-label" for="notes">Notes pour vous (précautions, contre-indications…)</label>
                    <textarea id="notes" name="notes" class="form-control" rows="3"><?= e($p['notes'] ?? '') ?></textarea>
                </div>
                <label><input type="checkbox" name="actif" value="1" <?= $p['actif'] ? 'checked' : '' ?>> Produit actif (proposé dans les PHV)</label>
            </div>
        </div>

        <div class="d-flex gap-1 flex-wrap">
            <button type="submit" class="btn btn-primary">Enregistrer</button>
            <a href="<?= url('produits') ?>" class="btn btn-secondary">Annuler</a>
        </div>
    </form>

    <?php if ($produitId): ?>
        <form method="POST" action="<?= url('produits') ?>" style="margin-top:1.5rem" onsubmit="return confirm('Supprimer ce produit du catalogue ?')">
            <input type="hidden" name="action" value="produit-delete">
            <input type="hidden" name="produit_id" value="<?= $produitId ?>">
            <button type="submit" class="btn btn-danger btn-sm">Supprimer ce produit</button>
        </form>
    <?php endif; ?>
</div>
