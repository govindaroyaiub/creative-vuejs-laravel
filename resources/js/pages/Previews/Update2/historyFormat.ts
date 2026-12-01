/**
 * Turns Spatie activity rows into sentences for the History panel.
 *
 * Spatie stores every column of the model on each update, so the raw diff is
 * full of ids, paths and bookkeeping. Only fields listed in FIELDS are shown,
 * each with a label and a formatter; ids become names via the `lookups` the
 * activity endpoint sends with each page.
 */

export interface Lookups {
  users: Record<string, string>
  clients: Record<string, string>
  palettes: Record<string, string>
  bannerSizes: Record<string, string>
  videoSizes: Record<string, string>
}

export const emptyLookups = (): Lookups => ({ users: {}, clients: {}, palettes: {}, bannerSizes: {}, videoSizes: {} })

/** One shown change: either "Label: before → after" or a single sentence. */
export interface FieldChange {
  key: string
  label: string
  before?: string
  after?: string
  /** When set, shown instead of before → after (e.g. "New file uploaded"). */
  text?: string
}

type Ctx = { lookups: Lookups; subjectType: string | null }
type Field = {
  label: string
  /** Returns before/after strings, or a sentence, or null for "no visible change". */
  diff?: (before: any, after: any, ctx: Ctx) => Omit<FieldChange, 'key' | 'label'> | null
  format?: (v: any, ctx: Ctx) => string
}

const empty = (v: any) => v === null || v === undefined || v === ''
const onOff = (v: any) => (v === true || v === 1 || v === '1' ? 'On' : 'Off')
const yesNo = (v: any) => (v === true || v === 1 || v === '1' ? 'Yes' : 'No')
const name = (map: Record<string, string>, v: any, fallback: string) => (empty(v) ? 'None' : (map[String(v)] ?? `${fallback} #${v}`))

const fileChange = (what: string) => (before: any, after: any) => {
  if (empty(before) && !empty(after)) return { text: `${what} added` }
  if (!empty(before) && empty(after)) return { text: `${what} removed` }
  return { text: `${what} replaced` }
}

const FIELDS: Record<string, Field> = {
  name: { label: 'Name' },
  description: { label: 'Notes' },
  type: { label: 'Type', format: (v) => (empty(v) ? '—' : String(v).charAt(0).toUpperCase() + String(v).slice(1)) },
  client_id: { label: 'Client', format: (v, c) => name(c.lookups.clients, v, 'Client') },
  header_logo_id: { label: 'Header logo', format: (v, c) => name(c.lookups.clients, v, 'Client') },
  color_palette_id: { label: 'Theme', format: (v, c) => (empty(v) ? 'Client default' : name(c.lookups.palettes, v, 'Theme')) },
  team_members: {
    label: 'Team',
    diff: (before, after, c) => {
      const b = new Set(((before as any[]) ?? []).map(String))
      const a = new Set(((after as any[]) ?? []).map(String))
      const added = [...a].filter((x) => !b.has(x)).map((x) => name(c.lookups.users, x, 'User'))
      const removed = [...b].filter((x) => !a.has(x)).map((x) => name(c.lookups.users, x, 'User'))
      if (!added.length && !removed.length) return null
      return { text: [added.length && `added ${added.join(', ')}`, removed.length && `removed ${removed.join(', ')}`].filter(Boolean).join('; ') }
    },
  },
  requires_login: { label: 'Login required', format: yesNo },
  show_footer: { label: 'Footer', format: onOff },
  show_planetnine_logo: { label: 'Planet Nine logo', format: onOff },
  show_sidebar_logo: { label: 'Sidebar logo', format: onOff },
  show_tour_guide: { label: 'Intro tour', format: onOff },
  is_approved: { label: 'Approved', format: yesNo },
  approval_note: { label: 'Approval note' },
  is_delivered: { label: 'Delivered', format: yesNo },
  is_storyboard: { label: 'Storyboard', format: yesNo },
  size_id: {
    label: 'Size',
    format: (v, c) => name(c.subjectType?.endsWith('newVideo') ? c.lookups.videoSizes : c.lookups.bannerSizes, v, 'Size'),
  },
  position: { label: 'Order', format: (v) => (empty(v) ? '—' : `#${v}`) },
  placement: { label: 'Frame', format: (v) => (empty(v) ? 'Auto' : String(v).charAt(0).toUpperCase() + String(v).slice(1)) },
  codec: { label: 'Codec' },
  fps: { label: 'Frame rate' },
  aspect_ratio: { label: 'Aspect ratio' },
  path: { label: 'File', diff: fileChange('New file') },
  backup_path: { label: 'Backup image', diff: fileChange('Backup image') },
  companion_banner_path: { label: 'Companion banner', diff: fileChange('Companion banner') },
  // Everything else (ids, slug, timestamps, is_active, file_size, parents) is
  // bookkeeping: is_active in particular flips whenever a viewer clicks a round.
}

/** Deep, type-loose equality: [1] equals [1], 1 equals "1", null equals "". */
const same = (a: any, b: any): boolean => {
  if (empty(a) && empty(b)) return true
  if (typeof a === 'object' || typeof b === 'object') return JSON.stringify(a ?? null) === JSON.stringify(b ?? null)
  return String(a) === String(b)
}

const clip = (s: string) => (s.length > 60 ? s.slice(0, 60) + '…' : s)

export function fieldChanges(
  row: { description: string; subject_type: string | null; properties?: { attributes?: Record<string, any>; old?: Record<string, any> } | null },
  lookups: Lookups,
): FieldChange[] {
  if ((row.description || '').toLowerCase() !== 'updated') return []
  const before = row.properties?.old || {}
  const after = row.properties?.attributes || {}
  const ctx: Ctx = { lookups, subjectType: row.subject_type }
  const out: FieldChange[] = []

  for (const [key, field] of Object.entries(FIELDS)) {
    if (!(key in after)) continue
    const b = (before as any)[key]
    const a = (after as any)[key]
    if (same(b, a)) continue
    if (field.diff) {
      const d = field.diff(b, a, ctx)
      if (d) out.push({ key, label: field.label, ...d })
      continue
    }
    const fmt = field.format ?? ((v: any) => (empty(v) ? '—' : String(v)))
    out.push({ key, label: field.label, before: clip(fmt(b, ctx)), after: clip(fmt(a, ctx)) })
  }
  return out
}

/** An "updated" row whose only changes are bookkeeping: hide it. */
export const isNoise = (row: Parameters<typeof fieldChanges>[0], lookups: Lookups) =>
  (row.description || '').toLowerCase() === 'updated' && fieldChanges(row, lookups).length === 0

/** The editor's own words: a feedback is a "Round", a feedback set a "Version", a version a "Set". */
export const SUBJECT_LABELS: Record<string, string> = {
  'App\\Models\\newPreview': 'Preview',
  'App\\Models\\newCategory': 'Project',
  'App\\Models\\newFeedback': 'Round',
  'App\\Models\\newFeedbackSet': 'Version',
  'App\\Models\\newVersion': 'Set',
  'App\\Models\\newBanner': 'Banner',
  'App\\Models\\newVideo': 'Video',
  'App\\Models\\newSocial': 'Social',
  'App\\Models\\newGif': 'GIF',
}
