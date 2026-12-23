import { ref } from 'vue'

import { keep, readKept } from '@/api/houseStore'
import { session } from '@/session'

/** The last picture of the house on this device, shown until the live one is ready (ADR 0084). It holds no values. */
export const lastPicture = ref<string | null>(null)
/** Only for the person it was made for: somebody else on this device never sees it. */
const owner = (): string | null => session.user?.id ?? null
let asked: string | null = null

/** As text inside the address: the security policy of the page allows no pictures from a blob. */
const inline = (bytes: Uint8Array<ArrayBuffer>): Promise<string | null> => new Promise((resolve) => {
  const reader = new FileReader()
  reader.onload = () => {
    resolve(typeof reader.result === 'string' ? reader.result : null)
  }
  reader.onerror = () => {
    resolve(null)
  }
  reader.readAsDataURL(new Blob([bytes], { type: 'image/jpeg' }))
})

export async function loadPicture(): Promise<void> {
  const key = owner()
  if (key === asked) return
  asked = key
  lastPicture.value = null
  const bytes = key === null ? null : await readKept('picture', key)
  if (bytes === null) return
  const url = await inline(bytes)
  if (key === owner()) lastPicture.value = url
}

export async function keepPicture(picture: Blob | null): Promise<void> {
  const key = owner()
  if (picture !== null && key !== null) await keep('picture', key, await picture.arrayBuffer())
}
