<script setup>
import CastIcon from "@/Components/Games/Cast/CastIcon.vue";
import CastMember from "@/Components/Games/Cast/CastMember.vue";
import SpeakButton from "@/Components/SpeakButton.vue";
import { useFocusTrap } from "@/composables/useFocusTrap";
import {
    speakGameIntro,
    stopGameIntroSpeech,
} from "@/composables/useGameIntroSpeech";
import { useTranslations } from "@/composables/useTranslations";
import { GAME_BOARD } from "../scenes/streetGeometry.js";
import { nextTick, onMounted, onUnmounted, ref } from "vue";

// The billboard up close: every game in the world, each with a speak button
// that reads what it is, and a button that goes straight to it (`go`).
const props = defineProps({
    // The `billboard` interactable: its `label` and `games`
    // (GamesWorld::gameList()).
    item: { type: Object, required: true },
    go: { type: Function, required: true },
});

const emit = defineEmits(["cancel"]);

const { t } = useTranslations();

const titleId = `billboard-title-${props.item.id}`;
// The ad's colours, the street's own.
const colors = {
    "--case": GAME_BOARD.case,
    "--gold": GAME_BOARD.gold,
    "--ink": GAME_BOARD.outline,
    "--block": GAME_BOARD.block,
    "--title": GAME_BOARD.title,
    "--ray": GAME_BOARD.rays[0],
    "--ray-light": GAME_BOARD.rays[1],
    "--name": GAME_BOARD.inks[0],
};
const panelRef = ref(null);
const { trapKeydown } = useFocusTrap(panelRef);

/** The same words as the game's own card, so they share its voice clip. */
const speak = (game) => speakGameIntro(`${game.name}. ${game.line}`);

onMounted(() => {
    nextTick(() => panelRef.value?.querySelector(".billboard-go")?.focus());
    speakGameIntro(props.item.label);
});

onUnmounted(stopGameIntroSpeech);

const cancel = () => emit("cancel");
</script>

<template>
    <div
        class="billboard-card absolute inset-0 z-30 flex items-center justify-center bg-black/75 p-3"
        role="dialog"
        :style="colors"
        aria-modal="true"
        :aria-labelledby="titleId"
        @click.self="cancel"
        @keydown.esc.prevent="cancel"
        @keydown="trapKeydown"
    >
        <div ref="panelRef" class="billboard-frame">
            <div class="billboard-ad">
                <div class="flex items-center gap-3 px-4 pb-3 pt-3">
                    <h2
                        :id="titleId"
                        class="billboard-title min-w-0 flex-1 font-heading"
                    >
                        {{ item.label }}
                    </h2>
                    <button
                        type="button"
                        class="billboard-close"
                        :aria-label="t('common.close')"
                        @click="cancel"
                    >
                        <span aria-hidden="true">✕</span>
                    </button>
                </div>

                <ul class="billboard-list">
                    <li
                        v-for="game in item.games"
                        :key="`${game.scene} ${game.spot}`"
                        class="flex items-center gap-2"
                    >
                        <SpeakButton
                            :aria-label="
                                t('games.world.billboard.speak', {
                                    game: game.name,
                                })
                            "
                            @click="speak(game)"
                        />
                        <button
                            type="button"
                            class="billboard-go"
                            :aria-label="
                                t('games.world.billboard.go', {
                                    game: game.name,
                                    place: game.place,
                                })
                            "
                            @click="go(game)"
                        >
                            <span class="shrink-0 text-3xl leading-none">
                                <CastMember
                                    v-if="game.cast"
                                    :id="game.cast"
                                    :move="null"
                                />
                                <CastIcon
                                    v-else
                                    :emoji="game.emoji"
                                    :figure="game.figure"
                                />
                            </span>
                            <span class="min-w-0">
                                <span class="billboard-name font-heading">
                                    {{ game.name }}
                                </span>
                                <span class="billboard-place">
                                    {{ game.place }}
                                </span>
                            </span>
                        </button>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</template>

<style scoped>
/* The same advertisement as on the street (streetGeometry.js GAME_BOARD),
   in its colours whatever the season or the site's theme. */
.billboard-card {
    --case-dark: #6b0f35;
    perspective: 1200px;
}

/* A gold frame set with show bulbs, on a case with some depth to it. */
.billboard-frame {
    display: flex;
    width: 100%;
    max-width: 52rem;
    max-height: calc(100% - 14px);
    padding: 20px;
    border-radius: 1rem;
    position: relative;
    background: radial-gradient(
            circle,
            #c98a10 0 5px,
            #94600a 6px,
            transparent 7px
        )
        0 0 / 20px 20px round var(--gold);
    box-shadow: 0 0 0 3px var(--case), 3px 4px 0 3px var(--case),
        6px 8px 0 3px var(--case-dark), 9px 12px 0 3px var(--case-dark),
        0 24px 40px rgb(0 0 0 / 0.6);
    animation: billboardIn 0.45s cubic-bezier(0.22, 1, 0.36, 1) both;
}

/* The same bulbs lit, seen only where a line of light is passing: three of
   them chase round the frame. */
.billboard-frame::before {
    content: "";
    position: absolute;
    inset: 0;
    border-radius: inherit;
    background: radial-gradient(
            circle,
            #fffdf0 0 4px,
            #ffe58a 5px,
            rgb(255 236 160 / 0.6) 6px,
            transparent 10px
        )
        0 0 / 20px 20px round;
    mask-image: repeating-conic-gradient(
        from var(--chase),
        transparent 0deg 20deg,
        #000 88deg 90deg,
        transparent 92deg 120deg
    );
    animation: billboardChase 2.4s linear infinite;
}

@property --chase {
    syntax: "<angle>";
    inherits: false;
    initial-value: 0deg;
}

@keyframes billboardChase {
    to {
        --chase: 120deg;
    }
}

.billboard-ad {
    position: relative;
    display: flex;
    flex: 1;
    flex-direction: column;
    min-width: 0;
    overflow: hidden;
    border-radius: 0.5rem;
    background: repeating-conic-gradient(
        from 0deg at 50% 2.5rem,
        var(--ray) 0 9deg,
        var(--ray-light) 9deg 18deg
    );
    box-shadow: inset 0 3px 10px rgb(0 0 0 / 0.45);
}

/* Block letters, standing off the sign. */
.billboard-title {
    color: var(--title);
    font-size: clamp(1.9rem, 8vmin, 3.5rem);
    line-height: 1.05;
    text-align: center;
    transform: rotate(-2deg);
    -webkit-text-stroke: 0.14em var(--ink);
    paint-order: stroke fill;
    text-shadow: 1px 1px 0 var(--block), 2px 2px 0 var(--block),
        3px 3px 0 var(--block), 4px 4px 0 var(--block), 5px 5px 0 var(--block),
        6px 6px 0 var(--ink), 7px 9px 8px rgb(0 0 0 / 0.45);
}

.billboard-close {
    flex: none;
    width: 3rem;
    height: 3rem;
    border-radius: 9999px;
    background: var(--case);
    color: #fff;
    font-size: 1.5rem;
    line-height: 1;
    box-shadow: 0 4px 0 var(--case-dark);
}

/* The stage takes every touch for itself; the list scrolls. */
.billboard-list {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr));
    gap: 0.7rem;
    padding: 0.5rem 0.9rem 1rem;
    overflow-y: auto;
    touch-action: pan-y;
    overscroll-behavior: contain;
}

/* Each game a thick tile you press in. */
.billboard-go {
    display: flex;
    flex: 1;
    min-width: 0;
    min-height: 3.75rem;
    align-items: center;
    gap: 0.75rem;
    padding: 0.4rem 0.75rem;
    border: 2px solid var(--ink);
    border-radius: 0.75rem;
    background: linear-gradient(#fffdf7, #ffedc9);
    text-align: left;
    box-shadow: 0 5px 0 var(--case), 0 8px 8px rgb(0 0 0 / 0.3);
    transition: transform 0.1s ease-out, box-shadow 0.1s ease-out;
}

.billboard-go:hover {
    background: #fff;
}

.billboard-go:active {
    transform: translateY(4px);
    box-shadow: 0 1px 0 var(--case), 0 2px 3px rgb(0 0 0 / 0.3);
}

.billboard-go:focus-visible,
.billboard-close:focus-visible {
    outline: 3px solid #1d4ed8;
    outline-offset: 2px;
}

.billboard-name {
    display: block;
    color: var(--name);
    font-size: 1.25rem;
    line-height: 1.1;
}

/* "the Kitchen at the Butt's House", written to go mid-sentence. */
.billboard-place {
    display: block;
    color: #44403c;
    font-size: 0.8rem;
    font-weight: 600;
    line-height: 1.2;
}

.billboard-place::first-letter {
    text-transform: uppercase;
}

@keyframes billboardIn {
    from {
        opacity: 0;
        transform: rotateX(-35deg) rotateY(12deg) scale(0.85);
    }
    to {
        opacity: 1;
        transform: none;
    }
}

@media (prefers-reduced-motion: reduce) {
    .billboard-frame,
    .billboard-frame::before {
        animation: none;
        mask-image: none;
    }
}
</style>
