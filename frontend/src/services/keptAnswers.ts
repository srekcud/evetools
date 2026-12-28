export function rememberAnswer(_key: string, _value: unknown): void {}

export function recallAnswer<T>(_key: string): T | undefined {
  return undefined
}

export function forgetAnswer(_key: string): void {}

export function forgetAllAnswers(): void {}

export function forgetKeptMemory(): void {}
