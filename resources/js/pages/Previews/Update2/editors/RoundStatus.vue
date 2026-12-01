<script setup lang="ts">
/**
 * A round's lifecycle on the Update page: In review -> Approved -> Delivered.
 *
 * "Deliver creatives" stays locked until the round is approved. Until clients
 * can approve in the viewer, staff record an approval given by email or phone
 * with "Mark as approved" (a note is required, so the history says how).
 * Every change is logged server-side (round_events) and listed under History.
 */
import { computed, ref, watch } from 'vue'
import axios from 'axios'
import Swal from 'sweetalert2'
import dayjs from 'dayjs'
import relativeTime from 'dayjs/plugin/relativeTime'
import {
  CheckCircle2, Circle, PackageCheck, Send, Undo2, XCircle, ExternalLink, ChevronDown, ChevronRight, Loader2, AlertTriangle,
} from 'lucide-vue-next'
import DeliverWizard from '../modals/DeliverWizard.vue'

dayjs.extend(relativeTime)

const props = defineProps<{ feedback: any; category: any }>()

interface RoundEventRow { id: number; type: string; by: string | null; note: string | null; at: string }
interface Status {
  is_approved: number
  approved_at: string | null
  approved_by: string | null
  approval_note: string | null
  is_delivered: number
  delivered_at: string | null
  transfer: { slug: string; url: string } | null
  replaced_by: string | null
  events: RoundEventRow[]
}

const status = ref<Status | null>(null)
const loading = ref(false)
const busy = ref(false)
const showWizard = ref(false)
const showHistory = ref(false)

const load = async () => {
  loading.value = true
  try {
    const { data } = await axios.get(`/previews/feedback/${props.feedback.id}/status`)
    apply(data)
  } finally {
    loading.value = false
  }
}

/** Keep the tree's copy in step, so its badges match. */
const apply = (data: Status) => {
  status.value = data
  props.feedback.is_approved = data.is_approved
  props.feedback.is_delivered = data.is_delivered
}

watch(() => props.feedback.id, load, { immediate: true })

const state = computed<'review' | 'approved' | 'delivered'>(() =>
  status.value?.is_delivered ? 'delivered' : status.value?.is_approved ? 'approved' : 'review',
)

const when = (iso: string | null) => (iso ? dayjs(iso).format('D MMM YYYY, HH:mm') : '')
const ago = (iso: string) => dayjs(iso).fromNow()

const toast = (title: string, icon: 'success' | 'error' = 'success') =>
  Swal.fire({ icon, title, toast: true, position: 'top-end', timer: icon === 'error' ? 2800 : 1200, showConfirmButton: false })

/** Ask for a note, then POST it. */
async function act(path: string, opts: { title: string; text: string; confirm: string; placeholder: string; required: boolean; danger?: boolean }) {
  const r = await Swal.fire({
    title: opts.title,
    text: opts.text,
    input: 'textarea',
    inputPlaceholder: opts.placeholder,
    showCancelButton: true,
    confirmButtonText: opts.confirm,
    confirmButtonColor: opts.danger ? '#e11d48' : undefined,
    inputValidator: (v) => (opts.required && !v.trim() ? 'Please add a short note.' : undefined),
  })
  if (!r.isConfirmed) return
  busy.value = true
  try {
    const { data } = await axios.post(`/previews/feedback/${props.feedback.id}/${path}`, { note: (r.value || '').trim() || null })
    apply(data)
    toast('Saved')
  } catch (e: any) {
    toast(e?.response?.data?.message || 'Could not save.', 'error')
  } finally {
    busy.value = false
  }
}

const markApproved = () =>
  act('mark-approved', {
    title: 'Mark as approved?',
    text: 'For an approval the client gave by email or phone. This unlocks "Deliver creatives".',
    confirm: 'Mark approved',
    placeholder: 'e.g. Approved by email, 2 Dec',
    required: true,
  })

const withdrawApproval = () =>
  act('withdraw-approval', {
    title: 'Withdraw the approval?',
    text: 'The round goes back to "In review" and delivery is locked again.',
    confirm: 'Withdraw',
    placeholder: 'Why? (optional)',
    required: false,
  })

const withdrawDelivery = () =>
  act('withdraw-delivery', {
    title: 'Withdraw this delivery?',
    text: 'Deletes the transfer and its files; its link stops working. The round stays approved.',
    confirm: 'Withdraw delivery',
    placeholder: 'Why? e.g. Typo found in 300x600',
    required: true,
    danger: true,
  })

const EVENT_LABELS: Record<string, string> = {
  approved: 'Client approved',
  marked_approved: 'Marked as approved',
  withdrawn: 'Approval withdrawn',
  issue_reported: 'Client reported an issue',
  delivered: 'Delivered',
  delivery_withdrawn: 'Delivery withdrawn',
}
const eventTone = (t: string) =>
  t === 'delivered' || t === 'approved' || t === 'marked_approved'
    ? 'text-emerald-600'
    : t === 'delivery_withdrawn' || t === 'issue_reported'
      ? 'text-rose-500'
      : 'text-amber-600'
</script>

<template>
  <section class="rounded-2xl border p-4" :style="{ borderColor: 'var(--p2-border)', background: 'var(--p2-surface)' }">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div class="min-w-0">
        <div class="flex items-center gap-2">
          <h3 class="text-sm font-semibold tracking-tight text-[var(--p2-text)]">Status</h3>
          <Loader2 v-if="loading && !status" class="h-3.5 w-3.5 animate-spin text-[var(--p2-text-subtle)]" />
          <span v-else-if="state === 'review'" class="chip text-[var(--p2-text-muted)]">
            <Circle class="h-3 w-3" /> In review
          </span>
          <span v-else-if="state === 'approved'" class="chip text-emerald-600" style="background: rgba(16, 185, 129, 0.08)">
            <CheckCircle2 class="h-3 w-3" /> Approved
          </span>
          <span v-else class="chip text-emerald-700" style="background: rgba(16, 185, 129, 0.14)">
            <PackageCheck class="h-3 w-3" /> Delivered
          </span>
        </div>

        <p v-if="state === 'review'" class="mt-1 text-xs text-[var(--p2-text-muted)]">Waiting for client approval.</p>
        <p v-if="status?.is_approved" class="mt-1 text-xs text-[var(--p2-text-muted)]">
          Approved<template v-if="status.approved_by"> by <b class="font-medium text-[var(--p2-text)]">{{ status.approved_by }}</b></template>
          · {{ when(status.approved_at) }}
          <template v-if="status.approval_note"> · “{{ status.approval_note }}”</template>
        </p>
        <p v-if="state === 'delivered'" class="mt-1 text-xs text-[var(--p2-text-muted)]">
          Delivered · {{ when(status!.delivered_at) }}
          <a v-if="status?.transfer" :href="status.transfer.url" target="_blank" rel="noopener" class="ml-1 inline-flex items-center gap-1 font-medium text-[var(--p2-accent)] hover:underline">
            Open transfer <ExternalLink class="h-3 w-3" />
          </a>
        </p>
        <p v-if="status?.replaced_by" class="mt-1 inline-flex items-center gap-1 text-xs text-amber-600">
          <AlertTriangle class="h-3 w-3" /> Replaced by {{ status.replaced_by }}; this link still works.
        </p>
      </div>

      <div class="flex flex-wrap gap-2">
        <template v-if="state === 'review'">
          <button type="button" class="btn-ghost" :disabled="busy" @click="markApproved">
            <CheckCircle2 class="h-3.5 w-3.5" /> Mark as approved
          </button>
          <span title="Waiting for client approval">
            <button type="button" class="btn-primary" disabled><Send class="h-3.5 w-3.5" /> Deliver creatives</button>
          </span>
        </template>
        <template v-else-if="state === 'approved'">
          <button type="button" class="btn-ghost" :disabled="busy" @click="withdrawApproval">
            <Undo2 class="h-3.5 w-3.5" /> Withdraw approval
          </button>
          <button type="button" class="btn-primary" :disabled="busy" @click="showWizard = true">
            <Send class="h-3.5 w-3.5" /> Deliver creatives
          </button>
        </template>
        <button v-else type="button" class="btn-danger" :disabled="busy" @click="withdrawDelivery">
          <XCircle class="h-3.5 w-3.5" /> Withdraw delivery
        </button>
      </div>
    </div>

    <!-- History -->
    <div v-if="status?.events.length" class="mt-3 border-t pt-2" :style="{ borderColor: 'var(--p2-hairline)' }">
      <button type="button" class="inline-flex items-center gap-1 text-[11px] font-medium text-[var(--p2-text-muted)] hover:text-[var(--p2-text)]" @click="showHistory = !showHistory">
        <component :is="showHistory ? ChevronDown : ChevronRight" class="h-3 w-3" />
        History ({{ status.events.length }})
      </button>
      <ul v-if="showHistory" class="mt-2 space-y-1.5">
        <li v-for="e in status.events" :key="e.id" class="text-xs">
          <span class="font-medium" :class="eventTone(e.type)">{{ EVENT_LABELS[e.type] ?? e.type }}</span>
          <span v-if="e.by" class="text-[var(--p2-text-muted)]"> · {{ e.by }}</span>
          <span class="text-[var(--p2-text-subtle)]" :title="when(e.at)"> · {{ ago(e.at) }}</span>
          <p v-if="e.note" class="mt-0.5 text-[var(--p2-text-muted)]">“{{ e.note }}”</p>
        </li>
      </ul>
    </div>

    <DeliverWizard v-model:open="showWizard" :feedback="feedback" :category="category" @delivered="load" />
  </section>
</template>

<style scoped>
.chip {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  border-radius: 9999px;
  padding: 0.125rem 0.5rem;
  font-size: 10px;
  font-weight: 500;
  box-shadow: inset 0 0 0 1px color-mix(in srgb, currentColor 30%, transparent);
}
.btn-primary,
.btn-ghost,
.btn-danger {
  display: inline-flex;
  height: 2.25rem;
  align-items: center;
  gap: 0.375rem;
  border-radius: 9999px;
  padding: 0 1rem;
  font-size: 0.75rem;
  font-weight: 600;
  transition: all 0.3s cubic-bezier(0.16, 1, 0.3, 1);
}
.btn-primary {
  background: #059669;
  color: #fff;
}
.btn-primary:not(:disabled):hover {
  background: #10b981;
  transform: translateY(-2px);
}
.btn-primary:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}
.btn-ghost {
  border: 1px solid var(--p2-border);
  color: var(--p2-text);
}
.btn-ghost:hover {
  border-color: var(--p2-accent);
  color: var(--p2-accent);
}
.btn-danger {
  border: 1px solid rgb(244 63 94 / 0.3);
  background: rgb(244 63 94 / 0.05);
  color: #f43f5e;
}
.btn-danger:hover {
  background: rgb(244 63 94 / 0.1);
}
</style>
