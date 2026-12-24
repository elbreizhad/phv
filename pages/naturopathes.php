<?php
$themes = siteThemes();
/** @var string|null $theme (routeur : /naturopathes ou /naturopathes/{theme}) */

try {
    $praticiens = rdvOuvert() ? getPraticiens($theme) : [];
} catch (Throwable $e) {
    $praticiens = [];
}

$titre = $theme ? 'Naturopathe en visio ou au cabinet : ' . mb_strtolower($themes[$theme], 'UTF-8') : 'Trouver un naturopathe, en visio ou au cabinet';
$meta = [
    'title' => $titre . ' | NaturoVisio',
    'description' => (rdvOuvert() ? 'Choisissez un naturopathe et prenez rendez-vous, en visio ou au cabinet' : 'Des naturopathes qui consultent en visio ou au cabinet') . ($theme ? ' (' . mb_strtolower($themes[$theme], 'UTF-8') . ')' : '') . ', partout en France.',
    'canonical' => siteUrl('/naturopathes' . ($theme ? '/' . $theme : '')),
    // Une liste vide n'apporte rien à Google : la page reste visible mais n'est pas référencée.
    'noindex' => !$praticiens,
];
require __DIR__ . '/../includes/header.php';
?>
<section class="ask">
  <div class="wrap">
    <nav class="crumbs" aria-label="Fil d'Ariane"><a href="<?= h(siteUrl('/')) ?>">Accueil</a> › Naturopathes</nav>
    <h1><?= h($titre) ?></h1>
    <p class="lead">Des naturopathes qui consultent en visio, au cabinet ou les deux<?= rdvOuvert() ? ' : choisissez celui ou celle qui vous correspond et prenez rendez-vous sur sa page' : '' ?>.</p>
    <?php if (!rdvOuvert()): ?>
    <?= rdvBientot() ?>
    <p><a class="btn btn-primary" href="<?= h(siteUrl('/questions')) ?>">Voir les questions</a></p>
    <?php else: ?>
    <div class="chips" role="group" aria-label="Filtrer par thème">
      <a class="chip" <?= $theme ? '' : 'aria-current="page"' ?> href="<?= h(siteUrl('/naturopathes')) ?>" style="text-decoration:none">Tous</a>
      <?php foreach ($themes as $k => $label): ?>
        <a class="chip" <?= $theme === $k ? 'aria-current="page"' : '' ?> href="<?= h(siteUrl('/naturopathes/' . $k)) ?>" style="text-decoration:none"><?= h($label) ?></a>
      <?php endforeach; ?>
    </div>
    <?php if ($praticiens): ?>
      <div class="cards">
        <?php foreach ($praticiens as $p): ?><?= praticienCard($p) ?><?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="noresult" style="display:block">
        <strong>Aucun naturopathe n'est encore inscrit<?= $theme ? ' sur ce thème' : '' ?>.</strong>
        <p style="margin:.4em 0 0">Revenez très bientôt<?= $theme ? ', ou <a href="' . h(siteUrl('/naturopathes')) . '">voyez tous les naturopathes</a>' : '' ?>.</p>
      </div>
    <?php endif; ?>
    <?php endif; ?>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
