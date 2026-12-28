// Sets the light mode before the first paint, so the page never flashes dark. A file of its own because the content
// security policy allows no inline script. The switch itself and the same colours: src/theme.ts.
try {
  if (localStorage.getItem('theme') === 'light') {
    document.documentElement.dataset.theme = 'light'
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', '#f6f3ed')
  }
} catch {
  // No storage: the dark mode.
}
