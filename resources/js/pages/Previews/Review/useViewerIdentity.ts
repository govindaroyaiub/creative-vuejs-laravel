/**
 * Who is using the viewer: a logged-in user, a verified guest, or nobody yet.
 *
 * Viewing needs no identity. Commenting and approving call `ensure()`, which
 * resolves at once for a known viewer and otherwise opens the "Who are you?"
 * popup (GuestGate.vue): name + email, then the emailed 6-digit code. The
 * device is remembered for 30 days (App\Services\GuestAuth).
 */
import { ref } from 'vue'
import axios from 'axios'

export interface ViewerIdentity {
  kind: 'user' | 'guest'
  name: string
  email: string
  /** "Sarah (talpa.nl)" for guests, the user's name otherwise. */
  label: string
  /** Planet Nine / the preview's team: can resolve comments. */
  team?: boolean | undefined
}

export function createViewerIdentity(initial: ViewerIdentity | null, previewId: number | string) {
  const viewer = ref<ViewerIdentity | null>(initial)
  const gateOpen = ref(false)
  /** Why the popup opened, e.g. "to comment": shown in its title. */
  const reason = ref('')
  let waiting: { resolve: (v: ViewerIdentity) => void; reject: (e: Error) => void }[] = []

  const ensure = (why = 'to continue'): Promise<ViewerIdentity> => {
    if (viewer.value) return Promise.resolve(viewer.value)
    reason.value = why
    gateOpen.value = true
    return new Promise((resolve, reject) => waiting.push({ resolve, reject }))
  }

  const verified = (v: ViewerIdentity) => {
    viewer.value = v
    gateOpen.value = false
    waiting.forEach((w) => w.resolve(v))
    waiting = []
  }

  const cancel = () => {
    gateOpen.value = false
    waiting.forEach((w) => w.reject(new Error('cancelled')))
    waiting = []
  }

  const signOut = async () => {
    await axios.post('/guest/logout')
    if (viewer.value?.kind === 'guest') viewer.value = null
  }

  return { viewer, gateOpen, reason, ensure, verified, cancel, signOut, previewId }
}

export type ViewerIdentityApi = ReturnType<typeof createViewerIdentity>
