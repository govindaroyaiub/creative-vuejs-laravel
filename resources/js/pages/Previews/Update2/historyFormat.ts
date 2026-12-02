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

// ---------------------------------------------------------------------------
// One plain sentence per history entry
// ---------------------------------------------------------------------------

/** "banner", "the round", … as used in a sentence. */
const NOUN: Record<string, string> = {
  'App\\Models\\newPreview': 'the preview',
  'App\\Models\\newCategory': 'the project',
  'App\\Models\\newFeedback': 'the round',
  'App\\Models\\newFeedbackSet': 'the version',
  'App\\Models\\newVersion': 'the set',
  'App\\Models\\newBanner': 'banner',
  'App\\Models\\newVideo': 'video',
  'App\\Models\\newSocial': 'social post',
  'App\\Models\\newGif': 'GIF',
}

const quote = (s: string) => `“${s}”`
const clipQuote = (s: string, n = 90) => quote(s.length > n ? s.slice(0, n).trimEnd() + '…' : s)

/** "the round “ROUND 1”", "banner 300x250", "an unnamed set". */
function subjectOf(row: any): string {
  const noun = NOUN[row.subject_type] ?? 'an item'
  const attrs = row.properties?.attributes || row.properties?.old || {}
  const name = String(attrs.name ?? '').trim()
  if (row.subject_type === 'App\\Models\\newPreview') return 'the preview'
  if (!name) return noun.startsWith('the ') ? `an unnamed ${noun.slice(4)}` : `a ${noun}`
  return noun.startsWith('the ') ? `${noun} ${quote(name)}` : `${noun} ${name}`
}

/** One clause per visible field change, e.g. "renamed it to “Retail”". */
function clauseFor(c: FieldChange): string {
  switch (c.key) {
    case 'name': return `renamed it from ${quote(c.before ?? '')} to ${quote(c.after ?? '')}`
    case 'description': return 'changed its notes'
    case 'path': return c.text?.includes('added') ? 'uploaded its file' : 'replaced its file'
    case 'backup_path': return c.text?.toLowerCase().includes('removed') ? 'removed its backup image' : 'uploaded its backup image'
    case 'companion_banner_path': return c.text?.toLowerCase().includes('removed') ? 'removed its companion banner' : 'uploaded its companion banner'
    case 'position': return 'moved it'
    case 'size_id': return `changed its size to ${c.after}`
    case 'placement': return `set its frame to ${c.after}`
    case 'team_members': return `changed the team (${c.text})`
    case 'client_id': return `changed the client to ${c.after}`
    case 'header_logo_id': return `changed the header logo to ${c.after}`
    case 'color_palette_id': return `changed the theme to ${c.after}`
    case 'requires_login': return c.after === 'Yes' ? 'made it login-only' : 'made it public'
    case 'is_storyboard': return c.after === 'Yes' ? 'marked it as the storyboard' : 'unmarked it as the storyboard'
    case 'is_approved': return c.after === 'Yes' ? 'marked it approved' : 'removed its approval'
    case 'is_delivered': return c.after === 'Yes' ? 'marked it delivered' : 'removed its delivery'
    case 'type': return `changed its type to ${c.after}`
    default: {
      // show_footer, show_tour_guide, …: "turned the footer on"
      if (c.before !== undefined && (c.after === 'On' || c.after === 'Off')) return `turned the ${c.label.toLowerCase()} ${c.after.toLowerCase()}`
      return `changed its ${c.label.toLowerCase()} to ${c.after ?? '—'}`
    }
  }
}

/** "a, b and c" */
const listOf = (parts: string[]) => (parts.length <= 1 ? parts.join('') : `${parts.slice(0, -1).join(', ')} and ${parts[parts.length - 1]}`)

const ROUND_VERBS: Record<string, string> = {
  approved: 'approved',
  marked_approved: 'marked as approved',
  withdrawn: 'withdrew the approval of',
  issue_reported: 'reported an issue with',
  delivered: 'delivered',
  delivery_withdrawn: 'withdrew the delivery of',
}

/**
 * The whole entry as one sentence (no full stop), e.g.
 *  "Govinda renamed the round “Round 1”: renamed it from … to …"
 *  "Sarah (talpa.nl) approved Round 2: “Looks great”"
 * Returns '' for an edit with nothing worth saying.
 */
export function sentenceOf(row: any, lookups: Lookups): string {
  const who = row.actor ?? row.causer?.name ?? 'Someone'

  if (row.kind === 'round') {
    const verb = ROUND_VERBS[row.event] ?? row.event
    const note = row.note ? `: ${clipQuote(row.note)}` : ''
    if (row.event === 'marked_approved') return `${who} marked ${row.round} as approved${note}`
    return `${who} ${verb} ${row.round}${note}`
  }

  if (row.kind === 'comment') {
    return `${who} ${row.reply ? 'replied on' : 'commented on'} ${row.creative} in ${row.round}: ${clipQuote(row.body)}`
  }

  const d = (row.description || '').toLowerCase()
  const subject = subjectOf(row)
  if (d === 'created') return `${who} added ${subject}`
  if (d === 'deleted') return `${who} deleted ${subject}`

  const changes = fieldChanges(row, lookups)
  if (!changes.length) return ''
  // A rename alone reads best as "renamed X to Y".
  if (changes.length === 1 && changes[0]!.key === 'name') {
    const noun = NOUN[row.subject_type] ?? 'an item'
    return `${who} renamed ${noun} ${quote(changes[0]!.before ?? '')} to ${quote(changes[0]!.after ?? '')}`
  }
  return `${who} updated ${subject}: ${listOf(changes.map(clauseFor))}`
}
