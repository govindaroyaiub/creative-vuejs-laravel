<script setup lang="ts">
/**
 * A miniature review page in a theme: what clients will see. The accents
 * colour only the interface (rounds, buttons, chips); the sample creatives
 * are fixed "client" banners on a neutral stage, identical in every theme.
 */
import { computed } from 'vue'
import { MessageSquare, Check, Sun, Moon } from 'lucide-vue-next'
import { deriveTheme, themeVars, type PaletteInput } from '@/lib/palette-theme'

const props = withDefaults(defineProps<{ palette: PaletteInput; mode?: 'light' | 'dark'; compact?: boolean }>(), {
  mode: 'light',
  compact: false,
})

const vars = computed(() => themeVars(deriveTheme(props.palette)[props.mode]))
</script>

<template>
  <div class="demo" :style="vars" :aria-label="`${mode === 'dark' ? 'Dark' : 'Light'} preview`">
    <!-- top bar -->
    <div class="bar">
      <span class="logo" />
      <span class="title">Talpa · Summer Ending Soon 25-26</span>
      <span class="seg">
        <span>R1</span>
        <span class="on">R2</span>
      </span>
      <component :is="mode === 'dark' ? Moon : Sun" class="mode-icon" />
    </div>

    <div class="body">
      <div class="row">
        <span class="label">Display campaign</span>
        <span class="chip">Latest</span>
      </div>

      <!-- neutral stage with the client's creatives -->
      <div class="stage">
        <span class="ad ad-mpu"><span>SALE</span></span>
        <span class="ad ad-hp"><span>−40%</span></span>
        <span v-if="!compact" class="ad ad-bb"><span>SUMMER SALE</span></span>
      </div>

      <div class="row">
        <span class="btn"><Check class="h-3 w-3" /> Approve</span>
        <span class="ghost"><MessageSquare class="h-3 w-3" /> 2</span>
        <span class="tag">{{ mode }}</span>
      </div>
    </div>
  </div>
</template>

<style scoped>
.demo {
  background: var(--t-bg);
  color: var(--t-text);
  border-radius: 0.875rem;
  overflow: hidden;
  border: 1px solid var(--t-line);
  font-size: 11px;
  min-width: 0;
}
.bar {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.55rem 0.7rem;
  border-bottom: 1px solid var(--t-line);
  background: var(--t-surface);
}
.logo {
  width: 1rem;
  height: 1rem;
  border-radius: 0.3rem;
  flex-shrink: 0;
  background: var(--t-accent);
}
.title {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-weight: 600;
}
.seg {
  margin-left: auto;
  display: flex;
  gap: 2px;
  padding: 2px;
  border-radius: 9999px;
  border: 1px solid var(--t-line);
  background: var(--t-bg);
  flex-shrink: 0;
}
.seg span {
  padding: 1px 0.5rem;
  border-radius: 9999px;
  color: var(--t-muted);
  font-size: 10px;
}
.seg span.on {
  background: var(--t-accent);
  color: var(--t-on-accent);
  font-weight: 600;
}
.mode-icon {
  width: 0.8rem;
  height: 0.8rem;
  color: var(--t-muted);
  flex-shrink: 0;
}
.body {
  display: grid;
  gap: 0.55rem;
  padding: 0.7rem;
}
.row {
  display: flex;
  align-items: center;
  gap: 0.4rem;
}
.label {
  color: var(--t-muted);
}
.chip {
  padding: 0 0.45rem;
  border-radius: 9999px;
  font-weight: 600;
  font-size: 10px;
  background: color-mix(in srgb, var(--t-accent2) 18%, transparent);
  color: var(--t-accent2-text);
}
/* Neutral in every theme: nothing tints the client's work. */
.stage {
  display: flex;
  align-items: flex-end;
  gap: 0.45rem;
  padding: 0.55rem;
  border-radius: 0.55rem;
  background: var(--t-stage);
  border: 1px solid var(--t-line);
}
/* Stand-in for the client's creative: quiet warm grey, so the theme's accents
   are what you judge here. Fixed in every theme, like real creatives. */
.ad {
  position: relative;
  display: grid;
  place-items: center;
  overflow: hidden;
  border-radius: 2px;
  color: #4a4743;
  font-weight: 700;
  letter-spacing: 0.06em;
  background: linear-gradient(170deg, #e7e4df 0%, #d3cec6 100%);
  box-shadow: 0 0 0 1px rgb(0 0 0 / 0.06);
}
/* a soft "product" shape, like an image area */
.ad::before {
  content: '';
  position: absolute;
  right: 10%;
  bottom: 12%;
  width: 34%;
  aspect-ratio: 1;
  border-radius: 30%;
  background: rgb(0 0 0 / 0.07);
}
.ad span {
  position: relative;
}
.ad-mpu {
  width: 30%;
  aspect-ratio: 300 / 250;
  font-size: 10px;
}
.ad-hp {
  width: 17%;
  aspect-ratio: 300 / 600;
  font-size: 9px;
}
.ad-bb {
  flex: 1;
  aspect-ratio: 728 / 250;
  font-size: 10px;
}
.btn {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  padding: 0.25rem 0.65rem;
  border-radius: 9999px;
  font-weight: 600;
  background: var(--t-accent);
  color: var(--t-on-accent);
}
.ghost {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  padding: 0.25rem 0.6rem;
  border-radius: 9999px;
  border: 1px solid var(--t-line);
  color: var(--t-text);
}
.tag {
  margin-left: auto;
  color: var(--t-muted);
  font-size: 9px;
  text-transform: uppercase;
  letter-spacing: 0.12em;
}
</style>
