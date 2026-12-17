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

// The sum of amounts of one currency, with as many decimals as the most precise of them: ['-49.99', '-1200.5'] →
// '-1250.49'. It adds whole numbers of the smallest unit (BigInt), so no rounding of floating point gets in.
export function sumAmounts(amounts: string[]): string {
  const scale = Math.max(0, ...amounts.map((amount) => amount.split('.')[1]?.length ?? 0))
  const total = amounts.reduce((sum, amount) => sum + unitsOf(amount, scale), 0n)
  const digits = (total < 0n ? -total : total).toString().padStart(scale + 1, '0')
  const whole = digits.slice(0, digits.length - scale)

  return (total < 0n ? '-' : '') + whole + (scale === 0 ? '' : `.${digits.slice(digits.length - scale)}`)
}

// '-12.3' with 2 decimals → -1230n
function unitsOf(amount: string, scale: number): bigint {
  const negative = amount.startsWith('-')
  const [whole = '', fraction = ''] = (negative ? amount.slice(1) : amount).split('.')
  const units = BigInt(whole + fraction.padEnd(scale, '0'))

  return negative ? -units : units
}
