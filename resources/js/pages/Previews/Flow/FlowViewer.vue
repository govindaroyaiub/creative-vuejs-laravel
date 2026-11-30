<script setup lang="ts">
/** The creative, big: real size scaled to fit, prev / next through its Set, Esc to close. */
import { computed, onBeforeUnmount, onMounted } from 'vue'
import { X, ChevronLeft, ChevronRight } from 'lucide-vue-next'
import AssetStage from '../Review/AssetStage.vue'

const props = defineProps<{ items: any[]; index: number; context: string }>()
const emit = defineEmits<{ (e: 'close'): void; (e: 'update:index', v: number): void }>()

const current = computed(() => props.items[props.index])
const go = (d: number) => emit('update:index', (props.index + d + props.items.length) % props.items.length)
const onKey = (e: KeyboardEvent) => {
  if (e.key === 'Escape') emit('close')
  else if (e.key === 'ArrowRight') go(1)
  else if (e.key === 'ArrowLeft') go(-1)
}
onMounted(() => {
  window.addEventListener('keydown', onKey)
  document.body.style.overflow = 'hidden'
})
onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKey)
  document.body.style.overflow = ''
})
</script>

<template>
  <div class="viewer fixed inset-0 z-50 flex flex-col" role="dialog" aria-modal="true" @click.self="emit('close')">
    <div class="flex items-center gap-3 px-6 py-4">
      <span class="text-[13px] font-medium text-[var(--flow-muted)]">{{ context }}</span>
      <span v-if="current.width" class="rounded-md bg-[var(--flow-sunk)] px-2 py-0.5 font-mono text-[12px] font-semibold tabular-nums">
        {{ current.width }}×{{ current.height }}
      </span>
      <span class="ml-auto font-mono text-[12px] tabular-nums text-[var(--flow-muted)]">{{ index + 1 }} / {{ items.length }}</span>
      <button type="button" class="vbtn" aria-label="Close (Esc)" @click="emit('close')"><X class="h-4 w-4" /></button>
    </div>
    <div class="relative min-h-0 flex-1 px-16 pb-10" @click.self="emit('close')">
      <AssetStage :key="current.id" :asset="current" :type="current.type" />
      <button v-if="items.length > 1" type="button" class="vbtn absolute left-4 top-1/2 -translate-y-1/2" aria-label="Previous" @click="go(-1)">
        <ChevronLeft class="h-5 w-5" />
      </button>
      <button v-if="items.length > 1" type="button" class="vbtn absolute right-4 top-1/2 -translate-y-1/2" aria-label="Next" @click="go(1)">
        <ChevronRight class="h-5 w-5" />
      </button>
    </div>
  </div>
</template>

<style scoped>
.viewer {
  background: color-mix(in srgb, var(--flow-bg) 92%, transparent);
  backdrop-filter: blur(14px);
  color: var(--flow-text);
  animation: vin 220ms cubic-bezier(0.22, 1, 0.36, 1);
}
.vbtn {
  display: grid;
  place-items: center;
  height: 2.25rem;
  width: 2.25rem;
  border-radius: 9999px;
  background: var(--flow-card);
  border: 1px solid var(--flow-line);
  color: var(--flow-muted);
  transition: color 150ms ease;
}
.vbtn:hover {
  color: var(--flow-text);
}
@keyframes vin {
  from {
    opacity: 0;
  }
}
</style>
