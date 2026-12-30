import { defineAsyncComponent, type AsyncComponentLoader } from 'vue'
import SectionBodyError from '@/components/group-industry/detail/SectionBodyError.vue'
import SectionBodySkeleton from '@/components/group-industry/detail/SectionBodySkeleton.vue'

export function lazySectionBody(loader: AsyncComponentLoader) {
  return defineAsyncComponent({
    loader,
    loadingComponent: SectionBodySkeleton,
    errorComponent: SectionBodyError,
    delay: 0,
  })
}
