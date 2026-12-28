import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { books, makeChange, makePage, makeRecord, makeSource, sourceId } from '@/components/external/__tests__/source-fixture'
import RecordPanel from '@/components/external/RecordPanel.vue'

import SourceCollectionView from '../SourceCollectionView.vue'

const base = `/api/external-sources/${sourceId}`
const records = `${base}/collections/books/records`

async function mountAt(path: string, routes: Routes) {
  const calls = stubFetch(routes)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/bronnen', name: 'external-sources', component: { template: '<p>bronnen</p>' } },
      {
        path: '/bronnen/:sourceId/:collection',
        name: 'external-collection',
        component: SourceCollectionView,
        props: true,
        children: [
          { path: 'nieuw', name: 'external-record-new', component: RecordPanel, props: true },
          { path: 'r/:recordId', name: 'external-record', component: RecordPanel, props: true },
        ],
      },
    ],
  })
  await router.push(path)
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { calls, router, wrapper }
}

const button = (wrapper: ReturnType<typeof mount>, text: string) => wrapper.findAll('button').find((b) => b.text() === text)

describe('SourceCollectionView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.useRealTimers()
    document.body.innerHTML = ''
  })

  it('renders tabs and a table generated from the fields', async () => {
    const { wrapper } = await mountAt(`/bronnen/${sourceId}/books`, {
      [`GET ${base}`]: [200, { data: makeSource() }],
      [`GET ${records}?page=1&per_page=25`]: [200, makePage([makeRecord(), makeRecord({ remote_id: 'b2', data: { title: 'Emma' }, change: makeChange({ status: 'conflict', remote_id: 'b2' }) })])],
    })
    expect(wrapper.get('h1').text()).toBe('Boeken')
    expect(wrapper.findAll('.tab').map((tab) => tab.text().replace(/\s+/g, ' '))).toEqual(['Boeken 2', 'Auteurs 1 · alleen lezen'])
    expect(wrapper.findAll('th').map((th) => th.text())).toEqual(['Titel', 'Pagina\'s', 'Gelezen', 'Genre', 'Luisterduur', 'Status'])
    const first = wrapper.findAll('tbody tr')[0]
    expect(first?.findAll('td').map((td) => td.text())).toEqual(['Dune', '412', 'Ja', 'Sciencefiction', '1:02:05', ''])
    expect(wrapper.findAll('tbody tr')[1]?.text()).toContain('Conflict')
    expect(wrapper.text()).toContain('1–2 van 2')
  })

  it('opens a record from the list and queues only the changed fields', async () => {
    const record = makeRecord()
    const { calls, router, wrapper } = await mountAt(`/bronnen/${sourceId}/books`, {
      [`GET ${base}`]: [200, { data: makeSource() }],
      [`GET ${records}?page=1&per_page=25`]: [200, makePage([record])],
      [`PUT ${records}/b1`]: [202, { data: makeChange({ status: 'done' }) }],
    })
    await router.push({ name: 'external-record', params: { sourceId, collection: 'books', recordId: 'b1' } })
    await flushPromises()
    expect(calls.filter((call) => call.startsWith('GET') && call.includes('/records/'))).toEqual([])
    expect((wrapper.get('#veld-title').element as HTMLInputElement).value).toBe('Dune')
    expect(wrapper.get('#veld-listen').attributes('readonly')).toBeDefined()
    expect(wrapper.get('#veld-stars').attributes('readonly')).toBeDefined()

    await wrapper.get('form.record-form').trigger('submit')
    expect(wrapper.text()).toContain('Er is niets gewijzigd.')

    await wrapper.get('#veld-pages').setValue('500')
    await wrapper.get('form.record-form').trigger('submit')
    await flushPromises()
    expect(calls).toContain(`PUT ${records}/b1`)
    expect(wrapper.text()).toContain('De wijziging gaat via de wachtrij naar de bron.')
  })

  it('follows a change of a record that left the page', async () => {
    vi.useFakeTimers()
    const list = `GET ${records}?page=1&per_page=25`
    const routes: Routes = {
      [`GET ${base}`]: [200, { data: makeSource({ open_changes: { pending: 1, conflict: 0, failed: 0 } }) }],
      [list]: [200, makePage([makeRecord()])],
      [`PUT ${records}/b1`]: [202, { data: makeChange() }],
      [`GET ${records}/b1`]: [200, { data: makeRecord({ change: makeChange() }) }],
    }
    const { wrapper } = await mountAt(`/bronnen/${sourceId}/books/r/b1`, routes)
    await wrapper.get('#veld-title').setValue('Nieuwe titel')
    routes[list] = [200, makePage([makeRecord({ remote_id: 'b2' })])]
    await wrapper.get('form.record-form').trigger('submit')
    await flushPromises()
    expect(wrapper.get('.change').text()).toContain('wordt naar de bron verstuurd')

    routes[`GET ${base}`] = [200, { data: makeSource() }]
    routes[`GET ${records}/b1`] = [200, { data: makeRecord({ change: makeChange({ status: 'failed', error: 'rejected', message: 'Te lang' }) }) }]
    await vi.advanceTimersByTimeAsync(3000)
    await flushPromises()
    expect(wrapper.get('.change').text()).toContain('Te lang')
  })

  it('shows after a conflict what was filled in, and sends it anyway on request', async () => {
    const conflict = makeChange({ status: 'conflict', payload: { title: 'Mijn titel', pages: 1500 } })
    const { calls, wrapper } = await mountAt(`/bronnen/${sourceId}/books/r/b1`, {
      [`GET ${base}`]: [200, { data: makeSource() }],
      [`GET ${records}?page=1&per_page=25`]: [200, makePage([makeRecord({ change: conflict })])],
      [`POST ${base}/changes/${conflict.id}/retry`]: [202, { data: makeChange() }],
    })
    expect((wrapper.get('#veld-title').element as HTMLInputElement).value).toBe('Dune')
    expect(wrapper.findAll('.mine dd').map((item) => item.text())).toEqual(['Mijn titel', '1.500'])
    await button(wrapper, 'Mijn wijziging toch versturen')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST ${base}/changes/${conflict.id}/retry`)
  })

  it('asks before deleting a record', async () => {
    const { calls, wrapper } = await mountAt(`/bronnen/${sourceId}/books/r/b1`, {
      [`GET ${base}`]: [200, { data: makeSource() }],
      [`GET ${records}?page=1&per_page=25`]: [200, makePage([makeRecord()])],
      [`DELETE ${records}/b1`]: [202, { data: makeChange({ action: 'delete', payload: null, status: 'done' }) }],
    })
    await button(wrapper, 'Verwijderen')?.trigger('click')
    await button(wrapper, 'Annuleren')?.trigger('click')
    await button(wrapper, 'Verwijderen')?.trigger('click')
    expect(calls).not.toContain(`DELETE ${records}/b1`)
    await button(wrapper, 'Definitief verwijderen')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`DELETE ${records}/b1`)
    expect(wrapper.text()).toContain('Verwijderen staat in de wachtrij.')
  })

  it('checks input before sending and shows server field errors', async () => {
    const { calls, router, wrapper } = await mountAt(`/bronnen/${sourceId}/books/nieuw`, {
      [`GET ${base}`]: [200, { data: makeSource() }],
      [`GET ${records}?page=1&per_page=25`]: [200, makePage([])],
      [`POST ${records}`]: [422, { message: 'Ongeldig', errors: { 'data.title': ['Bestaat al.'] } }],
    })
    expect(router.currentRoute.value.name).toBe('external-record-new')
    await wrapper.get('form.record-form').trigger('submit')
    expect(wrapper.text()).toContain('Dit veld is verplicht.')
    expect(calls).not.toContain(`POST ${records}`)
    await wrapper.get('#veld-title').setValue('Dune')
    await wrapper.get('form.record-form').trigger('submit')
    await flushPromises()
    expect(wrapper.get('#veld-title-error').text()).toBe('Bestaat al.')
  })

  it('offers retry on a failed change and a read-only form on a read-only collection', async () => {
    const failed = makeChange({ status: 'failed', error: 'rejected', message: 'Te lang' })
    const { calls, wrapper } = await mountAt(`/bronnen/${sourceId}/books/r/b1`, {
      [`GET ${base}`]: [200, { data: makeSource() }],
      [`GET ${records}?page=1&per_page=25`]: [200, makePage([makeRecord({ change: failed })])],
      [`POST ${base}/changes/${failed.id}/retry`]: [202, { data: makeChange() }],
    })
    expect(wrapper.get('.change').text()).toContain('Versturen mislukt: Te lang')
    await button(wrapper, 'Opnieuw proberen')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST ${base}/changes/${failed.id}/retry`)

    vi.unstubAllGlobals()
    const readOnly = await mountAt(`/bronnen/${sourceId}/books/r/b1`, {
      [`GET ${base}`]: [200, { data: makeSource() }],
      [`GET ${records}?page=1&per_page=25`]: [200, makePage([makeRecord()], { ...books, writable: false, creatable: false, deletable: false })],
    })
    expect(readOnly.wrapper.text()).toContain('Deze collectie is alleen-lezen.')
    expect(readOnly.wrapper.find('button[type="submit"]').exists()).toBe(false)
    expect(readOnly.wrapper.get('#veld-title').attributes('readonly')).toBeDefined()
  })

  it('exports every page of the collection to Excel', async () => {
    const created: Blob[] = []
    // jsdom has no object URLs; define them for this test only.
    Object.defineProperty(URL, 'createObjectURL', {
      configurable: true,
      value: (blob: Blob) => {
        created.push(blob)
        return 'blob:x'
      },
    })
    Object.defineProperty(URL, 'revokeObjectURL', { configurable: true, value: () => undefined })
    const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined)
    const { calls, wrapper } = await mountAt(`/bronnen/${sourceId}/books`, {
      [`GET ${base}`]: [200, { data: makeSource() }],
      [`GET ${records}?page=1&per_page=25`]: [200, makePage([makeRecord()])],
      [`GET ${records}?page=1&per_page=100&sort=_id&dir=asc`]: [200, { ...makePage([makeRecord()]), meta: { page: 1, per_page: 100, total: 2, last_page: 2 } }],
      [`GET ${records}?page=2&per_page=100&sort=_id&dir=asc`]: [200, makePage([makeRecord({ remote_id: 'b2' })])],
    })
    await button(wrapper, 'Excel')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`GET ${records}?page=2&per_page=100&sort=_id&dir=asc`)
    expect(created[0]?.type).toBe('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
    expect(click).toHaveBeenCalled()
    expect(wrapper.text()).toContain('2 records geëxporteerd.')
    click.mockRestore()
    Reflect.deleteProperty(URL, 'createObjectURL')
    Reflect.deleteProperty(URL, 'revokeObjectURL')
  })

  it('refuses an export that would exceed the read limit and says how to narrow it', async () => {
    const { calls, wrapper } = await mountAt(`/bronnen/${sourceId}/books`, {
      [`GET ${base}`]: [200, { data: makeSource() }],
      [`GET ${records}?page=1&per_page=25`]: [200, makePage([makeRecord()])],
      [`GET ${records}?page=1&per_page=100&sort=_id&dir=asc`]: [200, { ...makePage([makeRecord()]), meta: { page: 1, per_page: 100, total: 8_001, last_page: 81 } }],
    })
    await button(wrapper, 'Excel')?.trigger('click')
    await flushPromises()
    expect(calls).not.toContain(`GET ${records}?page=2&per_page=100&sort=_id&dir=asc`)
    expect(wrapper.text()).toContain('meer dan 8000 records')
  })
})
