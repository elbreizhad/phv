<?php
/**
 * Administration - Visio : relais Cloudflare (TURN), utilisé seulement quand
 * les deux appareils ne peuvent pas se joindre directement.
 */
require_once __DIR__ . '/../data/visio.php';
$cfg = visioRelaisConfig();
$pret = visioRelaisPret();
?>
<div class="ios">
    <?= adminRetour() ?>
    <h1>Visio</h1>
    <?php if (visioFichierManuel()): ?><div class="alert alert-warning mb-2"><span>Le fichier config/visio.php du serveur passe avant cette page. Supprimez-le pour utiliser les réglages ci-dessous.</span></div><?php endif; ?>

    <div class="ios-groupe">
        <div class="ios-ligne"><?= reglagesIcone('visio', '#4a7a9b') ?><span class="ios-nom">Relais Cloudflare</span><span class="ios-val"><?= $pret ? 'Réglé' : 'Pas de relais' ?></span></div>
        <?php if ($pret): ?><button type="button" class="ios-ligne ios-action" id="relaisTest">Tester le relais</button><?php endif; ?>
    </div>
    <p class="ios-note" id="relaisEtat" role="status"><?= $pret ? 'Il sert seulement quand la liaison directe échoue. Le test fait passer un message par le relais, comme pendant un appel.' : 'Sans relais, la visio peut échouer en 4G ou sur certains réseaux d\'entreprise.' ?></p>

    <?php if (!$pret): ?>
    <h2>Créer la clé chez Cloudflare</h2>
    <div class="ios-groupe">
        <a class="ios-ligne" href="https://dash.cloudflare.com/?to=/:account/realtime/turn" target="_blank" rel="noopener"><span class="ios-nom">1. Ouvrir Cloudflare<small>Créez un compte si besoin, puis Realtime &gt; TURN Server.</small></span><i class="ios-fl"></i></a>
        <div class="ios-ligne"><span class="ios-nom">2. Créer une clé TURN<small>Donnez-lui un nom, par exemple « naturovisio ».</small></span></div>
        <div class="ios-ligne"><span class="ios-nom">3. Coller les deux codes ci-dessous<small>Le code secret n'est montré qu'une fois.</small></span></div>
    </div>
    <?php endif; ?>

    <form method="POST" action="<?= url('admin-visio') ?>" autocomplete="off">
        <input type="hidden" name="action" value="admin-visio-save"><input type="hidden" name="quoi" value="cle">
        <h2>Clé</h2>
        <div class="ios-groupe">
            <?= reglagesChamp('cle_id', 'Identifiant', $cfg['cle_id'], 'maxlength="64" autocomplete="off" spellcheck="false" placeholder="Turn Token ID"') ?>
            <?= reglagesChamp('secret', 'Code secret', '', 'autocomplete="new-password" placeholder="' . ($cfg['secret'] !== '' ? 'Enregistré, vide pour le garder' : 'API Token') . '"', 'password') ?>
        </div>
        <p class="ios-note">Les codes restent sur le serveur. Cloudflare offre 1 000 Go par mois, puis facture 0,05 $ par Go.</p>
        <button type="submit" class="btn btn-primary btn-lg ios-ok">Enregistrer et vérifier</button>
    </form>

    <?php if ($cfg['secret'] !== ''): ?>
    <form method="POST" action="<?= url('admin-visio') ?>" onsubmit="return confirm('Retirer le relais ? La visio repassera en liaison directe seulement.');">
        <input type="hidden" name="action" value="admin-visio-save"><input type="hidden" name="quoi" value="retirer">
        <div class="ios-groupe"><button type="submit" class="ios-ligne ios-action ios-rouge">Retirer le relais</button></div>
    </form>
    <?php endif; ?>
</div>
<?php if ($pret): ?>
<script>
// Deux connexions dans cette page, obligées de passer par le relais : si un message arrive, il fonctionne.
document.getElementById('relaisTest').addEventListener('click', async function () {
    const b = this, etat = document.getElementById('relaisEtat');
    let a, c, fini;
    b.disabled = true;
    etat.textContent = 'Test en cours…';
    try {
        const corps = new FormData();
        corps.append('action', 'admin-visio-save');
        corps.append('quoi', 'test');
        const r = await (await fetch(<?= json_encode(url('admin-visio')) ?>, { method: 'POST', body: corps })).json();
        if (!r.ok) throw new Error(r.erreur);
        const reglage = { iceServers: r.ice, iceTransportPolicy: 'relay' };
        a = new RTCPeerConnection(reglage);
        c = new RTCPeerConnection(reglage);
        a.onicecandidate = e => { if (e.candidate) c.addIceCandidate(e.candidate).catch(() => {}); };
        c.onicecandidate = e => { if (e.candidate) a.addIceCandidate(e.candidate).catch(() => {}); };
        const recu = new Promise((ok, non) => {
            c.ondatachannel = e => { e.channel.onmessage = ok; };
            fini = setTimeout(() => non(new Error('Le relais ne répond pas depuis ce réseau. Réessayez depuis un autre (4G, wifi).')), 15000);
        });
        recu.catch(() => {});
        const canal = a.createDataChannel('test');
        canal.onopen = () => canal.send('ok');
        await a.setLocalDescription(await a.createOffer());
        await c.setRemoteDescription(a.localDescription);
        await c.setLocalDescription(await c.createAnswer());
        await a.setRemoteDescription(c.localDescription);
        await recu;
        etat.textContent = 'Le relais fonctionne depuis ce réseau.';
    } catch (e) {
        etat.textContent = e instanceof SyntaxError || e instanceof TypeError ? 'Test impossible : rechargez la page et réessayez.' : e.message;
    }
    clearTimeout(fini);
    if (a) a.close();
    if (c) c.close();
    b.disabled = false;
});
</script>
<?php endif; ?>
