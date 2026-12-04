import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { renderHook, waitFor } from '@testing-library/react'
import type { ReactNode } from 'react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { queryKeys } from '../queryKeys'
import { fakeApi } from '../test/fakeApi'
import { today } from '../ui/form'
import { useNbpSync } from './useNbpSync'

const GOLD = '/api/nbp_gold_prices/sync'
const CHF = '/api/nbp_chf_rates/sync'
const GOLD_DAY = 'nbpGoldPricesSyncedOn'
const CHF_DAY = 'nbpChfRatesSyncedOn'

type Reply = { status: number; result?: object }

const upToDate: Reply = { status: 200, result: { status: 'up_to_date', addedCount: 0 } }

// The API answers the fill of each copy with the given status code and result.
function serveSync(gold: Reply, chf: Reply = upToDate) {
  return fakeApi({}, (method, path) => {
    const reply = method !== 'POST' ? undefined : { [GOLD]: gold, [CHF]: chf }[path]

    return reply === undefined ? undefined : Response.json(reply.result ?? {}, { status: reply.status })
  })
}

const requests = (fetch: ReturnType<typeof fakeApi>, path: string) => fetch.mock.calls.filter(([to]) => to === path)

function openApp(client = new QueryClient(), loggedIn = true) {
  function wrapper({ children }: { children: ReactNode }) {
    return <QueryClientProvider client={client}>{children}</QueryClientProvider>
  }

  return renderHook(({ on }: { on: boolean }) => { useNbpSync(on) }, { wrapper, initialProps: { on: loggedIn } })
}

beforeEach(() => { localStorage.clear() })
afterEach(() => {
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
})

describe('useNbpSync', () => {
  it('asks the API to fill every copy when the app opens, and marks the day of each as done', async () => {
    const fetch = serveSync(upToDate)

    openApp()

    await waitFor(() => {
      expect(localStorage.getItem(GOLD_DAY)).toBe(today())
      expect(localStorage.getItem(CHF_DAY)).toBe(today())
    })
    expect(requests(fetch, GOLD)).toHaveLength(1)
    expect(requests(fetch, CHF)).toHaveLength(1)
    expect(fetch).toHaveBeenCalledWith(GOLD, expect.objectContaining({ method: 'POST' }))
    expect(fetch).toHaveBeenCalledWith(CHF, expect.objectContaining({ method: 'POST' }))
  })

  it('marks the day as done also when another tab is filling the copy', async () => {
    serveSync({ status: 200, result: { status: 'in_progress', addedCount: 0 } })

    openApp()

    await waitFor(() => { expect(localStorage.getItem(GOLD_DAY)).toBe(today()) })
  })

  it('asks nothing for a copy already filled today, and still fills the other one', async () => {
    localStorage.setItem(GOLD_DAY, today())
    const fetch = serveSync(upToDate)

    openApp()

    await waitFor(() => { expect(localStorage.getItem(CHF_DAY)).toBe(today()) })
    expect(requests(fetch, GOLD)).toHaveLength(0)
    expect(requests(fetch, CHF)).toHaveLength(1)
  })

  it('asks again on a new day', async () => {
    localStorage.setItem(GOLD_DAY, '2026-01-01')
    localStorage.setItem(CHF_DAY, today())
    const fetch = serveSync({ status: 200, result: { status: 'updated', addedCount: 3 } })

    openApp()

    await waitFor(() => { expect(localStorage.getItem(GOLD_DAY)).toBe(today()) })
    expect(requests(fetch, GOLD)).toHaveLength(1)
  })

  it('waits for the login', async () => {
    const fetch = serveSync(upToDate)
    const { rerender } = openApp(new QueryClient(), false)
    expect(fetch).not.toHaveBeenCalled()

    rerender({ on: true })

    await waitFor(() => { expect(requests(fetch, GOLD)).toHaveLength(1) })
  })

  it('asks once per opening of the app, not on every render', async () => {
    const fetch = serveSync({ status: 500 }, { status: 500 })
    const { rerender } = openApp()
    await waitFor(() => { expect(requests(fetch, CHF)).toHaveLength(1) })

    rerender({ on: true })
    rerender({ on: true })

    expect(requests(fetch, GOLD)).toHaveLength(1)
    expect(requests(fetch, CHF)).toHaveLength(1)
  })

  it('leaves the day of a failed copy open, so the next opening tries it again, and only it', async () => {
    const fetch = serveSync({ status: 200, result: { status: 'up_to_date', addedCount: 0 } }, {
      status: 502, result: { type: 'urn:finance-app:problem:http.bad_gateway' },
    })
    const first = openApp()
    await waitFor(() => { expect(localStorage.getItem(GOLD_DAY)).toBe(today()) })
    await waitFor(() => { expect(requests(fetch, CHF)).toHaveLength(1) })
    first.unmount()
    expect(localStorage.getItem(CHF_DAY)).toBeNull()

    openApp()

    await waitFor(() => { expect(requests(fetch, CHF)).toHaveLength(2) })
    expect(requests(fetch, GOLD)).toHaveLength(1)
  })

  it('asks on every opening when localStorage is off, and the app goes on', async () => {
    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => { throw new Error('localStorage is off') })
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => { throw new Error('localStorage is off') })
    const fetch = serveSync(upToDate)

    openApp().unmount()
    openApp()

    await waitFor(() => {
      expect(requests(fetch, GOLD)).toHaveLength(2)
      expect(requests(fetch, CHF)).toHaveLength(2)
    })
  })

  it('has the chart of a copy read again when new days of it were stored', async () => {
    serveSync({ status: 200, result: { status: 'up_to_date', addedCount: 0 } }, {
      status: 200, result: { status: 'updated', addedCount: 2 },
    })
    const client = new QueryClient()
    client.setQueryData(queryKeys.chartNbpGoldPrices(), [])
    client.setQueryData(queryKeys.chartNbpChfRates(), [])

    openApp(client)

    await waitFor(() => { expect(client.getQueryState(queryKeys.chartNbpChfRates())?.isInvalidated).toBe(true) })
    await waitFor(() => { expect(localStorage.getItem(GOLD_DAY)).toBe(today()) })
    expect(client.getQueryState(queryKeys.chartNbpGoldPrices())?.isInvalidated).toBe(false)
  })
})
