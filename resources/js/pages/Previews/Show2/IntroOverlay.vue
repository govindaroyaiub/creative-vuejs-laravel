<script setup lang="ts">
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import {
  X, ArrowRight, ArrowLeft, Sparkles, Sparkle, FolderKanban, MessageSquare,
} from 'lucide-vue-next'

const props = defineProps<{
  open: boolean
  previewName: string
  clientName: string
  /** The person looking, when known (logged in, or a verified guest). */
  viewerName?: string | undefined
}>()

const emit = defineEmits<{
  (e: 'update:open', v: boolean): void
}>()

type Spot = { selector: string; text: string }
type TourStep = {
  mode: 'centered' | 'spotlight'
  /** Spotlight steps light up one or more areas at once, numbered. */
  spots?: Spot[]
  /** 'top' scrolls the page to the top first; a selector scrolls that into view. */
  focus?: string
  icon: any
  eyebrow: string
  title: string
  body: string
}

/**
 * Four steps on purpose: more and people stop reading. The two spotlight
 * steps light up three things each, numbered, explained in one card. A spot
 * whose element is not on the page is dropped (and a step with none left),
 * so e.g. the plain Show2 page, which has no comment buttons, gets a shorter
 * tour.
 */
const ALL_STEPS: TourStep[] = [
  {
    mode: 'centered',
    icon: Sparkle,
    eyebrow: 'Welcome',
    title: '',
    body: 'A 30-second tour of how to give feedback. Skip anytime.',
  },
  {
    mode: 'spotlight',
    focus: 'top',
    icon: FolderKanban,
    eyebrow: 'Find your way',
    title: 'Everything is in three places.',
    body: '',
    spots: [
      { selector: '[data-tour="projects"]', text: 'Projects: each part of the campaign, like banners or video.' },
      { selector: '[data-tour="rounds"]', text: 'Rounds: switch to an earlier round anytime.' },
      { selector: '[data-tour="assets"]', text: 'The creatives, shown as they will run.' },
    ],
  },
  {
    mode: 'spotlight',
    focus: '[data-tour="comment"]',
    icon: MessageSquare,
    eyebrow: 'Give feedback',
    title: 'Comment, look closer, approve.',
    body: '',
    spots: [
      { selector: '[data-tour="comment"]', text: 'Comment on any creative. Replies stay together.' },
      { selector: '[data-tour="review-mode"]', text: 'Open it big and compare it with earlier rounds.' },
      { selector: '[data-tour="approve-round"]', text: 'Happy with everything? Approve the whole round.' },
    ],
  },
  {
    mode: 'centered',
    icon: Sparkles,
    eyebrow: 'Ready',
    title: "You're all set.",
    body: 'When the final files are ready, they appear at the bottom right.',
  },
]

/** The first match that is actually on screen (hidden copies are skipped). */
const visibleEl = (selector: string): HTMLElement | null => {
  for (const el of Array.from(document.querySelectorAll<HTMLElement>(selector))) {
    if (el.getClientRects().length && el.offsetWidth > 0 && el.offsetHeight > 0) return el
  }
  return null
}

const visibleSteps = ref<TourStep[]>([])
const stepIdx = ref(0)
/** The lit-up areas of the current step, in viewport coordinates. */
const holes = ref<{ x: number; y: number; w: number; h: number; n: number }[]>([])
const vw = ref(0)
const vh = ref(0)

const currentStep = computed(() => visibleSteps.value[stepIdx.value] ?? null)
const totalSteps = computed(() => visibleSteps.value.length)
const isCentered = computed(() => currentStep.value?.mode === 'centered')
/** The spots of this step that are on the page, renumbered 1, 2, 3. */
const currentSpots = computed(() => (currentStep.value?.spots ?? []).filter((sp) => visibleEl(sp.selector)))

const buildSteps = () => {
  visibleSteps.value = ALL_STEPS.filter((s) => s.mode === 'centered' || (s.spots ?? []).some((sp) => visibleEl(sp.selector)))
}

const PAD = 8

const measure = () => {
  if (typeof window === 'undefined') return
  vw.value = window.innerWidth
  vh.value = window.innerHeight
  const s = currentStep.value
  if (!s || s.mode !== 'spotlight') {
    holes.value = []
    return
  }

  // Bring the step's area on screen first, only when it is not already.
  if (s.focus === 'top') {
    if (window.scrollY > 0) window.scrollTo({ top: 0, behavior: 'auto' })
  } else if (s.focus) {
    const f = visibleEl(s.focus)
    const r = f?.getBoundingClientRect()
    if (f && r && (r.top < 80 || r.bottom > vh.value - 40)) f.scrollIntoView({ block: 'center', behavior: 'auto' })
  }

  holes.value = currentSpots.value
    .map((sp, i) => {
      const el = visibleEl(sp.selector)
      if (!el) return null
      const r = el.getBoundingClientRect()
      // Clip to the screen: a tall area (the creatives) is lit only where visible.
      const x = Math.max(4, r.left - PAD)
      const y = Math.max(4, r.top - PAD)
      const right = Math.min(vw.value - 4, r.right + PAD)
      const bottom = Math.min(vh.value - 4, r.bottom + PAD)
      return right > x && bottom > y ? { x, y, w: right - x, h: bottom - y, n: i + 1 } : null
    })
    .filter((h): h is { x: number; y: number; w: number; h: number; n: number } => !!h)
}

watch(() => props.open, (v) => {
  if (v) {
    stepIdx.value = 0
    buildSteps()
    nextTick(measure)
  }
})

watch(stepIdx, () => nextTick(measure))

const close = () => {
  emit('update:open', false)
  window.setTimeout(() => { stepIdx.value = 0 }, 320)
}

const next = () => {
  if (stepIdx.value < totalSteps.value - 1) stepIdx.value += 1
  else close()
}

const prev = () => {
  if (stepIdx.value > 0) stepIdx.value -= 1
}

const onKey = (e: KeyboardEvent) => {
  if (!props.open) return
  if (e.key === 'Escape') { e.preventDefault(); close() }
  else if (e.key === 'ArrowRight' || e.key === 'Enter') { e.preventDefault(); next() }
  else if (e.key === 'ArrowLeft') { e.preventDefault(); prev() }
}

const onResize = () => measure()

onMounted(() => {
  document.addEventListener('keydown', onKey)
  window.addEventListener('resize', onResize)
  document.addEventListener('scroll', onResize, true)
})
onUnmounted(() => {
  document.removeEventListener('keydown', onKey)
  window.removeEventListener('resize', onResize)
  document.removeEventListener('scroll', onResize, true)
})

// ---- Card placement ----------------------------------------------------
const CARD_W = 380
const CARD_EST_H = 240
const GAP = 16

/**
 * Beside the lit-up areas when there is room (right, left, below, above
 * their combined box); otherwise floating at the bottom centre.
 */
const cardStyle = computed(() => {
  const hs = holes.value
  if (!hs.length || !vw.value) return null
  const w = Math.min(CARD_W, vw.value - 32)
  const box = {
    x: Math.min(...hs.map((h) => h.x)),
    y: Math.min(...hs.map((h) => h.y)),
    r: Math.max(...hs.map((h) => h.x + h.w)),
    b: Math.max(...hs.map((h) => h.y + h.h)),
  }
  const midY = Math.max(16, Math.min((box.y + box.b) / 2 - CARD_EST_H / 2, vh.value - CARD_EST_H - 16))
  const midX = Math.max(16, Math.min((box.x + box.r) / 2 - w / 2, vw.value - w - 16))
  if (vw.value - box.r - GAP >= w + 16) return { left: `${box.r + GAP}px`, top: `${midY}px`, width: `${w}px` }
  if (box.x - GAP >= w + 16) return { left: `${box.x - GAP - w}px`, top: `${midY}px`, width: `${w}px` }
  if (vh.value - box.b - GAP >= CARD_EST_H) return { left: `${midX}px`, top: `${box.b + GAP}px`, width: `${w}px` }
  if (box.y - GAP >= CARD_EST_H) return { left: `${midX}px`, top: `${box.y - GAP - CARD_EST_H}px`, width: `${w}px` }
  return { left: `${(vw.value - w) / 2}px`, bottom: '24px', width: `${w}px` }
})

// "Hello, Sarah." for someone we know (logged in, or a guest who verified
// their email); otherwise the client: "Hello, De Bijenkorf."
const greeting = computed(() => props.viewerName?.trim().split(/\s+/)[0] || props.clientName?.trim() || 'there')
</script>

<template>
  <Transition name="tour-fade">
    <div
      v-if="open"
      class="fixed inset-0 z-[120]"
      role="dialog"
      aria-modal="true"
      aria-label="Welcome tour"
    >
      <!-- ====== Centered welcome / done ====== -->
      <template v-if="isCentered && currentStep">
        <div class="absolute inset-0 bg-zinc-950/75 backdrop-blur-xl" @click="close" />
        <div class="orbs absolute inset-0 overflow-hidden pointer-events-none">
          <div class="orb orb-1" />
          <div class="orb orb-2" />
          <div class="orb orb-3" />
        </div>

        <div class="absolute inset-0 flex items-center justify-center px-4">
          <Transition name="tour-card" mode="out-in">
            <div
              :key="stepIdx"
              class="relative w-full max-w-md overflow-hidden rounded-3xl border border-white/10 bg-zinc-950/85 p-7 shadow-[0_30px_120px_-20px_rgba(0,0,0,0.7)] backdrop-blur-2xl sm:p-9"
            >
              <button
                type="button"
                class="absolute right-3 top-3 grid h-9 w-9 place-items-center rounded-full text-zinc-400 transition hover:bg-white/10 hover:text-white"
                aria-label="Skip"
                @click="close"
              >
                <X class="h-4 w-4" />
              </button>

              <div class="text-center">
                <div class="mx-auto inline-flex items-center gap-1.5 rounded-full bg-white/[0.04] px-3 py-1 text-[10px] font-semibold uppercase tracking-[0.22em] text-zinc-300 ring-1 ring-white/10">
                  <component :is="currentStep.icon" class="h-3 w-3" :style="{ color: 'var(--p2-accent)' }" />
                  {{ currentStep.eyebrow }}
                </div>

                <!-- Welcome step (first centered) -->
                <template v-if="stepIdx === 0">
                  <h2 class="mt-7 text-balance text-4xl font-semibold leading-tight tracking-tight text-white sm:text-5xl">
                    Hello,
                    <span :style="{ color: 'color-mix(in srgb, var(--p2-accent) 65%, #ffffff)' }">{{ greeting }}</span>.
                  </h2>
                  <p class="mx-auto mt-4 max-w-md text-balance text-sm leading-relaxed text-zinc-300 sm:text-base">
                    Welcome to your review for
                    <span class="font-medium text-white">"{{ previewName }}"</span>.
                    {{ currentStep.body }}
                  </p>
                </template>

                <!-- Done step (last centered) -->
                <template v-else>
                  <div class="relative mx-auto mt-5 grid h-16 w-16 place-items-center">
                    <span
                      class="absolute h-16 w-16 animate-ping rounded-full opacity-25"
                      :style="{ background: 'var(--p2-accent-2)' }"
                    />
                    <span
                      class="relative grid h-12 w-12 place-items-center rounded-full text-white"
                      :style="{
                        background:
                          'var(--p2-accent)',
                        boxShadow:
                          '0 18px 50px -10px color-mix(in srgb, var(--p2-accent-2) 55%, transparent)',
                      }"
                    >
                      <Sparkles class="h-6 w-6" />
                    </span>
                  </div>
                  <h2 class="mt-5 text-balance text-3xl font-semibold tracking-tight text-white sm:text-4xl">
                    {{ currentStep.title }}
                  </h2>
                  <p class="mx-auto mt-3 max-w-sm text-sm leading-relaxed text-zinc-400">
                    {{ currentStep.body }}
                  </p>
                </template>
              </div>

              <div class="mt-7 flex items-center justify-between gap-3">
                <div class="flex items-center gap-1.5">
                  <span
                    v-for="i in totalSteps"
                    :key="i"
                    class="block h-1.5 rounded-full transition-all duration-300"
                    :class="i - 1 === stepIdx ? 'w-7' : 'w-1.5'"
                    :style="{
                      background: i - 1 === stepIdx
                        ? 'var(--p2-accent)'
                        : 'rgb(82 82 91 / 0.5)',
                    }"
                  />
                </div>
                <div class="flex items-center gap-2">
                  <button
                    v-if="stepIdx > 0"
                    type="button"
                    class="inline-flex items-center gap-1 rounded-lg px-3 py-2 text-xs font-medium text-zinc-400 transition hover:text-white"
                    @click="prev"
                  >
                    <ArrowLeft class="h-3.5 w-3.5" /> Back
                  </button>
                  <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-sm font-semibold text-white transition hover:opacity-95"
                    :style="{
                      background:
                        'var(--p2-accent)',
                      boxShadow:
                        '0 12px 36px -12px color-mix(in srgb, var(--p2-accent) 60%, transparent)',
                    }"
                    @click="next"
                  >
                    {{ stepIdx === 0 ? 'Take the tour' : 'Got it' }}
                    <ArrowRight class="h-3.5 w-3.5" />
                  </button>
                </div>
              </div>
            </div>
          </Transition>
        </div>
      </template>

      <!-- ====== Spotlight: one or more numbered areas ====== -->
      <template v-else-if="holes.length && currentStep">
        <!-- Dimmed screen with a rounded hole per area -->
        <svg class="fixed inset-0 h-full w-full" :width="vw" :height="vh" aria-hidden="true" @click="close">
          <defs>
            <mask id="tour-holes" maskUnits="userSpaceOnUse" x="0" y="0" :width="vw" :height="vh">
              <rect x="0" y="0" :width="vw" :height="vh" fill="white" />
              <rect v-for="h in holes" :key="h.n" :x="h.x" :y="h.y" :width="h.w" :height="h.h" rx="14" fill="black" class="hole" />
            </mask>
          </defs>
          <rect x="0" y="0" :width="vw" :height="vh" fill="rgba(9, 9, 11, 0.72)" mask="url(#tour-holes)" style="cursor: pointer" />
        </svg>

        <!-- A ring and a number on each area -->
        <template v-for="h in holes" :key="`ring-${h.n}`">
          <div class="ring-effect" :style="{ position: 'fixed', left: `${h.x}px`, top: `${h.y}px`, width: `${h.w}px`, height: `${h.h}px` }" />
          <span
            v-if="holes.length > 1"
            class="spot-badge"
            :style="{ left: `${Math.max(6, h.x - 10)}px`, top: `${Math.max(6, h.y - 10)}px` }"
          >{{ h.n }}</span>
        </template>

        <!-- One card explains them all -->
        <div class="tooltip-card" :style="{ position: 'fixed', ...cardStyle }">
          <button
            type="button"
            class="absolute right-2.5 top-2.5 grid h-7 w-7 place-items-center rounded-full text-zinc-400 transition hover:bg-white/10 hover:text-white"
            aria-label="Skip tour"
            @click="close"
          >
            <X class="h-3.5 w-3.5" />
          </button>

          <Transition name="tour-content" mode="out-in">
            <div :key="stepIdx" class="pr-7">
              <div class="inline-flex items-center gap-1.5 rounded-full bg-white/[0.05] px-2.5 py-0.5 text-[10px] font-semibold uppercase tracking-[0.18em] text-zinc-300 ring-1 ring-white/10">
                <component :is="currentStep.icon" class="h-3 w-3" :style="{ color: 'var(--p2-accent)' }" />
                {{ currentStep.eyebrow }}
              </div>
              <h3 class="mt-2.5 text-balance text-lg font-semibold tracking-tight text-white">
                {{ currentStep.title }}
              </h3>
              <ol v-if="currentSpots.length > 1" class="mt-3 space-y-2">
                <li v-for="(sp, i) in currentSpots" :key="sp.selector" class="flex items-start gap-2.5 text-sm leading-snug text-zinc-300">
                  <span class="spot-badge spot-badge-inline">{{ i + 1 }}</span>
                  <span>{{ sp.text }}</span>
                </li>
              </ol>
              <p v-else class="mt-1.5 text-sm leading-relaxed text-zinc-300">
                {{ currentSpots[0]?.text || currentStep.body }}
              </p>
            </div>
          </Transition>

          <div class="mt-4 flex items-center justify-between gap-3">
            <div class="flex items-center gap-1.5">
              <span
                v-for="i in totalSteps"
                :key="i"
                class="block h-1 rounded-full transition-all duration-300"
                :class="i - 1 === stepIdx ? 'w-5' : 'w-1'"
                :style="{ background: i - 1 === stepIdx ? 'var(--p2-accent)' : 'rgb(82 82 91 / 0.5)' }"
              />
            </div>
            <div class="flex items-center gap-1.5">
              <button
                v-if="stepIdx > 0"
                type="button"
                class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-medium text-zinc-400 transition hover:text-white"
                @click="prev"
              >
                <ArrowLeft class="h-3 w-3" /> Back
              </button>
              <button
                type="button"
                class="inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-xs font-semibold transition hover:opacity-95"
                :style="{ background: 'var(--p2-accent)', color: 'var(--p2-on-accent, #fff)' }"
                @click="next"
              >
                {{ stepIdx === totalSteps - 1 ? 'Done' : 'Next' }}
                <ArrowRight class="h-3 w-3" />
              </button>
            </div>
          </div>
        </div>
      </template>
    </div>
  </Transition>
</template>

<style scoped>
/* Outer fade */
.tour-fade-enter-active, .tour-fade-leave-active {
  transition: opacity 0.32s cubic-bezier(0.4, 0, 0.2, 1);
}
.tour-fade-enter-from, .tour-fade-leave-to {
  opacity: 0;
}

/* Centered card transition */
.tour-card-enter-active {
  transition: all 0.45s cubic-bezier(0.32, 0.72, 0, 1);
}
.tour-card-leave-active {
  transition: all 0.28s cubic-bezier(0.4, 0, 0.2, 1);
}
.tour-card-enter-from { opacity: 0; transform: translateY(14px) scale(0.97); }
.tour-card-leave-to   { opacity: 0; transform: translateY(-10px) scale(0.98); }

/* Tooltip content fade between steps (position itself is animated via CSS
   transitions on top/left/transform). */
.tour-content-enter-active, .tour-content-leave-active {
  transition: opacity 0.18s ease;
}
.tour-content-enter-from, .tour-content-leave-to {
  opacity: 0;
}

/* The holes in the dim layer slide between steps. */
.hole {
  transition: x 0.36s cubic-bezier(0.32, 0.72, 0, 1), y 0.36s cubic-bezier(0.32, 0.72, 0, 1),
    width 0.36s cubic-bezier(0.32, 0.72, 0, 1), height 0.36s cubic-bezier(0.32, 0.72, 0, 1);
}

/* Number on each lit-up area, and the same number in the card's list. */
.spot-badge {
  position: fixed;
  z-index: 2;
  display: grid;
  height: 22px;
  width: 22px;
  place-items: center;
  border-radius: 9999px;
  background: var(--p2-accent);
  color: var(--p2-on-accent, #fff);
  font-size: 12px;
  font-weight: 700;
  box-shadow: 0 0 0 3px rgba(9, 9, 11, 0.85);
  pointer-events: none;
}
.spot-badge-inline {
  position: static;
  flex-shrink: 0;
  height: 20px;
  width: 20px;
  font-size: 11px;
  box-shadow: none;
}

/* Spotlight outline */
.ring-effect {
  border-radius: 14px;
  border: 2px solid var(--p2-accent);
  box-shadow:
    0 0 0 4px color-mix(in srgb, var(--p2-accent) 22%, transparent),
    0 18px 50px -10px color-mix(in srgb, var(--p2-accent) 55%, transparent);
  pointer-events: none;
  transition:
    top 0.36s cubic-bezier(0.32, 0.72, 0, 1),
    left 0.36s cubic-bezier(0.32, 0.72, 0, 1),
    width 0.36s cubic-bezier(0.32, 0.72, 0, 1),
    height 0.36s cubic-bezier(0.32, 0.72, 0, 1);
  animation: ring-pulse 2.4s ease-in-out infinite;
}
@keyframes ring-pulse {
  0%, 100% { box-shadow:
    0 0 0 4px color-mix(in srgb, var(--p2-accent) 22%, transparent),
    0 18px 50px -10px color-mix(in srgb, var(--p2-accent) 55%, transparent); }
  50%      { box-shadow:
    0 0 0 8px color-mix(in srgb, var(--p2-accent) 12%, transparent),
    0 18px 50px -10px color-mix(in srgb, var(--p2-accent) 55%, transparent); }
}

/* Tooltip card */
.tooltip-card {
  background: rgba(9, 9, 11, 0.92);
  border: 1px solid rgba(255, 255, 255, 0.08);
  border-radius: 18px;
  padding: 18px 20px;
  box-shadow: 0 30px 80px -20px rgba(0, 0, 0, 0.6);
  backdrop-filter: blur(14px);
  -webkit-backdrop-filter: blur(14px);
  pointer-events: auto;
  transition:
    top 0.36s cubic-bezier(0.32, 0.72, 0, 1),
    left 0.36s cubic-bezier(0.32, 0.72, 0, 1),
    width 0.36s cubic-bezier(0.32, 0.72, 0, 1),
    transform 0.36s cubic-bezier(0.32, 0.72, 0, 1);
}

/* Drifting accent orbs: off. Solid colours only, no blurred glows. */
.orbs { pointer-events: none; display: none; }
.orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(70px);
  opacity: 0.5;
  animation: drift 14s ease-in-out infinite;
}
.orb-1 {
  width: 32rem; height: 32rem;
  top: -10rem; left: -10rem;
  background: var(--p2-accent);
}
.orb-2 {
  width: 26rem; height: 26rem;
  bottom: -8rem; right: -6rem;
  background: var(--p2-accent-2);
  animation-delay: -3s;
  animation-duration: 18s;
}
.orb-3 {
  width: 18rem; height: 18rem;
  top: 30%; right: 18%;
  background: var(--p2-accent);
  opacity: 0.28;
  animation-delay: -7s;
  animation-duration: 22s;
}
@keyframes drift {
  0%, 100% { transform: translate(0, 0) scale(1); }
  33%      { transform: translate(-8%, 12%) scale(1.08); }
  66%      { transform: translate(10%, -6%) scale(0.95); }
}

@media (prefers-reduced-motion: reduce) {
  .orb { animation: none; }
  .ring-effect { animation: none; }
  .hole, .ring-effect, .tooltip-card { transition: none; }
}
</style>
