<script setup lang="ts">
/**
 * Our reference copy of Sanzo Wada's "A Dictionary of Color Combinations"
 * (1933): all 348 combinations and 159 colours, searchable. Any combination
 * can become a theme ("Use as theme" opens the theme editor already filled);
 * combinations we already use say which theme they are.
 */
import AppLayout from '@/layouts/AppLayout.vue'
import { computed, ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import Swal from 'sweetalert2'
import { ArrowLeft, Search, X, Palette } from 'lucide-vue-next'
import { WADA_SOURCE, wadaColors, wadaCombinations, type WadaColor } from '@/lib/wada'

defineOptions({
  layout: (h: any, page: any) =>
    h(
      AppLayout,
      { breadcrumbs: [{ title: 'Color Palettes', href: '/color-palettes' }, { title: 'Wada Collection', href: '/color-palettes/wada' }] },
      () => page,
    ),
})

const props = defineProps<{ used: Record<string, { id: number; name: string; wada_no: number; status: boolean }> }>()

const tab = ref<'combinations' | 'colours'>('combinations')
const query = ref('')
const size = ref<0 | 2 | 3 | 4>(0)
const onlyUsed = ref(false)
/** A colour picked in the Colours tab: show only combinations that contain it. */
const withColor = ref<WadaColor | null>(null)

const usedTheme = (no: number) => props.used[String(no)] ?? null
const usageCount = (c: WadaColor) => wadaCombinations.filter((x) => x.colors.includes(c)).length

const combos = computed(() => {
  const q = query.value.trim().toLowerCase().replace(/^№\s*/, '')
  return wadaCombinations.filter((c) => {
    if (size.value && c.colors.length !== size.value) return false
    if (onlyUsed.value && !usedTheme(c.no)) return false
    if (withColor.value && !c.colors.includes(withColor.value)) return false
    if (!q) return true
    if (String(c.no) === q) return true
    return c.colors.some((x) => x.name.toLowerCase().includes(q) || x.hex.includes(q))
  })
})

const colours = computed(() => {
  const q = query.value.trim().toLowerCase()
  return q ? wadaColors.filter((c) => c.name.toLowerCase().includes(q) || c.hex.includes(q)) : wadaColors
})

const showCombosFor = (c: WadaColor) => {
  withColor.value = c
  query.value = ''
  tab.value = 'combinations'
}

const useAsTheme = (no: number) => router.get(route('color-palettes'), { wada: no })

async function copy(hex: string) {
  try {
    await navigator.clipboard.writeText(hex)
    Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: `Copied ${hex}`, showConfirmButton: false, timer: 1400 })
  } catch {
    /* clipboard blocked */
  }
}

/** Light or dark text on a swatch. */
const ink = (c: WadaColor) => (c.l > 62 ? '#111111' : '#ffffff')
const cmyk = (c: WadaColor) => c.cmyk.join(' · ')
</script>

<template>
  <Head title="Wada Collection" />

  <div class="min-h-screen bg-background dark:bg-black">
    <div class="space-y-6 p-6">
      <!-- Header -->
      <div class="flex flex-wrap items-end gap-4">
        <div class="min-w-0 flex-1">
          <Link
            :href="route('color-palettes')"
            class="mb-2 inline-flex items-center gap-1.5 text-xs font-medium text-[#666666] hover:text-black dark:text-[#999999] dark:hover:text-white"
          >
            <ArrowLeft class="h-3.5 w-3.5" /> Themes
          </Link>
          <h1 class="text-2xl font-semibold tracking-tight text-black dark:text-white">Wada Collection</h1>
          <p class="mt-1 max-w-3xl text-sm text-[#666666] dark:text-[#999999]">
            Sanzo Wada's <em>A Dictionary of Color Combinations</em> (Haishoku Soukan, 1933): {{ wadaCombinations.length }} combinations of
            {{ wadaColors.length }} colours. Pick any combination to start a theme.
          </p>
        </div>

        <div class="flex rounded-full border-2 border-[#E8E8E8] p-0.5 dark:border-[#222222]" role="tablist">
          <button
            v-for="t in (['combinations', 'colours'] as const)"
            :key="t"
            type="button"
            role="tab"
            :aria-selected="tab === t"
            class="rounded-full px-4 py-1.5 text-sm font-medium capitalize transition"
            :class="tab === t ? 'bg-black text-white dark:bg-white dark:text-black' : 'text-[#666666] dark:text-[#999999]'"
            @click="tab = t"
          >
            {{ t }} <span class="tabular-nums opacity-60">{{ t === 'combinations' ? wadaCombinations.length : wadaColors.length }}</span>
          </button>
        </div>
      </div>

      <!-- Filters -->
      <div class="flex flex-wrap items-center gap-2">
        <div class="relative">
          <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[#999999]" />
          <input
            id="wada-search"
            v-model="query"
            type="search"
            :placeholder="tab === 'combinations' ? 'Colour name, hex or №' : 'Colour name or hex'"
            aria-label="Search"
            class="w-64 rounded-full border-2 border-[#CCCCCC] bg-white py-2 pl-9 pr-4 text-sm text-[#1A1A1A] placeholder-[#999999] focus:border-black focus:outline-none dark:border-[#333333] dark:bg-black dark:text-[#E8E8E8] dark:focus:border-white"
          />
        </div>
        <template v-if="tab === 'combinations'">
          <div class="flex rounded-full border-2 border-[#E8E8E8] p-0.5 dark:border-[#222222]" role="radiogroup" aria-label="Colours per combination">
            <button
              v-for="n in ([0, 2, 3, 4] as const)"
              :key="n"
              type="button"
              role="radio"
              :aria-checked="size === n"
              class="rounded-full px-3 py-1 text-xs font-medium transition"
              :class="size === n ? 'bg-black text-white dark:bg-white dark:text-black' : 'text-[#666666] dark:text-[#999999]'"
              @click="size = n"
            >
              {{ n === 0 ? 'All' : `${n} colours` }}
            </button>
          </div>
          <label class="inline-flex cursor-pointer items-center gap-2 rounded-full border-2 border-[#E8E8E8] px-3 py-1.5 text-xs font-medium text-black dark:border-[#222222] dark:text-white">
            <input id="wada-used" v-model="onlyUsed" type="checkbox" class="h-3.5 w-3.5 accent-black" />
            Used as themes
          </label>
          <span
            v-if="withColor"
            class="inline-flex items-center gap-2 rounded-full border-2 border-black py-1 pl-1 pr-2 text-xs font-medium text-black dark:border-white dark:text-white"
          >
            <span class="h-5 w-5 rounded-full ring-1 ring-black/10" :style="{ background: withColor.hex }" />
            With {{ withColor.name }}
            <button type="button" aria-label="Clear colour filter" class="grid h-4 w-4 place-items-center" @click="withColor = null">
              <X class="h-3.5 w-3.5" />
            </button>
          </span>
          <span class="ml-auto text-xs tabular-nums text-[#666666] dark:text-[#999999]">{{ combos.length }} shown</span>
        </template>
      </div>

      <!-- Combinations -->
      <div v-if="tab === 'combinations'">
        <p v-if="!combos.length" class="rounded-lg border-2 border-[#E8E8E8] p-10 text-center text-sm text-[#666666] dark:border-[#222222]">
          No combinations match.
        </p>
        <div v-else class="grid gap-4 [grid-template-columns:repeat(auto-fill,minmax(14rem,1fr))]">
          <article
            v-for="c in combos"
            :key="c.no"
            class="flex flex-col overflow-hidden rounded-xl border-2 transition hover:-translate-y-0.5"
            :class="usedTheme(c.no) ? 'border-black dark:border-white' : 'border-[#E8E8E8] dark:border-[#222222]'"
          >
            <!-- the combination, as blocks like the book -->
            <div class="flex h-28">
              <button
                v-for="col in c.colors"
                :key="col.id"
                type="button"
                class="group relative flex-1"
                :style="{ background: col.hex }"
                :title="`${col.name} · ${col.hex} (click to copy)`"
                :aria-label="`Copy ${col.name} ${col.hex}`"
                @click="copy(col.hex)"
              >
                <span
                  class="absolute bottom-1.5 left-1.5 font-mono text-[10px] opacity-0 transition group-hover:opacity-100"
                  :style="{ color: ink(col) }"
                >{{ col.hex }}</span>
              </button>
            </div>
            <div class="flex flex-1 flex-col gap-2 p-3">
              <div class="flex items-baseline justify-between gap-2">
                <span class="font-semibold tabular-nums text-black dark:text-white">№ {{ c.no }}</span>
                <span class="text-[11px] text-[#999999]">{{ c.colors.length }} colours</span>
              </div>
              <ul class="space-y-0.5 text-xs text-[#666666] dark:text-[#999999]">
                <li v-for="col in c.colors" :key="col.id" class="flex items-center gap-1.5">
                  <span class="h-2.5 w-2.5 shrink-0 rounded-sm ring-1 ring-black/10" :style="{ background: col.hex }" />
                  <span class="truncate">{{ col.name }}</span>
                </li>
              </ul>
              <div class="mt-auto pt-1">
                <Link
                  v-if="usedTheme(c.no)"
                  :href="route('color-palettes')"
                  class="inline-flex items-center gap-1.5 rounded-full bg-black px-3 py-1 text-xs font-medium text-white dark:bg-white dark:text-black"
                >
                  <Palette class="h-3.5 w-3.5" /> Theme: {{ usedTheme(c.no)?.name }}
                </Link>
                <button
                  v-else
                  type="button"
                  class="inline-flex items-center gap-1.5 rounded-full border-2 border-[#E8E8E8] px-3 py-1 text-xs font-medium text-black transition hover:border-black dark:border-[#222222] dark:text-white dark:hover:border-white"
                  @click="useAsTheme(c.no)"
                >
                  <Palette class="h-3.5 w-3.5" /> Use as theme
                </button>
              </div>
            </div>
          </article>
        </div>
      </div>

      <!-- Colours -->
      <div v-else class="grid gap-3 [grid-template-columns:repeat(auto-fill,minmax(11rem,1fr))]">
        <article v-for="c in colours" :key="c.id" class="overflow-hidden rounded-xl border-2 border-[#E8E8E8] dark:border-[#222222]">
          <button type="button" class="block h-20 w-full" :style="{ background: c.hex }" :aria-label="`Copy ${c.hex}`" :title="`Copy ${c.hex}`" @click="copy(c.hex)" />
          <div class="space-y-1 p-3 text-xs">
            <p class="truncate font-semibold text-black dark:text-white">{{ c.name }}</p>
            <p class="font-mono text-[#666666] dark:text-[#999999]">{{ c.hex }}</p>
            <p class="font-mono text-[10px] text-[#999999]">RGB {{ c.rgb.join(' · ') }}</p>
            <p class="font-mono text-[10px] text-[#999999]">CMYK {{ cmyk(c) }}</p>
            <button type="button" class="pt-1 text-[11px] font-medium text-black underline-offset-2 hover:underline dark:text-white" @click="showCombosFor(c)">
              In {{ usageCount(c) }} combination{{ usageCount(c) === 1 ? '' : 's' }} →
            </button>
          </div>
        </article>
      </div>

      <p class="border-t-2 border-[#F0F0F0] pt-4 text-xs text-[#999999] dark:border-[#1A1A1A]">{{ WADA_SOURCE }}</p>
    </div>
  </div>
</template>
