import { useMutation, useQuery } from '@tanstack/react-query'
import { deleteResource, getJson, patchJson, postJson } from '../api'
import type { components } from '../generated/api'
import { queryKeys, useInvalidate } from '../queryKeys'

// The types of the API, generated from its OpenAPI description (npm run api-types), so they cannot drift from the
// backend: what it answers (every field there, the description only when there is one)…
export type FixedExpense = components['schemas']['FixedExpense']

// …what the form sends: any field may be missing or null, and the API says which one is wrong. The contractor goes as
// in an operation: contractorId (one from the list) or contractorName (a new one: the API creates it). A new fixed
// expense belongs to the household of the address; a change may send another householdId, which moves it there…
export type FixedExpenseInput = components['schemas']['FixedExpense.FixedExpenseInput']
export type FixedExpenseChanges = components['schemas']['FixedExpense.FixedExpenseChangeInput.jsonMergePatch']

// …and what "Zaplanuj wydatki" did: the operations of the month (YYYY-MM) went to the main account of the household.
export type Plan = components['schemas']['FixedExpensePlan']

// The fixed expenses of one household, by day, as in the web app; the list has no pages. A household that does not
// exist is a 404.
export function useFixedExpenses(householdId: string) {
  return useQuery({
    queryKey: queryKeys.fixedExpenses(householdId),
    queryFn: () => getJson<FixedExpense[]>(`${householdPath(householdId)}/fixed_expenses`),
  })
}

export function useFixedExpense(id: string) {
  return useQuery({
    queryKey: queryKeys.fixedExpense(id),
    queryFn: () => getJson<FixedExpense>(`/api/fixed_expenses/${encodeURIComponent(id)}`),
  })
}

export function useCreateFixedExpense(householdId: string) {
  const invalidate = useInvalidate()

  return useMutation({
    mutationFn: (input: FixedExpenseInput) => postJson<FixedExpense>(
      `${householdPath(householdId)}/fixed_expenses`,
      input,
    ),
    onSuccess: () => invalidate('fixedExpenses'),
  })
}

export function useUpdateFixedExpense(id: number) {
  const invalidate = useInvalidate()

  return useMutation({
    mutationFn: (input: FixedExpenseChanges) => patchJson(`/api/fixed_expenses/${id}`, input),
    onSuccess: () => invalidate('fixedExpenses'),
  })
}

export function useDeleteFixedExpense() {
  const invalidate = useInvalidate()

  return useMutation({
    mutationFn: (id: number) => deleteResource(`/api/fixed_expenses/${id}`),
    onSettled: () => invalidate('fixedExpenses'),
  })
}

// "Zaplanuj wydatki": one operation on the main account of the household for every fixed expense of the household,
// dated in the next month. The API refuses (409, nothing created) when the household has no main account it can use,
// or when such an operation already exists.
export function usePlanFixedExpenses(householdId: string) {
  const invalidate = useInvalidate()

  return useMutation({
    mutationFn: () => postJson<Plan>(`${householdPath(householdId)}/fixed_expenses/plan`, {}),
    onSuccess: () => invalidate('operations'),
  })
}

function householdPath(householdId: string): string {
  return `/api/households/${encodeURIComponent(householdId)}`
}
