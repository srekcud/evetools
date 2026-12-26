# #1711 : inventeur stocké sur le projet

Décision de Sylvain (2026-12-26), option A : l'inventeur est un champ du projet, choisi depuis le panneau « Comprendre l'invention » avec un bouton « Appliquer » (comme le décrypteur #1205). Le plan utilise ses compétences ; sans inventeur ou avec des compétences inconnues, repli « sans compétences » et avertissement visible.

## Règles

1. `IndustryProject.inventionInventor` : `Character` nullable (colonne `invention_inventor_id`, `ON DELETE SET NULL`), migration sans effet sur les projets existants (null = comportement actuel).
2. `PATCH /industry/projects/{id}` accepte `inventionInventorCharacterId` : un UUID pose l'inventeur, la chaîne vide le retire, absent ne change rien. Le personnage doit appartenir à l'utilisateur qui modifie, sinon 422. Projet terminé : 400 (comme le décrypteur).
3. Un changement d'inventeur reconstruit la BOM (`buildBom`, lignes travaillées protégées hors brouillon) ; si la reconstruction échoue, l'ancien inventeur est restauré et l'erreur remonte en 422. Un changement vers la même valeur ne reconstruit rien.
4. Le plan lit les niveaux de l'inventeur pour chaque produit inventé (`InventorSkills::levelsFor`, recette du produit et relique choisie) :
   - niveaux tous connus : probabilité = base x (1 + (science1 + science2) / 30 + chiffrement / 40) x décrypteur, plafonnée à 1 ;
   - un niveau inconnu (skill jamais synchronisé) ou aucun inventeur : niveaux 0, repli signalé (`unknown_skills` ou `no_inventor`) ; un niveau inconnu n'est jamais pris pour 0 sans le dire.
5. `InventionAttempts::needed`, `expectedBlueprintCopies` et `copiesConfidence` prennent des niveaux (`InventionSkills`, défaut aucun) ; `IndustryProjectService` et `InventionLineExpectedCopies` leur passent ceux de l'inventeur du projet pour que les tentatives et les copies attendues restent cohérentes.
6. `GET /industry/projects/{id}/invention` : ressource `appliedInventor` (`{characterId, characterName}` ou null) et, par produit, `planningFallback` (`none`, `no_inventor`, `unknown_skills`). Le paramètre `inventorCharacterId` reste un aperçu de comparaison, sans rien persister.
7. Front : le sélecteur d'inventeur du panneau part de l'inventeur appliqué (sinon du personnage principal, comme avant) ; un bouton « Appliquer l'inventeur » (visible pour qui peut éditer, quand le choix diffère de l'appliqué) envoie le PATCH puis recharge ; « Sans compétences » + Appliquer retire l'inventeur. Un avertissement visible par produit quand `planningFallback` n'est pas `none` : « le plan ignore les compétences : aucun inventeur appliqué » ou « compétences de <nom> inconnues ». i18n fr et en.

## Exemple chiffré (Hail L, 200 runs, base 34 %, BPC de 10 runs, sans décrypteur)

| Inventeur du projet | Chance | Tentatives |
|---|---|---|
| aucun | 34 % | 59 |
| niveaux 4 / 4 / 4 | 46,47 % | 44 |
| niveaux inconnus | 34 % (repli signalé) | 59 |

## Hors périmètre

Choix automatique du meilleur personnage (option B), mise à jour du plan à chaque synchro de compétences, inventeur par produit, inventeur d'un autre membre que l'utilisateur qui modifie.

## Décisions prises en autonomie

- Chaîne vide pour retirer l'inventeur (le DTO ne distingue pas `null` d'absent).
- Le personnage doit appartenir à l'utilisateur qui applique (même périmètre que l'aperçu du panneau).
- Les lignes de BOM existantes ne sont recalculées qu'à l'application ou à la prochaine reconstruction, jamais à la synchro des compétences.
