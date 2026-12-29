# Journal des défauts échappés

Un défaut entre ici s'il a **franchi les preuves** : trouvé après la fusion dans `main` (signalement d'un joueur ou de Sylvain, prod, CI de `main`) dans un comportement livré par un lot. Un défaut arrêté avant la fusion par les gates ou les relecteurs reste dans le journal du thread.

Le thread qui corrige le défaut ajoute la ligne dans sa PR (`/fix-group` 2c). `/skill-retro` relit les lignes ajoutées depuis la dernière rétro : une cause racine vue deux fois devient une règle automatisée (test d'architecture, règle PHPStan ou deptrac, hook) ou une modification de skill.

| Date | Issue | Lot d'origine | Gate franchi | Cause racine | Correction proposée sur le circuit |
|---|---|---|---|---|---|
| 2026-12-29 | #1984 | #1249 (projet dédié à un personnage, `SkillsConfig.vue`) | vue-tsc (type manuel `CharacterSkill.characterId: number`), tests `skillsConfig*` (fixtures numériques) | Le type manuel disait que `characterId` est un nombre alors que l'API renvoie l'UUID du personnage : `eveCharacterId === skill.characterId` ne correspondait jamais et le sélecteur de projet ne s'affichait pas. Trouvé quand le type est devenu celui généré | Types générés depuis OpenAPI (cette issue), fixtures en UUID |
| 2026-12-30 | #1984 | lot Approvisionnement et plan minéral du projet (`MaterialSourcing.vue`, `MineralPlanPanel.vue`) | vue-tsc (types manuels `typeName: string`, `market: 'jita' \| 'structure'`), tests `materialSourcing*`, `mineralPlanPanel` (fixtures sans cas nul ni marché inconnu) | Les types manuels niaient deux cas que l'API émet : un nom de type nul (la liste multibuy copiée contenait `null\t600`) et un marché `unknown` (pastille de la ligne directe du plan minéral sans style). Trouvé quand le type est devenu celui généré | Types générés depuis OpenAPI (cette issue) ; tests ajoutés pour les deux cas |
