import { Chart, Legend, LinearScale, LineController, LineElement, type Plugin, PointElement } from 'chart.js'
import * as React from 'react'
import { formatAmount } from '../money'
import { labelledTicks } from './chartTicks'
import { dateFromValue } from './form'
import { usePrefersDark } from './usePrefersDark'

Chart.register(LineController, LineElement, PointElement, LinearScale, Legend)

// The dates and the numbers of the chart in Polish, whatever the language of the browser.
const LOCALE = 'pl-PL'

// One line of a chart: its name and its values by date, as the API sends them: { '2026-11-05': '4.5590' }. A line
// may have a colour of its own instead of the next one of `colors`. A reference line (e.g. the NBP price next to the
// prices of the assets) is only drawn, dashed: the cursor does not stop at its dates and its values stay out of the box
// under the chart.
export type Series = { label: string; values: Record<string, string>; color?: string; reference?: boolean }

type Props = {
  // pass it memoized (useMemo): every new array draws the chart anew
  series: Series[]
  // the colours of the lines, used again in turn when there are more lines
  colors: string[]
  xTitle: string
  yTitle: string
}

// The line chart of the web app (assets/js/line-chart.mjs): one line per series over the dates, the labels at dates of
// the data, and under the cursor a vertical line at the nearest date, whose values appear under the chart.
export function LineChart({ series, colors, xTitle, yTitle }: Props) {
  const canvas = React.useRef<HTMLCanvasElement>(null)
  const dark = usePrefersDark()
  // the date under the cursor, YYYY-MM-DD
  const [hovered, setHovered] = React.useState<string | null>(null)

  React.useEffect(() => {
    // The chart is drawn on a canvas, which the dark: classes do not reach: in the dark style its texts and grid get
    // colours of their own (slate-400, faint white lines); otherwise Chart.js keeps its defaults.
    const text = dark ? 'rgb(148, 163, 184)' : undefined
    const grid = dark ? 'rgba(255, 255, 255, 0.1)' : undefined
    // Every date of every series once, oldest first, and its place on the axis (local midnight): the axis spans them
    // all. The cursor stops only at the dates of the lines that are not reference lines.
    const dates = datesOf(series)
    const timestamps = dates.map(timestampOf)
    const hoverDates = datesOf(series.filter((line) => line.reference !== true))
    const hoverTimestamps = hoverDates.map(timestampOf)
    const tickFormat = new Intl.DateTimeFormat(LOCALE, { year: '2-digit', month: '2-digit', day: '2-digit' })

    // The vertical line at the date nearest to the cursor; it tells the page which date that is.
    let hoverX: number | null = null
    const hoverLine: Plugin<'line'> = {
      id: 'hoverLine',
      afterEvent(chart, { event, inChartArea }) {
        const axis = chart.scales.x
        if (axis === undefined) {
          return
        }
        const value = inChartArea && event.type !== 'mouseout' && event.x !== null
          ? axis.getValueForPixel(event.x)
          : undefined
        const index = value === undefined ? -1 : nearestIndex(hoverTimestamps, value)
        const x = index === -1 ? null : axis.getPixelForValue(hoverTimestamps[index]!)
        if (x !== hoverX) {
          hoverX = x
          setHovered(index === -1 ? null : hoverDates[index] ?? null)
          chart.draw()
        }
      },
      afterDatasetsDraw(chart) {
        if (hoverX === null) {
          return
        }
        const { ctx, chartArea } = chart
        ctx.save()
        ctx.beginPath()
        ctx.moveTo(hoverX, chartArea.top)
        ctx.lineTo(hoverX, chartArea.bottom)
        ctx.lineWidth = 1
        ctx.strokeStyle = 'rgba(108, 117, 125, 0.6)'
        ctx.stroke()
        ctx.restore()
      },
    }

    const chart = new Chart(canvas.current!, {
      type: 'line',
      data: {
        datasets: series.map((line, index) => {
          const color = colorOf(line, index, colors)

          return {
            label: line.label,
            data: Object.entries(line.values)
              .map(([date, value]) => ({ x: timestampOf(date), y: Number(value) }))
              .sort((a, b) => a.x - b.x),
            borderColor: color,
            backgroundColor: color.replace('rgb', 'rgba').replace(')', ', 0.1)'),
            tension: 0.1,
            spanGaps: true,
            borderDash: line.reference === true ? [6, 4] : [],
            // the thinnest line, without the circles of the points, also under the cursor
            borderWidth: 1,
            pointRadius: 0,
            pointHoverRadius: 0,
          }
        }),
      },
      plugins: [hoverLine],
      options: {
        // the numbers of the axes in Polish, not in the language of the browser
        locale: LOCALE,
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          x: {
            // Dates as numbers (milliseconds): the gaps between them keep their length, and no date library is needed.
            type: 'linear',
            min: timestamps[0],
            max: timestamps[timestamps.length - 1],
            // As in the web app: every date labelled up to 10 of them, otherwise the first, the last and 8 spread
            // evenly between them. On a narrow screen Chart.js may still leave out the ones that do not fit.
            afterBuildTicks: (axis) => {
              axis.ticks = labelledTicks(timestamps).map((value) => ({ value }))
            },
            ticks: {
              minRotation: 45,
              maxRotation: 45,
              callback: (value) => tickFormat.format(new Date(Number(value))),
              color: text,
            },
            grid: { color: grid },
            title: { display: true, text: xTitle, color: text },
          },
          y: {
            ticks: { color: text },
            grid: { color: grid },
            title: { display: true, text: yTitle, color: text },
          },
        },
        plugins: { legend: { position: 'top', labels: { color: text } } },
      },
    })

    return () => chart.destroy()
  }, [series, colors, xTitle, yTitle, dark])

  const hoveredDate = hovered === null ? undefined : dateFromValue(hovered)
  const dateFormat = new Intl.DateTimeFormat(LOCALE, { year: 'numeric', month: '2-digit', day: '2-digit' })

  return (
    <div>
      <div className="relative h-[25rem]">
        <canvas
          ref={canvas}
          role="img"
          aria-label={`${yTitle} / ${xTitle}: ${series.map((line) => line.label).join(', ')}`}
        />
        <dl className="sr-only">
          {series.flatMap((line, index) => Object.entries(line.values).map(([date, value]) => (
            <div key={`${index}-${date}`}>
              <dt>{line.label}: {date}</dt>
              <dd>{formatAmount(value)}</dd>
            </div>
          )))}
        </dl>
      </div>
      {/* The values of the date under the cursor. The box keeps its place without one, so the page does not jump. */}
      <div
        className={'mt-2 inline-block rounded border border-slate-200 dark:border-slate-700 px-2 py-1 text-sm '
          + 'tabular-nums ' + (hoveredDate === undefined ? 'invisible' : '')}
      >
        <div className="mb-1 font-semibold">
          {hoveredDate === undefined ? '\u00a0' : dateFormat.format(hoveredDate)}
        </div>
        {series.map((line, index) => {
          // a reference line is only drawn
          const value = hovered === null || line.reference === true ? undefined : line.values[hovered]
          if (value === undefined) {
            return null
          }

          return (
            <div key={index} className="flex items-center gap-2">
              <span className="inline-block size-2 rounded-full" style={{ background: colorOf(line, index, colors) }} />
              {line.label}: {formatAmount(value)}
            </div>
          )
        })}
      </div>
    </div>
  )
}

// Every date of the lines once, oldest first; a text that is not a day is left out.
function datesOf(series: Series[]): string[] {
  return [...new Set(series.flatMap((line) => Object.keys(line.values)))]
    .filter((date) => dateFromValue(date) !== undefined)
    .sort()
}

function colorOf(line: Series, index: number, colors: string[]): string {
  return line.color ?? colors[index % colors.length] ?? 'rgb(75, 192, 192)'
}

function timestampOf(date: string): number {
  return dateFromValue(date)?.getTime() ?? Number.NaN
}

function nearestIndex(values: number[], value: number): number {
  let nearest = -1
  values.forEach((current, index) => {
    if (nearest === -1 || Math.abs(current - value) < Math.abs(values[nearest]! - value)) {
      nearest = index
    }
  })

  return nearest
}
