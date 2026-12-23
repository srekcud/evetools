# #1560 - LiveAnnouncer, error toasts kept, action toasts, copy helper

Front only (`frontend/src`). Circuit l, mode nuit. No backend, no migration, no new endpoint.

## Rules

1. `useAnnouncer()` (composable, module state) exposes `announce(message, priority = 'polite')`, `politeMessage`, `assertiveMessage`, `politeRevision`, `assertiveRevision`. Each call stores the message and bumps the revision of its priority, so an identical sentence is announced again.
2. `LiveAnnouncer.vue` renders two persistent visually hidden regions: `role="status"` + `aria-live="polite"` and `role="alert"` + `aria-live="assertive"`, each with `aria-atomic="true"`, each rendering the current message keyed on its revision. Mounted once in `App.vue`.
3. `stores/sync.ts`: a terminal sync event (`completed` or `error`) announces exactly one sentence (polite for completed, assertive for error) naming the sync with its `notifications.syncTitles.*` label (raw `syncType` when no label). `started` and `in_progress` events announce nothing. Silent sync types (`corporation-mining-extractions`, `wallet-journal`) announce nothing. The label map and the silent set move to `src/constants/syncTitles.ts` and `useNotificationFeed` imports them (no duplication).
4. `useToast().showToast` announces the message through the announcer: `error` assertive, other types polite.
5. An `error` toast has no auto-close: it stays until `dismissToast(id)` is called. `success` and `warning` toasts keep the 3.5 s auto-close. `dismissToast(id)` is exported by `useToast`.
6. `ToastContainer.vue`: every toast has a close button labelled `common.actions.close` that dismisses it; the container sits at `top-16` on mobile and `md:top-6` from the `md` breakpoint (under the header, clear of the bell and the account menu). The toast element itself carries no live role (the announcer announces, so a screen reader hears each toast once).
7. `SyncProgressBar.vue` (`components/common`): props `progress: number | null`, `label: string`. Renders `role="progressbar"`, `aria-valuemin="0"`, `aria-valuemax="100"`, `aria-valuenow` = progress when known, `aria-valuenow` omitted (indeterminate) when `null`, `aria-label` = label; the fill width follows the progress. `Assets.vue` uses it in place of the inline bar.
8. `useClipboardCopy()` (composable) exposes `copyText(text, successMessage): Promise<boolean>`: it awaits `navigator.clipboard.writeText`; on success it toasts `successMessage` (success) and returns true; on failure it toasts `common.clipboard.copyFailed` (error) and returns false. `AppraisalActions.vue` uses it for the Jita multibuy, structure multibuy and table copies, and shows the "copied" state only after the write resolved.
9. Industry (group project) action toasts, each success a short success toast, each failure an error toast carrying the failure message:
   - `GroupIndustryDetail.vue`: project saved (after `handleEditSave` resolves), project deleted (shown even though the route leaves to the project list: the container is global); a failed delete (store error) toasts the error and stays on the page.
   - `ContributionTable.vue`: contribution approved, contribution rejected (also after approve-all: one "contributions approved" toast); store error toasts the error.
   - `PendingRequestsTable.vue`: member accepted, member rejected; store error toasts the error.
   - `useProjectJobActions.ts`: job linked, job unlinked; failure toasts the failure message in addition to the existing inline error.

## Examples

| Event | Announcer | Toast |
|---|---|---|
| `industry-jobs` completed | polite: "Industry jobs sync finished." | none |
| `character-assets` error | assertive: "Character assets sync failed." | none |
| `character-assets` in_progress 40 % | nothing | none |
| `showToast('Saved', 'success')` | polite "Saved" | closes by itself after 3.5 s |
| `showToast('Save failed', 'error')` | assertive "Save failed" | still there after 10 s until closed |
| copy rejected by the browser | assertive copy-failed sentence | error toast, no "copied" state |

## Edge cases

- Two toasts with the same text: two announcements (revision bumps).
- `dismissToast` of an unknown id does nothing.
- `SyncProgressBar` with `progress` above 100 or below 0 clamps the fill to 0..100.

## Out of scope

- `hud-updated` announcements (the issue lists the problem; the expected list does not ask for them, left for a follow-up).
- The other nine clipboard sites (`MaterialSourcing`, `ProjectSellOrdersCard`, `AppraisalResults`, `useEscalationHelpers`, ...): "when touched".
- Removing `useCopyFeedback` or any existing setting, field, route or screen.

## Open decisions (night mode, none blocking)

- Warning toasts keep the auto-close (the issue only asks errors to stay).

## Prod actions

None.
