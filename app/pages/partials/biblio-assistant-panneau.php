<?php
/**
 * Assistant de la bibliothèque, en haut des pages de la bibliothèque
 * (Pro et Premium) : « Préparer un PHV » depuis les notes de séance, et
 * « Poser une question » à la bibliothèque.
 */
require_once __DIR__ . '/../../data/biblio-assistant.php';
$apDb = getDB();
$apUid = (int)currentUserId();
if (!baAcces($apUid)) {
    return;
}
$apPhv = brPhvEnCours($apDb, $apUid);
$apIa = baIaDispo($apUid);
$apSolde = $apIa && !isAdmin() ? iaSolde($apDb, $apUid) : null;
$apPrep = $_SESSION['ba_prep'] ?? null;
if ($apPrep && (!$apPhv || (int)$apPrep['consultation_id'] !== $apPhv['consultation_id'])) {
    $apPrep = null;
}
$apRep = $_SESSION['ba_rep'] ?? null;
$apOuvrir = $_SESSION['ba_ouvrir'] ?? '';
if (in_array($apOuvrir, ['assistant', 'question'], true)) {
    unset($_SESSION['ba_ouvrir']);
}
$apOnglet = $apOuvrir === 'question' || (!$apPhv && !$apPrep) || ($apRep && !$apPrep && $apOuvrir !== 'assistant') ? 'q' : 'phv';
$apOuvert = $apPrep || $apRep || in_array($apOuvrir, ['assistant', 'question'], true);
$apNomC = $apPhv ? brNomCliente($apPhv) : '';
$apNotes = $apPhv ? ($_SESSION['ba_notes'][$apPhv['consultation_id']] ?? baNotesSeance($apDb, $apUid, $apPhv)) : '';
$apRefus = $apPhv && $apIa ? baRefusCliente($apDb, $apUid, $apPhv) : null;
$apCout = iaPrixAction('biblio_phv');
$apCoutQ = iaPrixAction('biblio_question');
$apAssez = $apIa && ($apSolde === null || $apSolde['disponibles'] === null || $apSolde['disponibles'] >= $apCout);
$apRetour = e($_SERVER['QUERY_STRING'] ?? '');
$apTitres = phvBetaSections();
$apLib = static fn(string $sec): string => $sec === 'produits' ? 'Compléments' : ($apTitres[$sec][1] ?? $apTitres[$sec][0] ?? $sec);
$apPuce = static function (array $p): string {
    return '<a class="br-puce' . ($p['alerte'] ? ' br-puce-' . e($p['alerte']) : '') . '" href="' . e(brLien($p['type'], $p['cle'])) . '">'
        . '<small>' . e($p['type_lib']) . ' · </small>' . ($p['alerte'] === 'fort' ? '⚠ ' : '') . e($p['nom']) . '</a>';
};
?>
<div class="page-body" style="padding-bottom:0">
<details class="ap" id="assistant"<?= $apOuvert ? ' open' : '' ?>>
    <summary>
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/></svg>
        <strong>Assistant de la bibliothèque</strong>
        <span class="ap-sous"><?= $apPhv ? 'Préparer le PHV de ' . e($apNomC) . ' ou poser une question' : 'Poser une question à votre bibliothèque' ?></span>
        <?php if ($apSolde): ?><span class="ap-cred">Crédits IA : <b><?= $apSolde['disponibles'] === null ? 'illimités' : (int)$apSolde['disponibles'] ?></b></span><?php endif; ?>
    </summary>
    <div class="ap-corps">
        <div class="ap-onglets" role="tablist">
            <button type="button" role="tab" data-ap="phv" aria-selected="<?= $apOnglet === 'phv' ? 'true' : 'false' ?>">Préparer un PHV</button>
            <button type="button" role="tab" data-ap="q" aria-selected="<?= $apOnglet === 'q' ? 'true' : 'false' ?>">Poser une question</button>
        </div>

        <div class="ap-pan" data-pan="phv"<?= $apOnglet === 'phv' ? '' : ' hidden' ?>>
        <?php if (!$apPhv): ?>
            <p class="ap-mini">Ouvrez le PHV d'une cliente (depuis sa consultation) : l'assistant partira de ses notes de séance.</p>
        <?php else: ?>
            <form method="POST" action="<?= url('ressources') ?>">
                <input type="hidden" name="action" value="biblio-assistant"><input type="hidden" name="op" value="preparer"><input type="hidden" name="retour" value="<?= $apRetour ?>">
                <label class="ap-mini" for="apNotes">Notes de séance de <?= e($apNomC) ?> : le prénom est remplacé par « la cliente » avant l'envoi à l'IA.</label>
                <textarea id="apNotes" name="notes" class="form-control" rows="4" maxlength="6000" placeholder="Ce que la cliente vous a dit : sommeil, digestion, fatigue, traitements…"><?= e($apNotes) ?></textarea>
                <div class="ap-act">
                    <?php if ($apIa && !$apRefus): ?>
                        <button type="submit" name="avec_ia" value="1" class="btn btn-primary btn-sm"<?= $apAssez ? '' : ' disabled' ?>>Préparer le PHV avec l'IA</button>
                    <?php endif; ?>
                    <button type="submit" name="avec_ia" value="0" class="btn btn-outline btn-sm">Suggestions sans IA</button>
                    <span class="ap-mini"><?php
                        if ($apIa && $apRefus) { echo e($apRefus) . ' '; }
                        elseif ($apIa) { echo 'Avec l\'IA : ' . $apCout . ' crédit' . ($apCout > 1 ? 's' : '') . '. '; }
                        if ($apIa && !$apRefus && !$apAssez) { echo 'Crédits insuffisants : <a href="' . url('abonnement') . '#ia-credits">en ajouter</a>. '; }
                    ?>Sans IA : illimité. Vous validez chaque ligne.</span>
                </div>
            </form>

            <?php if ($apPrep): $nbOk = count($apPrep['lignes']); ?>
            <div class="ap-prop">
                <div class="ap-prop-tete"><b>Proposition pour <?= e($apNomC) ?></b>
                    <?= $apPrep['source'] === 'ia' ? '<span class="ap-badge ap-ia">analysée par l\'IA · ' . (int)$apPrep['credits'] . ' crédits</span>' : '<span class="ap-badge">suggestions sans IA</span>' ?></div>
                <?php if ($apPrep['avertissement']): ?><p class="ap-mini"><?= e($apPrep['avertissement']) ?></p><?php endif; ?>
                <?php if ($apPrep['ajout']): ?>
                    <p class="br-alerte br-alerte-info" style="margin:.5rem 0">Repéré dans les notes, absent de sa fiche : <b><?= e(implode(', ', array_map(fn($k) => baProfils()[$k][0], $apPrep['ajout']))) ?></b>. La proposition en tient compte. <a href="<?= url('client-edit', ['id' => $apPhv['client_id']]) ?>">Compléter sa fiche</a> pour que toute la bibliothèque le prenne en compte.</p>
                <?php endif; ?>
                <h4>Fiches retenues</h4>
                <div class="br-puces">
                    <?php foreach ($apPrep['fiches'] as $f): ?><a class="br-puce" href="<?= e(brLien('fiche', $f['cle'])) ?>" title="<?= e($f['pourquoi']) ?>"><?= e(mmNomCourt($f['nom'])) ?></a><?php endforeach; ?>
                    <?php if ($apPrep['proto']): ?><a class="br-puce" href="<?= e(brLien('protocole', $apPrep['proto']['cle'])) ?>"><small>Protocole possible · </small><?= e($apPrep['proto']['nom']) ?></a><?php endif; ?>
                </div>
                <?php foreach ($apPrep['fiches'] as $f): if ($f['pourquoi'] === '') { continue; } ?>
                    <p class="ap-mini" style="margin:.3rem 0 0"><?= e(mmNomCourt($f['nom'])) ?> : <?= e($f['pourquoi']) ?></p>
                <?php endforeach; ?>

                <form method="POST" action="<?= url('ressources') ?>" id="apEnvoi">
                    <input type="hidden" name="action" value="biblio-assistant"><input type="hidden" name="op" value="envoyer"><input type="hidden" name="retour" value="<?= $apRetour ?>">
                    <h4>Lignes proposées (<?= $nbOk ?>)</h4>
                    <?php foreach ($apPrep['lignes'] as $i => $l): ?>
                        <label class="ap-ligne"><input type="checkbox" name="lignes[]" value="<?= $i ?>" checked>
                            <span><span class="ap-part"><?= e($apLib($l['sec'])) ?></span><br><?= e($l['texte']) ?><small><?= e($l['pourquoi']) ?></small></span></label>
                    <?php endforeach; ?>
                    <?php if ($apPrep['ecartes']): ?>
                        <div class="ap-ecart"><b>Écartés pour la sécurité de <?= e($apNomC) ?></b>
                            <ul><?php foreach ($apPrep['ecartes'] as $x): ?><li><b><?= e($x['nom']) ?></b> : <?= e($x['pourquoi']) ?></li><?php endforeach; ?></ul></div>
                    <?php endif; ?>
                    <div class="ap-act">
                        <button type="submit" class="btn btn-primary btn-sm" id="apEnvoyer">Envoyer les <?= $nbOk ?> lignes cochées au PHV</button>
                        <button type="submit" form="apEffacer" class="btn btn-outline btn-sm">Effacer</button>
                    </div>
                    <p class="ap-mini">Proposition à valider : vous restez seule décisionnaire. Rien n'est ajouté au PHV sans votre clic.</p>
                </form>
                <form method="POST" action="<?= url('ressources') ?>" id="apEffacer"><input type="hidden" name="action" value="biblio-assistant"><input type="hidden" name="op" value="effacer"><input type="hidden" name="retour" value="<?= $apRetour ?>"></form>
            </div>
            <?php endif; ?>
        <?php endif; ?>
        </div>

        <div class="ap-pan" data-pan="q"<?= $apOnglet === 'q' ? '' : ' hidden' ?>>
            <form method="POST" action="<?= url('ressources') ?>">
                <input type="hidden" name="action" value="biblio-assistant"><input type="hidden" name="op" value="question"><input type="hidden" name="retour" value="<?= $apRetour ?>">
                <label class="ap-mini" for="apQ">Question sur votre bibliothèque (la réponse ne s'appuie que sur vos fiches, ressources, protocoles, recettes et produits).</label>
                <textarea id="apQ" name="question" class="form-control" rows="2" maxlength="600" required placeholder="Ex. : que proposer pour les bouffées de chaleur avec un antidépresseur ?"><?= e($apRep['question'] ?? '') ?></textarea>
                <div class="ap-act"><button type="submit" class="btn btn-primary btn-sm">Demander</button>
                    <span class="ap-mini"><?= $apIa ? 'Avec l\'IA : ' . $apCoutQ . ' crédit' . ($apCoutQ > 1 ? 's' : '') . '. Sans crédit, recherche dans la bibliothèque.' : 'Recherche dans votre bibliothèque.' ?></span></div>
            </form>
            <?php if ($apRep): ?>
                <div class="ap-rep">
                    <div style="margin-bottom:.4rem"><?= $apRep['source'] === 'ia' ? '<span class="ap-badge ap-ia">réponse de l\'IA · ' . (int)$apRep['credits'] . ' crédit' . ($apRep['credits'] > 1 ? 's' : '') . '</span>' : '<span class="ap-badge">recherche dans la bibliothèque</span>' ?>
                        <?php if ($apRep['note']): ?><span class="ap-mini"><?= e($apRep['note']) ?></span><?php endif; ?></div>
                    <p style="white-space:pre-wrap;margin:0 0 .6rem"><?= e($apRep['texte']) ?></p>
                    <?php if ($apRep['prudence'] !== ''): ?><p class="br-alerte br-alerte-fort"><strong>Prudence :</strong> <?= e($apRep['prudence']) ?></p><?php endif; ?>
                    <div class="br-puces"><?php foreach ($apRep['puces'] as $p) { echo $apPuce($p); } ?></div>
                    <?php $apProd = $apRep['produits'] ?? []; if ($apProd): ?>
                    <form method="POST" action="<?= url('ressources') ?>" class="ap-prod" id="apProd">
                        <input type="hidden" name="action" value="biblio-phv"><input type="hidden" name="op" value="envoyer"><input type="hidden" name="ouvrir" value="question"><input type="hidden" name="retour" value="<?= $apRetour ?>">
                        <label for="apProdSel"><b>Produits conseillés</b> <span class="ap-mini" style="display:inline">(<?= count($apProd) ?>)</span></label>
                        <div class="ap-act" style="margin-top:.3rem">
                            <select id="apProdSel" name="choix" class="form-control">
                                <?php foreach ([true => 'Dans vos produits', false => 'Cités, pas encore dans vos produits'] as $cat => $lib):
                                    $grp = array_filter($apProd, fn($x) => $x['catalogue'] === (bool)$cat); if (!$grp) { continue; } ?>
                                    <optgroup label="<?= e($lib) ?>">
                                    <?php foreach ($grp as $x): ?>
                                        <option value="<?= e($x['type'] . ':' . $x['cle']) ?>" data-lien="<?= e(brLien($x['type'], $x['cle'])) ?>"><?= $x['alerte'] === 'fort' ? '⚠ ' : ($x['alerte'] === 'info' ? '! ' : '') ?><?= e($x['nom']) ?><?= $x['info'] !== '' ? ' · ' . e($x['info']) : '' ?><?= $x['alerte'] === 'fort' ? ' (déconseillé pour ' . e($apNomC) . ')' : '' ?></option>
                                    <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            </select>
                            <a href="#" class="btn btn-outline btn-sm" id="apProdVoir">Voir</a>
                            <?php if ($apPhv): ?><button type="submit" class="btn btn-primary btn-sm">+ Ajouter au PHV</button><?php endif; ?>
                        </div>
                        <?php if (array_filter($apProd, fn($x) => $x['alerte'] === 'fort')): ?><p class="ap-mini">⚠ : contre-indiqué d'après la fiche de <?= e($apNomC) ?>, à ne pas proposer sans vérification.</p><?php endif; ?>
                    </form>
                    <?php endif; ?>
                    <?php if ($apRep['source'] === 'ia'): ?><p class="ap-mini" style="margin:.6rem 0 0">Réponse tirée de vos fiches : vérifiez-la avant de vous en servir. Elle ne remplace pas un avis médical.</p><?php endif; ?>
                    <form method="POST" action="<?= url('ressources') ?>" style="margin-top:.5rem"><input type="hidden" name="action" value="biblio-assistant"><input type="hidden" name="op" value="effacer_q"><input type="hidden" name="retour" value="<?= $apRetour ?>">
                        <button type="submit" class="btn btn-outline btn-sm">Effacer la réponse</button></form>
                </div>
            <?php endif; ?>
        </div>
    </div>
</details>
</div>
<style>
.ap { border:1px solid var(--sage-200, #d5e0cf); background:#fff; border-radius:var(--radius-md, 12px); }
.ap > summary { display:flex; align-items:center; gap:.6rem; flex-wrap:wrap; padding:.8rem 1.1rem; cursor:pointer; list-style:none; color:var(--sage-800, #2f4a2a); }
.ap > summary::-webkit-details-marker { display:none; }
.ap > summary::after { content:'▾'; margin-left:auto; color:var(--text-muted); }
.ap[open] > summary::after { content:'▴'; }
.ap-sous { color:var(--text-muted); font-size:.88rem; }
.ap-cred { font-size:.85rem; color:var(--text-muted); }
.ap-corps { padding:0 1.1rem 1.1rem; }
.ap-onglets { display:inline-flex; border:1px solid var(--cream-200, #eee6d8); border-radius:999px; padding:3px; margin-bottom:.8rem; }
.ap-onglets button { border:0; background:none; padding:.35rem .9rem; border-radius:999px; font:inherit; font-size:.88rem; cursor:pointer; color:inherit; }
.ap-onglets button[aria-selected="true"] { background:var(--sage-600, #5a7a4f); color:#fff; }
.ap-mini { font-size:.82rem; color:var(--text-muted); display:block; margin:.2rem 0 .4rem; }
.ap-act { display:flex; gap:.5rem; align-items:center; flex-wrap:wrap; margin-top:.6rem; }
.ap-act .ap-mini { display:inline; margin:0; }
.ap-prop, .ap-rep { margin-top:1rem; padding:1rem; border-radius:10px; background:var(--cream-50, #fbf8f2); border:1px solid var(--cream-200, #eee6d8); }
.ap-prop h4 { font-size:.9rem; margin:1rem 0 .4rem; }
.ap-prop-tete { display:flex; gap:.5rem; align-items:center; flex-wrap:wrap; }
.ap-badge { font-size:.75rem; padding:.15rem .55rem; border-radius:999px; background:var(--cream-200, #eee6d8); }
.ap-ia { background:#ece6f7; color:#4b3a78; }
.ap-ligne { display:flex; gap:.6rem; align-items:flex-start; padding:.45rem 0; border-bottom:1px dashed var(--cream-200, #eee6d8); cursor:pointer; }
.ap-ligne input { margin-top:.25rem; }
.ap-ligne small { display:block; color:var(--text-muted); font-size:.78rem; }
.ap-part { font-size:.72rem; text-transform:uppercase; letter-spacing:.04em; color:var(--sage-700, #48663f); }
.ap-prod { margin-top:.8rem; padding-top:.7rem; border-top:1px solid var(--cream-200, #eee6d8); }
.ap-prod select { flex:1; min-width:0; max-width:100%; }
.ap-ecart { margin-top:.8rem; padding:.6rem .8rem; border-radius:8px; background:#fbeae7; color:#7d2219; font-size:.88rem; }
.ap-ecart ul { margin:.3rem 0 0; padding-left:1.1rem; }
.br-puces { display:flex; flex-wrap:wrap; gap:.35rem; align-items:center; }
.br-puce { display:inline-block; padding:.2rem .6rem; border-radius:999px; background:var(--cream-100, #f6f1e7); color:inherit; text-decoration:none; font-size:.88rem; border:1px solid transparent; }
.br-puce small { opacity:.7; }
.br-puce:hover { border-color:var(--sage-400, #8faa83); }
.br-puce-fort { background:#fbeae7; color:#7d2219; }
.br-puce-info { background:#fdf3df; color:#6b4a0c; }
.br-alerte { margin:0 0 .6rem; padding:.5rem .7rem; border-radius:8px; font-size:.9rem; }
.br-alerte-fort { background:#fbeae7; color:#7d2219; }
.br-alerte-info { background:#fdf3df; color:#6b4a0c; }
</style>
<script>
(()=>{const ap=document.getElementById('assistant');if(!ap)return;
ap.querySelectorAll('[data-ap]').forEach(b=>b.addEventListener('click',()=>{ap.querySelectorAll('[data-ap]').forEach(x=>x.setAttribute('aria-selected',x===b?'true':'false'));
  ap.querySelectorAll('[data-pan]').forEach(p=>p.hidden=p.dataset.pan!==b.dataset.ap)}));
const f=document.getElementById('apEnvoi'),bt=document.getElementById('apEnvoyer');
if(f&&bt)f.addEventListener('change',()=>{const n=f.querySelectorAll('input[name="lignes[]"]:checked').length;bt.textContent='Envoyer les '+n+' ligne'+(n>1?'s':'')+' cochée'+(n>1?'s':'')+' au PHV';bt.disabled=!n});
const ps=document.getElementById('apProdSel'),pv=document.getElementById('apProdVoir');
if(ps&&pv){const maj=()=>{pv.href=ps.selectedOptions[0]?.dataset.lien||'#'};ps.addEventListener('change',maj);maj();}
<?php if ($apOuvert): ?>ap.scrollIntoView({block:'start'});<?php endif; ?>
})();
</script>
