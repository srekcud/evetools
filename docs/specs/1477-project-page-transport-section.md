# #1477 — Section « Transport » sur la page projet

Base `origin/main` (abe264200), circuit `m`, mode nuit, option A du commentaire de l'issue. Front seul : le back-end `GET /industry/projects/{projectId}/transport-legs` (#1364) est inchangé, le compagnon (#1359) aussi.

## Contexte

La page projet n'a que la grille de flux par station (`GroupIndustryDetail.vue`). « Que déplacer, de quelle station vers laquelle » n'existe que dans l'onglet Transport du compagnon. #1476 (stock par station du statut des conteneurs) est dans main : les courses (`ProjectHaulLegs`) et « Materials to source » lisent les mêmes conteneurs nommés, placés par `AssetStations`, donc les statuts concordent sans changement back-end.

## Règles

R1. **Section « Transport »** repliable, sous le bloc « Flux » et avant les sections de la page, au look HUD du bloc Flux (titre `font-display` en majuscules, chevron, compteur). Elle réutilise `legsViewOf` (`companionLegs.ts`) sur la réponse de `transport-legs`.

R2. **Projets multi-stations seulement.** Multi-station = au moins deux `locationId` non nuls distincts parmi les `stations` de `station-quantities` (`stations = null` ou un seul lieu : pas de section). Fonction pure `isMultiStation(quantities)`.

R3. **Statuts.** Visible en `draft`, `published` et `in_progress` ; absente en `selling` et `completed` (le back-end renvoie déjà `legs = []` en `completed`).

R4. **Lecture seule.** Aucun bouton de déclaration ni « Arrivé » sur la page : la déclaration reste dans le compagnon. Le tri « ici » du compagnon ne s'applique pas (pas de positions chargées) ; l'ordre est celui de l'API.

R5. **Contenu d'une course** (même vocabulaire que le compagnon) : départ → arrivée, systèmes si différents du nom de station, volume en m³, mention « accès inconnu » ; une ligne par (type, état, source) avec quantité, état (`ready`, `in_production` avec compte à rebours ou « prêt », `in_transit`) et volume. Valeur inconnue : « Inconnu » en italique, jamais 0.

R6. **États de la section.** Lecture en échec ou pas encore lue (`transportLegs = null`) : message « courses inconnues » (jamais « aucune course »). Lecture réussie sans course : « Rien à déplacer ». `unreadable` non vide : ligne ambrée avec le compte. Chargement : spinner.

R7. **Rafraîchissement.** La lecture part à l'ouverture dès que le projet est multi-station et se relance avec chaque rafraîchissement du flux de la page (événements Mercure coalescés du projet, synchronisation `industry-project`, reconnexion), c'est-à-dire les mêmes événements que le compagnon. Pas d'appel pour un projet mono-station ou hors statuts de R3.

R8. **Repli mémorisé** par projet dans `localStorage` (clé `group-industry-transport-<projectId>`), ouvert par défaut ; replié, l'en-tête affiche le nombre de courses. Accès `localStorage` protégé par `try/catch` comme `flowCollapse.ts`.

R9. **i18n FR + EN** sous `groupIndustry.transportSection.*`, états de ligne réutilisés depuis `groupIndustry.companion.transport.states.*`.

R10. **Code mort.** `stores/group-industry/stationTransfers.ts` (importé seulement par son test) n'est pas supprimé : question à Sylvain dans « Décisions ».

## Exemples (tests)

| # | Entrée | Attendu |
|---|---|---|
| E1 | stations A et B | `isMultiStation` vrai |
| E2 | une seule station, ou deux fois A, ou `stations = null`, ou `locationId = null` | faux |
| E3 | statuts `draft`, `published`, `in_progress` / `selling`, `completed` | visible / masquée |
| E4 | réponse : course A→B, ligne `ready` ×40 et `in_production` ×10 | route, deux lignes avec leur état et volume, aucun bouton `declare` |
| E5 | réponse `null` (échec) | message « inconnues », pas « rien à déplacer » |
| E6 | `legs = []` | « Rien à déplacer » |
| E7 | `unreadable` de 2 entrées | ligne ambrée « 2 … » |
| E8 | clic sur le titre | replié, compteur dans l'en-tête, clé écrite ; relu à l'ouverture suivante |
| E9 | page, projet à deux stations en `in_progress` | `transport-legs` lu une fois, section affichée |
| E10 | page, projet à une station | `transport-legs` jamais lu, pas de section |
| E11 | page, événement Mercure du projet après l'ouverture | `transport-legs` relu |
| E12 | page, projet en `selling` à deux stations | pas de lecture, pas de section |

## Cas limites

- Lecture en échec : `legs = null` côté store (inconnu, jamais vide) ; l'erreur n'efface pas la grille de flux.
- Changement de projet : le store oublie les courses de l'ancien projet avant la lecture suivante, une réponse tardive d'un autre projet est ignorée.
- Projet mono-station devenu multi-station après un `PATCH` : le watcher de `isMultiStation` déclenche la première lecture.

## Hors périmètre

Déclarer un départ ou une arrivée depuis la page, positions des personnages, onglet Transport du compagnon, back-end, suppression de `stationTransfers.ts`.

## Décisions ouvertes

`stationTransfers.ts` : suppression à valider par Sylvain.
