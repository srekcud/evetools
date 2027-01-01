# #2211 — Relay the in-game structure notifications (attack, reinforce, low fuel, anchoring)

Circuit: l. Backend (one migration, one scheduled task, no new API resource) and a small frontend extension of the notification hub.

## Context

`esi-characters.read_notifications.v1` is already requested (`AuthenticationService::REQUIRED_SCOPES`) and read by nothing. `NotificationDispatcher` already persists, publishes on Mercure (`/user/{userId}/notifications`), sends Web push (per-category preference) and Discord (planetary only). This lot adds the reader and the relay.

## Rules

1. `StructureNotificationRelay` (service, `App\Service\Notification`) reads `GET /characters/{eveCharacterId}/notifications/` for every character of a user that has a valid auth and the scope `esi-characters.read_notifications.v1` (new constant `EveConstants::CHARACTER_NOTIFICATIONS_SCOPE`). A character failing (ESI error, expired auth) never stops the next ones; the failure is logged with the character id.
2. Known types (`StructureNotificationType` backed enum, value = ESI `type`): `StructureUnderAttack`, `StructureLostShields`, `StructureLostArmor`, `StructureDestroyed`, `StructureFuelAlert`, `StructureWentLowPower`, `StructureServicesOffline`, `StructureAnchoring`, `StructureUnanchoring`. Any other type is ignored: no alert, no receipt, counted as `ignoredUnknownType`.
3. Levels: `StructureUnderAttack`, `StructureDestroyed` → `critical`; `StructureLostShields`, `StructureLostArmor` → `error`; `StructureFuelAlert`, `StructureWentLowPower`, `StructureServicesOffline`, `StructureUnanchoring` → `warning`; `StructureAnchoring` → `info`.
4. Dedup: a `StructureNotificationReceipt` entity (table `structure_notification_receipts`: uuid id, `user_id` FK cascade on delete, `notification_id` bigint, `received_at`, unique `(user_id, notification_id)`) records each relayed ESI `notification_id`. A notification whose id already has a receipt for that user is skipped and counted as `duplicate`. Two characters of the same user, or of two users of the same corporation, receive the same ESI id: each user is alerted once, never twice.
5. Age: a notification older than 24 hours (ESI `timestamp` against the injected clock) is never relayed and counted as `stale` (first run, re-authorisation). No receipt is written for it.
6. Payload: the ESI `text` is YAML (`Symfony\Component\Yaml\Yaml`). Read `solarsystemID` and `structureTypeID` (and `structureID` from `structureShowInfoData[2]` when `structureID` is absent). The title is English per type ("Structure under attack", "Structure shields lost", "Structure armor lost", "Structure destroyed", "Structure low on fuel", "Structure low power", "Structure services offline", "Structure anchoring", "Structure unanchoring"). The message reads "`<structure type name>` in `<system name>`" (names from the SDE: `InvType`, `MapSolarSystem`); a missing SDE row shows "Structure type #id" / "System #id" (an explicit id, never blank). `data` carries `notificationId`, `type`, `structureId`, `solarSystemId`, `corporationId` of the reading character, `notifiedAt`. Route `null`.
7. A `text` that is not a YAML map, or a known type missing both `solarsystemID` and `structureTypeID`, is counted as `unreadable`, logged with the notification id, produces no alert and no receipt (never a blank or default alert).
8. Dispatch goes through `NotificationDispatcher::dispatch()` with the new category `Notification::CATEGORY_STRUCTURE_ALERT = 'structure_alert'`. Receipt and notification are written in the same flow; a disabled preference still writes the receipt (the user refused, do not retry on the next tick).
9. Discord: the dispatcher also sends `structure_alert` notifications to the user's Discord webhook (today only `planetary`). Web push follows the existing per-category preference (`isPushEnabled`).
10. The relay returns a `StructureNotificationRelayReport` (`relayed`, `duplicates`, `stale`, `ignoredUnknownType`, `unreadable`, `characters`, `failedCharacters`) with `merge()` to add reports; the handler logs it at info and puts a one-line summary in `SyncTracker::complete`.
11. Schedule: message `CheckStructureNotifications` every 5 minutes in `SyncScheduler::everyViaAsync`, handler `CheckStructureNotificationsHandler` (SyncTracker key `structure-notifications`, same shape as `CheckMoonChunkAlertsHandler`), iterating users with at least one active valid character (`CharacterRepository::findActiveWithValidTokens`). ESI reads use `EsiClient::getWithCache` so the 10-minute ESI expiry is honoured (ETag revalidation).
12. Preferences: `UserNotificationPreferenceRepository::ALL_CATEGORIES` gains `structure_alert`; the preferences API, the hub filter and the category icon/colour list it. No default threshold.
13. Purge: `PurgeOldNotificationsHandler` also deletes receipts older than 30 days (`StructureNotificationReceiptRepository::deleteOlderThan`), its log line gains the count.
14. Help: the description of the scope `esi-characters.read_notifications.v1` (FR and EN, `HelpDescriptions`) says the structure alerts are relayed; `CheckStructureNotifications` is described in `HelpDescriptions` (every 5 minutes); regenerate the tables with `app:help:generate-tables`; add the row to the scheduler table of `CLAUDE.md`.
15. Frontend: `NotificationCategory` gains `structure_alert`; icon and colour in `notificationConstants.ts`; filter entry in `NotificationDropdown.vue`; FR and EN labels under `notificationHub.categories.structure_alert` and wherever the preferences panel lists categories.

## Examples

| Case | Result |
|---|---|
| `StructureUnderAttack` id 9001 returned twice (two polls, or two characters of the user) | one notification, one receipt, `duplicates = 1` |
| Same id 9001 read by a character of user B (same corporation) | user B alerted once |
| Type `CorpAllBillMsg` | nothing persisted, `ignoredUnknownType = 1` |
| `StructureFuelAlert` timestamped 30 h ago | nothing, `stale = 1` |
| `text: "garbage"` on a known type | `unreadable = 1`, no alert |
| Preference `structure_alert` disabled | receipt written, no notification |
| Character without the scope | skipped, no ESI call |
| ESI 5xx for character A | character B still processed, `failedCharacters = 1` |

## Edge cases

- Notification list empty: report of zeros, no error.
- `timestamp` unparsable: counted as `unreadable`.
- Clock injected (`ClockInterface`), never `new \DateTimeImmutable()` in the relay.
- Mercure: no new topic; alerts travel on the existing `/user/{userId}/notifications` topic.

## Out of scope

- Reading corporation structures, fuel levels or timers (PR #2229 / issue #2210 owns `structure_fuel`; this lot does not depend on it).
- Resolving the player-given structure name (needs `esi-universe.read_structures.v1` per structure).
- Marking ESI notifications read, reinforcement timers, a structures page.
- Other ESI notification types (war, sovereignty, bills).

## Open decisions (journal)

- Category: one `structure_alert` for all nine types rather than one per type; split later if players ask for per-type mute.
- Overlap with #2210: its `structure_fuel` alert (polled fuel levels, staged) and the in-game `StructureFuelAlert` relayed here can both fire for one structure; kept separate (different sources), noted for Sylvain.
- `[À CONFIRMER]` exact YAML keys of each type's `text` are read defensively (rule 6, 7); a real sample per type is not in the repo.
