import { type QueryClient, type QueryKey, useQueryClient } from '@tanstack/react-query'

// The keys of everything read from the API, in one place. A key is a list: its first word names the kind of data,
// the rest picks one piece of it. TanStack Query keeps one copy per key.
export const queryKeys = {
  summary: (showHidden: boolean) => ['summary', showHidden],
  accounts: () => ['accounts'],
  account: (id: string) => ['account', id],
  accountOperations: (id: string, page: number) => ['account', id, 'operations', page],
  operation: (id: string) => ['operation', id],
  contractors: (text: string) => ['contractors', text],
  search: (phrase: string, page: number) => ['search', phrase, page],
  households: () => ['households'],
  // the fixed expenses of one household; 'household' keeps the key apart from a fixed expense with the same id
  fixedExpenses: (householdId: string) => ['fixedExpenses', 'household', householdId],
  fixedExpense: (id: string) => ['fixedExpenses', id],
  banks: () => ['banks'],
  currencies: () => ['currencies'],
  recentRates: () => ['rates', 'recent'],
  chartRates: () => ['rates', 'chart'],
  goldForms: () => ['goldForms'],
  goldAssets: () => ['goldAssets'],
  goldAsset: (id: string) => ['goldAssets', id],
  recentGoldPrices: () => ['goldPrices', 'recent'],
  chartGoldPrices: () => ['goldPrices', 'chart'],
  chartNbpGoldPrices: () => ['nbpGoldPrices', 'chart'],
  chartNbpChfRates: () => ['nbpChfRates', 'chart'],
} satisfies Record<string, (...args: never[]) => QueryKey>

// What a change on the API makes stale, as the beginnings of the keys to read again: ['account'] reaches every key
// that starts with it, ['account', '4', 'operations', 2] too.
const STALE_AFTER = {
  // an operation added, changed or deleted, also by a transfer or by planning the fixed expenses: the balances, the
  // account histories, the search results, the operation itself, and the contractors (a save may add one)
  operations: [['summary'], ['account'], ['operation'], ['search'], ['contractors']],
  // an account made the main one, hidden or shown: the summary, and the accounts the forms offer
  accounts: [['summary'], ['accounts'], ['account']],
  // a fixed expense saved (also moved to another household) or deleted; a save may add a contractor
  fixedExpenses: [['fixedExpenses'], ['contractors']],
  // a rate counts in the summary: the rate column and the PLN totals of the foreign accounts
  rates: [['rates'], ['summary']],
  // a gold asset or price counts in the summary (gold); deleting an asset deletes its prices
  gold: [['goldAssets'], ['goldPrices'], ['summary']],
  // new days in the copy of the NBP gold prices: the reference line of the gold chart
  nbpGoldPrices: [['nbpGoldPrices']],
  // new days in the copy of the NBP buying rate of CHF: the reference line of the chart of the rates
  nbpChfRates: [['nbpChfRates']],
} satisfies Record<string, QueryKey[]>

export type Change = keyof typeof STALE_AFTER

// After a change the queries it concerns are read again: those on the screen at once, the others when they are
// shown next.
//
//   const invalidate = useInvalidate()
//   useMutation({ mutationFn: …, onSuccess: () => invalidate('rates') })
export function useInvalidate(): (change: Change) => Promise<void> {
  const queryClient = useQueryClient()

  return (change) => invalidateAfter(queryClient, change)
}

// The same outside a component's render, with the query client at hand.
export async function invalidateAfter(queryClient: QueryClient, change: Change): Promise<void> {
  await Promise.all(STALE_AFTER[change].map((queryKey) => queryClient.invalidateQueries({ queryKey })))
}
