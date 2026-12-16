import { act, fireEvent, render, screen } from '@testing-library/react'
import type { ChartConfiguration, Plugin } from 'chart.js'
import { MemoryRouter, useLocation } from 'react-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { formatAmount } from '../money'
import { fakeMatchMedia } from '../test/fakeMatchMedia'
import { dateFromValue } from './form'
import { LineChart, type Series } from './LineChart'

// jsdom has no canvas: Chart.js is replaced by a stand-in that keeps what each chart was asked to draw.
const charts = vi.hoisted(() => [] as { config: ChartConfiguration<'line'>; destroy: () => void }[])

vi.mock('chart.js', () => ({
  Chart: class {
    static register() {}
    destroy = vi.fn()
    constructor(_canvas: HTMLCanvasElement, config: ChartConfiguration<'line'>) {
      charts.push({ config, destroy: this.destroy })
    }
  },
  LinearScale: {}, LineController: {}, LineElement: {}, PointElement: {},
}))

// The parts of the x axis the chart sets up, as Chart.js gets them.
type XAxis = {
  min: number
  max: number
  afterBuildTicks: (axis: { ticks: { value: number }[] }) => void
  ticks: { callback: (value: number) => string; color?: string }
  grid: { color?: string }
}

const SERIES: Series[] = [
  { label: 'Bank A', values: { '2026-11-05': '4.5590', '2026-11-03': '4.4000' } },
  { label: 'Bank B', values: { '2026-11-04': '4.5000' } },
]
const COLORS = ['rgb(1, 2, 3)']

const at = (date: string) => dateFromValue(date)!.getTime()

function lastChart() {
  const chart = charts.at(-1)
  if (chart === undefined) {
    throw new Error('No chart was drawn.')
  }

  return chart
}

const xAxis = () => lastChart().config.options!.scales!.x as unknown as XAxis

// the address of the page, to see the period kept there
function Address() {
  return <output aria-label="address">{useLocation().search}</output>
}

function chartAt(series: Series[]) {
  return <LineChart series={series} colors={COLORS} xTitle="Data" yTitle="Kurs" />
}

function showChart(series = SERIES, address = '/rate') {
  return render(chartAt(series), {
    wrapper: ({ children }) => <MemoryRouter initialEntries={[address]}>{children}<Address /></MemoryRouter>,
  })
}

const labels = () => lastChart().config.data.datasets.map((dataset) => dataset.label)

// Chart.js as the plugin sees it: the pixels of the x axis are the timestamps themselves.
function fakeChart() {
  const ctx = { save: vi.fn(), beginPath: vi.fn(), moveTo: vi.fn(), lineTo: vi.fn(), stroke: vi.fn(), restore: vi.fn() }
  const chart = {
    scales: { x: { getValueForPixel: (pixel: number) => pixel, getPixelForValue: (value: number) => value } },
    chartArea: { top: 10, bottom: 300 },
    ctx,
    draw: vi.fn(),
  }
  const plugin = lastChart().config.plugins![0] as Plugin<'line'>

  return {
    chart,
    ctx,
    moveTo(x: number, type = 'mousemove', inChartArea = true) {
      act(() => { plugin.afterEvent!(chart as never, { event: { type, x }, inChartArea } as never, {}) })
    },
    draw() {
      plugin.afterDatasetsDraw!(chart as never, {}, {}, false)
    },
  }
}

beforeEach(() => {
  charts.length = 0
  fakeMatchMedia(false)
})

afterEach(() => {
  vi.unstubAllGlobals()
  vi.useRealTimers()
})

describe('LineChart', () => {
  it('draws a line per series over its dates, oldest first, the colours used again in turn', () => {
    showChart()

    expect(lastChart().config.data.datasets).toEqual([
      expect.objectContaining({
        label: 'Bank A',
        data: [{ x: at('2026-11-03'), y: 4.4 }, { x: at('2026-11-05'), y: 4.559 }],
        borderColor: 'rgb(1, 2, 3)',
        backgroundColor: 'rgba(1, 2, 3, 0.1)',
      }),
      expect.objectContaining({
        label: 'Bank B', data: [{ x: at('2026-11-04'), y: 4.5 }], borderColor: 'rgb(1, 2, 3)',
      }),
    ])
    expect(xAxis()).toMatchObject({ min: at('2026-11-03'), max: at('2026-11-05') })
  })

  it('only draws a reference line: in its own colour, never followed by the cursor nor in the box', () => {
    const nbp = { '2026-11-01': '4.6000', '2026-11-04': '4.6100', '2026-11-05': '4.6150', '2026-11-08': '4.6200' }
    showChart([SERIES[0]!, { label: 'NBP', values: nbp, color: 'rgb(9, 9, 9)', reference: true }])

    expect(lastChart().config.data.datasets).toEqual([
      expect.objectContaining({ label: 'Bank A', borderColor: 'rgb(1, 2, 3)' }),
      expect.objectContaining({
        label: 'NBP', borderColor: 'rgb(9, 9, 9)', backgroundColor: 'rgba(9, 9, 9, 0.1)',
      }),
    ])
    // the axis spans the reference line too
    expect(xAxis()).toMatchObject({ min: at('2026-11-01'), max: at('2026-11-08') })

    // at a date of NBP alone the cursor goes to the nearest date of Bank A, and the box shows Bank A only, also where
    // NBP has a value that day
    const chart = fakeChart()
    chart.moveTo(at('2026-11-08'))

    expect(screen.getByText('05.11.2026')).toBeInTheDocument()
    expect(screen.getByText(`Bank A: ${formatAmount('4.5590')}`)).toBeInTheDocument()
    expect(screen.queryByText(`NBP: ${formatAmount('4.6150')}`)).not.toBeInTheDocument()
    chart.draw()
    expect(chart.ctx.moveTo).toHaveBeenCalledWith(at('2026-11-05'), 10)
  })

  it('follows no cursor when there is only a reference line', () => {
    showChart([{ label: 'NBP', values: { '2026-11-04': '4.6100' }, reference: true }])
    const chart = fakeChart()

    chart.moveTo(at('2026-11-04'))

    expect(chart.chart.draw).not.toHaveBeenCalled()
    expect(screen.queryByText('04.11.2026')).not.toBeInTheDocument()
  })

  it('labels the dates of the data, in Polish', () => {
    showChart()
    const axis = { ticks: [] as { value: number }[] }

    xAxis().afterBuildTicks(axis)

    expect(axis.ticks).toEqual([{ value: at('2026-11-03') }, { value: at('2026-11-04') }, { value: at('2026-11-05') }])
    expect(xAxis().ticks.callback(at('2026-11-03'))).toBe('03.11.26')
  })

  // The dark: classes do not reach a canvas.
  it('gives the texts and the grid colours of their own in the dark style, at once when it changes', () => {
    const media = fakeMatchMedia(false)
    showChart()
    expect(xAxis().ticks.color).toBeUndefined()
    const light = lastChart()

    act(() => { media.change(true) })

    expect(light.destroy).toHaveBeenCalled()
    expect(xAxis().ticks.color).toBe('rgb(148, 163, 184)')
    expect(xAxis().grid.color).toBe('rgba(255, 255, 255, 0.1)')
  })

  it('shows the values of the date nearest to the cursor, and a line at that date', () => {
    showChart()
    const chart = fakeChart()

    chart.moveTo(at('2026-11-04') + 3_600_000)

    expect(screen.getByText('04.11.2026')).toBeInTheDocument()
    expect(screen.getByText(`Bank B: ${formatAmount('4.5000')}`)).toBeInTheDocument()
    // Bank A has no rate that day
    expect(screen.queryByText(`Bank A: ${formatAmount('4.5590')}`)).not.toBeInTheDocument()
    chart.draw()
    expect(chart.ctx.moveTo).toHaveBeenCalledWith(at('2026-11-04'), 10)
    expect(chart.ctx.lineTo).toHaveBeenCalledWith(at('2026-11-04'), 300)
    expect(chart.ctx.stroke).toHaveBeenCalledOnce()

    // the same date again: nothing to draw anew
    chart.moveTo(at('2026-11-04'))

    expect(chart.chart.draw).toHaveBeenCalledOnce()
  })

  it('hides the values and the line when the cursor leaves the chart', () => {
    showChart()
    const chart = fakeChart()
    chart.moveTo(at('2026-11-04'))

    chart.moveTo(at('2026-11-04'), 'mouseout')

    expect(screen.queryByText(`Bank B: ${formatAmount('4.5000')}`)).not.toBeInTheDocument()
    chart.draw()
    expect(chart.ctx.stroke).not.toHaveBeenCalled()
  })

  it('waits for its x axis before following the cursor', () => {
    showChart()
    const chart = fakeChart()
    Reflect.deleteProperty(chart.chart.scales, 'x')

    chart.moveTo(at('2026-11-04'))

    expect(chart.chart.draw).not.toHaveBeenCalled()
  })

  it('tells a screen reader what it shows and every value', () => {
    showChart()

    expect(screen.getByRole('img')).toHaveAccessibleName('Kurs / Data: Bank A, Bank B')
    expect(screen.getByText('Bank A: 2026-11-05').nextSibling).toHaveTextContent(formatAmount('4.5590'))
  })

  it('names the lines above the chart; a name hides its line and shows it again', () => {
    showChart()
    const legend = screen.getByRole('list', { name: 'Linie wykresu' })
    const bankA = screen.getByRole('button', { name: 'Bank A' })
    expect(legend).toContainElement(bankA)
    expect(bankA).toHaveAttribute('aria-pressed', 'true')

    fireEvent.click(bankA)

    expect(bankA).toHaveAttribute('aria-pressed', 'false')
    expect(labels()).toEqual(['Bank B'])
    // the axis and the cursor keep to the lines shown
    expect(xAxis()).toMatchObject({ min: at('2026-11-04'), max: at('2026-11-04') })
    expect(screen.getByRole('img')).toHaveAccessibleName('Kurs / Data: Bank B')
    expect(screen.queryByText('Bank A: 2026-11-05')).not.toBeInTheDocument()

    fireEvent.click(bankA)

    expect(labels()).toEqual(['Bank A', 'Bank B'])
  })

  it('forgets the date under the cursor when its line is hidden', () => {
    showChart()
    fakeChart().moveTo(at('2026-11-04'))
    expect(screen.getByText('04.11.2026')).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'Bank B' }))

    expect(screen.queryByText('04.11.2026')).not.toBeInTheDocument()
  })

  it('shows all of the days at first', () => {
    showChart()

    const period = screen.getByRole('group', { name: 'Okres' })
    expect(period).toHaveTextContent('1 mies.6 mies.Wszystko')
    expect(screen.getByRole('button', { name: 'Wszystko' })).toHaveAttribute('aria-pressed', 'true')
    expect(screen.getByRole('button', { name: '1 mies.' })).toHaveAttribute('aria-pressed', 'false')
  })

  it('shows the last month, the lines from its first day on, and keeps it in the address', () => {
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date(2026, 11, 4, 12))
    showChart([...SERIES, { label: 'Bank C', values: { '2026-11-01': '4.3000' } }])
    const chart = fakeChart()
    chart.moveTo(at('2026-11-03'))
    expect(screen.getByText('03.11.2026')).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: '1 mies.' }))

    expect(screen.getByRole('status', { name: 'address' })).toHaveTextContent('?period=1m')
    expect(screen.getByRole('button', { name: '1 mies.' })).toHaveAttribute('aria-pressed', 'true')
    // Bank A starts at 4 November, half way from 4.4000 to 4.5590; Bank C ended before it
    expect(lastChart().config.data.datasets).toEqual([
      expect.objectContaining({
        label: 'Bank A',
        data: [{ x: at('2026-11-04'), y: expect.closeTo(4.4795) as number }, { x: at('2026-11-05'), y: 4.559 }],
      }),
      expect.objectContaining({ label: 'Bank B', data: [{ x: at('2026-11-04'), y: 4.5 }] }),
      expect.objectContaining({ label: 'Bank C', data: [] }),
    ])
    expect(xAxis()).toMatchObject({ min: at('2026-11-04'), max: at('2026-11-05') })
    // a date before the period is gone from the box, from the cursor and for a screen reader
    expect(screen.queryByText('03.11.2026')).not.toBeInTheDocument()
    expect(screen.queryByText('Bank A: 2026-11-03')).not.toBeInTheDocument()
    expect(screen.getByText('Bank A: 2026-11-05')).toBeInTheDocument()
  })

  it('shows the last 6 months from the address, and all of the days again without it', () => {
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date(2027, 4, 4, 12))
    showChart(SERIES, '/rate?period=6m')

    expect(screen.getByRole('button', { name: '6 mies.' })).toHaveAttribute('aria-pressed', 'true')
    expect(xAxis()).toMatchObject({ min: at('2026-11-04'), max: at('2026-11-05') })

    fireEvent.click(screen.getByRole('button', { name: 'Wszystko' }))

    expect(screen.getByRole('status', { name: 'address' })).toBeEmptyDOMElement()
    expect(xAxis()).toMatchObject({ min: at('2026-11-03'), max: at('2026-11-05') })
  })

  it('has no axis bounds when every line is hidden', () => {
    showChart([SERIES[1]!])

    fireEvent.click(screen.getByRole('button', { name: 'Bank B' }))

    expect(labels()).toEqual([])
    expect(xAxis()).toMatchObject({ min: undefined, max: undefined })
  })

  it('draws anew for new lines, and is gone with the page', () => {
    const { rerender, unmount } = showChart()
    const first = lastChart()

    rerender(chartAt([SERIES[1]!]))

    expect(first.destroy).toHaveBeenCalled()
    expect(lastChart().config.data.datasets).toHaveLength(1)

    unmount()

    expect(lastChart().destroy).toHaveBeenCalled()
  })
})
