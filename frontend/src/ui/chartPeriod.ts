import { dateFromValue, valueFromDate } from './form'

// The periods a chart can show: the last month, the last 6 months, or all of its days (the default).
export const PERIODS = ['1m', '6m', 'all'] as const
export type Period = (typeof PERIODS)[number]

const MONTHS = { '1m': 1, '6m': 6 } as const

// ?period= from the address; anything but '1m' or '6m' means all of the days.
export function periodFromParam(value: string | null): Period {
  return value === '1m' || value === '6m' ? value : 'all'
}

// The first day of a period that ends today ('YYYY-MM-DD'): the same day the months back, or the last day of that
// month when it is shorter (31.03 → 28.02). Undefined for all of the days.
export function periodStart(period: Period, today: string): string | undefined {
  const day = dateFromValue(today)
  if (period === 'all' || day === undefined) {
    return undefined
  }
  const month = day.getMonth() - MONTHS[period]
  // day 0 of the next month is the last day of the month
  const lastDay = new Date(day.getFullYear(), month + 1, 0).getDate()

  return valueFromDate(new Date(day.getFullYear(), month, Math.min(day.getDate(), lastDay)))
}

export type Point = { x: number; y: number }

// The points of a line (oldest first) from `from` on. A line that runs across `from` gets a point there, on the
// straight line between the points around it: it starts at the edge of the chart, and the y axis takes in that value.
export function pointsFrom(points: Point[], from: number): Point[] {
  const first = points.findIndex((point) => point.x >= from)
  if (first === -1) {
    return []
  }
  const after = points[first]!
  const before = points[first - 1]
  if (before === undefined || after.x === from) {
    return points.slice(first)
  }
  const y = before.y + (after.y - before.y) * (from - before.x) / (after.x - before.x)

  return [{ x: from, y }, ...points.slice(first)]
}
