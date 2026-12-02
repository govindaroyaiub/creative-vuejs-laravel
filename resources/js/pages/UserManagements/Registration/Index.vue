<script setup lang="ts">
/**
 * Access Manager → Registration (super_admin only): open or close self sign-up.
 * Open: the login page shows "Sign up"; new accounts get role "user" with the
 * dashboard only and must verify their email. Closed: /register is a 404.
 */
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/pages/UserManagements/Layout.vue';
import { Head, router } from '@inertiajs/vue3';
import { CheckCircle2, Clock } from 'lucide-vue-next';
import { ref } from 'vue';

defineOptions({
    layout: (h: any, page: any) => h(AppLayout, { breadcrumbs: [{ title: 'Registration', href: '/user-managements/registration' }] }, () => page),
});

const props = defineProps<{
    open: boolean;
    signUps: { id: number; name: string; email: string; signed_up_at: string | null; verified: boolean }[];
}>();

const saving = ref(false);
const toggle = () => {
    saving.value = true;
    router.put('/user-managements/registration', { open: !props.open }, { preserveScroll: true, onFinish: () => (saving.value = false) });
};

const when = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '');
</script>

<template>
    <Head title="Registration" />
    <SettingsLayout>
        <div class="space-y-6 font-mono">
            <div>
                <h2 class="text-lg font-semibold text-black dark:text-white">Self sign-up</h2>
                <p class="mt-1 text-sm text-[#666666] dark:text-[#999999]">
                    Let people create their own account from the login page. They start with the dashboard only; you give them more access in Users.
                </p>
            </div>

            <div class="flex items-center justify-between gap-4 rounded-lg border-2 border-[#E8E8E8] p-4 dark:border-[#222222]">
                <div>
                    <p class="text-sm font-semibold text-black dark:text-white">{{ open ? 'Sign-up is open' : 'Sign-up is closed' }}</p>
                    <p class="mt-0.5 text-xs text-[#666666] dark:text-[#999999]">
                        {{ open ? 'The login page shows "Don\'t have an account? Sign up".' : 'Nobody can create an account on their own; /register shows "not found".' }}
                    </p>
                </div>
                <button
                    type="button"
                    role="switch"
                    :aria-checked="open"
                    aria-label="Allow self sign-up"
                    :disabled="saving"
                    class="relative inline-flex h-7 w-12 shrink-0 items-center rounded-full transition-colors disabled:opacity-60"
                    :class="open ? 'bg-[#D71921]' : 'bg-[#CCCCCC] dark:bg-[#333333]'"
                    @click="toggle"
                >
                    <span class="inline-block h-5 w-5 transform rounded-full bg-white transition-transform" :class="open ? 'translate-x-6' : 'translate-x-1'" />
                </button>
            </div>

            <ul class="space-y-1 text-xs text-[#666666] dark:text-[#999999]">
                <li>• New accounts: role <b>user</b>, access to the <b>dashboard only</b>, no client.</li>
                <li>• They must click the link in a verification email before they can use the app.</li>
                <li>• Super admins get a notification for every sign-up.</li>
            </ul>

            <div>
                <h3 class="mb-2 text-sm font-semibold text-black dark:text-white">Recent sign-ups</h3>
                <p v-if="!signUps.length" class="rounded-lg border-2 border-dashed border-[#E8E8E8] p-6 text-center text-sm text-[#666666] dark:border-[#222222]">
                    Nobody has signed up yet.
                </p>
                <ul v-else class="divide-y-2 divide-[#F0F0F0] rounded-lg border-2 border-[#E8E8E8] dark:divide-[#1A1A1A] dark:border-[#222222]">
                    <li v-for="u in signUps" :key="u.id" class="flex items-center gap-3 px-4 py-3 text-sm">
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-semibold text-black dark:text-white">{{ u.name }}</p>
                            <p class="truncate text-xs text-[#666666] dark:text-[#999999]">{{ u.email }} · {{ when(u.signed_up_at) }}</p>
                        </div>
                        <span v-if="u.verified" class="inline-flex items-center gap-1 text-xs text-emerald-600"><CheckCircle2 class="h-3.5 w-3.5" /> Verified</span>
                        <span v-else class="inline-flex items-center gap-1 text-xs text-amber-600"><Clock class="h-3.5 w-3.5" /> Waiting for email</span>
                    </li>
                </ul>
            </div>
        </div>
    </SettingsLayout>
</template>
