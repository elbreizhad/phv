    <?= in_array($page, ['consultation-beta', 'phv-beta'], true) ? '' : liensLegaux() ?>
    </main>
</div>

<?php
// Bulle « Aide » : le praticien écrit à l'équipe (relayé sur Telegram), assistant IA si activé.
$aideVisible = false;
if (isLoggedIn()) {
    try {
        require_once __DIR__ . '/../data/site-public.php';
        $aideSite = siteDossierPublic();
        if ($aideSite && is_file($aideSite . '/assets/tchat.js')) {
            require_once $aideSite . '/includes/tchat-ia.php';
            $aideVisible = tchatReglages(getDB())['appli'] || isAdmin();
            $aideIa = $aideVisible && tchatIaDisponible(getDB(), 'appli');
        }
    } catch (Throwable $e) {
        $aideVisible = false;
    }
}
if ($aideVisible): ?>
<style>
.tchat-appli{--sage:var(--sage-600,#4a6741);--sage-deep:var(--sage-800,#2f4129);--on-accent:#fff;--clay:var(--terra-500,#c4704b);--surface:#fff;--bg:var(--cream-100,#fcf9f3);--line:var(--cream-300,#ebe3d5);--ink-soft:#6b6457;color-scheme:light}
<?= file_get_contents($aideSite . '/assets/tchat.css') ?>
.tchat-appli .tchat-envoi textarea{border:1px solid var(--line);border-radius:10px;padding:.5rem .7rem;font:inherit}.tchat-appli .tchat-tete strong{font-family:inherit}
</style>
<div id="tchat" class="tchat tchat-appli" data-api="<?= url('aide-tchat-api') ?>" data-ia="<?= $aideIa ? '1' : '0' ?>"
     data-intro="<?= e($aideIa
        ? 'Une question sur l\'appli, un souci, une idée ? L\'assistant IA vous répond tout de suite, et l\'équipe lit chaque message : elle reprend la main ici ou par e-mail.'
        : 'Une question sur l\'appli, un souci, une idée ? Écrivez-nous : l\'équipe vous répond ici, ou par e-mail.') ?>">
  <button type="button" class="tchat-btn" aria-expanded="false" aria-controls="tchat-panneau">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v11H9l-5 4z"/><path d="M8 9.5h8M8 12.5h5"/></svg>
    <span>Aide</span><b class="tchat-pastille" hidden aria-label="Nouvelle réponse"></b>
  </button>
  <div class="tchat-panneau" id="tchat-panneau" role="dialog" aria-label="Aide : écrire à l'équipe NaturoVisio" hidden>
    <div class="tchat-tete">
      <div><strong>Aide</strong><span><?= $aideIa ? 'Assistant IA et équipe NaturoVisio' : 'L\'équipe NaturoVisio vous répond' ?></span></div>
      <button type="button" class="tchat-fermer" aria-label="Fermer">×</button>
    </div>
    <p class="tchat-erreur" role="alert" hidden></p>
    <div class="tchat-fil" hidden>
      <div class="tchat-messages" aria-live="polite"></div>
      <p class="tchat-etat"></p>
      <form class="tchat-envoi">
        <textarea name="texte2" rows="1" maxlength="800" placeholder="Votre message…" aria-label="Votre message"></textarea>
        <button type="submit" class="btn btn-primary" aria-label="Envoyer">➤</button>
      </form>
    </div>
  </div>
</div>
<script><?= file_get_contents($aideSite . '/assets/tchat.js') ?></script>
<?php endif; ?>
<script src="<?= APP_URL ?>/assets/js/app.js?v=<?= @filemtime(__DIR__ . '/../assets/js/app.js') ?: time() ?>"></script>
</body>
</html>
