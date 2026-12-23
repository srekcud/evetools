import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import LedgerPeriodSelector from '@/components/ledger/LedgerPeriodSelector.vue'

const UNACCENTED_WORDS = new Set([
  'activite', 'activites', 'adhesion', 'ajoutee', 'apercu', 'apparaitra', 'apparaitront', 'apres', 'basee',
  'benefice', 'bibliotheque', 'bientot', 'bloquees', 'capacite', 'categorie', 'categories', 'categorise',
  'categoriser', 'chainee', 'cles', 'competence', 'competences', 'competitif', 'comptabilite', 'comptees',
  'configures', 'consommes', 'copiee', 'cout', 'couts', 'creation', 'cree', 'creer', 'creez', 'debit', 'declenchee',
  'declenchees', 'deconnecte', 'deconnexion', 'decrypteur', 'deduits', 'defaut', 'defauts', 'defini', 'definir',
  'definis', 'definissez', 'definitivement', 'deja', 'demarre', 'demarrer', 'dependent', 'depense', 'depenses',
  'derniere', 'detaille', 'detecte', 'detectee', 'detectees', 'detecter', 'disparait', 'donnee', 'donnees', 'ecart',
  'echange', 'echec', 'echoue', 'echouee', 'economie', 'economies', 'economiser', 'ecoule', 'elevee', 'emetteur',
  'enchere', 'enregistree', 'entierement', 'entrees', 'epuisement', 'estimee', 'estimees', 'etape', 'etapes', 'ete',
  'etre', 'evaluer', 'evalues', 'evaluez', 'evenements', 'examinee', 'expiree', 'fenetre', 'francais', 'gerez',
  'hypothese', 'ignoree', 'incompletes', 'instantanee', 'intermediaires', 'irreversible', 'lancee', 'listees',
  'marche', 'marquee', 'marquees', 'masques', 'materiau', 'materiaux', 'materielles', 'matieres', 'meme',
  'metriques', 'moderee', 'necessaires', 'obsolete', 'parametres', 'partagees', 'passee', 'periode', 'planetaire',
  'pondere', 'ponderee', 'ponderes', 'possede', 'possedez', 'precedents', 'preferences', 'premieres', 'pret',
  'prets', 'probabilite', 'qte', 'quantite', 'rafraichir', 'rafraichis', 'rafraichissement', 'reapprovisionner',
  'rearmer', 'recalculee', 'recente', 'recentes', 'recents', 'recommandee', 'recompenses', 'recuperation',
  'recurrentes', 'rediriges', 'reduire', 'reduits', 'reel', 'reels', 'reessayer', 'refletent', 'refusees',
  'reglages', 'reimporter', 'reinitialiser', 'rejete', 'rentabilite', 'repartition', 'resultat', 'resultats',
  'retiree', 'sante', 'scannes', 'schema', 'selectionne', 'selectionnee', 'selectionner', 'selectionnes',
  'selectionnez', 'souhaitees', 'specialise', 'strategie', 'succes', 'supplementaires', 'supprimee', 'supprimees',
  'synchronise', 'synchronisees', 'systeme', 'systemes', 'terminee', 'termines', 'tetes', 'theorique', 'triees',
  'trouvee', 'unite', 'unites', 'utilisees', 'valorisee', 'verification', 'verifier', 'verifiez', 'visibilite',
])

const NON_TEXT_PARTS = /\{[^}]*\}|@:[\w.-]+|https?:\/\/\S+|<\/?[A-Za-z][^>]*>/g
const WORDS = /[A-Za-zÀ-ÿ]+/g

type Messages = { [key: string]: Messages | string }

function stringValues(node: Messages | string, path = ''): Array<[string, string]> {
  if (typeof node === 'string') return [[path, node]]
  return Object.entries(node).flatMap(([key, child]) => stringValues(child, path === '' ? key : `${path}.${key}`))
}

function unaccentedWordsIn(value: string): string[] {
  const words = value.replace(NON_TEXT_PARTS, ' ').match(WORDS) ?? []
  return words.map(word => word.toLowerCase()).filter(word => UNACCENTED_WORDS.has(word))
}

function valueAt(messages: Messages, path: string): unknown {
  return path.split('.').reduce<unknown>((node, key) => (node as Messages | undefined)?.[key], messages)
}

function mountSelector(locale: 'en' | 'fr') {
  return mount(LedgerPeriodSelector, {
    props: { modelValue: 30, options: [{ value: 30, label: '30' }], ytdDays: 120, allDays: null },
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })] },
  })
}

enableAutoUnmount(afterEach)

describe('French translations without accents', () => {
  it('has no unaccented French word in any value of fr.json', () => {
    const offenders = stringValues(fr as Messages).flatMap(([key, value]) => unaccentedWordsIn(value).map(word => `${key}: ${word}`))

    expect(offenders).toEqual([])
  })

  it('spots unaccented words in a value, ignoring interpolations and links', () => {
    expect(unaccentedWordsIn('Cout est. des materiaux')).toEqual(['cout', 'materiaux'])
    expect(unaccentedWordsIn('Navigateur Marche')).toEqual(['marche'])
    expect(unaccentedWordsIn('Seuils : < -5% competitif, > +5%')).toEqual(['competitif'])
    expect(unaccentedWordsIn('Coût estimé des matériaux, {cout} @:nav.market https://example.test/cout')).toEqual([])
  })
})

describe('French module labels', () => {
  it.each([
    ['miningModule.tabs.myMining', 'Mon minage'],
    ['miningModule.pages.myMining', 'Mon minage'],
    ['miningModule.myMining.tabs.ledger', 'Journal'],
    ['miningModule.myMining.tabs.season', 'Saison'],
    ['miningModule.moons.tabs.calendar', 'Extractions'],
  ])('words the mining label %s as %s', (key, label) => {
    expect(valueAt(fr as Messages, key)).toBe(label)
  })

  it.each([
    ['pi.tabs.layouts', 'Agencements'],
    ['pi.title', 'Interaction planétaire'],
    ['settings.french', 'Français'],
    ['notificationHub.settings', 'Préférences'],
    ['market.title', 'Navigateur Marché'],
  ])('words %s as %s', (key, label) => {
    expect(valueAt(fr as Messages, key)).toBe(label)
  })

  it('calls the assets page the inventory', () => {
    expect([fr.nav.inventory, fr.assets.tabs.assets]).toEqual(['Inventaire', 'Inventaire'])
    expect(fr.assets.subtitle).toBe('Consultez et recherchez votre inventaire EVE Online')
    expect([fr.assets.characterAssets, fr.assets.corporationAssets]).toEqual(['Inventaire du personnage', 'Inventaire de la corporation'])
  })

  it('translates the admin actions that were left in English', () => {
    expect(fr.admin.actions.retryFailed).toBe('Relancer les échecs')
    expect(fr.admin.actions.purgeFailed).toBe('Purger les échecs')
    expect(fr.admin.clearCache).toBe('Vider le cache')
  })

  it('keeps the English labels of the mining tabs as they were', () => {
    expect([en.miningModule.tabs.myMining, en.miningModule.myMining.tabs.ledger, en.miningModule.moons.tabs.calendar]).toEqual(['Revenue', 'Ledger', 'Chunks'])
  })
})

describe('LedgerPeriodSelector year-to-date label', () => {
  it('has the label in both languages', () => {
    expect([en.ledger.period.ytd, fr.ledger.period.ytd]).toEqual(['YTD', 'Depuis janvier'])
  })

  it('shows Depuis janvier in French and YTD in English', () => {
    expect(mountSelector('fr').findAll('button').map(button => button.text())).toEqual(['30', 'Depuis janvier'])
    expect(mountSelector('en').findAll('button').map(button => button.text())).toEqual(['30', 'YTD'])
  })
})
