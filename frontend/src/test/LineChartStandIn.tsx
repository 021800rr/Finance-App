import type { Series } from '../ui/LineChart'

// jsdom has no canvas to draw on. A page test puts this list of the lines in place of the chart, so it sees what the
// page asks the chart to draw:  vi.mock('../ui/LineChart', () => import('../test/LineChartStandIn'))
// A line in a colour of its own says "grey" for the grey of slate-500, and "reference" when it is a reference line.
export function LineChart({ series }: { series: Series[] }) {
  return (
    <ul aria-label="chart">
      {series.map((line, index) => (
        <li key={index}>
          {line.label}: {JSON.stringify(line.values)}
          {line.color === undefined ? '' : ` ${line.color === 'rgb(100, 116, 139)' ? 'grey' : line.color}`}
          {line.reference === true ? ' reference' : ''}
        </li>
      ))}
    </ul>
  )
}
