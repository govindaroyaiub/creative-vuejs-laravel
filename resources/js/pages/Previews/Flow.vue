<script setup lang="ts">
/**
 * PROTOTYPE: /previews/flow/{slug}
 *
 * A preview as a flow on a clean, zoomable canvas. Per project:
 *  - the journey, left to right: Storyboard (optional) -> Round 1 -> Round 2 ...
 *  - the open step's contents branching down: Versions -> Sets -> creatives
 * Curved arrows connect what belongs to what. One step is open at a time
 * (the active round on load).
 *
 * Two densities: Overview (small true-shape thumbnails) and Full size (every
 * creative at real size: live banners, GIFs, video). Full size opens fitted
 * to the screen; zoom with the pill or ctrl/cmd + scroll, pan by scrolling.
 *
 * Switching project / step only changes this page and the URL; nothing is
 * written for other viewers.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Head } from '@inertiajs/vue3'
import { Sun, Moon, Check, Clapperboard, LayoutGrid, Maximize, Minus, Plus, ScanSearch } from 'lucide-vue-next'
import FlowThumb from './Flow/FlowThumb.vue'
import FlowCreative from './Flow/FlowCreative.vue'
import FlowViewer from './Flow/FlowViewer.vue'

const props = defineProps<{
  preview: { id: number; name: string; slug: string }
  client: { id: number; name: string; logo: string | null } | null
  accent: string | null
  isPlanetNine: boolean
  projects: any[]
}>()

// ---- Selection (kept in the URL, never written to the server) -----------
const params = new URLSearchParams(typeof window !== 'undefined' ? window.location.search : '')
const projectId = ref<number | null>(
  Number(params.get('project')) || props.projects.find((p) => p.is_active)?.id || props.projects[0]?.id || null,
)
const project = computed(() => props.projects.find((p) => p.id === projectId.value) ?? props.projects[0] ?? null)
const steps = computed<any[]>(() => project.value?.steps ?? [])

const defaultStep = (p: any) => {
  const rounds = (p?.steps ?? []).filter((s: any) => !s.is_storyboard)
  return (rounds.find((s: any) => s.is_active) ?? rounds[rounds.length - 1] ?? p?.steps?.[0])?.id ?? null
}
const stepId = ref<number | null>(Number(params.get('step')) || defaultStep(project.value))
const openStep = computed(() => steps.value.find((s) => s.id === stepId.value) ?? null)
const mode = ref<'overview' | 'full'>(params.get('view') === 'full' ? 'full' : 'overview')

const pickProject = (id: number) => {
  if (id === projectId.value) return
  projectId.value = id
  stepId.value = defaultStep(project.value)
}
const pickStep = (id: number) => (stepId.value = id)

watch([projectId, stepId, mode], () => {
  const q = new URLSearchParams()
  if (projectId.value) q.set('project', String(projectId.value))
  if (stepId.value) q.set('step', String(stepId.value))
  if (mode.value === 'full') q.set('view', 'full')
  window.history.replaceState(window.history.state, '', `${window.location.pathname}?${q}`)
})

// ---- Labels ----------------------------------------------------------------
const assetsIn = (step: any): any[] => step.versions.flatMap((v: any) => v.sets.flatMap((s: any) => s.assets))
const plural = (n: number, w: string) => `${n} ${w}${n === 1 ? '' : 's'}`
const roundNumber = (step: any) => steps.value.filter((s) => !s.is_storyboard).indexOf(step) + 1
const stepTitle = (step: any) => (step.is_storyboard ? step.name || 'Storyboard' : step.name || `Round ${roundNumber(step)}`)
const stepDetail = (step: any) => {
  const n = assetsIn(step).length
  if (step.is_storyboard) return plural(n, 'panel')
  return `${plural(step.versions.length, 'version')} · ${plural(n, 'creative')}`
}
const lastRound = computed(() => [...steps.value].reverse().find((s) => !s.is_storyboard) ?? null)
const versionCount = (v: any) => v.sets.reduce((n: number, s: any) => n + s.assets.length, 0)
const versionLetter = (i: number) => String.fromCharCode(65 + (i % 26))
const sizesOf = (assets: any[]) => {
  const seen = new Set<string>()
  for (const a of assets) if (a.width && a.height) seen.add(`${a.width}×${a.height}`)
  return [...seen]
}
const typeWord = computed(
  () => ({ banner: 'banner', gif: 'GIF', video: 'video', social: 'image' })[project.value?.type as string] ?? 'creative',
)
const fmtDate = (d: string | null) =>
  d ? new Date(d).toLocaleDateString(undefined, { day: 'numeric', month: 'short' }) : ''

// ---- Theme -------------------------------------------------------------------
const dark = ref(false)
onMounted(() => {
  try {
    dark.value = localStorage.getItem('flow-theme') === 'dark'
  } catch {
    /* ignore */
  }
})
const toggleTheme = () => {
  dark.value = !dark.value
  try {
    localStorage.setItem('flow-theme', dark.value ? 'dark' : 'light')
  } catch {
    /* ignore */
  }
}
const accent = computed(() => props.accent || '#4f46e5')

// ---- Canvas: natural size, zoom, fit -------------------------------------------
const viewport = ref<HTMLElement | null>(null)
const canvas = ref<HTMLElement | null>(null)
const nat = ref({ w: 0, h: 0 })
const scale = ref(1)
const STEPS = [0.25, 0.33, 0.5, 0.67, 0.75, 0.9, 1, 1.25, 1.5]
const fitScale = () => {
  const vw = (viewport.value?.clientWidth ?? 0) - 32
  return nat.value.w && vw > 0 ? Math.max(0.2, Math.min(1, vw / nat.value.w)) : 1
}
const fit = () => (scale.value = fitScale())
const zoom = (dir: 1 | -1) => {
  const cur = scale.value
  const next = dir > 0 ? STEPS.find((s) => s > cur + 0.001) : [...STEPS].reverse().find((s) => s < cur - 0.001)
  if (next) scale.value = next
}
const pct = computed(() => `${Math.round(scale.value * 100)}%`)
const onWheel = (e: WheelEvent) => {
  if (!(e.ctrlKey || e.metaKey)) return
  e.preventDefault()
  scale.value = Math.max(0.2, Math.min(1.5, +(scale.value * (e.deltaY > 0 ? 0.9 : 1.1)).toFixed(3)))
}

// ---- Arrows ------------------------------------------------------------------
const els = new Map<string, HTMLElement>()
const reg = (key: string) => (el: any) => {
  if (el) els.set(key, (el.$el ?? el) as HTMLElement)
  else els.delete(key)
}
interface Arrow {
  id: string
  d: string
  kind: 'journey' | 'branch'
}
const arrows = ref<Arrow[]>([])
const drawKey = ref(0)

/** Element box in canvas coordinates (before zoom). */
const box = (key: string) => {
  const el = els.get(key)
  const c = canvas.value
  if (!el || !c) return null
  const r = el.getBoundingClientRect()
  const cr = c.getBoundingClientRect()
  const s = scale.value || 1
  return { x: (r.left - cr.left) / s, y: (r.top - cr.top) / s, w: r.width / s, h: r.height / s }
}
const down = (a: any, b: any) => {
  const x1 = a.x + a.w / 2
  const y1 = a.y + a.h
  const x2 = b.x + b.w / 2
  const y2 = b.y - 6
  const m = (y1 + y2) / 2
  return `M ${x1} ${y1} C ${x1} ${m}, ${x2} ${m}, ${x2} ${y2}`
}
const across = (a: any, b: any) => {
  const x1 = a.x + a.w
  const y1 = a.y + a.h / 2
  const x2 = b.x - 6
  const y2 = b.y + b.h / 2
  const m = (x1 + x2) / 2
  return `M ${x1} ${y1} C ${m} ${y1}, ${m} ${y2}, ${x2} ${y2}`
}

const measure = () => {
  const c = canvas.value
  if (!c) return
  nat.value = { w: c.offsetWidth, h: c.offsetHeight }
  const out: Arrow[] = []
  steps.value.forEach((s, i) => {
    const next = steps.value[i + 1]
    const a = next && box(`step-${s.id}`)
    const b = next && box(`step-${next.id}`)
    if (a && b) out.push({ id: `j-${s.id}`, d: across(a, b), kind: 'journey' })
  })
  const st = openStep.value
  const from = st && box(`step-${st.id}`)
  if (st && from) {
    if (st.is_storyboard) {
      const sheet = box('sheet')
      if (sheet) out.push({ id: 'b-sheet', d: down(from, sheet), kind: 'branch' })
    } else {
      for (const v of st.versions) {
        const vb = box(`ver-${v.id}`)
        if (!vb) continue
        out.push({ id: `b-v${v.id}`, d: down(from, vb), kind: 'branch' })
        for (const s of v.sets) {
          const sb = box(`set-${s.id}`)
          if (sb) out.push({ id: `b-s${s.id}`, d: down(vb, sb), kind: 'branch' })
        }
      }
    }
  }
  arrows.value = out
}

const redraw = async (refit = false) => {
  await nextTick()
  requestAnimationFrame(() => {
    measure()
    if (refit) fit()
    drawKey.value++
  })
}

let ro: ResizeObserver | null = null
onMounted(() => {
  ro = new ResizeObserver(() => measure())
  if (canvas.value) ro.observe(canvas.value)
  window.addEventListener('resize', measure)
  redraw(mode.value === 'full')
})
onBeforeUnmount(() => {
  ro?.disconnect()
  window.removeEventListener('resize', measure)
})
watch([projectId, stepId], () => redraw(mode.value === 'full'))
watch(mode, (m) => {
  if (m === 'overview') scale.value = 1
  redraw(m === 'full')
})

// ---- Viewer --------------------------------------------------------------------
const viewer = ref<{ items: any[]; index: number; context: string } | null>(null)
const open = (items: any[], index: number, context: string) => (viewer.value = { items, index, context })
const setContext = (s: any, si: number) => `${stepTitle(openStep.value)} · ${s.name || `Set ${si + 1}`}`
</script>

<template>
  <Head :title="preview.name" />

  <div class="flow-root flex h-screen flex-col" :class="dark ? 'flow-dark' : ''" :style="{ '--flow-accent': accent }">
    <!-- Header: who and what -->
    <header class="flex shrink-0 items-center gap-3 px-6 pb-3 pt-5 sm:px-10">
      <img v-if="client?.logo" :src="`/logos/${client.logo}`" :alt="client.name" class="h-7 w-auto max-w-[7rem] object-contain" />
      <span v-if="client?.logo" class="h-5 w-px bg-[var(--flow-line)]" aria-hidden="true" />
      <div class="min-w-0">
        <h1 class="truncate text-[15px] font-semibold tracking-tight">{{ preview.name }}</h1>
        <p v-if="client?.name" class="truncate text-[12px] text-[var(--flow-muted)]">{{ client.name }}</p>
      </div>

      <!-- Project switcher, centred -->
      <nav v-if="projects.length > 1" class="mx-auto hidden md:block" aria-label="Projects">
        <div class="switcher inline-flex gap-1 rounded-full p-1">
          <button
            v-for="p in projects"
            :key="p.id"
            type="button"
            class="whitespace-nowrap rounded-full px-4 py-1.5 text-[13px] font-medium transition"
            :class="p.id === project?.id ? 'switch-on' : 'text-[var(--flow-muted)] hover:text-[var(--flow-text)]'"
            :aria-current="p.id === project?.id ? 'true' : undefined"
            @click="pickProject(p.id)"
          >
            {{ p.name }}
          </button>
        </div>
      </nav>

      <button
        type="button"
        class="icon-btn ml-auto md:ml-0"
        :aria-label="dark ? 'Light mode' : 'Dark mode'"
        :title="dark ? 'Light mode' : 'Dark mode'"
        @click="toggleTheme"
      >
        <Sun v-if="dark" class="h-4 w-4" />
        <Moon v-else class="h-4 w-4" />
      </button>
    </header>
    <!-- switcher on small screens -->
    <nav v-if="projects.length > 1" class="flex justify-center px-4 pb-2 md:hidden" aria-label="Projects">
      <div class="switcher inline-flex max-w-full gap-1 overflow-x-auto rounded-full p-1">
        <button
          v-for="p in projects"
          :key="p.id"
          type="button"
          class="whitespace-nowrap rounded-full px-3 py-1.5 text-[12px] font-medium"
          :class="p.id === project?.id ? 'switch-on' : 'text-[var(--flow-muted)]'"
          @click="pickProject(p.id)"
        >
          {{ p.name }}
        </button>
      </div>
    </nav>

    <!-- The canvas: scroll to pan, ctrl/cmd + scroll to zoom -->
    <main ref="viewport" class="relative min-h-0 flex-1 overflow-auto" @wheel="onWheel">
      <div class="mx-auto" :style="{ width: `${nat.w * scale}px`, height: `${nat.h * scale}px` }">
        <div
          ref="canvas"
          class="canvas relative w-max origin-top-left px-12 pb-40 pt-10"
          :style="{ transform: `scale(${scale})` }"
        >
          <!-- arrows -->
          <svg class="pointer-events-none absolute left-0 top-0" :width="nat.w" :height="nat.h" aria-hidden="true">
            <defs>
              <marker id="flow-head-j" viewBox="0 0 10 10" refX="6" refY="5" markerWidth="7" markerHeight="7" orient="auto">
                <path class="head-j" d="M 1 1.5 L 7 5 L 1 8.5" fill="none" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
              </marker>
              <marker id="flow-head-b" viewBox="0 0 10 10" refX="6" refY="5" markerWidth="7" markerHeight="7" orient="auto">
                <path class="head-b" d="M 1 1.5 L 7 5 L 1 8.5" fill="none" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
              </marker>
            </defs>
            <path
              v-for="a in arrows"
              :key="a.kind === 'journey' ? `${a.id}-p${projectId}` : `${a.id}-${drawKey}`"
              :d="a.d"
              pathLength="1"
              fill="none"
              :class="['arrow', a.kind === 'journey' ? 'arrow-journey' : 'arrow-branch']"
              :marker-end="a.kind === 'journey' ? 'url(#flow-head-j)' : 'url(#flow-head-b)'"
            />
          </svg>

          <p v-if="!project" class="text-center text-sm text-[var(--flow-muted)]">Nothing to show yet.</p>

          <!-- The journey -->
          <div v-else class="relative flex items-stretch justify-center gap-20">
            <button
              v-for="s in steps"
              :key="s.id"
              :ref="reg(`step-${s.id}`)"
              type="button"
              class="card step relative w-64 overflow-hidden text-left"
              :class="s.id === openStep?.id ? 'step-open' : ''"
              :aria-pressed="s.id === openStep?.id"
              @click="pickStep(s.id)"
            >
              <!-- a peek at what is inside -->
              <span class="peek pointer-events-none flex h-20 items-end gap-1.5 overflow-hidden px-3 pb-2.5 pt-3">
                <FlowThumb v-for="a in assetsIn(s).slice(0, 6)" :key="a.id" :asset="a" :height="44" still />
                <span v-if="!assetsIn(s).length" class="self-center text-[11px] text-[var(--flow-muted)]">Empty</span>
              </span>
              <span class="block px-4 pb-3.5 pt-3">
                <span class="flex items-center gap-1.5 text-[10px] font-semibold uppercase tracking-[0.16em] text-[var(--flow-muted)]">
                  <Clapperboard v-if="s.is_storyboard" class="h-3 w-3" />
                  {{ s.is_storyboard ? 'Concept' : `Round ${roundNumber(s)}` }}
                  <span class="ml-auto font-normal normal-case tracking-normal">{{ fmtDate(s.created_at) }}</span>
                </span>
                <span class="mt-1 block truncate text-[15px] font-semibold tracking-tight">{{ stepTitle(s) }}</span>
                <span class="mt-0.5 flex items-center gap-2 text-[12px] text-[var(--flow-muted)]">
                  {{ stepDetail(s) }}
                  <span v-if="s.is_delivered && !s.is_storyboard" class="badge badge-ok ml-auto"><Check class="h-3 w-3" /> Delivered</span>
                  <span v-else-if="s.is_approved && !s.is_storyboard" class="badge badge-ok ml-auto"><Check class="h-3 w-3" /> Approved</span>
                  <span v-else-if="s === lastRound" class="badge badge-new ml-auto">Latest</span>
                </span>
              </span>
            </button>
          </div>

          <!-- The open step's contents -->
          <Transition name="branch" mode="out-in" @after-enter="redraw(mode === 'full')">
            <div v-if="openStep" :key="`${project?.id}-${openStep.id}`" class="mt-24 flex items-start justify-center gap-16">
              <!-- Storyboard: the panels in order -->
              <div v-if="openStep.is_storyboard" :ref="reg('sheet')" class="card sheet p-6">
                <div class="mb-5 flex items-baseline justify-between gap-6">
                  <span class="flex items-center gap-1.5 text-[10px] font-semibold uppercase tracking-[0.16em] text-[var(--flow-muted)]">
                    <Clapperboard class="h-3 w-3" /> Storyboard
                  </span>
                  <span class="text-[12px] text-[var(--flow-muted)]">{{ stepDetail(openStep) }}</span>
                </div>
                <div class="grid gap-x-6 gap-y-5" :class="mode === 'full' ? 'grid-cols-2' : 'grid-cols-3'">
                  <div v-for="(a, i) in assetsIn(openStep)" :key="a.id" :style="{ width: mode === 'full' ? '420px' : '224px' }">
                    <span class="mb-1 block font-mono text-[11px] font-bold tabular-nums">{{ String(i + 1).padStart(2, '0') }}</span>
                    <FlowThumb
                      :asset="a"
                      :height="Math.round((mode === 'full' ? 420 : 224) * ((a.height || 9) / (a.width || 16)))"
                      @open="open(assetsIn(openStep), i, 'Storyboard')"
                    />
                    <span class="mt-1.5 block text-[12px] leading-snug text-[var(--flow-muted)]">{{ a.name }}</span>
                  </div>
                </div>
              </div>

              <!-- Versions, each with its Sets below -->
              <template v-else>
                <p v-if="!openStep.versions.length" class="text-sm text-[var(--flow-muted)]">This round is empty.</p>
                <div v-for="(v, vi) in openStep.versions" :key="v.id" class="flex flex-col items-center">
                  <div :ref="reg(`ver-${v.id}`)" class="card flex w-64 items-center gap-3 px-4 py-3">
                    <span class="avatar grid h-9 w-9 shrink-0 place-items-center rounded-xl text-[14px] font-bold">{{ versionLetter(vi) }}</span>
                    <span class="min-w-0">
                      <span class="block text-[10px] font-semibold uppercase tracking-[0.16em] text-[var(--flow-muted)]">Version {{ vi + 1 }}</span>
                      <span v-if="v.name" class="block truncate text-[14px] font-semibold tracking-tight">{{ v.name }}</span>
                      <span class="block text-[12px] text-[var(--flow-muted)]">{{ plural(v.sets.length, 'set') }} · {{ plural(versionCount(v), typeWord) }}</span>
                    </span>
                  </div>

                  <div class="mt-16 flex items-start justify-center gap-10">
                    <div v-for="(s, si) in v.sets" :key="s.id" :ref="reg(`set-${s.id}`)" class="card set p-5">
                      <div class="mb-4 flex items-start justify-between gap-6">
                        <span class="min-w-0">
                          <span class="block text-[10px] font-semibold uppercase tracking-[0.16em] text-[var(--flow-muted)]">Set {{ si + 1 }}</span>
                          <span v-if="s.name" class="block truncate text-[14px] font-semibold tracking-tight">{{ s.name }}</span>
                        </span>
                        <span class="flex max-w-[16rem] flex-wrap justify-end gap-1">
                          <span v-for="z in sizesOf(s.assets)" :key="z" class="size-tag font-mono tabular-nums">{{ z }}</span>
                        </span>
                      </div>

                      <p v-if="!s.assets.length" class="text-[12px] text-[var(--flow-muted)]">Empty</p>

                      <!-- Overview: small true-shape thumbnails -->
                      <div v-else-if="mode === 'overview'" class="flex max-w-[28rem] flex-wrap items-end gap-2.5">
                        <FlowThumb v-for="(a, ai) in s.assets" :key="a.id" :asset="a" @open="open(s.assets, ai, setContext(s, si))" />
                      </div>

                      <!-- Full size: every creative at real size, bottom-aligned like a contact sheet -->
                      <div v-else class="flex max-w-[1240px] flex-wrap items-end gap-6">
                        <FlowCreative v-for="(a, ai) in s.assets" :key="a.id" :asset="a" @open="open(s.assets, ai, setContext(s, si))" />
                      </div>
                    </div>
                  </div>
                </div>
              </template>
            </div>
          </Transition>
        </div>
      </div>
    </main>

    <!-- Floating controls: density + zoom -->
    <div class="pointer-events-none fixed inset-x-0 bottom-6 z-30 flex justify-center">
      <div class="dock pointer-events-auto flex items-center gap-1 rounded-full p-1.5">
        <button type="button" class="dock-btn" :class="mode === 'overview' ? 'dock-on' : ''" :aria-pressed="mode === 'overview'" @click="mode = 'overview'">
          <LayoutGrid class="h-3.5 w-3.5" /> Overview
        </button>
        <button type="button" class="dock-btn" :class="mode === 'full' ? 'dock-on' : ''" :aria-pressed="mode === 'full'" @click="mode = 'full'">
          <Maximize class="h-3.5 w-3.5" /> Full size
        </button>
        <span class="mx-1 h-5 w-px bg-[var(--flow-line)]" aria-hidden="true" />
        <button type="button" class="dock-icon" aria-label="Zoom out" title="Zoom out" @click="zoom(-1)"><Minus class="h-3.5 w-3.5" /></button>
        <button type="button" class="dock-pct font-mono tabular-nums" title="Actual size" @click="scale = 1">{{ pct }}</button>
        <button type="button" class="dock-icon" aria-label="Zoom in" title="Zoom in" @click="zoom(1)"><Plus class="h-3.5 w-3.5" /></button>
        <button type="button" class="dock-icon" aria-label="Fit to screen" title="Fit to screen" @click="fit"><ScanSearch class="h-3.5 w-3.5" /></button>
      </div>
    </div>

    <FlowViewer
      v-if="viewer"
      v-model:index="viewer.index"
      :items="viewer.items"
      :context="viewer.context"
      @close="viewer = null"
    />
  </div>
</template>

<style scoped>
.flow-root {
  --flow-bg: #f6f6f3;
  --flow-card: #ffffff;
  --flow-sunk: #efefeb;
  --flow-stage: #f1f1f1; /* neutral behind creatives, every theme */
  --flow-line: rgb(15 15 20 / 0.09);
  --flow-arrow: rgb(15 15 20 / 0.24);
  --flow-text: #17171b;
  --flow-muted: #7a7a82;
  background: var(--flow-bg);
  color: var(--flow-text);
  transition: background-color 300ms ease, color 300ms ease;
}
.flow-dark {
  --flow-bg: #0e0e11;
  --flow-card: #18181c;
  --flow-sunk: #222228;
  --flow-stage: #1b1b1d;
  --flow-line: rgb(255 255 255 / 0.08);
  --flow-arrow: rgb(255 255 255 / 0.24);
  --flow-text: #f3f3f5;
  --flow-muted: #8d8d97;
}
/* Faint dot grid on the canvas only, so it zooms with the content. */
.canvas {
  background-image: radial-gradient(color-mix(in srgb, var(--flow-text) 7%, transparent) 1px, transparent 1px);
  background-size: 22px 22px;
}

.icon-btn {
  display: grid;
  place-items: center;
  height: 2.25rem;
  width: 2.25rem;
  border-radius: 9999px;
  border: 1px solid var(--flow-line);
  background: var(--flow-card);
  color: var(--flow-muted);
  transition: color 150ms ease;
}
.icon-btn:hover {
  color: var(--flow-text);
}
.switcher {
  background: var(--flow-card);
  border: 1px solid var(--flow-line);
  box-shadow: 0 1px 2px rgb(0 0 0 / 0.04);
}
.switch-on {
  background: var(--flow-text);
  color: var(--flow-bg);
}

.card {
  position: relative;
  border-radius: 1.125rem;
  border: 1px solid var(--flow-line);
  background: var(--flow-card);
  box-shadow:
    0 1px 2px rgb(0 0 0 / 0.04),
    0 14px 36px -22px rgb(0 0 0 / 0.3);
}
.peek {
  /* Neutral and solid: themes never tint what sits behind a creative. */
  background: var(--flow-stage);
  border-bottom: 1px solid var(--flow-line);
}
.step {
  transition:
    transform 250ms cubic-bezier(0.22, 1, 0.36, 1),
    border-color 250ms ease,
    box-shadow 250ms ease;
}
.step:hover {
  transform: translateY(-3px);
}
.step-open {
  border-color: var(--flow-accent);
  box-shadow:
    0 0 0 4px color-mix(in srgb, var(--flow-accent) 14%, transparent),
    0 18px 40px -20px rgb(0 0 0 / 0.38);
}
.avatar {
  background: color-mix(in srgb, var(--flow-accent) 14%, transparent);
  color: var(--flow-accent);
}
.size-tag {
  border-radius: 0.375rem;
  padding: 0.05rem 0.4rem;
  font-size: 10px;
  background: var(--flow-sunk);
  color: var(--flow-muted);
}
.badge {
  display: inline-flex;
  align-items: center;
  gap: 0.2rem;
  border-radius: 9999px;
  padding: 0.05rem 0.5rem;
  font-size: 10px;
  font-weight: 600;
}
.badge-ok {
  background: rgb(16 185 129 / 0.12);
  color: rgb(5 150 105);
}
.badge-new {
  background: color-mix(in srgb, var(--flow-accent) 14%, transparent);
  color: var(--flow-accent);
}

/* Floating dock */
.dock {
  background: color-mix(in srgb, var(--flow-card) 88%, transparent);
  border: 1px solid var(--flow-line);
  backdrop-filter: blur(12px);
  box-shadow: 0 12px 30px -14px rgb(0 0 0 / 0.35);
}
.dock-btn {
  display: inline-flex;
  align-items: center;
  gap: 0.375rem;
  height: 2rem;
  padding: 0 0.85rem;
  border-radius: 9999px;
  font-size: 12px;
  font-weight: 500;
  color: var(--flow-muted);
  transition: background 200ms ease, color 200ms ease;
}
.dock-btn:hover {
  color: var(--flow-text);
}
.dock-on {
  background: var(--flow-text);
  color: var(--flow-bg);
}
.dock-on:hover {
  color: var(--flow-bg);
}
.dock-icon {
  display: grid;
  place-items: center;
  height: 2rem;
  width: 2rem;
  border-radius: 9999px;
  color: var(--flow-muted);
  transition: background 150ms ease, color 150ms ease;
}
.dock-icon:hover {
  background: var(--flow-sunk);
  color: var(--flow-text);
}
.dock-pct {
  min-width: 3.25rem;
  height: 2rem;
  border-radius: 9999px;
  font-size: 11px;
  color: var(--flow-text);
}
.dock-pct:hover {
  background: var(--flow-sunk);
}

/* Arrows draw themselves in. */
.head-j {
  stroke: var(--flow-arrow);
}
.head-b {
  stroke: color-mix(in srgb, var(--flow-accent) 55%, transparent);
}
.arrow {
  stroke-linecap: round;
  stroke-dasharray: 1;
  stroke-dashoffset: 1;
  animation: draw 700ms cubic-bezier(0.22, 1, 0.36, 1) forwards;
}
.arrow-journey {
  stroke: var(--flow-arrow);
  stroke-width: 1.6;
}
.arrow-branch {
  stroke: color-mix(in srgb, var(--flow-accent) 55%, transparent);
  stroke-width: 1.4;
  animation-delay: 80ms;
}
@keyframes draw {
  to {
    stroke-dashoffset: 0;
  }
}

/* Branch contents fade and rise in; the old ones fade out first. */
.branch-enter-active {
  transition:
    opacity 380ms ease,
    transform 420ms cubic-bezier(0.22, 1, 0.36, 1);
}
.branch-leave-active {
  transition: opacity 160ms ease;
}
.branch-enter-from {
  opacity: 0;
  transform: translateY(14px);
}
.branch-leave-to {
  opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
  .arrow {
    animation: none;
    stroke-dashoffset: 0;
  }
  .branch-enter-active,
  .branch-leave-active {
    transition: opacity 120ms ease;
  }
  .branch-enter-from {
    transform: none;
  }
}
</style>
