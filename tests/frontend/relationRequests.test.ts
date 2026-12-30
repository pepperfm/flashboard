import { afterEach, expect, mock, test } from 'bun:test'
import { effectScope, nextTick, ref } from 'vue'
import { useRelationOptions } from '@/components/flashboard/relations/useRelationOptions'
import { fetchRelationOptions, fetchRelationPayload } from '@/components/flashboard/relations/relationRequests'

const originalWindow = Object.getOwnPropertyDescriptor(globalThis, 'window')

afterEach(() => {
  if (originalWindow) {
    Object.defineProperty(globalThis, 'window', originalWindow)
  } else {
    Reflect.deleteProperty(globalThis, 'window')
  }
})

function installFetchMock(handler: (url: URL, init?: RequestInit) => Promise<Response>) {
  const request = mock(handler)
  const origin = 'https://flashboard.test'
  Object.defineProperty(globalThis, 'window', {
    configurable: true,
    value: {
      location: { origin },
      fetch: (input: RequestInfo | URL, init?: RequestInit) => request(new URL(String(input), origin), init),
    },
  })
  return request
}

test('relation options encode pagination, trimmed search and selected values', async () => {
  const request = installFetchMock(async () => {
    return new Response(JSON.stringify({
      items: [{ label: 'Example', value: 12 }],
      meta: { has_more: false, next_page: null },
    }), { status: 200 })
  })

  const result = await fetchRelationOptions('/admin/options', {
    page: 3,
    perPage: 15,
    search: '  example  ',
    selected: [12, 13],
  })

  const [[url]] = request.mock.calls
  expect(url.origin).toBe('https://flashboard.test')
  expect(url.searchParams.get('page')).toBe('3')
  expect(url.searchParams.get('per_page')).toBe('15')
  expect(url.searchParams.get('search')).toBe('example')
  expect(url.searchParams.getAll('selected[]')).toEqual(['12', '13'])
  expect(result.items?.[0]?.value).toBe(12)
})

test('relation options omit blank search and reject HTTP failures', async () => {
  const request = installFetchMock(async () => {
    return new Response('Denied', { status: 403 })
  })

  await expect(fetchRelationOptions('/admin/options', {
    page: 1,
    perPage: 10,
    search: '   ',
  })).rejects.toThrow('Relation options request failed.')

  const [[url]] = request.mock.calls
  expect(url.searchParams.has('search')).toBe(false)
  expect(url.searchParams.has('selected[]')).toBe(false)
})

test('relation records request JSON with session credentials', async () => {
  const request = installFetchMock(async () => {
    return new Response(JSON.stringify({ key: 'items', records: [] }), { status: 200 })
  })

  const payload = await fetchRelationPayload('/admin/relations/items')

  const [[url, init]] = request.mock.calls
  expect(url.pathname).toBe('/admin/relations/items')
  expect(init?.credentials).toBe('include')
  expect(new Headers(init?.headers).get('Accept')).toBe('application/json')
  expect(new Headers(init?.headers).get('X-Requested-With')).toBe('XMLHttpRequest')
  expect(payload.records).toEqual([])
})

test('relation records reject denied requests', async () => {
  installFetchMock(async () => new Response('Forbidden', { status: 403 }))

  await expect(fetchRelationPayload('/admin/relations/items')).rejects.toThrow('Relation records request failed.')
})

test('relation options retain valid falsy selected values', async () => {
  const request = installFetchMock(async () => {
    return new Response(JSON.stringify({ items: [] }), { status: 200 })
  })

  await fetchRelationOptions('/admin/options', {
    page: 1,
    perPage: 10,
    selected: [0, false],
  })

  const [[url]] = request.mock.calls
  expect(url.searchParams.getAll('selected[]')).toEqual(['0', 'false'])
})

test('relation picker uses separate loading states and avoids reloading a selected visible option', async () => {
  const requests: URL[] = []
  const pending: Array<(response: Response) => void> = []
  installFetchMock((url) => {
    requests.push(url)
    return new Promise((resolve) => pending.push(resolve))
  })

  const scope = effectScope()
  try {
    const selected = ref<number | null>(null)
    const picker = scope.run(() => useRelationOptions(ref('/admin/options'), ref(5), selected))!
    expect(picker.isLoading.value).toBe(false)
    expect(picker.loadFailed.value).toBe(false)
    picker.isOpen.value = true
    await nextTick()
    expect(requests.length).toBe(1)
    expect(picker.isLoading.value).toBe(true)
    pending.shift()!(new Response(JSON.stringify({
      items: [{ label: 'First', value: 1 }],
      meta: { has_more: true, next_page: 2 },
    })))
    await Bun.sleep(0)
    expect(picker.isLoading.value).toBe(false)
    expect(picker.items.value[0]?.value).toBe(1)

    selected.value = 1
    await nextTick()
    expect(requests.length).toBe(1)

    picker.loadMore()
    expect(picker.isLoading.value).toBe(false)
    expect(picker.isLoadingMore.value).toBe(true)
    expect(requests[1]?.searchParams.get('page')).toBe('2')
    picker.loadMore()
    expect(requests.length).toBe(2)
    pending.shift()!(new Response(JSON.stringify({
      items: [{ label: 'Second', value: 2 }],
      meta: { has_more: false, next_page: null },
    })))
    await Bun.sleep(0)
    expect(picker.isLoadingMore.value).toBe(false)
    expect(picker.items.value.map((item) => item.value)).toEqual([1, 2])
  } finally {
    scope.stop()
  }
})
