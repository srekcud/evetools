# Audit #1936 : `?? 0` et `catch (\Throwable)` restants sur les données métier

Date : 2026-12-29. Base : `origin/main` au commit `451ac5fb1`. Périmètre : `src/` seulement, aucun code modifié.
Méthode : `grep -rnE '\?\? *0(\.0)?\b'` (253 lignes) et extraction par script de chaque bloc `catch (\Throwable …)` (151 blocs, corps classé par présence de `throw`, de journal, de suivi ou de retour). Chaque occurrence a été classée ; les cas ambigus ont été relus dans leur contexte (appelant, type de retour, test de l'état « inconnu »).

## Verdicts

| | Total | Légitime | À surveiller | Masque une donnée manquante |
|---|---|---|---|---|
| `?? 0` / `?? 0.0` | 253 | 244 | 6 | 3 |
| `catch (\Throwable)` | 151 | 135 | 4 | 12 |

« Légitime » : accumulateur (`($t[$k] ?? 0) + $q`), somme SQL sur zéro ligne, garde de filtrage (la valeur 0 est écartée juste après), compteur technique, publication ou notification au mieux, erreur relancée, collectée ou exposée par un état explicite. « À surveiller » : valeur par défaut plausible mais jamais observée, ou échec seulement journalisé. « Masque » : l'absence de donnée (ou l'échec d'une lecture ESI) devient une valeur d'affichage ou de calcul plausible, sans signal.

## Constats et issues de suivi (groupe `group:unknown-not-zero`)

| Lot | Issue | Occurrences | Cas |
|---|---|---|---|
| R1 | #1959 | 8 catch | scans PVE : un échec ESI écarte contrat ou personnage sans signal |
| R2 | #1961 | 1 catch | `SkillQueueProvider` : le personnage disparaît de la liste |
| R3 | #1962 | 1 `?? 0` | cockpit projet : quantité manquante inconnue comptée 0 |
| R4 | #1963 | 2 `?? 0` | `OreValueService` : volume de type absent, coût d'export 0 (famille de #255) |
| R5 | #1964 | 1 catch, 2 `?? 0`, 1 à surveiller | budget d'erreurs ESI illisible affiché comme zéro erreur |
| R6 | #1965 | 2 catch | panne ESI affichée comme recherche de structure vide ou historique de marché vide/périmé |
| R7 | #1966 | 4 `?? 0` à surveiller | champs de charge utile stockés à 0 (sécurité SDE, colonie PI, projet de corporation) |
| O1 | #1967 | décision | stock personnel lu 0 quand les actifs n'ont jamais été synchronisés (sans état « inconnu ») |

### Observation transversale O1

`PersonalStockReader::of()` agrège les actifs en cache par type. Environ douze appelants (`StockpileService`, `StockpileStartingStockReducer`, `PivotAdvisorService`, `SlotTrackerService`, `PlanetaryStockCalculator`…) lisent un type absent comme 0, valeur exacte quand les actifs sont à jour. Le chemin des conteneurs modélise déjà l'inconnu (actifs périmés, conteneur introuvable) mais pas les actifs personnels : un joueur sans synchronisation d'actifs voit des déficits non réels. Ces lignes sont classées « légitime » une à une, la décision porte sur la source (#1967), pas sur chaque `?? 0`.

### Déjà correct, à garder comme modèle

`WalletProvider` (solde inconnu rapporté), `CharacterSkills::levelOf` (null si compétences non synchronisées), `ContractCollectionProvider` (`unknownContractIds`, prix publics null), `AppraiseProcessor` (volume moyen null, `priceError`), `EsiErrorBudget:151` (`$unknown`), `PlanetaryStockCalculator` (maison et corporation null), `WorkStationAdvisor` (tri : coût inconnu classé après les connus).

### Non traité

- `AdminStatsProvider` (40 `?? 0`) : compteurs techniques d'administration, légitimes ; un DTO typé supprimerait les replis, basse priorité, pas d'issue.
- `ProjectSettlementCalculator:162` et `SyncMarketProcessor:82` : replis morts (garde en amont), légitimes ; nettoyage possible sans effet sur les valeurs.
- Limite : les catch classés « légitime » parce qu'ils journalisent et poursuivent (publication Mercure, notifications, web push) n'ont pas été relus un par un au-delà du corps du bloc.

## Détail des `?? 0` / `?? 0.0` par module

### Controller

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Controller/SharedAppraisalController.php` | 35, 36, 37, 88 | légitime | totaux d'un instantané stocké par l'application, les clés existent toujours ; quantité d'une ligne affichée en texte |

### Entity

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Entity/IndustryProject.php` | 378 | légitime | accumulateur de quantités |
| `Entity/PlanetaryColony.php` | 221 | légitime | accumulateur de quantités |
| `Entity/PublicContractListing.php` | 128 | légitime | accumulateur de quantités |

### Industry

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Industry/Application/ProductionPlanning.php` | 141 | légitime | accumulateur ; tri où un coût inconnu est déjà classé après les connus par le premier critère `null === totalCost` |
| `Industry/Application/SourcingUniverse.php` | 54 | légitime | accumulateur ; tri où un coût inconnu est déjà classé après les connus par le premier critère `null === totalCost` |
| `Industry/Application/WorkStationAdvisor.php` | 203, 205, 237, 386, 387 | légitime | accumulateur ; tri où un coût inconnu est déjà classé après les connus par le premier critère `null === totalCost` |
| `Industry/Domain/CharacterSkills.php` | 35 | légitime | le null (compétences non synchronisées) est déjà renvoyé avant ; un niveau absent d'une carte lue vaut 0, compétence non entraînée |
| `Industry/Domain/OreMix/OreMixSolver.php` | 142 | légitime | compteur de lots |
| `Industry/Infrastructure/Doctrine/StructureBonusSummary.php` | 66 | légitime | un rig reconnu sans bonus de matière pour l'activité (rig de temps, par exemple) apporte 0 % ; le null est « pas de bonus », pas « inconnu » |

### MessageHandler

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `MessageHandler/SyncPublicContractsHandler.php` | 177 | légitime | prix absent écarté par <= 0 |

### Repository

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Repository/MiningEntryRepository.php` | 118, 155, 156, 197, 198, 276, 317, 350 | légitime | SUM SQL sur zéro ligne renvoie NULL : zéro est le total exact de rien |
| `Repository/PveExpenseRepository.php` | 52 | légitime | SUM SQL sur zéro ligne renvoie NULL : zéro est le total exact de rien |
| `Repository/PveIncomeRepository.php` | 53, 226, 268, 339, 446 | légitime | SUM SQL sur zéro ligne renvoie NULL : zéro est le total exact de rien |

### Service

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/OrderVolumeDecreases.php` | 26 | légitime | accumulateur |
| `Service/OreValueService.php` | 89 | masque une donnée manquante | type absent de la table des types : volume 0.0, donc coût d'export de la taxe en ISK/m3 nul (même famille que #255) |
| `Service/OreValueService.php` | 125 | masque une donnée manquante | type compressé absent : volume 0.0, coût d'export nul (même famille que #255) |

### Service/Admin

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/Admin/AdminStatusEvaluator.php` | 55 | légitime | seuil optionnel : sans seuil, toute valeur positive déclenche la règle |

### Service/Assets

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/Assets/AssetSyncChangeCalculator.php` | 65, 66 | légitime | accumulateurs de quantités d'actifs |
| `Service/Assets/CorporationContainerContents.php` | 42 | légitime | accumulateurs de quantités d'actifs |

### Service/ESI

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/ESI/EsiErrorBudget.php` | 81 | légitime | compteurs et budgets d'erreurs, absence de clé = aucune erreur observée |
| `Service/ESI/EsiErrorBudget.php` | 118 | légitime, à surveiller | compte lu dans familiesOf, qui renvoie [] quand le cache est illisible : un budget d'erreurs inconnu s'affiche comme zéro erreur ; voir lot R5 (#1964) |
| `Service/ESI/EsiErrorBudget.php` | 119 | légitime, à surveiller | idem 118 |
| `Service/ESI/EsiRateLimitBudget.php` | 179, 317 | légitime | compteurs et budgets d'erreurs, absence de clé = aucune erreur observée |

### Service/Industry

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/Industry/ContractSales/ContractSalesAnalyzer.php` | 64, 71 | légitime | compteur de contrats expirés par type |
| `Service/Industry/Factory/FactoryProjectStock.php` | 64, 94, 121 | légitime | accumulateurs et compteurs de jobs actifs par station ; une station sans ligne est à 0 job, valeur exacte |
| `Service/Industry/Factory/FactoryStations.php` | 74, 123 | légitime | accumulateurs et compteurs de jobs actifs par station ; une station sans ligne est à 0 job, valeur exacte |
| `Service/Industry/PivotAdvisorService.php` | 355, 360, 361, 544 | légitime | quantité de stock lue dans la carte des actifs : absent = rien détenu ; voir observation transversale O1 sur l'état « actifs jamais synchronisés » |
| `Service/Industry/PivotAdvisorService.php` | 496 | légitime | stock lu dans la carte des actifs ; voir O1 |
| `Service/Industry/Project/Action/PlacedActionSorter.php` | 48 | légitime | clé de tri uniquement |
| `Service/Industry/Project/BlueprintLineDemand.php` | 162, 166, 239 | légitime | accumulateur ou quantité réservée, liée ou consommée lue dans une carte construite depuis des lignes existantes |
| `Service/Industry/Project/Contract/ContractSaleReader.php` | 146 | légitime | accumulateur ou quantité réservée, liée ou consommée lue dans une carte construite depuis des lignes existantes |
| `Service/Industry/Project/Contract/ContractSaleReader.php` | 96 | légitime | garde : un issuer_id absent ne correspond à aucun personnage |
| `Service/Industry/Project/ContributorPaidPurchaseReader.php` | 39, 58 | légitime | accumulateur ou quantité réservée, liée ou consommée lue dans une carte construite depuis des lignes existantes |
| `Service/Industry/Project/IndustryProjectService.php` | 468, 579 | légitime | accumulateur ou quantité réservée, liée ou consommée lue dans une carte construite depuis des lignes existantes |
| `Service/Industry/Project/MaterialsToSourceFactory.php` | 57 | légitime | accumulateur ou quantité réservée, liée ou consommée lue dans une carte construite depuis des lignes existantes |
| `Service/Industry/Project/ProjectContainerReadings.php` | 213 | légitime | accumulateur ou quantité réservée, liée ou consommée lue dans une carte construite depuis des lignes existantes |
| `Service/Industry/Project/ProjectSettlementCalculator.php` | 141 | légitime | accumulateur |
| `Service/Industry/Project/ProjectSettlementCalculator.php` | 162 | légitime | repli mort : le calcul n'est appelé que si unavailableReason est null, donc chaque payoutTotal est non nul ; à remplacer par un accès strict (nettoyage) |
| `Service/Industry/Project/PurchasesToDeliverBuilder.php` | 74 | légitime | accumulateur ou quantité réservée, liée ou consommée lue dans une carte construite depuis des lignes existantes |
| `Service/Industry/Project/PurchasesToDeliverBuilder.php` | 113, 114 | légitime | clé de tri uniquement |
| `Service/Industry/Project/StartedJobConsumption.php` | 59, 148 | légitime | accumulateur ou quantité réservée, liée ou consommée lue dans une carte construite depuis des lignes existantes |
| `Service/Industry/Project/StationQuantityCalculator.php` | 180 | légitime | accumulateur ou quantité réservée, liée ou consommée lue dans une carte construite depuis des lignes existantes |
| `Service/Industry/Project/Transfer/ProjectStationTransfers.php` | 48 | légitime | compteurs et quantités déclarées par ligne |
| `Service/Industry/Project/Transfer/StationTransferDeclarer.php` | 106, 178 | légitime | compteurs et quantités déclarées par ligne |
| `Service/Industry/Project/TransferPlanner.php` | 22, 49 | légitime | accumulateur ou quantité réservée, liée ou consommée lue dans une carte construite depuis des lignes existantes |
| `Service/Industry/Project/UnclaimedStockGuard.php` | 35 | légitime | accumulateur ou quantité réservée, liée ou consommée lue dans une carte construite depuis des lignes existantes |
| `Service/Industry/Project/UnclaimedStockLines.php` | 38 | légitime | accumulateur ou quantité réservée, liée ou consommée lue dans une carte construite depuis des lignes existantes |
| `Service/Industry/Project/UnmatchedSalesOfProject.php` | 35, 36 | légitime | accumulateur ou quantité réservée, liée ou consommée lue dans une carte construite depuis des lignes existantes |
| `Service/Industry/Project/UnsoldProductsOfProject.php` | 34, 43, 73 | légitime | accumulateur ou quantité réservée, liée ou consommée lue dans une carte construite depuis des lignes existantes |
| `Service/Industry/Revenue/IndustryRevenueAggregator.php` | 49, 147 | légitime | accumulateur de profits et d'heures de slot |
| `Service/Industry/Skills/SkillGainEstimator.php` | 100, 103, 109, 118 | légitime | accumulateur d'heures |
| `Service/Industry/SlotTrackerService.php` | 451 | légitime | quantité de stock lue dans la carte des actifs : absent = rien détenu ; voir observation transversale O1 sur l'état « actifs jamais synchronisés » |
| `Service/Industry/StockpileService.php` | 195, 367, 432, 578 | légitime | quantité de stock lue dans la carte des actifs : absent = rien détenu ; voir observation transversale O1 sur l'état « actifs jamais synchronisés » |
| `Service/Industry/StockpileStartingStockReducer.php` | 72 | légitime | quantité de stock lue dans la carte des actifs : absent = rien détenu ; voir observation transversale O1 sur l'état « actifs jamais synchronisés » |

### Service/Mining

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/Mining/MiningRevenueGridBuilder.php` | 110, 111, 165, 168 | légitime | accumulateurs de cellules de grille, 0 = rien miné ce jour |

### Service/MiningOperation

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/MiningOperation/MinedOreCompressedQuantities.php` | 51 | légitime | accumulateurs et quantités par type, absent = rien miné ni livré |
| `Service/MiningOperation/MinedSinceStartReader.php` | 41, 45 | légitime | accumulateurs et quantités par type, absent = rien miné ni livré |
| `Service/MiningOperation/MiningFleetStorageKeeping.php` | 47, 69 | légitime | accumulateurs et quantités par type, absent = rien miné ni livré |
| `Service/MiningOperation/MiningFleetStorageShareCalculator.php` | 59 | légitime | accumulateurs et quantités par type, absent = rien miné ni livré |
| `Service/MiningOperation/MiningFleetStorageVerifier.php` | 116, 176 | légitime | accumulateurs et quantités par type, absent = rien miné ni livré |
| `Service/MiningOperation/MiningHaulerPlanReader.php` | 224 | légitime | accumulateurs et quantités par type, absent = rien miné ni livré |

### Service/MiningSite

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/MiningSite/LedgerSiteEtaEstimator.php` | 20 | légitime | quantités minées par type, absent = rien miné |
| `Service/MiningSite/MiningSiteLedgerEtaReader.php` | 56 | légitime | quantités minées par type, absent = rien miné |

### Service/Planetary

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/Planetary/PlanetaryCustomsOfficeStockReader.php` | 111 | légitime | accumulateurs et lectures de stock dans des cartes construites depuis les lectures ; absent de la carte = rien détenu ; l'état inconnu (maison, corporation) est déjà modélisé par null |
| `Service/Planetary/PlanetaryFactoryColonyTracker.php` | 42, 189, 190 | légitime | accumulateurs et lectures de stock dans des cartes construites depuis les lectures ; absent de la carte = rien détenu ; l'état inconnu (maison, corporation) est déjà modélisé par null |
| `Service/Planetary/PlanetaryProductionCalculator.php` | 88, 141, 164, 166, 226, 230, 231, 253, 255, 261, 265, 299, 307, 314 | légitime | accumulateurs et lectures de stock dans des cartes construites depuis les lectures ; absent de la carte = rien détenu ; l'état inconnu (maison, corporation) est déjà modélisé par null |
| `Service/Planetary/PlanetaryRevenueCalculator.php` | 150 | légitime | accumulateurs et lectures de stock dans des cartes construites depuis les lectures ; absent de la carte = rien détenu ; l'état inconnu (maison, corporation) est déjà modélisé par null |
| `Service/Planetary/Stock/PlanetaryStockCalculator.php` | 22, 44, 45, 47, 48, 120 | légitime | accumulateurs et lectures de stock dans des cartes construites depuis les lectures ; absent de la carte = rien détenu ; l'état inconnu (maison, corporation) est déjà modélisé par null |
| `Service/Planetary/Stock/PlanetaryStockReader.php` | 88, 110, 134 | légitime | accumulateurs et lectures de stock dans des cartes construites depuis les lectures ; absent de la carte = rien détenu ; l'état inconnu (maison, corporation) est déjà modélisé par null |

### Service/Pve

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/Pve/CorpProjectContributionReader.php` | 252 | légitime, à surveiller | projet sans item à livrer lu comme type 0 ; la suite cherche un nom et un prix pour le type 0 ; voir lot R7 (#1966) |
| `Service/Pve/PveRevenueGridBuilder.php` | 105, 119, 121, 125, 126, 127, 129, 164, 202, 269 | légitime | revenu d'un type absent de la période = 0 ISK, vrai total ; accumulateurs |

### Service/Sde

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/Sde/SdeBlueprintImporter.php` | 72, 86 | légitime | import de données statiques CCP, champs optionnels du JSONL ; clé absente = ligne écartée ou valeur neutre de schéma |
| `Service/Sde/SdeInventoryImporter.php` | 82, 194 | légitime | import de données statiques CCP, champs optionnels du JSONL ; clé absente = ligne écartée ou valeur neutre de schéma |
| `Service/Sde/SdeMapImporter.php` | 96, 158, 343, 423, 425 | légitime | import de données statiques CCP, champs optionnels du JSONL ; clé absente = ligne écartée ou valeur neutre de schéma |
| `Service/Sde/SdeMapImporter.php` | 184 | légitime, à surveiller | sécurité absente des deux clés du JSONL remplacée par 0 (valeur de nullsec) ; en pratique toujours présente, valeur stockée plausible et fausse si elle manquait ; voir lot R7 (#1966) |
| `Service/Sde/SdePlanetaryImporter.php` | 55, 63 | légitime | import de données statiques CCP, champs optionnels du JSONL ; clé absente = ligne écartée ou valeur neutre de schéma |

### Service/Sync

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/Sync/AnsiblexSyncService.php` | 512 | légitime | garde : un type absent n'est pas une Ansiblex, la structure est ignorée |
| `Service/Sync/PlanetarySyncService.php` | 109 | légitime, à surveiller | num_pins absent de la liste ESI des colonies stocké comme 0 ; voir lot R7 (#1966) |
| `Service/Sync/PlanetarySyncService.php` | 108 | légitime, à surveiller | upgrade_level absent de la liste ESI des colonies stocké comme 0 ; voir lot R7 (#1966) |
| `Service/Sync/PveSyncService.php` | 295, 365, 381, 458, 478, 498, 626, 642 | légitime | garde de filtrage : un champ ESI absent donne 0 puis la ligne est écartée par <= 0 ou par la comparaison d'identifiant ; aucune valeur 0 n'est importée |

### State/Processor

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `State/Processor/Market/RemoveFavoriteProcessor.php` | 28 | légitime | idem MarketHistoryProvider |
| `State/Processor/Pve/ScanContractsProcessor.php` | 96, 97, 139, 220 | légitime | garde de filtrage : un champ ESI absent (prix, prix unitaire, id) donne 0 puis la ligne est écartée par <= 0 ou par la comparaison d'identifiant ; aucune valeur 0 n'est importée |
| `State/Processor/Pve/ScanLootContractsProcessor.php` | 97, 101, 121 | légitime | garde de filtrage : un champ ESI absent (prix, prix unitaire, id) donne 0 puis la ligne est écartée par <= 0 ou par la comparaison d'identifiant ; aucune valeur 0 n'est importée |
| `State/Processor/Pve/ScanLootSalesProcessor.php` | 110, 164, 165, 176, 177 | légitime | garde de filtrage : un champ ESI absent (prix, prix unitaire, id) donne 0 puis la ligne est écartée par <= 0 ou par la comparaison d'identifiant ; aucune valeur 0 n'est importée |
| `State/Processor/ShoppingList/AppraiseProcessor.php` | 85 | légitime | accumulateur de quantités |
| `State/Processor/ShoppingList/SyncMarketProcessor.php` | 82 | légitime | repli mort : StructureMarketService fournit toujours buyOrders dans la méta |

### State/Provider

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `State/Provider/Admin/AdminStatsProvider.php` | 67, 68, 69, 70, 71, 74, 75, 76, 77, 80, 81, 82, 83, 86, 87, 88, 91, 92, 95, 96, 102, 103, 104, 109, 112, 114, 120, 121, 122, 123, 126, 127, 128, 129, 130 | légitime | compteurs techniques d'administration issus d'un tableau typé de AdminService, jamais une donnée ESI ; typage par DTO souhaitable (basse priorité) |
| `State/Provider/Contract/ContractCollectionProvider.php` | 292 | légitime | acceptor_id absent = personne n'a accepté ; 0 sert de sentinelle vers le front |
| `State/Provider/Contract/ContractCollectionProvider.php` | 174 | légitime | contrats item_exchange en cours : ESI fournit toujours le prix |
| `State/Provider/Contract/ContractCollectionProvider.php` | 240 | légitime | idem 174 |
| `State/Provider/Contract/ContractCollectionProvider.php` | 241 | légitime | idem 175 |
| `State/Provider/Contract/ContractCollectionProvider.php` | 285 | légitime | reward absent = 0 pour un échange d'objets, valeur de sens ESI |
| `State/Provider/Contract/ContractCollectionProvider.php` | 175 | légitime | volume toujours fourni par ESI pour un contrat item_exchange |
| `State/Provider/Industry/Project/ProjectBomProvider.php` | 98 | légitime | listes vides de réservations ou d'achats en attente par ligne, valeur exacte |
| `State/Provider/Industry/Project/ProjectCockpitInputFactory.php` | 54 | masque une donnée manquante | missingPurchasedQuantityOf renvoie null quand la quantité est inconnue ; `?? 0` compte la ligne comme sans manque, le compteur « à livrer » sous-estime |
| `State/Provider/Industry/Project/ProjectMaterialSourcingProvider.php` | 144 | légitime | quantité en attente d'un participant absente = aucune, plancher max(0) |
| `State/Provider/Ledger/LedgerDashboardProvider.php` | 61, 62, 63, 64, 65, 66, 67 | légitime | revenu d'un type absent de la période = 0 ISK, vrai total |
| `State/Provider/Market/MarketFavoriteDeleteProvider.php` | 31 | légitime | idem MarketHistoryProvider |
| `State/Provider/Market/MarketHistoryProvider.php` | 34 | légitime | variable d'URI absente : le type 0 n'existe pas, la réponse sera un 404 ou une liste vide |
| `State/Provider/Market/MarketTypeDetailProvider.php` | 38 | légitime | idem MarketHistoryProvider |
| `State/Provider/Pve/StatsProvider.php` | 47, 48, 49, 52, 53, 56, 59 | légitime | revenu d'un type absent de la période = 0 ISK, vrai total |

## Détail des `catch (\Throwable)` par module

### Command

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Command/AssetsSyncCommand.php` | 56 | légitime | erreur rapportée à la console avec code de sortie |
| `Command/ResolveAllStructuresCommand.php` | 215 | légitime | nouvelle tentative technique après pause |
| `Command/SdeImportCommand.php` | 105 | légitime | erreur rapportée à la console avec code de sortie |
| `Command/SyncAdjustedPricesCommand.php` | 37 | légitime | erreur rapportée à la console avec code de sortie |
| `Command/SyncCostIndicesCommand.php` | 37 | légitime | erreur rapportée à la console avec code de sortie |
| `Command/SyncWalletTransactionsCommand.php` | 52 | légitime | erreur rapportée à la console avec code de sortie |

### Controller

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Controller/Auth/EveOAuthController.php` | 131 | légitime | échec d'authentification renvoyé en 401 avec message |

### EventListener

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `EventListener/ProjectActivityRecorder.php` | 52 | légitime | journal d'activité au mieux |

### MessageHandler

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `MessageHandler/CheckAlertPricesHandler.php` | 75 | légitime | échec journalisé avec CharacterSyncFailure, erreurs collectées ou suivi de synchro |
| `MessageHandler/CheckCourierContractsHandler.php` | 30 | légitime | relance ou propage l'erreur |
| `MessageHandler/CheckMiningSiteDepletionAlertsHandler.php` | 30 | légitime | relance ou propage l'erreur |
| `MessageHandler/CheckMoonChunkAlertsHandler.php` | 30 | légitime | relance ou propage l'erreur |
| `MessageHandler/CheckSdeBuildHandler.php` | 63 | légitime | relance ou propage l'erreur |
| `MessageHandler/ComputeProjectPlanHandler.php` | 51 | légitime | relance ou propage l'erreur |
| `MessageHandler/PurgeExpiredLineReservationsHandler.php` | 52 | légitime | relance ou propage l'erreur |
| `MessageHandler/PurgeExpiredSharedListsHandler.php` | 31 | légitime | relance ou propage l'erreur |
| `MessageHandler/PurgeOldMarketHistoryHandler.php` | 42, 57, 72 | légitime | purge ou journal technique, échec journalisé et suivi |
| `MessageHandler/PurgeOldNotificationsHandler.php` | 43 | légitime | purge ou journal technique, échec journalisé et suivi |
| `MessageHandler/SyncAdjustedPricesHandler.php` | 36 | légitime | relance ou propage l'erreur |
| `MessageHandler/SyncBlueprintsHandler.php` | 50 | légitime | relance ou propage l'erreur |
| `MessageHandler/SyncCharacterAssetsHandler.php` | 63 | légitime | relance ou propage l'erreur |
| `MessageHandler/SyncCharacterOrdersHandler.php` | 50 | légitime | relance ou propage l'erreur |
| `MessageHandler/SyncCorporationAssetsHandler.php` | 108 | légitime | relance ou propage l'erreur |
| `MessageHandler/SyncCostIndicesHandler.php` | 36 | légitime | relance ou propage l'erreur |
| `MessageHandler/SyncIndustryJobsHandler.php` | 50 | légitime | relance ou propage l'erreur |
| `MessageHandler/SyncPackagedVolumesHandler.php` | 29 | légitime | relance ou propage l'erreur |
| `MessageHandler/SyncPlanetaryColoniesHandler.php` | 55 | légitime | relance ou propage l'erreur |
| `MessageHandler/SyncPublicContractsHandler.php` | 102 | légitime | relance ou propage l'erreur |
| `MessageHandler/SyncPublicContractsHandler.php` | 60 | légitime | échec journalisé avec CharacterSyncFailure, erreurs collectées ou suivi de synchro |
| `MessageHandler/SyncRegionalMarketVolumesHandler.php` | 81 | légitime | relance ou propage l'erreur |
| `MessageHandler/SyncUserMiningDataHandler.php` | 48 | légitime, à surveiller | synchro minage échouée journalisée sans suivi côté utilisateur ; le prochain tick réessaie |
| `MessageHandler/SyncWalletTransactionsHandler.php` | 57 | légitime | relance ou propage l'erreur |
| `MessageHandler/TriggerAnsiblexSyncHandler.php` | 75 | légitime | relance ou propage l'erreur |
| `MessageHandler/TriggerAssetsSyncHandler.php` | 53 | légitime | relance ou propage l'erreur |
| `MessageHandler/TriggerCorporationMiningExtractionsSyncHandler.php` | 44 | légitime | relance ou propage l'erreur |
| `MessageHandler/TriggerJitaMarketSyncHandler.php` | 41 | légitime | échec journalisé avec CharacterSyncFailure, erreurs collectées ou suivi de synchro |
| `MessageHandler/TriggerMiningOperationRecurrencesHandler.php` | 39 | légitime | relance ou propage l'erreur |
| `MessageHandler/TriggerMiningSyncHandler.php` | 53 | légitime | relance ou propage l'erreur |
| `MessageHandler/TriggerMoonTaxSyncHandler.php` | 37 | légitime | relance ou propage l'erreur |
| `MessageHandler/TriggerPveSyncHandler.php` | 53 | légitime | relance ou propage l'erreur |
| `MessageHandler/TriggerStructureMarketSyncHandler.php` | 75 | légitime | relance ou propage l'erreur |
| `MessageHandler/WarmupStructureOwnersHandler.php` | 166 | légitime | compteur d'erreurs de préchauffage, debug journalisé |

### Service

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/JitaMarketService.php` | 112, 163 | légitime | renvoie success false au suivi |
| `Service/MarketAlertService.php` | 149 | légitime | envoi de notification au mieux, journalisé |
| `Service/MarketHistoryService.php` | 95 | masque une donnée manquante | échec de synchro de l'historique : la lecture continue sur la base, une série vide ou périmée paraît être l'historique réel (voir lot R6 (#1965)) |
| `Service/StructureMarketService.php` | 475 | légitime | échec exposé (tracker, statut ou ressource) |
| `Service/StructureTradedVolumeService.php` | 59 | légitime | relance ou propage l'erreur |

### Service/Admin

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/Admin/DbalSyncRunLog.php` | 25, 50 | légitime | purge ou journal technique, échec journalisé et suivi |
| `Service/Admin/MessengerQueueService.php` | 42 | légitime | compte de messages inconnu renvoyé en null, état inconnu explicite |

### Service/ESI

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/ESI/AssetsService.php` | 437 | légitime | lot rejeté journalisé, drapeau nameResolutionLimited et repli par moitiés |
| `Service/ESI/AssetsService.php` | 583 | légitime | nom « Station #id » explicite avec système null : marque l'inconnu, pas une valeur plausible |
| `Service/ESI/AssetsService.php` | 574 | légitime | repli en cascade vers /universe/names |
| `Service/ESI/AssetsService.php` | 799 | légitime | tentative avec un autre token, debug journalisé |
| `Service/ESI/EsiErrorBudget.php` | 59, 85, 151 | légitime | cache du budget d'erreurs ESI, avertissement journalisé et valeur inconnue ou neutre |
| `Service/ESI/EsiErrorBudget.php` | 180 | masque une donnée manquante | cache illisible : familiesOf renvoie [] et le budget d'erreurs 420/429 s'affiche comme zéro erreur (voir lot R5 (#1964)) |
| `Service/ESI/EsiErrorBudgetBroadcaster.php` | 43, 62 | légitime | cache du budget d'erreurs ESI, avertissement journalisé et valeur inconnue ou neutre |
| `Service/ESI/EsiRateLimitBudget.php` | 108, 117, 364 | légitime | cache du budget d'erreurs ESI, avertissement journalisé et valeur inconnue ou neutre |
| `Service/ESI/EsiRateLimitBudget.php` | 226 | légitime, à surveiller | snapshot illisible renvoie [] ; consommé par l'administration, avertissement journalisé ; voir lot R5 (#1964) |

### Service/Industry

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/Industry/IndustryJobMatcher.php` | 257 | légitime | libération des appariements périmés échouée, warning journalisé, la suite du rapprochement continue |
| `Service/Industry/Project/OpenProjectsJobMatcher.php` | 51 | légitime, à surveiller | appariement des jobs échoué, journalisé en warning ; l'utilisateur ne voit que des jobs non appariés, à surveiller |
| `Service/Industry/Project/OpenProjectsJobMatcher.php` | 68 | légitime, à surveiller | idem 51 |

### Service/Mercure

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/Mercure/MercurePublisherService.php` | 70, 141, 168, 203, 280, 293, 318, 374, 394 | légitime | publication Mercure au mieux, l'échec n'invalide aucune donnée |

### Service/MiningOperation

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/MiningOperation/LocksMiningOperation.php` | 19 | légitime | relance ou propage l'erreur |

### Service/Notification

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/Notification/NotificationDispatcher.php` | 86, 98 | légitime | envoi de notification au mieux, journalisé |
| `Service/Notification/WebPushService.php` | 99 | légitime | envoi de notification au mieux, journalisé |

### Service/Sde

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/Sde/SdeImportService.php` | 84 | légitime | relance ou propage l'erreur |

### Service/Sync

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `Service/Sync/AnsiblexSyncService.php` | 126, 428 | légitime | relance ou propage l'erreur |
| `Service/Sync/AssetsSyncService.php` | 103, 204 | légitime | relance ou propage l'erreur |
| `Service/Sync/AssetsSyncService.php` | 221, 252 | légitime | échec journalisé avec CharacterSyncFailure, erreurs collectées ou suivi de synchro |
| `Service/Sync/BlueprintSyncService.php` | 110 | légitime | relance ou propage l'erreur |
| `Service/Sync/BlueprintSyncService.php` | 135, 166 | légitime | échec journalisé avec CharacterSyncFailure, erreurs collectées ou suivi de synchro |
| `Service/Sync/CharacterOrderSyncService.php` | 67 | légitime | relance ou propage l'erreur |
| `Service/Sync/CharacterOrderSyncService.php` | 87 | légitime | échec journalisé avec CharacterSyncFailure, erreurs collectées ou suivi de synchro |
| `Service/Sync/CharacterSyncIsolation.php` | 25 | légitime | relance ou propage l'erreur |
| `Service/Sync/CorporationMiningExtractionSyncService.php` | 63 | légitime | relance ou propage l'erreur |
| `Service/Sync/IndustryJobSyncService.php` | 97, 134, 364 | légitime | relance ou propage l'erreur |
| `Service/Sync/IndustryJobSyncService.php` | 155 | légitime | échec journalisé avec CharacterSyncFailure, erreurs collectées ou suivi de synchro |
| `Service/Sync/MiningSyncService.php` | 153 | légitime | erreur collectée dans results[errors] puis journalisée, commentaire de conception : le tick suivant réessaie |
| `Service/Sync/MiningSyncService.php` | 134 | légitime | erreur par personnage collectée dans results[errors] |
| `Service/Sync/MiningSyncService.php` | 199 | légitime | relance ou propage l'erreur |
| `Service/Sync/MoonTaxSyncService.php` | 82 | légitime | relance ou propage l'erreur |
| `Service/Sync/PlanetarySyncService.php` | 268 | légitime | nom de planète inconnu renvoyé en null |
| `Service/Sync/PlanetarySyncService.php` | 189 | légitime | relance ou propage l'erreur |
| `Service/Sync/PveSyncService.php` | 249 | légitime | relance ou propage l'erreur |
| `Service/Sync/PveSyncService.php` | 163, 173, 183, 193, 204, 313, 401, 525, 662 | légitime | échec journalisé avec CharacterSyncFailure, erreurs collectées ou suivi de synchro |
| `Service/Sync/StartupRefresh.php` | 217 | légitime | relance ou propage l'erreur |
| `Service/Sync/WalletJournalSyncService.php` | 67 | légitime | échec exposé (tracker, statut ou ressource) |
| `Service/Sync/WalletTransactionSyncService.php` | 137 | légitime | échec exposé (tracker, statut ou ressource) |
| `Service/Sync/WalletTransactionSyncService.php` | 196 | légitime | échec journalisé avec CharacterSyncFailure, erreurs collectées ou suivi de synchro |

### State/Processor

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `State/Processor/Admin/ClearCacheProcessor.php` | 53 | légitime | échec renvoyé dans la ressource de réponse (success false, message) |
| `State/Processor/Admin/PurgeFailedProcessor.php` | 46 | légitime | échec renvoyé dans la ressource de réponse (success false, message) |
| `State/Processor/Admin/RetryFailedProcessor.php` | 63 | légitime | échec renvoyé dans la ressource de réponse (success false, message) |
| `State/Processor/Admin/TriggerSyncProcessor.php` | 218 | légitime | échec renvoyé dans la ressource de réponse (success false, message) |
| `State/Processor/Assets/RefreshCharacterAssetsProcessor.php` | 75 | légitime | échec journalisé avec CharacterSyncFailure, erreurs collectées ou suivi de synchro |
| `State/Processor/Assets/RefreshCorporationAssetsProcessor.php` | 94 | légitime | relance ou propage l'erreur |
| `State/Processor/Assets/RefreshCorporationAssetsProcessor.php` | 118 | légitime | échec journalisé avec CharacterSyncFailure, erreurs collectées ou suivi de synchro |
| `State/Processor/Industry/MatchJobsProcessor.php` | 84 | légitime | échec journalisé avec CharacterSyncFailure, erreurs collectées ou suivi de synchro |
| `State/Processor/Industry/SyncCharacterSkillsProcessor.php` | 87, 97 | légitime | échec journalisé avec CharacterSyncFailure, erreurs collectées ou suivi de synchro |
| `State/Processor/Pve/ScanContractsProcessor.php` | 113 | masque une donnée manquante | un échec ESI sur les objets d'un contrat écarte le contrat sans signal : le résultat du scan paraît complet |
| `State/Processor/Pve/ScanContractsProcessor.php` | 179 | masque une donnée manquante | un échec dans le traitement d'un contrat écarte le contrat sans signal |
| `State/Processor/Pve/ScanContractsProcessor.php` | 251 | masque une donnée manquante | un échec de lecture des transactions écarte le personnage sans signal |
| `State/Processor/Pve/ScanLootContractsProcessor.php` | 113 | masque une donnée manquante | idem ScanContractsProcessor:113 |
| `State/Processor/Pve/ScanLootContractsProcessor.php` | 158 | masque une donnée manquante | idem ScanContractsProcessor:251 |
| `State/Processor/Pve/ScanLootSalesProcessor.php` | 204 | masque une donnée manquante | idem ScanContractsProcessor:113 |
| `State/Processor/Pve/ScanLootSalesProcessor.php` | 134, 255 | masque une donnée manquante | idem ScanContractsProcessor:251 |
| `State/Processor/ShoppingList/AppraiseProcessor.php` | 90 | légitime | priceError renvoyé à l'écran |
| `State/Processor/ShoppingList/AppraiseProcessor.php` | 101 | légitime | volume moyen journalier absent donne null côté ligne, non 0 |
| `State/Processor/ShoppingList/ParseProcessor.php` | 85 | légitime | priceError renvoyé à l'écran |
| `State/Processor/ShoppingList/SyncMarketProcessor.php` | 84 | légitime | échec journalisé avec CharacterSyncFailure, erreurs collectées ou suivi de synchro |

### State/Provider

| Fichier | Lignes | Verdict | Raison |
|---|---|---|---|
| `State/Provider/Contract/ContractCollectionProvider.php` | 121 | légitime | contrat marqué dans unknownContractIds |
| `State/Provider/Contract/ContractCollectionProvider.php` | 97 | légitime | contrat marqué dans unknownContractIds, état inconnu explicite |
| `State/Provider/Contract/ContractCollectionProvider.php` | 180 | légitime | prix publics inconnus renvoyés en null, état inconnu explicite |
| `State/Provider/Contract/ContractCollectionProvider.php` | 145 | légitime | relance ou propage l'erreur |
| `State/Provider/Me/SkillQueueProvider.php` | 81 | masque une donnée manquante | un échec ESI retire le personnage de la liste des files de compétences sans signal ; WalletProvider modélise déjà ce cas par un solde inconnu |
| `State/Provider/Me/WalletProvider.php` | 51 | légitime | solde inconnu rapporté explicitement (commentaire de conception) |
| `State/Provider/ShoppingList/StructureSearchProvider.php` | 77 | légitime | structure individuelle illisible ignorée, debug journalisé ; une recherche partielle est acceptable |
| `State/Provider/ShoppingList/StructureSearchProvider.php` | 86 | masque une donnée manquante | panne de recherche ESI affichée comme zéro résultat (voir lot R6 (#1965)) |

