import { ref } from 'vue'

export const PLANET_TYPE_STORAGE_KEY = 'evetools_pi_layout_planet_type'

function readStoredPlanetType(): string | null {
  try {
    return localStorage.getItem(PLANET_TYPE_STORAGE_KEY)
  } catch {
    return null
  }
}

export function useRememberedPlanetType() {
  const remembered = ref<string | null>(readStoredPlanetType())

  function remember(planetTypeName: string): void {
    remembered.value = planetTypeName
    try {
      localStorage.setItem(PLANET_TYPE_STORAGE_KEY, planetTypeName)
    } catch {
      return
    }
  }

  return { remembered, remember }
}
