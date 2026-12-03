import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes, useParams } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import i18n from '../i18n'
import { type Answer, contractorSearch, fakeApi, sentJson } from '../test/fakeApi'
import { EditFixedExpensePage } from './EditFixedExpensePage'

const NETFLIX = {
  id: 7, householdId: 1, contractorId: 4, contractorName: 'Netflix', day: 15, amount: '-49.99', currencyCode: 'PLN',
  description: 'Plan standard',
}

// As in the database: "Matka" is shown as "Mama".
const HOUSEHOLDS = [{ id: 1, name: 'Nasze', isOwnFunds: true }, { id: 2, name: 'Matka', isOwnFunds: false }]

// The API of the page: fixed expense 7 of household 1, the households, and the contractors whose name contains the
// text typed. (An unchanged contractor and household staying out of the changes: formRequests.test.tsx.)
function serve(answer?: Answer) {
  return fakeApi(
    { '/api/fixed_expenses/7': NETFLIX, '/api/households': HOUSEHOLDS },
    contractorSearch([{ id: 5, name: 'Netflix Premium' }]),
    answer,
  )
}

// Where the page goes back to: the list of a household.
function List() {
  return <p>List of household {useParams().id}</p>
}

// The edit of fixed expense 7.
function showPage() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } })
  render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={['/fixed-expense/7/edit']}>
        <Routes>
          <Route path="fixed-expense/:id/edit" element={<EditFixedExpensePage />} />
          <Route path="household/:id/fixed-expense" element={<List />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

const saveButton = () => screen.findByRole('button', { name: i18n.t('form.save') })

afterEach(() => { vi.unstubAllGlobals() })

describe('EditFixedExpensePage', () => {
  it('sends the contractor when it changes, and goes back to the list of its household', async () => {
    const user = userEvent.setup()
    const fetch = serve((method, path) => method === 'PATCH' && path === '/api/fixed_expenses/7'
      ? new Response(null, { status: 204 })
      : undefined)
    showPage()
    const contractor = await screen.findByRole('combobox', { name: i18n.t('form.contractor') })
    await user.type(contractor, ' Premium')
    await user.click(await screen.findByRole('option', { name: 'Netflix Premium' }))

    await user.click(await saveButton())

    expect(await screen.findByText('List of household 1')).toBeInTheDocument()
    expect(sentJson(fetch, 'PATCH'))
      .toEqual({ contractorId: 5, day: 15, amount: '-49.99', description: 'Plan standard' })
  })

  it('offers the households by their names on the screen, its own chosen', async () => {
    serve()
    showPage()

    const household = await screen.findByLabelText(i18n.t('form.household'))
    expect(within(household).getAllByRole('option').map((option) => option.textContent)).toEqual(['Nasze', 'Mama'])
    expect(household).toHaveValue('1')
  })

  it('moves it to another household, and goes back to the list of that household', async () => {
    const user = userEvent.setup()
    const fetch = serve((method, path) => method === 'PATCH' && path === '/api/fixed_expenses/7'
      ? new Response(null, { status: 204 })
      : undefined)
    showPage()

    await user.selectOptions(await screen.findByLabelText(i18n.t('form.household')), 'Mama')
    await user.click(await saveButton())

    expect(await screen.findByText('List of household 2')).toBeInTheDocument()
    expect(sentJson(fetch, 'PATCH'))
      .toEqual({ householdId: 2, day: 15, amount: '-49.99', description: 'Plan standard' })
  })

  it.each([
    ['householdId', 'form.household', 'household.not_found'],
    ['day', 'form.day', 'fixed_expense.day_required'],
    ['contractorId', 'form.contractor', 'contractor.not_found'],
    ['contractorName', 'form.contractor', 'contractor.name_not_blank'],
    ['amount', 'form.amount', 'fixed_expense.amount_not_blank'],
    ['description', 'form.description', 'common.description_max_length'],
  ])('shows the refusal of %s under its own field, and stays on the form', async (propertyPath, label, code) => {
    const user = userEvent.setup()
    serve((method) => method === 'PATCH'
      ? Response.json({
        type: 'urn:finance-app:problem:validation.failed',
        errors: [{ pointer: `#/${propertyPath}`, detail: 'Refused.', code, params: {} }],
      }, { status: 422 })
      : undefined)
    showPage()

    await user.click(await saveButton())

    const field = screen.getByLabelText(i18n.t(label))
    await waitFor(() => { expect(field).toHaveAccessibleDescription(i18n.t(code, { ns: 'validators' })) })
    expect(screen.queryByText(/List of household/)).not.toBeInTheDocument()
  })

  it('goes back to the list of its household without saving', async () => {
    const user = userEvent.setup()
    const fetch = serve()
    showPage()

    await user.click(await screen.findByRole('button', { name: i18n.t('form.cancel') }))

    expect(await screen.findByText('List of household 1')).toBeInTheDocument()
    expect(fetch).not.toHaveBeenCalledWith(expect.anything(), expect.objectContaining({ method: 'PATCH' }))
  })

  it('shows the page of a missing address for a fixed expense that does not exist', async () => {
    serve((method, path) => method === 'GET' && path === '/api/fixed_expenses/7'
      ? Response.json({ type: 'urn:finance-app:problem:fixed_expense.not_found' }, { status: 404 })
      : undefined)
    showPage()

    expect(await screen.findByText(i18n.t('error.not_found_title'))).toBeInTheDocument()
  })
})
