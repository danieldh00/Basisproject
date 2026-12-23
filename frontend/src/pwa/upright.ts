import { onBeforeUnmount, onMounted, watchEffect, ref } from 'vue'

/**
 * Keeps screens of the mobile app upright when the phone is tilted. Android follows `orientation` in the web manifest,
 * but iOS ignores it and offers no lock, so there the frame of the app (`#app`) is turned back with CSS (pwa.css).
 */
const CLASSES = ['tilted-left', 'tilted-right'] as const

/** Shortest side of the largest phone in CSS pixels; a tablet or laptop keeps its own orientation. */
const PHONE_MAX = 600

export type Tilt = 'left' | 'right' | null

/** Which way the phone is tilted: 90 is with its top to the left, 270 or -90 with its top to the right. */
export function currentTilt(): Tilt {
  if (Math.min(window.screen.width, window.screen.height) >= PHONE_MAX) return null
  if (!window.matchMedia('(pointer: coarse)').matches) return null
  // `window.orientation` first: older iPhones do not have `screen.orientation`.
  const legacy = (window as { orientation?: unknown }).orientation
  const angle = typeof legacy === 'number' ? legacy : (window.screen as { orientation?: { angle: number } }).orientation?.angle
  if (angle === 90) return 'left'
  if (angle === 270 || angle === -90) return 'right'
  return null
}

/** Keeps the app upright as long as `active` says so. */
export function useUpright(active: () => boolean): void {
  const tilt = ref<Tilt>(null)
  const update = () => { tilt.value = currentTilt() }
  const show = (value: Tilt) => {
    for (const name of CLASSES) document.documentElement.classList.toggle(name, name === `tilted-${value ?? ''}`)
  }

  watchEffect(() => { show(active() ? tilt.value : null) })
  onMounted(() => {
    update()
    window.addEventListener('orientationchange', update)
    window.addEventListener('resize', update)
  })
  onBeforeUnmount(() => {
    window.removeEventListener('orientationchange', update)
    window.removeEventListener('resize', update)
    show(null)
  })
}
