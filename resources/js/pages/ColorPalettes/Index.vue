<script setup lang="ts">
/**
 * Preview themes. A theme is two accents (the starting set comes from Sanzo
 * Wada's "A Dictionary of Color Combinations"); background, cards, text and
 * dark mode are worked out from them (resources/js/lib/palette-theme.ts).
 *
 * Every theme shows as a miniature review page, so the team sees exactly what
 * clients will see. The editor updates that demo live, in light and dark, with
 * readability checks. Themes colour only the interface: the sample creatives
 * stay the same on a neutral stage, as real ones do.
 */
import AppLayout from '@/layouts/AppLayout.vue'
import { computed, onMounted, ref, watch } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import Swal from 'sweetalert2'
import { CirclePlus, Pencil, Trash2, Star, Search, X, Sun, Moon, Check, CircleAlert, BookOpen } from 'lucide-vue-next'
import PaletteDemo from './PaletteDemo.vue'
import { deriveTheme, themeChecks } from '@/lib/palette-theme'
import { comboName, findCombination, pickAccents } from '@/lib/wada'

defineOptions({
  layout: (h: any, page: any) => h(AppLayout, { breadcrumbs: [{ title: 'Color Palettes', href: '/color-palettes' }] }, () => page),
})

interface Palette {
  id: number
  name: string
  wada_no: number | null
  primary: string
  secondary: string
  background: string | null
  text: string | null
  status: boolean
  is_default: boolean
  clients_count: number
}

const props = defineProps<{ colorPalettes: Palette[]; search: string; maxActive: number }>()
const page = usePage<any>()

// ---- list ----------------------------------------------------------------
const search = ref(props.search ?? '')
let searchTimer: number | undefined
watch(search, (val) => {
  window.clearTimeout(searchTimer)
  searchTimer = window.setTimeout(() => {
    router.get(route('color-palettes'), { search: val || undefined }, { preserveScroll: true, preserveState: true, replace: true })
  }, 250)
})

const activeCount = computed(() => props.colorPalettes.filter((p) => p.status).length)
const previewMode = ref<'light' | 'dark'>('light')

const toast = (title: string, icon: 'success' | 'error' | 'info' = 'success') =>
  Swal.fire({ toast: true, position: 'top-end', icon, title, showConfirmButton: false, timer: 1800, timerProgressBar: true })

const showError = () => {
  const msg = page.props.errors?.status
  if (msg) toast(String(msg), 'error')
}

function toggleStatus(p: Palette) {
  router.put(route('color-palettes-toggle-status', p.id), { status: !p.status }, { preserveScroll: true, onError: showError, onSuccess: () => toast(p.status ? 'Theme switched off' : 'Theme switched on') })
}

function makeDefault(p: Palette) {
  router.put(route('color-palettes-default', p.id), {}, { preserveScroll: true, onSuccess: () => toast(`${p.name} is now the default`) })
}

function remove(p: Palette) {
  Swal.fire({
    title: `Delete “${p.name}”?`,
    text: p.clients_count
      ? `${p.clients_count} client${p.clients_count === 1 ? '' : 's'} use this theme. They will use the default theme instead.`
      : 'Previews using it will use the default theme instead.',
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#ef4444',
    confirmButtonText: 'Delete theme',
    reverseButtons: true,
  }).then((r) => {
    if (r.isConfirmed) router.delete(route('color-palettes-delete', p.id), { preserveScroll: true, onError: showError, onSuccess: () => toast('Theme deleted') })
  })
}

async function copy(hex: string) {
  try {
    await navigator.clipboard.writeText(hex)
    toast(`Copied ${hex}`)
  } catch {
    /* clipboard blocked */
  }
}

// ---- editor --------------------------------------------------------------
const editing = ref<Palette | null>(null)
const open = ref(false)
const saving = ref(false)
const form = ref({ name: '', wada_no: '' as string | number, primary: '#006eb8', secondary: '#bf5892', background: '', text: '' })
const autoBg = ref(true)
const autoText = ref(true)
const errors = computed<Record<string, string>>(() => page.props.errors ?? {})

function openNew() {
  editing.value = null
  form.value = { name: '', wada_no: '', primary: '#006eb8', secondary: '#bf5892', background: '', text: '' }
  autoBg.value = true
  autoText.value = true
  open.value = true
}
/** "Use as theme" on the Wada Collection page: open the editor filled from that combination. */
function openFromWada(no: number) {
  const combo = findCombination(no)
  if (!combo) return
  const [a1, a2] = pickAccents(combo)
  openNew()
  form.value = { name: comboName(combo, [a1, a2]), wada_no: no, primary: a1, secondary: a2, background: '', text: '' }
}
onMounted(() => {
  const no = Number(new URLSearchParams(window.location.search).get('wada'))
  if (no) {
    openFromWada(no)
    window.history.replaceState(window.history.state, '', window.location.pathname)
  }
})

function openEdit(p: Palette) {
  editing.value = p
  form.value = { name: p.name, wada_no: p.wada_no ?? '', primary: p.primary, secondary: p.secondary, background: p.background ?? '', text: p.text ?? '' }
  autoBg.value = !p.background
  autoText.value = !p.text
  open.value = true
}

/** What the demo and the checks use while editing. */
const draft = computed(() => ({
  primary: form.value.primary,
  secondary: form.value.secondary,
  background: autoBg.value ? null : form.value.background || null,
  text: autoText.value ? null : form.value.text || null,
}))
const derived = computed(() => deriveTheme(draft.value))
const checks = computed(() => themeChecks(derived.value))

// When switching an override on, start from the derived colour.
watch(autoBg, (auto) => { if (!auto && !form.value.background) form.value.background = derived.value.light.bg })
watch(autoText, (auto) => { if (!auto && !form.value.text) form.value.text = derived.value.light.text })

const normHex = (v: string) => (/^#?[0-9a-fA-F]{6}$/.test(v.trim()) ? '#' + v.trim().replace('#', '').toLowerCase() : v)

function save() {
  const data = {
    name: form.value.name.trim(),
    wada_no: form.value.wada_no === '' ? null : Number(form.value.wada_no),
    primary: normHex(form.value.primary),
    secondary: normHex(form.value.secondary),
    background: autoBg.value ? null : normHex(form.value.background),
    text: autoText.value ? null : normHex(form.value.text),
  }
  const opts = {
    preserveScroll: true,
    onStart: () => (saving.value = true),
    onFinish: () => (saving.value = false),
    onSuccess: () => {
      open.value = false
      toast(editing.value ? 'Theme saved' : 'Theme created, switch it on when ready')
    },
  }
  if (editing.value) router.put(route('color-palettes-update', editing.value.id), data, opts)
  else router.post(route('color-palettes-store'), data, opts)
}

const overrides = computed(() => [
  { key: 'background' as const, label: 'Background', auto: autoBg.value, derived: derived.value.light.bg },
  { key: 'text' as const, label: 'Text', auto: autoText.value, derived: derived.value.light.text },
])
const toggleOverride = (key: 'background' | 'text') => {
  if (key === 'background') autoBg.value = !autoBg.value
  else autoText.value = !autoText.value
}

const colorFields = [
  { key: 'primary', label: 'Accent', hint: 'Round tabs, buttons, highlights' },
  { key: 'secondary', label: 'Accent 2', hint: 'Chips, secondary highlights' },
] as const
</script>

<template>
  <Head title="Color Palettes" />

  <div class="min-h-screen bg-background dark:bg-black">
    <div class="space-y-6 p-6">
      <!-- Header -->
      <div class="flex flex-wrap items-end gap-4">
        <div class="min-w-0 flex-1">
          <h1 class="text-2xl font-semibold tracking-tight text-black dark:text-white">Themes</h1>
          <p class="mt-1 text-sm text-[#666666] dark:text-[#999999]">
            {{ colorPalettes.length }} themes · <span class="tabular-nums">{{ activeCount }} of {{ maxActive }}</span> switched on.
            Themes colour the review page's interface. Creatives always show on a neutral background.
          </p>
        </div>
        <div class="flex items-center gap-2">
          <div class="relative">
            <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[#999999]" />
            <input
              v-model="search"
              type="search"
              placeholder="Search name, hex or Wada №"
              aria-label="Search themes"
              class="w-64 rounded-full border-2 border-[#CCCCCC] bg-white py-2 pl-9 pr-4 text-sm text-[#1A1A1A] placeholder-[#999999] focus:border-black focus:outline-none dark:border-[#333333] dark:bg-black dark:text-[#E8E8E8] dark:focus:border-white"
            />
          </div>
          <div class="flex rounded-full border-2 border-[#E8E8E8] p-0.5 dark:border-[#222222]" role="radiogroup" aria-label="Preview mode">
            <button
              v-for="m in (['light', 'dark'] as const)"
              :key="m"
              type="button"
              role="radio"
              :aria-checked="previewMode === m"
              class="grid h-8 w-8 place-items-center rounded-full text-[#666666] transition dark:text-[#999999]"
              :class="previewMode === m ? 'bg-black text-white dark:bg-white dark:text-black' : ''"
              :title="m === 'light' ? 'Preview themes in light mode' : 'Preview themes in dark mode'"
              @click="previewMode = m"
            >
              <Sun v-if="m === 'light'" class="h-4 w-4" />
              <Moon v-else class="h-4 w-4" />
            </button>
          </div>
          <Link
            :href="route('color-palettes-wada')"
            class="inline-flex items-center gap-2 rounded-full border-2 border-[#E8E8E8] px-4 py-2 text-sm font-medium text-black transition hover:border-black dark:border-[#222222] dark:text-white dark:hover:border-white"
          >
            <BookOpen class="h-4 w-4" /> Wada collection
          </Link>
          <button
            type="button"
            class="inline-flex items-center gap-2 rounded-full border-2 border-black bg-black px-5 py-2 text-sm font-medium text-white transition hover:bg-white hover:text-black dark:border-white dark:bg-white dark:text-black dark:hover:bg-black dark:hover:text-white"
            @click="openNew"
          >
            <CirclePlus class="h-4 w-4" /> New theme
          </button>
        </div>
      </div>

      <!-- Themes -->
      <p v-if="!colorPalettes.length" class="rounded-lg border-2 border-[#E8E8E8] p-10 text-center text-sm text-[#666666] dark:border-[#222222]">
        No themes match “{{ search }}”.
      </p>
      <div v-else class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
        <article
          v-for="p in colorPalettes"
          :key="p.id"
          class="flex flex-col gap-3 rounded-xl border-2 p-3 transition"
          :class="p.status ? 'border-[#E8E8E8] dark:border-[#222222]' : 'border-dashed border-[#E8E8E8] opacity-70 dark:border-[#222222]'"
        >
          <PaletteDemo :palette="p" :mode="previewMode" />

          <div class="flex items-start gap-3 px-1">
            <div class="min-w-0 flex-1">
              <h2 class="flex items-center gap-2 text-sm font-semibold text-black dark:text-white">
                <span class="truncate">{{ p.name }}</span>
                <span v-if="p.is_default" class="inline-flex shrink-0 items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">
                  <Star class="h-3 w-3" /> Default
                </span>
              </h2>
              <p class="mt-0.5 text-xs text-[#666666] dark:text-[#999999]">
                <span v-if="p.wada_no">Wada № {{ p.wada_no }} · </span>
                {{ p.clients_count }} client{{ p.clients_count === 1 ? '' : 's' }}
              </p>
            </div>
            <!-- swatches: click to copy -->
            <div class="flex shrink-0 gap-1">
              <button
                v-for="hex in [p.primary, p.secondary]"
                :key="hex"
                type="button"
                class="h-7 w-7 rounded-md ring-1 ring-black/10 transition hover:scale-110 dark:ring-white/15"
                :style="{ background: hex }"
                :title="`Copy ${hex}`"
                :aria-label="`Copy ${hex}`"
                @click="copy(hex)"
              />
            </div>
          </div>

          <div class="flex items-center gap-2 border-t-2 border-[#F0F0F0] px-1 pt-3 dark:border-[#1A1A1A]">
            <!-- on / off -->
            <button
              type="button"
              role="switch"
              :aria-checked="p.status"
              class="relative h-6 w-11 shrink-0 rounded-full transition"
              :class="p.status ? 'bg-black dark:bg-white' : 'bg-[#DDDDDD] dark:bg-[#333333]'"
              :title="p.status ? 'Switched on: clients can pick it' : 'Switched off'"
              @click="toggleStatus(p)"
            >
              <span
                class="absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-all dark:bg-black"
                :class="p.status ? 'left-[1.375rem]' : 'left-0.5'"
              />
            </button>
            <span class="text-xs text-[#666666] dark:text-[#999999]">{{ p.status ? 'On' : 'Off' }}</span>

            <span class="ml-auto flex items-center gap-1">
              <button
                v-if="!p.is_default"
                type="button"
                class="rounded-full px-3 py-1.5 text-xs font-medium text-[#666666] transition hover:bg-[#F5F5F5] hover:text-black dark:text-[#999999] dark:hover:bg-[#111111] dark:hover:text-white"
                @click="makeDefault(p)"
              >
                Make default
              </button>
              <button type="button" class="grid h-8 w-8 place-items-center rounded-full text-black transition hover:bg-[#F5F5F5] dark:text-white dark:hover:bg-[#111111]" title="Edit" aria-label="Edit theme" @click="openEdit(p)">
                <Pencil class="h-4 w-4" />
              </button>
              <button
                v-if="!p.is_default"
                type="button"
                class="grid h-8 w-8 place-items-center rounded-full text-[#D71921] transition hover:bg-red-50 dark:hover:bg-[#D71921]/15"
                title="Delete"
                aria-label="Delete theme"
                @click="remove(p)"
              >
                <Trash2 class="h-4 w-4" />
              </button>
            </span>
          </div>
        </article>
      </div>
    </div>

    <!-- Editor -->
    <Transition name="sheet">
      <div v-if="open" class="fixed inset-0 z-50 flex justify-end bg-black/40 backdrop-blur-sm" @click.self="open = false">
        <aside class="flex h-full w-full max-w-3xl flex-col bg-white shadow-2xl dark:bg-black" role="dialog" aria-modal="true" :aria-label="editing ? 'Edit theme' : 'New theme'">
          <header class="flex items-center gap-3 border-b-2 border-[#E8E8E8] px-6 py-4 dark:border-[#222222]">
            <h2 class="text-lg font-semibold text-black dark:text-white">{{ editing ? 'Edit theme' : 'New theme' }}</h2>
            <button type="button" class="ml-auto grid h-9 w-9 place-items-center rounded-full hover:bg-[#F5F5F5] dark:hover:bg-[#111111]" aria-label="Close" @click="open = false">
              <X class="h-5 w-5 text-black dark:text-white" />
            </button>
          </header>

          <div class="grid min-h-0 flex-1 gap-6 overflow-y-auto p-6 lg:grid-cols-[1fr_1.1fr]">
            <!-- fields -->
            <form id="theme-form" class="space-y-5" @submit.prevent="save">
              <div>
                <label for="theme-name" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-[#666666] dark:text-[#999999]">Name</label>
                <input id="theme-name" v-model="form.name" required maxlength="255" class="w-full rounded-lg border-2 border-[#CCCCCC] bg-white px-3 py-2 text-sm text-black focus:border-black focus:outline-none dark:border-[#333333] dark:bg-black dark:text-white dark:focus:border-white" placeholder="e.g. Blue & Eupatorium Purple" />
                <p v-if="errors.name" class="mt-1 text-xs text-red-600">{{ errors.name }}</p>
              </div>
              <div>
                <label for="theme-wada" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-[#666666] dark:text-[#999999]">Wada combination № <span class="font-normal normal-case tracking-normal">(optional)</span></label>
                <input id="theme-wada" v-model="form.wada_no" type="number" min="1" max="348" class="w-32 rounded-lg border-2 border-[#CCCCCC] bg-white px-3 py-2 text-sm tabular-nums text-black focus:border-black focus:outline-none dark:border-[#333333] dark:bg-black dark:text-white dark:focus:border-white" placeholder="1–348" />
                <p v-if="errors.wada_no" class="mt-1 text-xs text-red-600">{{ errors.wada_no }}</p>
                <p class="mt-1 text-xs text-[#999999]">
                  Looking for colours?
                  <Link :href="route('color-palettes-wada')" class="font-medium text-black underline-offset-2 hover:underline dark:text-white">Browse the Wada collection</Link>
                  and pick “Use as theme”.
                </p>
              </div>

              <div v-for="f in colorFields" :key="f.key">
                <label :for="`theme-${f.key}`" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-[#666666] dark:text-[#999999]">{{ f.label }}</label>
                <div class="flex items-center gap-2">
                  <input :id="`theme-${f.key}-picker`" v-model="form[f.key]" type="color" class="h-10 w-12 cursor-pointer rounded-lg border-2 border-[#CCCCCC] bg-transparent p-0.5 dark:border-[#333333]" :aria-label="`${f.label} colour picker`" />
                  <input :id="`theme-${f.key}`" v-model="form[f.key]" class="w-32 rounded-lg border-2 border-[#CCCCCC] bg-white px-3 py-2 font-mono text-sm text-black focus:border-black focus:outline-none dark:border-[#333333] dark:bg-black dark:text-white dark:focus:border-white" maxlength="7" />
                  <span class="text-xs text-[#999999]">{{ f.hint }}</span>
                </div>
                <p v-if="errors[f.key]" class="mt-1 text-xs text-red-600">{{ errors[f.key] }}</p>
              </div>

              <fieldset class="space-y-3 rounded-lg border-2 border-[#F0F0F0] p-4 dark:border-[#1A1A1A]">
                <legend class="px-1 text-xs font-semibold uppercase tracking-wider text-[#666666] dark:text-[#999999]">Light mode overrides</legend>
                <p class="text-xs text-[#999999]">Normally worked out from the accents. Override only if a client asks for an exact colour.</p>
                <div v-for="o in overrides" :key="o.key" class="flex flex-wrap items-center gap-2">
                  <label class="inline-flex w-28 items-center gap-2 text-sm text-black dark:text-white">
                    <input
                      :id="`theme-auto-${o.key}`"
                      type="checkbox"
                      class="h-4 w-4 accent-black"
                      :checked="!o.auto"
                      @change="toggleOverride(o.key)"
                    />
                    {{ o.label }}
                  </label>
                  <template v-if="!o.auto">
                    <input :id="`theme-${o.key}-picker`" v-model="form[o.key]" type="color" class="h-9 w-11 cursor-pointer rounded-lg border-2 border-[#CCCCCC] bg-transparent p-0.5 dark:border-[#333333]" :aria-label="`${o.label} colour picker`" />
                    <input :id="`theme-${o.key}`" v-model="form[o.key]" class="w-28 rounded-lg border-2 border-[#CCCCCC] bg-white px-2 py-1.5 font-mono text-sm text-black dark:border-[#333333] dark:bg-black dark:text-white" maxlength="7" />
                  </template>
                  <span v-else class="font-mono text-xs text-[#999999]">auto · {{ o.derived }}</span>
                </div>
              </fieldset>
            </form>

            <!-- live demo -->
            <div class="space-y-3">
              <p class="text-xs font-semibold uppercase tracking-wider text-[#666666] dark:text-[#999999]">What clients will see</p>
              <PaletteDemo :palette="draft" mode="light" />
              <PaletteDemo :palette="draft" mode="dark" />
              <ul class="flex flex-wrap gap-1.5" aria-label="Readability checks">
                <li
                  v-for="c in checks"
                  :key="c.label"
                  class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[11px] font-medium tabular-nums"
                  :class="c.ok ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300' : 'bg-red-50 text-red-700 dark:bg-red-500/10 dark:text-red-300'"
                  :title="`Needs ${c.min}:1`"
                >
                  <Check v-if="c.ok" class="h-3 w-3" />
                  <CircleAlert v-else class="h-3 w-3" />
                  {{ c.label }} {{ c.ratio.toFixed(1) }}:1
                </li>
              </ul>
              <p class="text-xs text-[#999999]">Accents are nudged slightly lighter or darker where needed so text and buttons stay readable.</p>
            </div>
          </div>

          <footer class="flex items-center justify-end gap-2 border-t-2 border-[#E8E8E8] px-6 py-4 dark:border-[#222222]">
            <button type="button" class="rounded-full px-5 py-2 text-sm font-medium text-black hover:bg-[#F5F5F5] dark:text-white dark:hover:bg-[#111111]" @click="open = false">Cancel</button>
            <button
              type="submit"
              form="theme-form"
              :disabled="saving"
              class="rounded-full border-2 border-black bg-black px-6 py-2 text-sm font-medium text-white transition hover:bg-white hover:text-black disabled:opacity-60 dark:border-white dark:bg-white dark:text-black dark:hover:bg-black dark:hover:text-white"
            >
              {{ saving ? 'Saving…' : editing ? 'Save theme' : 'Create theme' }}
            </button>
          </footer>
        </aside>
      </div>
    </Transition>
  </div>
</template>

<style scoped>
.sheet-enter-active,
.sheet-leave-active {
  transition: opacity 200ms ease;
}
.sheet-enter-active aside,
.sheet-leave-active aside {
  transition: transform 300ms cubic-bezier(0.22, 1, 0.36, 1);
}
.sheet-enter-from,
.sheet-leave-to {
  opacity: 0;
}
.sheet-enter-from aside,
.sheet-leave-to aside {
  transform: translateX(2rem);
}
</style>
