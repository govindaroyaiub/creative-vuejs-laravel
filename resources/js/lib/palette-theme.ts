/**
 * Turns a theme (two accents, optional background / text overrides) into the
 * full set of interface colours for light and dark mode, and checks contrast.
 *
 * Rules:
 *  - Accent / Accent 2 colour only the interface (round tabs, buttons, chips).
 *  - Background, cards and text are worked out from the accents, unless the
 *    theme overrides background / text.
 *  - The stage behind creatives is always neutral: themes never tint the
 *    client's work.
 *  - Accents are nudged lighter / darker only as far as needed to stay
 *    readable (3:1) on their background.
 */

export interface PaletteInput {
  primary: string
  secondary?: string | null
  background?: string | null
  text?: string | null
}

export interface ThemeTokens {
  bg: string
  surface: string
  text: string
  muted: string
  line: string
  stage: string
  accent: string
  accent2: string
  onAccent: string
  /** Accent 2 dark / light enough to be used as text on the background. */
  accent2Text: string
}

export interface DerivedTheme {
  light: ThemeTokens
  dark: ThemeTokens
}

export const NEUTRAL_STAGE = { light: '#f1f1f1', dark: '#1b1b1d' }

const isHex = (v: unknown): v is string => typeof v === 'string' && /^#[0-9a-fA-F]{6}$/.test(v)

const rgb = (h: string) => [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16))
const hex = (c: number[]) =>
  '#' + c.map((v) => Math.round(Math.max(0, Math.min(255, v))).toString(16).padStart(2, '0')).join('')

/** Linear blend: t = 0 gives a, t = 1 gives b. */
export const mix = (a: string, b: string, t: number) => {
  const x = rgb(a)
  const y = rgb(b)
  return hex(x.map((v, i) => v * (1 - t) + y[i] * t))
}

/** WCAG relative luminance. */
export const luminance = (h: string) => {
  const [r, g, b] = rgb(h).map((v) => {
    const c = v / 255
    return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4
  })
  return 0.2126 * r + 0.7152 * g + 0.0722 * b
}

/** WCAG contrast ratio, 1 to 21. */
export const contrast = (a: string, b: string) => {
  const A = luminance(a)
  const B = luminance(b)
  return (Math.max(A, B) + 0.05) / (Math.min(A, B) + 0.05)
}

/** Move a colour toward `to` until it reaches `min` contrast on `bg`. */
const ensure = (c: string, bg: string, min: number, to: string) => {
  let t = 0
  let out = c
  while (contrast(out, bg) < min && t < 1) {
    t += 0.05
    out = mix(c, to, t)
  }
  return out
}

const onColor = (c: string) => (contrast(c, '#ffffff') >= contrast(c, '#111111') ? '#ffffff' : '#111111')

export function deriveTheme(p: PaletteInput): DerivedTheme {
  const a1 = isHex(p.primary) ? p.primary : '#4f46e5'
  const a2 = isHex(p.secondary) ? p.secondary : a1

  // Light: a whisper of the accent in the background, near-black text with a hint of it.
  const lBg = isHex(p.background) ? p.background : mix(a1, '#ffffff', 0.955)
  const lText = isHex(p.text) ? p.text : mix(a1, '#121214', 0.9)
  const light: ThemeTokens = {
    bg: lBg,
    surface: mix(lBg, '#ffffff', 0.7),
    text: lText,
    muted: mix(lText, lBg, 0.42),
    line: 'rgb(0 0 0 / 0.09)',
    stage: NEUTRAL_STAGE.light,
    accent: ensure(a1, lBg, 3, '#000000'),
    accent2: ensure(a2, lBg, 3, '#000000'),
    onAccent: '',
    accent2Text: '',
  }

  // Dark: deep background tinted by the accent, soft off-white text.
  const dBg = mix(a1, '#0b0b0e', 0.9)
  const dText = mix(a1, '#f4f4f6', 0.9)
  const dark: ThemeTokens = {
    bg: dBg,
    surface: mix(a1, '#18181c', 0.86),
    text: dText,
    muted: mix(dText, dBg, 0.4),
    line: 'rgb(255 255 255 / 0.09)',
    stage: NEUTRAL_STAGE.dark,
    accent: ensure(a1, dBg, 3, '#ffffff'),
    accent2: ensure(a2, dBg, 3, '#ffffff'),
    onAccent: '',
    accent2Text: '',
  }

  for (const [t, toward] of [[light, '#000000'], [dark, '#ffffff']] as const) {
    t.onAccent = onColor(t.accent)
    t.accent2Text = ensure(t.accent2, t.bg, 4.5, toward)
  }
  return { light, dark }
}

/** The four readability checks shown on the palettes page. */
export function themeChecks(t: DerivedTheme) {
  return [
    { label: 'Text · light', ratio: contrast(t.light.text, t.light.bg), min: 4.5 },
    { label: 'Text · dark', ratio: contrast(t.dark.text, t.dark.bg), min: 4.5 },
    { label: 'Accent · light', ratio: contrast(t.light.accent, t.light.bg), min: 3 },
    { label: 'Accent · dark', ratio: contrast(t.dark.accent, t.dark.bg), min: 3 },
  ].map((c) => ({ ...c, ok: c.ratio >= c.min }))
}

/** CSS custom properties for a theme, ready for :style. */
export const themeVars = (t: ThemeTokens, prefix = '--t-') => ({
  [`${prefix}bg`]: t.bg,
  [`${prefix}surface`]: t.surface,
  [`${prefix}text`]: t.text,
  [`${prefix}muted`]: t.muted,
  [`${prefix}line`]: t.line,
  [`${prefix}stage`]: t.stage,
  [`${prefix}accent`]: t.accent,
  [`${prefix}accent2`]: t.accent2,
  [`${prefix}on-accent`]: t.onAccent,
  [`${prefix}accent2-text`]: t.accent2Text,
})
