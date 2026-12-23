/* Réservation en ligne : plages d'ouverture (ajout, retrait, copie), séances de la proposition, attente de l'IA. */
(function () {
    const zone = document.querySelector('[data-horaires]');
    const modele = document.getElementById('rhModele');
    let suite = 1000;

    function ajouter(jour, valeurs) {
        const boite = document.createElement('div');
        boite.innerHTML = modele.innerHTML.replace(/__j__/g, jour.dataset.jour).replace(/__i__/g, String(suite++));
        const p = boite.firstElementChild;
        if (valeurs) p.querySelectorAll('input, select').forEach((c, i) => { c.value = valeurs[i]; });
        jour.querySelector('.rh-plages').insertBefore(p, jour.querySelector('.rh-ferme'));
        return p;
    }
    const plages = (jour) => [...jour.querySelectorAll('.rh-plage')].map((p) => [...p.querySelectorAll('input, select')].map((c) => c.value));

    if (zone) {
        const copier = document.querySelector('[data-copier]');
        zone.addEventListener('click', function (e) {
            const plus = e.target.closest('.rh-ajout'), moins = e.target.closest('.rh-retirer');
            if (plus) {
                const jour = plus.closest('.rh-jour'), deja = plages(jour);
                // proposition utile : matin, puis après-midi
                const libre = !deja.length ? ['09:00', '12:30', 'tous'] : (deja.length === 1 && deja[0][1] <= '14:00' ? ['14:00', '18:00', 'tous'] : ['', '', 'tous']);
                ajouter(jour, libre).querySelector('input').focus();
            }
            if (moins) {
                const jour = moins.closest('.rh-jour');
                moins.closest('.rh-plage').remove();
                jour.querySelector('.rh-ajout').focus();
            }
            if (plus || moins) bilan();
        });
        zone.addEventListener('input', bilan);
        if (copier) {
            copier.hidden = false;
            copier.addEventListener('click', function () {
                const jours = [...zone.querySelectorAll('.rh-jour')], source = jours.find((j) => plages(j).length);
                if (!source) return;
                const p = plages(source);
                jours.slice(0, 5).forEach((j) => {
                    if (j === source) return;
                    j.querySelectorAll('.rh-plage').forEach((x) => x.remove());
                    p.forEach((v) => ajouter(j, v));
                });
                bilan();
            });
        }
    }

    // Proposition : séances ajoutées ou retirées
    const seances = document.getElementById('rhSeances');
    const nouvelle = document.querySelector('[data-ajout-seance]');
    if (nouvelle) {
        nouvelle.addEventListener('click', function () {
            const boite = document.createElement('div');
            boite.innerHTML = document.getElementById('rhSeance').innerHTML.replace(/__s__/g, String(suite++));
            const s = seances.appendChild(boite.firstElementChild);
            s.querySelector('input:not([type=hidden])').focus();
            bilan();
        });
        seances.addEventListener('click', function (e) {
            const b = e.target.closest('[data-oter]');
            if (b) { b.closest('.rh-seance').remove(); bilan(); }
        });
        seances.addEventListener('input', bilan);
    }

    // Ce que donne la semaine, recalculé pendant la saisie
    const min = (h) => parseInt(h.slice(0, 2), 10) * 60 + parseInt(h.slice(3, 5), 10);
    function bilan() {
        const sortie = document.getElementById('rhBilan');
        if (!sortie || !seances) return;
        const max = parseInt(document.querySelector('[name="r[max_jour]"]').value, 10);
        const lignes = [...seances.querySelectorAll('.rh-seance')].map((s) => {
            const v = (c) => s.querySelector('[name$="[' + c + ']"]').value;
            const duree = parseInt(v('duree'), 10) || 0, pause = parseInt(v('pause'), 10) || 0;
            const lieux = [...s.querySelectorAll('[name$="[lieux][]"]:checked')].map((c) => c.value);
            const reservable = s.querySelector('[name$="[reservable]"]').checked;
            if (duree < 5 || !reservable) return null;
            let n = 0;
            zone.querySelectorAll('.rh-jour').forEach((j) => {
                let c = 0;
                plages(j).forEach(([d, f, l]) => {
                    if (!d || !f || d >= f) return;
                    if (l !== 'tous' && !lieux.some((x) => (x === 'cabinet') === (l === 'cabinet'))) return;
                    // la dernière séance n'a pas besoin de son temps après
                    c += Math.max(0, Math.floor((min(f) - min(d) + pause) / (duree + pause)));
                });
                n += max ? Math.min(max, c) : c;
            });
            return (v('nom') || 'Séance') + ' : ' + n;
        }).filter(Boolean);
        sortie.textContent = lignes.length ? 'Par semaine, si vous ne faites que cette séance : ' + lignes.join(' · ') + '.' : '';
    }
    document.querySelectorAll('[name="r[max_jour]"]').forEach((c) => c.addEventListener('change', bilan));
    bilan();

    // L'IA met quelques secondes : on le dit, et on évite un double envoi
    document.querySelectorAll('form[data-attente]').forEach(function (f) {
        f.addEventListener('submit', function () {
            const b = f.querySelector('button[type=submit]');
            setTimeout(() => { b.disabled = true; }, 0);
            b.textContent = 'Préparation en cours…';
            f.querySelector('[role=status]').textContent = 'L\'IA prépare vos séances et vos horaires. Cela peut prendre une minute : restez sur cette page.';
        });
        window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });
    });
})();
