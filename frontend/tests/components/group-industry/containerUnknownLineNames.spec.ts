import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ContainerBanner from '@/components/group-industry/ContainerBanner.vue'
import ContainerLineStatus from '@/components/group-industry/ContainerLineStatus.vue'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { ContainerVerification } from '@/stores/group-industry/types'

const i18n = () => createI18n({ legacy: false, locale: 'en', messages: { en, fr } })

const unknownCadmium: ContainerVerification = {
  bomItemId: 'bom-cadmium',
  typeId: 16647,
  typeName: 'Cadmium',
  requiredQuantity: 1000,
  containerQuantity: null,
  consumedQuantity: null,
  status: 'unknown',
  unknownReason: 'job_consumption_unknown',
  assetsSyncedAt: null,
  missingContainerNames: [],
  unknownLineNames: ['Fernite Carbide', 'Sylramic Fibers'],
  stockStations: null,
}

describe('container check unknown because of launched job lines', () => {
  it('names the lines next to the reason in the banner', () => {
    setActivePinia(createPinia())
    useGroupProjectStore().containerVerification = [unknownCadmium]

    const text = mount(ContainerBanner, {
      props: { containerNames: ['Build'], projectId: 'project-hull-run' },
      global: { plugins: [i18n()] },
    }).text()

    expect([text.includes(en.groupIndustry.container.unknownReasons.job_consumption_unknown), text.includes('Fernite Carbide'), text.includes('Sylramic Fibers')]).toEqual([true, true, true])
  })

  it('names the lines on the unknown material line', () => {
    const text = mount(ContainerLineStatus, {
      props: { verification: unknownCadmium },
      global: { plugins: [i18n()] },
    }).text()

    expect([text.includes('Fernite Carbide'), text.includes('Sylramic Fibers')]).toEqual([true, true])
  })
})
