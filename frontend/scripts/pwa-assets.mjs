// Generates the app icons and the iOS startup images of the mobile app from public/icon.svg (ADR 0053).
// Run by hand after the icon changes: `node scripts/pwa-assets.mjs`; the PNGs are committed.
// Needs Chromium: set PW_CHROMIUM_PATH, or let Playwright find its own.
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

import { chromium } from '@playwright/test'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const svg = readFileSync(join(root, 'public', 'icon.svg'), 'utf8')
const out = join(root, 'public', 'pwa')
mkdirSync(join(out, 'icons'), { recursive: true })
mkdirSync(join(out, 'splash'), { recursive: true })

const BACKGROUND = '#f5f3ef'
const dataUrl = `data:image/svg+xml;base64,${Buffer.from(svg).toString('base64')}`

// Sizes in device pixels: [width, height, scale]. iPhone 8 up to 16 Pro Max upright, then iPads upright and on their side.
export const splashSizes = [
  [750, 1334, 2],
  [1242, 2208, 3],
  [828, 1792, 2],
  [1125, 2436, 3],
  [1242, 2688, 3],
  [1170, 2532, 3],
  [1284, 2778, 3],
  [1179, 2556, 3],
  [1290, 2796, 3],
  [1206, 2622, 3],
  [1320, 2868, 3],
  [2048, 2732, 2],
  [2732, 2048, 2],
  [2064, 2752, 2],
  [2752, 2064, 2],
  [1668, 2388, 2],
  [2388, 1668, 2],
]

const launchOptions = process.env.PW_CHROMIUM_PATH ? { executablePath: process.env.PW_CHROMIUM_PATH } : {}
const browser = await chromium.launch(launchOptions)
const page = await browser.newPage()

async function render(width, height, html, file) {
  await page.setViewportSize({ width, height })
  await page.setContent(`<body style="margin:0">${html}</body>`)
  writeFileSync(file, await page.screenshot({ type: 'png' }))
}

// Plain icons: the tile as is (the tile has its own rounded corners).
for (const size of [192, 512]) {
  await render(size, size, `<img src="${dataUrl}" width="${size}" height="${size}" style="display:block">`, join(out, 'icons', `icon-${size}.png`))
}
// Maskable: full-bleed gradient with the symbol inside the safe zone (80 %).
await render(
  512,
  512,
  `<div style="width:512px;height:512px;background:linear-gradient(135deg,#ea580c,#9a3412);display:grid;place-items:center">
     <img src="${dataUrl}" width="360" height="360" style="display:block;filter:drop-shadow(0 0 0 transparent)"></div>`,
  join(out, 'icons', 'maskable-512.png'),
)
// Startup images: the background of the app with the icon in the middle, so launch is never black.
for (const [width, height, scale] of splashSizes) {
  const icon = 64 * scale
  await render(
    width,
    height,
    `<div style="width:${width}px;height:${height}px;background:${BACKGROUND};display:grid;place-items:center">
       <img src="${dataUrl}" width="${icon}" height="${icon}" style="display:block"></div>`,
    join(out, 'splash', `splash-${width}x${height}.png`),
  )
}
await browser.close()
