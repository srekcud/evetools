# Journal des défauts échappés

Un défaut entre ici s'il a **franchi les preuves** : trouvé après la fusion dans `main` (signalement d'un joueur ou de Sylvain, prod, CI de `main`) dans un comportement livré par un lot. Un défaut arrêté avant la fusion par les gates ou les relecteurs reste dans le journal du thread.

Le thread qui corrige le défaut ajoute la ligne dans sa PR (`/fix-group` 2c). `/skill-retro` relit les lignes ajoutées depuis la dernière rétro : une cause racine vue deux fois devient une règle automatisée (test d'architecture, règle PHPStan ou deptrac, hook) ou une modification de skill.

| Date | Issue | Lot d'origine | Gate franchi | Cause racine | Correction proposée sur le circuit |
|---|---|---|---|---|---|
