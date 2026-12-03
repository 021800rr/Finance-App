import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router'
import { describe, expect, it } from 'vitest'
import { householdColor } from '../household/householdColor'
import { AccountsTable } from './AccountsTable'
import type { SummaryAccount } from './summaryApi'

const main: SummaryAccount = {
  id: 1, bankName: 'Bank1', typeName: 'ROR', currencyCode: 'PLN', accountNumber: 'Bank1-ROR-PLN', hidden: false,
  householdId: 1, householdName: 'Nasze', isOwnFunds: true, isRetirement: false,
  saldo: { amount: '100.00', currency: 'PLN' }, missingRate: false, isMain: true,
}

// The main account of the other household, whose name from the database ("Matka") is shown as "Mama".
const theirMain: SummaryAccount = {
  ...main, id: 3, accountNumber: 'Bank2-MATKA-ROR', householdId: 2, householdName: 'Matka', isOwnFunds: false,
}

function show(accounts: SummaryAccount[]) {
  render(
    <QueryClientProvider client={new QueryClient()}>
      <MemoryRouter>
        <AccountsTable accounts={accounts} />
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

describe('AccountsTable', () => {
  it('says there are no accounts, across all its columns', () => {
    show([])

    const cell = screen.getByRole('cell', { name: 'Brak kont' })
    expect(cell).toHaveAttribute('colspan', '7')
  })

  it('names the main account and its household for a screen reader instead of reading out the star', () => {
    show([main, { ...main, id: 2, accountNumber: 'Bank1-WAK-PLN', isMain: false }])

    const [, mainRow, otherRow] = screen.getAllByRole('row')
    expect(within(mainRow!).getByText('★')).toHaveAttribute('aria-hidden', 'true')
    expect(within(mainRow!).getByText('Konto główne gospodarstwa „Nasze”')).toHaveClass('sr-only')
    expect(within(mainRow!).getByTitle('Konto główne gospodarstwa „Nasze”')).toBeInTheDocument()
    expect(within(otherRow!).queryByText(/Konto główne/)).toBeNull()
    expect(within(otherRow!).getByRole('button', { name: 'Ustaw jako konto główne gospodarstwa „Nasze”' }))
      .toHaveAttribute('title', 'Ustaw jako konto główne gospodarstwa „Nasze”')
  })

  it('shows the main account of each household, its stars in the colour of the household', () => {
    show([main, theirMain, { ...theirMain, id: 4, accountNumber: 'Bank2-MATKA-WAK', isMain: false }])

    const [, ours, theirs, theirOther] = screen.getAllByRole('row')
    expect(within(ours!).getByText('★')).toHaveClass(...householdColor(1).split(' '))
    expect(within(theirs!).getByText('★')).toHaveClass(...householdColor(2).split(' '))
    expect(within(theirs!).getByText('Konto główne gospodarstwa „Mama”')).toHaveClass('sr-only')
    expect(within(theirOther!).getByText('☆')).toHaveClass(...householdColor(2).split(' '))
    expect(within(theirOther!).getByRole('button', { name: 'Ustaw jako konto główne gospodarstwa „Mama”' }))
      .toBeInTheDocument()
    expect(householdColor(1)).not.toBe(householdColor(2))
  })
})
