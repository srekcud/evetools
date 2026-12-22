<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { TIER_CONFIG } from '@/composables/usePlanetaryHelpers'
import { setupPositions, summarizeSetup, type PlanetSetup, type SetupNode } from '@/utils/planetarySetup'

const NODE_RADIUS = 14
const VIEWBOX_PADDING = 28
const NEUTRAL_CLASS = 'text-slate-300'
const EXTRACTOR_CLASS = 'text-emerald-400'
const FILL_OPACITY = 0.25

const props = defineProps<{ setup: PlanetSetup }>()

const { t } = useI18n()

const positions = computed(() => setupPositions(props.setup))
const summary = computed(() => summarizeSetup(props.setup))

const viewBox = computed(() => {
  const points = Object.values(positions.value)
  const xs = points.map(point => point.x)
  const ys = points.map(point => point.y)
  const minX = Math.min(...xs) - NODE_RADIUS - VIEWBOX_PADDING
  const minY = Math.min(...ys) - NODE_RADIUS - VIEWBOX_PADDING
  const width = Math.max(...xs) + NODE_RADIUS + VIEWBOX_PADDING - minX
  const height = Math.max(...ys) + NODE_RADIUS + VIEWBOX_PADDING - minY
  return `${minX} ${minY} ${width} ${height}`
})

const links = computed(() =>
  props.setup.links.map(link => ({
    key: `${link.from}-${link.to}`,
    from: positions.value[link.from],
    to: positions.value[link.to],
  })),
)

function diamondPoints(node: SetupNode): string {
  const { x, y } = positions.value[node.id]
  return `${x},${y - NODE_RADIUS} ${x + NODE_RADIUS},${y} ${x},${y + NODE_RADIUS} ${x - NODE_RADIUS},${y}`
}

const label = computed(() => {
  const factories = summary.value.factoriesByTier.map(entry => `${entry.tier} × ${entry.count}`).join(', ')
  const base = t('pi.planner.planets.setup.aria', { launchpads: summary.value.launchpads, factories })
  return summary.value.hasExtractor ? `${base} ${t('pi.planner.planets.setup.ariaExtractor')}` : base
})

function tierClass(node: SetupNode): string {
  return node.tier === null ? NEUTRAL_CLASS : TIER_CONFIG[node.tier].badgeText
}
</script>

<template>
  <svg :viewBox="viewBox" class="h-auto w-full max-w-2xl" role="img" :aria-label="label">
    <line
      v-for="link in links"
      :key="link.key"
      data-testid="planets-setup-link"
      :x1="link.from.x"
      :y1="link.from.y"
      :x2="link.to.x"
      :y2="link.to.y"
      class="stroke-slate-600"
      stroke-width="1.5"
    />
    <template v-for="node in setup.nodes" :key="node.id">
      <rect
        v-if="node.kind === 'launchpad'"
        data-kind="launchpad"
        :x="positions[node.id].x - NODE_RADIUS"
        :y="positions[node.id].y - NODE_RADIUS"
        :width="NODE_RADIUS * 2"
        :height="NODE_RADIUS * 2"
        :fill-opacity="FILL_OPACITY"
        :class="['fill-current stroke-current', NEUTRAL_CLASS]"
        stroke-width="2"
      />
      <circle
        v-else-if="node.kind === 'factory'"
        data-kind="factory"
        :data-tier="node.tier"
        :cx="positions[node.id].x"
        :cy="positions[node.id].y"
        :r="NODE_RADIUS"
        :fill-opacity="FILL_OPACITY"
        :class="['fill-current stroke-current', tierClass(node)]"
        stroke-width="2"
      />
      <polygon
        v-else
        data-kind="extractor"
        :points="diamondPoints(node)"
        :fill-opacity="FILL_OPACITY"
        :class="['fill-current stroke-current', EXTRACTOR_CLASS]"
        stroke-width="2"
      />
    </template>
  </svg>
</template>
