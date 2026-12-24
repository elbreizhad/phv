<?php
$formules = [
    [
        'nom' => 'Essentiel', 'prix' => 19, 'annuel' => 190, 'pour' => 'Pour démarrer et tout centraliser',
        'inclus' => [
            'Dossiers clients et anamnèse',
            'Consultation guidée, fiches pathologies',
            'PHV en PDF avec vos produits, photos et liens',
            'Catalogue officiel de 137 000 compléments, avec alertes pour le client',
            'Questionnaires avant séance, suivis J+7 et J+21',
            'Programme partagé avec le client',
            'Agenda et factures',
        ],
    ],
    [
        'nom' => 'Pro', 'prix' => 35, 'annuel' => 350, 'pour' => 'Pour consulter à distance et gagner du temps', 'feat' => true,
        'inclus' => [
            'Tout Essentiel',
            'Visio intégrée, illimitée, sans compte pour le client',
            'Votre page praticien sur naturovisio.fr',
            rdvOuvert() ? 'Réservation en ligne : le client choisit son créneau' : 'Réservation en ligne sur votre page (bientôt)',
            'Transcription de la séance par un service français (Mistral), avec l\'accord du client',
            'Brouillon du PHV rédigé par l\'IA, que vous corrigez et validez',
            'Bibliothèque reliée : vérification du PHV selon le profil du client',
            'Assistant de la bibliothèque et import de vos fiches depuis un PDF',
            '100 crédits IA inclus par mois',
            'Idées de produits pour le client, d\'après la séance',
        ],
    ],
    [
        'nom' => 'Premium', 'prix' => 59, 'annuel' => 590, 'pour' => 'L\'assistant complet, pendant toute la séance',
        'inclus' => [
            'Tout Pro',
            'Questions suggérées pendant la séance',
            'Relecture de la transcription et synthèse de la séance précédente',
            'Produits suggérés par l\'IA, avec la raison de chaque choix',
            '300 crédits IA inclus par mois',
        ],
    ],
];

$faq = [
    ['Mon client doit-il créer un compte ou installer une application ?',
        "Non. Vous lui envoyez un lien : il l'ouvre dans son navigateur (téléphone, tablette ou ordinateur), donne son accord et entre en salle d'attente. Vous le faites entrer quand vous êtes prête."],
    ['Est-ce que l\'IA fait le travail à ma place ?',
        "Non. L'IA propose des questions et un brouillon de PHV à partir de vos notes. Elle ne pose aucun diagnostic. Vous relisez, corrigez et validez tout ce qui part chez le client."],
    ['Que deviennent l\'audio et les données de santé ?',
        "La transcription n'a lieu qu'avec l'accord du client. L'audio n'est pas conservé : seul le texte rejoint vos notes. Les textes envoyés à l'IA sont pseudonymisés : le nom, le prénom, l'e-mail et le téléphone du client en sont retirés (évitez d'y écrire le nom d'un proche) ; l'IA qui rédige est celle d'Anthropic, une société américaine. Le détail est dans notre page Confidentialité."],
    ['Comment fonctionnent les crédits IA ?',
        "Chaque action a un prix fixe, affiché avant de cliquer : une séance avec l'IA coûte 10 crédits, une seule fois par consultation (transcription, questions et brouillon compris) ; une question à la bibliothèque 1 crédit ; un PHV préparé depuis vos notes 3 crédits ; un import de PDF 1 crédit pour 2 pages. Les crédits de votre formule repartent chaque mois ; au-delà, vous en ajoutez à l'unité ou par pack, ou vous continuez sans IA."],
    ['Puis-je changer de formule ou arrêter ?',
        "Oui, à tout moment depuis votre espace. Sans engagement en mensuel ; l'annuel vous offre deux mois."],
    ['Puis-je essayer avant de payer ?',
        "Oui : 30 jours d'essai gratuit, avec toutes les fonctions de la formule choisie. Créez votre compte en ligne, l'essai commence tout de suite. Et si vous arrêtez, vos dossiers et vos factures restent consultables et exportables."],
];

$ldFaq = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => [
    '@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q[1]],
], $faq)];
$ldOffres = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => 'NaturoVisio pour les naturopathes',
    'description' => 'Logiciel de consultation, visio et programmes d\'hygiène vitale pour naturopathes.',
    'offers' => array_map(fn($f) => ['@type' => 'Offer', 'name' => $f['nom'], 'price' => $f['prix'], 'priceCurrency' => 'EUR'], $formules)];

$meta = [
    'title' => 'Naturopathes : logiciel cabinet et visio, PHV et IA | NaturoVisio',
    'description' => "Consultation guidée au cabinet ou en visio, transcription par Mistral, PHV en PDF et brouillon par IA. Formules à partir de 19 € par mois, 30 jours d'essai.",
    'canonical' => siteUrl('/praticiens'),
    'jsonld' => [$ldFaq, $ldOffres],
];
// Création du compte en ligne (si les inscriptions sont fermées, la page invite à écrire)
$inscription = rtrim(SITE_APP_URL, '/') . '/index.php?page=inscription';
$contact = $inscription;
require __DIR__ . '/../includes/header.php';
?>
<section class="hero">
  <div class="wrap">
    <div>
      <span class="eyebrow">Vous êtes naturopathe</span>
      <h1>Au cabinet ou en visio, <em>rédigez vos PHV deux fois plus vite</em></h1>
      <p class="lead">NaturoVisio réunit tout votre cabinet : la page qui vous fait trouver, la consultation guidée au cabinet ou en visio, le programme d'hygiène vitale et le suivi. Avec, si vous le souhaitez, une IA qui prend les notes et prépare le brouillon.</p>
      <div class="actions">
        <a class="btn btn-primary" href="<?= h($contact) ?>" rel="nofollow">Essayer 30 jours gratuitement</a>
        <a class="btn btn-ghost" href="#formules">Voir les formules</a>
      </div>
      <ul class="reassure">
        <li>Sans engagement</li>
        <li>Rien à installer</li>
        <li>Vous validez tout</li>
      </ul>
    </div>
    <svg viewBox="0 0 440 340" role="img" aria-label="Une séance en visio avec les notes prises automatiquement">
      <rect x="10" y="20" width="420" height="300" rx="22" fill="var(--surface)" stroke="var(--line)" stroke-width="2"/>
      <rect x="30" y="44" width="220" height="150" rx="14" fill="var(--sage-tint)"/>
      <circle cx="140" cy="104" r="26" fill="var(--sage)" opacity=".55"/>
      <path d="M96 176c8-28 26-40 44-40s36 12 44 40" fill="var(--sage)" opacity=".55"/>
      <rect x="190" y="150" width="48" height="34" rx="8" fill="var(--clay-tint)" stroke="var(--clay)" stroke-width="1.5"/>
      <rect x="268" y="44" width="144" height="12" rx="6" fill="var(--clay)" opacity=".8"/>
      <rect x="268" y="70" width="130" height="9" rx="4.5" fill="var(--line)"/>
      <rect x="268" y="88" width="104" height="9" rx="4.5" fill="var(--line)"/>
      <rect x="268" y="112" width="144" height="12" rx="6" fill="var(--sage)" opacity=".8"/>
      <rect x="268" y="138" width="120" height="9" rx="4.5" fill="var(--line)"/>
      <rect x="268" y="156" width="136" height="9" rx="4.5" fill="var(--line)"/>
      <rect x="268" y="174" width="90" height="9" rx="4.5" fill="var(--line)"/>
      <rect x="30" y="214" width="382" height="86" rx="14" fill="var(--bg-alt)"/>
      <text x="48" y="242" font-family="Fraunces,Georgia,serif" font-size="15" font-weight="600" fill="var(--sage-deep)">Brouillon du PHV</text>
      <rect x="48" y="256" width="300" height="9" rx="4.5" fill="var(--line)"/>
      <rect x="48" y="274" width="240" height="9" rx="4.5" fill="var(--line)"/>
      <rect x="340" y="262" width="58" height="26" rx="13" fill="var(--sage)"/>
      <text x="369" y="280" text-anchor="middle" font-family="Source Sans 3,sans-serif" font-size="12" font-weight="600" fill="var(--on-accent)">Valider</text>
    </svg>
  </div>
</section>

<section class="ask" id="fonctionnement">
  <div class="wrap">
    <span class="eyebrow">Comment ça marche</span>
    <h2>Une séance, du premier contact au suivi</h2>
    <ol class="steps steps-6">
      <li><h3>On vous trouve</h3><p>Votre page sur naturovisio.fr répond aux questions que les gens tapent dans Google. <?= rdvOuvert() ? 'Ils y choisissent un créneau, ou vous envoient une demande.' : 'Bientôt, ils pourront y choisir un créneau.' ?></p></li>
      <li><h3>Questionnaire avant</h3><p>Le client reçoit un court questionnaire par e-mail dans les jours qui précèdent. Vous arrivez en séance en connaissant déjà son contexte.</p></li>
      <li><h3>Au cabinet ou en visio</h3><p>Au cabinet, l'écran de consultation sur votre bureau. En visio, il ouvre un lien, sans compte ni mot de passe.</p></li>
      <li><h3>Les notes se prennent seules</h3><p>Avec son accord, la séance est transcrite par Mistral, au cabinet comme en visio, en distinguant votre voix de la sienne. Les repères, les alertes et les fiches restent sous vos yeux.</p></li>
      <li><h3>Le PHV en quelques minutes</h3><p>Vous partez du brouillon (ou d'une page blanche), ajoutez vos produits, et générez un PDF soigné que le client retrouve en ligne.</p></li>
      <li><h3>Le suivi à J+7 et J+21</h3><p>Les questionnaires de suivi partent tout seuls. Vous voyez ce qui marche et ce qui coince avant la séance suivante.</p></li>
    </ol>
  </div>
</section>

<section class="phv">
  <div class="wrap" style="display:block">
    <span class="eyebrow">Ce que vous avez dans votre espace</span>
    <h2>Tout votre cabinet, au même endroit</h2>
    <div class="cards">
      <div class="card"><h3>Consultation guidée</h3><p class="meta">Un écran en trois colonnes : notes, repères de l'anamnèse, fiches. Les cinq temps de la séance, le chrono et la jauge vous aident à tenir le cadre.</p></div>
      <div class="card"><h3>Séance au cabinet transcrite</h3><p class="meta">Le micro de votre ordinateur ou tablette capte la séance ; Mistral (Voxtral) la transcrit et chaque phrase est attribuée à vous ou au client. L'audio n'est pas conservé.</p></div>
      <div class="card"><h3>Visio intégrée</h3><p class="meta">Liaison directe entre vous et le client, salle d'attente, partage d'une fiche à l'écran. Fonctionne sur téléphone, tablette et ordinateur.</p></div>
      <div class="card"><h3>Interactions plantes / médicaments</h3><p class="meta">Une alerte s'affiche si le client prend un traitement qui demande de la prudence avec une plante ou un complément proposé.</p></div>
      <div class="card"><h3>PHV professionnel</h3><p class="meta">Alimentation, activité, sommeil, gestion du stress, compléments : un programme clair, en PDF, avec vos produits, photos et liens.</p></div>
      <div class="card"><h3>Catalogue de vos produits</h3><p class="meta">Vos laboratoires et références habituels, prêts à glisser dans le programme en un clic.</p></div>
      <div class="card"><h3>Agenda et factures</h3><p class="meta">Les rendez-vous, les factures numérotées et vos statistiques d'activité, sans autre logiciel.</p></div>
    </div>
  </div>
</section>

<section id="formules">
  <div class="wrap">
    <span class="eyebrow">Formules</span>
    <h2>Choisissez selon votre façon de consulter</h2>
    <p class="lead">30 jours d'essai gratuit, avec toutes les fonctions de la formule choisie. Sans engagement en mensuel ; l'annuel vous offre deux mois.</p>
    <div class="offers offers-3">
      <?php foreach ($formules as $f): ?>
      <div class="offer<?= !empty($f['feat']) ? ' feat' : '' ?>">
        <?php if (!empty($f['feat'])): ?><span class="badge">La plus choisie</span><?php endif; ?>
        <h3><?= h($f['nom']) ?></h3>
        <span class="dur"><?= h($f['pour']) ?></span>
        <div class="price"><?= (int)$f['prix'] ?> €<small> / mois</small></div>
        <span class="hint">ou <?= (int)$f['annuel'] ?> € par an</span>
        <ul>
          <?php foreach ($f['inclus'] as $i): ?><li><?= h($i) ?></li><?php endforeach; ?>
        </ul>
        <a class="btn <?= !empty($f['feat']) ? 'btn-primary' : 'btn-ghost' ?>" href="<?= h($inscription . '&formule=' . rawurlencode(mb_strtolower($f['nom']))) ?>" rel="nofollow">Essayer <?= h($f['nom']) ?></a>
      </div>
      <?php endforeach; ?>
    </div>
    <p class="note">Pro et Premium : l'IA se paie en crédits, au prix affiché avant chaque action. Une séance avec l'IA coûte 10 crédits, une seule fois par consultation, quel que soit le nombre d'appels : 100 crédits valent donc 10 séances, 300 crédits 30 séances. Au-delà : crédits supplémentaires à l'unité ou par pack, qui n'expirent pas. TVA non applicable, art. 293 B du CGI. <a href="<?= h(siteUrl('/conditions')) ?>">Conditions</a>.</p>

    <div class="table-scroll">
      <table class="compare">
        <caption>Comparer les formules</caption>
        <thead><tr><th scope="col">Fonction</th><th scope="col">Essentiel</th><th scope="col">Pro</th><th scope="col">Premium</th></tr></thead>
        <tbody>
          <?php
          $lignes = [
              ['Dossiers clients, anamnèse, fiches pathologies', 1, 1, 1],
              ['Consultation guidée et alertes plantes / médicaments', 1, 1, 1],
              ['PHV en PDF, catalogue produits', 1, 1, 1],
              ['Catalogue officiel des compléments et alertes client', 1, 1, 1],
              ['Questionnaires avant séance, J+7, J+21', 1, 1, 1],
              ['Agenda, factures, statistiques', 1, 1, 1],
              ['Visio intégrée illimitée', 0, 1, 1],
              [rdvOuvert() ? 'Page praticien et réservation en ligne' : 'Page praticien (réservation en ligne : bientôt)', 0, 1, 1],
              ['Idées de produits pour le client', 0, 1, 1],
              ['Transcription de la séance (Mistral, société française)', 0, 1, 1],
              ['Bibliothèque reliée et envoi au PHV en cours', 1, 1, 1],
              ['Vérification du PHV selon le profil du client', 0, 1, 1],
              ['Brouillon du PHV par l\'IA', 0, 1, 1],
              ['Assistant de la bibliothèque, import de fiches PDF', 0, 1, 1],
              ['Crédits IA inclus', 0, '100 / mois', '300 / mois'],
              ['Questions suggérées pendant la séance', 0, 0, 1],
              ['Relecture et synthèse de la séance précédente', 0, 0, 1],
              ['Produits suggérés par l\'IA', 0, 0, 1],
          ];
          foreach ($lignes as $l): ?>
          <tr><th scope="row"><?= h($l[0]) ?></th>
            <?php for ($i = 1; $i <= 3; $i++): ?><td><?= is_string($l[$i]) ? h($l[$i]) : ($l[$i] ? '<span class="oui" aria-label="inclus">✓</span>' : '<span class="non" aria-label="non inclus">–</span>') ?></td><?php endfor; ?>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<section style="padding-top:0">
  <div class="wrap">
    <div class="frame">
      <div>
        <h3>L'IA, à votre service</h3>
        <ul>
          <li>Elle propose, vous décidez : rien ne part sans votre validation.</li>
          <li>Elle ne pose aucun diagnostic et ne remplace pas un avis médical.</li>
          <li>Elle s'appuie sur vos notes, vos fiches et vos produits.</li>
        </ul>
      </div>
      <div>
        <h3>Les données de vos clients</h3>
        <ul>
          <li>Transcription seulement avec l'accord du client, donné à chaque séance.</li>
          <li>L'audio n'est pas conservé : seul le texte rejoint vos notes.</li>
          <li>Textes pseudonymisés avant l'IA (Anthropic, États-Unis) : nom, prénom, e-mail et téléphone du client retirés.</li>
          <li>Vos données restent à vous : export complet à tout moment. <a href="<?= h(siteUrl('/contrat-donnees')) ?>">Notre contrat</a>.</li>
        </ul>
      </div>
    </div>
  </div>
</section>

<section class="ask" id="faq">
  <div class="wrap"><div class="article">
    <span class="eyebrow">Questions fréquentes</span>
    <h2>Avant de vous lancer</h2>
    <?php foreach ($faq as $q): ?>
    <details><summary><?= h($q[0]) ?></summary><div class="ans"><p><?= h($q[1]) ?></p></div></details>
    <?php endforeach; ?>
  </div></div>
</section>

<section>
  <div class="wrap">
    <div class="callout">
      <h2>Envie d'essayer ?</h2>
      <p>Créez votre compte en ligne : 30 jours pour essayer la formule de votre choix.</p>
      <div class="hero-actions">
        <a class="btn btn-primary" href="<?= h($contact) ?>" rel="nofollow">Créer mon compte</a>
        <a class="btn btn-ghost" href="<?= h(SITE_APP_URL) ?>" rel="nofollow">J'ai déjà un compte</a>
      </div>
      <p class="hint" style="margin-top:1rem">Contact : <?= h(SITE_CONTACT) ?></p>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
