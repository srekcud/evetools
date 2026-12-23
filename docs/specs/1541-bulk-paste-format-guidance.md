# #1541 — Collage en lot : expliquer le format et pointer le champ fautif

Base `origin/main` (5d4927e52), circuit `m`, mode nuit. Front seul, aucun changement d'API ni de back-end. Maquette : `.claude/tasks/bulk-paste-format-mockup-2026-12-23.html` (colonne « Proposé »).

## Contexte

Mode « Coller en lot » de `NewProjectModal.vue`, parser `bulkPasteLines.ts` (`parseBulkLine`, `BULK_LINE_PATTERN`). Le rappel sous la zone de texte est en dur et en anglais (`ItemName ME TE xRuns [*Copies]`) ; ses crochets veulent dire « facultatif » mais sont recopiés tels quels. Un joueur a collé `Nomad 5 10 1 [3]` et a reçu le message générique, sans savoir quel morceau était faux.

## Règles

R1. **Format accepté inchangé.** `BULK_LINE_PATTERN` et les bornes (`MAXIMUM_MATERIAL_EFFICIENCY`, `MAXIMUM_TIME_EFFICIENCY`, `MINIMUM_RUNS`, `MAXIMUM_RUNS`, `MINIMUM_BLUEPRINT_COPIES`, `MAXIMUM_BLUEPRINT_COPIES`) ne changent pas. `[3]` et `(3)` restent invalides.

R2. **Anatomie du format.** La ligne « Format : … » est remplacée par un bloc qui découpe la ligne d'exemple `Ogre II 2 4 x10 *5` en cinq champs, chacun avec son nom et sa règle :
- Item : nom exact du produit ;
- ME : 0 à `MAXIMUM_MATERIAL_EFFICIENCY` ;
- TE : 0 à `MAXIMUM_TIME_EFFICIENCY` ;
- Runs : `MINIMUM_RUNS` à `MAXIMUM_RUNS`, le `x` est facultatif ;
- Copies : facultatif, `MINIMUM_BLUEPRINT_COPIES` à `MAXIMUM_BLUEPRINT_COPIES`, 1 par défaut, toujours écrit avec `*`.
Les bornes viennent des constantes, jamais en dur dans le texte. Une phrase de lecture suit (« 5 blueprints d'Ogre II en ME 2 / TE 4, de 10 runs chacun »), puis trois exemples : `Ferox 2 4 x100`, `Ishtar 4 8 50`, `Ogre II 2 4 x10 *5`. Aucun crochet dans le bloc. Tout passe par l'i18n (FR et EN). Chaque champ a sa couleur (item cyan, ME violet, TE bleu, runs vert, copies ambre en bordure pointillée), reprise en R4.

R3. **Copies mal écrites.** Une ligne `<Item> <ME> <TE> [x]<Runs> [N]` ou `<Item> <ME> <TE> [x]<Runs> (N)` (espaces tolérés dans les crochets ou parenthèses) est rejetée avec une raison dédiée, qui porte le morceau fautif tel que tapé et la ligne corrigée : mêmes item, ME, TE et runs tels que tapés (le `x` est gardé s'il y était), puis ` *N`. Les contrôles de bornes de `parseBulkLine` s'appliquent d'abord (même ordre qu'aujourd'hui : ME, TE, runs, copies) : une ligne `Ishtar 12 8 x50 [3]` est rejetée pour son ME.

R4. **Ligne invalide découpée.** Pour une ligne invalide dont la structure est reconnue (rejet de borne ou R3), le résultat affiche la ligne découpée en champs, aux couleurs de R2, et le champ fautif est mis en évidence (bordure et soulignement rouges) :
- rejet ME → champ ME ; TE → champ TE ; runs → champ runs ; copies → champ copies ;
- R3 → le morceau `[N]` ou `(N)`.
Le champ fautif est exposé dans le DOM (`data-faulty-field`) pour les tests. Une ligne au format non reconnu garde l'affichage actuel (ligne brute + message générique).

R5. **Message R3.** « « [3] » n'est pas reconnu : les copies s'écrivent avec une étoile, *3 », puis « Vouliez-vous dire Nomad 5 10 1 *3 ? » et le bouton « Corriger » existant (`bulkCorrect`).

R6. **Correction R3.** « Corriger » remplace, dans la zone de texte, la ligne fautive par la ligne corrigée, puis analyse cette seule ligne comme `parseBulkText` (recherche de l'item comprise) : son résultat remplace celui de la ligne fautive (reconnue → items ajoutés et ligne retirée de la zone, inconnue → suggestion d'item, invalide → raison). Les autres résultats ne bougent pas.

R7. **Message générique sans crochets.** `bulkInvalidFormat` devient « Format attendu : NomItem ME TE xRuns, puis *Copies si besoin » (EN : « Expected format: ItemName ME TE xRuns, then *Copies if needed »).

## Exemples (tests)

| # | Ligne collée | Résultat attendu |
|---|---|---|
| 1 | `Nomad 5 10 1 [3]` | invalide, raison copies mal écrites, fautif `[3]`, corrigée `Nomad 5 10 1 *3` |
| 2 | `Nomad 5 10 x1 (3)` | invalide, fautif `(3)`, corrigée `Nomad 5 10 x1 *3` |
| 3 | `Ogre II 2 4 x10 [ 5 ]` | invalide, fautif `[ 5 ]`, corrigée `Ogre II 2 4 x10 *5` |
| 4 | `Ishtar 12 8 x50` | invalide, raison ME, champ fautif ME (`12`) |
| 5 | `Ishtar 12 8 x50 [3]` | invalide, raison ME (bornes avant R3) |
| 6 | `Ferox 2 4 x0` | invalide, raison runs, champ fautif runs |
| 7 | `Ferox 2 4 x10 *101` | invalide, raison copies, champ fautif copies |
| 8 | `Ferox lots of runs` | invalide, format générique, pas de découpage |
| 9 | `Nomad 5 10 1 [3]` puis « Corriger », Nomad connu | zone de texte sans la ligne, 3 items Nomad ME 5 TE 10 1 run, résultat « Reconnue » |
| 10 | `Ogre II 2 4 x10 *5` | reconnue, inchangé |
| 11 | ouverture du mode « Coller en lot » | le bloc d'anatomie montre les 5 champs avec les bornes 10, 20, 100000, 100, et aucun `[` |

## Cas limites

- Nom d'item avec chiffres ou espaces (`Ogre II`, `Capital Armor Plates`) : le découpage suit la capture du nom de `BULK_LINE_PATTERN`.
- `[0]` ou `[101]` : R3 s'applique (corrigée `*0`, `*101`), la ligne corrigée est rejetée ensuite pour ses copies, à la correction.
- Ligne Windows (`\r\n`) : inchangé, `splitBulkLines` les gère.

## Accès et fraîcheur

Aucun : calcul local au navigateur, la seule requête reste la recherche d'item existante.

## Tests existants

- `newProjectModalBulkPaste.spec.ts` « reports a line that does not follow the format… » : attend `Expected format: ItemName ME TE xRuns`, toujours vrai avec R7.
- Aucun autre test contredit.

## Hors périmètre

- Accepter de nouvelles syntaxes (`[3]`, `x3` final) dans le parser.
- Exemples cliquables, aperçu en direct pendant la frappe.
- Modes « Ajouter un item » et « Depuis un modèle ».

## Décisions (mode nuit)

- D1. La correction R3 réutilise le bouton « Corriger » plutôt qu'un bouton dédié (recommandation, cohérent avec la maquette).
- D2. Pas de terme de glossaire ajouté : « collage en lot » reste un libellé d'interface.
