export type PilotPosition = { index: number; total: number }

export function pilotPosition(characterIds: readonly number[], currentId: number | null): PilotPosition | null {
  if (currentId === null) return null
  const position = characterIds.indexOf(currentId)
  return position === -1 ? null : { index: position + 1, total: characterIds.length }
}

export function nextPilotId(characterIds: readonly number[], currentId: number | null): number | null {
  if (currentId === null) return null
  const position = characterIds.indexOf(currentId)
  if (position === -1) return null
  return characterIds[(position + 1) % characterIds.length] ?? null
}
