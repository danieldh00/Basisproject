import { onBeforeUnmount, onMounted, ref, type Ref } from 'vue'

/**
 * Tablet layout (ADR 0105). A tablet is wide and not flat: a phone on its side is wide too, but only some 440 px high.
 * The queries look at the window, so an app next to another one (Split View) gets the phone layout when it is narrow.
 * `pwa.css` and the scoped styles use the same two queries; CSS cannot read these constants.
 */
export const TABLET = '(width >= 744px) and (height >= 600px)'
/** Room for a list beside the opened item. */
export const SPLIT = '(width >= 1000px) and (height >= 600px)'

/** Follows a media query; false where `matchMedia` does not exist (jsdom). */
export function useMedia(query: string): Ref<boolean> {
  const media = typeof window.matchMedia === 'function' ? window.matchMedia(query) : null
  const matches = ref(media?.matches ?? false)
  const update = (): void => {
    matches.value = media?.matches ?? false
  }
  onMounted(() => { media?.addEventListener('change', update) })
  onBeforeUnmount(() => { media?.removeEventListener('change', update) })
  return matches
}

/** iPhone or iPad. An iPad says it is a Mac, but a Mac has no touch screen. */
export function isIos(): boolean {
  return /iphone|ipad|ipod/i.test(navigator.userAgent) || (/macintosh/i.test(navigator.userAgent) && navigator.maxTouchPoints > 1)
}
