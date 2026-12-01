<script setup lang="ts">
import { computed, inject } from 'vue'
import {
  ChevronRight, ChevronDown,
  Image as ImageIcon, Film, Share2, Sparkles,
  Folder, MessageSquare, Layers, GitBranch,
  CheckCircle2, PackageCheck,
} from 'lucide-vue-next'
import type { NodeKind, PreviewTree, AssetType } from './usePreviewTree'
import { isDbId } from './usePreviewTree'

const props = defineProps<{
  node: any
  kind: NodeKind
  depth: number
  /** Asset type if kind === 'asset' */
  assetType?: AssetType
  /** parent category type — propagated to determine version's asset list */
  categoryType?: AssetType
}>()

const tree = inject<PreviewTree>('tree')!

const key = computed(() =>
  props.kind === 'asset'
    ? `asset:${props.assetType}:${props.node.id}`
    : `${props.kind}:${props.node.id}`
)

const isSelected = computed(() => {
  const s = tree.selection.value
  if (!s) return false
  if (s.kind !== props.kind) return false
  if (s.id !== props.node.id) return false
  if (s.kind === 'asset' && s.assetType !== props.assetType) return false
  return true
})

const isOpen = computed(() => tree.isExpanded(key.value))
const isUnsaved = computed(() => !isDbId(props.node.id))

// ----- Determine children + child kind -----
const childList = computed(() => {
  if (props.kind === 'category') return props.node.feedbacks || []
  if (props.kind === 'feedback') return props.node.feedback_sets || []
  if (props.kind === 'set') return props.node.versions || []
  if (props.kind === 'version') {
    const t = props.categoryType
    if (t === 'banner') return props.node.banners || []
    if (t === 'video') return props.node.videos || []
    if (t === 'social') return props.node.socials || []
    if (t === 'gif') return props.node.gifs || []
  }
  return []
})

const childKind = computed<NodeKind | null>(() => {
  if (props.kind === 'category') return 'feedback'
  if (props.kind === 'feedback') return 'set'
  if (props.kind === 'set') return 'version'
  if (props.kind === 'version') return 'asset'
  return null
})

// ----- Display details -----
const icon = computed(() => {
  if (props.kind === 'category' || props.kind === 'asset') {
    const t = props.kind === 'category' ? props.node.type : props.assetType
    if (t === 'banner') return ImageIcon
    if (t === 'video') return Film
    if (t === 'social') return Share2
    if (t === 'gif') return Sparkles
  }
  if (props.kind === 'feedback') return MessageSquare
  if (props.kind === 'set') return Layers
  if (props.kind === 'version') return GitBranch
  return Folder
})

const label = computed(() => {
  if (props.kind === 'asset') {
    if (props.assetType === 'banner' || props.assetType === 'gif') {
      const w = props.node?.size?.width
      const h = props.node?.size?.height
      if (w && h) return `${w}×${h}`
    }
    if (props.assetType === 'video') {
      const w = props.node?.size?.width
      const h = props.node?.size?.height
      if (w && h) return `${w}×${h}`
      if (props.node?.codec) return props.node.codec
    }
    return props.node.name || `Asset #${props.node.id}`
  }
  if (props.kind === 'set' && !props.node.name) return 'Version'
  if (props.kind === 'version' && !props.node.name) return 'Set'
  return props.node.name || '(untitled)'
})

const childCount = computed(() => childList.value.length)

// ----- Interactions -----
/**
 * The whole row works like the arrow too: clicking a row you are already on
 * folds / unfolds it; clicking another row selects it and opens it (never
 * folds something you were not on).
 */
const onSelect = (e: MouseEvent) => {
  e.stopPropagation()
  const wasSelected = isSelected.value
  tree.select({
    kind: props.kind,
    id: props.node.id,
    ...(props.kind === 'asset' ? { assetType: props.assetType } : {}),
  })
  if (props.kind === 'asset' || childCount.value === 0) return
  if (wasSelected || !isOpen.value) tree.toggleExpand(key.value)
}

const onToggle = (e: MouseEvent) => {
  e.stopPropagation()
  tree.toggleExpand(key.value)
}

const childAssetType = computed<AssetType | undefined>(() =>
  props.kind === 'category' ? (props.node.type as AssetType) : props.categoryType
)
</script>

<template>
  <div>
    <button
      type="button"
      class="group relative flex w-full items-center gap-1.5 rounded-md py-1.5 pr-2 text-left text-[13px] transition-all duration-200 ease-p2-expo"
      :style="{
        paddingLeft: depth * 16 + 8 + 'px',
        ...(isSelected
          ? { background: 'linear-gradient(135deg, var(--p2-accent) 0%, var(--p2-accent-2) 100%)', color: 'white' }
          : { color: 'var(--p2-text)' }),
      }"
      :class="!isSelected && 'hover:bg-[var(--p2-accent-soft)]'"
      :data-selected="isSelected"
      @click="onSelect"
    >
      <!-- Expand chevron (or spacer for assets) -->
      <span
        v-if="kind !== 'asset'"
        class="grid h-4 w-4 shrink-0 place-items-center"
        @click.stop="onToggle"
      >
        <ChevronDown v-if="isOpen" class="h-3 w-3" />
        <ChevronRight v-else class="h-3 w-3" />
      </span>
      <span v-else class="h-4 w-4 shrink-0" />

      <!-- Type icon -->
      <component :is="icon" class="h-3.5 w-3.5 shrink-0 opacity-80" />

      <!-- Label -->
      <span class="min-w-0 flex-1 truncate font-medium">{{ label }}</span>

      <!-- Status badges -->
      <PackageCheck
        v-if="kind === 'feedback' && node.is_delivered === 1"
        class="h-3 w-3 shrink-0"
        :class="isSelected ? 'text-white/90' : 'text-emerald-600'"
        aria-label="Delivered"
      />
      <CheckCircle2
        v-else-if="kind === 'feedback' && node.is_approved === 1"
        class="h-3 w-3 shrink-0"
        :class="isSelected ? 'text-white/90' : 'text-emerald-500'"
        aria-label="Approved"
      />
      <span
        v-if="isUnsaved"
        class="h-1.5 w-1.5 shrink-0 rounded-full bg-amber-500"
        title="Unsaved"
      />
      <span
        v-if="!isSelected && kind !== 'asset' && childCount > 0"
        class="p2-mono shrink-0 rounded-md px-1 text-[10px] tabular-nums text-[var(--p2-text-muted)]"
        :style="{ background: 'var(--p2-accent-soft)' }"
      >
        {{ childCount }}
      </span>
    </button>

    <!-- Recursive children -->
    <div v-if="isOpen && childKind && childList.length">
      <TreeNode
        v-for="child in childList"
        :key="child.id"
        :node="child"
        :kind="childKind"
        :depth="depth + 1"
        v-bind="{
          ...(childKind === 'asset' && childAssetType ? { assetType: childAssetType } : {}),
          ...(childAssetType ? { categoryType: childAssetType } : {}),
        }"
      />
    </div>
  </div>
</template>
