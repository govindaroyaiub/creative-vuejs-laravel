<script setup lang="ts">
/**
 * The step after a correct password when two-factor is on: the 6-digit code
 * from the authenticator app, or one of the recovery codes. Posts to
 * Fortify's two-factor.login.store, which logs the user in on success.
 */
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { nextTick, ref } from 'vue';

const useRecovery = ref(false);
const codeInput = ref<InstanceType<typeof Input> | null>(null);

const form = useForm({
    code: '',
    recovery_code: '',
});

const submit = () => {
    form.transform((data) => (useRecovery.value ? { recovery_code: data.recovery_code } : { code: data.code })).post(
        route('two-factor.login.store'),
        { onFinish: () => form.reset() },
    );
};

/** Digits only; sends on the sixth. */
const onCode = (value: string | number) => {
    form.code = String(value).replace(/\D/g, '').slice(0, 6);
    if (form.code.length === 6 && !form.processing) submit();
};

const toggle = async () => {
    useRecovery.value = !useRecovery.value;
    form.clearErrors();
    await nextTick();
    (document.getElementById(useRecovery.value ? 'recovery_code' : 'code') as HTMLInputElement | null)?.focus();
};
</script>

<template>
    <AuthLayout
        :title="useRecovery ? 'Use a recovery code' : 'Two-factor code'"
        :description="useRecovery ? 'Enter one of the recovery codes you saved when you turned on two-factor.' : 'Open your authenticator app and enter the 6-digit code for this account.'"
    >
        <Head title="Two-factor code" />

        <form class="space-y-6" @submit.prevent="submit">
            <div v-if="!useRecovery" class="grid gap-2">
                <Label for="code">Code</Label>
                <Input
                    id="code"
                    ref="codeInput"
                    :model-value="form.code"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="6"
                    autofocus
                    placeholder="123456"
                    class="text-center font-mono text-lg tracking-[0.4em]"
                    @update:model-value="onCode"
                />
                <InputError :message="form.errors.code" />
            </div>

            <div v-else class="grid gap-2">
                <Label for="recovery_code">Recovery code</Label>
                <Input id="recovery_code" v-model="form.recovery_code" autocomplete="off" placeholder="abcde-fghij" class="font-mono" />
                <InputError :message="form.errors.recovery_code" />
            </div>

            <Button type="submit" class="w-full" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                Log in
            </Button>

            <button type="button" class="block w-full text-center text-sm text-muted-foreground underline-offset-4 hover:underline" @click="toggle">
                {{ useRecovery ? 'Use the authenticator code instead' : 'Lost your phone? Use a recovery code' }}
            </button>
        </form>
    </AuthLayout>
</template>
