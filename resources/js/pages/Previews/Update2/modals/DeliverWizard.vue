<script setup lang="ts">
/**
 * "Approve & deliver" a round: builds the client's file transfer from the
 * files already uploaded to the preview. Nothing is uploaded twice except the
 * backup image each HTML5 banner needs.
 *
 *   1 Names    add Version / Set names to file names (off by default)
 *   2 Backups  one backup image per HTML5 banner (required, reused next time)
 *   3 Preview  the exact folders and file names the client will get
 *   4 Create   approves the round and creates the transfer link
 */
import { computed, ref, watch } from 'vue'
import axios from 'axios'
import { contrast } from '@/lib/palette-theme'
import Swal from 'sweetalert2'
import { X, Loader2, Check, Folder, FileArchive, FileImage, FileVideo, Upload, Copy, ExternalLink, ChevronRight, ChevronLeft, PackageCheck } from 'lucide-vue-next'

const props = defineProps<{ open: boolean; feedback: any; category: any }>()
const emit = defineEmits<{ (e: 'update:open', v: boolean): void; (e: 'delivered'): void }>()

interface PlanItem { bundle: string; folder: string; name: string; kind: 'main' | 'backup' | 'companion'; source_type: string; source_id: number }
interface BannerRow { id: number; size: string | null; width: number | null; height: number | null; path: string; backup_path: string | null; folder: string; backup_name: string | null }
interface Plan {
  root: string
  bundles: string[]
  type: string | null
  items: PlanItem[]
  missingBackups: { id: number; size: string | null; folder: string }[]
  banners: BannerRow[]
  hasVersionNames: boolean
  hasSetNames: boolean
  versionNames: string[]
  setNames: string[]
  defaults: { transfer_name: string; client_name: string | null }
  isApproved: boolean
  isDelivered: boolean
  /** The project's current delivery from another round; this one replaces it (its link keeps working). */
  replaces: { round: string | null; name: string; url: string } | null
}

const STEPS = ['Names', 'Backups', 'Preview', 'Create'] as const
const step = ref(0)
const plan = ref<Plan | null>(null)
const loading = ref(false)
const error = ref('')
const withVersion = ref(false)
const withSet = ref(false)
const transferName = ref('')
const clientName = ref('')
const creating = ref(false)
const created = ref<{ url: string; files: number } | null>(null)
const uploading = ref<Record<number, boolean>>({})

const load = async () => {
  loading.value = true
  error.value = ''
  try {
    const { data } = await axios.get(`/previews/feedback/${props.feedback.id}/delivery`, {
      params: { version_name: withVersion.value ? 1 : 0, set_name: withSet.value ? 1 : 0 },
    })
    plan.value = data
    if (!transferName.value) transferName.value = data.defaults.transfer_name
    if (!clientName.value) clientName.value = data.defaults.client_name ?? ''
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Could not load this round.'
  } finally {
    loading.value = false
  }
}

/**
 * The theme colours reach the modal by inheritance (it teleports into
 * Update2's #update2-overlays). Only the text colour on accent buttons is
 * worked out here: white on dark accents, near-black on light ones.
 */
const themeStyle = ref<Record<string, string>>({})
const readTheme = () => {
  const root = document.querySelector<HTMLElement>('.update2-root')
  if (!root) return
  const accent = getComputedStyle(root).getPropertyValue('--p2-accent').trim()
  themeStyle.value = {
    '--dw-on-accent': /^#[0-9a-f]{6}$/i.test(accent) && contrast(accent, '#ffffff') < contrast(accent, '#111111') ? '#111111' : '#ffffff',
  }
}

watch(() => props.open, (v) => {
  if (!v) return
  readTheme()
  step.value = 0
  plan.value = null
  created.value = null
  withVersion.value = false
  withSet.value = false
  transferName.value = ''
  clientName.value = ''
  load()
})
watch([withVersion, withSet], () => props.open && load())

const close = () => {
  if (creating.value) return
  emit('update:open', false)
}

/** 'Adds "Retail", "Holiday" +2 more': the round's real names, not a made-up sample. */
const namesHint = (names: string[] | undefined) => {
  const list = names ?? []
  const shown = list.slice(0, 3).map((n) => `"${n}"`).join(', ')
  return `Adds ${shown}${list.length > 3 ? ` +${list.length - 3} more` : ''}`
}

const isBanner = computed(() => plan.value?.type === 'banner')
const mains = computed(() => plan.value?.items.filter((i) => i.kind === 'main') ?? [])
/** The first creative, for the structure example in step 1. */
const exampleItem = computed(() => mains.value[0] ?? null)
/** Its backup's name (planned, or what it will be once uploaded). */
const exampleBackup = computed(() => {
  const m = exampleItem.value
  if (!m || m.source_type !== 'banner') return ''
  const planned = plan.value?.items.find((i) => i.kind === 'backup' && i.source_id === m.source_id)
  if (planned) return planned.name
  const size = plan.value?.banners.find((b) => b.id === m.source_id)?.size
  return `backup_${size ?? '300x250'}.jpg`
})
const missingCount = computed(() => plan.value?.missingBackups.length ?? 0)

/** Mother zip → Set folder → files, in delivery order. */
const tree = computed(() =>
  (plan.value?.bundles ?? []).map((bundle) => {
    const groups = new Map<string, PlanItem[]>()
    for (const i of plan.value!.items.filter((x) => x.bundle === bundle)) {
      if (!groups.has(i.folder)) groups.set(i.folder, [])
      groups.get(i.folder)!.push(i)
    }
    return { bundle, folders: [...groups.entries()].map(([folder, files]) => ({ folder, files })) }
  }),
)

// Every step can be visited (so the preview can be checked before backups
// are in); only creating the transfer waits for all backups.
const canNext = computed(() => !!plan.value && !loading.value)
const next = () => canNext.value && step.value < 3 && step.value++
const back = () => step.value > 0 && step.value--
const goTo = (i: number) => {
  if (plan.value && !created.value) step.value = i
}
const canCreate = computed(() => !!plan.value && plan.value.isApproved && !plan.value.isDelivered && missingCount.value === 0 && !!transferName.value.trim())

// ---- Bulk backups: drop them all, each finds its banner ----------------------
const dragging = ref(false)
const bulkBusy = ref(false)
const bulkResult = ref<{ matched: number; unmatched: string[] } | null>(null)

/** "backup_300x250.jpg", "Talpa_970x250.png" → "300x250"; else the image's own pixel size. */
async function sizeOf(file: File): Promise<string | null> {
  const m = file.name.match(/(\d{2,4})\s*[x×X]\s*(\d{2,4})/)
  if (m) return `${Number(m[1])}x${Number(m[2])}`
  try {
    const bmp = await createImageBitmap(file)
    const key = `${bmp.width}x${bmp.height}`
    bmp.close()
    return key
  } catch {
    return null
  }
}

async function postBackup(bannerId: number, file: File) {
  const fd = new FormData()
  fd.append('file', file)
  await axios.post(`/previews/banner/${bannerId}/backup`, fd)
}

/**
 * Match every dropped image to banners of the same size. Several banners of a
 * size take the images in drop order (missing backups first); a single image
 * for a size is used for all of them.
 */
async function bulkUpload(list: FileList | File[] | null | undefined) {
  const files = Array.from(list ?? []).filter((f) => /^image\/(jpeg|png|gif)$/.test(f.type))
  if (!files.length || !plan.value) return
  bulkBusy.value = true
  bulkResult.value = null
  const bySize = new Map<string, File[]>()
  const unmatched: string[] = []
  for (const f of files) {
    const key = await sizeOf(f)
    if (key && plan.value.banners.some((b) => b.size === key)) {
      if (!bySize.has(key)) bySize.set(key, [])
      bySize.get(key)!.push(f)
    } else {
      unmatched.push(f.name)
    }
  }
  let matched = 0
  try {
    for (const [key, group] of bySize) {
      const targets = [...plan.value.banners.filter((b) => b.size === key)].sort((a, b) => Number(!!a.backup_path) - Number(!!b.backup_path))
      for (const [i, target] of targets.entries()) {
        const file = group[Math.min(i, group.length - 1)]
        if (!file) continue
        if (i >= group.length && target.backup_path) continue // spare banners keep their own backup
        uploading.value = { ...uploading.value, [target.id]: true }
        await postBackup(target.id, file)
        matched++
      }
    }
  } catch (err: any) {
    Swal.fire({ icon: 'error', title: err?.response?.data?.errors?.file?.[0] || 'Some backups could not be uploaded.', toast: true, position: 'top-end', timer: 2600, showConfirmButton: false })
  } finally {
    uploading.value = {}
    bulkBusy.value = false
    bulkResult.value = { matched, unmatched }
    await load()
  }
}
const onDrop = (e: DragEvent) => {
  dragging.value = false
  bulkUpload(e.dataTransfer?.files)
}

async function uploadBackup(b: BannerRow, e: Event) {
  const file = (e.target as HTMLInputElement).files?.[0]
  if (!file) return
  uploading.value = { ...uploading.value, [b.id]: true }
  try {
    const fd = new FormData()
    fd.append('file', file)
    await axios.post(`/previews/banner/${b.id}/backup`, fd)
    await load()
  } catch (err: any) {
    const msg = err?.response?.data?.errors?.file?.[0] || err?.response?.data?.message || 'Upload failed.'
    Swal.fire({ icon: 'error', title: msg, toast: true, position: 'top-end', timer: 2200, showConfirmButton: false })
  } finally {
    uploading.value = { ...uploading.value, [b.id]: false }
    ;(e.target as HTMLInputElement).value = ''
  }
}

async function create() {
  if (!transferName.value.trim()) return
  creating.value = true
  try {
    const { data } = await axios.post(`/previews/feedback/${props.feedback.id}/deliver`, {
      version_name: withVersion.value,
      set_name: withSet.value,
      transfer_name: transferName.value.trim(),
      client_name: clientName.value.trim() || null,
    })
    created.value = { url: data.url, files: data.files }
    props.feedback.is_delivered = 1
    emit('delivered')
  } catch (e: any) {
    Swal.fire({ icon: 'error', title: e?.response?.data?.message || 'Could not create the transfer.', toast: true, position: 'top-end', timer: 2600, showConfirmButton: false })
  } finally {
    creating.value = false
  }
}

const copied = ref(false)
async function copyLink() {
  if (!created.value) return
  try {
    await navigator.clipboard.writeText(created.value.url)
    copied.value = true
    setTimeout(() => (copied.value = false), 1600)
  } catch {
    /* ignore */
  }
}

const iconFor = (i: PlanItem) => (i.kind === 'backup' || i.source_type === 'social' || i.kind === 'companion' ? FileImage : i.source_type === 'video' ? FileVideo : i.source_type === 'banner' ? FileArchive : FileImage)
const bannerSrc = (b: BannerRow) => `/${String(b.path).replace(/\/+$/, '')}/index.html`
</script>

<template>
  <Teleport defer to="#update2-overlays">
    <Transition name="fade">
      <div v-if="open" class="fixed inset-0 z-[80] backdrop-blur-md" style="background: rgba(11, 11, 16, 0.55)" @click="close" />
    </Transition>
    <Transition name="pop">
      <div v-if="open" class="fixed inset-0 z-[80] flex items-center justify-center p-4" @click="close">
        <div
          class="update2-root flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-3xl border shadow-2xl"
          :style="{ ...themeStyle, borderColor: 'var(--p2-border)', background: 'var(--p2-bg)' }"
          role="dialog"
          aria-modal="true"
          aria-label="Approve and deliver"
          @click.stop
        >
          <!-- header + steps -->
          <header class="border-b px-6 pb-4 pt-5" :style="{ borderColor: 'var(--p2-hairline)' }">
            <div class="flex items-start gap-3">
              <div class="min-w-0 flex-1">
                <h2 class="text-base font-semibold tracking-tight text-[var(--p2-text)]">Approve &amp; deliver · {{ feedback.name }}</h2>
                <p class="mt-0.5 text-xs text-[var(--p2-text-muted)]">Built from the files already in this round. Nothing to upload except banner backups.</p>
              </div>
              <button type="button" class="grid h-8 w-8 place-items-center rounded-full text-[var(--p2-text-muted)] hover:text-[var(--p2-text)]" aria-label="Close" @click="close">
                <X class="h-4 w-4" />
              </button>
            </div>
            <ol v-if="!created" class="mt-4 flex items-center gap-2 text-xs">
              <li v-for="(s, i) in STEPS" :key="s">
                <button type="button" class="flex items-center gap-2 rounded-full pr-1 transition hover:opacity-80" :aria-current="i === step ? 'step' : undefined" @click="goTo(i)">
                <span
                  class="grid h-6 w-6 place-items-center rounded-full text-[11px] font-semibold"
                  :style="i < step
                    ? { background: 'var(--p2-accent)', color: 'var(--dw-on-accent, #fff)' }
                    : i === step
                      ? { background: 'var(--p2-accent-soft)', color: 'var(--p2-accent)', boxShadow: '0 0 0 1px var(--p2-accent)' }
                      : { background: 'var(--p2-surface-muted)', color: 'var(--p2-text-subtle)' }"
                >
                  <Check v-if="i < step" class="h-3.5 w-3.5" />
                  <template v-else>{{ i + 1 }}</template>
                </span>
                <span :class="i === step ? 'font-semibold text-[var(--p2-text)]' : 'text-[var(--p2-text-muted)]'">
                  {{ s }}<template v-if="s === 'Backups' && !isBanner && plan"> · not needed</template><template v-if="s === 'Backups' && isBanner && missingCount"> · {{ missingCount }} missing</template>
                </span>
                <ChevronRight v-if="i < STEPS.length - 1" class="h-3.5 w-3.5 text-[var(--p2-text-subtle)]" />
                </button>
              </li>
            </ol>
          </header>

          <!-- body -->
          <div class="min-h-[18rem] flex-1 overflow-y-auto px-6 py-5">
            <div v-if="error" class="rounded-xl border border-rose-500/30 bg-rose-500/5 p-4 text-sm text-rose-600">{{ error }}</div>
            <div v-else-if="!plan" class="flex items-center gap-2 text-sm text-[var(--p2-text-muted)]"><Loader2 class="h-4 w-4 animate-spin" /> Reading the round…</div>

            <!-- done -->
            <div v-else-if="created" class="flex flex-col items-center gap-4 py-6 text-center">
              <span class="grid h-14 w-14 place-items-center rounded-full bg-emerald-500/15 text-emerald-600"><PackageCheck class="h-7 w-7" /></span>
              <div>
                <p class="text-lg font-semibold text-[var(--p2-text)]">Round approved, transfer ready</p>
                <p class="mt-1 text-sm text-[var(--p2-text-muted)]">{{ created.files }} zip{{ created.files === 1 ? '' : 's' }} for the client, named and foldered as previewed.</p>
              </div>
              <div class="flex w-full max-w-lg items-center gap-2 rounded-full border px-4 py-2 text-left" :style="{ borderColor: 'var(--p2-border)', background: 'var(--p2-surface)' }">
                <span class="min-w-0 flex-1 truncate font-mono text-xs text-[var(--p2-text)]">{{ created.url }}</span>
                <button type="button" class="inline-flex items-center gap-1 text-xs font-medium text-[var(--p2-accent)]" @click="copyLink">
                  <Check v-if="copied" class="h-3.5 w-3.5" /><Copy v-else class="h-3.5 w-3.5" /> {{ copied ? 'Copied' : 'Copy' }}
                </button>
                <a :href="created.url" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-xs font-medium text-[var(--p2-accent)]">
                  <ExternalLink class="h-3.5 w-3.5" /> Open
                </a>
              </div>
            </div>

            <!-- 1 names -->
            <div v-else-if="step === 0" class="space-y-5">
              <p v-if="!plan.isApproved" class="rounded-xl border border-amber-500/30 bg-amber-500/5 p-3 text-xs text-amber-700">
                Waiting for client approval. Mark the round as approved first.
              </p>
              <p v-else-if="plan.isDelivered" class="rounded-xl border border-amber-500/30 bg-amber-500/5 p-3 text-xs text-amber-700">
                This round is already delivered.
              </p>
              <p v-else-if="plan.replaces" class="rounded-xl border p-3 text-xs text-[var(--p2-text-muted)]" :style="{ borderColor: 'var(--p2-border)' }">
                Replaces the current delivery<template v-if="plan.replaces.round"> of {{ plan.replaces.round }}</template>.
                Its <a :href="plan.replaces.url" target="_blank" rel="noopener" class="underline underline-offset-2">link</a> keeps working.
              </p>
              <div>
                <p class="mb-2 text-sm font-semibold text-[var(--p2-text)]">Add to file names</p>
                <div class="grid gap-2 sm:grid-cols-2">
                  <label
                    v-for="opt in [
                      { id: 'deliver-version', model: 'v', label: 'Version name', available: plan.hasVersionNames, hint: namesHint(plan.versionNames) },
                      { id: 'deliver-set', model: 's', label: 'Set name', available: plan.hasSetNames, hint: namesHint(plan.setNames) },
                    ]"
                    :key="opt.id"
                    class="opt"
                    :class="[(opt.model === 'v' ? withVersion : withSet) ? 'opt-on' : '', !opt.available ? 'opt-off' : '']"
                  >
                    <input
                      :id="opt.id"
                      type="checkbox"
                      class="sr-only"
                      :disabled="!opt.available"
                      :checked="opt.model === 'v' ? withVersion : withSet"
                      @change="opt.model === 'v' ? (withVersion = !withVersion) : (withSet = !withSet)"
                    />
                    <span class="tick" aria-hidden="true"><Check class="h-3.5 w-3.5" /></span>
                    <span class="min-w-0">
                      <span class="block text-sm font-medium text-[var(--p2-text)]">{{ opt.label }}</span>
                      <span class="block truncate text-xs text-[var(--p2-text-muted)]">
                        {{ opt.available ? opt.hint : `No ${opt.label.split(' ')[0]} in this round has a name` }}
                      </span>
                    </span>
                  </label>
                </div>
              </div>
              <div class="rounded-2xl border p-4" :style="{ borderColor: 'var(--p2-border)', background: 'var(--p2-surface)' }">
                <p class="text-[10px] font-semibold uppercase tracking-[0.16em] text-[var(--p2-text-subtle)]">Example</p>
                <!-- same structure as the real delivery: mother zip → folder → (Set) → banner zip + backup beside it -->
                <div v-if="exampleItem" class="mt-2 space-y-0.5 font-mono text-[13px]">
                  <p class="flex items-center gap-2 font-semibold text-[var(--p2-text)]">
                    <Loader2 v-if="loading" class="h-3.5 w-3.5 animate-spin" />
                    <FileArchive v-else class="h-4 w-4 shrink-0 text-[var(--p2-accent)]" />
                    <span class="break-all">{{ exampleItem.bundle }}.zip</span>
                    <span v-if="plan.bundles.length > 1" class="font-sans text-xs font-normal text-[var(--p2-text-muted)]">+ {{ plan.bundles.length - 1 }} more, one per Version</span>
                  </p>
                  <p class="flex items-center gap-2 text-[var(--p2-text-muted)]" style="padding-left: 1.1rem">
                    <Folder class="h-4 w-4 shrink-0 text-[var(--p2-text-subtle)]" /> <span class="break-all">{{ exampleItem.bundle }}/</span>
                  </p>
                  <p v-if="exampleItem.folder" class="flex items-center gap-2 text-[var(--p2-text-muted)]" style="padding-left: 2.2rem">
                    <Folder class="h-4 w-4 shrink-0 text-[var(--p2-text-subtle)]" /> {{ exampleItem.folder }}/
                  </p>
                  <p class="flex items-center gap-2 text-[var(--p2-text)]" :style="{ paddingLeft: exampleItem.folder ? '3.3rem' : '2.2rem' }">
                    <component :is="iconFor(exampleItem)" class="h-4 w-4 shrink-0 text-[var(--p2-text-subtle)]" />
                    <span class="break-all">{{ exampleItem.name }}</span>
                  </p>
                  <p v-if="exampleBackup" class="flex items-center gap-2 text-[var(--p2-text-muted)]" :style="{ paddingLeft: exampleItem.folder ? '3.3rem' : '2.2rem' }">
                    <FileImage class="h-4 w-4 shrink-0 text-[var(--p2-text-subtle)]" />
                    <span class="break-all">{{ exampleBackup }}</span>
                    <span class="font-sans text-xs text-[var(--p2-text-subtle)]">· backup, beside its banner</span>
                  </p>
                </div>
                <p v-else class="mt-1.5 text-sm text-[var(--p2-text-muted)]">No creatives in this round yet.</p>
                <p class="mt-3 text-xs text-[var(--p2-text-muted)]">Only names the team gave are added; unnamed Versions and Sets add nothing.</p>
              </div>
            </div>

            <!-- 2 backups -->
            <div v-else-if="step === 1">
              <p v-if="!isBanner" class="text-sm text-[var(--p2-text-muted)]">No backups needed: this project delivers {{ plan.type }} files as they are.</p>
              <template v-else>
                <p class="mb-3 text-sm text-[var(--p2-text-muted)]">
                  Every HTML5 banner needs a backup image (JPG, PNG or GIF). Uploaded backups are kept for next time.
                  <span v-if="missingCount" class="font-semibold text-amber-600"> {{ missingCount }} missing.</span>
                  <span v-else class="font-semibold text-emerald-600"> All set.</span>
                </p>

                <!-- drop them all at once -->
                <label
                  class="drop mb-3 flex cursor-pointer flex-col items-center gap-1.5 rounded-2xl border-2 border-dashed px-4 py-6 text-center transition"
                  :class="dragging ? 'drop-on' : ''"
                  @dragover.prevent="dragging = true"
                  @dragleave.prevent="dragging = false"
                  @drop.prevent="onDrop"
                >
                  <Loader2 v-if="bulkBusy" class="h-6 w-6 animate-spin text-[var(--p2-accent)]" />
                  <Upload v-else class="h-6 w-6 text-[var(--p2-accent)]" />
                  <span class="text-sm font-medium text-[var(--p2-text)]">{{ bulkBusy ? 'Matching and uploading…' : 'Drop all backup images here' }}</span>
                  <span class="text-xs text-[var(--p2-text-muted)]">or click to choose. Each one finds its banner by the size in its name (backup_300x250.jpg) or its pixel size.</span>
                  <input id="backup-bulk" type="file" multiple accept="image/jpeg,image/png,image/gif" class="sr-only" @change="bulkUpload(($event.target as HTMLInputElement).files); ($event.target as HTMLInputElement).value = ''" />
                </label>
                <p v-if="bulkResult" class="mb-3 rounded-xl px-3 py-2 text-xs" :class="bulkResult.unmatched.length ? 'bg-amber-500/10 text-amber-700' : 'bg-emerald-500/10 text-emerald-700'">
                  {{ bulkResult.matched }} backup{{ bulkResult.matched === 1 ? '' : 's' }} added.
                  <template v-if="bulkResult.unmatched.length">
                    No banner of that size for: {{ bulkResult.unmatched.join(', ') }}.
                  </template>
                </p>
                <ul class="space-y-2">
                  <li
                    v-for="b in plan.banners"
                    :key="b.id"
                    class="flex items-center gap-3 rounded-2xl border p-3"
                    :style="{ borderColor: b.backup_path ? 'var(--p2-border)' : 'rgb(245 158 11 / 0.45)', background: 'var(--p2-surface)' }"
                  >
                    <span class="relative grid h-14 w-20 shrink-0 place-items-center overflow-hidden rounded-lg bg-[var(--p2-surface-muted)]">
                      <img v-if="b.backup_path" :src="`/${b.backup_path}`" alt="" class="h-full w-full object-contain" />
                      <span v-else class="pointer-events-none origin-center" :style="{ transform: `scale(${Math.min(80 / (b.width || 300), 56 / (b.height || 250))})` }">
                        <iframe :src="bannerSrc(b)" :width="b.width || 300" :height="b.height || 250" frameborder="0" scrolling="no" sandbox="allow-scripts" tabindex="-1" class="block border-0" />
                      </span>
                    </span>
                    <span class="min-w-0 flex-1">
                      <span class="block font-mono text-sm font-semibold text-[var(--p2-text)]">{{ b.size ?? 'Banner' }}</span>
                      <span class="block truncate text-xs text-[var(--p2-text-muted)]">
                        {{ b.folder || 'Top folder' }}<template v-if="b.backup_name"> · {{ b.backup_name }}</template>
                      </span>
                    </span>
                    <span v-if="b.backup_path" class="inline-flex items-center gap-1 text-xs font-medium text-emerald-600"><Check class="h-3.5 w-3.5" /> Backup</span>
                    <label
                      class="inline-flex cursor-pointer items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-medium text-[var(--p2-text)] transition hover:border-[var(--p2-accent)]"
                      :style="{ borderColor: 'var(--p2-border)' }"
                    >
                      <Loader2 v-if="uploading[b.id]" class="h-3.5 w-3.5 animate-spin" />
                      <Upload v-else class="h-3.5 w-3.5" />
                      {{ b.backup_path ? 'Replace' : 'Upload backup' }}
                      <input :id="`backup-${b.id}`" type="file" accept="image/jpeg,image/png,image/gif" class="sr-only" @change="uploadBackup(b, $event)" />
                    </label>
                  </li>
                </ul>
              </template>
            </div>

            <!-- 3 preview -->
            <div v-else-if="step === 2">
              <p class="mb-3 text-sm text-[var(--p2-text-muted)]">
                Exactly what the client downloads: {{ plan.bundles.length === 1 ? 'one zip' : `${plan.bundles.length} zips, one per Version` }}.
              </p>
              <div class="space-y-3">
                <div v-for="b in tree" :key="b.bundle" class="rounded-2xl border p-4 font-mono text-[13px]" :style="{ borderColor: 'var(--p2-border)', background: 'var(--p2-surface)' }">
                  <p class="flex items-center gap-2 font-semibold text-[var(--p2-text)]"><FileArchive class="h-4 w-4 text-[var(--p2-accent)]" /> {{ b.bundle }}.zip</p>
                  <p class="flex items-center gap-2 text-[var(--p2-text-muted)]" style="padding-left: 1.1rem"><Folder class="h-4 w-4 text-[var(--p2-text-subtle)]" /> {{ b.bundle }}/</p>
                  <div v-for="g in b.folders" :key="g.folder">
                    <p v-if="g.folder" class="flex items-center gap-2 text-[var(--p2-text)]" style="padding-left: 2.2rem">
                      <Folder class="h-4 w-4 text-[var(--p2-text-subtle)]" /> {{ g.folder }}/
                    </p>
                    <p
                      v-for="f in g.files"
                      :key="f.name + f.kind"
                      class="flex items-center gap-2 py-0.5"
                      :class="f.kind === 'main' ? 'text-[var(--p2-text)]' : 'text-[var(--p2-text-muted)]'"
                      :style="{ paddingLeft: g.folder ? '3.3rem' : '2.2rem' }"
                    >
                      <component :is="iconFor(f)" class="h-4 w-4 shrink-0 text-[var(--p2-text-subtle)]" />
                      <span class="break-all">{{ f.name }}</span>
                    </p>
                  </div>
                </div>
              </div>
            </div>

            <!-- 4 create -->
            <div v-else class="space-y-4">
              <div>
                <label for="deliver-name" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-[var(--p2-text-muted)]">Transfer name</label>
                <input id="deliver-name" v-model="transferName" class="w-full rounded-xl border px-3 py-2 text-sm text-[var(--p2-text)]" :style="{ borderColor: 'var(--p2-border)', background: 'var(--p2-surface)' }" />
              </div>
              <div>
                <label for="deliver-client" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-[var(--p2-text-muted)]">Client</label>
                <input id="deliver-client" v-model="clientName" class="w-full rounded-xl border px-3 py-2 text-sm text-[var(--p2-text)]" :style="{ borderColor: 'var(--p2-border)', background: 'var(--p2-surface)' }" />
              </div>
              <p class="text-xs text-[var(--p2-text-muted)]">
                Creating approves <span class="font-semibold text-[var(--p2-text)]">{{ feedback.name }}</span> and builds
                {{ plan.bundles.length === 1 ? 'one zip' : `${plan.bundles.length} zips` }} holding {{ plan.items.length }} files.
              </p>
            </div>
          </div>

          <!-- footer -->
          <footer v-if="!created" class="flex items-center gap-2 border-t px-6 py-4" :style="{ borderColor: 'var(--p2-hairline)' }">
            <button v-if="step > 0" type="button" class="inline-flex items-center gap-1 rounded-full px-4 py-2 text-xs font-medium text-[var(--p2-text-muted)] hover:text-[var(--p2-text)]" @click="back">
              <ChevronLeft class="h-3.5 w-3.5" /> Back
            </button>
            <template v-if="step === 3 && missingCount">
              <span class="ml-auto text-xs text-amber-600">{{ missingCount }} backup{{ missingCount === 1 ? '' : 's' }} missing</span>
              <button type="button" class="rounded-full px-3 py-2 text-xs font-medium text-[var(--p2-accent)]" @click="goTo(1)">Go to Backups</button>
            </template>
            <button
              v-if="step < 3"
              type="button"
              :disabled="!canNext"
              class="ml-auto inline-flex h-9 items-center gap-1 rounded-full px-5 text-xs font-semibold transition disabled:opacity-40"
              :style="{ background: 'var(--p2-accent)', color: 'var(--dw-on-accent, #fff)' }"
              @click="next"
            >
              Next <ChevronRight class="h-3.5 w-3.5" />
            </button>
            <button
              v-else
              type="button"
              :disabled="creating || !canCreate"
              :class="missingCount ? '' : 'ml-auto'"
              class="inline-flex h-9 items-center gap-1.5 rounded-full bg-emerald-600 px-5 text-xs font-semibold text-white transition hover:bg-emerald-500 disabled:opacity-50"
              @click="create"
            >
              <Loader2 v-if="creating" class="h-3.5 w-3.5 animate-spin" />
              <PackageCheck v-else class="h-3.5 w-3.5" />
              {{ creating ? 'Building…' : 'Approve & create transfer' }}
            </button>
          </footer>
          <footer v-else class="flex justify-end border-t px-6 py-4" :style="{ borderColor: 'var(--p2-hairline)' }">
            <button type="button" class="rounded-full px-5 py-2 text-xs font-semibold text-[var(--p2-text)]" @click="emit('update:open', false)">Done</button>
          </footer>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<style scoped>
.drop {
  border-color: var(--p2-border);
  background: var(--p2-surface);
}
.drop:hover,
.drop-on {
  border-color: var(--p2-accent);
  background: var(--p2-accent-soft);
}
.opt {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.85rem 1rem;
  border-radius: 1rem;
  border: 1px solid var(--p2-border);
  background: var(--p2-surface);
  cursor: pointer;
  transition: border-color 200ms ease, background 200ms ease, box-shadow 200ms ease;
}
.opt:hover {
  border-color: var(--p2-border-strong);
}
.opt:has(input:focus-visible) {
  box-shadow: 0 0 0 3px var(--p2-accent-soft);
}
.opt-on {
  border-color: var(--p2-accent);
  background: var(--p2-accent-soft);
}
.opt-off {
  opacity: 0.5;
  cursor: not-allowed;
}
.tick {
  display: grid;
  place-items: center;
  flex-shrink: 0;
  width: 1.35rem;
  height: 1.35rem;
  border-radius: 0.45rem;
  border: 1.5px solid var(--p2-border-strong);
  color: transparent;
  transition: background 180ms ease, border-color 180ms ease, color 180ms ease, transform 180ms cubic-bezier(0.34, 1.56, 0.64, 1);
}
.opt-on .tick {
  background: var(--p2-accent);
  border-color: var(--p2-accent);
  color: var(--dw-on-accent, #fff);
  transform: scale(1.08);
}
.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.2s ease;
}
.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}
.pop-enter-active,
.pop-leave-active {
  transition: opacity 0.2s ease, transform 0.25s cubic-bezier(0.22, 1, 0.36, 1);
}
.pop-enter-from,
.pop-leave-to {
  opacity: 0;
  transform: scale(0.98);
}
</style>
