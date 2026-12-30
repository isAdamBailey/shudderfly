<script setup>
import { useTranslations } from "@/composables/useTranslations";
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from "vue";
import { useMinigameLoop } from "../useMinigameLoop.js";
import GlassPipe from "./GlassPipe.vue";
import {
    COLS,
    CUPS,
    DRINKS,
    DROP_SECONDS,
    FAST_BONUS,
    FILTER_AT,
    POUR_SECONDS,
    REACH,
    ROUTE,
    ROWS,
    TARGET,
    fits,
    inBowl,
    isAiming,
    isPouring,
    useWaterInTheStomach,
} from "./useWaterInTheStomach.js";
import { clamp } from "../../composables/useGamesWorld.js";

// Water in the Stomach, from the urinal in the Butt's bathroom: a glass
// buddy drinks. With water, you turn the pipes inside it so it gets through
// (the filter turns it yellow), and then you open the tap on its bladder
// and aim the stream into the urinal. With soda pop, it fizzes in the tummy
// and comes back up out of the mouth: reflux, to aim there too. Nothing but plumbing is ever shown.
// Like every minigame it reaches the world only through `kit`
// (minigames/index.js).
const props = defineProps({
    kit: { type: Object, required: true },
});

const { t } = useTranslations();
const say_ = (key, replacements) =>
    t(`games.world.minigames.water_in_the_stomach_${key}`, replacements);

const still = computed(() => props.kit.reducedMotion.value);
const game = useWaterInTheStomach();
const { state } = game;

const secondsLeft = computed(() => Math.ceil(state.timeLeft));

// --- The stage, in percent of the field ----------------------------------------
// The stream leaves the faucet's nozzle (`tap`), or the mouth (`lips`) for
// reflux, both measured once they're drawn,
// and lands on the urinal at LAND_X, as high as the aim: HIGH for 1, LOW
// for 0. The urinal is drawn in URINAL, in its own 40 × 100 box, its bowl
// lined up with the aims that land in it.

const URINAL = { left: 63, top: 18, width: 24, height: 78 };
const LAND_X = URINAL.left + URINAL.width / 2;
const HIGH = 30;
const LOW = 85;
const heightOf = (aim) => HIGH + (1 - aim) * (LOW - HIGH);
/** A height on the field, in the urinal's own box. */
const inUrinal = (y) => ((y - URINAL.top) / URINAL.height) * 100;
const BOWL = {
    top: inUrinal(heightOf(TARGET + REACH)),
    bottom: inUrinal(heightOf(TARGET - REACH)),
};
BOWL.middle = (BOWL.top + BOWL.bottom) / 2;
BOWL.half = (BOWL.bottom - BOWL.top) / 2;

const tap = ref({ x: 58, y: 88 });
const lips = ref({ x: 30, y: 23 });
const isSoda = computed(() => state.kind === "soda");
const landingY = computed(() => heightOf(state.landing));
const aimed = computed(() => inBowl(state.landing));
const stream = computed(() => {
    const { x, y } = isSoda.value ? lips.value : tap.value;
    const midX = (x + LAND_X) / 2;
    const lift = Math.min(y, landingY.value) - 18;
    return `M ${x} ${y} Q ${midX} ${lift} ${LAND_X} ${landingY.value}`;
});
// Something to aim, until the pour's done.
const aiming = computed(() => isAiming(state.phase));
const pouring = computed(() => isPouring(state.phase));
// The bladder's full, or emptying.
const peeing = computed(() => aiming.value && !isSoda.value);
// The puddle under the urinal grows with every drop that misses.
const DROPS_PER_POUR = POUR_SECONDS / DROP_SECONDS;
const puddle = computed(() =>
    Math.min(14, (state.misses / DROPS_PER_POUR) * 10)
);

// --- The buddy's insides ---------------------------------------------------------

const GRID = Array.from({ length: ROWS * COLS }, (_, cell) => {
    const row = Math.floor(cell / COLS);
    const col = cell % COLS;
    const index = ROUTE.findIndex(
        (tile) => tile.row === row && tile.col === col
    );
    return { cell, row, col, index, tile: ROUTE[index] ?? null };
});
// The stub out to the tap, just past the bladder.
const BLADDER = ROUTE.at(-1);
const TAP_CELL = BLADDER.row * COLS + BLADDER.col + 1;
const TAP_JOINS = ["w", "e"];

/** How full ROUTE tile `index` is, 0..1, as the water runs down. */
const fillOf = (index) => clamp(state.flow - index, 0, 1);
const filled = (index) => fillOf(index) > 0;
const SODA = "#92400e";
const waterOf = (index) => {
    if (isSoda.value) return SODA;
    return index >= FILTER_AT ? "#facc15" : "#38bdf8";
};
// The water runs while it's on its way, and out to the tap as it pours.
const flowingAt = (index) =>
    state.phase === "flow" && filled(index) && fillOf(index + 1) < 1;
/** How high the water stands in a part, 0..1: the tummy fills and passes
 * it on, the bladder fills up and empties as it pours. */
const levelOf = (index) => {
    const part = ROUTE[index].part;
    if (part === "bladder") {
        if (state.phase === "pour") return state.pourLeft * 0.85;
        return peeing.value ? 0.85 : fillOf(index) * 0.3;
    }
    if (isSoda.value) return fillOf(index) * 0.9;
    return filled(index) ? 0.35 + 0.25 * fillOf(index) : 0;
};
// Each part's inside (where its water is drawn), in its 100 × 100 box: the
// filter's a box, the tummy and bladder round.
const ORGAN_TOP = 16;
const ORGAN_HEIGHT = 68;
const surfaceY = (index) => ORGAN_TOP + ORGAN_HEIGHT * (1 - levelOf(index));
const ORGANS = {
    filter: {
        is: "rect",
        attrs: { x: 18, y: 22, width: 64, height: 56, rx: 10 },
    },
    round: { is: "ellipse", attrs: { cx: 50, cy: 50, rx: 38, ry: 34 } },
};
const organOf = (part) => ORGANS[part === "filter" ? "filter" : "round"];
// Soda pop's bubbles, rising through the tummy.
const FIZZ = [
    { cx: 30, r: 4, delay: 0 },
    { cx: 42, r: 6, delay: -0.5 },
    { cx: 55, r: 3.5, delay: -0.25 },
    { cx: 66, r: 5, delay: -0.75 },
];
const BULLSEYE = [
    { rx: 5, ry: 3.4, ring: "red" },
    { rx: 3.3, ry: 2.2, ring: "white" },
    { rx: 1.6, ry: 1.1, ring: "red" },
];
// The urinal's porcelain and the bottle's plastic, each drawn twice (a
// shadow or a clip, and the thing itself).
const URINAL_BODY =
    "M9 23 Q9 16 20 16 Q31 16 31 23 L34 60 Q34.5 79 20 80 Q5.5 79 6 60 Z";
const BOTTLE_BODY =
    "M11 13 L11 16 Q3 19 3 26 L3 58 Q3 62 7 62 L23 62 Q27 62 27 58 L27 26 Q27 19 19 16 L19 13 Z";
const pipeFits = (index) => fits(ROUTE[index], state.turns[index]);
// The pipes numbered in the order the water reaches them, for their names.
const pipeNumber = (index) =>
    ROUTE.slice(0, index + 1).filter((tile) => !tile.part).length;
const pipeLabel = (index) =>
    say_(pipeFits(index) ? "pipe_joined" : "pipe_loose", {
        number: pipeNumber(index),
    });

// --- Saying it -------------------------------------------------------------------

const said = ref("");
// How the last pour went, said and shown once it's done.
const verdict = computed(() =>
    state.great ? say_("great", { count: state.poured }) : say_("oops")
);
function say(line) {
    said.value = line;
    props.kit.speak(line);
}

const cupButtons = {};
const tapButton = ref(null);
const pipeButtons = {};

watch(
    () => state.phase,
    async (phase) => {
        if (phase === "pipes") say(say_("pipes"));
        if (phase === "flow") say(say_("flow"));
        if (phase === "fizz") {
            props.kit.playSound("hiss");
            say(say_("fizz"));
        }
        if (phase === "reflux") {
            props.kit.playSound("burp");
            say(say_("reflux"));
        }
        if (phase === "full") {
            props.kit.playSound("bell");
            say(say_("full"));
        }
        if (phase === "done") {
            props.kit.playSound(state.great ? "fanfare" : "thud");
            say(
                state.fast
                    ? `${verdict.value} ${say_("fast", { bonus: FAST_BONUS })}`
                    : verdict.value
            );
        }
        if (phase === "drink") say(say_("thirsty"));
        // Focus follows what's next to do.
        await nextTick();
        const next = {
            drink: () => cupButtons.water,
            pipes: () =>
                pipeButtons[
                    ROUTE.findIndex((_, i) => pipeButtons[i] && !pipeFits(i))
                ],
            full: () => tapButton.value,
            // Nothing to press, but the arrow keys aim.
            fizz: () => field.value,
        }[phase]?.();
        next?.focus({ preventScroll: true });
    }
);

// --- Doing it ---------------------------------------------------------------------

// The bottle tips over the mouth for TIP_MS on each drink (`tips` counts
// them, so a quick second tap tips it again). The last tip plays as the
// bottle leaves, once the buddy has had enough (its <Transition>).
const TIP_MS = 650;
const tipping = ref(false);
const tips = ref(0);
let tipTimer = 0;
const DRINK_LABELS = { water: "drink", soda: "drink_soda" };
/** Whether `kind`'s bottle is out: both, until one is picked. */
const offered = (kind) =>
    state.phase === "drink" && (state.kind ?? kind) === kind;
/** `kind`'s tips: only the bottle picked tips, the other stays put. */
const tipsOf = (kind) => (state.kind === kind ? tips.value : 0);
/** How full `kind`'s bottle is: emptier with every drink. */
const leftIn = (kind) =>
    state.kind === kind ? 1 - (state.cups / CUPS) * 0.85 : 1;

function drink(kind) {
    const result = game.drink(kind);
    if (!result) return;
    props.kit.playSound("gulp");
    tips.value++;
    tipping.value = true;
    clearTimeout(tipTimer);
    tipTimer = setTimeout(() => (tipping.value = false), TIP_MS);
}

function turn(index) {
    const result = game.turn(index);
    if (result === "turn") props.kit.playSound("tick");
    if (result === "fixed") props.kit.playSound("whoosh");
}

// The loop sounds the pour.
const openTap = () => game.open();

// Steering: hold a button or an arrow key, or point at the urinal.
const field = ref(null);
let pointing = false;

function aimFrom(event) {
    const box = field.value?.getBoundingClientRect();
    if (!box?.height) return;
    const y = ((event.clientY - box.top) / box.height) * 100;
    game.aimAt(1 - (y - HIGH) / (LOW - HIGH));
}

function pointDown(event) {
    if (!aiming.value) return;
    // A tap on the tap or a pipe isn't aiming.
    if (event.target.closest?.("button")) return;
    pointing = true;
    aimFrom(event);
}

function pointMove(event) {
    if (pointing) aimFrom(event);
}

function pointUp() {
    pointing = false;
}

function keyDown(event) {
    if (event.key === "ArrowUp") game.steer(1);
    else if (event.key === "ArrowDown") game.steer(-1);
    else return;
    event.preventDefault();
}

function keyUp(event) {
    if (event.key === "ArrowUp" || event.key === "ArrowDown") game.steer(0);
}

// --- The loop -------------------------------------------------------------------

// Water heard running while it flows down the pipes and out of the tap,
// a pour each POUR_SOUND_SECONDS (just under the pour sound's own length,
// so they run together).
const POUR_SOUND_SECONDS = 1.1;
let pourSound = 0;

useMinigameLoop((dt) => {
    if (state.phase === "flow" || pouring.value) {
        pourSound -= dt;
        if (pourSound <= 0) {
            props.kit.playSound("pour");
            pourSound = POUR_SOUND_SECONDS;
        }
    } else {
        pourSound = 0;
    }
    if (game.step(dt)) {
        game.steer(0);
        props.kit.finish({ score: state.score });
        return false;
    }
});

// Where the faucet's nozzle and the mouth are on the field, for the streams
// to start at.
const nozzle = ref(null);
const mouth = ref(null);
function measure() {
    const box = field.value?.getBoundingClientRect();
    if (!box?.width || !box.height) return;
    const middleOf = (el) => {
        const at = el.getBoundingClientRect();
        return {
            x: ((at.left + at.width / 2 - box.left) / box.width) * 100,
            y: ((at.top + at.height / 2 - box.top) / box.height) * 100,
        };
    };
    if (nozzle.value) tap.value = middleOf(nozzle.value);
    if (mouth.value) lips.value = middleOf(mouth.value);
}
watch(aiming, (now) => now && measure());
// The card the game's in can change size without the window doing so.
let resized = null;

onBeforeUnmount(() => {
    resized?.disconnect();
    clearTimeout(tipTimer);
});

onMounted(() => {
    if (typeof ResizeObserver !== "undefined") {
        resized = new ResizeObserver(measure);
        resized.observe(field.value);
    }
    measure();
    say(say_("thirsty"));
    cupButtons.water?.focus({ preventScroll: true });
});
</script>

<template>
    <div
        ref="field"
        class="wis-field"
        :class="{ 'wis-still': still, 'wis-soda': isSoda }"
        tabindex="-1"
        @keydown="keyDown"
        @keyup="keyUp"
        @pointerdown="pointDown"
        @pointermove="pointMove"
        @pointerup="pointUp"
        @pointercancel="pointUp"
        @pointerleave="pointUp"
    >
        <div class="wis-hud" aria-hidden="true">
            <span>⭐ {{ state.score }}</span>
            <span>⏱️ {{ secondsLeft }}</span>
        </div>

        <!-- Shared paint: the filter's water turning from blue to yellow. -->
        <svg class="wis-defs" aria-hidden="true">
            <defs>
                <linearGradient id="wis-filtering" x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0" stop-color="#38bdf8" />
                    <stop offset="0.55" stop-color="#a3e635" />
                    <stop offset="1" stop-color="#facc15" />
                </linearGradient>
                <!-- Chrome across a pipe lying down, and standing up. -->
                <linearGradient id="wis-chrome" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stop-color="#94a3b8" />
                    <stop offset="0.3" stop-color="#f8fafc" />
                    <stop offset="0.55" stop-color="#cbd5e1" />
                    <stop offset="1" stop-color="#64748b" />
                </linearGradient>
                <linearGradient
                    id="wis-chrome-up"
                    href="#wis-chrome"
                    x1="0"
                    y1="0"
                    x2="1"
                    y2="0"
                />
                <!-- Porcelain, shaded round its sides. -->
                <linearGradient id="wis-porcelain" x1="0" y1="0" x2="1" y2="0">
                    <stop offset="0" stop-color="#cbd5e1" />
                    <stop offset="0.35" stop-color="#ffffff" />
                    <stop offset="0.7" stop-color="#f1f5f9" />
                    <stop offset="1" stop-color="#b8c4d2" />
                </linearGradient>
                <!-- The bowl's hollow, darkest at its back. -->
                <radialGradient id="wis-hollow" cx="0.5" cy="0.62" r="0.6">
                    <stop offset="0" stop-color="#94a3b8" />
                    <stop offset="0.7" stop-color="#cbd5e1" />
                    <stop offset="1" stop-color="#e2e8f0" />
                </radialGradient>
            </defs>
        </svg>

        <!-- The buddy, a squishy see-through jelly friend: a round head
             with a face, and its body full of pipes. -->
        <div class="wis-buddy">
            <div class="wis-head">
                <span class="wis-tuft" aria-hidden="true" />
                <span class="wis-cheek wis-cheek-left" aria-hidden="true" />
                <span class="wis-cheek wis-cheek-right" aria-hidden="true" />
                <span class="wis-eye wis-eye-left" aria-hidden="true" />
                <span class="wis-eye wis-eye-right" aria-hidden="true" />
                <span
                    ref="mouth"
                    aria-hidden="true"
                    class="wis-mouth"
                    :class="{
                        'wis-mouth-gulp':
                            state.phase === 'drink' && state.cups > 0,
                        'wis-mouth-reflux': state.phase === 'reflux',
                    }"
                >
                    <span
                        class="wis-mouth-water"
                        :style="{
                            height: `${
                                state.phase === 'drink'
                                    ? (state.cups / CUPS) * 100
                                    : state.phase === 'reflux'
                                    ? 100
                                    : 0
                            }%`,
                        }"
                    />
                </span>

                <!-- A bottle either side of the head, at the mouth: water,
                     and soda pop. A tap tips it over the mouth to pour a
                     drink in, and puts the other away. -->
                <span class="wis-bottle-anchor">
                    <span
                        v-if="tipping"
                        :key="`sip-${tips}`"
                        class="wis-sip"
                        aria-hidden="true"
                    />
                    <Transition
                        v-for="kind in DRINKS"
                        :key="kind"
                        :duration="TIP_MS"
                    >
                        <button
                            v-if="offered(kind)"
                            :ref="(el) => (cupButtons[kind] = el)"
                            type="button"
                            class="wis-cup"
                            :class="`wis-cup-${kind}`"
                            :aria-label="say_(DRINK_LABELS[kind])"
                            @click="drink(kind)"
                        >
                            <svg
                                :key="tipsOf(kind)"
                                viewBox="0 0 30 64"
                                class="wis-bottle"
                                :class="{
                                    'wis-bottle-tip':
                                        tipping && state.kind === kind,
                                }"
                                aria-hidden="true"
                            >
                                <defs>
                                    <clipPath :id="`wis-${kind}-inside`">
                                        <path :d="BOTTLE_BODY" />
                                    </clipPath>
                                </defs>
                                <!-- The clear blue plastic, the water left in
                                 it, a label and ridges. -->
                                <path
                                    :d="BOTTLE_BODY"
                                    class="wis-bottle-plastic"
                                />
                                <rect
                                    x="0"
                                    :y="62 - 44 * leftIn(kind)"
                                    width="30"
                                    height="64"
                                    :clip-path="`url(#wis-${kind}-inside)`"
                                    class="wis-bottle-water"
                                />
                                <rect
                                    x="3"
                                    y="34"
                                    width="24"
                                    height="12"
                                    class="wis-bottle-label"
                                />
                                <!-- Water's drop, or soda pop's bubbles. -->
                                <g
                                    v-if="kind === 'soda'"
                                    class="wis-bottle-bubbles"
                                >
                                    <circle cx="10" cy="41" r="2.4" />
                                    <circle cx="16" cy="38" r="1.7" />
                                    <circle cx="20" cy="42" r="2" />
                                </g>
                                <path
                                    v-else
                                    d="M15 36.5 Q18.5 41 15 43.5 Q11.5 41 15 36.5 Z"
                                    class="wis-bottle-drop"
                                />
                                <path
                                    d="M4 28 H26 M4 52 H26 M4 56 H26"
                                    class="wis-bottle-ridges"
                                />
                                <path
                                    d="M6 24 Q6 21 9 20 M6 30 V50"
                                    class="wis-bottle-shine"
                                />
                                <!-- The neck and its cap. -->
                                <rect
                                    x="10"
                                    y="2"
                                    width="10"
                                    height="8"
                                    rx="1.5"
                                    class="wis-bottle-cap"
                                />
                                <rect
                                    x="10.5"
                                    y="9.5"
                                    width="9"
                                    height="4"
                                    class="wis-bottle-plastic"
                                />
                            </svg>
                            <span class="wis-cup-count" aria-hidden="true"
                                >{{ state.kind === kind ? state.cups : 0 }}/{{
                                    CUPS
                                }}</span
                            >
                        </button>
                    </Transition>
                </span>
            </div>

            <!-- Only what the pipes show: not redrawn as the stream sways. -->
            <div
                v-memo="[
                    state.phase,
                    state.flow,
                    state.pourLeft,
                    ...state.turns,
                ]"
                class="wis-body"
                role="group"
                :aria-label="say_('pipes_label')"
                :style="{
                    gridTemplateColumns: `repeat(${COLS}, 1fr)`,
                    gridTemplateRows: `repeat(${ROWS}, 1fr)`,
                }"
            >
                <template v-for="spot in GRID" :key="spot.cell">
                    <button
                        v-if="spot.tile && !spot.tile.part"
                        :ref="(el) => (pipeButtons[spot.index] = el)"
                        type="button"
                        class="wis-tile wis-pipe"
                        :data-route="spot.index"
                        :class="{
                            'wis-pipe-fits': pipeFits(spot.index),
                        }"
                        :aria-label="pipeLabel(spot.index)"
                        :aria-disabled="state.phase !== 'pipes'"
                        @click="turn(spot.index)"
                    >
                        <svg
                            viewBox="0 0 100 100"
                            class="wis-pipe-art"
                            aria-hidden="true"
                        >
                            <GlassPipe
                                :joins="spot.tile.joins"
                                :turns="state.turns[spot.index]"
                                :fill="fillOf(spot.index)"
                                :color="waterOf(spot.index)"
                                :flowing="flowingAt(spot.index)"
                                :fits="
                                    state.phase === 'pipes' &&
                                    pipeFits(spot.index)
                                "
                            />
                        </svg>
                    </button>

                    <div
                        v-else-if="spot.tile"
                        class="wis-tile"
                        :class="`wis-part-${spot.tile.part}`"
                    >
                        <svg
                            viewBox="0 0 100 100"
                            class="wis-pipe-art"
                            aria-hidden="true"
                        >
                            <GlassPipe
                                :joins="spot.tile.joins"
                                :fill="fillOf(spot.index)"
                                :color="waterOf(spot.index)"
                                :flowing="flowingAt(spot.index)"
                            />
                            <defs>
                                <clipPath :id="`wis-inside-${spot.index}`">
                                    <component
                                        :is="organOf(spot.tile.part).is"
                                        v-bind="organOf(spot.tile.part).attrs"
                                    />
                                </clipPath>
                            </defs>
                            <component
                                :is="organOf(spot.tile.part).is"
                                v-bind="organOf(spot.tile.part).attrs"
                                class="wis-organ"
                            />
                            <!-- What's in it, clipped to its inside. -->
                            <g :clip-path="`url(#wis-inside-${spot.index})`">
                                <template v-if="spot.tile.part === 'filter'">
                                    <!-- Blue in at the top, yellow out. -->
                                    <rect
                                        v-bind="ORGANS.filter.attrs"
                                        :opacity="fillOf(spot.index)"
                                        fill="url(#wis-filtering)"
                                        class="wis-contents"
                                    />
                                    <g class="wis-filter-bars">
                                        <line x1="34" y1="22" x2="34" y2="78" />
                                        <line x1="50" y1="22" x2="50" y2="78" />
                                        <line x1="66" y1="22" x2="66" y2="78" />
                                    </g>
                                </template>
                                <template v-else>
                                    <rect
                                        x="0"
                                        :y="surfaceY(spot.index)"
                                        width="100"
                                        :height="ORGAN_HEIGHT"
                                        :fill="waterOf(spot.index)"
                                        class="wis-contents"
                                    />
                                    <!-- Its surface, rocking. -->
                                    <ellipse
                                        v-if="levelOf(spot.index) > 0"
                                        cx="50"
                                        :cy="surfaceY(spot.index)"
                                        rx="40"
                                        ry="3"
                                        class="wis-surface"
                                    />
                                    <template
                                        v-if="isSoda && levelOf(spot.index) > 0"
                                    >
                                        <circle
                                            v-for="bubble in FIZZ"
                                            :key="bubble.cx"
                                            :cx="bubble.cx"
                                            cy="78"
                                            :r="bubble.r"
                                            :style="{
                                                animationDelay: `${bubble.delay}s`,
                                            }"
                                            class="wis-fizz"
                                        />
                                    </template>
                                </template>
                            </g>
                        </svg>
                        <span class="wis-part-name">{{
                            say_(spot.tile.part)
                        }}</span>
                    </div>

                    <div
                        v-else-if="spot.cell === TAP_CELL"
                        class="wis-tile"
                        aria-hidden="true"
                    >
                        <svg viewBox="0 0 100 100" class="wis-pipe-art">
                            <GlassPipe
                                :joins="TAP_JOINS"
                                :fill="peeing ? 1 : 0"
                                color="#facc15"
                                :flowing="state.phase === 'pour'"
                            />
                        </svg>
                    </div>
                    <div v-else class="wis-tile" aria-hidden="true" />
                </template>
            </div>
        </div>

        <!-- The urinal: porcelain, its bowl a hollow with a target in it,
             its flush valve over it and its drain pipe under it. -->
        <svg
            class="wis-urinal"
            :style="{
                left: `${URINAL.left}%`,
                top: `${URINAL.top}%`,
                width: `${URINAL.width}%`,
                height: `${URINAL.height}%`,
            }"
            viewBox="0 0 40 100"
            preserveAspectRatio="none"
            aria-hidden="true"
        >
            <!-- Flush valve and lever. -->
            <rect
                x="18.5"
                y="2"
                width="3"
                height="18"
                fill="url(#wis-chrome-up)"
            />
            <rect
                x="14"
                y="6"
                width="12"
                height="8"
                rx="2.5"
                fill="url(#wis-chrome-up)"
                class="wis-metal"
            />
            <path d="M26 9.5 L34 6.5" class="wis-lever" />
            <circle cx="34.5" cy="6.3" r="1.6" class="wis-lever-knob" />
            <!-- Waste pipe to the floor. -->
            <rect
                x="17.5"
                y="76"
                width="5"
                height="20"
                fill="url(#wis-chrome-up)"
            />
            <rect
                x="14"
                y="94"
                width="12"
                height="3"
                rx="1"
                fill="url(#wis-chrome-up)"
            />
            <!-- The porcelain, its shadow on the wall first. -->
            <path
                :d="URINAL_BODY"
                class="wis-urinal-shadow"
                transform="translate(1.2 1.2)"
            />
            <path
                :d="URINAL_BODY"
                fill="url(#wis-porcelain)"
                class="wis-porcelain"
            />
            <!-- The bowl: a hollow, deeper toward the bottom. -->
            <ellipse
                cx="20"
                :cy="BOWL.middle"
                rx="11.5"
                :ry="BOWL.half + 1.5"
                class="wis-rim"
            />
            <ellipse
                cx="20"
                :cy="BOWL.middle"
                rx="10"
                :ry="BOWL.half"
                fill="url(#wis-hollow)"
                class="wis-bowl"
                :class="{ 'wis-bowl-aimed': aimed && aiming }"
            />
            <!-- Drain and blue cake at its bottom. -->
            <ellipse
                cx="20"
                :cy="BOWL.bottom - 3"
                rx="4.5"
                ry="1.6"
                class="wis-drain"
            />
            <ellipse
                cx="20"
                :cy="BOWL.bottom - 3.6"
                rx="2.6"
                ry="1.1"
                class="wis-cake"
            />
            <!-- The target to aim for, in the middle. -->
            <g :class="{ 'wis-bullseye-hit': aimed && aiming }">
                <ellipse
                    v-for="(ring, i) in BULLSEYE"
                    :key="i"
                    cx="20"
                    :cy="BOWL.middle"
                    :rx="ring.rx"
                    :ry="ring.ry"
                    :class="`wis-ring-${ring.ring}`"
                />
            </g>
        </svg>

        <!-- The stream, where it lands, and the puddle, over the field. -->
        <svg
            class="wis-stage"
            viewBox="0 0 100 100"
            preserveAspectRatio="none"
            aria-hidden="true"
        >
            <ellipse
                v-if="puddle > 0"
                :cx="LAND_X"
                cy="97"
                :rx="puddle"
                :ry="puddle / 5"
                class="wis-puddle"
                :class="{ 'wis-puddle-soda': state.spilled === 'soda' }"
            />
            <template v-if="pouring">
                <path
                    :d="stream"
                    class="wis-stream-edge"
                    vector-effect="non-scaling-stroke"
                />
                <path
                    :d="stream"
                    class="wis-stream"
                    vector-effect="non-scaling-stroke"
                />
            </template>
            <!-- Before it pours: a dotted line to where it would land. -->
            <path
                v-if="aiming && !pouring"
                :d="stream"
                class="wis-preview"
                vector-effect="non-scaling-stroke"
            />
        </svg>
        <!-- Where it lands, round (not stretched with the field). -->
        <span
            v-if="aiming"
            class="wis-landing"
            :class="{
                'wis-landing-in': aimed,
                'wis-landing-pouring': pouring,
            }"
            :style="{ left: `${LAND_X}%`, top: `${landingY}%` }"
            aria-hidden="true"
        />

        <!-- The faucet on the bladder's pipe, out of the buddy's side: a
             chrome valve with a lever on top and a spout. Its lever swings
             up when it's open. -->
        <button
            ref="tapButton"
            type="button"
            class="wis-tap"
            :class="{
                'wis-tap-ready': state.phase === 'full',
                'wis-tap-open': state.phase === 'pour',
            }"
            :aria-label="say_('tap')"
            :aria-disabled="state.phase !== 'full'"
            @click="openTap"
        >
            <svg viewBox="0 0 60 60" class="wis-faucet" aria-hidden="true">
                <!-- The pipe in from the bladder, and its nut. -->
                <rect
                    x="0"
                    y="25"
                    width="18"
                    height="10"
                    fill="url(#wis-chrome)"
                />
                <rect
                    x="4"
                    y="22"
                    width="6"
                    height="16"
                    rx="1.5"
                    fill="url(#wis-chrome)"
                    class="wis-metal"
                />
                <!-- The valve, its stem and lever. -->
                <rect
                    x="14"
                    y="19"
                    width="22"
                    height="22"
                    rx="6"
                    fill="url(#wis-chrome)"
                    class="wis-metal"
                />
                <rect
                    x="22.5"
                    y="11"
                    width="5"
                    height="9"
                    fill="url(#wis-chrome)"
                />
                <g class="wis-faucet-lever">
                    <rect
                        x="23"
                        y="8"
                        width="24"
                        height="6"
                        rx="3"
                        fill="url(#wis-chrome)"
                        class="wis-metal"
                    />
                    <circle cx="46" cy="11" r="4.5" class="wis-faucet-knob" />
                </g>
                <circle
                    cx="25"
                    cy="11"
                    r="3.5"
                    fill="url(#wis-chrome)"
                    class="wis-metal"
                />
                <!-- The spout, and its nozzle. -->
                <rect
                    x="34"
                    y="26"
                    width="16"
                    height="8"
                    fill="url(#wis-chrome)"
                />
                <rect
                    x="48"
                    y="23"
                    width="7"
                    height="14"
                    rx="2"
                    fill="url(#wis-chrome)"
                    class="wis-metal"
                />
                <!-- A drop waiting at the nozzle while it's full. -->
                <ellipse
                    v-if="state.phase === 'full'"
                    cx="57"
                    cy="33"
                    rx="2.2"
                    ry="3"
                    class="wis-faucet-drip"
                />
            </svg>
            <span ref="nozzle" class="wis-nozzle" />
        </button>

        <!-- Steering, while there's something to aim. -->
        <div v-if="aiming" class="wis-steer">
            <button
                v-for="way in [1, -1]"
                :key="way"
                type="button"
                class="wis-steer-button"
                :aria-label="say_(way > 0 ? 'higher' : 'lower')"
                @pointerdown.stop="game.steer(way)"
                @pointerup="game.steer(0)"
                @pointerleave="game.steer(0)"
                @click="
                    // A key's press nudges; a pointer's is the hold.
                    (event) =>
                        event.detail === 0 && game.aimAt(state.aim + 0.08 * way)
                "
            >
                <span aria-hidden="true">{{ way > 0 ? "⬆️" : "⬇️" }}</span>
            </button>
        </div>

        <div v-if="state.phase === 'done'" class="wis-done" aria-hidden="true">
            {{ verdict }}
            <span v-if="state.fast" class="wis-done-fast">{{
                say_("fast", { bonus: FAST_BONUS })
            }}</span>
        </div>

        <p class="sr-only" aria-live="polite">{{ said }}</p>
    </div>
</template>

<style scoped>
.wis-field {
    position: absolute;
    inset: 0;
    outline: none;
    overflow: hidden;
    touch-action: none;
    user-select: none;
    font-size: clamp(1.6rem, 7vmin, 2.75rem);
    /* The bathroom's tiled wall. */
    background: repeating-linear-gradient(
            90deg,
            transparent 0 1.6rem,
            rgb(255 255 255 / 0.7) 1.6rem 1.7rem
        ),
        repeating-linear-gradient(
            transparent 0 1.6rem,
            rgb(255 255 255 / 0.7) 1.6rem 1.7rem
        ),
        #e0f2fe;
}

.wis-hud {
    position: absolute;
    top: 0.5rem;
    left: 0.75rem;
    right: 4rem;
    display: flex;
    gap: 1.25rem;
    font-family: "Spicy Rice", cursive;
    font-size: clamp(1.1rem, 4vmin, 1.5rem);
    color: #1e3a8a;
    text-shadow: 0 1px 0 #fff, 0 0 6px #fff;
    z-index: 3;
}

/* --- Pee Buddy --- */

.wis-buddy {
    position: absolute;
    left: 6%;
    top: 9%;
    width: 49%;
    height: 89%;
    display: flex;
    flex-direction: column;
    align-items: center;
}

.wis-head {
    position: relative;
    flex: 0 0 20%;
    width: 46%;
    border: 0.08em solid #7dd3fc;
    border-radius: 50% 50% 45% 45% / 60% 60% 40% 40%;
    background: rgb(224 242 254 / 0.55);
    box-shadow: inset 0 0 0.4em rgb(255 255 255 / 0.9),
        0 0.1em 0.3em rgb(14 116 144 / 0.25);
}

.wis-tuft {
    position: absolute;
    left: 50%;
    top: -0.32em;
    width: 0.34em;
    height: 0.34em;
    transform: translateX(-50%) rotate(45deg);
    border: 0.08em solid #7dd3fc;
    border-right: 0;
    border-bottom: 0;
    border-radius: 50% 0 50% 50%;
    background: rgb(224 242 254 / 0.8);
}

.wis-cheek {
    position: absolute;
    top: 46%;
    width: 0.3em;
    height: 0.18em;
    border-radius: 50%;
    background: rgb(244 114 182 / 0.45);
}

.wis-cheek-left {
    left: 10%;
}

.wis-cheek-right {
    right: 10%;
}

.wis-eye {
    position: absolute;
    top: 25%;
    width: 0.32em;
    height: 0.32em;
    border-radius: 50%;
    background: #1e3a8a;
    box-shadow: inset 0.06em -0.06em 0 #fff;
}

.wis-eye-left {
    left: 22%;
}

.wis-eye-right {
    right: 22%;
}

/* The mouth: a little tank that fills as it drinks, its pipe going down. */
.wis-mouth {
    position: absolute;
    left: 50%;
    bottom: 14%;
    width: 0.9em;
    height: 0.4em;
    transform: translateX(-50%);
    overflow: hidden;
    border: 0.06em solid #1e3a8a;
    border-radius: 0.1em 0.1em 0.45em 0.45em;
    background: #fff;
}

.wis-mouth-water {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 0;
    background: #38bdf8;
    transition: height 0.25s ease-out;
}

.wis-soda .wis-mouth-water {
    background: #92400e;
}

/* Wide open as it comes back up. */
.wis-mouth-reflux {
    height: 0.55em;
    animation: wis-gulp 0.4s ease-in-out infinite;
}

.wis-mouth-gulp {
    animation: wis-gulp 0.3s ease-out;
}

/* The see-through body, its pipes in a grid. */
.wis-body {
    flex: 1;
    width: 100%;
    display: grid;
    margin-top: 0.15em;
    padding: 0.2em;
    border: 0.08em solid #7dd3fc;
    border-radius: 1.1em 1.1em 0.9em 0.9em;
    background: rgb(224 242 254 / 0.45);
    box-shadow: inset 0 0 0.6em rgb(255 255 255 / 0.9),
        0 0.15em 0.4em rgb(14 116 144 / 0.25);
}

.wis-tile {
    position: relative;
    min-width: 0;
    min-height: 0;
    padding: 0;
    border: 0;
    background: none;
    font: inherit;
}

.wis-pipe {
    cursor: pointer;
    border-radius: 0.2em;
}

.wis-pipe:focus-visible {
    outline: 0.08em solid #2563eb;
    outline-offset: -0.08em;
}

.wis-pipe[aria-disabled="true"] {
    cursor: default;
}

.wis-pipe:not([aria-disabled="true"]):not(.wis-pipe-fits) {
    background: rgb(251 191 36 / 0.18);
}

.wis-pipe-art {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    overflow: visible;
}

.wis-defs {
    position: absolute;
    width: 0;
    height: 0;
}

.wis-organ {
    fill: rgb(255 255 255 / 0.55);
    stroke: #0ea5e9;
    stroke-width: 5;
}

.wis-part-filter .wis-organ {
    fill: rgb(253 230 138 / 0.6);
    stroke: #d97706;
}

.wis-part-bladder .wis-organ {
    stroke: #ca8a04;
}

.wis-contents {
    transition: y 0.3s linear, opacity 0.3s;
}

.wis-surface {
    fill: #fff;
    opacity: 0.45;
    transform-origin: 50px 50px;
    animation: wis-slosh 1.4s ease-in-out infinite;
}

/* Soda pop's bubbles, up through the tummy and away. */
.wis-fizz {
    fill: #fde68a;
    opacity: 0.8;
    animation: wis-fizz 1s linear infinite;
}

@keyframes wis-fizz {
    to {
        transform: translateY(-58px);
        opacity: 0.2;
    }
}

@keyframes wis-slosh {
    50% {
        transform: rotate(4deg);
    }
}

.wis-filter-bars line {
    stroke: #d97706;
    stroke-width: 4;
    opacity: 0.8;
}

.wis-part-name {
    position: absolute;
    left: 50%;
    bottom: -0.1em;
    transform: translateX(-50%);
    font-family: "Spicy Rice", cursive;
    font-size: 0.32em;
    color: #0c4a6e;
    text-shadow: 0 0 4px #fff, 0 0 2px #fff;
    white-space: nowrap;
    pointer-events: none;
}

/* --- The urinal and the stream --- */

.wis-stage {
    /* Drawn over everything, but taps go through it to the pipes and
       buttons; aiming is the field's (pointDown). */
    pointer-events: none;
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
}

.wis-urinal {
    position: absolute;
    pointer-events: none;
    overflow: visible;
}

.wis-urinal-shadow {
    fill: rgb(30 58 138 / 0.18);
}

.wis-porcelain {
    stroke: #94a3b8;
    stroke-width: 0.6;
}

.wis-metal {
    stroke: #64748b;
    stroke-width: 0.6;
}

.wis-lever {
    stroke: #94a3b8;
    stroke-width: 1.6;
    stroke-linecap: round;
}

.wis-lever-knob {
    fill: #cbd5e1;
    stroke: #64748b;
    stroke-width: 0.5;
}

.wis-rim {
    fill: #fff;
    stroke: #cbd5e1;
    stroke-width: 0.6;
}

.wis-bowl {
    stroke: #94a3b8;
    stroke-width: 0.6;
    transition: stroke 0.15s;
}

.wis-bowl-aimed {
    stroke: #22c55e;
    stroke-width: 1.6;
}

.wis-drain {
    fill: #64748b;
}

.wis-cake {
    fill: #38bdf8;
}

/* The target: a red and white bullseye, green once the stream is on it. */
.wis-ring-red {
    fill: #ef4444;
}

.wis-ring-white {
    fill: #fff;
}

.wis-bullseye-hit .wis-ring-red {
    fill: #22c55e;
}

.wis-stream,
.wis-stream-edge,
.wis-preview {
    fill: none;
    stroke-linecap: round;
}

.wis-stream-edge {
    stroke: #ca8a04;
    stroke-width: 9;
}

.wis-stream {
    stroke: #fde047;
    stroke-width: 6;
    stroke-dasharray: 10 4;
    animation: wis-pour 0.4s linear infinite;
}

.wis-preview {
    stroke: #ca8a04;
    stroke-width: 2.5;
    stroke-dasharray: 2 6;
    opacity: 0.8;
}

.wis-soda .wis-stream-edge,
.wis-soda .wis-preview {
    stroke: #78350f;
}

.wis-soda .wis-stream {
    stroke: #d97706;
}

/* Where it lands: a ring while you line it up, a splash while it pours. */
.wis-landing {
    position: absolute;
    width: 0.5em;
    height: 0.5em;
    margin: -0.25em 0 0 -0.25em;
    border: 0.07em solid #f59e0b;
    border-radius: 50%;
    pointer-events: none;
    z-index: 1;
}

.wis-landing-in {
    border-color: #16a34a;
}

.wis-landing-pouring {
    border: 0;
    background: radial-gradient(#fef08a, #facc15 60%, transparent 70%);
    animation: wis-splash 0.25s ease-out infinite alternate;
}

.wis-soda .wis-landing-pouring {
    background: radial-gradient(#fde68a, #b45309 60%, transparent 70%);
}

.wis-puddle.wis-puddle-soda {
    fill: rgb(146 64 14 / 0.5);
}

.wis-puddle {
    fill: rgb(250 204 21 / 0.55);
    transition: rx 0.3s, ry 0.3s;
}

/* --- Buttons --- */

.wis-steer-button {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 0;
    border: 0.06em solid #1e3a8a;
    border-radius: 0.35em;
    background: #fff;
    font: inherit;
    line-height: 1;
    cursor: pointer;
    box-shadow: 0 0.08em 0 #1e3a8a;
    z-index: 2;
}

/* The bottle and the faucet: drawings that are buttons, nothing round them. */
.wis-cup,
.wis-tap {
    display: block;
    padding: 0;
    border: 0;
    background: none;
    font: inherit;
    line-height: 1;
    cursor: pointer;
    z-index: 2;
}

.wis-cup:focus-visible,
.wis-tap:focus-visible,
.wis-steer-button:focus-visible {
    outline: 0.08em solid #2563eb;
    outline-offset: 0.06em;
}

/* Where the mouth is: the bottle stands beside the head from here, and
   tips its neck over it. */
.wis-bottle-anchor {
    position: absolute;
    left: 50%;
    bottom: calc(14% + 0.25em);
    width: 0;
    height: 0;
    z-index: 2;
}

.wis-cup {
    position: absolute;
    left: 1.7em;
    top: -1.5em;
    width: 1.05em;
    height: 2.25em;
    border-radius: 0.2em;
}

/* Soda pop's on the other side of the head, the same bottle the other way
   round, so it tips toward the mouth too. */
.wis-cup-soda {
    left: -2.75em;
    transform: scaleX(-1);
}

.wis-bottle {
    display: block;
    width: 100%;
    height: 100%;
    overflow: visible;
    transform-origin: 50% 50%;
    filter: drop-shadow(0 0.04em 0.03em rgb(30 58 138 / 0.35));
    animation: wis-bob 1.2s ease-in-out infinite;
}

/* Up and over, its neck over the mouth, then back. */
.wis-bottle-tip {
    animation: wis-tip 0.65s ease-in-out;
}

.wis-bottle-plastic {
    fill: rgb(147 197 253 / 0.55);
    stroke: #2563eb;
    stroke-width: 1.2;
}

.wis-bottle-water {
    fill: #3b82f6;
    opacity: 0.85;
    transition: y 0.3s ease-out;
}

.wis-bottle-label {
    fill: #fff;
    opacity: 0.9;
}

.wis-bottle-drop {
    fill: #38bdf8;
}

.wis-bottle-ridges {
    fill: none;
    stroke: #1d4ed8;
    stroke-width: 0.6;
    opacity: 0.5;
}

.wis-bottle-shine {
    fill: none;
    stroke: #fff;
    stroke-width: 1.4;
    stroke-linecap: round;
    opacity: 0.8;
}

.wis-bottle-cap {
    fill: #1d4ed8;
}

/* The drink pouring from the neck into the mouth. */
.wis-sip {
    position: absolute;
    left: -0.05em;
    top: -0.45em;
    width: 0.1em;
    height: 0.45em;
    border-radius: 0.05em;
    background: linear-gradient(#93c5fd, #3b82f6);
    transform-origin: top;
    transform: scaleY(0);
    animation: wis-sip 0.65s ease-in-out;
}

.wis-soda .wis-sip {
    background: linear-gradient(#d97706, #92400e);
}

.wis-cup-soda .wis-bottle-plastic {
    fill: rgb(254 243 199 / 0.55);
    stroke: #78350f;
}

.wis-cup-soda .wis-bottle-water {
    fill: #78350f;
}

.wis-cup-soda .wis-bottle-label,
.wis-cup-soda .wis-bottle-cap {
    fill: #dc2626;
}

.wis-cup-soda .wis-bottle-ridges {
    stroke: #451a03;
}

.wis-bottle-bubbles {
    fill: #fff;
}

/* Turned back round, to read. */
.wis-cup-soda .wis-cup-count {
    transform: translateX(-50%) scaleX(-1);
}

.wis-cup-count {
    position: absolute;
    left: 50%;
    top: 100%;
    transform: translateX(-50%);
    font-family: "Spicy Rice", cursive;
    font-size: 0.4em;
    color: #1e3a8a;
    white-space: nowrap;
}

.wis-tap {
    position: absolute;
    left: 52%;
    top: 80.5%;
    width: 1.5em;
    height: 1.5em;
}

.wis-tap[aria-disabled="true"] {
    cursor: default;
}

.wis-faucet {
    width: 100%;
    height: 100%;
    overflow: visible;
    filter: drop-shadow(0 0.04em 0.03em rgb(30 58 138 / 0.35));
}

/* The nozzle's tip, where the stream starts (measured). */
.wis-nozzle {
    position: absolute;
    left: 93%;
    top: 50%;
    width: 1px;
    height: 1px;
}

.wis-faucet-lever {
    transform-origin: 25px 11px;
    transition: transform 0.3s ease-out;
}

.wis-faucet-knob {
    fill: #facc15;
    stroke: #a16207;
    stroke-width: 1;
}

.wis-tap-ready .wis-faucet-lever {
    animation: wis-lever-wiggle 0.9s ease-in-out infinite;
}

.wis-tap-open .wis-faucet-lever {
    transform: rotate(-55deg);
}

.wis-faucet-drip {
    fill: #facc15;
    animation: wis-drip 1.2s ease-in infinite;
}

.wis-tap-ready .wis-faucet {
    animation: wis-glow 0.9s ease-in-out infinite;
}

.wis-steer {
    position: absolute;
    right: 1.5%;
    top: 30%;
    display: flex;
    flex-direction: column;
    gap: 0.3em;
}

.wis-steer-button {
    width: 1.5em;
    height: 1.5em;
    font-size: 0.8em;
}

.wis-done {
    position: absolute;
    left: 50%;
    top: 40%;
    transform: translate(-50%, -50%);
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 0.3em 0.6em;
    border: 0.06em solid #1e3a8a;
    border-radius: 0.4em;
    background: #fff;
    font-family: "Spicy Rice", cursive;
    font-size: 0.6em;
    color: #1e3a8a;
    text-align: center;
    z-index: 3;
    animation: wis-popin 0.3s ease-out;
}

.wis-done-fast {
    font-size: 0.7em;
    color: #16a34a;
}

[hidden] {
    display: none !important;
}

@keyframes wis-gulp {
    50% {
        transform: translateX(-50%) scale(1.25, 0.8);
    }
}

@keyframes wis-bob {
    50% {
        transform: translateY(-0.1em) rotate(-6deg);
    }
}

@keyframes wis-glow {
    50% {
        filter: drop-shadow(0 0 0.12em #facc15) drop-shadow(0 0 0.05em #facc15);
    }
}

@keyframes wis-lever-wiggle {
    50% {
        transform: rotate(-14deg);
    }
}

@keyframes wis-drip {
    from {
        transform: translateY(0);
        opacity: 1;
    }
    to {
        transform: translateY(6px);
        opacity: 0;
    }
}

@keyframes wis-splash {
    to {
        transform: scale(1.4);
    }
}

@keyframes wis-tip {
    35%,
    70% {
        transform: translate(-1.25em, -0.25em) rotate(-120deg);
    }
}

@keyframes wis-sip {
    35% {
        transform: scaleY(0);
    }
    45%,
    68% {
        transform: scaleY(1);
    }
    80% {
        transform: scaleY(0);
    }
}

@keyframes wis-pour {
    to {
        stroke-dashoffset: -14;
    }
}

@keyframes wis-popin {
    from {
        transform: translate(-50%, -50%) scale(0.6);
    }
}

.wis-still *,
.wis-still *::before,
.wis-still *::after {
    animation: none !important;
    transition: none !important;
}
</style>
