import { describe, expect, it } from 'vitest'
import { formatAmount, sumAmounts } from './money'

describe('formatAmount', () => {
  it('writes an amount as the web app does in Polish', () => {
    expect(formatAmount('-1234567.80')).toBe('-1 234 567,80')
    expect(formatAmount('0.50')).toBe('0,50')
    expect(formatAmount('1000')).toBe('1 000')
  })

  it('never rounds: the text is not turned into a number', () => {
    expect(formatAmount('12345678901234.5678')).toBe('12 345 678 901 234,5678')
  })
})

describe('sumAmounts', () => {
  it('adds the amounts to the grosz, where numbers with a fraction would not', () => {
    expect(sumAmounts(['-0.10', '-0.20'])).toBe('-0.30')
    expect(sumAmounts(['-2800.00', '-455.00', '-49.99'])).toBe('-3304.99')
  })

  it('keeps as many decimals as the most precise amount', () => {
    expect(sumAmounts(['-1200.5', '-49.99'])).toBe('-1250.49')
    expect(sumAmounts(['-1000', '-1'])).toBe('-1001')
    expect(sumAmounts(['-0.05'])).toBe('-0.05')
  })

  it('adds amounts of both signs', () => {
    expect(sumAmounts(['10.00', '-2.50'])).toBe('7.50')
    expect(sumAmounts(['2.50', '-10.00'])).toBe('-7.50')
    expect(sumAmounts(['1.25', '-1.25'])).toBe('0.00')
  })

  it('is 0 for no amounts', () => {
    expect(sumAmounts([])).toBe('0')
  })
})
