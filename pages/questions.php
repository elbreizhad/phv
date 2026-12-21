<?php
$questions = siteQuestions();
$faq = [];
foreach ($questions as $q) {
    $faq[] = ['@type' => 'Question', 'name' => $q['q'],
              'acceptedAnswer' => ['@type' => 'Answer', 'text' => strip_tags(implode(' ', $q['r']))]];
}
$meta = [
    'title' => 'Questions fréquentes en naturopathie : digestion, fatigue, stress | NaturoVisio',
    'description' => 'Ventre gonflé, réveils nocturnes, fatigue, ménopause, peau, immunité : les questions les plus fréquentes, et ce que la naturopathie peut apporter en complément du suivi médical.',
    'canonical' => siteUrl('/questions'),
    'jsonld' => [['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $faq]],
];
require __DIR__ . '/../includes/header.php';
?>
<section class="ask">
  <div class="wrap">
    <nav class="crumbs" aria-label="Fil d'Ariane"><a href="<?= h(siteUrl('/')) ?>">Accueil</a> › Questions</nav>
    <h1>Vos questions sur la naturopathie</h1>
    <p class="lead">Chaque réponse est un premier éclairage. La consultation sert à l'adapter à votre situation.</p>
    <?= questionsFilters() ?>
    <?= questionsList($questions) ?>
    <div class="noresult" id="noresult">
      <strong>Votre question n'est pas dans la liste ?</strong>
      <p style="margin:.4em 0 0"><?= rdvOuvert() ? '<a href="' . h(siteUrl('/naturopathes')) . '">Posez-la directement à un naturopathe en visio</a>' : 'Bientôt, vous pourrez la poser directement à un naturopathe en visio' ?>.</p>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
