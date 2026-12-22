<?php
/** @var string $categorie */
$cats = siteCategories();
if (!isset($cats[$categorie])) {
    notFound();
}
$cat = $cats[$categorie];
$questions = questionsDeCategorie($categorie);
usort($questions, fn($a, $b) => (int) empty($a['sections']) <=> (int) empty($b['sections']));

$liste = [];
foreach ($questions as $i => $q) {
    $liste[] = ['@type' => 'ListItem', 'position' => $i + 1, 'url' => questionUrl($q['slug']), 'name' => $q['q']];
}
$meta = [
    'title' => $cat['label'] . ' : questions et réponses en naturopathie | NaturoVisio',
    'description' => mb_strimwidth($cat['intro'] ?? '', 0, 158, '…', 'UTF-8'),
    'canonical' => categorieUrl($categorie),
    'noindex' => !$questions,
    'jsonld' => [
        ['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => $cat['label'],
         'description' => $cat['intro'] ?? '', 'url' => categorieUrl($categorie), 'inLanguage' => 'fr-FR',
         'publisher' => siteOrganisationLd(),
         'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => $liste]],
        ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Accueil', 'item' => siteUrl('/')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Questions', 'item' => siteUrl('/questions')],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $cat['label']],
        ]],
    ],
];
require __DIR__ . '/../includes/header.php';
?>
<section class="ask">
  <div class="wrap">
    <nav class="crumbs" aria-label="Fil d'Ariane"><a href="<?= h(siteUrl('/')) ?>">Accueil</a> › <a href="<?= h(siteUrl('/questions')) ?>">Questions</a> › <?= h($cat['label']) ?></nav>
    <span class="eyebrow"><?= $cat['icon'] ?> Naturopathie</span>
    <h1><?= h($cat['label']) ?></h1>
    <p class="lead"><?= h($cat['intro'] ?? '') ?></p>
    <ul class="qlist" style="margin-top:1.4rem">
      <?php foreach ($questions as $q): ?>
      <li><a href="<?= h(questionUrl($q['slug'])) ?>"><?= h($q['q']) ?><span class="qex"><?= h(mb_strimwidth(strip_tags(implode(' ', $q['r'])), 0, 170, '…', 'UTF-8')) ?></span></a></li>
      <?php endforeach; ?>
    </ul>
    <p class="warn" style="margin-top:1.6rem">Ces informations ne remplacent pas un avis médical. La naturopathie accompagne, en complément du suivi par votre médecin.</p>
    <h2 style="font-size:1.3rem;margin-top:2rem">Autres thèmes</h2>
    <p class="theme-links"><?php foreach ($cats as $k => $c): if ($k === $categorie) continue; ?><a href="<?= h(categorieUrl($k)) ?>"><?= $c['icon'] ?> <?= h($c['label']) ?></a><?php endforeach; ?></p>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
