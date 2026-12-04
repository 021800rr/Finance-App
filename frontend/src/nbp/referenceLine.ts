import type { Series } from '../ui/LineChart'

// The colour of the NBP lines: slate-500, a grey seen on the light and on the dark background alike.
export const NBP_LINE_COLOR = 'rgb(100, 116, 139)'

type Reading<T> = {
  // the day and the value of a row, as the API sends them
  date: (row: T) => string
  value: (row: T) => string
}

// The NBP line of a chart, from the rows of a copy of NBP data: a grey reference line, only drawn (see LineChart), or
// no line while the copy has no day.
export function nbpReferenceLine<T>(label: string, rows: T[], { date, value }: Reading<T>): Series[] {
  return rows.length === 0 ? [] : [{
    label,
    values: Object.fromEntries(rows.map((row) => [date(row), value(row)])),
    color: NBP_LINE_COLOR,
    reference: true,
  }]
}
