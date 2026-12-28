import { createHash } from 'node:crypto'
import { readFileSync } from 'node:fs'
import { fileURLToPath, URL } from 'node:url'

import { defineConfig, type Plugin } from 'vite'
import vue from '@vitejs/plugin-vue'

/** Files under /pwa that are real files; every other /pwa path is the app (pwa.html). */
const PWA_FILES = /^\/pwa\/(sw\.js|manifest\.webmanifest|icons\/|splash\/)/

/**
 * The mobile app (ADR 0053) is a second entry (pwa.html) on the same origin. In dev and preview every /pwa path that is
 * not a real file serves it; in production Caddy does the same (ops/docker/web/Caddyfile).
 */
function pwaEntry(): Plugin {
  type Server = { middlewares: { use: (handler: (req: { url?: string }, res: unknown, next: () => void) => void) => void } }
  const rewrite = (server: Server): void => {
    server.middlewares.use((req, _res, next) => {
      const path = (req.url ?? '').split('?')[0] ?? ''
      if ((path === '/pwa' || path.startsWith('/pwa/')) && !PWA_FILES.test(path)) req.url = '/pwa.html'
      next()
    })
  }
  return { name: 'pwa-entry', configureServer: rewrite, configurePreviewServer: rewrite }
}

/** The live house page (ADR 0077) is a third entry (huis.html) under /huis; in production Caddy does the same. */
function houseEntry(): Plugin {
  type Server = { middlewares: { use: (handler: (req: { url?: string }, res: unknown, next: () => void) => void) => void } }
  const rewrite = (server: Server): void => {
    server.middlewares.use((req, _res, next) => {
      const path = (req.url ?? '').split('?')[0] ?? ''
      if (path === '/huis' || path.startsWith('/huis/')) req.url = '/huis.html'
      next()
    })
  }
  return { name: 'house-entry', configureServer: rewrite, configurePreviewServer: rewrite }
}

/**
 * `vite preview` sends the security policy of production, read from the Caddyfile, so a browser test sees what it refuses.
 */
function productionPolicy(): Plugin {
  type Server = { middlewares: { use: (handler: (req: { url?: string }, res: { setHeader: (name: string, value: string) => void }, next: () => void) => void) => void } }
  return {
    name: 'production-policy',
    configurePreviewServer(server: Server): void {
      const caddyfile = readFileSync(fileURLToPath(new URL('../ops/docker/web/Caddyfile', import.meta.url)), 'utf8')
      const policies = [...caddyfile.matchAll(/Content-Security-Policy "([^"]+)"/g)].map((match) => match[1].replace(/\{http\.[^}]+\}/, "'self'"))
      if (policies.length !== 2) throw new Error('The Caddyfile has no two security policies any more.')
      const [general, house] = policies
      server.middlewares.use((req, res, next) => {
        res.setHeader('Content-Security-Policy', /^\/huis(\/|\?|$)/.test(req.url ?? '') ? house : general)
        next()
      })
    },
  }
}

/**
 * Writes /pwa/sw.js from pwa-sw.template.js with the list of every file the app needs offline (the entry, all its lazy
 * chunks, styles and fonts, found by walking the bundle from pwa.html). The version is a hash of that list; the file
 * names carry content hashes, so the worker only changes when the app does. The step pictures of the recipes stay out
 * (ADR 0106): a few MB for every phone, and the browser keeps the ones it has shown.
 */
function pwaServiceWorker(): Plugin {
  return {
    name: 'pwa-service-worker',
    apply: 'build',
    enforce: 'post',
    generateBundle(_options, bundle) {
      const items: Record<string, (typeof bundle)[string] | undefined> = bundle
      const html = items['pwa.html']
      if (html?.type !== 'asset') return
      const source = typeof html.source === 'string' ? html.source : new TextDecoder().decode(html.source)
      const files = new Set<string>()
      const visit = (name: string): void => {
        if (files.has(name)) return
        files.add(name)
        const item = items[name]
        if (item?.type !== 'chunk') return
        item.imports.forEach(visit)
        item.dynamicImports.forEach(visit)
        item.viteMetadata?.importedCss.forEach(visit)
        item.viteMetadata?.importedAssets.forEach(visit)
      }
      for (const match of source.matchAll(/(?:src|href)="\/(assets\/[^"]+)"/g)) visit(match[1])
      const precache = [
        '/pwa/',
        '/pwa/manifest.webmanifest',
        '/pwa/icons/icon-192.png',
        '/pwa/icons/icon-512.png',
        '/icon.svg',
        '/theme.js',
        '/apple-touch-icon.png',
        ...[...files].filter((name) => name !== '' && !/^assets\/step-.*\.webp$/.test(name)).map((name) => `/${name}`).sort(),
      ]
      const version = createHash('sha256').update(precache.join('\n')).digest('hex').slice(0, 12)
      const template = readFileSync(fileURLToPath(new URL('./pwa-sw.template.js', import.meta.url)), 'utf8')
      this.emitFile({
        type: 'asset',
        fileName: 'pwa/sw.js',
        source: template.replace('__VERSION__', version).replace('__PRECACHE__', JSON.stringify(precache)),
      })
    },
  }
}

// https://vite.dev/config/
// In development /api and /sanctum are proxied to the Laravel backend so the SPA and the API
// share one origin. That keeps Sanctum's cookie-based SPA authentication working (see ADR 0002).
const backendUrl = process.env.VITE_BACKEND_URL ?? 'http://localhost:8000'

export default defineConfig({
  plugins: [vue(), productionPolicy(), pwaEntry(), houseEntry(), pwaServiceWorker()],
  build: {
    rolldownOptions: {
      input: {
        main: fileURLToPath(new URL('./index.html', import.meta.url)),
        pwa: fileURLToPath(new URL('./pwa.html', import.meta.url)),
        house: fileURLToPath(new URL('./huis.html', import.meta.url)),
      },
    },
  },
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
  server: {
    proxy: {
      '/api': backendUrl,
      '/sanctum': backendUrl,
    },
  },
})
