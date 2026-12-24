# Spec 1586 : autocomplétions pilotables au clavier et recherche de structure partagée

Issue #1586 (circuit:l, group:ux-keyboard). Front seul, aucune migration, aucune action prod. Accessibilité sans changement visuel : mêmes classes, mêmes positions ; seul ajout visible, le message d'erreur d'une recherche de structure en échec et la ligne active au clavier (même teinte que le survol).

## Règles

1. `composables/useCombobox.ts` reprend le motif de `CommandPalette` : le champ porte `role="combobox"`, `aria-autocomplete="list"`, `aria-expanded`, `aria-controls`, `aria-activedescendant` ; la liste porte `role="listbox"` et un `aria-label` ; chaque ligne `role="option"`, `id` stable, `aria-selected`.
2. Clavier : ↓ ouvre la liste fermée qui a des résultats, puis descend ; ↑ monte ; les deux bouclent. Entrée choisit la ligne active (rien si aucune ligne n'est active : la liste ne choisit jamais sans flèche, le comportement d'Entrée du champ reste celui d'avant). Échap ferme la liste ouverte et arrête la propagation (la modale ne se ferme pas), liste fermée : Échap n'est pas intercepté.
3. Le choix se fait au `@click` sur la ligne. La liste garde `@mousedown.prevent` (conteneur seulement) pour que le champ ne perde pas le focus au clic ou au glissement de la barre de défilement. Les lignes ne sont pas focalisables (focus reste dans le champ, `aria-activedescendant`). La perte de focus ferme la liste tout de suite, sans minuterie de 200 ms.
4. Aucune ligne active à l'ouverture ni quand les résultats changent. La ligne active est ramenée dans la zone visible.
5. Un message `role="status"` (`sr-only`) annonce « N résultats » quand la liste est ouverte avec des résultats, « Aucun résultat » quand la liste vide est affichée (listes qui ont un état vide).
6. `components/common/StructureSearch.vue` : champ + liste + débounce + états (recherche en cours, erreur) pour les 4 recherches de structure : Appraisal, valorisation minage (carnet et opération), réglages des structures de marché. Un échec de la recherche (réseau, réponse non ok) affiche un message `role="alert"` sous le champ et vide la liste, il ne reste plus un `console.error` seul. Le nom de structure tronqué porte `title`. Le composant reçoit la fonction de recherche, la longueur minimale, les classes du champ et de la liste (pas de changement visuel d'un appelant à l'autre) et un slot pour les adornements (icône, bouton effacer, spinner).
7. Les 15 listes migrées : MarketSearch, ProductSearch, NewProjectModal (recherche de produit), StructureConfig (recherche ESI, rigs), FavoriteSystemsConfig (fabrication, réactions, hub), BlacklistConfig, MarketStructuresSettings, MiningValuationControls, MiningValuationSettings, AppraisalInputPanel. Les boutons « effacer » passent de `@mousedown.prevent` à `@click`.
8. Garde statique Vitest : aucun `.vue` de `src/` ne contient `@mousedown.prevent=` avec un gestionnaire ; un `@mousedown.prevent` nu n'est admis que dans un fichier qui contient `role="option"` ou `useCombobox`.

## Exemples

| Situation | Résultat |
|---|---|
| Saisie « tri », ↓ ↓ Entrée sur MarketSearch | 2e résultat choisi, liste fermée, `select` émis une fois |
| Liste ouverte, aucune flèche, Entrée | rien choisi (ancien comportement) |
| Échap liste ouverte dans une modale | liste fermée, modale ouverte |
| Tab depuis le champ | focus sur le champ suivant, liste fermée |
| Recherche de structure en échec (500) | liste vide, `role="alert"` sous le champ, pas d'exception |
| 3 résultats | `role="status"` : « 3 résultats » |

## Hors périmètre

`CommandPalette`, composants de #1587 (lignes et cellules cliquables), les autres listes sans `@mousedown.prevent`, le style des champs.

## Décisions prises en autonomie

- Pas de sélection par Entrée sans flèche (évite un choix involontaire dans les réglages).
- Chaînes i18n ajoutées en en+fr : `common.combobox.results`, `common.combobox.noResults`, `common.combobox.structureSearchFailed`. Rien n'est retiré.
