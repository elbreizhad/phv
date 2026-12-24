/* Réservation en ligne : créneaux d'une semaine, selon la séance et le lieu choisis. */
(function () {
  var f = document.querySelector('form.rv');
  if (!f) return;
  var jours = f.querySelector('.rv-jours'), semaine = f.querySelector('.rv-semaine'), nav = f.querySelectorAll('.rv-nav button');
  var lieux = f.querySelector('.rv-lieux'), qui = f.querySelector('.rv-qui'), choix = f.querySelector('.rv-choix'), tel = f.elements.telephone;
  var du = f.dataset.date || '', garde = [f.dataset.date, f.dataset.heure], demande = 0, auto = true;

  function jour(d) { var p = d.split('-'); return new Date(+p[0], p[1] - 1, +p[2]); }
  function iso(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
  function plus(d, n) { var x = jour(d); x.setDate(x.getDate() + n); return iso(x); }
  function dit(d, o) { return jour(d).toLocaleDateString('fr-FR', o); }
  function el(tag, cls, texte) { var e = document.createElement(tag); if (cls) e.className = cls; if (texte) e.textContent = texte; return e; }
  function seance() { return f.querySelector('[name=prestation]:checked'); }
  function lieu() { return f.querySelector('[name=lieu]:checked'); }

  function oublier() {
    f.elements.date.value = f.elements.heure.value = '';
    qui.hidden = true;
  }

  function choisirLieux(prefere) {
    var possibles = seance().dataset.lieux.split(',');
    f.querySelectorAll('[name=lieu]').forEach(function (r) {
      var ok = possibles.indexOf(r.value) >= 0;
      r.closest('label').hidden = !ok;
      r.disabled = !ok;
      r.checked = r.value === (possibles.indexOf(prefere) >= 0 ? prefere : possibles[0]);
    });
    lieux.hidden = possibles.length < 2;
  }

  function charger() {
    var n = ++demande, corps = new FormData();
    ['slug', 'id', 'jeton'].forEach(function (k) { if (f.elements[k]) corps.append(k, f.elements[k].value); });
    corps.append('prestation', seance().value);
    corps.append('lieu', lieu().value);
    corps.append('du', du);
    jours.setAttribute('aria-busy', 'true');
    nav.forEach(function (b) { b.disabled = true; });
    fetch(f.dataset.creneaux, { method: 'POST', body: corps }).then(function (r) { return r.json(); }).then(function (r) {
      if (n !== demande) return; // une autre séance a été choisie entre-temps
      if (r.erreur) throw new Error(r.erreur);
      if (auto && r.prochain) { auto = false; du = r.prochain; charger(); return; }
      auto = false;
      dessiner(r);
    }).catch(function (e) {
      if (n !== demande) return;
      jours.removeAttribute('aria-busy');
      jours.textContent = '';
      semaine.textContent = 'Créneaux indisponibles';
      jours.appendChild(el('p', 'rv-vide', (e instanceof TypeError || e instanceof SyntaxError ? 'Les créneaux ne s\'affichent pas. Vérifiez votre connexion.' : e.message)));
      var b = el('button', 'btn btn-ghost', 'Réessayer');
      b.type = 'button';
      b.addEventListener('click', charger);
      jours.appendChild(b);
    });
  }

  function dessiner(r) {
    du = r.du;
    jours.removeAttribute('aria-busy');
    jours.textContent = '';
    semaine.textContent = dit(r.du, { day: 'numeric', month: 'short' }) + ' – ' + dit(r.au, { day: 'numeric', month: 'short', year: 'numeric' });
    nav[0].disabled = r.du <= iso(new Date());
    nav[1].disabled = plus(r.du, 7) > r.dernier;
    var dates = Object.keys(r.jours), repris = null;
    dates.forEach(function (d) {
      var c = el('div', 'rv-jour'), h = el('div', 'rv-heures');
      c.appendChild(el('b', '', dit(d, { weekday: 'long', day: 'numeric', month: 'long' })));
      r.jours[d].forEach(function (x) {
        var b = el('button', '', x.replace(':', 'h'));
        b.type = 'button';
        b.setAttribute('aria-pressed', 'false');
        b.addEventListener('click', function () { choisir(b, d, x); });
        h.appendChild(b);
        if (garde[0] === d && garde[1] === x) repris = [b, d, x]; // formulaire refusé : l'heure choisie est gardée
      });
      c.appendChild(h);
      jours.appendChild(c);
    });
    garde = [];
    if (repris) choisir(repris[0], repris[1], repris[2]);
    if (!dates.length) {
      jours.appendChild(el('p', 'rv-vide', r.prochain ? 'Pas de créneau cette semaine.' : 'Aucun créneau libre pour cette séance à partir de cette date.'));
      if (r.prochain) {
        var b = el('button', 'btn btn-ghost', 'Prochain créneau : ' + dit(r.prochain, { weekday: 'long', day: 'numeric', month: 'long' }));
        b.type = 'button';
        b.addEventListener('click', function () { du = r.prochain; charger(); });
        jours.appendChild(b);
      }
    }
  }

  function choisir(b, d, x) {
    jours.querySelectorAll('[aria-pressed=true]').forEach(function (o) { o.setAttribute('aria-pressed', 'false'); });
    b.setAttribute('aria-pressed', 'true');
    f.elements.date.value = d;
    f.elements.heure.value = x;
    qui.hidden = false;
    choix.textContent = seance().closest('label').querySelector('b').textContent + ', ' + dit(d, { weekday: 'long', day: 'numeric', month: 'long' }) + ' à ' + x.replace(':', 'h');
    if (!f.hasAttribute('data-apercu')) f.elements.prenom.focus({ preventScroll: true });
    qui.scrollIntoView({ block: 'nearest', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
  }

  function telephone() { // obligatoire quand la séance a lieu par téléphone
    var oblige = lieu().value === 'telephone';
    tel.required = oblige;
    f.querySelector('[for=rv-tel] .opt').hidden = oblige;
  }

  function recommencer() { oublier(); telephone(); du = ''; auto = true; charger(); }

  f.addEventListener('change', function (e) {
    if (e.target.name === 'prestation') { choisirLieux(lieu() ? lieu().value : ''); recommencer(); }
    if (e.target.name === 'lieu') recommencer();
  });
  nav.forEach(function (b) {
    b.addEventListener('click', function () { oublier(); du = plus(du, +b.dataset.sens); charger(); });
  });
  f.addEventListener('submit', function (e) {
    if (f.hasAttribute('data-apercu') || !f.elements.heure.value) { e.preventDefault(); return; }
    var b = f.querySelector('[type=submit]');
    setTimeout(function () { b.disabled = true; }, 0);
  });
  window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); }); // retour du navigateur : créneaux à jour
  document.querySelectorAll('[data-prestation]').forEach(function (a) {
    a.addEventListener('click', function () {
      var r = f.querySelector('[name=prestation][value="' + a.dataset.prestation + '"]');
      if (r && !r.checked) { r.checked = true; choisirLieux(lieu() ? lieu().value : ''); recommencer(); }
    });
  });
  choisirLieux(f.dataset.lieu);
  telephone();
  charger();
})();
