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
$relecteur = articleRelecteur($question['slug']);
if ($relecteur && $relecteur['relu_le'] > $maj) {
    $maj = $relecteur['relu_le'];
}
$long = !empty($question['sections']);
$description = $question['description'] ?? mb_strimwidth($answerText, 0, 155, '…', 'UTF-8');

// À lire aussi : liens choisis dans l'article, complétés par le même thème.
$related = [];
foreach ($question['liens'] ?? [] as $s) {
    if ($s !== $question['slug'] && ($q = siteQuestionBySlug($s))) {
        $related[$s] = $q;
    }
}
foreach (questionsDeCategorie($question['cat']) as $q) {
    if (count($related) >= 8) {
        break;
    }
    if ($q['slug'] !== $question['slug'] && !isset($related[$q['slug']])) {
        $related[$q['slug']] = $q;
    }
}

$faqLd = [['@type' => 'Question', 'name' => $question['q'],
           'acceptedAnswer' => ['@type' => 'Answer', 'text' => $answerText]]];
foreach ($question['faq'] ?? [] as $f) {
    $faqLd[] = ['@type' => 'Question', 'name' => $f['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => strip_tags($f['r'])]];
}
$ancre = fn(string $t): string => trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', strip_tags($t)) ?: '')), '-');

try {
    $themeKey = array_key_exists($question['cat'], siteThemes()) ? $question['cat'] : null;
    $praticiens = rdvOuvert() ? array_slice(getPraticiens($themeKey), 0, 3) : [];
} catch (Throwable $e) {
    $praticiens = [];
}

$meta = [
    'title' => ($question['title'] ?? $question['q']) . ' | NaturoVisio',
    'description' => $description,
    'canonical' => questionUrl($question['slug']),
    'og_type' => 'article',
    'jsonld' => [
        ['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $question['q'],
         'description' => $description, 'inLanguage' => 'fr-FR', 'wordCount' => questionNbMots($question),
         'dateModified' => $maj, 'author' => siteAuteurLd(), 'publisher' => siteOrganisationLd(),
         'image' => siteUrl('/assets/og-naturovisio.png?v=2'),
         'mainEntityOfPage' => questionUrl($question['slug']), 'articleSection' => $cat['label']],
        ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $faqLd],
        ...($relecteur ? [['@context' => 'https://schema.org', '@type' => 'WebPage', 'url' => questionUrl($question['slug']),
            'lastReviewed' => $relecteur['relu_le'],
            'reviewedBy' => ['@type' => 'Person', 'name' => $relecteur['nom_affiche'], 'jobTitle' => $relecteur['titre'] ?: 'Naturopathe',
                             'url' => praticienUrl($relecteur['slug'])]]] : []),
        ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Accueil', 'item' => siteUrl('/')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Questions', 'item' => siteUrl('/questions')],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $cat['label'], 'item' => categorieUrl($question['cat'])],
            ['@type' => 'ListItem', 'position' => 4, 'name' => $question['q']],
        ]],
    ],
];
require __DIR__ . '/../includes/header.php';
?>
<section>
  <div class="wrap article">
    <nav class="crumbs" aria-label="Fil d'Ariane"><a href="<?= h(siteUrl('/')) ?>">Accueil</a> › <a href="<?= h(siteUrl('/questions')) ?>">Questions</a> › <a href="<?= h(categorieUrl($question['cat'])) ?>"><?= h($cat['label']) ?></a></nav>
    <span class="eyebrow"><?= $cat['icon'] ?> <?= h($cat['label']) ?></span>
    <h1 style="font-size:clamp(1.8rem,4.5vw,2.6rem)"><?= h($question['q']) ?></h1>
    <p class="byline">Par <a href="<?= h(siteUrl('/a-propos')) ?>"><?= h(SITE_AUTEUR) ?></a><?php if ($relecteur): ?> · Relu par <a href="<?= h(praticienUrl($relecteur['slug'])) ?>"><?= h($relecteur['nom_affiche']) ?></a>, <?= h(mb_strtolower($relecteur['titre'] ?: 'Naturopathe', 'UTF-8')) ?><?php endif; ?> · Mis à jour le <time datetime="<?= h($maj) ?>"><?= h(dateFr($maj)) ?></time></p>
    <?php if ($long): ?>
    <div class="ans-court"><?php foreach ($question['r'] as $p): ?><p><?= $p /* contenu rédigé dans data/articles */ ?></p><?php endforeach; ?></div>
    <nav class="toc" aria-label="Sommaire"><strong>Sommaire</strong><ol>
      <?php foreach ($question['sections'] as $sec): ?><li><a href="#<?= h($ancre($sec['h'])) ?>"><?= h(strip_tags($sec['h'])) ?></a></li><?php endforeach; ?>
      <?php if (!empty($question['consulter'])): ?><li><a href="#quand-consulter">Quand consulter un médecin ?</a></li><?php endif; ?>
      <?php if (!empty($question['faq'])): ?><li><a href="#questions-frequentes">Questions fréquentes</a></li><?php endif; ?>
    </ol></nav>
    <?php foreach ($question['sections'] as $sec): ?>
    <div class="sect">
      <h2 id="<?= h($ancre($sec['h'])) ?>"><?= h(strip_tags($sec['h'])) ?></h2>
      <?php foreach ($sec['p'] ?? [] as $p): ?><p><?= $p ?></p><?php endforeach; ?>
      <?php if (!empty($sec['ul'])): ?><ul><?php foreach ($sec['ul'] as $li): ?><li><?= $li ?></li><?php endforeach; ?></ul><?php endif; ?>
      <?php foreach ($sec['p2'] ?? [] as $p): ?><p><?= $p ?></p><?php endforeach; ?>
    </div>
    <?php endforeach; ?>
    <?php if (!empty($question['consulter'])): ?>
    <div class="consulter">
      <h2 id="quand-consulter">Quand consulter un médecin ?</h2>
      <p style="margin:0">Consultez sans attendre si :</p>
      <ul><?php foreach ($question['consulter'] as $li): ?><li><?= $li ?></li><?php endforeach; ?></ul>
    </div>
    <?php endif; ?>
    <?php if (!empty($question['faq'])): ?>
    <div class="faq-art">
      <h2 id="questions-frequentes">Questions fréquentes</h2>
      <?php foreach ($question['faq'] as $f): ?>
      <details><summary><?= h(strip_tags($f['q'])) ?></summary><p><?= $f['r'] ?></p></details>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php else: ?>
    <div class="ans">
      <?php foreach ($question['r'] as $p): ?>
        <p><?= $p /* contenu rédigé dans data/questions.php */ ?></p>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <p class="warn">Ces informations ne remplacent pas un avis médical. Si vos symptômes sont intenses, inhabituels ou persistent, consultez votre médecin.</p>

    <div class="callout" id="liste-attente">
      <h2 style="font-size:1.5rem">En parler avec un naturopathe, en visio</h2>
      <p>Chaque situation est différente. En séance, on regarde votre quotidien en détail et vous repartez avec un programme d'hygiène vitale personnalisé.</p>
      <?php if (!rdvOuvert()): ?>
        <p><span class="soon-badge">Bientôt</span> La prise de rendez-vous en visio ouvre prochainement. Laissez votre e-mail : nous vous prévenons dès l'ouverture, une seule fois.</p>
        <?= listeAttenteForm($question['cat']) ?>
      <?php elseif ($praticiens): ?>
        <div class="cards" style="margin-top:1rem">
          <?php foreach ($praticiens as $p): ?><?= praticienCard($p) ?><?php endforeach; ?>
        </div>
      <?php else: ?>
        <a class="btn btn-primary" href="<?= h(siteUrl('/naturopathes')) ?>">Trouver un naturopathe</a>
      <?php endif; ?>
    </div>

    <?php if ($related): ?>
      <h2 style="font-size:1.4rem">À lire aussi</h2>
      <ul class="qlist">
        <?php foreach ($related as $q): ?>
          <li><a href="<?= h(questionUrl($q['slug'])) ?>"><?= h($q['q']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <p style="margin-top:1.6rem"><a href="<?= h(categorieUrl($question['cat'])) ?>">← <?= h($cat['label']) ?> : toutes les questions</a></p>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
