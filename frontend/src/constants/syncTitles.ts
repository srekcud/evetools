export const SYNC_TITLE_KEYS: Record<string, string> = {
  'character-assets': 'notifications.syncTitles.characterAssets',
  'corporation-assets': 'notifications.syncTitles.corporationAssets',
  'ansiblex': 'notifications.syncTitles.ansiblex',
  'industry-jobs': 'notifications.syncTitles.industryJobs',
  'pve': 'notifications.syncTitles.pve',
  'mining': 'notifications.syncTitles.mining',
  'wallet-transactions': 'notifications.syncTitles.walletTransactions',
  'market-structure': 'notifications.syncTitles.marketStructure',
  'planetary': 'notifications.syncTitles.planetary',
}

export const SILENT_SYNC_TYPES: ReadonlySet<string> = new Set(['corporation-mining-extractions', 'wallet-journal'])
