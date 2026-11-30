<script setup lang="ts">
/**
 * One creative at full size inside a Set (Full size mode). Banners are live
 * and clickable, GIFs animate, videos have controls. Big media (social images,
 * 1080p video) is capped at 640px tall so one Set cannot dwarf the canvas; the
 * size chip still says the real size. The chip opens the big viewer.
 */
import { computed, ref } from 'vue'
import { Maximize2, RotateCw } from 'lucide-vue-next'

const props = defineProps<{ asset: any }>()
defineEmits<{ (e: 'open'): void }>()

const w = computed(() => Number(props.asset.width) || 300)
const h = computed(() => Number(props.asset.height) || 250)
const CAP = 640
const shown = computed(() => {
  if (props.asset.type === 'banner' || props.asset.type === 'gif' || h.value <= CAP) return { w: w.value, h: h.value }
  return { w: Math.round((w.value / h.value) * CAP), h: CAP }
})
const src = computed(() =>
  props.asset.type === 'banner' ? `/${String(props.asset.path).replace(/\/+$/, '')}/index.html` : `/${props.asset.path}`,
)
const replay = ref(0)
const loaded = ref(false)
const reload = () => {
  loaded.value = false
  replay.value++
}
</script>

<template>
  <div class="inline-flex flex-col" :style="{ width: `${shown.w}px` }">
    <div class="mb-1.5 flex items-center gap-1.5">
      <span class="chip font-mono tabular-nums">{{ w }}<span class="opacity-50">×</span>{{ h }}</span>
      <span class="ml-auto flex gap-1">
        <button v-if="asset.type === 'banner' || asset.type === 'gif'" type="button" class="tool" title="Replay" aria-label="Replay" @click="reload">
          <RotateCw class="h-3 w-3" />
        </button>
        <button type="button" class="tool" title="Open" aria-label="Open" @click="$emit('open')">
          <Maximize2 class="h-3 w-3" />
        </button>
      </span>
    </div>
    <div class="stage relative overflow-hidden" :style="{ width: `${shown.w}px`, height: `${shown.h}px` }">
      <iframe
        v-if="asset.type === 'banner'"
        :key="replay"
        :src="src"
        :width="w"
        :height="h"
        frameborder="0"
        scrolling="no"
        sandbox="allow-scripts allow-popups allow-popups-to-escape-sandbox"
        class="block border-0"
        @load="loaded = true"
      />
      <video
        v-else-if="asset.type === 'video'"
        :src="src"
        controls
        muted
        playsinline
        preload="metadata"
        class="block h-full w-full bg-black object-contain"
        @loadeddata="loaded = true"
      />
      <img
        v-else
        :key="replay"
        :src="asset.type === 'gif' ? `${src}?r=${replay}` : src"
        :alt="asset.name"
        class="block h-full w-full object-contain"
        @load="loaded = true"
      />
      <span v-if="!loaded" class="shimmer pointer-events-none absolute inset-0" />
    </div>
  </div>
</template>

<style scoped>
.stage {
  background: var(--flow-sunk);
  box-shadow: 0 0 0 1px var(--flow-line);
}
.chip {
  border-radius: 0.375rem;
  padding: 0.05rem 0.4rem;
  font-size: 11px;
  font-weight: 600;
  background: color-mix(in srgb, var(--flow-accent) 12%, transparent);
  color: var(--flow-text);
}
.tool {
  display: grid;
  place-items: center;
  height: 1.375rem;
  width: 1.375rem;
  border-radius: 9999px;
  border: 1px solid var(--flow-line);
  background: var(--flow-card);
  color: var(--flow-muted);
  transition: color 150ms ease;
}
.tool:hover {
  color: var(--flow-accent);
}
.shimmer {
  background: linear-gradient(100deg, transparent 30%, rgb(255 255 255 / 0.3) 50%, transparent 70%) var(--flow-sunk);
  background-size: 200% 100%;
  animation: shimmer 1.2s linear infinite;
}
@keyframes shimmer {
  to {
    background-position: -200% 0;
  }
}
</style>
