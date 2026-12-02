<script setup lang="ts">
/**
 * The row under each creative in the review viewer:
 *  - Comment: opens this creative's thread right here, under it (one at a time)
 *  - Review: opens review mode (big stage, compare rounds, history)
 * Approval is per round (RoundApproval.vue), not per creative. Rendered by Show2's AssetCanvas through the `creativeFooter`
 * injection, so Show2 itself is unchanged.
 */
import { computed, inject, watchEffect } from 'vue'
import { MessageSquare, Maximize2, X } from 'lucide-vue-next'
import CommentThread from './CommentThread.vue'
import { assetKeyOf, type ReviewDemo } from './useReviewDemo'

const props = defineProps<{
  asset: any
  type: string
  context: any
}>()

const demo = inject<ReviewDemo>('reviewDemo')!

const assetKey = computed(() => assetKeyOf(props.type, props.asset))
const counts = computed(() => demo.countFor(assetKey.value))

// Tells the store which round is on screen (round summary + review nav).
watchEffect(() => demo.trackRound(props.context, props.type))

const open = () => demo.openReview(assetKey.value)

/** This creative in the round on screen, as the thread expects it. */
const entry = computed(() => demo.view.round.find((i) => i.assetKey === assetKey.value) ?? null)
const inlineOpen = computed(() => demo.view.inline === assetKey.value)
const toggleComments = () => {
  demo.view.inline = inlineOpen.value ? null : assetKey.value
}
</script>

<template>
  <div>
    <div
      class="mt-1.5 flex items-center gap-1 text-[11px]"
      :style="{ color: 'var(--p2-text-muted)' }"
    >
      <button
        type="button"
        class="cf-btn inline-flex h-7 items-center gap-1.5 rounded-full px-2.5"
        :class="[counts.open ? 'cf-open' : '', inlineOpen ? 'cf-on' : '']"
        :aria-expanded="inlineOpen"
        data-tour="comment"
        :aria-label="counts.total ? `${counts.total} comments, ${counts.open} open` : 'Add a comment'"
        @click="toggleComments"
      >
        <MessageSquare class="h-3.5 w-3.5" />
        <span v-if="counts.total" class="p2-mono tabular-nums">{{ counts.total }}</span>
        <span v-else>Comment</span>
        <span v-if="counts.open" class="h-1.5 w-1.5 rounded-full" :style="{ background: 'var(--p2-accent)' }" />
      </button>

      <button
        type="button"
        class="cf-btn ml-auto inline-flex h-7 items-center gap-1.5 rounded-full px-2.5"
        title="Open in review mode: big view, compare rounds, history"
        data-tour="review-mode"
        @click="open"
      >
        <Maximize2 class="h-3.5 w-3.5" /> Review
      </button>
    </div>

    <!-- The thread, right under the creative -->
    <Transition name="cf-thread">
      <div
        v-if="inlineOpen && entry"
        class="mt-2 flex max-h-[26rem] flex-col overflow-hidden rounded-2xl border"
        :style="{ borderColor: 'var(--p2-border)', background: 'var(--p2-surface)' }"
      >
        <div class="flex shrink-0 items-center justify-between border-b px-4 py-2" :style="{ borderColor: 'var(--p2-hairline)' }">
          <span class="p2-label">Comments · {{ entry.roundName }}</span>
          <button type="button" class="grid h-6 w-6 place-items-center rounded-full text-[var(--p2-text-muted)] hover:text-[var(--p2-text)]" aria-label="Close comments" @click="demo.view.inline = null">
            <X class="h-3.5 w-3.5" />
          </button>
        </div>
        <CommentThread :entry="entry" :is-video="false" />
      </div>
    </Transition>
  </div>
</template>

<style scoped>
.cf-btn {
  transition: background 200ms var(--p2-ease-expo), color 200ms var(--p2-ease-expo);
}
.cf-btn:hover {
  background: var(--p2-accent-soft);
  color: var(--p2-text);
}
.cf-open {
  color: var(--p2-text);
}
.cf-on {
  background: var(--p2-accent-soft);
  color: var(--p2-text);
}
.cf-thread-enter-active,
.cf-thread-leave-active {
  transition: opacity 0.18s ease, transform 0.18s ease;
}
.cf-thread-enter-from,
.cf-thread-leave-to {
  opacity: 0;
  transform: translateY(-4px);
}
</style>
