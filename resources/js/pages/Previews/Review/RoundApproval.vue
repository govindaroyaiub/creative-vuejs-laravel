<script setup lang="ts">
/**
 * The client's decision on the round on screen: one approval for the whole
 * round (comments stay per creative). After approving they can withdraw it
 * until the team delivers; after delivery they can only report an issue.
 * See App\Http\Controllers\ReviewController and App\Services\RoundLifecycle.
 *
 * Two looks: `docked` at the bottom of Show2's sidebar card (its width, no
 * frame of its own), and floating bottom-left, used only while the sidebar
 * is not on screen (collapsed, drawer navigation, or a narrow window).
 */
import { computed, inject, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import dayjs from 'dayjs'
import { CheckCircle2, Loader2, PackageCheck, AlertTriangle, ChevronDown } from 'lucide-vue-next'
import type { ReviewDemo } from './useReviewDemo'
import type { ViewerIdentityApi } from './useViewerIdentity'

const props = withDefaults(defineProps<{ docked?: boolean }>(), { docked: false })

const store = inject<ReviewDemo>('reviewDemo')!
/** How many docked cards are mounted; the floating one steps aside for them. */
const dock = inject<{ count: number }>('roundDock')!

// The sidebar card is `lg:block` (hidden below 1024px) but stays mounted.
const isWide = ref(true)
let mq: MediaQueryList | null = null
const onMq = () => (isWide.value = !!mq?.matches)
onMounted(() => {
  if (props.docked) dock.count++
  mq = window.matchMedia('(min-width: 1024px)')
  onMq()
  mq.addEventListener('change', onMq)
})
onBeforeUnmount(() => {
  if (props.docked) dock.count--
  mq?.removeEventListener('change', onMq)
})
const visible = computed(() => (props.docked ? true : dock.count === 0 || !isWide.value))
const identity = inject<ViewerIdentityApi>('viewerIdentity')!

interface RoundState {
  id: number
  name: string
  is_approved: boolean
  approved_at: string | null
  approved_by: string | null
  approved_by_me: boolean
  is_delivered: boolean
}

const summary = store.roundSummary
/** Set only when a report was actually sent (Cancel must not show the thanks). */
const reported = ref(false)
const round = ref<RoundState | null>(null)
const loading = ref(false)
const busy = ref(false)
const error = ref('')
const collapsed = ref(false)
/** The open form: approve (optional note), withdraw / report (reason required). */
const form = ref<null | 'approve' | 'withdraw' | 'report'>(null)
const note = ref('')

const load = async (id: number | null) => {
  round.value = null
  form.value = null
  reported.value = false
  if (!id) return
  loading.value = true
  try {
    round.value = (await axios.get(`/review/rounds/${id}`)).data
  } finally {
    loading.value = false
  }
}
watch(() => summary.value.roundId, load, { immediate: true })

const open = async (kind: 'approve' | 'withdraw' | 'report') => {
  try {
    await identity.ensure(kind === 'approve' ? 'to approve this round' : 'to continue')
  } catch {
    return
  }
  error.value = ''
  note.value = ''
  form.value = kind
}

const submit = async () => {
  if (!round.value || !form.value) return
  if (form.value !== 'approve' && !note.value.trim()) {
    error.value = 'Please add a short reason.'
    return
  }
  const path = { approve: 'approve', withdraw: 'withdraw', report: 'report-issue' }[form.value]
  busy.value = true
  error.value = ''
  try {
    const sent = form.value
    const { data } = await axios.post(`/review/rounds/${round.value.id}/${path}`, { note: note.value.trim() || null })
    round.value = data
    if (sent === 'report') reported.value = true
    form.value = null
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Could not save. Try again.'
  } finally {
    busy.value = false
  }
}

const when = (iso: string | null) => (iso ? dayjs(iso).format('D MMM') : '')
const approver = computed(() => (round.value?.approved_by_me ? 'you' : round.value?.approved_by || 'the client'))

</script>

<template>
  <Teleport defer to=".show2-root" :disabled="!!docked">
    <div
      v-if="summary.roundId && visible"
      data-tour="approve-round"
      :class="docked ? 'shrink-0 border-t' : 'fixed bottom-4 left-4 z-50 w-[min(18rem,calc(100vw-2rem))]'"
      :style="docked ? { borderColor: 'var(--p2-hairline)' } : undefined"
    >
      <div :class="docked ? '' : 'p2-glass rounded-3xl shadow-xl'">
        <button type="button" class="flex w-full items-center gap-2 px-3 py-3 text-left" :aria-expanded="!collapsed" @click="collapsed = !collapsed">
          <span class="min-w-0 flex-1">
            <span class="block truncate text-sm font-semibold text-[var(--p2-text)]">{{ summary.roundName || 'This round' }}</span>
            <span class="block text-[11px] text-[var(--p2-text-muted)]">
              {{ summary.total }} creative{{ summary.total === 1 ? '' : 's' }}
              <template v-if="summary.open"> · <b class="font-medium text-[var(--p2-accent)]">{{ summary.open }} open comment{{ summary.open === 1 ? '' : 's' }}</b></template>
            </span>
          </span>
          <Loader2 v-if="loading" class="h-4 w-4 animate-spin text-[var(--p2-text-subtle)]" />
          <span v-else-if="round?.is_delivered" class="chip text-emerald-700"><PackageCheck class="h-3 w-3" /> Delivered</span>
          <span v-else-if="round?.is_approved" class="chip text-emerald-600"><CheckCircle2 class="h-3 w-3" /> Approved</span>
          <ChevronDown class="h-4 w-4 shrink-0 text-[var(--p2-text-subtle)] transition-transform" :class="collapsed ? 'rotate-180' : ''" />
        </button>

        <div v-if="!collapsed && round" class="border-t px-3 pb-3 pt-3" :style="{ borderColor: 'var(--p2-hairline)' }">
          <!-- form: approve / withdraw / report -->
          <form v-if="form" class="space-y-2" @submit.prevent="submit">
            <p class="text-sm font-medium text-[var(--p2-text)]">
              <template v-if="form === 'approve'">Approve all {{ summary.total }} creatives in {{ round.name }}?</template>
              <template v-else-if="form === 'withdraw'">Withdraw your approval?</template>
              <template v-else>What's wrong with the delivered files?</template>
            </p>
            <p v-if="form === 'approve' && summary.open" class="flex items-start gap-1.5 text-xs text-amber-600">
              <AlertTriangle class="mt-0.5 h-3.5 w-3.5 shrink-0" /> {{ summary.open }} comment{{ summary.open === 1 ? ' is' : 's are' }} still open.
            </p>
            <label for="round-note" class="sr-only">Note</label>
            <textarea
              id="round-note"
              v-model="note"
              rows="2"
              class="field"
              :placeholder="form === 'approve' ? 'Anything to add? (optional)' : form === 'withdraw' ? 'Why? e.g. Found a typo on 300x600' : 'e.g. The 300x600 zip is missing its backup'"
            />
            <p v-if="error" class="text-xs text-rose-500" role="alert">{{ error }}</p>
            <div class="flex justify-end gap-2">
              <button type="button" class="ghost" :disabled="busy" @click="form = null">Cancel</button>
              <button type="submit" class="primary" :class="form !== 'approve' ? 'danger' : ''" :disabled="busy">
                <Loader2 v-if="busy" class="h-3.5 w-3.5 animate-spin" />
                {{ form === 'approve' ? 'Approve round' : form === 'withdraw' ? 'Withdraw' : 'Send report' }}
              </button>
            </div>
          </form>

          <!-- delivered -->
          <div v-else-if="round.is_delivered" class="space-y-2 text-xs text-[var(--p2-text-muted)]">
            <p>The final files are ready (bottom right).</p>
            <p v-if="reported" class="text-emerald-600">Thanks, the team has your report.</p>
            <button type="button" class="link" @click="open('report')">Report an issue</button>
          </div>

          <!-- approved -->
          <div v-else-if="round.is_approved" class="flex items-center justify-between gap-2 text-xs text-[var(--p2-text-muted)]">
            <span>Approved by {{ approver }} · {{ when(round.approved_at) }}</span>
            <button type="button" class="link" @click="open('withdraw')">Withdraw</button>
          </div>

          <!-- in review -->
          <div v-else class="space-y-2">
            <p class="text-xs text-[var(--p2-text-muted)]">Happy with everything? Approve the whole round. Comments stay on each creative.</p>
            <button type="button" class="primary w-full" @click="open('approve')">
              <CheckCircle2 class="h-4 w-4" /> Approve round
            </button>
          </div>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<style scoped>
.chip {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  border-radius: 9999px;
  padding: 0.125rem 0.5rem;
  font-size: 10px;
  font-weight: 600;
  background: rgb(16 185 129 / 0.12);
}
.field {
  width: 100%;
  resize: none;
  border-radius: 0.75rem;
  border: 1px solid var(--p2-border);
  background: transparent;
  padding: 0.5rem 0.75rem;
  font-size: 0.8125rem;
  color: var(--p2-text);
  outline: none;
}
.field:focus {
  border-color: var(--p2-accent);
}
.primary {
  display: inline-flex;
  height: 2.25rem;
  align-items: center;
  justify-content: center;
  gap: 0.375rem;
  border-radius: 9999px;
  padding: 0 1rem;
  /* The preview's theme accent, solid; text white or near-black, whichever reads. */
  background: var(--p2-accent);
  color: var(--p2-on-accent, #fff);
  font-size: 0.8125rem;
  font-weight: 600;
  transition: filter 0.2s ease, transform 0.2s ease;
}
.primary:hover:not(:disabled) {
  filter: brightness(1.08);
  transform: translateY(-1px);
}
.primary.danger {
  background: #e11d48;
  color: #fff;
}
.primary:disabled,
.ghost:disabled {
  opacity: 0.5;
}
.ghost {
  height: 2.25rem;
  border-radius: 9999px;
  padding: 0 0.875rem;
  font-size: 0.8125rem;
  color: var(--p2-text-muted);
}
.ghost:hover {
  color: var(--p2-text);
}
.link {
  font-weight: 600;
  color: var(--p2-accent);
}
.link:hover {
  text-decoration: underline;
}
</style>
