import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router'
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest'
import App from './App'
import { AuthContext } from './auth/AuthContext'
import i18n from './i18n'

// Every address with the text only its own page shows when the API cannot be read (500 here): proof that the page
// loaded on demand arrived and is the right one.
const PAGES: [string, string][] = [
  ['/', 'app.summary_load_failed'],
  ['/account/1/operations', 'app.account_load_failed'],
  ['/operation/new', 'app.accounts_load_failed'],
  ['/operation/1/edit', 'app.operation_load_failed'],
  ['/transfer/new', 'app.accounts_load_failed'],
  ['/search?q=rent', 'app.operations_load_failed'],
  ['/fixed-expense', 'app.households_load_failed'],
  ['/household/1/fixed-expense', 'app.households_load_failed'],
  ['/fixed-expense/1/edit', 'app.fixed_expense_load_failed'],
  ['/rate', 'app.rate_form_load_failed'],
  ['/gold-assets', 'app.gold_assets_load_failed'],
  ['/gold-assets/1/edit', 'app.gold_asset_load_failed'],
  ['/gold-prices', 'app.gold_assets_load_failed'],
  ['/no-such-page', 'error.not_found_title'],
]

// The pages App loads on demand (React.lazy), every one of them. The first import of a module compiles it with all it
// imports, which under the load of the whole test run may take seconds; done here, the wait for a page below is the
// wait for the page alone.
const LAZY_PAGES = import.meta.glob(['./*/*Page.tsx', './fixedExpense/OwnFixedExpensesRedirect.tsx'])

beforeAll(async () => {
  await Promise.all(Object.values(LAZY_PAGES).map((load) => load()))
}, 60_000)

afterEach(() => {
  vi.unstubAllGlobals()
  localStorage.clear()
})

function showApp(address: string, email: string | null = 'user@example.com') {
  const fetch = vi.fn(() => Promise.resolve(new Response('{}', { status: 500 })))
  vi.stubGlobal('fetch', fetch)
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <AuthContext value={{ checking: false, email, login: () => Promise.resolve(null),
        logout: () => Promise.resolve() }}>
        <MemoryRouter initialEntries={[address]}>
          <App />
        </MemoryRouter>
      </AuthContext>
    </QueryClientProvider>,
  )

  return fetch
}

const NBP_SYNCS = ['/api/nbp_gold_prices/sync', '/api/nbp_chf_rates/sync']

describe('App', () => {
  it.each(PAGES)('shows the page of %s', async (address, text) => {
    showApp(address)

    expect((await screen.findAllByText(i18n.t(text), {}, { timeout: 4000 })).length).toBeGreaterThan(0)
    expect(screen.queryByText(i18n.t('app.page_failed_title'))).toBeNull()
  })

  it('brings the copies of NBP data up to date once logged in', async () => {
    const fetch = showApp('/')

    await waitFor(() => {
      for (const path of NBP_SYNCS) {
        expect(fetch).toHaveBeenCalledWith(path, expect.objectContaining({ method: 'POST' }))
      }
    })
  })

  it('asks nothing of NBP before the login', () => {
    const fetch = showApp('/', null)

    expect(screen.getByLabelText(i18n.t('login.email'))).toBeInTheDocument()
    for (const path of NBP_SYNCS) {
      expect(fetch).not.toHaveBeenCalledWith(path, expect.anything())
    }
  })
})
