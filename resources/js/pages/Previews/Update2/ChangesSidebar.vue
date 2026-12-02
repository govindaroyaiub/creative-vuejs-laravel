<script setup lang="ts">
import { computed, inject, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { X, Pencil, Trash2, RefreshCw, Loader2, ChevronRight, ChevronDown, Plus, MessageSquare, CheckCircle2, PackageCheck, AlertTriangle, Undo2 } from 'lucide-vue-next'
import dayjs from 'dayjs'
import relativeTime from 'dayjs/plugin/relativeTime'
dayjs.extend(relativeTime)
import type { PreviewTree } from './usePreviewTree'
import { emptyLookups, isNoise, sentenceOf, type Lookups } from './historyFormat'

const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ (e: 'close'): void }>()

const tree = inject<PreviewTree>('tree')!

interface ActivityRow {
  id: number
  log_name: string | null
  description: string  // 'created' | 'updated' | 'deleted' (Spatie defaults)
  subject_type: string | null
  subject_id: number | null
  causer_id: number | null
  causer?: { id: number; name: string } | null
  properties?: { attributes?: Record<string, any>; old?: Record<string, any> } | null
  batch_uuid: string | null
  created_at: string
}

interface PageMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
}

const rows = ref<ActivityRow[]>([])
const meta = ref<PageMeta | null>(null)
const loading = ref(false)
const error = ref<string | null>(null)
const page = ref(1)
/** Names for the ids in the loaded rows; merged as pages load. */
const lookups = ref<Lookups>(emptyLookups())

const previewId = computed<number | null>(() => {
  const id = (tree.preview as any)?.id
  return typeof id === 'number' ? id : null
})

async function fetchPage(p: number, append = false) {
  if (!previewId.value) return
  loading.value = true
  error.value = null
  try {
    const res = await fetch(`/previews/${previewId.value}/activity?page=${p}&per_page=25`, {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
    })
    if (!res.ok) throw new Error(`HTTP ${res.status}`)
    const data = await res.json()
    const next: ActivityRow[] = data.data || []
    rows.value = append ? rows.value.concat(next) : next
    const l: Partial<Lookups> = data.lookups || {}
    const base = append ? lookups.value : emptyLookups()
    lookups.value = {
      users: { ...base.users, ...(l.users || {}) },
      clients: { ...base.clients, ...(l.clients || {}) },
      palettes: { ...base.palettes, ...(l.palettes || {}) },
      bannerSizes: { ...base.bannerSizes, ...(l.bannerSizes || {}) },
      videoSizes: { ...base.videoSizes, ...(l.videoSizes || {}) },
    }
    meta.value = {
      current_page: data.current_page,
      last_page: data.last_page,
      per_page: data.per_page,
      total: data.total,
    }
  } catch (e: any) {
    error.value = e?.message || 'Failed to load history'
  } finally {
    loading.value = false
  }
}

function refresh() {
  page.value = 1
  fetchPage(1, false)
}

function loadMore() {
  if (!meta.value || meta.value.current_page >= meta.value.last_page) return
  page.value = meta.value.current_page + 1
  fetchPage(page.value, true)
}

// Fetch when the sidebar opens; reset state when it closes.
watch(() => props.open, (isOpen) => {
  if (isOpen) refresh()
})

// Esc closes, like the click outside.
const onKey = (e: KeyboardEvent) => {
  if (e.key === 'Escape' && props.open) emit('close')
}
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))

// ---------------------------------------------------------------------
// Display helpers
// ---------------------------------------------------------------------


/** The entry as one plain sentence (historyFormat.sentenceOf). */
const sentence = (row: ActivityRow) => sentenceOf(row, lookups.value)

/** Icon + colour by what happened. */
const look = (row: ActivityRow) => {
  if ((row as any).kind === 'comment') return { icon: MessageSquare, tone: 'text-sky-600 dark:text-sky-400' }
  if ((row as any).kind === 'round') {
    const e = (row as any).event
    if (e === 'delivered') return { icon: PackageCheck, tone: 'text-emerald-600 dark:text-emerald-400' }
    if (e === 'approved' || e === 'marked_approved') return { icon: CheckCircle2, tone: 'text-emerald-600 dark:text-emerald-400' }
    if (e === 'issue_reported' || e === 'delivery_withdrawn') return { icon: AlertTriangle, tone: 'text-rose-600 dark:text-rose-400' }
    return { icon: Undo2, tone: 'text-amber-600 dark:text-amber-400' }
  }
  const d = (row.description || '').toLowerCase()
  if (d === 'created') return { icon: Plus, tone: 'text-emerald-600 dark:text-emerald-400' }
  if (d === 'deleted') return { icon: Trash2, tone: 'text-rose-600 dark:text-rose-400' }
  return { icon: Pencil, tone: 'text-[var(--p2-text-muted)]' }
}

// Group consecutive rows that share a batch_uuid into one collapsible event.
// Order is preserved; rows without a batch are shown standalone.
interface Group {
  key: string
  batchUuid: string | null
  rows: ActivityRow[]
  causerName: string
  createdAt: string
}

const groups = computed<Group[]>(() => {
  const out: Group[] = []
  let current: Group | null = null
  for (const r of rows.value) {
    // "Updated" rows that only touched bookkeeping (timestamps, is_active…).
    if (isNoise(r, lookups.value) || !sentenceOf(r, lookups.value)) continue
    const causer = (r as any).actor || r.causer?.name || 'System'
    if (r.batch_uuid && current && current.batchUuid === r.batch_uuid) {
      current.rows.push(r)
      continue
    }
    current = {
      key: r.batch_uuid ? `b-${r.batch_uuid}` : `r-${r.id}`,
      batchUuid: r.batch_uuid,
      rows: [r],
      causerName: causer,
      createdAt: r.created_at,
    }
    out.push(current)
  }
  return out
})

const expandedGroups = ref<Set<string>>(new Set())
function toggleGroup(key: string) {
  const next = new Set(expandedGroups.value)
  next.has(key) ? next.delete(key) : next.add(key)
  expandedGroups.value = next
}

// A group always has at least one row (we push the first row when creating
// the group), so this is safe — but TS can't narrow that on indexed access.
const firstRow = (g: Group): ActivityRow => g.rows[0]!

const NODE_BY_TYPE: Record<string, { kind: 'category' | 'feedback' | 'set' | 'version' | 'asset'; assetType?: 'banner' | 'video' | 'social' | 'gif' }> = {
  'App\\Models\\newCategory': { kind: 'category' },
  'App\\Models\\newFeedback': { kind: 'feedback' },
  'App\\Models\\newFeedbackSet': { kind: 'set' },
  'App\\Models\\newVersion': { kind: 'version' },
  'App\\Models\\newBanner': { kind: 'asset', assetType: 'banner' },
  'App\\Models\\newVideo': { kind: 'asset', assetType: 'video' },
  'App\\Models\\newSocial': { kind: 'asset', assetType: 'social' },
  'App\\Models\\newGif': { kind: 'asset', assetType: 'gif' },
}

// Best-effort jump to the still-existing tree node when a row is clicked.
function onRowClick(row: ActivityRow) {
  if (!row.subject_id) return
  // Comments and round decisions: open the round.
  if ((row as any).kind === 'comment' || (row as any).kind === 'round') {
    const sel: any = { kind: 'feedback', id: row.subject_id }
    if (tree.findPath(sel).category) {
      tree.select(sel)
      tree.expandPathTo(sel)
    }
    return
  }
  if ((row.description || '').toLowerCase() === 'deleted') return
  const node = row.subject_type ? NODE_BY_TYPE[row.subject_type] : undefined
  if (!node) return
  const sel: any = { kind: node.kind, id: row.subject_id }
  if (node.assetType) sel.assetType = node.assetType
  // Verify the node is still in the live tree before selecting.
  if (tree.findPath(sel).category) {
    tree.select(sel)
    tree.expandPathTo(sel)
  }
}

const relTime = (iso: string) => {
  try { return dayjs(iso).fromNow() } catch { return iso }
}
</script>

<template>
  <!-- Click outside closes: an invisible layer under the panel catches it. -->
  <div v-if="open" class="fixed inset-0 z-30" aria-hidden="true" @click="emit('close')" />
  <Transition name="slide">
    <aside v-if="open"
      class="fixed top-0 right-0 z-40 flex h-full w-[24rem] flex-col border-l shadow-2xl"
      :style="{ borderColor: 'var(--p2-hairline)', background: 'var(--p2-surface)' }">
      <!-- Header -->
      <div class="flex items-center justify-between gap-2 border-b px-3 py-3"
        :style="{ borderColor: 'var(--p2-hairline)' }">
        <div class="flex items-center gap-2 min-w-0">
          <div>
            <p class="p2-label">Everything that happened</p>
            <h2 class="mt-0.5 text-sm font-semibold tracking-tight text-[var(--p2-text)]">History</h2>
          </div>
          <span v-if="meta"
            class="p2-mono inline-flex items-center px-1.5 py-0.5 rounded-full text-[10px] tabular-nums text-[var(--p2-text-muted)]"
            :style="{ background: 'var(--p2-accent-soft)' }">
            {{ meta.total }}
          </span>
        </div>
        <div class="flex items-center gap-1">
          <button type="button" @click="refresh" :disabled="loading"
            class="grid h-8 w-8 place-items-center rounded-full text-[var(--p2-text-muted)] transition-colors duration-300 ease-p2-expo hover:text-[var(--p2-accent)] disabled:opacity-50"
            title="Refresh">
            <RefreshCw class="w-4 h-4" :class="loading ? 'animate-spin' : ''" :stroke-width="1.5" />
          </button>
          <button type="button" @click="emit('close')"
            class="grid h-8 w-8 place-items-center rounded-full text-[var(--p2-text-muted)] transition-colors duration-300 ease-p2-expo hover:text-[var(--p2-text)]"
            aria-label="Close">
            <X class="w-4 h-4" :stroke-width="1.5" />
          </button>
        </div>
      </div>

      <!-- States -->
      <div v-if="loading && rows.length === 0" class="flex-1 flex items-center justify-center px-6 text-center">
        <div class="flex items-center gap-2 text-sm text-[var(--p2-text-muted)]">
          <Loader2 class="w-4 h-4 animate-spin" :style="{ color: 'var(--p2-accent)' }" />
          Loading…
        </div>
      </div>
      <div v-else-if="error" class="flex-1 flex items-center justify-center px-6 text-center">
        <div>
          <p class="text-sm text-rose-500">{{ error }}</p>
          <button type="button" @click="refresh"
            class="mt-2 inline-flex h-8 items-center gap-1.5 rounded-full border px-3 text-xs font-medium text-[var(--p2-text-muted)] transition-colors duration-300 ease-p2-expo hover:text-[var(--p2-accent)]"
            :style="{ borderColor: 'var(--p2-border)' }">
            Try again
          </button>
        </div>
      </div>
      <div v-else-if="rows.length === 0" class="flex-1 flex items-center justify-center px-6 text-center">
        <div>
          <p class="text-sm font-medium text-[var(--p2-text)]">No history yet</p>
          <p class="mt-1 text-xs text-[var(--p2-text-muted)]">Edits, comments and approvals will appear here.</p>
        </div>
      </div>

      <!-- List -->
      <div v-else class="flex-1 overflow-y-auto">
        <ul class="divide-y" :style="{ borderColor: 'var(--p2-hairline)' }">
          <li v-for="g in groups" :key="g.key" class="px-3 py-2.5">
            <!-- A save with several edits: one line, opens into a sentence per edit -->
            <button v-if="g.rows.length > 1" type="button" @click="toggleGroup(g.key)"
              class="-mx-3 flex w-[calc(100%+1.5rem)] items-start gap-2.5 rounded px-3 py-1 text-left transition-colors duration-200 ease-p2-expo hover:bg-[var(--p2-accent-soft)]">
              <Pencil class="mt-0.5 h-3.5 w-3.5 shrink-0 text-[var(--p2-text-muted)]" :stroke-width="2" />
              <div class="min-w-0 flex-1">
                <p class="text-sm text-[var(--p2-text)]">{{ g.causerName }} saved {{ g.rows.length }} changes.</p>
                <p class="text-[11px] text-[var(--p2-text-subtle)]" :title="g.createdAt">{{ relTime(g.createdAt) }}</p>
              </div>
              <ChevronDown v-if="expandedGroups.has(g.key)" class="mt-1 h-3.5 w-3.5 text-[var(--p2-text-subtle)]" :stroke-width="1.5" />
              <ChevronRight v-else class="mt-1 h-3.5 w-3.5 text-[var(--p2-text-subtle)]" :stroke-width="1.5" />
            </button>

            <!-- One entry, one sentence -->
            <button v-else type="button" class="-mx-3 flex w-[calc(100%+1.5rem)] items-start gap-2.5 rounded px-3 py-1 text-left transition-colors duration-200 ease-p2-expo hover:bg-[var(--p2-accent-soft)]"
              @click="onRowClick(firstRow(g))">
              <component :is="look(firstRow(g)).icon" class="mt-0.5 h-3.5 w-3.5 shrink-0" :class="look(firstRow(g)).tone" :stroke-width="2" />
              <div class="min-w-0 flex-1">
                <p class="text-sm leading-snug text-[var(--p2-text)]">{{ sentence(firstRow(g)) }}.</p>
                <p class="text-[11px] text-[var(--p2-text-subtle)]" :title="firstRow(g).created_at">{{ relTime(firstRow(g).created_at) }}</p>
              </div>
            </button>

            <ul v-if="g.rows.length > 1 && expandedGroups.has(g.key)"
              class="mt-2 ml-1.5 space-y-1.5 border-l pl-4" :style="{ borderColor: 'var(--p2-border)' }">
              <li v-for="r in g.rows" :key="r.id">
                <button type="button" class="flex w-full items-start gap-2 text-left text-[12px] leading-snug text-[var(--p2-text)] hover:text-[var(--p2-accent)]" @click="onRowClick(r)">
                  <component :is="look(r).icon" class="mt-0.5 h-3 w-3 shrink-0" :class="look(r).tone" :stroke-width="2" />
                  <span>{{ sentence(r) }}.</span>
                </button>
              </li>
            </ul>
          </li>
        </ul>

        <!-- Load more -->
        <div v-if="meta && meta.current_page < meta.last_page" class="p-3 text-center">
          <button type="button" @click="loadMore" :disabled="loading"
            class="p2-mono inline-flex h-8 items-center gap-1.5 rounded-full border px-3 text-xs font-medium tracking-wide text-[var(--p2-text-muted)] transition-colors duration-300 ease-p2-expo hover:text-[var(--p2-accent)] disabled:opacity-50"
            :style="{ borderColor: 'var(--p2-border)' }">
            <Loader2 v-if="loading" class="w-3.5 h-3.5 animate-spin" />
            Load more
          </button>
        </div>
      </div>
    </aside>
  </Transition>
</template>

<style scoped>
.slide-enter-active,
.slide-leave-active {
  transition: transform 200ms ease, opacity 200ms ease;
}

.slide-enter-from,
.slide-leave-to {
  transform: translateX(100%);
  opacity: 0;
}
</style>
