import { Chart, LinearScale, LineController, LineElement, type Plugin, PointElement } from 'chart.js'
import * as React from 'react'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router'
import { formatAmount } from '../money'
import { type Period, PERIODS, periodFromParam, periodStart, pointsFrom } from './chartPeriod'
import { labelledTicks } from './chartTicks'
import { dateFromValue, today } from './form'
import { usePrefersDark } from './usePrefersDark'

// No Legend of Chart.js: the legend is HTML above the canvas, in one row with the choice of the period.
Chart.register(LineController, LineElement, PointElement, LinearScale)

// The dates and the numbers of the chart in Polish, whatever the language of the browser.
const LOCALE = 'pl-PL'

// One line of a chart: its name and its values by date, as the API sends them: { '2026-11-05': '4.5590' }. A line
// may have a colour of its own instead of the next one of `colors`. A reference line (e.g. the NBP price next to the
// prices of the assets) is only drawn: the cursor does not stop at its dates and its values stay out of the box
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

// A line as the chart shows it: its colour, and its values from the start of the period on.
type Shown = { line: Series; color: string; values: Record<string, string> }

// The line chart of the web app (assets/js/line-chart.mjs): one line per series over the dates, the labels at dates of
// the data, and under the cursor a vertical line at the nearest date, whose values appear under the chart. Above it
// a legend, whose names hide and show their lines, and the period: the last month, the last 6 months or all of the
// days (the default), kept in the address as ?period=1m or ?period=6m.
export function LineChart({ series, colors, xTitle, yTitle }: Props) {
  const { t } = useTranslation()
  const canvas = React.useRef<HTMLCanvasElement>(null)
  const dark = usePrefersDark()
  // the date under the cursor, YYYY-MM-DD
  const [hovered, setHovered] = React.useState<string | null>(null)
  // the lines hidden in the legend, by their place in `series`
  const [hidden, setHidden] = React.useState<ReadonlySet<number>>(new Set())
  const [params, setParams] = useSearchParams()
  const period = periodFromParam(params.get('period'))
  const from = periodStart(period, today())

  const shown = React.useMemo(() => series.flatMap((line, index): Shown[] => hidden.has(index) ? [] : [{
    line,
    color: colorOf(line, index, colors),
    values: from === undefined
      ? line.values
      : Object.fromEntries(Object.entries(line.values).filter(([date]) => date >= from)),
  }]), [series, colors, hidden, from])
  // The cursor stops only at the dates of the shown lines that are not reference lines.
  const hoverDates = React.useMemo(
    () => datesOf(shown.filter(({ line }) => line.reference !== true).map(({ values }) => values)),
    [shown],
  )

  React.useEffect(() => {
    // The chart is drawn on a canvas, which the dark: classes do not reach: in the dark style its texts and grid get
    // colours of their own (slate-400, faint white lines); otherwise Chart.js keeps its defaults.
    const text = dark ? 'rgb(148, 163, 184)' : undefined
    const grid = dark ? 'rgba(255, 255, 255, 0.1)' : undefined
    // Every date of the shown lines once, oldest first, and its place on the axis (local midnight).
    const timestamps = datesOf(shown.map(({ values }) => values)).map(timestampOf)
    const hoverTimestamps = hoverDates.map(timestampOf)
    const start = from === undefined ? undefined : timestampOf(from)
    // A line runs from the start of the period on: one that began before it starts at the edge of the chart.
    const datasets = shown.map(({ line, color }) => {
      const points = Object.entries(line.values)
        .map(([date, value]) => ({ x: timestampOf(date), y: Number(value) }))
        .filter((point) => Number.isFinite(point.x))
        .sort((a, b) => a.x - b.x)

      return {
        label: line.label,
        data: start === undefined ? points : pointsFrom(points, start),
        borderColor: color,
        backgroundColor: color.replace('rgb', 'rgba').replace(')', ', 0.1)'),
        tension: 0.1,
        spanGaps: true,
        // the thinnest line, without the circles of the points, also under the cursor
        borderWidth: 1,
        pointRadius: 0,
        pointHoverRadius: 0,
      }
    })
    // the axis spans the points of all the lines
    const xs = datasets.flatMap(({ data }) => data.map(({ x }) => x))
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
      data: { datasets },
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
            min: xs.length === 0 ? undefined : Math.min(...xs),
            max: xs.length === 0 ? undefined : Math.max(...xs),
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
      },
    })

    return () => chart.destroy()
  }, [shown, hoverDates, from, xTitle, yTitle, dark])

  // a date the cursor left at a line now hidden or before the period is gone with it
  const day = hovered !== null && hoverDates.includes(hovered) ? hovered : null
  const hoveredDate = day === null ? undefined : dateFromValue(day)
  const dateFormat = new Intl.DateTimeFormat(LOCALE, { year: 'numeric', month: '2-digit', day: '2-digit' })

  const toggle = (index: number) => {
    setHidden((current) => {
      const next = new Set(current)
      if (!next.delete(index)) {
        next.add(index)
      }

      return next
    })
  }
  // all of the days are the address without ?period=; the choice takes no place in the history of the browser
  const choose = (option: Period) => {
    setParams((current) => {
      const next = new URLSearchParams(current)
      if (option === 'all') {
        next.delete('period')
      } else {
        next.set('period', option)
      }

      return next
    }, { replace: true })
  }

  return (
    <div>
      <div className="mb-2 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 text-sm">
        <ul aria-label={t('chart.lines')} className="flex flex-wrap gap-x-4 gap-y-1">
          {series.map((line, index) => (
            <li key={index}>
              <button
                type="button"
                aria-pressed={!hidden.has(index)}
                onClick={() => toggle(index)}
                className={'flex cursor-pointer items-center gap-2 text-slate-700 dark:text-slate-300 '
                  + (hidden.has(index) ? 'line-through opacity-50' : '')}
              >
                <span
                  className="inline-block size-2 rounded-full"
                  style={{ background: colorOf(line, index, colors) }}
                />
                {line.label}
              </button>
            </li>
          ))}
        </ul>
        <div role="group" aria-label={t('chart.period')} className="inline-flex">
          {PERIODS.map((option) => (
            <button
              key={option}
              type="button"
              aria-pressed={option === period}
              onClick={() => choose(option)}
              className={'cursor-pointer border-y border-r first:rounded-l-md first:border-l last:rounded-r-md '
                + 'px-3 py-1 '
                + (option === period
                  ? 'border-slate-600 bg-slate-600 text-white'
                  : 'border-slate-400 dark:border-slate-500 text-slate-700 dark:text-slate-300 '
                    + 'hover:bg-white dark:hover:bg-slate-800')}
            >
              {t(`chart.period_${option}`)}
            </button>
          ))}
        </div>
      </div>
      <div className="relative h-[25rem]">
        <canvas
          ref={canvas}
          role="img"
          aria-label={`${yTitle} / ${xTitle}: ${shown.map(({ line }) => line.label).join(', ')}`}
        />
        <dl className="sr-only">
          {shown.flatMap(({ line, values }, index) => Object.entries(values).map(([date, value]) => (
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
        {shown.map(({ line, color, values }, index) => {
          // a reference line is only drawn
          const value = day === null || line.reference === true ? undefined : values[day]
          if (value === undefined) {
            return null
          }

          return (
            <div key={index} className="flex items-center gap-2">
              <span className="inline-block size-2 rounded-full" style={{ background: color }} />
              {line.label}: {formatAmount(value)}
            </div>
          )
        })}
      </div>
    </div>
  )
}

// Every date of the values of the lines once, oldest first; a text that is not a day is left out.
function datesOf(lines: Record<string, string>[]): string[] {
  return [...new Set(lines.flatMap((values) => Object.keys(values)))]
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
