<?php
// Plan du site lisible (pour les visiteurs) ; la version pour Google est /sitemap.xml.
$meta = [
    'title' => 'Plan du site | NaturoVisio',
    'description' => 'Toutes les pages de NaturoVisio : les questions de naturopathie classées par thème (digestion, sommeil, stress, hormones, peau…) et les pages pratiques.',
    'canonical' => siteUrl('/plan-du-site'),
];
try {
    $praticiens = getPraticiens();
} catch (Throwable $e) {
    $praticiens = [];
}
require __DIR__ . '/../includes/header.php';
?>
<section>
  <div class="wrap plan">
    <nav class="crumbs" aria-label="Fil d'Ariane"><a href="<?= h(siteUrl('/')) ?>">Accueil</a> › Plan du site</nav>
    <h1>Plan du site</h1>

    <h2>Pages principales</h2>
    <ul>
      <li><a href="<?= h(siteUrl('/')) ?>">Accueil</a></li>
      <li><a href="<?= h(siteUrl('/questions')) ?>">Toutes les questions</a></li>
      <li><a href="<?= h(siteUrl('/naturopathes')) ?>"><?= rdvOuvert() ? 'Trouver un naturopathe' : 'Rendez-vous en visio (bientôt)' ?></a></li>
      <li><a href="<?= h(siteUrl('/praticiens')) ?>">Vous êtes naturopathe ?</a></li>
      <li><a href="<?= h(siteUrl('/a-propos')) ?>">Qui sommes-nous</a></li>
      <li><a href="<?= h(siteUrl('/mentions-legales')) ?>">Mentions légales</a></li>
      <li><a href="<?= h(siteUrl('/confidentialite-site')) ?>">Confidentialité du site</a></li>
      <li><a href="<?= h(siteUrl('/confidentialite')) ?>">Confidentialité de l'appli</a></li>
      <li><a href="<?= h(siteUrl('/conditions')) ?>">Conditions d'utilisation et de vente de l'appli</a></li>
      <li><a href="<?= h(siteUrl('/contrat-donnees')) ?>">Contrat sur les données des clients</a></li>
    </ul>

    <?php foreach (siteCategories() as $k => $c): $qs = questionsDeCategorie($k); if (!$qs) continue; ?>
    <h2><span aria-hidden="true"><?= $c['icon'] ?></span> <a href="<?= h(categorieUrl($k)) ?>"><?= h($c['label']) ?></a></h2>
    <ul>
      <?php foreach ($qs as $q): ?><li><a href="<?= h(questionUrl($q['slug'])) ?>"><?= h($q['q']) ?></a></li><?php endforeach; ?>
    </ul>
    <?php endforeach; ?>

    <?php if ($praticiens): ?>
    <h2>Les naturopathes</h2>
    <ul>
      <?php foreach ($praticiens as $p): ?><li><a href="<?= h(praticienUrl($p['slug'])) ?>"><?= h($p['nom_affiche']) ?></a></li><?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
