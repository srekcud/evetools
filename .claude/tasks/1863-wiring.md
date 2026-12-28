# #1863 : câblage (lecture groupée des parts du plan)

Spec : `docs/specs/1863-project-plan-reads.md`. Les points marqués [essayé] ont été vérifiés sur un prototype jetable hors dépôt (supprimé, base isolée supprimée).

## Backend : composition

- `ProjectPlanReadsProvider` reçoit les quatre providers typés `ProviderInterface`, chacun avec `#[Autowire(service: …Provider::class)]`. Ils sont `final readonly`, donc non stubables : le type interface permet les stubs en unitaire (« part non demandée = provider jamais appelé »).
- Appel : `provide($operation, ['projectId' => …], [])`. Le contexte vide est obligatoire : `ProjectSourcingDecisionsProvider` lit `buy`/`build` dans `$context['request']`, et `plan-reads?buy=…` changerait la part. Les trois autres ignorent l'opération et le contexte.
- Avant les parts, le provider groupé refait lui-même utilisateur, projet, `assertAcceptedMember`, puis valide `parts`. Chaque part refait ce contrôle : `find()` sort de l'identity map, `assertAcceptedMember` coûte une requête par part pour un non-propriétaire. À accepter plutôt que d'extraire la logique.
- Attraper `UnprocessableEntityHttpException` seulement, autour de `workStations` et `sourcingDecisions`. `$e->getMessage()` est le `detail` du 422 [essayé].
- Ordre : quantités, puis courses si règle 7. Le comptage des `locationId` distincts non nuls se fait sur `stations` des ressources rendues (`stations` peut être `null`) ; aucun équivalent PHP de `isMultiStation` trouvé.
- `parts[]=x` : `getString` lève déjà un 400 (Symfony `InputBag`).

## Backend : sérialisation

- **Ne pas typer les parts avec les ressources + `readableLink`** : 400 « Unable to generate an IRI for the item of type ProjectWorkStationsResource », en `json` comme en `ld+json` [essayé]. `AbstractItemNormalizer` retire `uri_variables` du contexte enfant et l'IRI de la part exige `{projectId}`.
- Solution : propriétés `?array`, remplies par `get_object_vars($resource)` (`array_map` pour les quantités). Les quatre ressources sont plates (scalaires et tableaux, ni `SerializedName` ni groupe), donc aucune logique dupliquée. JSON identique aux quatre endpoints en `application/json` [essayé].
- Format réel du front : il n'envoie pas d'`Accept`, la réponse est en `ld+json`. L'endpoint existant y ajoute `@context/@id/@type`, et une enveloppe `member` pour les quantités ; la part groupée ne les a pas. Après `parseApiResponse` les deux sont égaux [essayé]. L'égalité stricte de la règle 4 se teste donc en `application/json`.
- `errors` : propriété `\ArrayObject` et contexte `['skip_null_values' => false, 'preserve_empty_objects' => true]` donnent `{}` ; sans `preserve_empty_objects`, `[]` [essayé]. Les listes vides des parts restent `[]`.
- Resource : `uriVariables` avec `Link(fromClass: IndustryProjectResource::class)` (contrôlé par `IndustrySubResourceUriVariablesTest`), `security: is_granted('ROLE_USER')`.

## Portée mémoire

- `ReadScopeMemory::within` compte la profondeur et ne vide qu'au retour à 0 : les `within` des parts s'imbriquent sans perte, y compris après une exception. `remember` ne garde rien si le calcul lève.
- Pas de contamination par le plan : `ProjectJobMaterialNeedsLoader::planOf` mémorise le plan (ou `null` si échec) sous `project-plans`, lu par quantités et courses. `workStations` et `sourcingDecisions` passent par `IndustryProjectService` directement : ils gardent leur exception, donc leur message. Vérifié sur un plan impossible, quatre parts [essayé]. Ne pas les faire passer par le loader : le message serait perdu.
- `loadBomLineCollections` ne charge que les collections non initialisées : `['jobMatches']` puis `['jobMatches','purchases']` = une requête par table au total. Aucune part n'écrit ni ne vide l'EntityManager.
- **Gain limité à connaître** : `ProjectHaulLegs::of` rappelle `ProjectStationQuantities::of`, qui n'est pas mémorisé. Seul le plan est partagé ; lectures de containers, transferts et calculateur tournent deux fois. Pour supprimer ce doublon : `remember('project-station-quantities', <id projet>)` dans `ProjectStationQuantities::of` (résultat immuable, indépendant du lecteur). Le constructeur change alors : `BuildsOverviewReadGraph` (l. 450) et `UnlocatedContainerHaulLegsTest` (l. 289) à adapter.

## Front

- `stationQuantities.ts`, `transportLegs.ts`, `projectSetup.ts` : garder jetons, `loading` et `error` ; ajouter un paramètre « lecture » (défaut : endpoint actuel). L'appel groupé est une seule promesse, chaque store en consomme sa part. Un échec réseau met alors les deux stores en erreur sans code en plus ; `errors.<part>` non vide devient `throw new Error(message)`.
- `transportLegs` : la lecture groupée ne passe pas par `shareRead`, sinon une réponse en cours plus ancienne gagne. `null` reçu = `legs: null`, sans erreur.
- `projectSetup` : prendre le jeton `latestDecisionsRequest` au lancement et poser `baselineTotal` comme aujourd'hui. `fetchWorkStations` n'a **pas** de jeton : en ajouter un, la spec le suppose déjà là.
- `ProjectSetup.vue` : remplacer le corps de `readSetupData()` ; `updateSourcingPicks` et `changePolicy` inchangés.
- `GroupIndustryDetail.vue`, `readFlow` : si `stationQuantities` est voulu et `showsTransportSection(project.value.status)`, appel groupé à la place des deux lignes. Ne pas tester `transportShown` : il est faux avant la première lecture.
- `watch(transportShown)` : ne lire que si `legs === null && !loading && error === null`. `loading` est nécessaire, car le watcher peut passer entre l'arrivée des deux parts. Le watcher reste utile quand le statut passe à un statut avec transport après une lecture simple [essayé].

## Harnais

| Besoin | Fourniture |
|---|---|
| Projet, membre, invité, étranger, 401/403/404 | trait `BuildsIshtarGroupProject` (`actAs`, `request` en `application/json`, `errorDetail`) |
| `workStations`, `sourcingDecisions` | `ProjectSourcingDecisionsApiTest::setUp` (SDE, structure, réglages, prix, `recordEsiRequestsInsteadOfSendingThem`). **Prix à re-semer avant chaque requête, après `actAs`** : les caches de test sont vidés entre deux requêtes, sinon la comparaison échoue à tort [essayé] ; modèle : `patchWorkStations(reseedingThePrices: true)` |
| Deux stations, une course | `ProjectTransportLegsApiTest::setUp`. `work-stations` y répond **500** (« Type 12005 is missing from the SDE ») : ne pas y demander cette part [essayé] |
| Zéro station résolue (`transportLegs: null`) | `ProjectStationQuantitiesApiTest` ; une station : `ProjectTransportLegsApiTest` avec une seule structure, à vérifier |
| Plan impossible | trait Ishtar + `addItem` d'un `IndustryProjectProduct` sans blueprint (type 34) : 422 « No blueprint or reaction found for product type ID 34 » [essayé] |
| Portée unique, requêtes | `PerProjectReadScopeTest` (sonde ; son fournisseur construit par type, à étendre pour `ProviderInterface`), `ProjectReadCollectionsQueryCountApiTest` |
| Front | `answerApi` (`projectCockpitFixtures.ts`) et les `answerSetup` locaux doivent répondre à `plan-reads` |

## Tests existants qui cassent

Backend : aucun attendu (endpoints inchangés), sauf les deux constructeurs ci-dessus si les quantités sont mémorisées. Front [essayé, suites `views/GroupIndustry`, `stores`, `components/group-industry`] :

- Bouchon seul (réponse par défaut `[]`) : `…FlowCardDetail`, `…CardDeepLink`, `…IskBand`, `projectSetupEditStationsView` ; verts dès que le bouchon répond. Dans ce dernier, vérifier aussi que `parts` ne contient pas `sourcingDecisions`.
- Assertion sur les chemins appelés, 20 cas : `…DeferredReads` (5), `…EventReads` (4), `…PageLoadReads` (1), `…SingleReads` (1), `…TransportSection` (3), `projectSetupEarlyReads` (3), `projectSetupView` (3). Remplacer les deux lectures par un `plan-reads`, garder le compte exact.
- Comportement changé, 1 cas : `…TransportSection` « says the legs are unknown when their read fails, and keeps the flow ». L'échec groupé touche aussi les quantités et masque la section. À réécrire selon la question 1.

## Questions de spec ouvertes

1. « Les deux sections en erreur » : `transportShown` exige `stationQuantities.error === null`, donc la section transport disparaît et seul le message des quantités s'affiche. Recommandé : l'accepter et le dire dans la spec.
2. Latence : work-stations et sourcing partent aujourd'hui en parallèle (679 et 437 ms) ; groupés, ils s'enchaînent. De même le flux attendra les courses. Le total serveur baisse, l'attente à l'écran peut monter : mesurer avant de brancher la page de préparation.
3. Une erreur 500 d'une part (type absent du SDE) fait échouer toute la réponse ; aujourd'hui l'autre part reste affichée. Recommandé : 500 global, sans masquer l'erreur.
4. `ProjectStartupChoices.vue` (section BOM de la page projet) lit aussi `work-stations` et `sourcing-decisions` : l'écart noté dans la spec est inexact. L'inclure ou l'écrire hors périmètre.
5. Mémoriser les quantités dans la portée (voir « Gain limité ») : recommandé, sinon le doublon cité en contexte demeure.
6. `parts=` vide : 400 ou les quatre ? Recommandé : 400, seule l'absence du paramètre vaut « toutes ».
