<?php
/**
 * Liste d'une bibliothèque de fiches (base commune + fiches du praticien).
 * Variables attendues : $fbType ('matiere' | 'pathologie'), $fbPage (route de la liste),
 * $fbVue (route de la fiche), $fbTitre.
 */
require_once __DIR__ . '/../../data/fiches-biblio.php';
require_once __DIR__ . '/../../data/matiere-medicale.php';
if ($fbType === 'matiere') {
    require_once __DIR__ . '/../../data/ressources-icons.php';
}
$db = getDB();
$uid = currentUserId();
$champGroupe = fbChampGroupe($fbType);
$toutes = fbListe($fbType, $uid);
$masquees = fbMasquees($db, $fbType, $uid);

$groupes = [];
foreach ($toutes as $f) {
    $g = (string)($f[$champGroupe] ?? '');
    $groupes[$g] = $fbType === 'matiere' ? (MM_SECTIONS[$g] ?? $g) : $g;
}
if ($fbType === 'matiere') {
    $ordre = array_keys(MM_SECTIONS);
    uksort($groupes, fn($a, $b) => (array_search($a, $ordre, true) ?? 99) <=> (array_search($b, $ordre, true) ?? 99));
} else {
    asort($groupes);
}
$mes = getGet('mes') === '1';
$groupeFiltre = getGet('groupe');
if ($groupeFiltre !== '' && !isset($groupes[$groupeFiltre])) {
    $groupeFiltre = '';
}
$liste = array_filter($toutes, function ($f) use ($mes, $groupeFiltre, $champGroupe) {
    return (!$mes || $f['statut'] !== 'commune') && ($groupeFiltre === '' || ($f[$champGroupe] ?? '') === $groupeFiltre);
});
$nbMes = count(array_filter($toutes, fn($f) => $f['statut'] !== 'commune'));
$nbRelire = count(array_filter($toutes, fn($f) => !empty($f['a_relire'])));
uasort($liste, fn($a, $b) => [$a['categorie'] ?? '', mb_strtolower($a['nom'])] <=> [$b['categorie'] ?? '', mb_strtolower($b['nom'])]);
$parCategorie = [];
foreach ($liste as $f) {
    $cat = $fbType === 'matiere' ? (($groupeFiltre === '' ? ($groupes[$f['section']] ?? '') . ' — ' : '') . ($f['categorie'] ?: 'Autres')) : ($f['systeme'] ?: 'Autres');
    $parCategorie[$cat][] = $f;
}
if ($fbType === 'pathologie') {
    ksort($parCategorie);
}
$badge = static function (array $f): string {
    $h = '';
    if ($f['statut'] === 'personnalisee') {
        $h .= ' <span class="badge badge-terra" title="Votre version de la fiche commune">Personnalisée</span>';
    } elseif ($f['statut'] === 'mienne') {
        $h .= ' <span class="badge badge-sage" title="Fiche que vous avez ajoutée">Ma fiche</span>';
    }
    if (!empty($f['a_relire'])) {
        $h .= ' <span class="badge badge-warning" title="Créée par l\'IA depuis un PDF">À relire</span>';
    }
    if (!empty($f['maj_dispo'])) {
        $h .= ' <span class="badge badge-info" title="La fiche commune a changé depuis votre version">Mise à jour</span>';
    }
    return $h;
};
$resume = static function (array $f) use ($fbType): string {
    $t = $fbType === 'matiere' ? ($f['indication'] ?: ($f['description'] ?? '')) : ($f['description'] ?? '');
    return mb_strimwidth((string)$t, 0, 130, '…');
};
?>
<div class="page-header">
    <div>
        <h1><?= e($fbTitre) ?></h1>
        <p class="subtitle"><?= count($toutes) ?> fiches · <?= $nbMes ?> à vous<?= $nbRelire ? ' · <strong>' . $nbRelire . ' à relire</strong>' : '' ?></p>
    </div>
    <div class="d-flex gap-1" style="flex-wrap:wrap">
        <a href="<?= url('fiche-import', ['type' => $fbType]) ?>" class="btn btn-outline">Importer un PDF</a>
        <?php if (isAdmin()): ?><a href="<?= url('fiche-edit', ['type' => $fbType, 'portee' => 'commune']) ?>" class="btn btn-outline">Nouvelle fiche commune</a><?php endif; ?>
        <a href="<?= url('fiche-edit', ['type' => $fbType]) ?>" class="btn btn-primary">Nouvelle fiche</a>
    </div>
</div>

<div class="page-body animate-in">
    <div class="card mb-3"><div class="card-body" style="padding:.8rem 1.5rem">
        <div class="d-flex gap-1 flex-wrap" style="align-items:center">
            <a href="<?= url($fbPage, array_filter(['mes' => $mes ? '1' : ''])) ?>" class="btn <?= $groupeFiltre === '' ? 'btn-primary' : 'btn-outline' ?> btn-sm">Toutes</a>
            <?php foreach ($groupes as $g => $lib): if ($g === '') { continue; } ?>
                <a href="<?= url($fbPage, array_filter(['groupe' => $g, 'mes' => $mes ? '1' : ''])) ?>" class="btn <?= $groupeFiltre === $g ? 'btn-primary' : 'btn-outline' ?> btn-sm"><?= e($lib) ?></a>
            <?php endforeach; ?>
            <span style="flex:1"></span>
            <a href="<?= url($fbPage, array_filter(['groupe' => $groupeFiltre, 'mes' => $mes ? '' : '1'])) ?>" class="btn <?= $mes ? 'btn-primary' : 'btn-outline' ?> btn-sm">Mes fiches (<?= $nbMes ?>)</a>
        </div>
        <input type="search" id="fbFiltre" class="form-control" placeholder="Filtrer par nom ou indication…" style="margin-top:.6rem">
    </div></div>

    <?php foreach ($parCategorie as $cat => $fiches): ?>
    <div class="mb-3 fb-groupe">
        <h2 style="font-size:1.2rem;margin-bottom:1rem"><span class="badge badge-sage" style="font-size:.85rem;padding:.3rem .8rem"><?= e($cat) ?></span></h2>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:1rem">
            <?php foreach ($fiches as $f): $lien = url($fbVue, ['cle' => $f['cle']]); ?>
            <a class="card fb-carte" href="<?= $lien ?>" style="text-decoration:none;color:inherit" data-texte="<?= e($f['nom'] . ' ' . $resume($f)) ?>">
                <div class="card-body" style="display:flex;gap:.8rem;align-items:flex-start">
                    <?php if ($fbType === 'matiere'): ?><?= renderRessourceIcon($f) ?><?php endif; ?>
                    <div style="flex:1;min-width:0">
                        <h3 style="font-size:1.05rem;margin-bottom:.3rem"><?= e($f['nom']) ?><?= $badge($f) ?></h3>
                        <p class="text-sm text-muted" style="line-height:1.5;margin:0"><?= e($resume($f)) ?></p>
                    </div>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>

    <?php if (!$parCategorie): ?>
    <div class="empty-state"><h3><?= $mes ? 'Vous n\'avez pas encore de fiche à vous' : 'Aucune fiche' ?></h3>
        <p>Créez une fiche, importez un PDF, ou personnalisez une fiche commune depuis sa page.</p></div>
    <?php endif; ?>

    <?php if ($masquees): ?>
    <div class="card"><div class="card-header"><h3>Fiches masquées (<?= count($masquees) ?>)</h3></div><div class="card-body">
        <p class="text-sm text-muted" style="margin-top:0">Elles n'apparaissent plus dans vos listes, recherches et suggestions.</p>
        <?php foreach ($masquees as $cle => $nom): ?>
        <form method="POST" action="<?= url($fbPage) ?>" style="display:inline-block;margin:0 .4rem .4rem 0">
            <input type="hidden" name="action" value="fiche-masquer"><input type="hidden" name="type" value="<?= e($fbType) ?>">
            <input type="hidden" name="cle" value="<?= e($cle) ?>"><input type="hidden" name="masquer" value="0">
            <button type="submit" class="btn btn-outline btn-sm" title="Réafficher"><?= e($nom) ?> ↺</button>
        </form>
        <?php endforeach; ?>
    </div></div>
    <?php endif; ?>
</div>
<script>
(()=>{const q=document.getElementById('fbFiltre');const sans=t=>t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'');
q?.addEventListener('input',()=>{const v=sans(q.value.trim());document.querySelectorAll('.fb-carte').forEach(c=>c.hidden=v&&!sans(c.dataset.texte).includes(v));
document.querySelectorAll('.fb-groupe').forEach(g=>g.hidden=![...g.querySelectorAll('.fb-carte')].some(c=>!c.hidden))});})();
</script>
