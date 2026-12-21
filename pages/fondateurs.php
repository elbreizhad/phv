<?php
/**
 * Invitation « naturopathe fondateur » : page à envoyer directement aux
 * naturopathes approchés (non référencée, absente du plan du site).
 * Les candidatures arrivent dans l'appli : Administration > Site public.
 */
$etat = '';
$erreur = '';
$v = ['prenom' => '', 'nom' => '', 'email' => '', 'telephone' => '', 'ville' => '', 'formation' => '', 'lien' => '', 'message' => ''];
$specChoisies = [];
$specialites = ['generaliste' => ['label' => 'Généraliste, un peu de tout']] + array_diff_key(siteCategories(), ['naturo' => 1]);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $clean = fn(string $k, int $max) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($_POST[$k] ?? ''))), 0, $max, 'UTF-8');
    foreach (['prenom' => 100, 'nom' => 100, 'email' => 255, 'telephone' => 30, 'ville' => 100, 'formation' => 255, 'lien' => 255] as $k => $max) {
        $v[$k] = $clean($k, $max);
    }
    $v['message'] = mb_substr(trim((string) ($_POST['message'] ?? '')), 0, 1000, 'UTF-8');
    $specChoisies = array_values(array_intersect(array_keys($specialites), (array) ($_POST['specialites'] ?? [])));

    if (($_POST['site_web'] ?? '') !== '' || !formJetonValide((string) ($_POST['jeton'] ?? ''))) {
        $etat = 'ok'; // robot : réponse normale, rien d'enregistré
    } elseif ($v['prenom'] === '' || $v['nom'] === '' || !filter_var($v['email'], FILTER_VALIDATE_EMAIL) || empty($_POST['ok_rgpd'])) {
        $erreur = 'Merci d\'indiquer vos prénom, nom, une adresse e-mail valide, et de cocher la case de consentement.';
    } else {
        try {
            $ip = ipHash();
            $n = db()->prepare('SELECT COUNT(*) FROM candidatures_fondateurs WHERE ip_hash = ? AND created_at > (NOW() - INTERVAL 1 HOUR)');
            $n->execute([$ip]);
            if ((int) $n->fetchColumn() < 5) {
                db()->prepare('INSERT INTO candidatures_fondateurs (prenom, nom, email, telephone, ville, specialites, formation, lien, message, ip_hash)
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$v['prenom'], $v['nom'], $v['email'], $v['telephone'] ?: null, $v['ville'] ?: null,
                               implode(',', $specChoisies) ?: null, $v['formation'] ?: null, $v['lien'] ?: null, $v['message'] ?: null, $ip]);
                // Prévenir l'équipe : sans les coordonnées, à consulter dans l'appli.
                if (defined('SITE_CONTACT') && filter_var(SITE_CONTACT, FILTER_VALIDATE_EMAIL)) {
                    @mail(SITE_CONTACT, '=?UTF-8?B?' . base64_encode('Nouvelle candidature naturopathe fondateur') . '?=',
                        "Une nouvelle candidature est arrivée.\n\nÀ consulter dans l'appli : Administration > Site public\n"
                        . SITE_APP_URL . "/index.php?page=admin-site\n\n-- \nNaturoVisio",
                        "From: " . SITE_MAIL_FROM . "\r\nContent-Type: text/plain; charset=UTF-8");
                }
            }
            $etat = 'ok';
        } catch (Throwable $e) {
            error_log('Candidature fondateur : ' . $e->getMessage());
            $erreur = 'L\'envoi n\'a pas abouti. Merci de réessayer, ou d\'écrire à ' . (defined('SITE_CONTACT') ? SITE_CONTACT : 'contact@naturovisio.fr') . '.';
        }
    }
}

$meta = [
    'title' => 'Devenir naturopathe fondateur | NaturoVisio',
    'description' => 'Rejoignez les 20 naturopathes fondateurs de NaturoVisio : appli offerte jusqu\'après l\'ouverture, tarif fondateur garanti, articles signés et fiche mise en avant.',
    'canonical' => siteUrl('/fondateurs'),
    'noindex' => true,
];
require __DIR__ . '/../includes/header.php';
?>
<section class="fd-hero">
  <div class="wrap fd-hero-in">
    <div>
      <span class="fd-tag">Invitation · 20 places</span>
      <h1>Devenez naturopathe fondateur de NaturoVisio</h1>
      <p class="fd-lead">Des personnes cherchent un naturopathe, vous consultez en visio : NaturoVisio fait le lien. Nous ouvrons avec un petit groupe de fondateurs, qui construisent le site avec nous et en profitent en premier.</p>
      <p class="fd-cta"><a class="btn fd-btn" href="#candidature">Je candidate</a><a class="fd-link" href="#demo">▶ Voir la démo</a><a class="fd-link" href="#echange">Voir l'offre</a></p>
    </div>
    <ul class="fd-keys">
      <li><b>0 €</b><span>jusqu'à l'ouverture des rendez-vous, puis encore 3 mois</span></li>
      <li><b>À vie</b><span>un tarif fondateur réduit, tant que vous restez abonné(e)</span></li>
      <li><b>Votre nom</b><span>sur les articles que vous relisez, avec un lien vers votre fiche</span></li>
    </ul>
  </div>
</section>

<section class="fd-plain fd-video-band" id="demo">
  <div class="wrap">
    <h2 class="fd-h2">L'appli en 2 minutes</h2>
    <p class="fd-sub">Dossier client, visio, programme d'hygiène de vie, bibliothèque IA : un tour rapide de ce que vous aurez entre les mains.</p>
    <figure class="fd-video">
      <video controls playsinline preload="none" width="1280" height="720" poster="/assets/video/naturovisio-demo.jpg">
        <source src="/assets/video/naturovisio-demo.mp4" type="video/mp4">
        <a href="/assets/video/naturovisio-demo.mp4">Voir la vidéo de démonstration</a>
      </video>
      <figcaption>Démonstration : personnes et données fictives.</figcaption>
    </figure>
  </div>
</section>

<section class="fd-band" id="echange">
  <div class="wrap">
    <h2 class="fd-h2">Un échange simple</h2>
    <p class="fd-sub">Vous nous aidez à rendre le site crédible ; le site vous amène des clients.</p>
    <div class="fd-deal">
      <div class="fd-card">
        <h3>Vous apportez</h3>
        <ol>
          <li><strong>Quelques relectures</strong> (environ 5 à 10 articles), sur les thèmes que vous connaissez le mieux.</li>
          <li><strong>Une fiche soignée</strong> : présentation, approche, formation.</li>
          <li><strong>Un lien vers votre fiche</strong> depuis votre site ou vos réseaux, et le partage des articles relus.</li>
        </ol>
      </div>
      <div class="fd-card fd-card-get">
        <h3>Vous recevez</h3>
        <ol>
          <li><strong>L'appli offerte</strong> jusqu'à l'ouverture des rendez-vous, puis encore 3 mois : rien à payer tant que le site ne vous envoie pas de clients.</li>
          <li><strong>Un tarif fondateur réduit</strong> sur la formule Pro (fiche publique et demandes de rendez-vous), garanti à vie.</li>
          <li><strong>« Relu par » votre nom</strong> sur les articles, avec un lien vers votre fiche.</li>
          <li><strong>Une fiche mise en avant</strong> dès l'ouverture, sur les thèmes que vous accompagnez.</li>
        </ol>
      </div>
    </div>
  </div>
</section>

<section class="fd-plain">
  <div class="wrap">
    <h2 class="fd-h2">Comment ça se passe</h2>
    <ol class="fd-steps">
      <li><b>Vous candidatez</b><span>Le formulaire en bas de page, en deux minutes.</span></li>
      <li><b>On fait connaissance</b><span>Un échange rapide pour vous présenter l'appli et l'offre.</span></li>
      <li><b>Vous démarrez</b><span>Accès offert, fiche à compléter, premières relectures.</span></li>
      <li><b>Ouverture</b><span>Les rendez-vous s'ouvrent, votre fiche est mise en avant.</span></li>
    </ol>
  </div>
</section>

<section class="fd-band">
  <div class="wrap">
    <h2 class="fd-h2">L'appli : tout votre cabinet en ligne</h2>
    <div class="fd-tools"><div class="fd-tool"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h10l6 6v10H4z"/><path d="M14 4v6h6"/><path d="M8 14h8M8 17h5"/></svg><h3>Dossiers et bilan de vitalité</h3><p>Anamnèse, questionnaire avant séance, suivi des mesures.</p></div><div class="fd-tool"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 3h14v18H5z"/><path d="M9 8h6M9 12h6M9 16h3"/></svg><h3>Programme d'hygiène de vie</h3><p>Un constructeur pour remettre un programme écrit, clair et à vos couleurs.</p></div><div class="fd-tool"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h6v15H4zM10 5h4v15h-4z"/><path d="M15 6l4-1 2 14-4 1z"/></svg><h3>Bibliothèque et assistant IA</h3><p>Plus de 100 fiches pathologies, matière médicale, interactions.</p></div><div class="fd-tool"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="6" width="13" height="12" rx="2"/><path d="M16 10l5-3v10l-5-3z"/></svg><h3>Visio intégrée</h3><p>Un lien dans le navigateur, sans compte ni logiciel pour le client.</p></div><div class="fd-tool"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg><h3>Agenda et demandes</h3><p>Vos rendez-vous et les demandes reçues depuis votre fiche.</p></div><div class="fd-tool"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/></svg><h3>Facturation</h3><p>Factures conformes et suivi des paiements.</p></div></div>
  </div>
</section>

<section class="fd-plain">
  <div class="wrap fd-two">
    <div>
      <h2 class="fd-h3">Généralistes bienvenus</h2>
      <p>Pas besoin d'être spécialisé : la plupart des naturopathes accompagnent un peu de tout, et c'est très bien. Indiquez simplement les thèmes qui vous parlent le plus, pour répartir les relectures et vous présenter aux bonnes personnes. Les 20 places sont limitées pour que chacun ait une vraie visibilité.</p>
    </div>
    <div>
      <h2 class="fd-h3">Notre ligne</h2>
      <p>Une naturopathie d'hygiène de vie, <strong>complémentaire du suivi médical</strong> : aucune promesse de guérison, aucun arrêt de traitement, des compléments proposés avec mesure. Les articles informent sans donner de protocole clé en main : l'accompagnement personnalisé reste le vôtre. Sans engagement ; le statut fondateur suppose de jouer le jeu.</p>
    </div>
  </div>
</section>

<section class="fd-form-band">
  <div class="wrap">
    <div class="fd-form" id="candidature">
      <h2 class="fd-h2">Proposer ma candidature</h2>
      <p class="fd-sub">Nous vous répondons par e-mail, rapidement.</p>
      <?php if ($etat === 'ok'): ?>
        <p class="attente-ok" role="status">Merci ! Votre candidature est bien arrivée. Nous revenons vers vous rapidement par e-mail.</p>
      <?php else: ?>
        <?php if ($erreur): ?><p class="attente-err" role="alert"><?= h($erreur) ?></p><?php endif; ?>
        <form method="post" action="<?= h(siteUrl('/fondateurs')) ?>#candidature" class="fform">
          <input type="hidden" name="jeton" value="<?= h(formJeton()) ?>">
          <div class="hp" aria-hidden="true"><label>Site web <input type="text" name="site_web" tabindex="-1" autocomplete="off"></label></div>
          <div class="fgrid">
            <label>Prénom *<input id="f-prenom" name="prenom" required autocomplete="given-name" value="<?= h($v['prenom']) ?>"></label>
            <label>Nom *<input id="f-nom" name="nom" required autocomplete="family-name" value="<?= h($v['nom']) ?>"></label>
            <label>E-mail *<input id="f-email" type="email" name="email" required autocomplete="email" value="<?= h($v['email']) ?>"></label>
            <label>Téléphone<input id="f-tel" type="tel" name="telephone" autocomplete="tel" value="<?= h($v['telephone']) ?>"></label>
            <label>Ville<input id="f-ville" name="ville" value="<?= h($v['ville']) ?>"></label>
            <label>École ou formation<input id="f-formation" name="formation" value="<?= h($v['formation']) ?>"></label>
          </div>
          <fieldset>
            <legend>Les thèmes qui vous parlent le plus <span class="opt">(facultatif, plusieurs choix possibles)</span></legend>
            <div class="chips-chk">
            <?php foreach ($specialites as $k => $c): ?>
              <label class="chk"><input type="checkbox" name="specialites[]" value="<?= h($k) ?>"<?= in_array($k, $specChoisies, true) ? ' checked' : '' ?>> <?= h($c['label']) ?></label>
            <?php endforeach; ?>
            </div>
          </fieldset>
          <label class="lien">Site, Instagram ou autre lien<input id="f-lien" name="lien" value="<?= h($v['lien']) ?>"></label>
          <label class="msg">Un mot sur vous et votre pratique<textarea id="f-message" name="message" rows="4"><?= h($v['message']) ?></textarea></label>
          <label class="attente-ok-rgpd"><input type="checkbox" name="ok_rgpd" value="1" required><span>J'accepte que NaturoVisio conserve ces informations pour étudier ma candidature et me recontacter (<a href="<?= h(siteUrl('/mentions-legales#candidatures')) ?>">confidentialité</a>).</span></label>
          <button class="btn btn-primary" type="submit">Envoyer ma candidature</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
