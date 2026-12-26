# #1805 — Fill the free slots from the Workshop alert

Circuit `m`, mode nuit. **Front seulement, lecture seule** : aucune action ESI, aucun lancement de job, aucune écriture, aucun Mercure (lecture à l'ouverture). Les données existent : slots par personnage (`GET /industry/slots`, `useSlotsStore`, `SlotTrackerCharacter`) et lignes de lancement de tous les projets (`GET /industry/place-actions`, `useGroupPlaceActionsStore().fetchAll`, `PlacedAction.jobs[].characterName` répartis par `LaunchJobSplitter` sur les slots libres).

## Contexte

L'alerte « N slots libres » du tableau de bord de l'Industrie (`IndustryDashboard.vue`, id `free-slots`) ouvre aujourd'hui le suivi des slots. Elle ne dit pas quoi lancer.

## Règles

R1. Un clic sur l'alerte ouvre sous la liste des alertes le panneau « Remplir les slots libres » (`FillFreeSlotsPanel.vue`, `data-testid="fill-free-slots"`), relit `GET /industry/place-actions` (tous projets) et reste ouvert jusqu'à un second clic. Le suivi des slots reste atteignable par un lien du panneau (même intention de navigation `slots` qu'avant).

R2. Slots libres d'un personnage et d'un type (fabrication, réaction, science) = `max − used` de `SlotTrackerCharacter.slots` ; `max` nul (compétences inconnues) = inconnu, jamais 0. Même définition que `DoctrineFreeJobSlots` : slots du personnage moins jobs ESI actifs, tous projets confondus. Un personnage sans aucun slot libre connu n'est pas listé.

R3. Par personnage listé : ses slots libres par type, puis les lignes de lancement prêtes qui lui sont réparties : les actions `launch_job` (tous projets) dont un `jobs[].characterName` est son nom, une ligne par action avec produit, projet, station, et sa répartition « n × runs + … » (`launchJobSplitOf`). Puis ses suggestions du suivi des slots (`freeSlots[].suggestion`, ex. inventer un produit), avec type de slot et runs.

R4. Si le total des jobs répartis à un personnage dépasse ses slots libres de fabrication plus de réaction (connus), le panneau l'avertit : « n jobs répartis pour m slots libres » (la répartition de chaque projet est faite séparément, la somme peut dépasser).

R5. Section « Sans personnage » : les actions `launch_job` dont aucun job n'a de personnage (liste vide ou `characterName` nul), sans ligne de répartition. Rien à lancer nulle part : message « Aucune ligne de lancement prête ».

R6. Chargement et erreur de lecture affichés dans le panneau ; les slots, déjà lus par le tableau de bord, s'affichent sans attendre.

## Exemples

| Personnage | Libres | Lignes répartis | Résultat |
|---|---|---|---|
| A | fabrication 3 | 2 lancements (1 + 2 jobs) | liste 2 lignes, pas d'avertissement |
| B | fabrication 1, réaction 1 | 3 jobs | avertissement « 3 jobs répartis pour 2 slots libres » |
| C | aucun | 1 job | non listé |
| D | science 2, suggestion « inventer X 77 runs » | aucune | libres science 2, suggestion |
| E | compétences inconnues (`max` nul) | — | non listé |

## Hors périmètre

Lancer un job, écrire dans le jeu, réaffecter une répartition, filtrer par station ou par accès, fabrication-réaction par ligne (l'action ne porte pas son activité : les jobs répartis se comptent contre fabrication plus réaction).

## Décisions

D1. Panneau sous les alertes plutôt que page ou modale : même écran, pas de route.
D2. Slots libres = slots moins jobs ESI actifs, tous projets confondus (recommandation du journal #1737, option 1).
D3. L'action ne porte pas son activité : les lignes se rattachent au personnage par la répartition du serveur, jamais devinées côté front.
