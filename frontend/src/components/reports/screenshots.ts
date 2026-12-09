/** Screenshots for a new report: read in the browser as base64 (no data: prefix); the server re-encodes them. */
export const MAX_SCREENSHOTS = 5
export const MAX_TOTAL_BYTES = 5 * 1024 * 1024
export const ACCEPTED_TYPES = ['image/png', 'image/jpeg', 'image/webp'] as const

/** A Dutch problem with the chosen files, or null when they can be sent. */
export function screenshotProblem(files: readonly Pick<File, 'type' | 'size'>[]): string | null {
  if (files.length > MAX_SCREENSHOTS) return `Hoogstens ${String(MAX_SCREENSHOTS)} schermafbeeldingen.`
  if (files.some((file) => !(ACCEPTED_TYPES as readonly string[]).includes(file.type))) return 'Alleen png, jpg of webp.'
  if (files.reduce((total, file) => total + file.size, 0) > MAX_TOTAL_BYTES) return 'Samen hoogstens 5 MB.'
  return null
}

export function readAsBase64(file: Blob): Promise<string> {
  return new Promise((resolve, reject) => {
    const reader = new FileReader()
    reader.onload = () => {
      const result = typeof reader.result === 'string' ? reader.result : ''
      resolve(result.slice(result.indexOf(',') + 1))
    }
    reader.onerror = () => {
      reject(reader.error ?? new Error('Lezen mislukt'))
    }
    reader.readAsDataURL(file)
  })
}
