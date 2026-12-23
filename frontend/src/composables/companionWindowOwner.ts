import { i18n } from '@/i18n'
import { useToast } from '@/composables/useToast'

export type CompanionOwner = 'mining' | 'group' | 'pi' | 'intel'

export type CompanionWindowKind = 'pip' | 'popup'

const OWNERS: readonly CompanionOwner[] = ['mining', 'group', 'pi', 'intel']

const holders = new Map<CompanionOwner, () => void>()

function othersOf(owner: CompanionOwner): CompanionOwner[] {
  return OWNERS.filter(candidate => candidate !== owner)
}

export function otherOwnerHolding(owner: CompanionOwner): CompanionOwner | null {
  return othersOf(owner).find(other => holders.has(other)) ?? null
}

export function claimCompanionWindow(
  owner: CompanionOwner,
  windowKind: CompanionWindowKind,
  heldByOther: CompanionOwner | null,
  onReplaced: () => void,
): CompanionOwner | null {
  const replaced = windowKind === 'pip' ? othersOf(owner).filter(other => holders.has(other)) : []
  holders.set(owner, onReplaced)
  if (windowKind !== 'pip' || heldByOther === null) return null
  replaced.forEach(other => {
    const closeReplaced = holders.get(other)
    holders.delete(other)
    closeReplaced?.()
    useToast().showToast(i18n.global.t(`companionWindow.replaced.${other}`), 'warning')
  })
  return heldByOther
}

export function releaseCompanionWindow(owner: CompanionOwner): void {
  holders.delete(owner)
}
