// An amount as the API sends it: a decimal string and its currency, e.g. { amount: '-1234.50', currency: 'PLN' }.
export type Money = { amount: string; currency: string }

// The separators of an amount, in Polish as the web app shows it: 1 234,56.
export const AMOUNT_SEPARATORS = { group: ' ', decimal: ',' } as const

// '-1234567.80' → '-1 234 567,80'. The string is never turned into a number, so nothing gets rounded.
export function formatAmount(amount: string): string {
  const { group, decimal } = AMOUNT_SEPARATORS
  const negative = amount.startsWith('-')
  const [whole = '', fraction] = (negative ? amount.slice(1) : amount).split('.')
  const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, group)

  return (negative ? '-' : '') + grouped + (fraction === undefined ? '' : decimal + fraction)
}
