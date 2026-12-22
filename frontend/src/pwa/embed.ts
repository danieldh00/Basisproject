import { inject, provide, type InjectionKey } from 'vue'

/**
 * Some screens of the phone app are also shown inside a desktop screen (Lijstjes, ADR 0075). The page there already has a
 * `<main>` and an `<h1>`, so an embedded screen uses a plain element and one heading level lower, and has room for
 * words where the phone shows a symbol.
 */
const EMBEDDED: InjectionKey<boolean> = Symbol('embedded phone screen')

export function provideEmbedded(): void {
  provide(EMBEDDED, true)
}

export function useEmbedded(): { embedded: boolean; root: 'main' | 'div'; title: 'h1' | 'h2' } {
  const embedded = inject(EMBEDDED, false)
  return { embedded, root: embedded ? 'div' : 'main', title: embedded ? 'h2' : 'h1' }
}
