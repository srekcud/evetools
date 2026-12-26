# #1803 — Group identical launch lines in the Flow and the To do

Circuit `m`, mode nuit. **Front seulement** : l'affichage regroupe, les données (`PlacedAction`, `GET .../place-actions`) ne changent pas. Montants et sélections inchangés.

## Contexte

Un projet de 3 vaisseaux donne 3 actions `launch_job` identiques (même produit, même station, 1 run) : trois lignes « Nomad · 1 run à lancer » dans À faire (`TodoPlaceGroup`) et trois cartes dans le Flow (`buildFlowGrid`, colonne « En production »).

## Règles

R1. Deux actions `launch_job` sont identiques quand elles ont le même projet, `typeId`, lieu (`kind`, `locationId`, `unknownReason`), `quantity` (runs), `here`, `access`, `jobs` et `reservedByOthers`. Toute autre différence les sépare. Les autres codes d'action ne sont jamais regroupés.

R2. À faire : un groupe de n > 1 actions identiques est une seule ligne, dans l'ordre de la première, avec le détail « n × <détail habituel> » (« 3 × 1 run to launch »). La ligne mène à la première action (lien ou `select-action`). Sous la ligne, un bouton (`aria-expanded`) « Voir les n lignes » / « Masquer les n lignes » déplie les n lignes individuelles (`todo-action-member`, mêmes liens), repliées par défaut. Une action seule garde son rendu actuel, sans bouton.

R3. Flow : les cartes `toLaunch` de la même ligne de lieu avec même `typeId`, `quantity` et raison inconnue sont fusionnées en une carte : clé de la première, `count` = n, `memberKeys` = les clés des n actions. Le nombre de runs affiché devient « n × runs ». Sélectionner une action de À faire par sa clé (`?card=action:<id>`) sélectionne la carte fusionnée qui la contient. Pas de dépliage : les cartes fusionnées sont identiques.

R4. Le multibuy, les compteurs d'actions ouvertes et l'ordre des lieux ne changent pas.

## Exemples

| Actions | À faire | Flow |
|---|---|---|
| 3 × lancer Nomad, 1 run, même station | 1 ligne « 3 × 1 run to launch », dépliable en 3 | 1 carte « 3 × 1 » |
| lancer Nomad 1 run et Nomad 2 runs | 2 lignes | 2 cartes |
| 2 lancers identiques dans 2 stations | 1 ligne par lieu | 1 carte par station |
| 2 lancers identiques de 2 projets (page À faire) | 2 lignes | sans objet |
| 2 lancers identiques dont les `jobs` diffèrent | 2 lignes | 1 carte (le Flow ne lit pas `jobs`) si même quantité |

## Hors périmètre

Regrouper les achats, les lignes de copie d'invention (#1799, thread P), le détail d'un groupe dans la carte du Flow.

## Décisions

D1. Seul `launch_job` est regroupé (l'issue parle de runs à lancer) ; les achats sont déjà uniques par type.
D2. Le Flow fusionne sans dépliage : les cartes fusionnées n'ont aucune différence visible.
D3. Les lignes de copie d'invention ne sont pas traitées ici pour ne pas empiéter sur #1799.
