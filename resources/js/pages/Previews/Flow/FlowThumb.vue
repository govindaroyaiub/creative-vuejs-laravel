<script setup lang="ts">
/**
 * A small, true-to-shape thumbnail of one creative. Banners are their live
 * HTML scaled down (not interactive), GIFs / images an <img>, videos their
 * first frame. Clicking it opens the viewer.
 */
import { computed, ref } from 'vue'
import { Play } from 'lucide-vue-next'

/** `still`: just a picture (used inside other buttons), not clickable. */
const props = withDefaults(defineProps<{ asset: any; height?: number; still?: boolean }>(), { height: 76, still: false })
defineEmits<{ (e: 'open'): void }>()

const w = computed(() => Number(props.asset.width) || 300)
const h = computed(() => Number(props.asset.height) || 250)
// Very wide / tall creatives get capped so a 970x90 does not become a ribbon.
const box = computed(() => {
  let bh = props.height
  let bw = (w.value / h.value) * bh
  if (bw > props.height * 3.2) {
    bw = props.height * 3.2
    bh = (h.value / w.value) * bw
  }
  return { w: Math.round(bw), h: Math.round(bh) }
})
const scale = computed(() => box.value.w / w.value)
const loaded = ref(false)
const src = computed(() =>
  props.asset.type === 'banner' ? `/${String(props.asset.path).replace(/\/+$/, '')}/index.html` : `/${props.asset.path}`,
)
</script>

<template>
  <component
    :is="still ? 'span' : 'button'"
    :type="still ? undefined : 'button'"
    class="thumb group relative block shrink-0 overflow-hidden rounded-md"
    :style="{ width: `${box.w}px`, height: `${box.h}px` }"
    :title="asset.width ? `${asset.width}×${asset.height}` : asset.name"
    @click="!still && $emit('open')"
  >
    <div v-if="asset.type === 'banner'" class="pointer-events-none origin-top-left" :style="{ width: `${w}px`, height: `${h}px`, transform: `scale(${scale})` }">
      <iframe
        :src="src"
        :width="w"
        :height="h"
        loading="lazy"
        frameborder="0"
        scrolling="no"
        tabindex="-1"
        sandbox="allow-scripts"
        class="block border-0"
        @load="loaded = true"
      />
    </div>
    <video
      v-else-if="asset.type === 'video'"
      :src="`${src}#t=0.1`"
      muted
      playsinline
      preload="metadata"
      class="h-full w-full object-cover"
      @loadeddata="loaded = true"
    />
    <img v-else :src="src" :alt="asset.name" loading="lazy" class="h-full w-full object-cover" @load="loaded = true" />

    <span v-if="asset.type === 'video'" class="pointer-events-none absolute inset-0 grid place-items-center">
      <span class="grid h-6 w-6 place-items-center rounded-full bg-black/45 text-white"><Play class="ml-px h-3 w-3" fill="currentColor" /></span>
    </span>
    <span v-if="!loaded" class="shimmer pointer-events-none absolute inset-0" />
    <span class="pointer-events-none absolute inset-0 rounded-md ring-1 ring-inset ring-black/5 transition group-hover:ring-2 group-hover:ring-[var(--flow-accent)]" />
  </component>
</template>

<style scoped>
.thumb {
  background: var(--flow-sunk);
  transition: transform 200ms cubic-bezier(0.22, 1, 0.36, 1), box-shadow 200ms ease;
}
.thumb:hover {
  transform: translateY(-2px);
  box-shadow: 0 8px 18px -10px rgb(0 0 0 / 0.35);
}
.shimmer {
  background: linear-gradient(100deg, transparent 30%, rgb(255 255 255 / 0.35) 50%, transparent 70%) var(--flow-sunk);
  background-size: 200% 100%;
  animation: shimmer 1.2s linear infinite;
}
@keyframes shimmer {
  to {
    background-position: -200% 0;
  }
}
</style>
