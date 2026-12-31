import type { VueWrapper } from '@vue/test-utils'

export async function openBomDetails(wrapper: VueWrapper): Promise<VueWrapper> {
  for (const toggle of wrapper.findAll('[data-testid^="bom-row-toggle-"]')) await toggle.trigger('click')
  return wrapper
}
