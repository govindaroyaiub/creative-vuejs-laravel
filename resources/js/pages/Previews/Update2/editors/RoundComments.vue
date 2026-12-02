<script setup lang="ts">
/**
 * The client's comments on this round, grouped by creative, for the team:
 * read, reply (as you) and resolve. Same data as the viewer's threads
 * (App\Http\Controllers\ReviewController).
 */
import { computed, inject, ref, watch } from 'vue'
import axios from 'axios'
import dayjs from 'dayjs'
import relativeTime from 'dayjs/plugin/relativeTime'
import { MessageSquare, CheckCircle2, Circle, CornerDownRight, Loader2, ExternalLink } from 'lucide-vue-next'
import type { PreviewTree } from '../usePreviewTree'

dayjs.extend(relativeTime)

const props = defineProps<{ feedback: any }>()
const tree = inject<PreviewTree>('tree')!

interface C {
  id: number
  asset_type: string
  asset_id: number
  parent_id: number | null
  body: string
  timecode: number | null
  created_at: string
  author: { name: string; kind: 'team' | 'client'; guest: boolean }
  resolved: { by: string; at: string } | null
}

const comments = ref<C[]>([])
const loading = ref(false)
const showResolved = ref(false)
const replyTo = ref<number | null>(null)
const replyDraft = ref('')
const busy = ref(false)
const error = ref('')

const previewId = computed(() => (tree.preview as any).id)

const load = async () => {
  loading.value = true
  try {
    comments.value = (await axios.get(`/previews/${previewId.value}/comments`, { params: { round: props.feedback.id } })).data
  } finally {
    loading.value = false
  }
}
watch(() => props.feedback.id, load, { immediate: true })

/** The round's creatives, for "300x250 · Retail" labels. */
const labels = computed(() => {
  const out: Record<string, string> = {}
  for (const set of props.feedback.feedback_sets || []) {
    for (const v of set.versions || []) {
      for (const type of ['banner', 'video', 'social', 'gif']) {
        for (const a of v[`${type}s`] || []) {
          const size = a.size?.width ? `${a.size.width}x${a.size.height}` : a.name || type
          out[`${type}:${a.id}`] = [size, set.name, v.name].filter(Boolean).join(' · ')
        }
      }
    }
  }
  return out
})

const groups = computed(() => {
  const roots = comments.value.filter((c) => !c.parent_id && (showResolved.value || !c.resolved))
  const byAsset = new Map<string, { key: string; label: string; threads: { root: C; replies: C[] }[] }>()
  for (const root of roots) {
    const key = `${root.asset_type}:${root.asset_id}`
    if (!byAsset.has(key)) byAsset.set(key, { key, label: labels.value[key] ?? key, threads: [] })
    byAsset.get(key)!.threads.push({ root, replies: comments.value.filter((c) => c.parent_id === root.id) })
  }
  return [...byAsset.values()]
})

const openCount = computed(() => comments.value.filter((c) => !c.parent_id && !c.resolved).length)
const resolvedCount = computed(() => comments.value.filter((c) => !c.parent_id && c.resolved).length)

const replace = (c: C) => {
  const i = comments.value.findIndex((x) => x.id === c.id)
  if (i >= 0) comments.value.splice(i, 1, c)
  else comments.value.push(c)
}

const toggle = async (c: C) => {
  error.value = ''
  try {
    replace((await axios.post(`/comments/${c.id}/${c.resolved ? 'reopen' : 'resolve'}`)).data)
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Could not update the comment.'
  }
}

const sendReply = async (root: C) => {
  if (!replyDraft.value.trim()) return
  busy.value = true
  error.value = ''
  try {
    const { data } = await axios.post(`/previews/${previewId.value}/comments`, {
      feedback_id: props.feedback.id,
      asset_type: root.asset_type,
      asset_id: root.asset_id,
      parent_id: root.id,
      body: replyDraft.value.trim(),
    })
    replace(data)
    replyDraft.value = ''
    replyTo.value = null
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Could not send the reply.'
  } finally {
    busy.value = false
  }
}

const fmtTime = (t: number) => `${Math.floor(t / 60)}:${String(Math.floor(t % 60)).padStart(2, '0')}`
const reviewUrl = computed(() => `/previews/review/${(tree.preview as any).slug}?project=${props.feedback.category_id}&round=${props.feedback.id}`)
</script>

<template>
  <section class="rounded-2xl border p-4" :style="{ borderColor: 'var(--p2-border)', background: 'var(--p2-surface)' }">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <h3 class="inline-flex items-center gap-2 text-sm font-semibold tracking-tight text-[var(--p2-text)]">
        <MessageSquare class="h-4 w-4" /> Client comments
        <span v-if="openCount" class="rounded-full px-2 py-0.5 text-[10px] font-semibold text-[var(--p2-on-accent)]" :style="{ background: 'var(--p2-accent)' }">{{ openCount }} open</span>
        <Loader2 v-if="loading" class="h-3.5 w-3.5 animate-spin text-[var(--p2-text-subtle)]" />
      </h3>
      <div class="flex items-center gap-3 text-[11px]">
        <button v-if="resolvedCount" type="button" class="text-[var(--p2-text-muted)] hover:text-[var(--p2-text)]" @click="showResolved = !showResolved">
          {{ showResolved ? 'Hide' : 'Show' }} {{ resolvedCount }} resolved
        </button>
        <a :href="reviewUrl" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-medium text-[var(--p2-accent)] hover:underline">
          Open in Review <ExternalLink class="h-3 w-3" />
        </a>
      </div>
    </div>

    <p v-if="error" class="mt-2 text-xs text-rose-500" role="alert">{{ error }}</p>
    <p v-if="!loading && !groups.length" class="mt-3 text-xs text-[var(--p2-text-muted)]">
      {{ comments.length ? 'All comments are resolved.' : 'No comments on this round yet.' }}
    </p>

    <div v-for="g in groups" :key="g.key" class="mt-4">
      <p class="p2-label mb-2">{{ g.label }}</p>
      <article v-for="t in g.threads" :key="t.root.id" class="mb-2 rounded-xl border p-3" :style="{ borderColor: 'var(--p2-hairline)' }">
        <header class="flex items-start gap-2">
          <div class="min-w-0 flex-1 text-xs">
            <b class="font-semibold text-[var(--p2-text)]">{{ t.root.author.name }}</b>
            <span class="text-[var(--p2-text-subtle)]"> · {{ dayjs(t.root.created_at).fromNow() }}</span>
          </div>
          <button type="button" class="shrink-0" :title="t.root.resolved ? `Resolved by ${t.root.resolved.by}. Click to reopen` : 'Mark resolved'" @click="toggle(t.root)">
            <CheckCircle2 v-if="t.root.resolved" class="h-4 w-4 text-emerald-500" />
            <Circle v-else class="h-4 w-4 text-[var(--p2-text-subtle)] hover:text-emerald-500" />
          </button>
        </header>
        <p class="mt-1 whitespace-pre-line text-sm text-[var(--p2-text)]">
          <span v-if="t.root.timecode != null" class="p2-mono mr-1 rounded px-1 text-[11px]" :style="{ background: 'var(--p2-accent-soft)' }">{{ fmtTime(t.root.timecode) }}</span>{{ t.root.body }}
        </p>
        <div v-for="r in t.replies" :key="r.id" class="mt-2 border-l-2 pl-3 text-sm" :style="{ borderColor: 'var(--p2-hairline)' }">
          <p class="text-xs"><b class="font-semibold text-[var(--p2-text)]">{{ r.author.name }}</b> <span class="text-[var(--p2-text-subtle)]">· {{ dayjs(r.created_at).fromNow() }}</span></p>
          <p class="whitespace-pre-line text-[var(--p2-text)]">{{ r.body }}</p>
        </div>

        <form v-if="replyTo === t.root.id" class="mt-2 flex gap-2" @submit.prevent="sendReply(t.root)">
          <label :for="`reply-${t.root.id}`" class="sr-only">Reply</label>
          <input :id="`reply-${t.root.id}`" v-model="replyDraft" class="min-w-0 flex-1 rounded-lg border bg-transparent px-2.5 py-1.5 text-sm text-[var(--p2-text)] outline-none" :style="{ borderColor: 'var(--p2-border)' }" placeholder="Reply to the client…" />
          <button type="submit" class="rounded-full px-3 text-xs font-semibold text-[var(--p2-on-accent)] disabled:opacity-50" :style="{ background: 'var(--p2-accent)' }" :disabled="busy || !replyDraft.trim()">Send</button>
        </form>
        <button v-else type="button" class="mt-2 inline-flex items-center gap-1 text-[11px] font-medium text-[var(--p2-text-muted)] hover:text-[var(--p2-text)]" @click="replyTo = t.root.id; replyDraft = ''">
          <CornerDownRight class="h-3 w-3" /> Reply
        </button>
      </article>
    </div>
  </section>
</template>
