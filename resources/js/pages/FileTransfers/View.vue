<script setup lang="ts">
/**
 * The page a client opens from "Your files are ready": the delivered files,
 * in the same calm style as the Review viewer. The preview's theme colours
 * the buttons (never the files); light by default, dark with the app's
 * appearance. One screen on desktop: only the file list scrolls.
 */
import { contrast } from '@/lib/palette-theme';
import { Head } from '@inertiajs/vue3';
import { useAppearance } from '@/composables/useAppearance';
import PaletteSwitcher from '@/pages/Previews/Show2/PaletteSwitcher.vue';
import { Check, ChevronDown, Copy, Download, ExternalLink, FileArchive, FileImage, FileVideo, File as FileIcon, Folder, Moon, Package, Palette, Sun } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

interface InsideItem {
    folder: string;
    name: string;
    kind: string;
}
interface Creative {
    type: string;
    label: string;
    folder: string;
    thumb: string;
}
interface Journey {
    rounds: { name: string; storyboard: boolean; approved?: boolean }[];
    round_count: number;
    creatives: number;
    days: number | null;
}
interface TransferFile {
    path: string;
    name: string;
    size: number | null;
    contents: InsideItem[];
}

const props = defineProps<{
    fileTransfer: {
        slug?: string;
        name?: string;
        client?: string;
        user?: string;
        created_at?: string;
        file_paths: string[];
        files?: TransferFile[];
        round?: string | null;
        creatives?: Creative[];
        journey?: Journey | null;
    };
    palette?: { id?: number; name?: string; primary?: string; secondary?: string } | null;
    previewUrl?: string | null;
    themes?: { id: number; name: string; primary: string; secondary: string }[];
    previewId?: number | null;
}>();

const ft = computed(() => props.fileTransfer);
/** Older payloads only had paths: fall back to them. */
const files = computed<TransferFile[]>(
    () => ft.value.files ?? ft.value.file_paths.map((p) => ({ path: p, name: p.split('/').pop() || p, size: null, contents: [] })),
);

/**
 * The viewer can pick another theme for themselves, kept in their browser.
 * Same key as the Review / Show2 picker, so a theme chosen there carries over.
 */
const themeKey = computed(() => (props.previewId ? `preview-theme:${props.previewId}` : `delivery-theme:${props.fileTransfer.slug ?? ''}`));
const pickedId = ref<number | null>(null);
const theme = computed(() => props.themes?.find((t) => t.id === pickedId.value) ?? props.palette ?? null);
const themeOpen = ref(false);
const pickTheme = (id: number) => {
    pickedId.value = id === props.palette?.id ? null : id;
    themeOpen.value = false;
    try {
        if (pickedId.value) localStorage.setItem(themeKey.value, String(id));
        else localStorage.removeItem(themeKey.value);
    } catch {
        /* storage blocked: the pick lasts for this visit */
    }
};
onMounted(() => {
    try {
        const saved = Number(localStorage.getItem(themeKey.value));
        if (saved && props.themes?.some((t) => t.id === saved)) pickedId.value = saved;
    } catch {
        /* storage blocked */
    }
});

const accent = computed(() => (/^#[0-9a-f]{6}$/i.test(theme.value?.primary ?? '') ? theme.value!.primary! : '#18181b'));
const onAccent = computed(() => (contrast(accent.value, '#ffffff') < contrast(accent.value, '#111113') ? '#111113' : '#ffffff'));
const accent2 = computed(() => (/^#[0-9a-f]{6}$/i.test(theme.value?.secondary ?? '') ? theme.value!.secondary! : accent.value));
const themeStyle = computed(() => ({ '--accent': accent.value, '--accent-2': accent2.value, '--on-accent': onAccent.value }));

/**
 * Two big blurred balls in the theme's colours behind the page. One of three
 * motions is picked at random on each visit:
 *  - bounce: drift, bouncing off the edges and off each other (elastic)
 *  - orbit: circling a shared centre, like a binary star
 *  - eight: each tracing a slow figure-eight, crossing now and then
 * Slow on purpose; still with reduced motion. Decoration only: the creatives
 * keep their own solid neutral tiles on top.
 */
type OrbMotion = 'bounce' | 'orbit' | 'eight';
const ORB_MOTIONS: OrbMotion[] = ['bounce', 'orbit', 'eight'];
const orbMotion = ORB_MOTIONS[Math.floor(Math.random() * ORB_MOTIONS.length)]!;

const orbA = ref<HTMLElement | null>(null);
const orbB = ref<HTMLElement | null>(null);
let orbFrame = 0;
const startOrbs = () => {
    const els = [orbA.value, orbB.value];
    if (els.some((e) => !e)) return;
    const W = () => window.innerWidth;
    const H = () => window.innerHeight;
    const r = () => Math.max(160, Math.min(W(), H()) * 0.32);
    const balls = [
        { x: W() * 0.25, y: H() * 0.3, vx: 34, vy: 22 },
        { x: W() * 0.72, y: H() * 0.68, vx: -28, vy: -26 },
    ];
    const place = () =>
        balls.forEach((b, i) => {
            const size = r() * 2;
            els[i]!.style.width = els[i]!.style.height = `${size}px`;
            els[i]!.style.transform = `translate3d(${b.x - size / 2}px, ${b.y - size / 2}px, 0)`;
        });
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return place();

    const bounce = (dt: number) => {
        const R = r();
        for (const b of balls) {
            b.x += b.vx * dt;
            b.y += b.vy * dt;
            // walls (the centre may go a little past the edge: it is a soft glow)
            if (b.x < R * 0.3 || b.x > W() - R * 0.3) b.vx *= -1;
            if (b.y < R * 0.3 || b.y > H() - R * 0.3) b.vy *= -1;
            b.x = Math.min(Math.max(b.x, R * 0.3), W() - R * 0.3);
            b.y = Math.min(Math.max(b.y, R * 0.3), H() - R * 0.3);
        }
        // each other: swap the velocity along the line between the centres
        const [a, c] = balls as [(typeof balls)[0], (typeof balls)[0]];
        const dx = c.x - a.x;
        const dy = c.y - a.y;
        const dist = Math.hypot(dx, dy) || 1;
        if (dist < R * 1.6) {
            const nx = dx / dist;
            const ny = dy / dist;
            const rel = (a.vx - c.vx) * nx + (a.vy - c.vy) * ny;
            if (rel > 0) {
                a.vx -= rel * nx;
                a.vy -= rel * ny;
                c.vx += rel * nx;
                c.vy += rel * ny;
            }
        }
    };

    // a full turn about every 40 s, on a slightly squashed circle
    const orbit = (t: number) => {
        const angle = (t / 40) * Math.PI * 2;
        const rx = W() * 0.26;
        const ry = H() * 0.22;
        balls.forEach((b, i) => {
            const a = angle + i * Math.PI;
            b.x = W() / 2 + Math.cos(a) * rx;
            b.y = H() / 2 + Math.sin(a) * ry;
        });
    };

    // figure-eights (Lissajous 1:2), out of step so they cross now and then
    const eight = (t: number) => {
        const w = (t / 30) * Math.PI * 2;
        balls.forEach((b, i) => {
            const phase = i * 2.2;
            b.x = W() / 2 + Math.sin(w + phase) * W() * 0.3;
            b.y = H() / 2 + Math.sin(2 * (w + phase)) * H() * 0.22 * (i ? -1 : 1);
        });
    };

    const start = performance.now();
    let last = start;
    const step = (now: number) => {
        const dt = Math.min(0.05, (now - last) / 1000);
        const t = (now - start) / 1000;
        last = now;
        if (orbMotion === 'bounce') bounce(dt);
        else if (orbMotion === 'orbit') orbit(t);
        else eight(t);
        place();
        orbFrame = requestAnimationFrame(step);
    };
    orbFrame = requestAnimationFrame(step);
};
onMounted(startOrbs);
onBeforeUnmount(() => cancelAnimationFrame(orbFrame));

const delivered = computed(() => {
    const d = ft.value.created_at ? new Date(ft.value.created_at.replace(' ', 'T')) : null;
    return d && !isNaN(d.getTime()) ? d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '';
});

const formatBytes = (n: number | null) => {
    if (n == null) return '';
    if (n < 1024) return `${n} B`;
    const units = ['KB', 'MB', 'GB'];
    let v = n / 1024;
    let i = 0;
    while (v >= 1024 && i < units.length - 1) {
        v /= 1024;
        i++;
    }
    return `${v < 10 ? v.toFixed(1) : Math.round(v)} ${units[i]}`;
};
const totalBytes = computed(() => (files.value.every((f) => f.size != null) ? files.value.reduce((n, f) => n + (f.size ?? 0), 0) : null));

const iconFor = (name: string) => {
    const ext = name.split('.').pop()?.toLowerCase() ?? '';
    if (['zip', 'rar', '7z'].includes(ext)) return FileArchive;
    if (['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg'].includes(ext)) return FileImage;
    if (['mp4', 'mov', 'webm', 'avi'].includes(ext)) return FileVideo;
    return FileIcon;
};

/** "4 creatives · 4 backups" from what the zip holds. */
const summary = (f: TransferFile) => {
    if (!f.contents.length) return '';
    const main = f.contents.filter((c) => c.kind !== 'backup').length;
    const backups = f.contents.length - main;
    return [main && `${main} creative${main === 1 ? '' : 's'}`, backups && `${backups} backup${backups === 1 ? '' : 's'}`].filter(Boolean).join(' · ');
};

/** The zip's files grouped by folder ("" = top level). */
const foldersOf = (f: TransferFile) => {
    const map = new Map<string, InsideItem[]>();
    for (const c of f.contents) {
        const list = map.get(c.folder) ?? [];
        list.push(c);
        map.set(c.folder, list);
    }
    return [...map.entries()];
};

const open = ref<string | null>(null);
const toggle = (path: string) => (open.value = open.value === path ? null : path);

const fileUrl = (path: string) => `/Transfer Files/${path}`;

const downloadingAll = ref(false);
const downloadAll = async () => {
    if (downloadingAll.value || !files.value.length) return;
    downloadingAll.value = true;
    for (const f of files.value) {
        const a = document.createElement('a');
        a.href = fileUrl(f.path);
        a.download = f.name;
        document.body.appendChild(a);
        a.click();
        a.remove();
        await new Promise((r) => setTimeout(r, 600));
    }
    downloadingAll.value = false;
};

const creatives = computed(() => ft.value.creatives ?? []);
const journey = computed(() => ft.value.journey ?? null);
const journeyLine = computed(() => {
    const j = journey.value;
    if (!j) return '';
    return [
        `${j.round_count} round${j.round_count === 1 ? '' : 's'}`,
        j.creatives && `${j.creatives} creative${j.creatives === 1 ? '' : 's'}`,
        j.days && `${j.days} day${j.days === 1 ? '' : 's'} from first round to delivery`,
    ]
        .filter(Boolean)
        .join(' · ');
});

/**
 * The "unboxing": the first time someone opens this delivery (per browser),
 * the box opens, the work and the files slide in and the total size counts
 * up. About 1.5 s, then the page stays still. Skipped with reduced motion.
 */
const unboxing = ref(false);
const shownBytes = ref<number | null>(null);
const sizeLabel = computed(() => formatBytes(unboxing.value ? shownBytes.value : totalBytes.value));
onMounted(() => {
    const key = `delivery-opened:${ft.value.slug ?? ''}`;
    let seen = false;
    try {
        seen = localStorage.getItem(key) === '1';
        localStorage.setItem(key, '1');
    } catch {
        seen = true;
    }
    if (seen || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    unboxing.value = true;
    const target = totalBytes.value ?? 0;
    const start = performance.now();
    const step = (t: number) => {
        const k = Math.min(1, (t - start - 300) / 900);
        shownBytes.value = Math.round(target * (k <= 0 ? 0 : 1 - Math.pow(1 - k, 3)));
        if (k < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
    window.setTimeout(() => (unboxing.value = false), 2400);
});

// Light / dark, the same switch (and saved choice) as the rest of the app.
const { updateAppearance } = useAppearance();
const isDark = ref(false);
onMounted(() => (isDark.value = document.documentElement.classList.contains('dark')));
const toggleDark = () => {
    isDark.value = !isDark.value;
    updateAppearance(isDark.value ? 'dark' : 'light');
};

const copied = ref(false);
const copyLink = async () => {
    try {
        await navigator.clipboard.writeText(window.location.href);
        copied.value = true;
        setTimeout(() => (copied.value = false), 1600);
    } catch {
        /* clipboard blocked */
    }
};
</script>

<template>
    <Head :title="`${ft.name || 'Delivery'} · Files`" />

    <div class="ft" :class="{ 'ft-unboxing': unboxing }" :style="themeStyle">
        <!-- Background: two soft balls in the theme colours; bounce, orbit or figure-eight (random) -->
        <div class="ft-orbs" aria-hidden="true" :data-motion="orbMotion">
            <span ref="orbA" class="ft-orb ft-orb-a" />
            <span ref="orbB" class="ft-orb ft-orb-b" />
        </div>

        <!-- Top bar -->
        <header class="ft-top">
            <!-- Same width as the content below, so the logo and controls line up with it -->
            <div class="ft-top-inner" :class="{ 'ft-top-wide': creatives.length }">
                <img src="/logos/planetnine.png" alt="Planet Nine" class="ft-logo" />
                <div class="ft-top-right">
                    <span class="ft-top-note">Secure delivery</span>
                    <!-- Light / dark and theme: the same controls as the Show2 viewer -->
                    <button type="button" class="ft-round" :aria-label="isDark ? 'Switch to light mode' : 'Switch to dark mode'" :title="isDark ? 'Switch to light mode' : 'Switch to dark mode'" @click="toggleDark">
                        <component :is="isDark ? Sun : Moon" class="h-4 w-4" />
                    </button>
                    <button v-if="themes?.length" type="button" class="ft-pill" aria-label="Theme" @click="themeOpen = true">
                        <Palette class="h-4 w-4" />
                        <span class="hidden sm:inline">Theme</span>
                    </button>
                </div>
            </div>
        </header>

        <PaletteSwitcher v-if="themes?.length" v-model:open="themeOpen" :all-colors="themes" :current-id="theme?.id" @select="pickTheme" />

        <main class="ft-main" :class="{ 'ft-main-wide': creatives.length }">
          <div class="ft-left">
            <!-- What this is -->
            <section class="ft-head">
                <p class="ft-eyebrow"><span class="ft-box"><Package class="h-3.5 w-3.5" /></span> Delivery</p>
                <h1 class="ft-title">{{ ft.name || 'Your files' }}</h1>
                <p class="ft-meta">
                    <span v-if="ft.client">For <b>{{ ft.client }}</b></span>
                    <span v-if="ft.round">{{ ft.round }}</span>
                    <span v-if="delivered">{{ delivered }}</span>
                    <span v-if="ft.user && ft.user !== 'Unknown'">Sent by {{ ft.user }}</span>
                </p>

                <!-- The journey: rounds to delivery -->
                <div v-if="journey" class="ft-journey">
                    <p class="ft-journey-line">{{ journeyLine }}</p>
                    <ol class="ft-steps">
                        <li v-for="(r, i) in journey.rounds" :key="i" class="ft-step" :class="{ 'ft-step-approved': r.approved }">
                            <Check v-if="r.approved" class="h-3 w-3" />
                            {{ r.storyboard ? 'Storyboard' : r.name }}
                            <span v-if="r.approved" class="sr-only">(approved)</span>
                        </li>
                        <li class="ft-step ft-step-done"><Check class="h-3 w-3" /> Delivered</li>
                    </ol>
                </div>

                <div class="ft-actions">
                    <button type="button" class="ft-btn ft-btn-primary" :disabled="downloadingAll || !files.length" @click="downloadAll">
                        <Download class="h-4 w-4" />
                        {{ downloadingAll ? 'Downloading…' : files.length > 1 ? 'Download all' : 'Download' }}
                        <span v-if="totalBytes != null" class="ft-btn-sub tabular-nums">{{ sizeLabel }}</span>
                    </button>
                    <button type="button" class="ft-btn" @click="copyLink">
                        <component :is="copied ? Check : Copy" class="h-4 w-4" />
                        {{ copied ? 'Link copied' : 'Copy link' }}
                    </button>
                    <a v-if="previewUrl" :href="previewUrl" class="ft-btn">
                        <ExternalLink class="h-4 w-4" />
                        Open the preview
                    </a>
                </div>
            </section>

            <!-- The files -->
            <section class="ft-card" aria-label="Files">
                <div class="ft-card-head">
                    <span>{{ files.length }} file{{ files.length === 1 ? '' : 's' }}</span>
                    <span v-if="totalBytes != null">{{ formatBytes(totalBytes) }}</span>
                </div>

                <p v-if="!files.length" class="ft-empty">Nothing in this delivery yet.</p>

                <ul v-else class="ft-list">
                    <li v-for="(f, i) in files" :key="f.path" class="ft-row-wrap ft-in" :style="{ '--i': i + 2 }">
                        <div class="ft-row">
                            <span class="ft-icon"><component :is="iconFor(f.name)" class="h-5 w-5" /></span>
                            <div class="ft-row-text">
                                <p class="ft-name" :title="f.name">{{ f.name }}</p>
                                <p class="ft-sub">
                                    <span v-if="f.size != null">{{ formatBytes(f.size) }}</span>
                                    <span v-if="summary(f)">{{ summary(f) }}</span>
                                </p>
                            </div>
                            <button
                                v-if="f.contents.length"
                                type="button"
                                class="ft-peek"
                                :aria-expanded="open === f.path"
                                :title="open === f.path ? 'Hide what is inside' : 'Show what is inside'"
                                @click="toggle(f.path)"
                            >
                                <ChevronDown class="h-4 w-4 transition-transform" :class="open === f.path ? 'rotate-180' : ''" />
                            </button>
                            <a :href="fileUrl(f.path)" :download="f.name" class="ft-btn ft-btn-sm">
                                <Download class="h-3.5 w-3.5" /> Download
                            </a>
                        </div>

                        <!-- What the zip holds -->
                        <div v-if="open === f.path" class="ft-inside">
                            <div v-for="[folder, items] in foldersOf(f)" :key="folder" class="ft-folder">
                                <p v-if="folder" class="ft-folder-name"><Folder class="h-3.5 w-3.5" /> {{ folder }}</p>
                                <ul>
                                    <li v-for="c in items" :key="c.name" class="ft-inside-item" :class="{ 'pl-5': folder }">
                                        <component :is="iconFor(c.name)" class="h-3.5 w-3.5 shrink-0" />
                                        <span class="truncate">{{ c.name }}</span>
                                        <span v-if="c.kind === 'backup'" class="ft-tag">backup</span>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </li>
                </ul>
            </section>

          </div>

            <!-- The work itself: a contact sheet of every delivered creative -->
            <section v-if="creatives.length" class="ft-sheet" aria-label="The work">
                <div class="ft-card-head">
                    <span>The work</span>
                    <span>{{ creatives.length }} creative{{ creatives.length === 1 ? '' : 's' }}</span>
                </div>
                <div class="ft-grid">
                    <figure v-for="(c, i) in creatives" :key="c.thumb" class="ft-tile ft-in" :style="{ '--i': i + 1 }">
                        <div class="ft-stage">
                            <video v-if="c.type === 'video'" :src="`${c.thumb}#t=0.5`" muted playsinline preload="metadata" />
                            <img v-else :src="c.thumb" :alt="c.label" loading="lazy" />
                        </div>
                        <figcaption>
                            <span class="ft-chip">{{ c.label }}</span>
                            <span v-if="c.folder" class="ft-tile-folder" :title="c.folder">{{ c.folder }}</span>
                        </figcaption>
                    </figure>
                </div>
            </section>

            <!-- Honest: no login on transfers (yet), so a forwarded link works too. -->
            <p class="ft-foot">Anyone with this link can download these files. Share it only with people who need them.</p>
        </main>
    </div>
</template>

<style>
body {
    margin: 0;
}

/* Show2's theme popup (PaletteSwitcher) reads Show2's tokens. Show2's own
   stylesheet is not loaded on this page, so the same values are set here. */
.show2-root {
    --p2-bg: #fafafa;
    --p2-surface: #ffffff;
    --p2-surface-muted: rgba(255, 255, 255, 0.85);
    --p2-text: #18181b;
    --p2-text-muted: #71717a;
    --p2-text-subtle: #a1a1aa;
    --p2-border: rgba(15, 15, 20, 0.14);
    --p2-hairline: rgba(15, 15, 20, 0.09);
    color: var(--p2-text);
    font-family: 'Inter', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
}
.dark .show2-root {
    --p2-bg: #0b0b10;
    --p2-surface: #1e1e23;
    --p2-surface-muted: rgba(30, 30, 35, 0.45);
    --p2-text: #f8fafc;
    --p2-text-muted: #94a3b8;
    --p2-text-subtle: #71717a;
    --p2-border: rgba(255, 255, 255, 0.1);
    --p2-hairline: rgba(255, 255, 255, 0.06);
}
/* Dark mode for this page. Here, not in the scoped block: there Vue compiles
   ":global(.dark) .x" to a bare ".dark", which inverted the whole page.
   "html.dark" so these outrank the scoped light values (.ft[data-v-…]),
   which load after this block. */
html.dark .ft {
    --bg: #0b0b10;
    --surface: #18181d;
    --text: #f4f4f5;
    --muted: #a1a1aa;
    --subtle: #71717a;
    --line: rgba(255, 255, 255, 0.12);
    --hair: rgba(255, 255, 255, 0.07);
    --soft: rgba(255, 255, 255, 0.04);
}
html.dark .ft-orb {
    opacity: 0.32;
}
html.dark .ft-logo {
    /* black first, then invert: a clean white logo (plain invert turned the navy yellowish) */
    filter: brightness(0) invert(1);
}
html.dark .ft-step-approved {
    color: #34d399;
    border-color: rgb(52 211 153 / 0.4);
    background: rgb(52 211 153 / 0.1);
}
html.dark .ft-stage {
    background: #1b1b1d;
}

.show2-root .p2-label {
    font-size: 11px;
    font-weight: 500;
    letter-spacing: 0.16em;
    text-transform: uppercase;
    color: var(--p2-text-muted);
}
</style>

<style scoped>
.ft {
    --bg: #fafafa;
    --surface: #ffffff;
    --text: #18181b;
    --muted: #71717a;
    --subtle: #a1a1aa;
    --line: rgba(15, 15, 20, 0.12);
    --hair: rgba(15, 15, 20, 0.07);
    --soft: rgba(15, 15, 20, 0.04);

    min-height: 100dvh;
    display: flex;
    flex-direction: column;
    background: var(--bg);
    color: var(--text);
    font-family: 'Inter', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
}

.ft-top {
    position: relative;
    z-index: 1;
    border-bottom: 1px solid var(--hair);
    background: var(--surface);
}
.ft-orbs {
    position: fixed;
    inset: 0;
    z-index: 0;
    overflow: hidden;
    pointer-events: none;
}
.ft-orb {
    position: absolute;
    left: 0;
    top: 0;
    border-radius: 9999px;
    filter: blur(90px);
    opacity: 0.22;
    will-change: transform;
}
.ft-orb-a {
    background: var(--accent);
}
.ft-orb-b {
    background: var(--accent-2);
}
.ft-top-inner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    max-width: 880px;
    margin: 0 auto;
    padding: 0.85rem 1.25rem;
}
.ft-top-wide {
    max-width: 1240px;
}
.ft-logo {
    height: 28px;
    width: auto;
}
.ft-top-note {
    font-size: 12px;
    color: var(--muted);
}

.ft-main {
    position: relative;
    z-index: 1;
    flex: 1 1 auto;
    width: 100%;
    max-width: 880px;
    margin: 0 auto;
    padding: 2.25rem 1.25rem 1.5rem;
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 1.5rem;
    min-height: 0;
}

.ft-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    margin: 0 0 0.5rem;
    font-size: 12px;
    font-weight: 600;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--muted);
}
.ft-title {
    margin: 0;
    font-size: clamp(1.6rem, 3.2vw, 2.25rem);
    font-weight: 700;
    letter-spacing: -0.02em;
    line-height: 1.15;
    word-break: break-word;
}
.ft-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem 0;
    margin: 0.6rem 0 0;
    font-size: 14px;
    color: var(--muted);
}
.ft-meta span + span::before {
    content: '·';
    margin: 0 0.5rem;
    color: var(--subtle);
}
.ft-meta b {
    color: var(--text);
    font-weight: 600;
}

.ft-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    margin-top: 1.25rem;
}
.ft-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    height: 2.5rem;
    padding: 0 1rem;
    border-radius: 9999px;
    border: 1px solid var(--line);
    background: var(--surface);
    color: var(--text);
    font-size: 14px;
    font-weight: 500;
    text-decoration: none;
    transition: background 0.15s ease, border-color 0.15s ease;
}
.ft-btn:hover {
    background: var(--soft);
}
.ft-btn-primary {
    border-color: transparent;
    background: var(--accent);
    color: var(--on-accent);
    font-weight: 600;
}
.ft-btn-primary:hover {
    background: var(--accent);
    filter: brightness(1.08);
}
.ft-btn-primary:disabled {
    opacity: 0.6;
}
.ft-btn-sub {
    font-weight: 500;
    opacity: 0.75;
}
.ft-btn-sm {
    height: 2rem;
    padding: 0 0.8rem;
    font-size: 13px;
}

.ft-card {
    display: flex;
    flex-direction: column;
    min-height: 0;
    border: 1px solid var(--line);
    border-radius: 16px;
    background: var(--surface);
    overflow: hidden;
}
.ft-card-head {
    display: flex;
    justify-content: space-between;
    padding: 0.75rem 1rem;
    border-bottom: 1px solid var(--hair);
    font-size: 12px;
    font-weight: 600;
    color: var(--muted);
}
.ft-empty {
    margin: 0;
    padding: 2.5rem 1rem;
    text-align: center;
    color: var(--muted);
    font-size: 14px;
}
.ft-list {
    margin: 0;
    padding: 0;
    list-style: none;
    overflow-y: auto;
}
.ft-row-wrap + .ft-row-wrap {
    border-top: 1px solid var(--hair);
}
.ft-row {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.8rem 1rem;
}
.ft-icon {
    display: grid;
    place-items: center;
    width: 2.5rem;
    height: 2.5rem;
    flex-shrink: 0;
    border-radius: 10px;
    background: var(--soft);
    color: var(--muted);
}
.ft-row-text {
    min-width: 0;
    flex: 1 1 auto;
}
.ft-name {
    margin: 0;
    font-size: 14px;
    font-weight: 600;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.ft-sub {
    margin: 0.15rem 0 0;
    font-size: 12px;
    color: var(--muted);
}
.ft-sub span + span::before {
    content: '·';
    margin: 0 0.4rem;
    color: var(--subtle);
}
.ft-peek {
    display: grid;
    place-items: center;
    width: 2rem;
    height: 2rem;
    border-radius: 9999px;
    color: var(--muted);
}
.ft-peek:hover {
    background: var(--soft);
    color: var(--text);
}

.ft-inside {
    margin: 0 1rem 0.9rem 4.25rem;
    padding: 0.6rem 0.75rem;
    border-radius: 10px;
    background: var(--soft);
    font-size: 13px;
}
.ft-inside ul {
    margin: 0;
    padding: 0;
    list-style: none;
}
.ft-folder + .ft-folder {
    margin-top: 0.5rem;
}
.ft-folder-name {
    display: flex;
    align-items: center;
    gap: 0.35rem;
    margin: 0 0 0.25rem;
    font-weight: 600;
}
.ft-inside-item {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    min-width: 0;
    padding: 0.15rem 0;
    color: var(--muted);
}
.ft-tag {
    margin-left: auto;
    flex-shrink: 0;
    padding: 0 0.4rem;
    border-radius: 9999px;
    border: 1px solid var(--line);
    font-size: 11px;
}

.ft-foot {
    margin: 0;
    text-align: center;
    font-size: 12px;
    color: var(--subtle);
}

/* ---- Two columns when there is work to show ---- */
.ft-left {
    display: flex;
    flex-direction: column;
    gap: 1.5rem;
    min-height: 0;
}
.ft-main-wide {
    max-width: 1240px;
}
@media (min-width: 1024px) {
    /* Both columns only as tall as their content, centred against each other,
       and the whole block centred in the space under the top bar. */
    .ft-main-wide {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1.15fr);
        grid-template-rows: auto auto;
        align-content: center;
        align-items: center;
        gap: 1.5rem 2rem;
    }
    .ft-main-wide .ft-foot {
        grid-column: 1 / -1;
    }
    /* Many creatives or files: stop at the screen and scroll inside. */
    .ft-main-wide .ft-sheet,
    .ft-main-wide .ft-card {
        max-height: calc(100dvh - 13rem);
    }
}

/* ---- Journey ---- */
.ft-journey {
    margin-top: 1rem;
}
.ft-journey-line {
    margin: 0 0 0.5rem;
    font-size: 13px;
    color: var(--muted);
}
.ft-steps {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem;
    margin: 0;
    padding: 0;
    list-style: none;
}
.ft-step {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.15rem 0.6rem;
    border-radius: 9999px;
    border: 1px solid var(--line);
    font-size: 12px;
    color: var(--muted);
}
.ft-step + .ft-step::before {
    content: '';
    width: 0.6rem;
    height: 1px;
    margin-left: -0.95rem;
    margin-right: 0.35rem;
    background: var(--line);
}
/* Status is green, like everywhere else in the app (the theme accent is for actions). */
.ft-step-approved {
    border-color: rgb(16 185 129 / 0.45);
    background: rgb(16 185 129 / 0.08);
    color: #047857;
    font-weight: 600;
}
.ft-step-done {
    border-color: transparent;
    background: #059669;
    color: #ffffff;
    font-weight: 600;
}

.ft-top-right {
    display: flex;
    align-items: center;
    gap: 0.75rem;
}
.ft-round,
.ft-pill {
    display: inline-grid;
    place-items: center;
    height: 2.25rem;
    border-radius: 9999px;
    border: 1px solid var(--line);
    background: var(--surface);
    color: var(--muted);
    transition: color 0.2s ease;
}
.ft-round {
    width: 2.25rem;
}
.ft-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0 1rem;
    font-size: 14px;
    font-weight: 500;
}
.ft-round:hover,
.ft-pill:hover {
    color: var(--accent);
}

/* ---- Contact sheet ---- */
.ft-sheet {
    display: flex;
    flex-direction: column;
    min-height: 0;
    border: 1px solid var(--line);
    border-radius: 16px;
    background: var(--surface);
    overflow: hidden;
}
.ft-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 0.75rem;
    padding: 1rem;
    overflow-y: auto;
}
.ft-tile {
    margin: 0;
    min-width: 0;
}
/* Neutral stage behind every creative: themes never tint the work. */
.ft-stage {
    position: relative;
    aspect-ratio: 4 / 3;
    border-radius: 10px;
    background: #f1f1f1;
    overflow: hidden;
}
/* Whole creative, never cropped, whatever its shape (a 300x600 or a 970x90). */
.ft-stage img,
.ft-stage video {
    position: absolute;
    inset: 0.6rem;
    width: calc(100% - 1.2rem);
    height: calc(100% - 1.2rem);
    object-fit: contain;
}
.ft-tile figcaption {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    min-width: 0;
    margin-top: 0.4rem;
    font-size: 12px;
    color: var(--muted);
}
.ft-chip {
    flex-shrink: 0;
    padding: 0.05rem 0.45rem;
    border-radius: 6px;
    background: var(--soft);
    color: var(--text);
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}
.ft-tile-folder {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

/* ---- Unboxing (first open only) ---- */
.ft-box {
    display: inline-grid;
}
.ft-unboxing .ft-box {
    animation: ft-box-open 0.7s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}
.ft-unboxing .ft-title,
.ft-unboxing .ft-meta,
.ft-unboxing .ft-journey,
.ft-unboxing .ft-actions {
    animation: ft-rise 0.5s cubic-bezier(0.22, 1, 0.36, 1) both;
}
.ft-unboxing .ft-meta { animation-delay: 0.08s; }
.ft-unboxing .ft-journey { animation-delay: 0.14s; }
.ft-unboxing .ft-actions { animation-delay: 0.2s; }
.ft-unboxing .ft-in {
    animation: ft-rise 0.45s cubic-bezier(0.22, 1, 0.36, 1) both;
    animation-delay: calc(0.25s + var(--i, 0) * 0.06s);
}
@keyframes ft-box-open {
    0% { transform: scale(0.4) rotate(-12deg); opacity: 0; }
    60% { transform: scale(1.25) rotate(6deg); opacity: 1; }
    100% { transform: scale(1) rotate(0); }
}
@keyframes ft-rise {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}

/* One screen on desktop: the page fits the window, only the list scrolls. */
@media (min-width: 768px) and (min-height: 560px) {
    .ft {
        height: 100dvh;
        overflow: hidden;
    }
}

@media (max-width: 560px) {
    .ft-row .ft-btn-sm {
        padding: 0 0.6rem;
    }
    .ft-inside {
        margin-left: 1rem;
    }
}
</style>
