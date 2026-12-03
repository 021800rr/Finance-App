import { useQuery } from '@tanstack/react-query'
import { getJson } from '../api'
import type { components } from '../generated/api'
import { queryKeys } from '../queryKeys'

// A household as the API answers it (generated from its OpenAPI description): id, name from the database, and
// whether its money is our own.
export type Household = components['schemas']['Household']

// The households, set up once and never changed; the list has no pages.
export function useHouseholds() {
  return useQuery({
    queryKey: queryKeys.households(),
    queryFn: () => getJson<Household[]>('/api/households'),
  })
}
