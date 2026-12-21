<?php
/** @var string $slug */
$question = siteQuestionBySlug($slug);
if (!$question) {
    notFound();
}
$cats = siteCategories();
$cat = $cats[$question['cat']];
$answerText = strip_tags(implode(' ', $question['r']));
$maj = questionMaj($question);

$related = array_values(array_filter(siteQuestions(), fn($q) => $q['cat'] === $question['cat'] && $q['slug'] !== $question['slug']));

try {
    $themeKey = array_key_exists($question['cat'], siteThemes()) ? $question['cat'] : null;
    $praticiens = rdvOuvert() ? array_slice(getPraticiens($themeKey), 0, 3) : [];
} catch (Throwable $e) {
    $praticiens = [];
}

$meta = [
    'title' => $question['q'] . ' | NaturoVisio',
    'description' => mb_strimwidth($answerText, 0, 155, '…', 'UTF-8'),
    'canonical' => questionUrl($question['slug']),
    'og_type' => 'article',
    'jsonld' => [
        ['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $question['q'],
         'description' => mb_strimwidth($answerText, 0, 155, '…', 'UTF-8'), 'inLanguage' => 'fr-FR',
         'dateModified' => $maj, 'author' => siteAuteurLd(), 'publisher' => siteOrganisationLd(),
         'image' => siteUrl('/assets/og-naturovisio.png'),
         'mainEntityOfPage' => questionUrl($question['slug']), 'articleSection' => $cat['label']],
        ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => [[
            '@type' => 'Question', 'name' => $question['q'],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $answerText],
        ]]],
        ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Accueil', 'item' => siteUrl('/')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Questions', 'item' => siteUrl('/questions')],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $question['q']],
        ]],
    ],
];
require __DIR__ . '/../includes/header.php';
?>
<section>
  <div class="wrap article">
    <nav class="crumbs" aria-label="Fil d'Ariane"><a href="<?= h(siteUrl('/')) ?>">Accueil</a> › <a href="<?= h(siteUrl('/questions')) ?>">Questions</a> › <?= h($cat['label']) ?></nav>
    <span class="eyebrow"><?= $cat['icon'] ?> <?= h($cat['label']) ?></span>
    <h1 style="font-size:clamp(1.8rem,4.5vw,2.6rem)"><?= h($question['q']) ?></h1>
    <p class="byline">Par <a href="<?= h(siteUrl('/a-propos')) ?>"><?= h(SITE_AUTEUR) ?></a> · Mis à jour le <time datetime="<?= h($maj) ?>"><?= h(dateFr($maj)) ?></time></p>
    <div class="ans">
      <?php foreach ($question['r'] as $p): ?>
        <p><?= $p /* contenu rédigé dans data/questions.php */ ?></p>
      <?php endforeach; ?>
    </div>
    <p class="warn">Ces informations ne remplacent pas un avis médical. Si vos symptômes sont intenses, inhabituels ou persistent, consultez votre médecin.</p>

    <div class="callout">
      <h2 style="font-size:1.5rem">En parler avec un naturopathe, en visio</h2>
      <p>Chaque situation est différente. En séance, on regarde votre quotidien en détail et vous repartez avec un programme d'hygiène de vie personnalisé.</p>
      <?php if (!rdvOuvert()): ?>
        <p style="margin:0"><span class="soon-badge">Bientôt</span> La prise de rendez-vous en visio ouvre prochainement.</p>
      <?php elseif ($praticiens): ?>
        <div class="cards" style="margin-top:1rem">
          <?php foreach ($praticiens as $p): ?><?= praticienCard($p) ?><?php endforeach; ?>
        </div>
      <?php else: ?>
        <a class="btn btn-primary" href="<?= h(siteUrl('/naturopathes')) ?>">Trouver un naturopathe</a>
      <?php endif; ?>
    </div>

    <?php if ($related): ?>
      <h2 style="font-size:1.4rem">Questions proches</h2>
      <ul class="qlist">
        <?php foreach ($related as $q): ?>
          <li><a href="<?= h(questionUrl($q['slug'])) ?>"><?= h($q['q']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <p style="margin-top:1.6rem"><a href="<?= h(siteUrl('/questions')) ?>">← Toutes les questions</a></p>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
