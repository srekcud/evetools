export const LOGIN_REDIRECT_STORAGE_KEY = 'eve_login_redirect'

const LAST_CONTROL_CHARACTER_CODE = 0x1f
const DELETE_CHARACTER_CODE = 0x7f
const FORBIDDEN_SECOND_CHARACTERS = ['/', '\\']

function hasControlCharacter(value: string): boolean {
  return [...value].some((character) => {
    const code = character.charCodeAt(0)
    return code <= LAST_CONTROL_CHARACTER_CODE || code === DELETE_CHARACTER_CODE
  })
}

export function internalRedirectTarget(value: unknown): string | null {
  if (typeof value !== 'string' || !value.startsWith('/')) {
    return null
  }
  if (FORBIDDEN_SECOND_CHARACTERS.includes(value.charAt(1)) || hasControlCharacter(value)) {
    return null
  }
  return value
}

export function rememberRedirectTarget(value: unknown): void {
  const target = internalRedirectTarget(value)
  if (target !== null) {
    sessionStorage.setItem(LOGIN_REDIRECT_STORAGE_KEY, target)
  }
}

export function takeRedirectTarget(): string | null {
  const stored = sessionStorage.getItem(LOGIN_REDIRECT_STORAGE_KEY)
  sessionStorage.removeItem(LOGIN_REDIRECT_STORAGE_KEY)
  return internalRedirectTarget(stored)
}
