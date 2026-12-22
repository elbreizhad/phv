/* Bulle « Une question ? » (site) ou « Aide » (appli) : discussion avec l'équipe, relayée sur
   Telegram, et réponse immédiate de l'assistant IA quand il est activé (data-ia="1").
   Sans formulaire (appli : praticien connecté), le fil s'ouvre directement. */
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
  var iaActive = racine.getAttribute('data-ia') === '1';
  var intro = racine.getAttribute('data-intro') || '';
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

  function bulle(de, texte, legende) {
    var b = document.createElement('div');
    b.className = 'tchat-msg tchat-' + de;
    var p = document.createElement('p'); p.textContent = texte;
    var h = document.createElement('span'); h.textContent = legende;
    b.appendChild(p); b.appendChild(h); liste.appendChild(b);
    return b;
  }

  // Pendant l'envoi : le message s'affiche tout de suite, et « l'assistant écrit… » si l'IA répond
  function enAttente(texte) {
    if (form) form.hidden = true;
    fil.hidden = false;
    if (!liste.querySelector('.tchat-msg')) liste.textContent = '';
    bulle('visiteur', texte, '…');
    if (iaActive) bulle('ia tchat-ecrit', 'L\'assistant écrit', 'Assistant IA');
    liste.scrollTop = liste.scrollHeight;
  }

  function afficher(d) {
    if (typeof d.ia === 'boolean') iaActive = d.ia;
    if (!d.fil) {
      jeton = d.jeton || jeton;
      try { localStorage.removeItem('nvTchat'); } catch (e) {}
      actif = false;
      if (form) { form.hidden = false; fil.hidden = true; return; }
      fil.hidden = false; liste.textContent = '';
      if (intro) { var i = document.createElement('p'); i.className = 'tchat-intro'; i.textContent = intro; liste.appendChild(i); }
      etat.textContent = '';
      return;
    }
    actif = true;
    try { localStorage.setItem('nvTchat', '1'); } catch (e) {}
    if (form) form.hidden = true;
    fil.hidden = false;
    liste.textContent = '';
    d.messages.forEach(function (m) {
      bulle(m.de, m.texte, (m.de === 'equipe' ? 'NaturoVisio · ' : m.de === 'ia' ? 'Assistant IA · ' : '') + m.h);
    });
    var recus = d.messages.filter(function (m) { return m.de !== 'visiteur'; }).length;
    if (!ouvert && recus > vus) pastille.hidden = false;
    if (ouvert) vus = recus;
    etat.textContent = d.direct
      ? 'En direct avec l\'équipe'
      : iaActive
        ? 'L\'assistant IA répond tout de suite. L\'équipe lit aussi vos messages et peut prendre le relais ici ou par e-mail.'
        : 'Message reçu : nous répondons ici, ou par e-mail si vous avez quitté ' + (form ? 'le site.' : 'l\'appli.');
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
      var champ = panneau.querySelector(!form || form.hidden ? 'textarea[name=texte2]' : 'textarea[name=texte]');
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

  if (form) form.addEventListener('submit', function (e) {
    e.preventDefault();
    afficherErreur('');
    var f = form.elements;
    var b = form.querySelector('button[type=submit]');
    b.disabled = true;
    if (f.texte.value.trim() && f.prenom.value.trim() && f.joindre.value.trim() && f.ok.checked) enAttente(f.texte.value.trim());
    appel('POST', {
      action: 'ouvrir', prenom: f.prenom.value, joindre: f.joindre.value, texte: f.texte.value,
      ok: f.ok.checked, site: f.site.value, jeton: jeton, page: location.pathname
    }).then(function (d) {
      b.disabled = false;
      if (!d._ok) { liste.textContent = ''; form.hidden = false; fil.hidden = true; afficherErreur(d.erreur); if (d.champ && f[d.champ]) f[d.champ].focus(); return; }
      form.reset(); afficher(d); rythme();
    }).catch(function () { b.disabled = false; liste.textContent = ''; form.hidden = false; fil.hidden = true; afficherErreur('Le message n\'est pas parti. Réessayez dans un instant.'); });
  });

  envoi.addEventListener('submit', function (e) {
    e.preventDefault();
    var t = envoi.elements.texte2;
    if (!t.value.trim()) return;
    afficherErreur('');
    var texte = t.value.trim();
    t.value = ''; enAttente(texte);
    appel('POST', { action: 'envoyer', texte: texte }).then(function (d) {
      if (!d._ok) { t.value = texte; afficherErreur(d.erreur); relever(); return; }
      afficher(d); rythme();
    }).catch(function () { t.value = texte; afficherErreur('Le message n\'est pas parti. Réessayez dans un instant.'); relever(); });
  });
  envoi.elements.texte2.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); envoi.requestSubmit(); }
  });

  if (actif) { relever(); rythme(); }
})();
