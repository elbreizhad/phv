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
<section class="ask">
  <div class="wrap article" style="max-width:820px">
    <span class="eyebrow">Invitation · naturopathes</span>
    <h1>Devenez naturopathe fondateur de NaturoVisio</h1>
    <p class="lead">NaturoVisio met en relation des personnes qui cherchent un naturopathe avec des praticiens qui consultent en visio. Nous ouvrons avec <strong>20 naturopathes fondateurs</strong> au maximum, qui construisent le site avec nous et en profitent en premier.</p>

    <h2 style="font-size:1.6rem;margin-top:2rem">Le principe</h2>
    <div class="cols-2">
      <div>
        <h3>Ce que vous apportez</h3>
        <ul>
          <li>La relecture de quelques articles (environ 5 à 10), sur les thèmes que vous connaissez le mieux, pour vérifier le fond et la prudence.</li>
          <li>Une fiche praticien soignée : présentation, approche, formation.</li>
          <li>Un lien vers votre fiche depuis votre site ou vos réseaux, et le partage des articles que vous avez relus.</li>
        </ul>
      </div>
      <div>
        <h3>Ce que vous recevez</h3>
        <ul>
          <li>Votre nom sur les articles relus : « Relu par … », avec un lien vers votre fiche.</li>
          <li>Une fiche mise en avant dès l'ouverture des rendez-vous, sur les thèmes que vous accompagnez.</li>
          <li><strong>L'appli offerte</strong> jusqu'à l'ouverture des rendez-vous, puis encore 3 mois : vous ne payez rien tant que le site ne vous envoie pas de clients.</li>
          <li><strong>Un tarif fondateur réduit</strong> sur la formule Pro (fiche publique et demandes de rendez-vous), garanti à vie tant que vous restez abonné(e).</li>
        </ul>
      </div>
    </div>

    <h2 style="font-size:1.6rem;margin-top:2rem">20 places, généralistes bienvenus</h2>
    <p>Les places sont limitées pour que chaque fondateur ait une vraie visibilité. Pas besoin d'être spécialisé : la plupart des naturopathes accompagnent un peu de tout, et c'est très bien. Nous vous demandons simplement les thèmes qui vous parlent le plus, pour répartir les relectures et vous présenter aux bonnes personnes. Sans engagement : vous pouvez arrêter quand vous voulez. Le statut fondateur suppose en revanche de jouer le jeu (relectures, fiche complète, lien vers votre fiche).</p>

    <h2 style="font-size:1.6rem;margin-top:2rem">L'appli, en bref</h2>
    <p>Dossiers clients et bilan de vitalité, constructeur de programme d'hygiène de vie, bibliothèque de fiches avec assistant IA, visio intégrée, agenda, demandes de rendez-vous et facturation : tout l'outil de travail d'un cabinet en ligne.</p>

    <h2 style="font-size:1.6rem;margin-top:2rem">Notre ligne</h2>
    <p>La naturopathie y est présentée comme une approche d'hygiène de vie, <strong>complémentaire du suivi médical</strong> : aucune promesse de guérison, aucun arrêt de traitement, des compléments proposés avec mesure. Les articles du site informent sans donner de protocole clé en main : l'accompagnement personnalisé reste le vôtre.</p>

    <div class="callout" id="candidature">
      <h2 style="font-size:1.5rem">Proposer ma candidature</h2>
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
