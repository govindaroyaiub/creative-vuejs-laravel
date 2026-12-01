<script setup lang="ts">
/**
 * /previews/review/{slug}: the client viewer (replacing Show2).
 *
 * The Show2 viewer, plus:
 *  - a comment row under every creative, and review mode (big stage, round
 *    history, compare, comments)
 *  - the round approval card (approve the whole round, withdraw, report an
 *    issue after delivery)
 *  - "Who are you?" (name + emailed code) before a guest's first comment or
 *    approval
 * Comments and approvals are saved on the server (ReviewController).
 */
import { computed, provide, reactive } from 'vue'
import Show2 from './Show2.vue'
import CreativeFooter from './Review/CreativeFooter.vue'
import ReviewMode from './Review/ReviewMode.vue'
import GuestGate from './Review/GuestGate.vue'
import RoundApproval from './Review/RoundApproval.vue'
import { createViewerIdentity, type ViewerIdentity } from './Review/useViewerIdentity'
import { createReviewDemo } from './Review/useReviewDemo'
import VideoShowcase from './Review/video/VideoShowcase.vue'
import { createShowcaseState } from './Review/video/useVideoFormat'
import SocialShowcase from './Review/social/SocialShowcase.vue'
import { createSocialShowcaseState } from './Review/social/useSocialShowcase'
import BannerShowcase from './Review/banner/BannerShowcase.vue'
import { createBannerShowcaseState } from './Review/banner/useBannerSlots'

const props = defineProps<{
  preview: any
  client: any
  headerLogo: any
  palette: any
  allColors: any[]
  authUserClientName: string
  previewId: number | string
  isAuthenticated: boolean
  initialPayload?: any
  history: Record<string, any[]>
  /** Who is looking (user / verified guest), or null until they comment or approve. */
  viewer?: ViewerIdentity | null
}>()

const demo = createReviewDemo({
  previewId: props.previewId,
  history: props.history,
  categories: props.initialPayload?.categories ?? [],
})

provide('reviewDemo', demo)
// Name + email (verified by code) before the first comment or approval.
const identity = createViewerIdentity(props.viewer ?? null, props.previewId)
provide('viewerIdentity', identity)
provide('creativeFooter', CreativeFooter)
// The round approval card docks at the bottom of Show2's sidebar; a floating
// copy (in the template) takes over while the sidebar is off screen.
provide('sidebarFooter', RoundApproval)
provide('roundDock', reactive({ count: 0 }))
// No Revision Notes button here: feedback lives on each creative. (The intro
// tour drops its notes step on its own, since the button is not on the page.)
provide('hideRevisionNotes', true)

// Video showcase: in-context frames (phone, laptop, TV, article), safe zones.
provide('videoShowcase', VideoShowcase)
provide('videoShowcaseState', createShowcaseState())
// Social showcase: feed (carousel), story, link ad, pin, profile grid.
provide('socialShowcase', SocialShowcase)
provide('socialShowcaseState', createSocialShowcaseState())
// Banner showcase: centred clean view, desktop site takeover, mobile article.
provide('bannerShowcase', BannerShowcase)
provide('bannerShowcaseState', createBannerShowcaseState())
const brandName = props.client?.name || 'Brand'
provide('videoBrand', {
  name: brandName,
  handle: brandName.toLowerCase().replace(/[^a-z0-9]+/g, ''),
  logo: props.client?.logo ? `/logos/${props.client.logo}` : null,
})

const show2Props = computed(() => {
  const { history: _history, ...rest } = props
  return rest
})

</script>

<template>
  <Show2 v-bind="show2Props" />
  <ReviewMode />
  <GuestGate />

  <RoundApproval />
</template>
