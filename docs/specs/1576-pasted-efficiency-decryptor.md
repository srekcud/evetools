# #1576 (reste) — Un ME/TE saisi sur un T2 inventé choisit le décrypteur correspondant, sinon la fabrication suit le BPC inventé

Mode nuit : spec validée en autonomie. Circuit M. Décision de Sylvain (2026-12-26) qui remplace D1 et D2 du triage `.claude/tasks/1576-triage.md`. Déjà livré : PR #1789 (libellé « 1 Nomad »), PR #1723 (#1705, décrypteur choisi donne l'ME/TE du BPC obtenu).

## Constat (origin/main)

- Un seul point d'entrée de création : `CreateProjectProcessor::process` puis `IndustryProjectService::createProject`. Le collage en masse et la création unitaire envoient les mêmes `items[]`.
- `createProject` sait déjà appliquer un décrypteur transporté par `items[].inventionDecryptorTypeId` (`chooseInventionDecryptor` : tentatives, décrypteur consommé, ME/TE de l'objet = ME/TE du BPC obtenu).
- Sans décrypteur, la fabrication garde l'ME/TE saisi (`targetEfficiencyOf`) alors que le plan invente des BPC à ME 2 / TE 4 (`InventionOutcome::of`, décrypteur nul). Plan incohérent.
- `ProjectInventionDecryptorChoices::change()` (onglet Invention) change déjà le décrypteur d'un type et l'ME/TE de ses lignes (#1705).
- Les décrypteurs viennent du SDE (`Decryptors::all()`), jamais en dur.

## Règles

À la création, pour chaque item sans `inventionDecryptorTypeId`, quand l'invention n'est pas exclue (`excludesInvention` du projet faux) et que le produit a une invention (`InventionCatalog::inventionOf(typeId, inventionSourceTypeId)` non nul) :

1. **ME/TE saisi = ME/TE du BPC inventé sans décrypteur** (`InventionOutcome::of($baseRuns, null)`, soit 2 / 4) : rien ne change, pas de décrypteur, pas d'écart.
2. **Un décrypteur du SDE donne exactement l'ME/TE saisi** (`InventionOutcome::of($baseRuns, $decryptor)`, ME et TE tous deux égaux) : il est choisi d'office. L'item est traité comme si `inventionDecryptorTypeId` avait été envoyé : même chemin que `chooseInventionDecryptor` (décrypteur enregistré sur l'item, ME/TE = ceux du BPC obtenu, qui valent ceux saisis).
3. **Plusieurs décrypteurs donnent le même ME/TE** (cas réel du jeu : deux décrypteurs d'ME +1 / TE −2 de probabilité et de runs différents) : on prend celui dont le coût d'invention pour les runs demandés de l'item est le plus bas (`ProfitMarginService::analyzeInvention`, champ `inventionCost` de l'option, soit le coût par run à runs demandés égaux). Les options au coût inconnu (`null`) passent après celles au coût connu ; égalité ou aucun coût connu : le plus petit `typeId`. Le choix est noté dans « Décisions » du journal.
4. **Aucun décrypteur ne correspond** : la fabrication est alignée sur le BPC inventé sans décrypteur. L'item prend ME 2 / TE 4 (`InventionOutcome::of($baseRuns, null)`), pas de décrypteur, et il garde l'écart : `ignoredMeLevel` et `ignoredTeLevel` = ME/TE saisis.
5. **Inchangés** : item avec `inventionDecryptorTypeId` fourni (chemin #1705, avec ses refus 400) ; projet avec « Exclure l'invention » ; produit sans invention (T1, réaction) ; produit inventé par relique dont la relique n'est pas choisie (`inventionOf` nul). Les BPC déclarés possédés n'existent qu'après la création : aucun cas à traiter ici.
6. **Persistance de l'écart.** `IndustryProjectProduct` gagne deux colonnes entières nullables `ignored_me_level` et `ignored_te_level` (une migration de schéma, nullable, sans données reprises). `createProject` les enregistre pour les items de la règle 4. Tous les autres items les ont à `null`.
7. **Modifiable ensuite.** Un changement de décrypteur par `ProjectInventionDecryptorChoices::change()` (y compris `null`) remet `ignoredMeLevel` / `ignoredTeLevel` à `null` sur les lignes du type concerné : le choix explicite remplace l'écart. Un rollback de `buildBom` restitue aussi l'écart précédent. Le reste de `change()` est inchangé (vérifié : le décrypteur choisi d'office est un décrypteur ordinaire de l'item, modifiable comme un autre).
8. **Exposition.** Chaque entrée de `ProjectInventionComparator::compare()` gagne `ignoredEfficiency` : `{me, te, keptMe, keptTe}` (saisis, retenus) quand la première ligne du type porte un écart, sinon `null`. Le type frontend de l'entrée suit.
9. **Affichage.** Dans l'onglet Invention, la carte du produit affiche à côté de la pastille ME/TE un avertissement visible quand `ignoredEfficiency` n'est pas nul : FR « ME {me} / TE {te} saisis ignorés : aucun décrypteur ne les donne, la fabrication suit le BPC inventé (ME {keptMe} / TE {keptTe}). » ; EN « Typed ME {me} / TE {te} ignored: no decryptor gives them, manufacturing follows the invented BPC (ME {keptMe} / TE {keptTe}). » Clés sous `groupIndustry.invention`, FR + EN.
10. **Aide.** `frontend/src/help/{fr,en}/playbooks/t2-project.md` (étape de l'assistant de création, « sans [décrypteur], corrige-les… ») et `frontend/src/help/{fr,en}/limits/known-limits.md` (« Créer un projet part de ME 2 et TE 4 ») décrivent la nouvelle règle : décrypteur choisi d'office si l'ME/TE saisi correspond, sinon alignement sur le BPC inventé et écart signalé.
11. **Projets existants** : inchangés, aucune commande de rattrapage. Les colonnes valent `null` pour eux.

## Où ça se branche

- Nouveau service `App\Service\Industry\Project\PastedEfficiencyInventionDecryptor` (readonly, dépend de `Decryptors`, `InventionCatalog`, `ProfitMarginService`, `IndustryUserSettingsRepository`) : `resolve(User $owner, array $items, bool $excludesInvention): array` renvoie les items avec, selon la règle, `inventionDecryptorTypeId` ajouté ou `meLevel`, `teLevel`, `ignoredMeLevel`, `ignoredTeLevel` réécrits. Le calcul de correspondance ME/TE est un objet de domaine pur (`App\Industry\Domain`) testé sans base.
- `CreateProjectProcessor` l'appelle après `resolveItemTypeIds` et avant `CreateProjectData` ; ses `InvalidArgumentException` donnent un 400 comme aujourd'hui.
- `CreateProjectData.items[]` accepte `ignoredMeLevel?: ?int` et `ignoredTeLevel?: ?int` ; `IndustryProjectService::createProject` les pose sur l'item.
- Aucune autre route, aucun champ ni écran retiré.

## Exemples chiffrés (golden de test : Attainment ME −1 / TE +4, Augmentation ME −2 / TE +2, Optimized Attainment ME +1 / TE −2, plus un décrypteur de test « jumeau » à ME +1 / TE −2 pour la règle 3)

| Item T2 inventé collé | ME/TE saisis | Résultat |
|---|---|---|
| sans décrypteur | 2 / 4 | inchangé, pas d'écart |
| sans décrypteur | 1 / 8 | Attainment choisi d'office (2−1 / 4+4), ME/TE 1 / 8 |
| sans décrypteur | 0 / 6 | Augmentation choisi d'office |
| sans décrypteur | 3 / 2 | deux décrypteurs correspondent : le moins cher à l'invention |
| sans décrypteur | 5 / 10 | aucun ne correspond : ME 2 / TE 4, écart 5 / 10 |
| avec Attainment envoyé | 5 / 10 | #1705 : ME 1 / TE 8, pas d'écart |
| « Exclure l'invention » | 5 / 10 | 5 / 10 conservés, pas d'écart |
| T1 (Rifter) | 10 / 20 | inchangé |

## Cas limites

- Plusieurs lignes du même type final : la règle s'applique par ligne ; un décrypteur étant par type (#1205), si deux lignes d'un même type aboutissent à deux décrypteurs différents, le premier est gardé pour tout le type et les ME/TE des autres lignes suivent (`ProjectInventionDecryptorChoices` est la source de vérité d'un type).
- Coût d'invention inconnu pour tous les candidats : le plus petit `typeId`, sans erreur (même ME/TE, l'utilisateur peut changer dans l'onglet Invention).
- `inventionOf` renvoie nul : l'item reste inchangé.

## Hors périmètre

- Pas de conseil pour des BPC possédés (D2 d'origine) : la décision remplace D2.
- Aucun changement du collage lui-même (`bulkPasteLines.ts`), de `NewProjectModal` ni du pont du Profit Analyzer.
- Migration de schéma seulement (colonnes nullables) ; pas de reprise de données.

## Décisions prises en autonomie

- Tie-break (règle 3) : coût d'invention pour les runs demandés, repli sur le plus petit `typeId`.
- L'écart est persisté sur l'item (colonnes nullables) plutôt que recalculé : un recalcul changerait les projets existants.
- Écart affiché dans l'onglet Invention (carte du produit), seule vue d'un produit avec son ME/TE.
