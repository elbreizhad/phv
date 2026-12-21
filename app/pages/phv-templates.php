<?php
/**
 * « Ajouter à ma bibliothèque » : un seul endroit pour enrichir sa
 * bibliothèque (fiche, ressource, produit, protocole, recette, ensemble de
 * conseils, import d'un document) et retrouver ses ensembles de conseils
 * (anciens « modèles de contenu »).
 */
require_once __DIR__ . '/../data/fiches-import.php';
require_once __DIR__ . '/../data/biblio-reliee.php';
$db = getDB();
$userId = currentUserId();

$templatesStmt = $db->prepare("SELECT * FROM phv_templates WHERE user_id = ? ORDER BY nom");
$templatesStmt->execute([$userId]);
$templates = $templatesStmt->fetchAll();
$phvEnCours = brPhvEnCours($db, (int)$userId);
$importOk = fiAcces((int)$userId);
$plus = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" width="18" height="18" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>';
$ajouts = [
    ['Fiche pathologie', 'Un trouble, ses causes et vos conseils d\'hygiène de vie.', url('fiche-edit', ['type' => 'pathologie'])],
    ['Ressource', 'Plante, huile essentielle, complément, technique…', url('fiche-edit', ['type' => 'matiere'])],
    ['Produit', 'Une référence de votre catalogue, avec son laboratoire.', url('produit-edit')],
    ['Protocole', 'Un programme en phases (détox, reminéralisation…).', url('protocole-edit')],
    ['Recette', 'Une idée de repas à glisser dans le menu type.', url('recette-edit')],
    ['Ensemble de conseils', 'Les conseils que vous donnez souvent pour un motif, prêts à insérer.', url('phv-template-edit')],
];
?>

<div class="page-header">
    <div>
        <h1>Ajouter à ma bibliothèque</h1>
        <p class="subtitle">Tout ce que vous ajoutez ici est relié au reste : la recherche le retrouve, les fiches le proposent et il s'insère dans le PHV en un clic.</p>
    </div>
</div>

<div class="page-body animate-in">
    <?= aidePage('ajouter-bibliotheque', 'À quoi sert cette page ?', "<p>C'est l'entrée unique pour <strong>enrichir votre bibliothèque</strong>.</p><ul><li>Choisissez ce que vous voulez ajouter : une fiche, une ressource, un produit, un protocole, une recette ou un ensemble de conseils.</li><li>Les <strong>ensembles de conseils</strong> (autrefois « modèles de contenu ») regroupent les conseils que vous donnez souvent pour un motif : vous les insérez dans le PHV puis vous les adaptez.</li><li>La présentation du document (logo, couleurs) se règle dans « Mon compte › Modèles de PHV ».</li></ul>") ?>

    <div class="ab-grille">
        <?php foreach ($ajouts as [$titre, $txt, $lien]): ?>
            <a class="card ab-carte" href="<?= $lien ?>">
                <span class="ab-plus"><?= $plus ?></span>
                <span><strong><?= e($titre) ?></strong><small><?= e($txt) ?></small></span>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="card ab-import mb-3">
        <div class="card-body">
            <div style="flex:1;min-width:220px">
                <h3 style="margin:0 0 .3rem">Importer un document</h3>
                <?php if ($importOk): ?>
                    <p class="text-sm text-muted" style="margin:0">Un PDF de cours ou vos propres fiches : l'IA en tire des fiches à relire, que vous validez une par une. Coût en crédits IA selon le nombre de pages, affiché avant de confirmer.</p>
                <?php else: ?>
                    <p class="text-sm text-muted" style="margin:0">Transformez un PDF de cours ou vos fiches en fiches de bibliothèque. Compris dans les formules Pro et Premium.</p>
                <?php endif; ?>
            </div>
            <?php if ($importOk): ?>
                <div class="d-flex gap-1" style="flex-wrap:wrap">
                    <a href="<?= url('fiche-import', ['type' => 'pathologie']) ?>" class="btn btn-outline btn-sm">En fiches pathologies</a>
                    <a href="<?= url('fiche-import', ['type' => 'matiere']) ?>" class="btn btn-outline btn-sm">En ressources</a>
                </div>
            <?php elseif (!isAdmin()): ?>
                <a href="<?= url('abonnement') ?>" class="btn btn-outline btn-sm">Voir les formules</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="d-flex" style="align-items:baseline;justify-content:space-between;gap:1rem;flex-wrap:wrap;margin:1.5rem 0 1rem">
        <h2 style="font-size:1.25rem;margin:0">Vos ensembles de conseils</h2>
        <a href="<?= url('phv-template-edit') ?>" class="btn btn-primary btn-sm">+ Nouvel ensemble</a>
    </div>
<?php if (empty($templates)): ?>
        <div class="card">
            <div class="card-body">
                <div class="empty-state">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="48" height="48"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="9" y1="21" x2="9" y2="9"/></svg>
                    <h3>Aucun ensemble de conseils</h3>
                    <p>Enregistrez des conseils que vous donnez souvent (par motif) pour les insérer en un clic dans le PHV final.</p>
                    <a href="<?= url('phv-template-edit') ?>" class="btn btn-primary">Créer un ensemble</a>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="templates-grid">
            <?php foreach ($templates as $t): ?>
                <div class="card template-card">
                    <div class="card-body">
                        <div class="template-header">
                            <h4><?= e($t['nom']) ?></h4>
                            <?php if ($t['motif_categorie']): ?>
                                <span class="badge badge-sage"><?= MOTIF_CATEGORIES[$t['motif_categorie']] ?? $t['motif_categorie'] ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ($t['description']): ?>
                            <p class="text-sm text-muted mb-1"><?= e(mb_strimwidth($t['description'], 0, 100, '...')) ?></p>
                        <?php endif; ?>
                        <div class="template-preview">
                            <?php if ($t['alimentation']): ?><span class="preview-tag">Alimentation</span><?php endif; ?>
                            <?php if ($t['activite_physique']): ?><span class="preview-tag">Activité</span><?php endif; ?>
                            <?php if ($t['gestion_stress']): ?><span class="preview-tag">Stress</span><?php endif; ?>
                            <?php if ($t['complements']): ?><span class="preview-tag">Compléments</span><?php endif; ?>
                        </div>
                        <div class="template-actions mt-2">
                            <?php if ($phvEnCours): ?>
                            <form method="POST" style="display:inline">
                                <input type="hidden" name="action" value="biblio-phv"><input type="hidden" name="op" value="envoyer">
                                <input type="hidden" name="type" value="modele"><input type="hidden" name="cle" value="<?= (int)$t['id'] ?>">
                                <input type="hidden" name="retour" value="page=phv-templates">
                                <button type="submit" class="btn btn-primary btn-sm" title="Ajouter au PHV de <?= e(brNomCliente($phvEnCours)) ?>">+ PHV</button>
                            </form>
                            <?php endif; ?>
                            <a href="<?= url('phv-template-edit', ['id' => $t['id']]) ?>" class="btn btn-outline btn-sm">Modifier</a>
                            <form method="POST" style="display: inline;" onsubmit="return confirm('Supprimer cet ensemble de conseils ?');">
                                <input type="hidden" name="action" value="phv-template-delete">
                                <input type="hidden" name="template_id" value="<?= $t['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Supprimer</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<style>
.templates-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 1.5rem; }
.template-card h4 { margin: 0; font-size: 1.1rem; }
.template-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 0.5rem; }
.template-preview { display: flex; flex-wrap: wrap; gap: 0.3rem; }
.preview-tag {
    font-size: 0.7rem;
    padding: 0.2rem 0.5rem;
    background: var(--cream-100);
    border-radius: var(--radius-sm);
    color: var(--text-muted);
}
.template-actions { display: flex; gap: 0.5rem; flex-wrap: wrap; }
.ab-grille { display:grid; grid-template-columns:repeat(auto-fill,minmax(250px,1fr)); gap:1rem; margin-bottom:1rem; }
.ab-carte { display:flex; gap:.8rem; align-items:flex-start; padding:1rem 1.1rem; text-decoration:none; color:inherit; transition:border-color .15s, transform .15s; }
.ab-carte:hover { border-color:var(--sage-400, #8faa83); transform:translateY(-1px); }
.ab-carte strong { display:block; margin-bottom:.2rem; }
.ab-carte small { color:var(--text-muted); line-height:1.4; display:block; }
.ab-plus { flex:none; width:34px; height:34px; border-radius:50%; display:grid; place-items:center; background:var(--sage-100, #e7efe2); color:var(--sage-700, #48663f); }
.ab-import .card-body { display:flex; gap:1rem; align-items:center; flex-wrap:wrap; }
</style>
