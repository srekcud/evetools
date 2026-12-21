import { apiRequest } from '@/services/api'
import type { BomItem, GroupProject } from '@/stores/group-industry/types'
import { bomLine, characterLocation, companionProject, placedAction, projectTransportLegs, stationTransfer, stockProposal } from './components/group-industry/companionFixtures'
import { deferred, type Deferred } from './deferred'
import type { StartupSyncAnswer } from './startupRefreshHarness'

export const PROJECTS_PATH = '/industry/projects'
export const POSITIONS_PATH = '/me/characters/locations'
export const STARTUP_REFRESH_PATH = '/me/startup-refresh'
export const ISHTAR_ID = 'project-ishtar'
export const HAMMERHEAD_ID = 'project-hammerhead'
export const RAVEN_ID = 'project-raven'
export const DONE_ID = 'project-done'

export const PROJECT_READ_SUFFIXES = ['', '/bom', '/chain', '/cockpit', '/place-actions', '/station-transfers', '/transport-legs', '/intermediate-stock-proposal'] as const

const FIRST_BOM_BY_PROJECT: Record<string, BomItem> = {
  [ISHTAR_ID]: bomLine({ id: 'bom-ishtar', typeId: 34, typeName: 'Tritanium', requiredQuantity: 4_000 }),
  [HAMMERHEAD_ID]: bomLine({ id: 'bom-hammerhead', typeId: 35, typeName: 'Pyerite', requiredQuantity: 2_500 }),
  [RAVEN_ID]: bomLine({ id: 'bom-raven', typeId: 36, typeName: 'Mexallon', requiredQuantity: 700 }),
}

export interface ProjectBackend {
  projects: GroupProject[]
  bomOf: Record<string, BomItem[]>
  startup: { applies: boolean; syncs: StartupSyncAnswer[] }
  failing: Set<string>
  hold(endpoint: string): Deferred<void>
  requested(): string[]
  requestsTo(endpoint: string): number
  requestsOfProjects(): string[]
}

export function projectOf(id: string, name: string, overrides: Partial<GroupProject> = {}): GroupProject {
  return companionProject({ id, name, ...overrides })
}

export function activeProjects(): GroupProject[] {
  return [projectOf(ISHTAR_ID, 'Ishtar batch'), projectOf(HAMMERHEAD_ID, 'Hammerhead batch', { status: 'published' }), projectOf(DONE_ID, 'Old batch', { status: 'completed' })]
}

export function installProjectBackend(projects: GroupProject[]): ProjectBackend {
  const holds = new Map<string, Deferred<void>>()
  const backend: ProjectBackend = {
    projects,
    bomOf: Object.fromEntries(Object.entries(FIRST_BOM_BY_PROJECT).map(([id, line]) => [id, [line]])),
    startup: { applies: true, syncs: [] },
    failing: new Set(),
    hold(endpoint) {
      const gate = deferred<void>()
      holds.set(endpoint, gate)
      return gate
    },
    requested: () => vi.mocked(apiRequest).mock.calls.map(([endpoint]) => endpoint),
    requestsTo: endpoint => backend.requested().filter(candidate => candidate === endpoint).length,
    requestsOfProjects: () => backend.requested().filter(endpoint => endpoint === POSITIONS_PATH || endpoint.startsWith(`${PROJECTS_PATH}/`)),
  }

  function answerOf(endpoint: string): unknown {
    if (endpoint === STARTUP_REFRESH_PATH) return backend.startup
    if (endpoint === PROJECTS_PATH) return backend.projects
    if (endpoint === POSITIONS_PATH) return [characterLocation()]
    const read = backend.projects
      .flatMap(project => PROJECT_READ_SUFFIXES.map(suffix => ({ project, suffix })))
      .find(({ project, suffix }) => endpoint === `${PROJECTS_PATH}/${project.id}${suffix}`)
    if (read === undefined) return []
    const { project, suffix } = read
    switch (suffix) {
      case '': return project
      case '/bom': return backend.bomOf[project.id] ?? []
      case '/chain': return { id: project.id, nodes: [] }
      case '/cockpit': return { priceAlert: null, undercutOrders: [] }
      case '/place-actions': return [placedAction({ id: `action-${project.id}`, projectId: project.id })]
      case '/station-transfers': return [stationTransfer({ id: `transfer-${project.id}` })]
      case '/transport-legs': return projectTransportLegs()
      default: return stockProposal({ id: `proposal-${project.id}` })
    }
  }

  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
    const gate = holds.get(endpoint)
    if (gate !== undefined) await gate.promise
    if (backend.failing.has(endpoint)) throw new Error(`Failed to fetch ${endpoint}`)
    return answerOf(endpoint)
  })
  return backend
}
