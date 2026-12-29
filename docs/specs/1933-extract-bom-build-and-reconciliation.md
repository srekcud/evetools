# Spec — Extraire la construction et la réconciliation de la BOM de IndustryProjectService (#1933)

## Contexte

`src/Service/Industry/Project/IndustryProjectService.php` (1 160 lignes, 13 dépendances) mêle création de projet, construction et réconciliation de la BOM, planification (`planOf`, `planWithIntermediateStockOf`, `planWithPurchasesOf`) et lectures utilisateur (`ownedBlueprintsOf`, `structuresOf`, `favoriteSystemsOf`). La réconciliation décide quelles **lignes de BOM** survivent à un recalcul quand des membres ont déjà apporté : c'est la règle la plus risquée du projet. Refactor pur, **aucun comportement ne change** (quantités, clés de ligne, ordre des lignes, messages d'erreur, requêtes). Strangler (ADR-0009) : l'ancien appelant garde sa signature, comme #1932.

Contrainte deptrac : `IndustryApplication` ne voit que `IndustryDomain` (pas d'`Entity`, pas de `Repository`). Le cas d'usage de réconciliation est donc **pur**, sur des instantanés de lignes ; l'adaptateur entités ↔ instantanés vit en `Service`. Termes du glossaire tels quels : BOM, ligne de BOM, ligne de copie, run, quantité. Aucun terme ajouté.

## Découpage cible

| Classe | Couche | Reprend de `IndustryProjectService` |
|---|---|---|
| `BomReconciliation` (+ `ExistingBomLine`, `PlannedBomLine`, `BomReconciliationPlan`, `BomLineKey`) | `App\Industry\Application`, sans I/O | appariement par rang, refus de retirer une ligne travaillée, refus de couper une ligne sous son avancement, clé de ligne (`groupByLineKey`, `lineKeyOf`, `assertNoWorkedLineIsDropped`, `assertNoLineIsCutBelowItsProgress`, tri de `reconcileBomLines`) |
| `BlueprintCopyPacking` | `App\Industry\Application`, pur | `copiesFirstFitDecreasing` (rangement des runs de jobs dans des copies d'au plus le plafond de runs d'un BPC) |
| `ProjectProductionPlanning` | `App\Service\Industry\Project` | `planOf`, `planWithIntermediateStockOf`, `planWithPurchasesOf`, `plannedProductionOf`, `plannedProductionWithBlacklistOf`, `ownedBlueprintsOf`, `structuresOf`, `favoriteSystemsOf`, `targetsOf`, `identicalProductGroupsOf`, `targetEfficiencyOf`, `runsLeftAfterStock`, `inventedCopyRunsOf`, `workStructuresOf`, `resolveBlacklistedTypeIds`, `idOf`, `isReaction` |
| `ProjectBomBuilder` | `App\Service\Industry\Project` | `buildBom` et tout ce qu'elle seule appelle : lignes de job, lignes couvertes, stock consommé, copies et inventions T2 (`replaceT2BlueprintCopiesByInventions`, `copyLinesOf`, `blueprintCopyMaxRunsOf`, clés de copie), noms de types, adaptateur de réconciliation (lit `contributedLineIdsOf`, construit les instantanés, applique le plan : `addBomItem`, mise à jour en place, `removeBomItem`) |
| `IndustryProjectService` | `Service`, façade | garde `createProject`, `bomPriceSource`, `MAX_BOM_LINES`, `buildBom` et les méthodes de planification et de lecture **en délégation pure** (même signature, même type de retour, même docblock de forme) ; ses dépendances tombent à `ProjectProductionPlanning`, `ProjectBomBuilder`, `InventionService`, `Decryptors`, `IndustryActivityProductRepository`, `EntityManagerInterface` |

Les helpers partagés entre création de projet, planification et BOM (`decryptorChosenFor`, `t1ProductTypeIdOf`, `activityTypeOf`, `plannedStructureOf`, `plannedStructureStatusOf`) vont dans la classe qui les utilise le plus ; un helper utilisé par deux classes devient une méthode publique de l'une d'elles ou une petite classe `Service` dédiée, au choix de l'implémenteur, sans dépendance circulaire (`ProjectBomBuilder` dépend de `ProjectProductionPlanning`, jamais l'inverse).

## Règles

- **R1.** `BomReconciliation::decide(list<ExistingBomLine> $existing, list<PlannedBomLine> $planned, bool $refuseToDropWorkedLines): BomReconciliationPlan` ne touche ni entité, ni dépôt, ni horloge. `ExistingBomLine` porte : identifiant, clé de ligne, nom du type, runs, quantité requise, quantité remplie, `isJob`, `carriesContribution`, `hasLinkedWork` (jobs liés, achats ou marque non vides), runs liés à des jobs ESI, runs marqués (`null` sans marque). `PlannedBomLine` porte : clé, nom du type, runs, quantité requise.
- **R2.** Clé de ligne : matériau `material:<typeId>` ; job `job:<typeId>:<activité>:<groupe>:<ME>:<TE>`. Deux lignes de même clé forment un groupe.
- **R3.** Tri des existantes d'un groupe : runs décroissants, puis ligne portant une contribution d'abord, puis identifiant croissant ; tri des planifiées : runs décroissants (tri stable). La ligne de rang *n* du plan met à jour l'existante de rang *n* ; sans existante à ce rang, elle est ajoutée.
- **R4.** Existante sans planifiée de même rang : retirée, sauf si elle porte une contribution (elle est gardée telle quelle).
- **R5.** Avec `refuseToDropWorkedLines`, une existante sans rang planifié qui porte un job lié, un achat, une marque ou une contribution lève `\RuntimeException` : `The line "<nom>" carries a linked job, a purchase or a contribution and cannot be removed from the plan.`
- **R6.** Avec `refuseToDropWorkedLines`, un appariement qui coupe une ligne sous son avancement lève : matériau dont `remplie > requise` → `The line "<nom>" has already received <remplie>, more than the <requise> the plan now needs.` ; job dont les runs liés dépassent les runs planifiés → `The line "<nom>" has <n> runs linked to ESI jobs, more than the <m> the plan now needs.` ; job dont les runs marqués dépassent les runs planifiés → `The line "<nom>" has <n> runs marked, more than the <m> the plan now needs.` Les refus sont levés avant toute mutation (le plan n'est pas rendu, rien n'est appliqué). Sans le drapeau, aucun refus : les lignes sont mises à jour ou gardées.
- **R7.** `BomReconciliationPlan` rend, dans l'ordre d'application d'aujourd'hui : mises à jour (identifiant existant → indice du planifié), ajouts (indices, dans l'ordre des groupes puis des rangs), retraits (identifiants). L'adaptateur applique dans cet ordre ; mise à jour en place inchangée (`updateLineInPlace` : nom et quantité requise toujours ; job : runs, parent, structure prévue, statut, surplus ; matériau : prix estimé).
- **R8.** `BlueprintCopyPacking::pack(list<int> $runsByJobLine, int $maxRuns): list<array{runs: int, firstIndex: int}>` : runs triés décroissants (stable), chaque job placé dans la première copie où `copie + runs ≤ max`, sinon nouvelle copie ; `firstIndex` est l'indice (dans l'entrée) du premier job placé dans la copie. `copyLinesOf` s'en sert et reconstruit les mêmes lignes qu'avant.
- **R9.** `ProjectBomBuilder::buildBom` garde ses gardes : projet terminé → `\RuntimeException('The BOM of a completed project cannot be rebuilt.')` ; plan en cours de calcul → `PlanComputationInProgress` ; plus de `MAX_BOM_LINES` (5 000) lignes → même erreur, BOM et contributions intactes ; `markPlanReady()` appelé à la fin seulement si tout a réussi.
- **R10.** Aucun comportement ne change : mêmes requêtes (stock d'intermédiaires lu une fois, lignes contribuées lues une fois, sauf BOM vide qui ne lit rien), même ordre des lignes ajoutées, mêmes exceptions, mêmes messages. Les `?? ` et `try/catch` existants sont repris tels quels ; tout défaut constaté va au journal, pas corrigé ici.
- **R11.** Câblage par autowiring ; aucune déclaration manuelle dans `config/services.yaml` sauf échec. Les appelants de `IndustryProjectService` (processors, providers, `ProjectContributionService`, handler, démo, une vingtaine de fichiers) ne changent pas dans ce lot ; migration appelant par appelant et suppression de la façade : lots ultérieurs.
- **R12.** Pas de commentaire dans le code. Les classes de calcul pur sont `final readonly class`. Doc : `docs/glossary.md` et `docs/modules/industry.md` mis à jour là où ils citent `IndustryProjectService::buildBom()` ou `::copyLinesOf()` (nouveaux emplacements).

## Signatures figées (les tests verrouillés les construisent)

- `ExistingBomLine(string $id, string $key, string $typeName, int $runs, int $requiredQuantity, int $fulfilledQuantity, bool $isJob, bool $carriesContribution, bool $hasLinkedWork, int $linkedRuns, ?int $markedRuns)` ; `PlannedBomLine(string $key, string $typeName, int $runs, int $requiredQuantity)` ; `BomReconciliationPlan(array $updates, array $additions, array $removals)` avec `updates: list<array{existingId: string, plannedIndex: int}>`, `additions: list<int>`, `removals: list<string>` ; `BomLineKey::material(int $typeId): string` et `BomLineKey::job(int $typeId, string $activityType, string $jobGroup, int $meLevel, int $teLevel): string`. Les indices de `PlannedBomLine` sont ceux de la liste passée à `decide`.
- `ProjectProductionPlanning(ProductionPlanning, UserProductionStructures, EntityManagerInterface, InventionService, IndustryActivityProductRepository, IndustryProjectContributionRepository, IndustryUserSettingsRepository, OriginalBlueprintFinder, Decryptors)` ; `plannedProductionOf` et `identicalProductGroupsOf` publiques.
- `ProjectBomBuilder(ProjectProductionPlanning, JitaMarketService, EntityManagerInterface, InventionService, IndustryActivityProductRepository, IndustryActivityRepository, IndustryProjectContributionRepository, OriginalBlueprintFinder, Decryptors, BlueprintCatalog, ProjectInventorSkills, BomReconciliation)`.
- `IndustryProjectService(ProjectProductionPlanning, ProjectBomBuilder, InventionService, Decryptors, IndustryActivityProductRepository, EntityManagerInterface)`.

## Exemples chiffrés (tests rouges de `BomReconciliation` et `BlueprintCopyPacking`, sans base)

| Entrée | Sortie attendue |
|---|---|
| 1 existante `material:34`, 1 planifiée même clé, requise 100 → 120, drapeau faux | 1 mise à jour, 0 ajout, 0 retrait |
| 0 existante, 2 planifiées de clés différentes | 2 ajouts dans l'ordre d'entrée |
| 1 existante sans contribution, 0 planifiée, drapeau faux ou vrai | 1 retrait |
| 1 existante avec contribution, 0 planifiée, drapeau faux | 0 retrait, 0 mise à jour (gardée) |
| 1 existante avec contribution (ou job lié, achat, marque), 0 planifiée, drapeau vrai | `RuntimeException` R5, nom du type dans le message |
| matériau existant rempli 150, planifié requis 100, drapeau vrai | `RuntimeException` « has already received 150, more than the 100 » ; drapeau faux : 1 mise à jour |
| job existant liés 28 runs, planifié 10 runs, drapeau vrai | « has 28 runs linked to ESI jobs, more than the 10 » |
| job existant marqué 4 runs, planifié 3 runs, drapeau vrai | « has 4 runs marked, more than the 3 » |
| même clé : existantes runs 5 et 3 ; planifiée runs 4 | la planifiée met à jour l'existante de 5 runs ; celle de 3 est retirée (sans contribution) |
| même clé : existantes runs 3 (contribuée) et 3 (non) ; planifiée 3 | la planifiée met à jour la contribuée (rang), l'autre est retirée |
| `pack([10, 5, 5], 10)` | `[{runs: 10, firstIndex: 0}, {runs: 10, firstIndex: 1}]` |
| `pack([4, 4, 4], 10)` | `[{runs: 8, firstIndex: 0}, {runs: 4, firstIndex: 2}]` |
| `pack([], 10)` | `[]` |

Les chaînes exactes des messages et l'ordre du plan se relèvent sur le code actuel avant le déplacement, jamais sur ce tableau s'ils divergent.

## Tests existants

Les tests de caractérisation qui passent par `IndustryProjectService` (`IndustryProjectServiceBlacklistSwitchTest`, `IndustryProjectServiceTest`, `GroupIndustryBomGoldenCharacterizationTest`, `GroupIndustryBomPersistenceTest` en Integration, `IndustryProjectServiceOwned*Test`, `BuildsProjectServiceOnGoldenSde`) couvrent déjà les trois cas de l'issue (recalcul sans apport, ligne contribuée retirée refusée, ligne coupée sous son avancement refusée) et **restent verts sans changer une assertion**. Seule leur construction change : un helper de test `ProjectServiceFactory::create(...)` reprend les 13 arguments actuels et assemble `ProjectProductionPlanning`, `ProjectBomBuilder` et la façade ; les 6 sites `new IndustryProjectService(` l'appellent à la place.

## Hors périmètre

Migrer les appelants vers `ProjectProductionPlanning` ou `ProjectBomBuilder` ; supprimer la façade ; découper `ProjectChainBuilder` (670 lignes) et `ProjectContributionService` (638 lignes) ; corriger un défaut de la BOM ; toucher aux entités, migrations, endpoints, front.

## Décisions (mode nuit, recommandation retenue)

- Le cas d'usage est pur sur instantanés (deptrac interdit `Entity` en Application) plutôt qu'un service `Service` appelé « Application » : seul le calcul de décision vit en Application, l'adaptateur en `Service`.
- Façade conservée avec délégation pure (comme #1932) : l'issue dit « garde l'orchestration ou disparaît » ; la disparition attend la migration des appelants.
- La note de câblage de l'architecte est remplacée par cette spec (dépendances et harnais décrits ci-dessus) ; pas de sous-agent `architect`.
