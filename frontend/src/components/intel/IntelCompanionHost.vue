<script setup lang="ts">
import { useEventListener, useIntervalFn } from '@vueuse/core'
import { onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import IntelCompanion from '@/components/intel/IntelCompanion.vue'
import { useDetachedWindow } from '@/composables/useDetachedWindow'
import { useIntelReader } from '@/composables/useIntelReader'
import { useToast } from '@/composables/useToast'
import {
  INTEL_COMPANION_WINDOW_SIZES,
  recallIntelCompanionSize,
  rememberIntelCompanionSize,
  type IntelCompanionSizeKey,
} from '@/intel/intelCompanionSize'
import { useIntelCompanionStore } from '@/stores/intelCompanion'
import { useIntelMapStore } from '@/stores/intelMap'

const BACKGROUND_RGB = '2 6 23'
const LOCATION_REFRESH_MS = 30_000

const { t } = useI18n()
const router = useRouter()
const companion = useIntelCompanionStore()
const intelStore = useIntelMapStore()
const { showToast } = useToast()
const detached = useDetachedWindow('intel')

const size = ref<IntelCompanionSizeKey>(recallIntelCompanionSize())
const mountPoint = shallowRef<HTMLElement | null>(null)

const locationRefresh = useIntervalFn(() => void intelStore.loadOwnCharacters(), LOCATION_REFRESH_MS, { immediate: false })

function noticeText(): string | null {
  const notice = detached.notice.value
  if (notice === null) return null
  const text = t(`groupIndustry.companion.notices.${notice}`)
  return detached.noticeCause.value === null ? text : `${text} (${detached.noticeCause.value})`
}

function openWindowContent(opened: Window): void {
  const windowDocument = opened.document
  windowDocument.title = t('intelCompanion.windowTitle')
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
  const handle = await detached.open(INTEL_COMPANION_WINDOW_SIZES[size.value])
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

function setSize(next: IntelCompanionSizeKey): void {
  size.value = next
  rememberIntelCompanionSize(next)
  detached.resize(INTEL_COMPANION_WINDOW_SIZES[next].width, INTEL_COMPANION_WINDOW_SIZES[next].height)
}

function openSources(): Promise<unknown> {
  window.focus()
  return router.push({ name: 'intel-sources' })
}

watch(
  () => companion.isOpen,
  (isOpen) => {
    if (!isOpen) {
      locationRefresh.pause()
      detached.close()
      closeWindowContent()
      return
    }
    void useIntelReader().ensureStarted()
    locationRefresh.resume()
    if (!detached.isOpen.value && !detached.isOpening.value) void openWindow()
  },
  { immediate: true },
)

watch(detached.isOpen, (isOpen) => {
  if (isOpen) return
  closeWindowContent()
  companion.close()
})

useEventListener(window, 'pagehide', () => {
  detached.close()
  companion.close()
})

onBeforeUnmount(() => {
  locationRefresh.pause()
  detached.close()
  closeWindowContent()
})
</script>

<template>
  <Teleport v-if="mountPoint !== null" :to="mountPoint">
    <IntelCompanion :size="size" :notice="noticeText()" @set-size="setSize" @open-sources="openSources" />
  </Teleport>
</template>
