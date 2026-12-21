/* Bulle « Une question ? » : discussion avec l'équipe, relayée sur Telegram. */
(function () {
  var racine = document.getElementById('tchat');
  if (!racine) return;
  var api = racine.getAttribute('data-api');
  var bouton = racine.querySelector('.tchat-btn');
  var panneau = racine.querySelector('.tchat-panneau');
  var fermer = racine.querySelector('.tchat-fermer');
  var form = racine.querySelector('.tchat-form');
  var fil = racine.querySelector('.tchat-fil');
  var liste = racine.querySelector('.tchat-messages');
  var etat = racine.querySelector('.tchat-etat');
  var envoi = racine.querySelector('.tchat-envoi');
  var erreur = racine.querySelector('.tchat-erreur');
  var pastille = racine.querySelector('.tchat-pastille');
  var jeton = '';
  var vus = 0;
  var minuteur = null;
  var ouvert = false;
  var actif = false;
  try { actif = localStorage.getItem('nvTchat') === '1'; } catch (e) {}

  function appel(methode, corps) {
    return fetch(api, {
      method: methode,
      credentials: 'same-origin',
      headers: corps ? { 'Content-Type': 'application/json' } : {},
      body: corps ? JSON.stringify(corps) : undefined
    }).then(function (r) {
      return r.json().catch(function () { return { erreur: 'Réponse inattendue.' }; }).then(function (j) { j._ok = r.ok; return j; });
    });
  }

  function afficherErreur(t) { erreur.textContent = t || ''; erreur.hidden = !t; }

  function afficher(d) {
    if (!d.fil) {
      jeton = d.jeton || jeton;
      form.hidden = false; fil.hidden = true;
      try { localStorage.removeItem('nvTchat'); } catch (e) {}
      actif = false;
      return;
    }
    actif = true;
    try { localStorage.setItem('nvTchat', '1'); } catch (e) {}
    form.hidden = true; fil.hidden = false;
    liste.textContent = '';
    d.messages.forEach(function (m) {
      var b = document.createElement('div');
      b.className = 'tchat-msg tchat-' + m.de;
      var p = document.createElement('p'); p.textContent = m.texte;
      var h = document.createElement('span'); h.textContent = (m.de === 'equipe' ? 'NaturoVisio · ' : '') + m.h;
      b.appendChild(p); b.appendChild(h); liste.appendChild(b);
    });
    var equipe = d.messages.filter(function (m) { return m.de === 'equipe'; }).length;
    if (!ouvert && equipe > vus) pastille.hidden = false;
    if (ouvert) vus = equipe;
    etat.textContent = d.direct
      ? 'En direct avec l\'équipe'
      : 'Message reçu : nous répondons ici, ou par e-mail si vous avez quitté le site.';
    liste.scrollTop = liste.scrollHeight;
  }

  function relever() {
    appel('GET').then(function (d) { if (d._ok) afficher(d); }).catch(function () {});
  }

  function rythme() {
    clearInterval(minuteur);
    if (ouvert || actif) minuteur = setInterval(relever, ouvert ? 5000 : 30000);
  }

  function basculer(o) {
    ouvert = o;
    panneau.hidden = !o;
    bouton.setAttribute('aria-expanded', o ? 'true' : 'false');
    if (o) {
      pastille.hidden = true;
      relever();
      var champ = panneau.querySelector(form.hidden ? 'textarea[name=texte2]' : 'textarea[name=texte]');
      if (champ) setTimeout(function () { champ.focus(); }, 50);
    }
    rythme();
  }

  bouton.addEventListener('click', function () { basculer(!ouvert); });
  fermer.addEventListener('click', function () { basculer(false); bouton.focus(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && ouvert) { basculer(false); bouton.focus(); } });
  document.querySelectorAll('[data-tchat-ouvrir]').forEach(function (a) {
    a.addEventListener('click', function (e) { e.preventDefault(); basculer(true); });
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    afficherErreur('');
    var f = form.elements;
    var b = form.querySelector('button[type=submit]');
    b.disabled = true;
    appel('POST', {
      action: 'ouvrir', prenom: f.prenom.value, joindre: f.joindre.value, texte: f.texte.value,
      ok: f.ok.checked, site: f.site.value, jeton: jeton, page: location.pathname
    }).then(function (d) {
      b.disabled = false;
      if (!d._ok) { afficherErreur(d.erreur); if (d.champ && f[d.champ]) f[d.champ].focus(); return; }
      form.reset(); afficher(d); rythme();
    }).catch(function () { b.disabled = false; afficherErreur('Le message n\'est pas parti. Réessayez dans un instant.'); });
  });

  envoi.addEventListener('submit', function (e) {
    e.preventDefault();
    var t = envoi.elements.texte2;
    if (!t.value.trim()) return;
    afficherErreur('');
    appel('POST', { action: 'envoyer', texte: t.value }).then(function (d) {
      if (!d._ok) { afficherErreur(d.erreur); return; }
      t.value = ''; afficher(d);
    }).catch(function () { afficherErreur('Le message n\'est pas parti. Réessayez dans un instant.'); });
  });
  envoi.elements.texte2.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); envoi.requestSubmit(); }
  });

  if (actif) { relever(); rythme(); }
})();
