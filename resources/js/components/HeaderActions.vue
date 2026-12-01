<script setup lang="ts">
/**
 * Notification bell + user menu: the right end of every header. Shared by the
 * app header and the Update2 editor's top bar, which has its own look
 * (`variant="editor"` uses the editor's --p2-* theme tokens).
 */
import NotificationCenter from '@/components/NotificationCenter.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useInitials } from '@/composables/useInitials';
import type { SharedData, User } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = withDefaults(defineProps<{ variant?: 'app' | 'editor' }>(), { variant: 'app' });

const page = usePage<SharedData>();
const user = computed(() => page.props.auth.user as User);
const { getInitials } = useInitials();
const showAvatar = computed(() => !!user.value?.avatar);

const editor = computed(() => props.variant === 'editor');

/** Editor buttons: 1px hairline pill like the rest of the Update2 top bar. */
const editorTrigger =
    'border border-[var(--p2-border)] bg-[var(--p2-surface)] text-[var(--p2-text-muted)] hover:text-[var(--p2-accent)] hover:bg-[var(--p2-surface)]';
const appTrigger =
    'border-2 border-[#CCCCCC] dark:border-[#333333] hover:border-black dark:hover:border-white data-[state=open]:border-black dark:data-[state=open]:border-white';
</script>

<template>
    <div v-if="user" class="flex items-center gap-2">
        <NotificationCenter :trigger-class="editor ? editorTrigger : undefined" />

        <DropdownMenu>
            <DropdownMenuTrigger as-child>
                <Button
                    variant="ghost"
                    size="icon"
                    class="h-9 w-9 rounded-full"
                    :class="[editor ? editorTrigger : appTrigger, editor ? 'hidden sm:inline-flex' : '']"
                    :title="user.name"
                >
                    <Avatar class="h-8 w-8 rounded-full">
                        <AvatarImage v-if="showAvatar" :src="user.avatar!" :alt="user.name" />
                        <AvatarFallback class="text-xs font-mono font-semibold text-black dark:text-white">
                            {{ getInitials(user.name) }}
                        </AvatarFallback>
                    </Avatar>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                class="w-56 rounded-lg border-2 border-[#CCCCCC] dark:border-[#222222] bg-white dark:bg-black"
                align="end"
                :side-offset="8"
            >
                <UserMenuContent :user="user" />
            </DropdownMenuContent>
        </DropdownMenu>
    </div>
</template>
