<?php
/**
 * Tiroir « PHV en cours » sur les pages de la bibliothèque : lignes par
 * rubrique (retirables), profil de la cliente, et pour Pro / Premium
 * « Vérifier le PHV » et « Langage simple » (avant / après).
 */
require_once __DIR__ . '/../../data/biblio-assistant.php';
$tDb = getDB();
$tUid = (int)currentUserId();
$tPhv = brPhvEnCours($tDb, $tUid);
if (!$tPhv) {
    return;
}
$tPro = baAcces($tUid);
$tNomC = brNomCliente($tPhv);
$tC = baContenuPhv($tDb, $tUid, $tPhv);
$tTitres = phvBetaSections();
$tSimple = $_SESSION['ba_simple'] ?? null;
if ($tSimple && (int)$tSimple['consultation_id'] !== $tPhv['consultation_id']) {
    $tSimple = null;
}
$tOuvrir = ($_SESSION['ba_ouvrir'] ?? '') === 'tiroir' || getGet('tiroir') === '1';
$tVerif = getGet('tiroir') === '1' && $tPro;
unset($_SESSION['ba_ouvrir']);
$tRetour = e($_SERVER['QUERY_STRING'] ?? '');
$tIa = $tPro && baIaDispo($tUid);
$tCoutS = iaPrixAction('langage_simple');
$tProfil = brResumeProfil($tPhv['profil']);
$tCache = static fn(string $op): string => '<input type="hidden" name="action" value="biblio-assistant"><input type="hidden" name="op" value="' . $op . '"><input type="hidden" name="retour" value="' . $tRetour . '">';
?>
<button type="button" class="tr-fab" id="trFab" aria-controls="trTiroir" aria-expanded="<?= $tOuvrir ? 'true' : 'false' ?>">
    PHV de <?= e($tNomC) ?> · <b><?= (int)$tC['nb'] ?></b>
</button>
<aside class="tr" id="trTiroir" aria-label="PHV en cours"<?= $tOuvrir ? '' : ' hidden' ?>>
    <div class="tr-tete">
        <div><strong>PHV de <?= e($tNomC) ?></strong><div class="tr-mini"><?= (int)$tC['nb'] ?> élément<?= $tC['nb'] > 1 ? 's' : '' ?><?= $tPhv['motif'] !== '' ? ' · ' . e($tPhv['motif']) : '' ?></div></div>
        <button type="button" class="tr-x" id="trFermer" aria-label="Fermer le tiroir">×</button>
    </div>

    <div class="tr-profil">
        <?php if ($tProfil): foreach ($tProfil as $p): ?><span class="tr-chip"><?= e($p) ?></span><?php endforeach; else: ?>
            <span class="tr-mini">Fiche sans grossesse, traitement ni allergie notés.</span>
        <?php endif; ?>
        <a class="tr-mini" href="<?= url('client-edit', ['id' => $tPhv['client_id']]) ?>">Modifier sa fiche</a>
    </div>

    <?php if ($tPro): ?>
    <div class="tr-act">
        <button type="button" class="btn btn-outline btn-sm" id="trVerifier" aria-expanded="<?= $tVerif ? 'true' : 'false' ?>">Vérifier le PHV</button>
        <?php if ($tIa): ?>
        <form method="POST" action="<?= url('ressources') ?>" style="display:inline"><?= $tCache('simple') ?>
            <button type="submit" class="btn btn-outline btn-sm" title="Réécrit chaque conseil en phrases simples, sans changer le sens. Vous validez l'avant / après.">Langage simple · <?= $tCoutS ?> crédit<?= $tCoutS > 1 ? 's' : '' ?></button>
        </form>
        <?php endif; ?>
    </div>
    <div class="tr-verif" id="trVerif"<?= $tVerif ? '' : ' hidden' ?>>
        <?php foreach (baVerifierPhv($tDb, $tUid, $tPhv) as $v): ?>
            <div class="tr-v tr-v-<?= e($v['niveau']) ?>"><?= ['fort' => '⚠ ', 'info' => '! ', 'conseil' => '› ', 'ok' => '✓ '][$v['niveau']] ?? '' ?><?= e($v['texte']) ?></div>
        <?php endforeach; ?>
        <p class="tr-mini">Vérification sans IA, gratuite, d'après la fiche de la cliente et votre matière médicale.</p>
    </div>

    <?php if ($tSimple): ?>
    <div class="tr-simple">
        <b>Langage simple : <?= count($tSimple['items']) ?> ligne<?= count($tSimple['items']) > 1 ? 's' : '' ?> réécrite<?= count($tSimple['items']) > 1 ? 's' : '' ?></b>
        <?php foreach ($tSimple['items'] as $it): ?>
            <div class="tr-diff"><span class="tr-part"><?= e($tTitres[$it['sec']][1] ?? $tTitres[$it['sec']][0] ?? $it['sec']) ?></span>
                <del><?= e($it['avant']) ?></del><ins><?= e($it['apres']) ?></ins></div>
        <?php endforeach; ?>
        <div class="tr-act">
            <form method="POST" action="<?= url('ressources') ?>" style="display:inline"><?= $tCache('appliquer') ?><button type="submit" class="btn btn-primary btn-sm">Appliquer</button></form>
            <form method="POST" action="<?= url('ressources') ?>" style="display:inline"><?= $tCache('garder') ?><button type="submit" class="btn btn-outline btn-sm">Garder l'original</button></form>
        </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>

    <div class="tr-corps">
        <?php if (!$tC['nb']): ?>
            <p class="tr-mini">Le PHV est vide pour l'instant. Utilisez « + Ajouter au PHV » dans la bibliothèque<?= $tPro ? ' ou l\'assistant' : '' ?>.</p>
        <?php endif; ?>
        <?php foreach ($tTitres as $k => $t): if (empty($tC['parts'][$k])) { continue; } ?>
            <div class="tr-sec"><div class="tr-part"><?= e($t[1] ?? $t[0]) ?></div>
                <?php foreach ($tC['parts'][$k] as $l): ?>
                    <form method="POST" action="<?= url('ressources') ?>" class="tr-l"><?= $tCache('retirer') ?>
                        <input type="hidden" name="sec" value="<?= e($k) ?>"><input type="hidden" name="texte" value="<?= e($l) ?>">
                        <span><?= e($l) ?></span><button type="submit" class="tr-x" title="Retirer du PHV" aria-label="Retirer « <?= e(mb_substr($l, 0, 40)) ?> »">×</button>
                    </form>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
        <?php if ($tC['produits']): ?>
            <div class="tr-sec"><div class="tr-part">Compléments</div>
                <?php foreach ($tC['produits'] as $p): ?>
                    <form method="POST" action="<?= url('ressources') ?>" class="tr-l"><?= $tCache('retirer') ?>
                        <input type="hidden" name="produit_id" value="<?= (int)$p['id'] ?>">
                        <span><?= e($p['nom']) ?><?= $p['posologie'] !== '' ? ' <small class="tr-mini">· ' . e($p['posologie']) . '</small>' : '' ?></span>
                        <button type="submit" class="tr-x" title="Retirer du PHV" aria-label="Retirer <?= e($p['nom']) ?>">×</button>
                    </form>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <div class="tr-pied"><a href="<?= url('phv-beta', ['id' => $tPhv['consultation_id']]) ?>" class="btn btn-primary btn-sm" style="width:100%;text-align:center">Ouvrir le PHV</a></div>
</aside>
<style>
.tr-fab { position:fixed; right:18px; bottom:18px; z-index:60; border:0; border-radius:999px; padding:.7rem 1.1rem; background:var(--sage-700, #48663f); color:#fff; font:inherit; font-size:.92rem; box-shadow:0 6px 20px rgba(0,0,0,.18); cursor:pointer; }
.tr-fab b { background:#fff; color:var(--sage-800, #2f4a2a); border-radius:999px; padding:0 .45rem; margin-left:.2rem; }
.tr { position:fixed; top:0; right:0; bottom:0; z-index:70; width:min(420px, 100vw); background:#fff; box-shadow:-8px 0 30px rgba(0,0,0,.15); display:flex; flex-direction:column; }
.tr[hidden] { display:none; }
.tr-tete { display:flex; justify-content:space-between; align-items:flex-start; padding:1rem 1.1rem .6rem; border-bottom:1px solid var(--cream-200, #eee6d8); }
.tr-x { border:0; background:none; font-size:1.3rem; line-height:1; color:var(--text-muted); cursor:pointer; padding:0 .3rem; }
.tr-x:hover { color:#7d2219; }
.tr-mini { font-size:.8rem; color:var(--text-muted); }
.tr-profil { display:flex; flex-wrap:wrap; gap:.3rem; align-items:center; padding:.6rem 1.1rem; }
.tr-chip { font-size:.78rem; padding:.1rem .5rem; border-radius:999px; background:#fdf3df; color:#6b4a0c; }
.tr-act { display:flex; gap:.4rem; flex-wrap:wrap; padding:0 1.1rem .6rem; }
.tr-verif, .tr-simple { margin:0 1.1rem .6rem; padding:.6rem .7rem; border-radius:8px; background:var(--cream-50, #fbf8f2); border:1px solid var(--cream-200, #eee6d8); font-size:.86rem; }
.tr-v { padding:.25rem 0; }
.tr-v-fort { color:#7d2219; font-weight:600; }
.tr-v-info { color:#6b4a0c; }
.tr-v-ok { color:var(--sage-700, #48663f); }
.tr-diff { padding:.4rem 0; border-bottom:1px dashed var(--cream-200, #eee6d8); }
.tr-diff del { display:block; color:#9a4a40; }
.tr-diff ins { display:block; text-decoration:none; color:var(--sage-800, #2f4a2a); background:#eef5ea; padding:.1rem .3rem; border-radius:4px; }
.tr-simple .tr-act { padding:.5rem 0 0; }
.tr-corps { flex:1; overflow:auto; padding:.4rem 1.1rem; }
.tr-sec { margin-bottom:.8rem; }
.tr-part { font-size:.72rem; text-transform:uppercase; letter-spacing:.04em; color:var(--sage-700, #48663f); margin-bottom:.2rem; }
.tr-l { display:flex; gap:.4rem; align-items:flex-start; justify-content:space-between; padding:.25rem 0; font-size:.9rem; margin:0; }
.tr-pied { padding:.8rem 1.1rem; border-top:1px solid var(--cream-200, #eee6d8); }
</style>
<script>
(()=>{const t=document.getElementById('trTiroir'),f=document.getElementById('trFab');if(!t||!f)return;
const set=o=>{t.hidden=!o;f.hidden=o;f.setAttribute('aria-expanded',o?'true':'false')};set(!t.hidden);
f.addEventListener('click',()=>set(true));document.getElementById('trFermer').addEventListener('click',()=>set(false));
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!t.hidden)set(false)});
const v=document.getElementById('trVerifier'),b=document.getElementById('trVerif');
if(v&&b)v.addEventListener('click',()=>{b.hidden=!b.hidden;v.setAttribute('aria-expanded',b.hidden?'false':'true')});
})();
</script>
