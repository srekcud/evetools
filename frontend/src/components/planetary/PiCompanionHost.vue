<script setup lang="ts">
import { useEventListener } from '@vueuse/core'
import { onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import {
  COMPANION_WINDOW_SIZES,
  recallCompanionWindowSize,
  rememberCompanionWindowSize,
  type CompanionWindowSizeKey,
} from '@/components/group-industry/companionWindowSize'
import PiCompanion from '@/components/planetary/PiCompanion.vue'
import { useDetachedWindow } from '@/composables/useDetachedWindow'
import { useToast } from '@/composables/useToast'
import { usePiCompanionStore } from '@/stores/piCompanion'
import { usePlanetaryStore } from '@/stores/planetary'
import { usePlanetaryPendingStockStore } from '@/stores/planetaryPendingStock'
import { usePlanetarySupplyStore } from '@/stores/planetarySupply'
import { usePlanetarySupplyHoldersStore } from '@/stores/planetarySupplyHolders'

const BACKGROUND_RGB = '2 6 23'

const { t } = useI18n()
const router = useRouter()
const companion = usePiCompanionStore()
const planetaryStore = usePlanetaryStore()
const supplyStore = usePlanetarySupplyStore()
const holdersStore = usePlanetarySupplyHoldersStore()
const pendingStore = usePlanetaryPendingStockStore()
const { showToast } = useToast()
const detached = useDetachedWindow('pi')

const size = ref<CompanionWindowSizeKey>(recallCompanionWindowSize())
const mountPoint = shallowRef<HTMLElement | null>(null)

function noticeText(): string | null {
  const notice = detached.notice.value
  if (notice === null) return null
  const text = t(`groupIndustry.companion.notices.${notice}`)
  return detached.noticeCause.value === null ? text : `${text} (${detached.noticeCause.value})`
}

function refreshData(): Promise<unknown> {
  return Promise.all([supplyStore.loadRefill(), supplyStore.fetchInputNeeds(), holdersStore.fetchSupplyHolders(), pendingStore.fetchPendingStock()])
}

function openWindowContent(opened: Window): void {
  const windowDocument = opened.document
  windowDocument.title = t('piCompanion.windowTitle')
  windowDocument.body.style.margin = '0'
  windowDocument.body.style.backgroundColor = `rgb(${BACKGROUND_RGB})`
  const container = windowDocument.createElement('div')
  container.style.height = '100vh'
  windowDocument.body.appendChild(container)
  mountPoint.value = container
}

function closeWindowContent(): void {
  mountPoint.value?.remove()
  mountPoint.value = null
}

async function openWindow(): Promise<void> {
  const handle = await detached.open(COMPANION_WINDOW_SIZES[size.value])
  if (handle === null) {
    const refusal = noticeText()
    if (refusal !== null) showToast(refusal, 'warning')
    companion.close()
    return
  }
  if (!companion.isOpen) {
    detached.close()
    return
  }
  openWindowContent(handle.window)
}

function toggleSize(): void {
  size.value = size.value === 'bar' ? 'column' : 'bar'
  rememberCompanionWindowSize(size.value)
  detached.resize(COMPANION_WINDOW_SIZES[size.value].width, COMPANION_WINDOW_SIZES[size.value].height)
}

function openStock(): Promise<unknown> {
  window.focus()
  return router.push({ name: 'planetary', query: { tab: 'stock' } })
}

watch(
  () => companion.isOpen,
  (isOpen) => {
    if (!isOpen) {
      detached.close()
      closeWindowContent()
      return
    }
    void refreshData()
    if (!detached.isOpen.value && !detached.isOpening.value) void openWindow()
  },
  { immediate: true },
)

watch(
  () => planetaryStore.lastSyncAt,
  () => {
    if (companion.isOpen) void refreshData()
  },
)

watch(detached.isOpen, (isOpen) => {
  if (isOpen) return
  closeWindowContent()
  companion.close()
})

useEventListener(window, 'pagehide', () => detached.close())

onBeforeUnmount(() => {
  detached.close()
  closeWindowContent()
})
</script>

<template>
  <Teleport v-if="mountPoint !== null" :to="mountPoint">
    <PiCompanion :size="size" :notice="noticeText()" @toggle-size="toggleSize" @open-stock="openStock" />
  </Teleport>
</template>
