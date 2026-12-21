<?php
/**
 * Assistant de la bibliothèque (Pro et Premium) : vérifier le PHV en cours
 * (sans crédit), poser une question, préparer un PHV, langage simple (crédits).
 */
require_once __DIR__ . '/../data/biblio-assistant.php';
$db = getDB();
$uid = (int)currentUserId();
if (!baAcces($uid)) {
    redirect('dashboard');
}
$phv = brPhvEnCours($db, $uid);
$ia = baIaDispo($uid);
$solde = $ia && !isAdmin() ? iaSolde($db, $uid) : null;
$verif = $phv ? baVerifierPhv($db, $uid, $phv) : null;
$refusCliente = $phv && $ia ? baRefusCliente($db, $uid, $phv) : null;
$res = $_SESSION['ba_resultat'] ?? null;
unset($_SESSION['ba_resultat']);
$prop = $_SESSION['ba_proposition'] ?? null;
if ($prop && (!$phv || (int)$prop['consultation_id'] !== $phv['consultation_id'])) {
    $prop = null;
}
$titres = phvBetaSections();
$prix = static fn(string $a): string => ($n = iaPrixAction($a)) . ' crédit' . ($n > 1 ? 's' : '');
$nomC = $phv ? brNomCliente($phv) : '';
?>
<div class="page-header">
    <div>
        <h1>Assistant de la bibliothèque</h1>
        <p class="subtitle">
            <?php if ($phv): ?>Pour le PHV de <strong><?= e($nomC) ?></strong><?= $phv['motif'] !== '' ? ' · ' . e($phv['motif']) : '' ?>.<?php else: ?>Ouvrez un PHV pour le vérifier ou le préparer ici.<?php endif; ?>
            <?php if ($solde): ?> · Crédits IA disponibles : <strong><?= $solde['disponibles'] === null ? 'illimités' : (int)$solde['disponibles'] ?></strong> (<a href="<?= url('abonnement') ?>#ia-credits">ajouter</a>)<?php endif; ?>
        </p>
    </div>
    <?php if ($phv): ?><a href="<?= url('phv-beta', ['id' => $phv['consultation_id']]) ?>" class="btn btn-secondary">Retour au PHV</a><?php endif; ?>
</div>

<div class="page-body animate-in">
    <?php if (!$phv): ?>
        <div class="card mb-3"><div class="card-body">
            <p style="margin:0">Aucun PHV en cours. Ouvrez le PHV d'une cliente (depuis sa consultation) : l'assistant le vérifiera selon sa fiche et pourra vous aider à le rédiger. La question à la bibliothèque marche sans PHV.</p>
        </div></div>
    <?php endif; ?>

    <?php if ($res && $res['type'] === 'question'): ?>
        <div class="card mb-3 ba-reponse">
            <div class="card-header"><h3>Réponse de votre bibliothèque</h3><span class="text-sm text-muted"><?= (int)$res['credits'] ?> crédit<?= $res['credits'] > 1 ? 's' : '' ?> utilisé<?= $res['credits'] > 1 ? 's' : '' ?></span></div>
            <div class="card-body">
                <p class="text-sm text-muted" style="margin-top:0">« <?= e($res['question']) ?> »<?= $res['avec_profil'] ? ' · contexte de ' . e($nomC) . ' pris en compte (pseudonymisé)' : '' ?></p>
                <div style="white-space:pre-wrap;line-height:1.6"><?= e($res['reponse']) ?></div>
                <?php if ($res['prudence'] !== ''): ?><p class="br-alerte br-alerte-fort" style="margin-top:.8rem"><strong>Prudence :</strong> <?= e($res['prudence']) ?></p><?php endif; ?>
                <?php if ($res['references']): ?>
                    <div class="br-puces" style="margin-top:.8rem"><span class="text-sm text-muted">D'après :</span>
                        <?php foreach ($res['references'] as $r): ?><a class="br-puce" href="<?= e(brLien($r['type'], $r['cle'])) ?>"><?= e($r['nom']) ?></a><?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <p class="text-sm text-muted" style="margin:.8rem 0 0">Réponse générée à partir de vos fiches : vérifiez-la avant de vous en servir. Elle ne remplace pas un avis médical.</p>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($prop): ?>
        <div class="card mb-3 ba-prop">
            <div class="card-header"><h3><?= $prop['type'] === 'simple' ? 'PHV en langage simple' : 'Proposition de PHV' ?> · à relire</h3><span class="text-sm text-muted"><?= (int)$prop['credits'] ?> crédit<?= $prop['credits'] > 1 ? 's' : '' ?> utilisé<?= $prop['credits'] > 1 ? 's' : '' ?></span></div>
            <div class="card-body">
                <?php if ($prop['remarque'] !== ''): ?><p class="br-alerte br-alerte-info"><strong>À vérifier :</strong> <?= e($prop['remarque']) ?></p><?php endif; ?>
                <?php foreach ($prop['sections'] as $k => $t): if (trim($t) === '') { continue; } ?>
                    <div class="ba-sec"><span class="ba-sec-titre"><?= e($titres[$k][1] ?? $titres[$k][0]) ?></span><div style="white-space:pre-wrap"><?= e($t) ?></div></div>
                <?php endforeach; ?>
                <div class="d-flex gap-1" style="flex-wrap:wrap;margin-top:1rem">
                    <form method="POST"><input type="hidden" name="action" value="biblio-assistant"><input type="hidden" name="op" value="appliquer">
                        <button type="submit" class="btn btn-primary"<?= $prop['type'] === 'simple' ? ' onclick="return confirm(\'Remplacer le texte des rubriques du PHV par cette version ? Les produits et la mise en page ne changent pas.\')"' : '' ?>>
                            <?= $prop['type'] === 'simple' ? 'Remplacer le texte du PHV' : 'Ajouter au PHV de ' . e($nomC) ?></button></form>
                    <form method="POST"><input type="hidden" name="action" value="biblio-assistant"><input type="hidden" name="op" value="ecarter">
                        <button type="submit" class="btn btn-outline">Écarter</button></form>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="ba-grille">
        <?php if ($phv): ?>
        <div class="card ba-carte ba-large">
            <div class="card-header"><h3>Vérifier le PHV</h3><span class="badge badge-sage">Sans crédit</span></div>
            <div class="card-body">
                <p class="text-sm text-muted" style="margin-top:0">Contre-indications selon la fiche de <?= e($nomC) ?> (<?= e(implode(', ', brResumeProfil($phv['profil'])) ?: 'rien de particulier noté') ?>), posologies, objectifs, formulations à éviter.</p>
                <?php foreach ($verif['alertes'] as $a): ?>
                    <p class="br-alerte br-alerte-<?= e($a['niveau']) ?>"><strong><?= e($a['titre']) ?> :</strong> <?= e($a['texte']) ?></p>
                <?php endforeach; ?>
                <?php if ($verif['conseils']): ?><ul class="ba-liste"><?php foreach ($verif['conseils'] as $c): ?><li><?= e($c) ?></li><?php endforeach; ?></ul><?php endif; ?>
                <?php if ($verif['bons']): ?><ul class="ba-liste ba-ok"><?php foreach ($verif['bons'] as $c): ?><li><?= e($c) ?></li><?php endforeach; ?></ul><?php endif; ?>
                <p class="text-sm text-muted" style="margin:.6rem 0 0">Vérification automatique à partir de vos fiches : elle aide, elle ne remplace pas votre relecture.</p>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($ia): ?>
        <div class="card ba-carte">
            <div class="card-header"><h3>Poser une question</h3><span class="badge"><?= e($prix('biblio_question')) ?></span></div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="action" value="biblio-assistant"><input type="hidden" name="op" value="question">
                    <textarea name="question" class="form-control" rows="3" maxlength="600" required placeholder="Ex. : quelles plantes de ma bibliothèque pour l'endormissement, compatibles avec une grossesse ?"></textarea>
                    <p class="text-sm text-muted">Réponse tirée de vos fiches uniquement<?= $phv ? ($refusCliente ? ', sans le contexte de ' . e($nomC) . ' (accord non recueilli)' : ', avec le contexte de ' . e($nomC) . ' sans son nom') : '' ?>.</p>
                    <button type="submit" class="btn btn-primary btn-sm">Demander</button>
                </form>
            </div>
        </div>

        <?php if ($phv): ?>
        <div class="card ba-carte">
            <div class="card-header"><h3>Préparer un PHV</h3><span class="badge"><?= e($prix('biblio_phv')) ?></span></div>
            <div class="card-body">
                <?php if ($refusCliente): ?>
                    <p class="text-sm" style="margin-top:0"><?= e($refusCliente) ?></p>
                <?php else: ?>
                <form method="POST">
                    <input type="hidden" name="action" value="biblio-assistant"><input type="hidden" name="op" value="preparer">
                    <textarea name="notes" class="form-control" rows="4" maxlength="4000" required placeholder="Vos pistes en vrac : objectifs, alimentation, plantes envisagées, rythme de vie…"></textarea>
                    <p class="text-sm text-muted">Une proposition rubrique par rubrique, nourrie de votre bibliothèque, à relire avant de l'ajouter.</p>
                    <button type="submit" class="btn btn-primary btn-sm">Préparer</button>
                </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="card ba-carte">
            <div class="card-header"><h3>Langage simple</h3><span class="badge"><?= e($prix('langage_simple')) ?></span></div>
            <div class="card-body">
                <?php if ($refusCliente): ?>
                    <p class="text-sm" style="margin-top:0"><?= e($refusCliente) ?></p>
                <?php else: ?>
                <p class="text-sm text-muted" style="margin-top:0">Le même PHV, réécrit avec des mots du quotidien pour <?= e($nomC) ?> : rien n'est ajouté ni retiré. Vous comparez avant de remplacer.</p>
                <form method="POST"><input type="hidden" name="action" value="biblio-assistant"><input type="hidden" name="op" value="simple">
                    <button type="submit" class="btn btn-primary btn-sm">Réécrire</button></form>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php if ($ia): ?>
    <p class="text-sm text-muted" style="margin-top:1rem">Ce qui part à l'IA est pseudonymisé (ni nom, ni prénom, ni coordonnées). Les crédits ne sont décomptés que si la réponse est utilisable. Barème et solde : <a href="<?= url('abonnement') ?>#ia-credits">Abonnement</a>.</p>
    <?php endif; ?>
</div>
<style>
.ba-grille { display:grid; grid-template-columns:repeat(auto-fill,minmax(320px,1fr)); gap:1rem; }
.ba-large { grid-column:1 / -1; }
.ba-carte .card-header, .ba-reponse .card-header, .ba-prop .card-header { display:flex; justify-content:space-between; align-items:center; gap:.5rem; }
.ba-liste { margin:.4rem 0; padding-left:1.2rem; line-height:1.6; }
.ba-ok { color:var(--sage-700, #48663f); }
.ba-sec { padding:.5rem 0; border-bottom:1px dashed var(--cream-200, #eee6d8); }
.ba-sec-titre { display:block; font-size:.8rem; text-transform:uppercase; letter-spacing:.03em; color:var(--text-muted); margin-bottom:.2rem; }
.br-alerte { margin:0 0 .6rem; padding:.5rem .7rem; border-radius:8px; font-size:.92rem; }
.br-alerte-fort { background:#fbeae7; color:#7d2219; }
.br-alerte-info { background:#fdf3df; color:#6b4a0c; }
.br-puces { display:flex; flex-wrap:wrap; gap:.35rem; align-items:center; }
.br-puce { display:inline-block; padding:.2rem .6rem; border-radius:999px; background:var(--cream-100, #f6f1e7); color:inherit; text-decoration:none; font-size:.88rem; }
</style>
