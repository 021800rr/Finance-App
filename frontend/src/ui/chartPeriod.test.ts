import { describe, expect, it } from 'vitest'
import { periodFromParam, periodStart, pointsFrom } from './chartPeriod'

describe('periodFromParam', () => {
  it('reads the last month and the last 6 months, anything else is all of the days', () => {
    expect(periodFromParam('1m')).toBe('1m')
    expect(periodFromParam('6m')).toBe('6m')
    expect(periodFromParam(null)).toBe('all')
    expect(periodFromParam('all')).toBe('all')
    expect(periodFromParam('3m')).toBe('all')
  })
})

describe('periodStart', () => {
  it('goes the months back to the same day', () => {
    expect(periodStart('1m', '2026-12-05')).toBe('2026-11-05')
    expect(periodStart('6m', '2026-12-05')).toBe('2026-06-05')
  })

  it('goes back over the turn of the year', () => {
    expect(periodStart('1m', '2026-01-15')).toBe('2025-12-15')
    expect(periodStart('6m', '2026-03-10')).toBe('2025-09-10')
  })

  it('stops at the last day of a shorter month', () => {
    expect(periodStart('1m', '2026-03-31')).toBe('2026-02-28')
    expect(periodStart('1m', '2028-03-31')).toBe('2028-02-29')
    expect(periodStart('6m', '2026-08-31')).toBe('2026-02-28')
  })

  it('has no start for all of the days, nor for a text that is no day', () => {
    expect(periodStart('all', '2026-12-05')).toBeUndefined()
    expect(periodStart('1m', 'today')).toBeUndefined()
  })
})

describe('pointsFrom', () => {
  const POINTS = [{ x: 0, y: 4 }, { x: 10, y: 6 }, { x: 20, y: 5 }]

  it('starts a line that runs across the start at the start, on the straight line between its points', () => {
    expect(pointsFrom(POINTS, 5)).toEqual([{ x: 5, y: 5 }, { x: 10, y: 6 }, { x: 20, y: 5 }])
    expect(pointsFrom(POINTS, 15)).toEqual([{ x: 15, y: 5.5 }, { x: 20, y: 5 }])
  })

  it('keeps a point at the start as it is', () => {
    expect(pointsFrom(POINTS, 10)).toEqual([{ x: 10, y: 6 }, { x: 20, y: 5 }])
  })

  it('keeps a line that begins after the start, and leaves out one that ends before it', () => {
    expect(pointsFrom(POINTS, -5)).toEqual(POINTS)
    expect(pointsFrom(POINTS, 25)).toEqual([])
  })
})
