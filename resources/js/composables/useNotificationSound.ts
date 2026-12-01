/**
 * A soft two-note chime for new notifications, made with the Web Audio API
 * (no sound file). On by default; the speaker toggle in the notification
 * panel mutes it, remembered per browser.
 *
 * Browsers only allow sound after the person has interacted with the page,
 * so the first chime after a fresh load may be silent. With several tabs
 * open, only one of them plays it.
 */
import { ref } from 'vue'

const KEY = 'notification-sound'
const LOCK = 'notification-sound-last'

const enabled = ref(true)
try {
  enabled.value = localStorage.getItem(KEY) !== 'off'
} catch {
  /* storage blocked: keep the default */
}

let ctx: AudioContext | null = null

function audio(): AudioContext | null {
  if (typeof window === 'undefined') return null
  const Ctor = window.AudioContext || (window as any).webkitAudioContext
  if (!Ctor) return null
  ctx ??= new Ctor()
  return ctx
}

/** One soft bell-like note: a sine with a quick attack and a gentle fade. */
function note(ac: AudioContext, freq: number, start: number, length: number) {
  const osc = ac.createOscillator()
  const gain = ac.createGain()
  osc.type = 'sine'
  osc.frequency.value = freq
  gain.gain.setValueAtTime(0.0001, start)
  gain.gain.exponentialRampToValueAtTime(0.12, start + 0.015)
  gain.gain.exponentialRampToValueAtTime(0.0001, start + length)
  osc.connect(gain).connect(ac.destination)
  osc.start(start)
  osc.stop(start + length + 0.05)
}

export function useNotificationSound() {
  const play = () => {
    if (!enabled.value) return
    // One tab plays it, not every open tab.
    try {
      const last = Number(localStorage.getItem(LOCK) || 0)
      if (Date.now() - last < 1500) return
      localStorage.setItem(LOCK, String(Date.now()))
    } catch {
      /* no storage: just play */
    }
    const ac = audio()
    if (!ac) return
    if (ac.state === 'suspended') ac.resume().catch(() => {})
    const t = ac.currentTime + 0.01
    note(ac, 880, t, 0.35) // A5
    note(ac, 1318.5, t + 0.12, 0.5) // E6
  }

  const toggle = () => {
    enabled.value = !enabled.value
    try {
      localStorage.setItem(KEY, enabled.value ? 'on' : 'off')
    } catch {
      /* storage blocked */
    }
    if (enabled.value) play() // a preview, so you hear what you turned on
  }

  return { enabled, play, toggle }
}
