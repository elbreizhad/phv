<?php
/**
 * Administration - Site public : liste d'attente, candidatures de
 * naturopathes fondateurs, relecteurs des articles (« Relu par »).
 */
require_once __DIR__ . '/../data/site-public.php';
$db = getDB();
$onglet = in_array($_GET['onglet'] ?? '', ['attente', 'candidatures', 'relecteurs'], true) ? $_GET['onglet'] : 'attente';

try {
    $attente = $db->query("SELECT * FROM liste_attente ORDER BY created_at DESC")->fetchAll();
    $candidatures = $db->query("SELECT * FROM candidatures_fondateurs ORDER BY FIELD(statut,'nouvelle','contactee','acceptee','refusee'), created_at DESC")->fetchAll();
    $relecteurs = $db->query("SELECT slug, user_id, relu_le FROM article_relecteurs")->fetchAll(PDO::FETCH_UNIQUE);
    $praticiens = $db->query("SELECT u.id, pp.nom_affiche, pp.publie FROM praticien_pages pp JOIN users u ON u.id = pp.user_id WHERE u.actif = 1 ORDER BY pp.nom_affiche")->fetchAll();
    $schemaOk = true;
} catch (PDOException $e) {
    $attente = $candidatures = $relecteurs = $praticiens = [];
    $schemaOk = false;
}
$articles = siteArticlesPublic();
$parTheme = [];
foreach ($attente as $a) {
    $parTheme[$a['theme']] = ($parTheme[$a['theme']] ?? 0) + 1;
}
arsort($parTheme);
$nbNouvelles = count(array_filter($candidatures, fn($c) => $c['statut'] === 'nouvelle'));
$statuts = ['nouvelle' => 'Nouvelle', 'contactee' => 'Contactée', 'acceptee' => 'Acceptée', 'refusee' => 'Refusée'];
$siteUrl = defined('SITE_PUBLIC_URL') ? rtrim(SITE_PUBLIC_URL, '/') : 'https://naturovisio.fr';
?>

<div class="page-header">
    <div>
        <h1>Administration — Site public</h1>
        <p class="subtitle">Liste d'attente, candidatures de naturopathes fondateurs et relecteurs des articles</p>
    </div>
</div>

<div class="page-body animate-in">
    <?php if (!$schemaOk): ?>
        <div class="alert alert-warning">Les tables ne sont pas encore créées : lancez un déploiement (deploy.php) pour les mettre en place.</div>
    <?php endif; ?>

    <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:1.5rem;">
        <a class="btn <?= $onglet === 'attente' ? 'btn-primary' : 'btn-outline' ?>" href="<?= url('admin-site', ['onglet' => 'attente']) ?>">Liste d'attente (<?= count($attente) ?>)</a>
        <a class="btn <?= $onglet === 'candidatures' ? 'btn-primary' : 'btn-outline' ?>" href="<?= url('admin-site', ['onglet' => 'candidatures']) ?>">Candidatures fondateurs (<?= count($candidatures) ?><?= $nbNouvelles ? ', ' . $nbNouvelles . ' nouvelle' . ($nbNouvelles > 1 ? 's' : '') : '' ?>)</a>
        <a class="btn <?= $onglet === 'relecteurs' ? 'btn-primary' : 'btn-outline' ?>" href="<?= url('admin-site', ['onglet' => 'relecteurs']) ?>">Relecteurs des articles (<?= count($relecteurs) ?>)</a>
    </div>

<?php if ($onglet === 'attente'): ?>
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-body">
            <p style="margin-top:0;"><strong><?= count($attente) ?></strong> personne<?= count($attente) > 1 ? 's' : '' ?> à prévenir à l'ouverture des rendez-vous.
            <?php if ($attente): ?><a class="btn btn-outline btn-sm" href="<?= url('admin-site-export', ['quoi' => 'attente']) ?>">Exporter (CSV)</a><?php endif; ?></p>
            <?php if ($parTheme): ?>
            <p class="text-muted text-sm" style="margin-bottom:0;">Par thème : <?= e(implode(' · ', array_map(fn($k, $n) => siteThemeLibelle($k) . ' ' . $n, array_keys($parTheme), $parTheme))) ?></p>
            <?php endif; ?>
            <p class="text-muted text-sm" style="margin-bottom:0;">Ces personnes ont accepté un seul e-mail, à l'ouverture. Après l'envoi, supprimez la liste sous 3 mois (engagement des mentions légales).</p>
        </div>
    </div>
    <div class="card"><div class="card-body" style="padding:0;">
        <table class="table">
            <thead><tr><th>E-mail</th><th>Thème</th><th>Inscription</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($attente as $a): ?>
                <tr>
                    <td><?= e($a['email']) ?></td>
                    <td><?= e(siteThemeLibelle($a['theme'])) ?></td>
                    <td class="text-muted"><?= formatDate($a['created_at']) ?></td>
                    <td class="actions">
                        <form method="POST" style="display:inline;" onsubmit="return confirm('Supprimer cette adresse de la liste ?');">
                            <input type="hidden" name="action" value="admin-attente-supprimer">
                            <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                            <button type="submit" class="btn btn-outline btn-sm">Supprimer</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$attente): ?>
                <tr><td colspan="4" class="text-muted" style="padding:1rem;">Personne pour l'instant. Le formulaire « Me prévenir » est affiché sur le site tant que la prise de rendez-vous est fermée.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div></div>

<?php elseif ($onglet === 'candidatures'): ?>
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-body">
            <p style="margin:0;">Page d'invitation à envoyer aux naturopathes : <a href="<?= e($siteUrl) ?>/fondateurs" target="_blank" rel="noopener"><?= e($siteUrl) ?>/fondateurs</a> (non référencée par Google).
            Pour leur offrir l'accès : <a href="<?= url('admin-codes') ?>">Codes d'essai</a>.</p>
        </div>
    </div>
    <?php foreach ($candidatures as $c): ?>
    <div class="card" style="margin-bottom:1rem;">
        <div class="card-body">
            <div style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap;align-items:flex-start;">
                <div>
                    <h3 style="margin:0 0 .3rem;"><?= e($c['prenom'] . ' ' . $c['nom']) ?></h3>
                    <p class="text-muted text-sm" style="margin:0;">
                        <a href="mailto:<?= e($c['email']) ?>"><?= e($c['email']) ?></a>
                        <?= $c['telephone'] ? ' · ' . e($c['telephone']) : '' ?>
                        <?= $c['ville'] ? ' · ' . e($c['ville']) : '' ?>
                        · reçue le <?= formatDate($c['created_at']) ?>
                    </p>
                </div>
                <form method="POST" style="display:flex;gap:.5rem;align-items:center;">
                    <input type="hidden" name="action" value="admin-candidature-statut">
                    <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                    <select name="statut" class="form-control" style="width:auto;">
                        <?php foreach ($statuts as $k => $l): ?><option value="<?= $k ?>"<?= $c['statut'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-outline btn-sm">Enregistrer</button>
                </form>
            </div>
            <p style="margin:.7rem 0 0;" class="text-sm">
                <?php if ($c['specialites']): ?><strong>Spécialités :</strong> <?= e(implode(', ', array_map('siteThemeLibelle', explode(',', $c['specialites'])))) ?><br><?php endif; ?>
                <?php if ($c['formation']): ?><strong>Formation :</strong> <?= e($c['formation']) ?><br><?php endif; ?>
                <?php if ($c['lien']): ?><strong>Lien :</strong> <?= e($c['lien']) ?><br><?php endif; ?>
                <?php if ($c['message']): ?><strong>Message :</strong> <?= nl2br(e($c['message'])) ?><?php endif; ?>
            </p>
        </div>
    </div>
    <?php endforeach; ?>
    <?php if (!$candidatures): ?>
        <div class="card"><div class="card-body text-muted">Aucune candidature pour l'instant.</div></div>
    <?php endif; ?>

<?php else: ?>
    <div class="card" style="margin-bottom:1.5rem;">
        <div class="card-body">
            <p style="margin-top:0;">Associez un naturopathe qui a <strong>réellement relu</strong> l'article : il apparaît sur la page (« Relu par … », avec un lien vers sa fiche) et l'article apparaît sur sa fiche.
            Sans relecteur, l'article reste signé « L'équipe NaturoVisio ».</p>
            <p class="text-muted text-sm" style="margin-bottom:0;">La mention n'est affichée que si la page publique du naturopathe est publiée et visible. Ne jamais indiquer un relecteur qui n'a pas relu l'article.</p>
        </div>
    </div>
    <?php if (!$articles): ?>
        <div class="alert alert-warning">Les articles du site public sont introuvables depuis l'appli (dossier du site non accessible). Indiquez SITE_TARGET_DIR dans config/deploy-config.php.</div>
    <?php elseif (!$praticiens): ?>
        <div class="alert alert-info">Aucun naturopathe n'a encore de page publique : créez-la d'abord (menu « Ma page publique » de son compte).</div>
    <?php else: ?>
    <form method="POST">
        <input type="hidden" name="action" value="admin-relecteurs-save">
        <div class="card"><div class="card-body" style="padding:0;">
            <table class="table">
                <thead><tr><th>Article</th><th>Relu par</th><th>Date de relecture</th></tr></thead>
                <tbody>
                <?php $catPrec = null; foreach ($articles as $slug => $a): ?>
                    <?php if ($a['cat'] !== $catPrec): $catPrec = $a['cat']; ?>
                        <tr><td colspan="3" style="background:var(--gray-50,#f7f7f5);font-weight:600;"><?= e($a['cat_label']) ?></td></tr>
                    <?php endif; $r = $relecteurs[$slug] ?? null; ?>
                    <tr>
                        <td><a href="<?= e($siteUrl . '/questions/' . $slug) ?>" target="_blank" rel="noopener"><?= e($a['q']) ?></a></td>
                        <td>
                            <select name="relecteur[<?= e($slug) ?>]" class="form-control" style="min-width:12rem;">
                                <option value="">—</option>
                                <?php foreach ($praticiens as $p): ?>
                                    <option value="<?= (int) $p['id'] ?>"<?= $r && (int) $r['user_id'] === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['nom_affiche']) ?><?= $p['publie'] ? '' : ' (page non publiée)' ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td><input type="date" name="relu_le[<?= e($slug) ?>]" class="form-control" value="<?= e($r['relu_le'] ?? '') ?>"></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div></div>
        <p style="margin-top:1rem;"><button type="submit" class="btn btn-primary">Enregistrer les relecteurs</button>
        <span class="text-muted text-sm">Date vide : la date du jour est utilisée.</span></p>
    </form>
    <?php endif; ?>
<?php endif; ?>
</div>
