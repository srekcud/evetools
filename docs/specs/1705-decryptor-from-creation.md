# #1705 — The decryptor accepted at project creation is applied to the invention plan

Mode nuit : spec validée en autonomie. Circuit M. Lié : #1205 (choix du décrypteur sur le projet, déjà en main), #1576 (même symptôme, voir « Hors périmètre »), #1706 (suite empilée).

## Constat (origin/main eb76a223b)

- Le choix de décrypteur existe sur `IndustryProjectProduct::inventionDecryptorTypeId` (par type final), appliqué par `ProjectInventionDecryptorChoices::change()` puis `buildBom()` : la ligne d'invention du plan compte déjà les tentatives et consomme le décrypteur (`IndustryProjectService::replaceT2BlueprintCopiesByInventions`).
- Perte 1 : à la création, rien ne transporte un décrypteur. `CreateProjectInput.items[]`, `CreateProjectData.items[]`, `IndustryProjectService::createProject`, `ProjectPrefill`, le pont `MarginBridgeActions` (Profit Analyzer, où le décrypteur est proposé puis choisi) et `NewProjectModal` ne connaissent que `inventionSourceTypeId` (le relic).
- Perte 2 : un décrypteur choisi (création ou onglet Invention) ne change pas l'ME/TE de l'objet T2. La fabrication prend `IndustryProjectProduct::meLevel/teLevel` (`targetEfficiencyOf`) : le BPC T2 obtenu par invention (ME 2 / TE 4 + modificateurs du décrypteur, `InventionOutcome::of`) n'est jamais celui du plan, donc les quantités de matériaux, les durées et les manques en aval restent calculés avec les valeurs saisies.

## Règles

1. **Création, API.** Chaque item de `POST` de création accepte `inventionDecryptorTypeId` (entier positif, optionnel, nullable). Il est enregistré sur l'`IndustryProjectProduct` avant `buildBom()`.
2. **Validation.** Un produit sans invention (`InventionCatalog`/`getInventionData` nul), ou un type qui n'est pas un décrypteur du SDE : refus 400 avant toute écriture, projet non créé. Avec « exclure l'invention », le décrypteur est refusé aussi (aucune invention à décrypter) : 400.
3. **ME/TE du BPC inventé.** Quand un décrypteur est choisi pour un objet T2 inventé (invention non exclue), l'ME et le TE de l'objet deviennent ceux du BPC obtenu : `InventionOutcome::of(baseRuns, décrypteur)` (ME 2 + modificateur, TE 4 + modificateur). Valable à la création (la valeur du décrypteur l'emporte sur l'ME/TE envoyés pour cet item) et à chaque changement par `ProjectInventionDecryptorChoices::change()`.
4. **Retrait.** Retirer un décrypteur précédemment choisi (`null`) remet l'ME/TE de l'objet à ceux d'une invention sans décrypteur (2 / 4). Un objet qui n'a jamais eu de décrypteur garde son ME/TE saisi tant qu'aucun décrypteur n'est choisi.
5. **Aval.** Après un choix ou un changement, `buildBom()` est relancé (déjà le cas) : les lignes de fabrication du T2 portent l'ME/TE du BPC obtenu, les quantités de matériaux et le sourcing suivent, la ligne d'invention et le décrypteur consommé restent ceux de #1205.
6. **Pont du Profit Analyzer.** « Créer un projet » transmet `decryptorTypeId` : le décrypteur sélectionné dans le tableau d'invention, sinon le meilleur (`bestDecryptorIndex`, marge la plus haute connue), sinon rien. Le décrypteur « aucun » sélectionné explicitement est transmis comme absence.
7. **Assistant de création.** `ProjectPrefill` et les items de `NewProjectModal` portent `inventionDecryptorTypeId` ; le modal l'affiche en lecture seule sur la ligne de l'objet (nom du décrypteur via `useTypeNames`, ME/TE préremplis du BPC obtenu) et l'envoie dans la création. Une saisie manuelle de l'ME/TE d'un item avec décrypteur reste possible mais le serveur applique la règle 3.
8. **Collage en masse.** Une ligne collée (`Nom ME TE xN`) ne porte pas de décrypteur : comportement inchangé.

## Exemples chiffrés (golden de test : Attainment ME −1 / TE +4, Augmentation ME −2 / TE +2, Optimized Attainment ME +1 / TE −2)

| Création, objet T2 inventé | ME/TE envoyés | Décrypteur | ME/TE de l'objet après création |
|---|---|---|---|
| Hail L | 5 / 10 | Optimized Attainment | 3 / 2 |
| Hail L | 5 / 10 | aucun, jamais choisi | 5 / 10 |
| Hail L, « exclure l'invention » | 5 / 10 | Attainment | refus 400 |
| Rifter (T1) | 10 / 20 | Attainment | refus 400 |
| Hail L (type 34 = pas un décrypteur) | 5 / 10 | 34 | refus 400 |

| Changement sur un projet existant (Hail L) | Avant | Après |
|---|---|---|
| Attainment choisi | 5 / 10 | 1 / 8 |
| Attainment puis Augmentation | 1 / 8 | 0 / 6 |
| Augmentation puis `null` | 0 / 6 | 2 / 4 |
| Même décrypteur redemandé | inchangé, pas de `buildBom` | inchangé |

Le plan : avec Attainment, la fabrication de Hail L utilise ME 1 / TE 8 (et non 5 / 10) ; le nombre de tentatives et le décrypteur consommé sont ceux de #1205.

## Cas limites

- Plusieurs lignes du même type final : le choix est par type (règle de #1205) ; l'ME/TE de toutes les lignes de ce type est mis à jour.
- Projet démarré (publié, en cours) : l'ME/TE change aussi ; `buildBom(refuseToDropWorkedLines: true)` refuse comme aujourd'hui si des lignes travaillées disparaîtraient, et le choix est alors annulé (ME/TE compris).
- Rollback : si `buildBom()` échoue, le décrypteur et l'ME/TE précédents sont restaurés.
- Projet terminé : refus inchangé (400).

## Hors périmètre

- #1706 (un choix pour tous les BPC d'une ligne d'invention) : PR suivante.
- #1576 : le plan d'invention d'un « Nomad 5 10 » collé sans décrypteur reste à 2 / 4 par conception tant qu'aucun décrypteur n'est choisi ; la partie « choisir un décrypteur donne ME 5 / TE 10 » est couverte ici. Pas de `Closes #1576`.
- Aucun champ, réglage, route ou écran retiré. Pas de migration (`inventionDecryptorTypeId` existe).

## Décisions prises en autonomie

- Le décrypteur l'emporte sur l'ME/TE saisis pour un objet inventé : sinon le plan reste calculé avec une valeur qu'aucun BPC obtenu ne peut avoir.
- « Exclure l'invention » avec décrypteur : refus plutôt que silence, pour ne pas enregistrer un choix sans effet.
