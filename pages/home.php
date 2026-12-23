<?php
$questions = siteToutesQuestions();
try {
    $praticiens = rdvOuvert() ? array_slice(getPraticiens(), 0, 6) : [];
} catch (Throwable $e) {
    $praticiens = [];
}

$meta = [
    'title' => 'Naturopathe en visio : vos questions, des réponses | NaturoVisio',
    'description' => "Ballonnements, fatigue, sommeil, stress, ménopause, peau : les réponses d'une approche naturopathique, et une consultation en visio avec un naturopathe certifié, partout en France.",
    'canonical' => siteUrl('/'),
    'jsonld' => [
        ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => 'NaturoVisio', 'url' => siteUrl('/'), 'inLanguage' => 'fr-FR'],
        ['@context' => 'https://schema.org'] + siteOrganisationLd() + ['description' => 'Plateforme de consultations de naturopathie en visio.'],
    ],
];
require __DIR__ . '/../includes/header.php';
?>
<section class="hero">
  <div class="wrap">
    <div>
      <span class="eyebrow">Naturopathie · consultations en visio</span>
      <h1>Naturopathe en visio : ballonnements, fatigue, stress, sommeil… <em>et si on en parlait ?</em></h1>
      <p class="lead">Trouvez des réponses à vos questions d'hygiène de vie, puis échangez en visio avec un naturopathe certifié, depuis chez vous, partout en France.</p>
      <div class="actions">
        <?php if (rdvOuvert()): ?>
        <a class="btn btn-primary" href="<?= h(siteUrl('/naturopathes')) ?>">Trouver un naturopathe</a>
        <a class="btn btn-ghost" href="#questions">Trouver ma question</a>
        <?php else: ?>
        <a class="btn btn-primary" href="#questions">Trouver ma question</a>
        <a class="btn btn-soon" href="#liste-attente"><b>Bientôt</b> être prévenu(e) de l'ouverture</a>
        <?php endif; ?>
      </div>
      <ul class="reassure">
        <li>Sans déplacement</li>
        <li>Programme personnalisé écrit</li>
        <li>En complément de votre suivi médical</li>
      </ul>
    </div>
    <svg viewBox="0 0 440 400" role="img" aria-label="Illustration : une consultation en visio entourée de feuillages">
      <circle cx="220" cy="200" r="180" fill="var(--sage-tint)"/>
      <path d="M60 300c10-70 60-110 120-110-20 60-60 100-120 110z" fill="var(--sage)" opacity=".55"/>
      <path d="M380 110c-60-10-110 20-130 70 60 5 105-20 130-70z" fill="var(--sage)" opacity=".7"/>
      <path d="M350 330c-20-50-65-70-110-60 25 45 65 65 110 60z" fill="var(--clay)" opacity=".55"/>
      <rect x="110" y="110" width="220" height="150" rx="14" fill="var(--surface)" stroke="var(--ink)" stroke-width="3"/>
      <rect x="124" y="124" width="192" height="108" rx="8" fill="var(--bg-alt)"/>
      <circle cx="220" cy="166" r="22" fill="var(--clay)" opacity=".85"/>
      <path d="M180 232c4-26 20-38 40-38s36 12 40 38z" fill="var(--sage)"/>
      <rect x="276" y="196" width="32" height="28" rx="6" fill="var(--sage-tint)" stroke="var(--sage)" stroke-width="2"/>
      <circle cx="292" cy="207" r="5" fill="var(--sage)"/>
      <path d="M190 260h60l10 30h-80z" fill="var(--ink)" opacity=".85"/>
      <rect x="160" y="288" width="120" height="8" rx="4" fill="var(--ink)" opacity=".85"/>
    </svg>
  </div>
</section>

<section class="ask" id="questions">
  <div class="wrap">
    <span class="eyebrow">Les questions qu'on nous pose</span>
    <h2>Quelle question vous amène ?</h2>
    <p class="lead">Tapez un mot (« ventre », « sommeil », « ménopause »…) ou choisissez un thème.</p>
    <?= questionsFilters() ?>
    <?= questionsList($questions, 4) ?>
    <div class="noresult" id="noresult">
      <strong>Votre question n'est pas dans la liste ?</strong>
      <p style="margin:.4em 0 0">Chaque situation est unique : <?= rdvOuvert() ? '<a href="' . h(siteUrl('/naturopathes')) . '">posez-la directement à un naturopathe</a>' : 'bientôt, vous pourrez la poser directement à un naturopathe en visio' ?>.</p>
    </div>
  </div>
</section>

<section id="visio">
  <div class="wrap">
    <span class="eyebrow">Comment ça se passe</span>
    <h2>Une séance en visio, en 4 étapes</h2>
    <p class="lead">Un ordinateur, une tablette ou un téléphone avec une connexion internet suffit.</p>
    <?php if (!rdvOuvert()): ?><?= rdvBientot() ?><?php endif; ?>
    <ol class="steps">
      <li><h3>Vous choisissez</h3><p>Un naturopathe, le type de séance et vos disponibilités.</p></li>
      <li><h3>Vous recevez le lien</h3><p>Le naturopathe confirme le créneau et vous envoie un lien de visio, sans logiciel à installer.</p></li>
      <li><h3>On échange</h3><p>Votre histoire, votre quotidien, vos objectifs. On prend le temps : c'est le cœur du travail.</p></li>
      <li><h3>Vous repartez avec un plan</h3><p>Un programme d'hygiène vitale personnalisé et écrit, qui sert de base aux suivis.</p></li>
    </ol>
  </div>
</section>

<?php if ($praticiens): ?>
<section class="phv">
  <div class="wrap" style="display:block">
    <span class="eyebrow">Ils consultent en visio ou au cabinet</span>
    <h2>Nos naturopathes</h2>
    <div class="cards">
      <?php foreach ($praticiens as $p): ?><?= praticienCard($p) ?><?php endforeach; ?>
    </div>
    <p style="margin-top:1.6rem"><a class="btn btn-ghost" href="<?= h(siteUrl('/naturopathes')) ?>">Voir tous les naturopathes</a></p>
  </div>
</section>
<?php endif; ?>

<section>
  <div class="wrap">
    <div class="frame">
      <div>
        <h3>Ce que fait un naturopathe</h3>
        <ul>
          <li>Écouter votre histoire et votre quotidien</li>
          <li>Proposer des changements d'hygiène de vie progressifs</li>
          <li>Vous accompagner dans la durée, en complément de vos soignants</li>
        </ul>
      </div>
      <div>
        <h3>Ce qu'il ne fait pas</h3>
        <ul>
          <li>Poser un diagnostic ou promettre une guérison</li>
          <li>Modifier ou arrêter un traitement médical</li>
          <li>Remplacer une consultation chez votre médecin</li>
        </ul>
      </div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
