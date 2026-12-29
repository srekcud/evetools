# #1890 : dernières données tout de suite, rafraîchies en fond

## Contexte

Les stores de l'atelier Industrie (Pinia) gardent déjà leurs données d'une page à l'autre, mais pas après un rechargement. La liste des Assets vit dans la vue (`useAssetBrowse`) et se perd à chaque navigation.

## Périmètre de ce lot

- Atelier Industrie : `industry/actions`, `industry/slots`, `industry/projects`, `industry/stockpile-status`, `industry/workshop-projects`.
- Assets : le résumé par emplacement (`…/assets/locations`), pour un personnage et pour la corporation.

## Règles

1. Après une lecture réussie, la dernière réponse est gardée par clé, en mémoire et dans `sessionStorage`.
2. À l'ouverture de la page (rechargement compris), la réponse gardée est affichée avant toute réponse du serveur, et la lecture est toujours relancée.
3. La réponse gardée appartient à une session : clé liée au jeton JWT. Un autre jeton ne la lit jamais. La déconnexion et le 401 effacent tout ce qui est gardé.
4. Tant qu'une réponse gardée est affichée et que la relecture est en cours, un marqueur discret « Mise à jour… » est visible. Sans réponse gardée, le squelette habituel reste, sans marqueur.
5. Quand la relecture réussit, les données sont remplacées et le marqueur disparaît.
6. Quand la relecture échoue, le comportement actuel en erreur ne change pas (le store vide ses lignes là où il le fait déjà, le bandeau d'erreur s'affiche) et la réponse gardée est effacée : une donnée ancienne n'est jamais présentée comme fraîche.
7. `sessionStorage` plein ou indisponible : la mémoire seule sert, sans erreur affichée.
8. Une entrée gardée illisible (JSON invalide) est ignorée et effacée.
9. Assets : le changement de personnage, de vue ou de division n'affiche jamais les données d'un autre propriétaire. Les lignes des emplacements ouverts, la liste complète et la recherche ne sont pas gardées.
10. Les droits de visibilité corporation viennent de la réponse du serveur : un refus (403) à la relecture efface la réponse gardée (règle 6).

## Exemples

| Situation | Entrée | Attendu |
|---|---|---|
| Retour sur l'atelier après rechargement | 2 projets gardés, serveur pas encore répondu | 2 projets affichés, marqueur visible |
| Relecture réussie | le serveur répond 3 projets | 3 projets, marqueur disparu |
| Relecture en échec | erreur 500 | bandeau d'erreur, pas de lignes gardées, entrée effacée |
| Première visite | rien de gardé | squelette, pas de marqueur |
| Autre session | entrée gardée sous le jeton A, jeton B | squelette, rien de A affiché |
| Déconnexion | entrées gardées | `sessionStorage` sans aucune entrée |
| Retour sur Assets | résumé gardé du personnage X | emplacements de X affichés avant la réponse |
| Autre personnage | résumé gardé de X, sélection de Y | rien de X affiché |

## Invalidation (Mercure et mutations)

La page relit toujours à l'ouverture : un événement reçu quand elle est fermée, ou une mutation, ne demande aucune invalidation à part. Quand elle est affichée, les abonnements existants aux `syncCompleted` restent.

## Décisions (mode nuit)

- Pas de TTL : relire à chaque ouverture est plus frais qu'un TTL, et la réponse gardée ne sert qu'à l'attente.
- `sessionStorage` et pas `localStorage` : rien ne survit à la fermeture de l'onglet.
- Règle 6 : en cas d'échec on ne garde pas l'ancienne donnée à l'écran, pour ne changer aucun comportement d'erreur.
- Marqueur : texte discret en cyan, sur le modèle des textes d'état existants. La barre de rechargement des Assets existe déjà et sert de marqueur.

## Tests existants touchés

Les tests de la vue Assets et de l'atelier qui montent deux fois la vue dans le même cas pourraient voir des données gardées : `sessionStorage` est vidé entre les tests (`tests/setup/clearBrowserStorage.ts`, à vérifier) et la mémoire doit l'être aussi.

## Hors périmètre

Les autres modules, le `KeepAlive` (#1891), le préchargement des données au survol (#1895), la mise à jour optimiste.
