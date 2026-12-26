# #1753 : règle commune des compétences manquantes, signalée sur la chaîne du projet

Décision de Sylvain (2026-12-26), option A : une seule règle dans `Industry\Domain`, avec niveau connu ou inconnu par compétence, utilisée par le scanner de lots et le classement « quoi produire » (inconnu distinct de 0 dans les deux), puis branchée sur la chaîne du projet.

## Règles

1. Un personnage dont aucune compétence n'est en cache n'a jamais été synchronisé : tous ses niveaux sont inconnus (`null`). Un personnage synchronisé qui n'a pas une compétence la détient au niveau 0 (une compétence à 0 n'a pas de ligne en cache).
2. Une compétence requise est manquante quand le niveau détenu est inférieur au requis (écart connu) ou inconnu (écart inconnu). Le meilleur personnage est celui qui a le moins d'écarts, puis le moins d'écarts inconnus.
3. Scanner de lots : `missingSkillCount` ne compte que les écarts connus du meilleur personnage ; `unknownSkillCount` (nouveau) compte les inconnus ; `hasAllSkills` est faux dès qu'il reste un écart, connu ou non. Badge : le nombre de compétences manquantes en rouge, « Inconnu » en ambre quand il n'y a que des inconnues, titre qui nomme les deux.
4. Classement « quoi produire » : même règle, ses personnages sont déjà tous synchronisés, comportement inchangé.
5. Chaîne du projet : chaque nœud de fabrication, réaction, copie ou invention lit les compétences SDE de son activité (copie : activité 5 du blueprint de fabrication ; invention : activité 8 du blueprint de départ de `InventionCatalog`). Les personnages affectés (installateurs des jobs liés au nœud, utilisateurs qui détiennent une réservation de la ligne) décident d'abord ; sans personnage affecté, les personnages des participants acceptés.
6. L'étape est signalée (`ProjectChainNode::skillGaps`, liste de `{skillId, skillName, requiredLevel, heldLevel|null}`) quand le meilleur de ces personnages ne la couvre pas. Aucune exigence, aucun personnage ou aucun blueprint connu : pas de signalement.
7. Front : la ligne de la chaîne affiche chaque compétence, le niveau requis et le niveau détenu ; « inconnu » en ambre, jamais 0. i18n fr et en.

## Hors périmètre

Bloquer le lancement d'une étape, proposer le personnage qui la couvre, relique choisie pour l'invention d'un projet.

## Décisions prises en autonomie

- Les personnages d'un utilisateur qui détient une réservation comptent tous comme affectés à la ligne (la réservation n'en désigne pas un).
- L'invention d'un projet est lue avec la recette par défaut du catalogue, sans relique.
