# #1614 PI : « Que produire ? » en premier dans le planificateur

## Règles

1. Dans `PiPlannerTab`, le classement (`PiPlannerRanking`) est le premier bloc après le sous-titre et l'erreur, pleine largeur, avant la grille Productions/Réglages et Synthèse/Arbre. Planètes, écart d'usines et modèles gardent leur ordre.
2. Le classement se replie dès que le plan contient au moins une production, sans écrire dans `localStorage` (le choix explicite du joueur reste intact). Il se rouvre quand le plan redevient vide. Le joueur peut toujours le déplier à la main.
3. `PiSection` accepte une prop optionnelle `autoCollapse` : vrai, la section est repliée ; faux, elle reprend l'état mémorisé. Sans la prop, comportement inchangé.
4. Onglet par défaut de `PlanetaryInteraction` (adresse sans `?tab=`) : le planificateur tant qu'aucun modèle n'est suivi (`plannerStore.followedTemplate === null`), Colonies sinon. Aucun colonie : le planificateur, comme avant.
5. Tant que l'état suivi est inconnu (modèles en cours de chargement ou en erreur, `plannerStore.error !== null`), l'onglet reste Colonies : jamais d'état « non suivi » deviné.
6. Le chargement du contexte de suivi (`loadFollowContext`) part à l'ouverture de la vue dès que l'onglet est Colonies, comme aujourd'hui.

## Cas

| Situation | Onglet ouvert |
|---|---|
| colonies, aucun modèle suivi | Planificateur |
| colonies, un modèle suivi | Colonies |
| colonies, modèles en cours de chargement | Colonies (puis Planificateur à l'arrivée si aucun suivi) |
| colonies, lecture des modèles en échec | Colonies |
| `?tab=colonies` explicite, aucun suivi | Colonies |
| aucune colonie | Planificateur |

## Hors périmètre

Aucune modification du calcul du classement, des clés i18n, ni de l'ordre des onglets.
