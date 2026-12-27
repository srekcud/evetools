# Spec #1825 — la consommation d'un job lancé se calcule depuis la ligne lancée

Mode nuit : spec validée en autonomie, décisions notées en bas. Amende la règle 2 et la règle 5 de la spec #1140.

## Triage

`JobMaterialNeedsMapper::map` rapproche chaque ligne de job d'un job du plan recalculé sur (type produit, activité, groupe, ME, TE) puis exige le même nombre de runs. Chacune de ces parties dépend d'entrées qui changent après le lancement (blueprints possédés, stock intermédiaire apporté, blacklist, durée maximale). Une seule ligne non rapprochée rend toute la consommation inconnue. La partie qui diffère sur le projet signalé n'a pas été vérifiée (aucun accès aux données de production) : la correction supprime la dépendance à toutes.

## Règles

1. **Besoin d'une ligne lancée** (`LaunchedJobNeeds::of`) : pour chaque ligne de job `component` ou `final` qui porte un job lancé (règle 1 de #1140) et a au moins 1 run, le besoin se calcule sur la recette SDE du produit, les runs de la ligne, le ME de la ligne (ignoré pour une réaction) et le modificateur de matériaux de la structure de la ligne (`plannedStructureId`, bonus de rôle et de rigs). Même arrondi que le plan (`MaterialQuantity`). Le TE n'intervient pas.
2. Ligne sans structure prévue : modificateur neutre.
3. La formule de consommation de #1140 est inchangée : `intdiv(besoin × min(runs lancés, runs), runs)`.
4. **Le plan n'est plus lu pour la consommation** : `StartedJobConsumptionReader::of` et la couverture par container ne dépendent ni de `planOf` ni de son échec.
5. **Besoins partagés** : `ProjectJobMaterialNeedsLoader::load` remplace, pour les lignes lancées, le besoin issu du plan par celui de la règle 1 (stations, demande de blueprints, chaîne). Les lignes non lancées gardent le besoin du plan.
6. **Indérivable** : recette absente du SDE, ligne de manufacturing sans ME, ou structure prévue qui n'est plus configurée. Jamais de valeur plausible à la place.
7. **Lecture par ligne dans la vérification du container** : une ligne indérivable dont la recette est connue ne rend `unknown` que les lignes dont le type est un de ses matériaux ; les autres sont vérifiées normalement. Sans recette, toutes sont `unknown`.
8. **La raison nomme la ligne** : la ressource de vérification gagne `unknownLineNames` (noms des lignes indérivables, `[]` sinon) et le front les affiche avec la raison `job_consumption_unknown`.
9. Couverture par stock, netting et chaîne : inchangés, inconnus dès qu'une ligne est indérivable.

## Exemples

Recette : réaction, 100 unités d'un matériau A et 50 d'un matériau B par run, structure prévue absente.

| # | Ligne | Lancé | Plan du jour | Consommé A / B |
|---|---|---|---|---|
| 1 | 10 runs | 10 | indisponible | 1 000 / 500 |
| 2 | 10 runs | 4 | autre découpage des runs | 400 / 200 |
| 3 | manufacturing 10 runs, ME 10, 100 A par run | 10 | autre ME | 900 |
| 4 | idem, structure prévue à multiplicateur 0,99 | 10 | — | 891 |
| 5 | structure prévue supprimée de la configuration | 10 | — | A et B inconnus, ligne nommée |
| 6 | produit sans recette | 10 | — | tout inconnu, ligne nommée |

## Décisions (mode nuit)

- Structure retenue : celle de la ligne (`plannedStructureId`), pas l'installation du job ESI, qui ne correspond pas toujours à une structure configurée.
- La lecture par ligne s'arrête à la vérification du container : l'étendre à la couverture touche `ProjectLineFulfillments`, traité en parallèle (#1824).
