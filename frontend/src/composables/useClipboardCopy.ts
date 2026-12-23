export function useClipboardCopy() {
  async function copyText(_text: string, _successMessage: string): Promise<boolean> {
    return false
  }

  return { copyText }
}
