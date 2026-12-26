# #1800 — Choose the market of every material without one at once

Circuit `m`, mode nuit : décisions prises sur la recommandation de l'issue. **Front seulement** : l'écriture groupée existe déjà (`POST /industry/projects/{projectId}/setup`, champ `markets`, une transaction, un seul rebuild, 500 types au plus, propriétaire ou admin, publication Mercure `industry-project` par `BomLineMarkNotifier::notifyProjectChanged`). Le multibuy par marché de la page À faire (#1303, #1333) existe et n'est pas touché.

## Contexte

Une ligne d'achat dont le marché n'est pas enregistré tombe dans le groupe de lieu « Marché non choisi » (`ActionPlace::UNKNOWN_MARKET_NOT_CHOSEN`, `TodoPlaceGroup`), sans multibuy. Le joueur choisit aujourd'hui le marché ligne par ligne (étape 3 de l'assistant) avant que le multibuy puisse regrouper.

## Règles

R1. Le groupe de lieu « Marché non choisi » du panneau À faire d'une page projet (`ProjectFlowActions`, `project-scoped`) affiche, sous son titre, une ligne « Tout acheter à » avec deux boutons : `Jita + import` et `Marché de la capitale` (libellés de l'assistant, `groupIndustry.setup.sourcing.jita` et `.structure`), qui envoient respectivement `jita` et `structure`.

R2. Les boutons n'existent que si le lecteur est propriétaire ou administrateur du projet et que le projet n'est pas terminé (`isOwnerOrAdmin && !isCompleted` de `GroupIndustryDetail`), et seulement pour ce groupe (pas pour « Marché structure non défini », « Station d'étape non résolue », un lieu connu ou « n'importe où »). La page À faire de tous les projets n'a pas ces boutons.

R3. Les types concernés sont les `typeId` des actions `source_material` du groupe, sans doublon, dans l'ordre d'apparition ; une action sans `typeId` est ignorée. Aucun type : pas de bouton.

R4. Un clic écrit `{markets: {<typeId>: <marché>}}` pour ces types, par `useProjectSetupStore().saveSetup` (`workStations` vide et `blacklistTypeIds` nul : stations et blacklist inchangées), puis relit le flux du projet (`refreshFlow`). Les lignes qui avaient déjà un marché ne sont pas dans le groupe, donc jamais écrasées. Le choix reste modifiable ligne par ligne.

R5. Pendant l'écriture les deux boutons sont désactivés. Une erreur d'écriture s'affiche sous la ligne (`saveError` du store), les boutons se réactivent, rien n'est relu.

## Exemples

| Groupe | Lecteur | Résultat |
|---|---|---|
| 3 achats sans marché (types 34, 35, 34) | propriétaire | boutons ; clic Jita : `markets {34: jita, 35: jita}` |
| 3 achats sans marché | membre simple | pas de boutons |
| groupe « Marché structure non défini » | propriétaire | pas de boutons |
| groupe Jita 4-4 | propriétaire | pas de boutons |

## Hors périmètre

Choisir une structure préférée autre que la structure de marché du lecteur (la valeur stockée `structure` désigne celle-ci), boutons sur la page À faire multi-projets, suppression du choix par ligne.

## Décisions

D1. Seuls `jita` et `structure` sont proposés : ce sont les deux valeurs que la ligne sait stocker (`SourcingMarket`) ; « une structure préférée » de l'issue est la structure de marché du lecteur, déjà couverte par `structure`.
D2. Si le lecteur n'a pas de structure de marché, choisir `structure` déplace les lignes dans « Marché structure non défini » : comportement existant du choix par ligne, non masqué.
D3. Page À faire multi-projets sans boutons : un clic y écrirait dans plusieurs projets dont le lecteur n'est pas forcément administrateur.
