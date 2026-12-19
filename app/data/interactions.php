<?php
/**
 * Base d'interactions plantes / compléments / médicaments.
 *
 * Contenu fixe et sourcé (pas d'IA) : une alerte s'affiche quand la séance ou
 * la fiche client citent À LA FOIS le produit naturel et le médicament.
 * Les expressions sont écrites sans accents, en minuscules, et cherchées dans
 * le texte débarrassé de ses accents (même règle que consultBetaAlertes()).
 *
 * À FAIRE RELIRE par une professionnelle de santé avant usage généralisé.
 *
 * Chaque entrée : [cle, produit naturel, motif produit, médicaments, motif médicament,
 *                  risque, conduite à tenir, source]
 */

function interactionsBase(): array
{
    $anticoag = 'anticoagul|antiagreg|kardegic|aspirine|previscan|fluindione|coumadine|warfarin|sintrom|acenocoumarol|xarelto|rivaroxaban|eliquis|apixaban|pradaxa|dabigatran|plavix|clopidogrel|heparine|lovenox';
    return [
        ['millepertuis-contraception', 'Millepertuis', 'millepertuis|hypericum',
            'Contraception hormonale', 'pilule|contracep|implant contracep|nexplanon|anneau vaginal|nuvaring|patch contracep|desogestrel|levonorgestrel|ethinyl|optimizette|leeloo',
            "Le millepertuis accélère l'élimination des hormones : la contraception peut devenir inefficace.",
            "Ne pas proposer de millepertuis ; si la cliente en prend déjà, l'orienter vers son médecin ou son pharmacien.",
            "ANSM, Thésaurus des interactions médicamenteuses (millepertuis) ; EMA, monographie Hypericum perforatum"],
        ['millepertuis-anticoagulants', 'Millepertuis', 'millepertuis|hypericum',
            'Anticoagulants', 'anticoagul|previscan|fluindione|coumadine|warfarin|sintrom|acenocoumarol|xarelto|rivaroxaban|eliquis|apixaban|pradaxa|dabigatran',
            "Baisse de l'efficacité de l'anticoagulant (risque de caillot).",
            "Ne pas proposer de millepertuis ; avis médical si elle en prend.",
            "ANSM, Thésaurus des interactions médicamenteuses (millepertuis)"],
        ['millepertuis-antidepresseurs', 'Millepertuis', 'millepertuis|hypericum',
            'Antidépresseurs', 'antidepress|deroxat|paroxetin|seroplex|escitalopram|citalopram|prozac|fluoxetin|zoloft|sertralin|effexor|venlafaxin|cymbalta|duloxetin|laroxyl|amitriptyl|triptan',
            "Risque de syndrome sérotoninergique (agitation, sueurs, tremblements, fièvre).",
            "Ne pas associer ; toute modification passe par le médecin prescripteur.",
            "ANSM, Thésaurus des interactions médicamenteuses (millepertuis) ; EMA, monographie Hypericum perforatum"],
        ['millepertuis-marge-etroite', 'Millepertuis', 'millepertuis|hypericum',
            'Immunosuppresseurs, antirétroviraux, digoxine, traitements anticancéreux', 'ciclosporin|neoral|tacrolimus|prograf|antiretrovir|trithera|\bvih\b|digoxin|hemigoxine|chimio|anticancer|hormonotherapie|tamoxif',
            "Baisse importante de l'efficacité de ces traitements.",
            "Ne pas proposer de millepertuis ; orienter vers le médecin.",
            "ANSM, Thésaurus des interactions médicamenteuses (millepertuis)"],
        ['pamplemousse-statines', 'Pamplemousse (jus ou fruit)', 'pamplemousse',
            'Certaines statines, ciclosporine, certains antihypertenseurs', 'simvastatin|zocor|atorvastatin|tahor|statine|ciclosporin|felodipin|nifedipin|lercanidipin',
            "Le pamplemousse augmente la concentration de ces médicaments dans le sang (effets indésirables).",
            "Déconseiller le pamplemousse pendant le traitement ; vérifier la notice avec le pharmacien.",
            "ANSM, Thésaurus des interactions médicamenteuses (jus de pamplemousse)"],
        ['reglisse-tension', 'Réglisse', 'reglisse|glycyrrhiz',
            'Hypertension, diurétiques, corticoïdes, digoxine', 'hypertension|hypertendu|tension elevee|diuretiq|furosemid|lasilix|hydrochlorothiazid|esidrex|indapamid|fludex|cortison|corticoid|prednis|cortancyl|solupred|digoxin',
            "La réglisse fait monter la tension et baisser le potassium (aggravé par les diurétiques et les corticoïdes).",
            "Éviter la réglisse (y compris tisanes et confiseries) en usage prolongé.",
            "EMA, monographie Glycyrrhiza glabra (racine de réglisse)"],
        ['ginkgo-anticoagulants', 'Ginkgo', 'ginkgo',
            'Anticoagulants et antiagrégants', $anticoag,
            "Risque de saignement augmenté.",
            "Ne pas proposer de ginkgo sans l'accord du médecin.",
            "EMA, monographie Ginkgo biloba (feuille)"],
        ['curcuma-anticoagulants', 'Curcuma en complément', 'curcuma|curcumin',
            'Anticoagulants et antiagrégants', $anticoag,
            "Risque de saignement augmenté avec les compléments concentrés.",
            "Pas de complément de curcuma ; l'usage en cuisine reste possible.",
            "ANSES, avis de 2022 sur les compléments alimentaires contenant du curcuma"],
        ['echinacee-immunite', 'Échinacée', 'echinace',
            'Immunosuppresseurs, maladie auto-immune', 'ciclosporin|tacrolimus|methotrexat|immunosuppress|auto.?immun|lupus|polyarthrite|sclerose en plaques|crohn',
            "L'échinacée stimule l'immunité : contre-indiquée avec un traitement immunosuppresseur ou une maladie auto-immune.",
            "Ne pas proposer d'échinacée ; avis médical.",
            "EMA, monographie Echinacea purpurea (partie aérienne)"],
        ['sedatifs', 'Plantes ou compléments du sommeil (valériane, passiflore, mélatonine…)', 'valerian|passiflor|eschscholtz|pavot de californie|melatonin|houblon|aubepine',
            'Somnifères, anxiolytiques', 'somnif|benzodiazep|stilnox|zolpidem|imovane|zopiclon|xanax|alprazolam|lexomil|bromazepam|temesta|lorazepam|seresta|oxazepam|valium|diazepam|atarax|hydroxyzin|anxiolyt',
            "Effet sédatif qui s'additionne : somnolence, vigilance diminuée.",
            "Ne pas cumuler sans l'avis du médecin ; prudence pour la conduite.",
            "EMA, monographies des plantes sédatives (valériane, passiflore) ; ANSES, avis de 2018 sur la mélatonine"],
        ['charbon-fibres', 'Charbon, argile, psyllium et fibres', 'charbon|argile|smectit|psyllium|ispaghul|son d.avoine|fibres? en poudre|gomme de guar',
            'Tout médicament pris par la bouche', 'traitement|medicament|comprime|pilule|levothyrox|kardegic|gelule|ordonnance',
            "Ces produits diminuent ou retardent l'absorption des médicaments pris en même temps.",
            "Espacer d'au moins 2 heures de tout médicament.",
            "Notices du charbon activé et de la diosmectite ; EMA, monographie Plantago ovata (psyllium)"],
        ['mineraux-levothyrox', 'Fer, calcium, magnésium, zinc', '\bfer\b|bisglycinate|calcium|magnesium|\bzinc\b',
            'Levothyrox (lévothyroxine)', 'levothyrox|levothyroxin|euthyral|l.thyroxin|tcaps|thyrofix',
            "Ces minéraux diminuent l'absorption de la lévothyroxine.",
            "Les prendre au moins 4 heures après le Levothyrox.",
            "Notice et résumé des caractéristiques du Levothyrox (ANSM)"],
    ];
}

/** Interactions présentes dans un texte (déjà sans accents, en minuscules). */
function interactionsTrouvees(string $texte): array
{
    $out = [];
    foreach (interactionsBase() as $i) {
        if (preg_match('/' . $i[2] . '/u', $texte) && preg_match('/' . $i[4] . '/u', $texte)) {
            $out[] = $i;
        }
    }
    return $out;
}
