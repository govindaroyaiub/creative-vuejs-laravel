/**
 * Sanzo Wada, "A Dictionary of Color Combinations" (Haishoku Soukan, 1933):
 * 159 colours, 348 combinations of 2-4 colours. Data in resources/js/data/wada.json.
 */
import data from '@/data/wada.json'

export interface WadaColor {
  id: number
  name: string
  hex: string
  rgb: number[]
  cmyk: number[]
  /** CIELAB lightness and a/b, for picking accents. */
  l: number
  a: number
  b: number
}

export interface WadaCombination {
  no: number
  colors: WadaColor[]
}

export const WADA_SOURCE: string = data.source
export const wadaColors: WadaColor[] = data.colors as WadaColor[]
export const wadaCombinations: WadaCombination[] = data.combinations.map((c) => ({
  no: c.no,
  colors: c.colors.map((i) => wadaColors[i]),
}))

export const findCombination = (no: number) => wadaCombinations.find((c) => c.no === no) ?? null

const chroma = (c: WadaColor) => Math.hypot(c.a, c.b)
const hue = (c: WadaColor) => ((Math.atan2(c.b, c.a) * 180) / Math.PI + 360) % 360

/**
 * The two colours of a combination that work best as interface accents: the
 * most vivid mid-light colour, then the most vivid one of a different hue.
 * Falls back to the combination's own order.
 */
export function pickAccents(combo: WadaCombination): [string, string] {
  const usable = combo.colors.filter((c) => c.l >= 25 && c.l <= 75).sort((x, y) => chroma(y) - chroma(x))
  const first = usable[0] ?? combo.colors[0]
  const second =
    usable.find((c) => c !== first && Math.abs(hue(c) - hue(first)) % 360 > 25) ??
    combo.colors.find((c) => c !== first) ??
    first
  return [first.hex, second.hex]
}

/** A readable default name: "Carmine & Black". */
export const comboName = (combo: WadaCombination, accents?: [string, string]) => {
  const [a1, a2] = accents ?? pickAccents(combo)
  const n1 = combo.colors.find((c) => c.hex === a1)?.name ?? combo.colors[0].name
  const n2 = combo.colors.find((c) => c.hex === a2)?.name
  return n2 && n2 !== n1 ? `${n1} & ${n2}` : n1
}
