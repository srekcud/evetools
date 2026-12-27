# Spec — Minéraux sourcés en minerai compressé à retraiter (#1804)

## Contexte

Un projet de capital demande des dizaines de millions de minéraux (ordre de grandeur donné par l'issue : plusieurs dizaines de millions d'unités pour le premier minéral, plusieurs millions pour les suivants). En pratique les industriels achètent du minerai compressé et le retraitent : moins cher, et bien plus léger à convoyer.

Aujourd'hui `MaterialSourcingComparator` ne compare que deux marchés par ligne de matériau, Jita plus import ou structure de marché (`SourcingMarket` : `jita`, `structure`), à la lecture, rien de persisté. Le minerai n'y figure pas. Briques déjà présentes :

- `InvTypeMaterial` / `InvTypeMaterialRepository::findByTypeIds` : minéraux obtenus par lot retraité d'un minerai (SDE).
- `ReprocessingProfile` (module Minage) et `ReprocessingYieldCalculator` : rendement d'une personne à partir du lieu (station PNJ, Athanor, Tatara), du niveau de rig, de la sécurité, de l'implant et des compétences.
- `OreValueService` : variante `Compressed <nom du brut>`, tailles de lot, prix équivalent brut (glossaire « Prix compressé équivalent »).
- `JitaPurchase::importCostOf` : 150 ISK par m³ et par saut .

## Principe proposé

Pour un projet, panier de minéraux restants (lignes de BOM non-job qui sont des minéraux, après stock et apports). Le comparateur chiffre deux plans livrés :

- **Minéraux** : le plan actuel, ligne par ligne.
- **Mix optimal** : pour chaque minéral, soit achat direct au prix livré actuel, soit minerai compressé retraité ; le moins cher qui couvre tout le panier.

Pour chaque plan : coût livré, volume à convoyer (m³), détail du mix de minerai (lots, quantité, prix, volume), excédent de minéraux et sa valeur. Le joueur choisit un plan par projet.

## Points ouverts

### P1. D'où vient le rendement

| Option | Effet |
|---|---|
| A. Profil de retraitement de la personne qui lit (existant) | Aucune saisie nouvelle, cohérent avec la structure de marché lue par personne. Sans profil configuré, le plan mix n'est pas proposé (« profil de retraitement à renseigner »), jamais de rendement par défaut. |
| B. Réglage propre au projet | Permet de chiffrer pour quelqu'un d'autre, mais duplique la saisie. |

**Recommandation : A.** Le rendement dépend de la famille de minerai par la compétence de traitement : le profil actuel n'en porte qu'une (`oreProcessingSkillTypeId`). Il faut lire le niveau de chaque famille sur le personnage du profil (lecture de compétences déjà utilisée pour la recherche ME, à confirmer à l'implémentation) et passer ce niveau à `ReprocessingYieldCalculator::calculate`. Famille dont le niveau est inconnu : ses minerais sont exclus du mix, signalés.

### P2. Taxe de raffinerie

Le rendement ignore la taxe de la raffinerie, qui n'est stockée nulle part.

| Option | Effet |
|---|---|
| A. Champ optionnel du panneau, en pourcentage | Honnête, un champ de plus. |
| B. Ajouter la taxe au profil de retraitement | Une seule saisie, touche le module Minage (ajout, rien de retiré). |
| C. L'ignorer | Coût du mix sous-estimé sans le dire : refusé. |

**Recommandation : A.** Tant qu'elle n'est pas saisie, le coût du mix s'affiche « hors taxe de raffinerie » et le plan reste proposé. B est possible plus tard si le champ se révèle répétitif.

### P3. Quels minerais

| Option | Effet |
|---|---|
| A. Tout minerai du SDE dont le retraitement donne au moins un minéral du panier et qui a une variante compressée avec prix | Couvre toutes les qualités. |
| B. Liste figée de minerais courants | Simple, mais à tenir à jour. |

**Recommandation : A**, hors glace et minerais lunaires en V1 (leurs sorties ne sont pas que des minéraux ; groupes d'ordre du SDE à fixer à l'implémentation). Minerai sans prix sur le marché lu : écarté du mix, nombre d'écartés affiché ; aucun prix inventé.

### P4. Comment choisir le mix

Chaque minerai donne plusieurs minéraux dans des proportions fixes : couvrir un panier est un petit programme linéaire (quelques dizaines de minerais, au plus une dizaine de minéraux).

| Option | Effet |
|---|---|
| A. Glouton : pour chaque minéral, le minerai le moins cher par unité de ce minéral | Simple, surcoûte ou laisse un fort excédent dès que deux minéraux se partagent un minerai. |
| B. Programme linéaire (simplexe dense, classe pure sans dépendance) avec achat direct de minéral comme variable | Mix optimal, tests par cas calculés à la main. Arrondi à la hausse au lot de retraitement après résolution, couverture revérifiée. |

**Recommandation : B.** L'achat direct comme variable donne d'office le mix hybride (minéraux rares achetés tels quels).

### P5. Excédent de minéraux

Un mix laisse de l'excédent d'un ou deux minéraux.

| Option | Effet |
|---|---|
| A. Compté à zéro | Prudent, mais pénalise le mix à tort. |
| B. Crédité au prix Jita acheteur | Réaliste, suppose une revente. |

**Recommandation : le coût affiché est brut (sans crédit)** ; l'excédent et sa valeur Jita acheteur s'affichent à côté comme « coût net indicatif ». Excédent sans prix : valeur « — ».

### P6. Marché d'achat du minerai

**Recommandation : les deux marchés de la ligne actuelle**, avec les mêmes règles : Jita plus import au volume, structure seulement avec stock en vente suffisant (`sellVolumesFor`, instantané de moins de 2 jours), repli Jita signalé. Le convoyage se chiffre au volume du minerai compressé (`InvType::volume` du compressé) par `JitaPurchase::importCostOf`, ce qui donne l'avantage de volume.

### P7. BOM ou sourcing seulement

| Option | Effet |
|---|---|
| A. Sourcing seulement : la BOM garde ses lignes de minéraux | Aucun effet sur les runs, stocks, apports, cockpit, répartition. |
| B. Remplacer les lignes de minéraux par des lignes de minerai | Casse l'invariant « la BOM est le plan du noyau ». |

**Recommandation : A.** Le retraitement n'est ni un job ESI ni une ligne de plan : la couverture reste comptée en minéraux, le panneau dit combien de minerai acheter pour les produire.

### P8. Où se stocke le choix

| Option | Effet |
|---|---|
| A. Une valeur par projet (`minerals` ou `ore_mix`), colonne nullable, défaut `minerals` | Le mix couple les lignes : un choix par ligne pourrait laisser un panier non couvert. |
| B. Nouvelle valeur de `SourcingMarket` par ligne | Réutilise la route existante, incohérent entre lignes d'un même panier. |

**Recommandation : A**, écrit par le propriétaire ou un administrateur comme `ChooseSourcingMarketProcessor`, publié sur le topic Mercure `industry-project`. Migration à rappeler dans « Actions Sylvain » au déploiement.

## Règles

- **R1.** Plan mix proposé seulement avec profil de retraitement configuré et au moins un minerai valorisable ; sinon raison affichée, plan « minéraux » inchangé.
- **R2.** Quantité de minerai arrondie au lot de retraitement supérieur (tailles de lot du SDE) ; couverture de chaque minéral vérifiée après arrondi.
- **R3.** Un coût, un prix ou un rendement inconnu rend le plan inconnu, jamais 0.
- **R4.** Lecture seule : aucun appel ESI, aucun job, rien de persisté sauf le choix de P8.
- **R5.** Libellés FR et EN, aide (`frontend/src/help/`) et glossaire (« Plan de minerai à retraiter ») mis à jour.

## Exemples attendus
| # | Cas | Attendu |
|---|---|---|
| E1 | Profil absent | Plan mix absent, message « profil de retraitement à renseigner » |
| E2 | Panier d'un seul minéral, un minerai moins cher que l'achat direct | Mix = ce minerai, volume inférieur à celui des minéraux |
| E3 | Deux minéraux partageant un minerai, ou minéral sans minerai valorisable | Un minerai couvre les deux, excédent affiché ; sinon achat direct |
| E5 | Minerai sans prix, ou taxe non saisie | Écarté et compté ; coût « hors taxe de raffinerie » |
| E6 | Choix `ore_mix` par un membre non propriétaire | 403 |

## Tests prévus
Back : classe pure du mix (E2 et E3 calculés à la main, arrondi au lot, excédent), comparateur étendu, provider, processeur du choix (accès, Mercure), test API. Front : panneau des deux plans et sélecteur. Découpage après accord : classe du mix, puis provider et choix avec migration, puis panneau.

## Hors périmètre
Glace, minerais lunaires, gaz ; profondeur du carnet ; lancement automatique d'un retraitement ; taxe dans le profil (P2 B) ; mix choisi ligne par ligne.

## Mise en œuvre (décisions du 2026-12-27)

P1-P8 validées par Sylvain. Livré : back complet (solveur, planner, API de lecture et de choix, migration), sans panneau. Choix techniques :
- Niveaux par famille : colonne JSON `ore_processing_levels` sur `user_reprocessing_profiles`, écrite par « Recalculer » (aucune lecture ESI à la lecture, R4). Profil existant sans niveaux : famille inconnue signalée, raison `profile_levels_unknown`, jusqu'au prochain recalcul.
- Ressource séparée `GET`/`POST /industry/projects/{projectId}/mineral-plan` ; `MaterialSourcingComparator` inchangé ; taxe de raffinerie en `?refineryTaxPercent=` (0 à 100, sinon 400), non stockée ; prix ajusté absent avec taxe saisie : coût du mix inconnu.
- Minerais candidats : compressés publiés dont toutes les sorties sont des minéraux (groupe 18), ce qui exclut la glace et les minerais lunaires.
- Coût net indicatif plafonné à 0 (`Isk` refuse le négatif).
- Reste : panneau front (maquette avant/après à valider d'abord), aide FR/EN du panneau.
