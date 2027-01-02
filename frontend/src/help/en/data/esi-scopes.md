# ESI scopes

This table is generated from the code by `app:help:generate-tables`: do not edit it by hand.

| Scope | Used for |
| --- | --- |
| `esi-assets.read_assets.v1` | Inventory of your characters (Inventory page, asset value, materials available to projects). |
| `esi-assets.read_corporation_assets.v1` | Corporation inventory in the hangar divisions you are allowed to see. |
| `esi-characters.read_corporation_roles.v1` | Reads your corporation roles (Director, Station_Manager…) to know which corporation data you may read. |
| `esi-corporations.read_divisions.v1` | Names of the corporation hangar and wallet divisions. |
| `esi-corporations.read_structures.v1` | Corporation structures: Ansiblex jump gates, moon refineries, health of the structures a project relies on. |
| `esi-wallet.read_character_wallet.v1` | Wallet transactions of a character, to match purchases with Industry projects. |
| `esi-wallet.read_corporation_wallets.v1` | Corporation wallet journal, for the moon tax. |
| `esi-contracts.read_character_contracts.v1` | Contracts of a character: sales and courier contracts linked to projects, PVE data. |
| `esi-industry.read_character_jobs.v1` | Industry jobs of a character (Slot Tracker, project tracking). |
| `esi-industry.read_corporation_jobs.v1` | Corporation industry jobs, for jobs started on its behalf. |
| `esi-industry.read_character_mining.v1` | Mining ledger of a character and mining operations. |
| `esi-industry.read_corporation_mining.v1` | Moon extractions and observer ledger of the corporation. |
| `esi-characters.read_blueprints.v1` | Personal blueprints, for the blueprint library and project ME/TE. |
| `esi-corporations.read_blueprints.v1` | Corporation blueprints, for the blueprint library. |
| `esi-skills.read_skills.v1` | Skills of a character: training times, reprocessing level. |
| `esi-skills.read_skillqueue.v1` | Skill queue of a character: skill in training, training end and queue size, on the Characters page. |
| `esi-location.read_location.v1` | Current location of a character (system, station or structure), read on demand with a short cache and never shown to other members. |
| `esi-location.read_ship_type.v1` | Current ship of a character, for mining operations. |
| `esi-location.read_online.v1` | Online status and last login of a character, read with its location, never shown to other members. |
| `esi-fleets.read_fleet.v1` | Requested in advance: no feature reads the fleet yet. |
| `esi-universe.read_structures.v1` | Names and locations of player structures. |
| `esi-search.search_structures.v1` | Structure search, to discover Ansiblex jump gates. |
| `esi-characters.read_notifications.v1` | In-game notifications, to relay structure alerts (attack, reinforcement, low fuel, anchoring) and fill the corporation reinforcement timers. |
| `esi-killmails.read_killmails.v1` | Recent losses of your characters, to propose the lost doctrine hulls as stockpile targets (Doctrines tab), read on demand. |
| `esi-markets.structure_markets.v1` | Market prices of a structure, to compare with Jita. |
| `esi-markets.read_character_orders.v1` | Sell orders of your characters, compared with the best market price. |
| `esi-ui.open_window.v1` | Opens an in-game window (info, market, contract) from the app. |
| `esi-ui.write_waypoint.v1` | Sets the in-game destination from the app. |
| `esi-corporations.read_projects.v1` | Corporation projects, for PVE contributions. |
| `esi-planets.manage_planets.v1` | Planetary colonies: extractors, expiry alerts. |
| `esi-characters.read_standings.v1` | Character standings, for sales tax and brokerage fees. |
| `esi-corporations.read_contacts.v1` | Corporation contacts, to show the standing of a pilot (red, neutral or blue) in Intel. |
| `esi-alliances.read_contacts.v1` | Alliance contacts, to show the standing of a pilot (red, neutral or blue) in Intel. |
| `esi-fittings.read_fittings.v1` | Saved fits of your characters, to import them into a fleet doctrine (Doctrines tab), read on demand. |
