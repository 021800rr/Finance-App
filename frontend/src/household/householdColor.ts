// The colour of a household, on its stars in the list of accounts: from a fixed palette, light and dark, picked by
// the id, so a household always has the same colour.
const PALETTE = [
  'text-amber-500 dark:text-amber-300',
  'text-sky-600 dark:text-sky-400',
  'text-emerald-600 dark:text-emerald-400',
  'text-fuchsia-600 dark:text-fuchsia-400',
] as const

export function householdColor(householdId: number): string {
  // an id is positive, so the remainder is always an index of the palette
  return PALETTE[householdId % PALETTE.length]!
}
