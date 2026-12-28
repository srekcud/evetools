# #1874 — « À faire » ne propose de lancer que les étapes dont les intrants sont prêts

## Contexte

`LaunchJobActions::actionsOf`, seule source des actions « Lancer » de la page À faire, du panneau projet et du badge, ne lit pas le statut de chaîne. Un testeur s'est vu proposer deux réactions que l'onglet Production affichait « Bloquée » (composants encore en fabrication). `OpenProjectStepsToLaunch` lit déjà ce statut.

## Règles

1. Le statut utilisé est celui de la chaîne de production (`ProjectChainBuilder`), pas une seconde règle écrite à côté.
2. Un job `blocked`, `missing_materials` ou `unknown` ne donne aucune action « Lancer ».
3. Un job `todo` donne une action « Lancer », sous les conditions actuelles (projet en cours, réservation, accès à la structure, runs restants).
4. Un job `active` (déjà lancé en partie) avec des runs restants à lancer garde son action « Lancer », comme aujourd'hui.
5. Un job `done` ne donne aucune action.
6. Dans la chaîne, un job dont le stock du projet couvre tous les runs (runs nets = 0, `ProjectLineFulfillments::runsOf`) et qui n'a aucun job en cours est `done` : il ne bloque plus son parent (même règle que #706 pour les runs enregistrés à 0). `runsOf` inconnu ou non réduit : statut inchangé.
7. Le badge compte les mêmes actions que les listes (même source).

## Exemples

Projet en cours, parent P = réaction 3 runs, composant C = réaction 2 runs, matières de C fournies.

| # | État de C | État de P | Statut C / P | Actions « Lancer » |
|---|---|---|---|---|
| 1 | aucun job | aucun job | todo / blocked | C (2 runs) ; rien pour P |
| 2 | job actif, 2 runs | aucun job | active / blocked | aucune |
| 3 | 2 runs livrés | matières fournies | done / todo | P (3 runs) |
| 4 | couvert par le conteneur (runs nets 0), aucun job | matières fournies | done / todo | P (3 runs) |
| 5 | couvert en partie (runs nets 1), aucun job | aucun job | todo / blocked | C (1 run) ; rien pour P |
| 6 | 2 runs livrés | matières manquantes | done / missing_materials | aucune |
| 7 | 2 runs livrés | job lié au statut ESI inconnu | done / unknown | aucune |
| 8 | 2 runs livrés | 1 run livré sur 3 | done / active | P (2 runs) |
| 9 | plan du propriétaire incalculable | idem | unknown / unknown ou blocked | aucune |

## Cas limites

- Étapes `blueprint` (copie, invention) : sans composant, elles restent `todo` et proposées comme aujourd'hui.
- Projet brouillon, terminé ou archivé : aucune action, sans calculer la chaîne.
- Étape réservée par un autre membre ou structure refusée : règles actuelles, inchangées.
- Marque manuelle « fait » ou « lancé » sur un composant : règles actuelles de la chaîne.

## Accès et fraîcheur

Aucun nouvel identifiant reçu, aucune nouvelle donnée exposée : on retire des actions. La chaîne est calculée pour le propriétaire du projet, comme dans `ProjectChainProvider`.

## Performance

La page À faire et le badge parcourent tous les projets (#1861 à #1865) : réutiliser les lectures mémorisées dans la requête (stock conteneur, consommation des jobs, plan) ; pas de seconde lecture complète des actifs par projet.

## Tests existants touchés

- `LaunchJobActionsTest`, `BuildsOverviewReadGraph` : construction de `LaunchJobActions` si ses dépendances changent ; fixtures à compléter (matières fournies) pour que les jobs attendus soient `todo`. Assertions inchangées.
- `ProjectChainBuilderTest` : ajout pour la règle 6, aucune assertion changée.

## Hors périmètre

- Companion (#1744, déjà corrigé) ; affichage des runs nets dans la chaîne.
- Job partiellement lancé dont les composants des runs restants ne sont pas prêts (statut `active`).

## Décisions (mode nuit)

- **Règle 4** : l'issue demande « seulement `todo` », mais la chaîne classe `active` un job lancé en partie ; suivre la lettre ferait disparaître les runs restants, comportement verrouillé par les tests actuels.
- **Règle 6** : sans elle, un composant couvert par le conteneur ne serait ni proposé (0 run) ni « fait », et son parent ne serait jamais proposé. Elle change aussi le statut affiché dans l'onglet Production.

## Glossaire

Aucun terme ajouté.
