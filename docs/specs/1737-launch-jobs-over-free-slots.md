# #1737 — Jobs de lancement répartis sur les slots libres

Décision de Sylvain (2026-12-26) : (a) slot libre = slots totaux du personnage moins ses jobs ESI actifs, tous projets confondus ; (b) le plafond de runs du plan ne vaut que pour les formules de réaction possédées en original, le BPO de fabrication garde la règle #411 (pas de plafond) ; (c) l'action suivante du cockpit est découpée comme les actions par lieu.

## Règles

- `JobSplit::of(restant, plafond, slots libres par personnage)` : nombre de jobs = max(ceil(restant / plafond), min(total des slots libres, restant)) ; runs répartis par `Runs::splitUnderCap` ; les personnages avec le plus de slots libres passent d'abord (puis nom) ; les jobs au-delà des slots libres n'ont pas de personnage (`characterName` null).
- Catégorie de slot : fabrication ou réaction, selon l'activité de la ligne (`SlotTrackerService`).
- Personnages engagés : ceux du lecteur ; pour le propriétaire d'un projet qui a des `producerCharacterIds`, seulement ceux-là.
- Un personnage sans compétences en cache n'est jamais compté libre. Un job ESI terminé (date de fin passée) ne compte plus.
- Les deux actions d'un même lancement partagent les mêmes slots libres : l'affichage ne gère pas la double réservation.
- Plan : une formule de réaction possédée en original garde le plafond de runs de la recette ; le BPO de fabrication reste sans plafond.

## Hors périmètre

Aucune migration, aucun réglage supprimé, aucun nouvel appel ESI : les compétences et jobs viennent des caches existants, lus une fois par requête et par lecteur.
