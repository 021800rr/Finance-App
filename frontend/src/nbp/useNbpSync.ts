import { useQueryClient } from '@tanstack/react-query'
import * as React from 'react'
import { postJson } from '../api'
import type { components } from '../generated/api'
import { type Change, invalidateAfter } from '../queryKeys'
import { today } from '../ui/form'

// How filling a copy ended: "updated", "up_to_date" or "in_progress", and how many days it stored.
type SyncResult = components['schemas']['NbpGoldPriceSync'] | components['schemas']['NbpChfRateSync']

// The copies of NBP data the API keeps, each filled on its own: the request that fills it, the day it was last filled
// from this browser (YYYY-MM-DD in localStorage, kept between visits) and what its new days make stale.
export const NBP_COPIES = [
  { path: '/api/nbp_gold_prices/sync', syncedOnKey: 'nbpGoldPricesSyncedOn', change: 'nbpGoldPrices' },
  { path: '/api/nbp_chf_rates/sync', syncedOnKey: 'nbpChfRatesSyncedOn', change: 'nbpChfRates' },
] as const satisfies { path: string; syncedOnKey: string; change: Change }[]

// When the app opens for a logged-in user, asks the API to fill every copy of NBP data up to yesterday: each at most
// once a day in this browser, and once per opening, not on every page. Nothing waits for it. An answer of the API (any
// status, also "in_progress": another tab is filling it) marks the day of that copy as done; after an error (NBP or the
// API down) its day stays open, and the next opening of the app tries again. New days are drawn on the charts at once.
export function useNbpSync(loggedIn: boolean): void {
  const queryClient = useQueryClient()
  // Kept across the second run of the effect in React's development mode, which would send the requests twice.
  const started = React.useRef(false)

  React.useEffect(() => {
    if (!loggedIn || started.current) {
      return
    }
    started.current = true
    const day = today()
    for (const copy of NBP_COPIES) {
      if (readSyncedOn(copy.syncedOnKey) === day) {
        continue
      }
      postJson<SyncResult>(copy.path, {})
        .then(async (result) => {
          writeSyncedOn(copy.syncedOnKey, day)
          if (result.addedCount > 0) {
            await invalidateAfter(queryClient, copy.change)
          }
        })
        // The app goes on without the newest days; the next opening tries again.
        .catch(() => undefined)
    }
  }, [loggedIn, queryClient])
}

// localStorage may be off (a privacy setting): then the requests go on every opening, which still works.
function readSyncedOn(key: string): string | null {
  try {
    return localStorage.getItem(key)
  } catch {
    return null
  }
}

function writeSyncedOn(key: string, day: string): void {
  try {
    localStorage.setItem(key, day)
  } catch {
    // see readSyncedOn()
  }
}
