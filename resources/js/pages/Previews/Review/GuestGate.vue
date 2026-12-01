<script setup lang="ts">
/**
 * "Who are you?": asked once per device, the first time someone comments or
 * approves in the viewer. Step 1 name + email, step 2 the emailed code.
 * See useViewerIdentity.ts and App\Services\GuestAuth.
 */
import { computed, inject, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import axios from 'axios'
import { Loader2, Mail, X } from 'lucide-vue-next'
import type { ViewerIdentityApi } from './useViewerIdentity'

const identity = inject<ViewerIdentityApi>('viewerIdentity')!

const step = ref<'details' | 'code'>('details')
const name = ref('')
const email = ref('')
const code = ref('')
const busy = ref(false)
const error = ref('')
const minutes = ref(10)
const resendIn = ref(0)
let timer: number | undefined

const codeInput = ref<HTMLInputElement | null>(null)
const nameInput = ref<HTMLInputElement | null>(null)

const NAME_KEY = 'viewer-guest-name'
const EMAIL_KEY = 'viewer-guest-email'

watch(identity.gateOpen, async (open) => {
  if (!open) return
  step.value = 'details'
  code.value = ''
  error.value = ''
  try {
    name.value ||= localStorage.getItem(NAME_KEY) || ''
    email.value ||= localStorage.getItem(EMAIL_KEY) || ''
  } catch {
    /* storage blocked */
  }
  await nextTick()
  nameInput.value?.focus()
})

const countdown = () => {
  resendIn.value = 30
  window.clearInterval(timer)
  timer = window.setInterval(() => {
    resendIn.value -= 1
    if (resendIn.value <= 0) window.clearInterval(timer)
  }, 1000)
}
onBeforeUnmount(() => window.clearInterval(timer))

const canSend = computed(() => name.value.trim().length > 0 && /^\S+@\S+\.\S+$/.test(email.value.trim()))

async function sendCode() {
  if (!canSend.value || busy.value) return
  busy.value = true
  error.value = ''
  try {
    const { data } = await axios.post('/guest/code', {
      name: name.value.trim(),
      email: email.value.trim(),
      preview_id: identity.previewId,
    })
    minutes.value = data.minutes ?? 10
    try {
      localStorage.setItem(NAME_KEY, name.value.trim())
      localStorage.setItem(EMAIL_KEY, email.value.trim())
    } catch {
      /* storage blocked */
    }
    step.value = 'code'
    code.value = ''
    countdown()
    await nextTick()
    codeInput.value?.focus()
  } catch (e: any) {
    error.value = e?.response?.data?.message || Object.values(e?.response?.data?.errors ?? {})[0]?.[0] || 'Could not send the code. Try again.'
  } finally {
    busy.value = false
  }
}

async function verify() {
  if (code.value.length !== 6 || busy.value) return
  busy.value = true
  error.value = ''
  try {
    const { data } = await axios.post('/guest/verify', { email: email.value.trim(), code: code.value })
    identity.verified(data)
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Could not check the code.'
    code.value = ''
    codeInput.value?.focus()
  } finally {
    busy.value = false
  }
}

/** Digits only; submit on the sixth. */
const onCode = (e: Event) => {
  code.value = (e.target as HTMLInputElement).value.replace(/\D/g, '').slice(0, 6)
  if (code.value.length === 6) verify()
}
</script>

<template>
  <Teleport defer to=".show2-root">
    <Transition name="gate">
      <div v-if="identity.gateOpen.value" class="fixed inset-0 z-[90] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="guest-gate-title">
        <div class="absolute inset-0 backdrop-blur-sm" style="background: rgb(0 0 0 / 0.45)" @click="identity.cancel()" />

        <div class="relative w-full max-w-sm rounded-2xl border p-6 shadow-2xl" :style="{ borderColor: 'var(--p2-border)', background: 'var(--p2-surface)' }">
          <button type="button" class="absolute right-3 top-3 grid h-8 w-8 place-items-center rounded-full text-[var(--p2-text-muted)] hover:text-[var(--p2-text)]" aria-label="Close" @click="identity.cancel()">
            <X class="h-4 w-4" />
          </button>

          <!-- 1. who -->
          <form v-if="step === 'details'" class="space-y-4" @submit.prevent="sendCode">
            <div>
              <h2 id="guest-gate-title" class="text-lg font-semibold tracking-tight text-[var(--p2-text)]">Who are you?</h2>
              <p class="mt-1 text-sm text-[var(--p2-text-muted)]">
                So the team knows who said what {{ identity.reason.value }}. We'll email you a code; this device is remembered for 30 days.
              </p>
            </div>
            <div>
              <label for="guest-name" class="mb-1 block text-xs font-medium text-[var(--p2-text-muted)]">Your name</label>
              <input id="guest-name" ref="nameInput" v-model="name" type="text" autocomplete="name" maxlength="80" class="field" placeholder="Sarah Chen" />
            </div>
            <div>
              <label for="guest-email" class="mb-1 block text-xs font-medium text-[var(--p2-text-muted)]">Work email</label>
              <input id="guest-email" v-model="email" type="email" autocomplete="email" maxlength="191" class="field" placeholder="sarah@company.com" />
            </div>
            <p v-if="error" class="text-xs text-rose-500" role="alert">{{ error }}</p>
            <button type="submit" class="primary w-full" :disabled="!canSend || busy">
              <Loader2 v-if="busy" class="h-4 w-4 animate-spin" />
              <Mail v-else class="h-4 w-4" />
              Send me a code
            </button>
          </form>

          <!-- 2. code -->
          <div v-else class="space-y-4">
            <div>
              <h2 id="guest-gate-title" class="text-lg font-semibold tracking-tight text-[var(--p2-text)]">Check your email</h2>
              <p class="mt-1 text-sm text-[var(--p2-text-muted)]">
                We sent a 6-digit code to <b class="font-medium text-[var(--p2-text)]">{{ email }}</b>. It works for {{ minutes }} minutes.
              </p>
            </div>
            <div>
              <label for="guest-code" class="sr-only">Code</label>
              <input
                id="guest-code"
                ref="codeInput"
                :value="code"
                inputmode="numeric"
                autocomplete="one-time-code"
                maxlength="6"
                class="field text-center font-mono text-2xl tracking-[0.5em]"
                placeholder="••••••"
                :disabled="busy"
                @input="onCode"
              />
            </div>
            <p v-if="error" class="text-xs text-rose-500" role="alert">{{ error }}</p>
            <div class="flex items-center justify-between text-xs">
              <button type="button" class="text-[var(--p2-text-muted)] hover:text-[var(--p2-text)]" @click="step = 'details'">Change email</button>
              <button type="button" class="font-medium text-[var(--p2-accent)] disabled:text-[var(--p2-text-subtle)]" :disabled="resendIn > 0 || busy" @click="sendCode">
                {{ resendIn > 0 ? `Resend in ${resendIn}s` : 'Resend code' }}
              </button>
            </div>
            <p v-if="busy" class="flex items-center justify-center gap-2 text-xs text-[var(--p2-text-muted)]"><Loader2 class="h-3.5 w-3.5 animate-spin" /> Checking…</p>
          </div>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<style scoped>
.field {
  width: 100%;
  border-radius: 0.75rem;
  border: 1px solid var(--p2-border);
  background: var(--p2-bg, transparent);
  padding: 0.6rem 0.8rem;
  font-size: 0.875rem;
  color: var(--p2-text);
  outline: none;
}
.field:focus {
  border-color: var(--p2-accent);
}
.primary {
  display: inline-flex;
  height: 2.5rem;
  align-items: center;
  justify-content: center;
  gap: 0.5rem;
  border-radius: 9999px;
  background: var(--p2-accent);
  color: var(--p2-on-accent, #fff);
  font-size: 0.875rem;
  font-weight: 600;
}
.primary:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}
.gate-enter-active,
.gate-leave-active {
  transition: opacity 0.2s ease;
}
.gate-enter-from,
.gate-leave-to {
  opacity: 0;
}
</style>
