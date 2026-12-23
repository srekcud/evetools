import { internalRedirectTarget, LOGIN_REDIRECT_STORAGE_KEY, rememberRedirectTarget, takeRedirectTarget } from '@/utils/loginRedirect'

afterEach(() => {
  sessionStorage.clear()
})

describe('internalRedirectTarget', () => {
  it.each([
    '/dashboard',
    '/industry/join/ABC123',
    '/mining/operations/join/ABC123?from=discord',
    '/assets?tab=containers#top',
  ])('accepts the internal path %s', (path) => {
    expect(internalRedirectTarget(path)).toBe(path)
  })

  it.each([
    ['an absolute URL', 'https://evil.example/phish'],
    ['a protocol-relative URL', '//evil.example/phish'],
    ['a backslash host', '/\\evil.example'],
    ['a script URL', 'javascript:alert(1)'],
    ['a relative path', 'dashboard'],
    ['an empty string', ''],
    ['a control character', '/dash\nboard'],
    ['a missing value', undefined],
    ['a null value', null],
    ['a list of values', ['/dashboard', '/assets']],
  ])('refuses %s', (_label, value) => {
    expect(internalRedirectTarget(value)).toBeNull()
  })
})

describe('remembered redirect target', () => {
  it('keeps an internal target in sessionStorage until it is taken, then forgets it', () => {
    rememberRedirectTarget('/industry/join/ABC123')

    expect(sessionStorage.getItem(LOGIN_REDIRECT_STORAGE_KEY)).toBe('/industry/join/ABC123')
    expect(takeRedirectTarget()).toBe('/industry/join/ABC123')
    expect(sessionStorage.getItem(LOGIN_REDIRECT_STORAGE_KEY)).toBeNull()
    expect(takeRedirectTarget()).toBeNull()
  })

  it('does not store an external target', () => {
    rememberRedirectTarget('https://evil.example/phish')

    expect(sessionStorage.getItem(LOGIN_REDIRECT_STORAGE_KEY)).toBeNull()
  })

  it('refuses a tampered stored value when it is taken', () => {
    sessionStorage.setItem(LOGIN_REDIRECT_STORAGE_KEY, '//evil.example')

    expect(takeRedirectTarget()).toBeNull()
    expect(sessionStorage.getItem(LOGIN_REDIRECT_STORAGE_KEY)).toBeNull()
  })
})
