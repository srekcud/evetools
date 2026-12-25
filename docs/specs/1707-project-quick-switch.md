# #1707 — Quick switch between ongoing projects from a project page

## Contexte

Depuis la page d'un projet, passer à un autre projet en cours oblige à repasser par l'onglet Projets. Le Compagnon propose déjà cette sélection rapide (`useGroupCompanionStore.projectChoices`).

## Règles

1. Le fil d'Ariane `Projects > <nom>` de la page projet garde son lien `Projects` (retour à la liste) et reçoit, après le nom du projet, un sélecteur des projets en cours de l'utilisateur.
2. La source est celle du Compagnon : `GET /industry/projects`, projets dont le statut n'est pas `completed`, nommés par `groupProjectLabel`. Le filtre et le nommage vivent dans un seul helper (`ongoingProjectChoices`) partagé par le store du Compagnon et le sélecteur : aucune seconde définition de « en cours ».
3. Le sélecteur est un bouton (libellé i18n `groupIndustry.detail.projectSwitch`, FR « Changer de projet », EN « Switch project ») qui ouvre une liste. Chaque entrée porte le nom du projet ; l'entrée du projet courant est marquée (`aria-current`, accent cyan) et n'est pas cliquable.
4. Le sélecteur n'apparaît que s'il existe au moins un projet en cours autre que le projet affiché.
5. Choisir une entrée navigue vers `{ name: 'industry-project', params: { id } }` et ferme la liste. Échap et le clic hors de la liste la ferment aussi.
6. La page se recharge entièrement pour le projet choisi : la route `industry-project` rend un composant enveloppe qui monte la vue détail avec `:key` = id du projet. La vue détail reste inchangée (elle charge dans `onMounted`).
7. La liste est lue par `useOngoingProjectChoices` (même endpoint que le Compagnon), au montage de la vue, sans toucher à `loading` ni `error` du store projet : une erreur de lecture laisse le sélecteur absent, sans bloquer la page ni afficher de liste fabriquée.
8. Identité visuelle : fond `slate`, bordure `slate-700`, accent `cyan-400`, texte du fil d'Ariane inchangé ; noms longs tronqués avec `title` complet.

## Cas limites

- Un seul projet en cours (le courant) : pas de sélecteur.
- Projet courant terminé : il n'apparaît pas dans la liste (même filtre que le Compagnon), les autres projets en cours restent proposés.
- Nom vide : repli `groupProjectLabel` (`8x Ferox +1`).

## Hors périmètre

Le Compagnon, les statuts, l'API, la liste Projets, le sélecteur du Compagnon.

## Décisions ouvertes

Aucune.
