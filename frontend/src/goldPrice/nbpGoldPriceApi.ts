import { useQuery } from '@tanstack/react-query'
import { getJson } from '../api'
import type { components } from '../generated/api'
import { queryKeys } from '../queryKeys'

// A day of the copy of the NBP gold prices, as the value of one troy ounce of fine gold in PLN (the type of the API,
// generated from its OpenAPI description: npm run api-types). The copy is filled by useNbpSync().
export type NbpGoldPrice = components['schemas']['NbpGoldPrice']

// Every day of the copy, oldest first: the reference line of the gold chart.
export function useChartNbpGoldPrices() {
  return useQuery({
    queryKey: queryKeys.chartNbpGoldPrices(),
    queryFn: () => getJson<NbpGoldPrice[]>('/api/nbp_gold_prices/chart'),
  })
}
