import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import PiPlanetSetupDrawing from '@/components/planetary/PiPlanetSetupDrawing.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { setupPositions, type PlanetSetup, type SetupNode } from '@/utils/planetarySetup'

function drawing(setup: PlanetSetup) {
  return mount(PiPlanetSetupDrawing, {
    props: { setup },
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })] },
  })
}

function viewBoxOf(wrapper: ReturnType<typeof drawing>): { minX: number, minY: number, width: number, height: number } {
  const [minX, minY, width, height] = (wrapper.attributes('viewBox') as string).split(/\s+/).map(Number)
  return { minX, minY, width, height }
}

function factoriesAroundOneLaunchpad(count: number): PlanetSetup {
  const factories = Array.from({ length: count }, (_, index): SetupNode => ({ id: index + 1, kind: 'factory', tier: 'P3' }))
  return {
    nodes: [{ id: 0, kind: 'launchpad', tier: null }, ...factories],
    links: factories.map(factory => ({ from: factory.id, to: 0 })),
  }
}

const MIXED_SETUP: PlanetSetup = {
  nodes: [
    { id: 0, kind: 'launchpad', tier: null },
    { id: 1, kind: 'factory', tier: 'P2' },
    { id: 2, kind: 'factory', tier: 'P2' },
    { id: 3, kind: 'factory', tier: 'P3' },
    { id: 4, kind: 'factory', tier: 'P3' },
    { id: 5, kind: 'factory', tier: 'P3' },
    { id: 6, kind: 'extractor', tier: null },
  ],
  links: [{ from: 1, to: 0 }, { from: 2, to: 0 }, { from: 3, to: 0 }, { from: 4, to: 0 }, { from: 5, to: 0 }, { from: 6, to: 0 }],
}

enableAutoUnmount(afterEach)

describe('PiPlanetSetupDrawing', () => {
  it('draws a launchpad, an extractor, factories tagged by tier and one line per link in an image summarised for screen readers', () => {
    const wrapper = drawing(MIXED_SETUP)

    expect(wrapper.element.tagName.toLowerCase()).toBe('svg')
    expect(wrapper.attributes('role')).toBe('img')
    expect(wrapper.findAll('[data-kind="launchpad"]')).toHaveLength(1)
    expect(wrapper.findAll('[data-kind="extractor"]')).toHaveLength(1)
    expect(wrapper.findAll('[data-kind="factory"]').map(factory => factory.attributes('data-tier'))).toEqual(['P2', 'P2', 'P3', 'P3', 'P3'])
    expect(wrapper.findAll('[data-testid="planets-setup-link"]')).toHaveLength(6)
    const label = wrapper.attributes('aria-label') as string
    expect(label).toContain('P2')
    expect(label).toContain('P3')
    expect(label).toContain('3')
    const withoutExtractor = drawing({ nodes: MIXED_SETUP.nodes.slice(0, 6), links: MIXED_SETUP.links.slice(0, 5) })
    expect(withoutExtractor.attributes('aria-label')).not.toBe(label)
  })

  it('grows the viewBox with the rings so that 45 factories on three rings stay inside it', () => {
    const small = viewBoxOf(drawing(factoriesAroundOneLaunchpad(8)))
    const largeSetup = factoriesAroundOneLaunchpad(45)
    const large = viewBoxOf(drawing(largeSetup))

    expect(large.width).toBeGreaterThan(small.width)
    expect(large.height).toBeGreaterThan(small.height)
    const positions = setupPositions(largeSetup)
    largeSetup.nodes.forEach(node => {
      expect(positions[node.id].x).toBeGreaterThanOrEqual(large.minX)
      expect(positions[node.id].x).toBeLessThanOrEqual(large.minX + large.width)
      expect(positions[node.id].y).toBeGreaterThanOrEqual(large.minY)
      expect(positions[node.id].y).toBeLessThanOrEqual(large.minY + large.height)
    })
  })
})
