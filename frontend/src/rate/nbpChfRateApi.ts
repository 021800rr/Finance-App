import { useQuery } from '@tanstack/react-query'
import { getJson } from '../api'
import type { components } from '../generated/api'
import { queryKeys } from '../queryKeys'

// A day of the copy of the NBP buying rate of CHF (table C, "bid"), PLN for 1 CHF (the type of the API, generated
// from its OpenAPI description: npm run api-types). The copy is filled by useNbpSync().
export type NbpChfRate = components['schemas']['NbpChfRate']

// Every day of the copy, oldest first: the reference line of the chart of the rates.
export function useChartNbpChfRates() {
  return useQuery({
    queryKey: queryKeys.chartNbpChfRates(),
    queryFn: () => getJson<NbpChfRate[]>('/api/nbp_chf_rates/chart'),
  })
}
