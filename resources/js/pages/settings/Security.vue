<script setup lang="ts">
/**
 * Settings → Security: two-factor sign-in with an authenticator app.
 *
 * Off → Enable (asks the password first) → scan the QR code → enter one code
 * to confirm → save the recovery codes → On. All steps use Fortify's
 * /user/two-factor-* endpoints (JSON), so nothing is turned on until the
 * first code proves the app is set up.
 */
import HeadingSmall from '@/components/HeadingSmall.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { Head, router } from '@inertiajs/vue3';
import axios from 'axios';
import { Copy, Download, KeyRound, LoaderCircle, ShieldCheck, ShieldOff } from 'lucide-vue-next';
import { onMounted, ref } from 'vue';

defineOptions({
    layout: (h: any, page: any) => h(AppLayout, { breadcrumbs: [{ title: 'Security settings', href: '/settings/security' }] }, () => page),
});

const props = defineProps<{ twoFactorEnabled: boolean; twoFactorPending: boolean }>();

type Stage = 'off' | 'setup' | 'on';
const stage = ref<Stage>(props.twoFactorEnabled ? 'on' : props.twoFactorPending ? 'setup' : 'off');
const busy = ref(false);
const error = ref('');

// Setup
const qrSvg = ref('');
const secretKey = ref('');
const code = ref('');

// Recovery codes (shown right after setup, or on request)
const recoveryCodes = ref<string[]>([]);

// Password check before sensitive steps
const askPassword = ref(false);
const password = ref('');
let afterPassword: (() => Promise<void>) | null = null;

/** Run `action` once the password was confirmed recently; otherwise ask for it first. */
async function withPassword(action: () => Promise<void>) {
    error.value = '';
    const { data } = await axios.get('/user/confirmed-password-status');
    if (data.confirmed) return action();
    afterPassword = action;
    password.value = '';
    askPassword.value = true;
}

async function submitPassword() {
    busy.value = true;
    error.value = '';
    try {
        await axios.post('/user/confirm-password', { password: password.value });
        askPassword.value = false;
        const run = afterPassword;
        afterPassword = null;
        await run?.();
    } catch (e: any) {
        error.value = e?.response?.data?.errors?.password?.[0] || 'That password is not right.';
    } finally {
        busy.value = false;
    }
}

async function loadSetup() {
    const [qr, key] = await Promise.all([axios.get('/user/two-factor-qr-code'), axios.get('/user/two-factor-secret-key')]);
    qrSvg.value = qr.data.svg;
    secretKey.value = key.data.secretKey;
}

const enable = () =>
    withPassword(async () => {
        busy.value = true;
        try {
            await axios.post('/user/two-factor-authentication');
            await loadSetup();
            stage.value = 'setup';
        } finally {
            busy.value = false;
        }
    });

async function confirm() {
    busy.value = true;
    error.value = '';
    try {
        await axios.post('/user/confirmed-two-factor-authentication', { code: code.value });
        recoveryCodes.value = (await axios.get('/user/two-factor-recovery-codes')).data;
        stage.value = 'on';
        router.reload({ only: ['twoFactorEnabled', 'twoFactorPending'] });
    } catch (e: any) {
        error.value = e?.response?.data?.errors?.code?.[0] || 'That code is not right. Check the time on your phone and try the newest code.';
    } finally {
        busy.value = false;
    }
}

const showCodes = () =>
    withPassword(async () => {
        recoveryCodes.value = (await axios.get('/user/two-factor-recovery-codes')).data;
    });

const regenerate = () =>
    withPassword(async () => {
        await axios.post('/user/two-factor-recovery-codes');
        recoveryCodes.value = (await axios.get('/user/two-factor-recovery-codes')).data;
    });

const disable = () =>
    withPassword(async () => {
        if (!window.confirm('Turn off two-factor sign-in? Your account will only be protected by its password.')) return;
        busy.value = true;
        try {
            await axios.delete('/user/two-factor-authentication');
            stage.value = 'off';
            recoveryCodes.value = [];
            qrSvg.value = '';
            router.reload({ only: ['twoFactorEnabled', 'twoFactorPending'] });
        } finally {
            busy.value = false;
        }
    });

const copied = ref(false);
async function copyCodes() {
    try {
        await navigator.clipboard.writeText(recoveryCodes.value.join('\n'));
        copied.value = true;
        setTimeout(() => (copied.value = false), 1500);
    } catch {
        /* clipboard blocked */
    }
}

function downloadCodes() {
    const blob = new Blob([`Recovery codes (each works once)\n\n${recoveryCodes.value.join('\n')}\n`], { type: 'text/plain' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'recovery-codes.txt';
    a.click();
    URL.revokeObjectURL(a.href);
}

// Came back mid-setup (enabled but not confirmed): show the QR again.
onMounted(() => {
    if (stage.value === 'setup') withPassword(loadSetup);
});
</script>

<template>
    <Head title="Security settings" />

    <SettingsLayout>
        <div class="space-y-6 font-mono">
            <HeadingSmall
                title="Two-factor sign-in"
                description="Ask for a 6-digit code from an authenticator app (Google Authenticator, Microsoft Authenticator, Authy…) after your password."
            />

            <!-- Password check -->
            <form v-if="askPassword" class="space-y-3 rounded-lg border p-4" @submit.prevent="submitPassword">
                <Label for="confirm-password">Confirm your password to continue</Label>
                <Input id="confirm-password" v-model="password" type="password" autocomplete="current-password" autofocus />
                <InputError :message="error" />
                <div class="flex gap-2">
                    <Button type="submit" :disabled="busy || !password">
                        <LoaderCircle v-if="busy" class="h-4 w-4 animate-spin" /> Confirm
                    </Button>
                    <Button type="button" variant="ghost" @click="askPassword = false">Cancel</Button>
                </div>
            </form>

            <!-- Off -->
            <div v-else-if="stage === 'off'" class="space-y-4">
                <p class="flex items-center gap-2 text-sm text-muted-foreground"><ShieldOff class="h-4 w-4" /> Two-factor sign-in is off.</p>
                <Button :disabled="busy" @click="enable">
                    <LoaderCircle v-if="busy" class="h-4 w-4 animate-spin" />
                    Turn on two-factor
                </Button>
            </div>

            <!-- Setup: scan + confirm -->
            <div v-else-if="stage === 'setup'" class="space-y-5">
                <ol class="list-decimal space-y-1 pl-5 text-sm text-muted-foreground">
                    <li>Open your authenticator app and add an account.</li>
                    <li>Scan this QR code (or type the key below).</li>
                    <li>Enter the 6-digit code the app shows.</li>
                </ol>
                <div class="flex flex-wrap items-start gap-6">
                    <!-- Fortify's QR code (SVG it generates itself) -->
                    <div class="rounded-lg border bg-white p-3" v-html="qrSvg" />
                    <div class="min-w-0 space-y-2 text-sm">
                        <p class="text-muted-foreground">Can't scan? Enter this key:</p>
                        <code class="block break-all rounded bg-muted px-2 py-1.5 text-xs">{{ secretKey }}</code>
                    </div>
                </div>
                <form class="space-y-2" @submit.prevent="confirm">
                    <Label for="confirm-code">Code from the app</Label>
                    <div class="flex max-w-xs gap-2">
                        <Input id="confirm-code" v-model="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="123456" class="font-mono tracking-[0.3em]" />
                        <Button type="submit" :disabled="busy || code.length !== 6">
                            <LoaderCircle v-if="busy" class="h-4 w-4 animate-spin" /> Confirm
                        </Button>
                    </div>
                    <InputError :message="error" />
                </form>
            </div>

            <!-- On -->
            <div v-else class="space-y-4">
                <p class="flex items-center gap-2 text-sm text-emerald-600"><ShieldCheck class="h-4 w-4" /> Two-factor sign-in is on.</p>

                <div v-if="recoveryCodes.length" class="space-y-3 rounded-lg border p-4">
                    <p class="flex items-center gap-2 text-sm font-medium"><KeyRound class="h-4 w-4" /> Recovery codes</p>
                    <p class="text-xs text-muted-foreground">
                        Keep these somewhere safe (a password manager is ideal). Each one works once, if you lose your phone.
                    </p>
                    <div class="grid grid-cols-2 gap-1.5 rounded bg-muted p-3 text-xs">
                        <code v-for="c in recoveryCodes" :key="c">{{ c }}</code>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Button size="sm" variant="outline" @click="copyCodes"><Copy class="h-3.5 w-3.5" /> {{ copied ? 'Copied' : 'Copy' }}</Button>
                        <Button size="sm" variant="outline" @click="downloadCodes"><Download class="h-3.5 w-3.5" /> Download</Button>
                        <Button size="sm" variant="ghost" @click="regenerate">Make new codes</Button>
                    </div>
                </div>

                <div class="flex flex-wrap gap-2">
                    <Button v-if="!recoveryCodes.length" variant="outline" @click="showCodes">Show recovery codes</Button>
                    <Button variant="destructive" :disabled="busy" @click="disable">Turn off two-factor</Button>
                </div>
            </div>
        </div>
    </SettingsLayout>
</template>
