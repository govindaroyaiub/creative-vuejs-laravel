/**
 * State for the review viewer (/previews/review/{slug}): comments on each
 * creative, their replies and resolutions, saved on the server
 * (App\Http\Controllers\ReviewController). Approval is per round, not per
 * creative (see RoundApproval.vue).
 *
 * "Lineage" is the prototype's stand-in for the real creative-history link: a
 * creative in Round 2 is treated as the next version of the Round 1 creative
 * that sits in the same Version / Set position with the same size. In the real
 * build the uploader confirms this match on the update page.
 */
import { computed, reactive } from 'vue'
import axios from 'axios'

export type CreativeType = 'banner' | 'gif' | 'video' | 'social'
export type Viewer = 'client' | 'team'

export interface Author {
  name: string
  kind: Viewer
  guest?: boolean
}

export interface DemoComment {
  id: string
  assetKey: string
  lineageKey: string
  roundId: number
  roundName: string
  parentId: string | null
  author: Author
  body: string
  createdAt: number
  timecode?: number | null
  resolved?: { by: string; at: number } | null
}

export interface LineageEntry {
  roundId: number
  roundName: string
  roundIndex: number
  asset: any
  assetKey: string
  setName: string
  versionName: string
  sIdx: number
  vIdx: number
}

/** One creative in the round currently open, in page order. */
export interface RoundItem extends LineageEntry {
  lineageKey: string
}

interface ServerComment {
  id: number
  feedback_id: number
  asset_type: string
  asset_id: number
  parent_id: number | null
  body: string
  timecode: number | null
  created_at: string
  author: Author
  resolved: { by: string; at: string } | null
}

export const assetKeyOf = (type: string, asset: any) => `${type}:${asset?.id}`

export const sizeOf = (asset: any): { w: number; h: number } | null => {
  const w = Number(asset?.size?.width ?? asset?.width)
  const h = Number(asset?.size?.height ?? asset?.height)
  return w && h ? { w, h } : null
}

export const sizeLabel = (asset: any) => {
  const s = sizeOf(asset)
  return s ? `${s.w}×${s.h}` : 'Image'
}

const named = (v: any) => String(v ?? '').trim()

export function createReviewDemo(opts: {
  previewId: number | string
  history: Record<string, any[]>
  categories: any[]
}) {
  /** Round names by id, for comments written on other rounds. */
  const roundNames = new Map<number, string>()

  // ---- Lineage ------------------------------------------------------------
  const typeOfCategory: Record<string, CreativeType> = {}
  for (const c of opts.categories || []) typeOfCategory[c.id] = c.type

  const lineageOfAsset = new Map<string, string>()
  const lineages = new Map<string, LineageEntry[]>()
  /** Every creative of every round, per project: catId -> [round entries]. */
  const roundsByCat = new Map<string, { roundId: number; entries: LineageEntry[] }[]>()
  const catOfAsset = new Map<string, string>()

  for (const [catId, rounds] of Object.entries(opts.history || {})) {
    const type = typeOfCategory[catId]
    if (!type) continue
    const catRounds: { roundId: number; entries: LineageEntry[] }[] = []
    roundsByCat.set(catId, catRounds)
    ;(rounds || []).forEach((round: any, rIdx: number) => {
      const roundEntries: LineageEntry[] = []
      roundNames.set(round.id, named(round.name) || `Round ${rIdx + 1}`)
      catRounds.push({ roundId: round.id, entries: roundEntries })
      ;(round.sets || []).forEach((set: any, sIdx: number) => {
        ;(set.versions || []).forEach((version: any, vIdx: number) => {
          const seen: Record<string, number> = {}
          ;(version.assets || []).forEach((asset: any) => {
            const size = sizeLabel(asset)
            const n = (seen[size] = (seen[size] ?? -1) + 1)
            const lineageKey = `${catId}|${sIdx}|${vIdx}|${size}|${n}`
            const assetKey = assetKeyOf(type, asset)
            lineageOfAsset.set(assetKey, lineageKey)
            catOfAsset.set(assetKey, catId)
            const entry: LineageEntry = {
              roundId: round.id,
              roundName: named(round.name) || `Round ${rIdx + 1}`,
              roundIndex: rIdx,
              asset,
              assetKey,
              setName: named(set.name),
              versionName: named(version.name),
              sIdx,
              vIdx,
            }
            roundEntries.push(entry)
            const list = lineages.get(lineageKey) ?? []
            list.push(entry)
            lineages.set(lineageKey, list)
          })
        })
      })
    })
  }

  const lineageKeyOf = (assetKey: string) => lineageOfAsset.get(assetKey) ?? assetKey
  /**
   * The same creative in every round of its project, oldest first, one entry
   * per round. A round counts when it has the creative in the same Version /
   * Set position and size; failing that (the round was reorganised), the first
   * creative of the same size in that round. Rounds with no such size are
   * skipped. This is what review mode's history and compare use.
   */
  const lineageOf = (assetKey: string): LineageEntry[] => {
    const exact = lineages.get(lineageKeyOf(assetKey)) ?? []
    const catId = catOfAsset.get(assetKey)
    const rounds = catId ? roundsByCat.get(catId) : undefined
    if (!rounds) return exact
    const self = exact.find((e) => e.assetKey === assetKey)
    const size = self ? sizeLabel(self.asset) : null
    const out: LineageEntry[] = []
    for (const r of rounds) {
      const hit =
        exact.find((e) => e.roundId === r.roundId) ??
        (size ? r.entries.find((e) => sizeLabel(e.asset) === size) : undefined)
      if (hit) out.push(hit)
    }
    return out
  }

  // ---- Comments (server) ---------------------------------------------------
  const state = reactive<{ comments: DemoComment[]; loaded: boolean; error: string }>({ comments: [], loaded: false, error: '' })

  const fromServer = (c: ServerComment): DemoComment => {
    const assetKey = `${c.asset_type}:${c.asset_id}`
    return {
      id: String(c.id),
      assetKey,
      lineageKey: lineageKeyOf(assetKey),
      roundId: c.feedback_id,
      roundName: roundNames.get(c.feedback_id) ?? 'Round',
      parentId: c.parent_id ? String(c.parent_id) : null,
      author: c.author,
      body: c.body,
      createdAt: Date.parse(c.created_at),
      timecode: c.timecode,
      resolved: c.resolved ? { by: c.resolved.by, at: Date.parse(c.resolved.at) } : null,
    }
  }

  const load = async () => {
    try {
      const { data } = await axios.get<ServerComment[]>(`/previews/${opts.previewId}/comments`)
      state.comments = data.map(fromServer)
      state.error = ''
    } catch {
      state.error = 'Comments could not be loaded.'
    } finally {
      state.loaded = true
    }
  }
  if (typeof window !== 'undefined') load()

  const upsert = (c: DemoComment) => {
    const i = state.comments.findIndex((x) => x.id === c.id)
    if (i >= 0) state.comments.splice(i, 1, c)
    else state.comments.push(c)
  }

  // ---- Queries ------------------------------------------------------------
  /** Every round of this creative's project with all its creatives, oldest first. */
  const roundsOf = (assetKey: string) => {
    const catId = catOfAsset.get(assetKey)
    const rounds = catId ? roundsByCat.get(catId) ?? [] : []
    return rounds.map((r) => ({
      roundId: r.roundId,
      roundName: r.entries[0]?.roundName ?? 'Round',
      entries: r.entries,
    }))
  }

  /** Threads on this creative in any of its rounds (same match as lineageOf). */
  const threadsFor = (assetKey: string) => {
    const keys = new Set([assetKey, ...lineageOf(assetKey).map((e) => e.assetKey)])
    const all = state.comments.filter((c) => keys.has(c.assetKey))
    return all
      .filter((c) => !c.parentId)
      .sort((a, b) => a.createdAt - b.createdAt)
      .map((root) => ({
        root,
        replies: all.filter((c) => c.parentId === root.id).sort((a, b) => a.createdAt - b.createdAt),
      }))
  }

  const countFor = (assetKey: string) => {
    const threads = threadsFor(assetKey)
    return {
      total: threads.length,
      open: threads.filter((t) => !t.root.resolved).length,
    }
  }

  // ---- Mutations ----------------------------------------------------------
  /** Post a comment or a reply. The caller makes sure the viewer is identified. */
  const addComment = async (input: {
    entry: LineageEntry
    body: string
    parentId?: string | null
    timecode?: number | null
  }) => {
    const body = input.body.trim()
    if (!body) return
    const [type, id] = input.entry.assetKey.split(':')
    const { data } = await axios.post<ServerComment>(`/previews/${opts.previewId}/comments`, {
      feedback_id: input.entry.roundId,
      asset_type: type,
      asset_id: Number(id),
      parent_id: input.parentId ? Number(input.parentId) : null,
      body,
      timecode: input.timecode ?? null,
    })
    upsert(fromServer(data))
  }

  /** Team only (the server checks). */
  const toggleResolved = async (commentId: string) => {
    const c = state.comments.find((x) => x.id === commentId)
    if (!c) return
    const { data } = await axios.post<ServerComment>(`/comments/${commentId}/${c.resolved ? 'reopen' : 'resolve'}`)
    upsert(fromServer(data))
  }

  // ---- The round on screen + review mode ----------------------------------
  const view = reactive<{
    round: RoundItem[]
    roundName: string
    type: string
    reviewing: string | null
    /** The creative whose comments are open inline under it (one at a time). */
    inline: string | null
  }>({ round: [], roundName: '', type: 'banner', reviewing: null, inline: null })

  /** Called by the creative footers so the demo knows which round is showing. */
  const trackRound = (ctx: any, type: string) => {
    const items: RoundItem[] = []
    ;(ctx.feedbackSets || []).forEach((set: any, sIdx: number) => {
      ;(set.versions || []).forEach((version: any, vIdx: number) => {
        ;(version.assets || []).forEach((asset: any) => {
          const assetKey = assetKeyOf(type, asset)
          items.push({
            roundId: ctx.feedback?.id,
            roundName: named(ctx.feedback?.name) || 'This round',
            roundIndex: 0,
            asset,
            assetKey,
            setName: named(set.name),
            versionName: named(version.name),
            sIdx,
            vIdx,
            lineageKey: lineageKeyOf(assetKey),
          })
        })
      })
    })
    const sig = items.map((i) => i.assetKey).join()
    if (sig !== view.round.map((i) => i.assetKey).join()) {
      view.round = items
      view.roundName = named(ctx.feedback?.name)
      view.type = type
    }
  }

  /** The round on screen: its id, creatives and open comment threads. */
  const roundSummary = computed(() => {
    const total = view.round.length
    const open = view.round.reduce((n, i) => n + threadsFor(i.assetKey).filter((t) => !t.root.resolved && t.root.roundId === i.roundId).length, 0)
    return { roundId: view.round[0]?.roundId ?? null, roundName: view.roundName, total, open }
  })

  const openReview = (assetKey: string) => {
    view.reviewing = assetKey
  }
  const closeReview = () => {
    view.reviewing = null
  }

  return {
    state,
    view,
    lineageOf,
    lineageKeyOf,
    roundsOf,
    threadsFor,
    countFor,
    addComment,
    toggleResolved,
    trackRound,
    roundSummary,
    openReview,
    closeReview,
    reload: load,
  }
}

export type ReviewDemo = ReturnType<typeof createReviewDemo>
