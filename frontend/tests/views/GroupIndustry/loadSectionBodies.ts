export function loadSectionBodies(): Promise<unknown[]> {
  return Promise.all([
    import('@/components/group-industry/detail/ProjectChainBody.vue'),
    import('@/components/group-industry/detail/ProjectContributionsBody.vue'),
    import('@/components/group-industry/detail/ProjectFinancesBody.vue'),
    import('@/components/group-industry/detail/ProjectInventionBody.vue'),
    import('@/components/group-industry/detail/ProjectJournalBody.vue'),
    import('@/components/group-industry/detail/ProjectSalesBody.vue'),
    import('@/components/group-industry/detail/ProjectSourcingBody.vue'),
    import('@/components/group-industry/detail/ProjectTeamBody.vue'),
  ])
}
