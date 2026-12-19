/** Longest side and size cap of an uploaded photo: a phone photo of 12 MP is shrunk before it is sent. */
const MAX_SIDE = 1600
const MAX_BYTES = 900_000

function toBlob(canvas: HTMLCanvasElement, quality: number): Promise<Blob | null> {
  return new Promise((resolve) => {
    canvas.toBlob(resolve, 'image/jpeg', quality)
  })
}

function toBase64(blob: Blob): Promise<string> {
  return new Promise((resolve, reject) => {
    const reader = new FileReader()
    reader.onload = () => {
      resolve(typeof reader.result === 'string' ? reader.result.replace(/^data:[^,]*,/, '') : '')
    }
    reader.onerror = () => {
      reject(new Error('read'))
    }
    reader.readAsDataURL(blob)
  })
}

/**
 * Shrinks a chosen photo to a JPEG of at most 1600 px (base64, no prefix). Drawing it on a canvas also applies the EXIF
 * rotation, which the server drops when it re-encodes the photo. Throws when the file is not an image the browser can read.
 */
export async function shrinkPhoto(file: File): Promise<string> {
  const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' })
  const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height))
  const canvas = document.createElement('canvas')
  canvas.width = Math.max(1, Math.round(bitmap.width * scale))
  canvas.height = Math.max(1, Math.round(bitmap.height * scale))
  const context = canvas.getContext('2d')
  if (context === null) throw new Error('canvas')
  context.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
  bitmap.close()
  let blob: Blob | null = null
  for (const quality of [0.85, 0.7, 0.55]) {
    blob = await toBlob(canvas, quality)
    if (blob !== null && blob.size <= MAX_BYTES) break
  }
  if (blob === null) throw new Error('encode')
  return toBase64(blob)
}
