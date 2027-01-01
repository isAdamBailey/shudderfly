<script setup>
import Button from "@/Components/Button.vue";
import CastMember from "@/Components/Games/Cast/CastMember.vue";
import { createCastKit } from "@/Components/Games/Cast/three/castMesh.js";
import TootPuff from "@/Components/Games/Cast/TootPuff.vue";
import ShareToChatButton from "@/Components/ShareToChatButton.vue";
import CastPuppet from "./CastPuppet.vue";
import {
    speakGameIntro,
    stopGameIntroSpeech,
} from "@/composables/useGameIntroSpeech";
import { useFocusTrap } from "@/composables/useFocusTrap";
import { useToot } from "@/composables/useToot";
import { useTranslations } from "@/composables/useTranslations";
import { usePreferredReducedMotion } from "@vueuse/core";
import { computed, nextTick, onMounted, onUnmounted, ref } from "vue";
import { minigameComponent } from "../minigames/index.js";
import { playSound } from "../sounds.js";

// A minigame's host: a modal over the stage that says what the game is
// (read aloud), plays it in its own box on Play, then gives the score with
// another go, a way to share it to the chat (its link leads back here), or
// a way back to the room. The minigame gets the world only
// through `kit` (see minigames/index.js).
// It covers the world, so the world stops drawing while it is open
// (GamesWorld.vue's gameOpen).
defineOptions({ pausesWorld: true });

const props = defineProps({
    // The `minigame` interactable: its `minigame` name, `label`, `line`
    // (how to play), `score` (the words the score is given in, with a
    // `:score`, or null for one that
    // gives its own words) and look (`emoji` or `cast`).
    item: { type: Object, required: true },
});

const emit = defineEmits(["cancel"]);

const { t } = useTranslations();

const game = minigameComponent(props.item.minigame);
const titleId = `minigame-title-${props.item.id}`;

// "intro", then "playing", then "done"; another go goes back to "playing".
const phase = ref("intro");
const score = ref(0);
// How it went, as shown and said at the end.
const outcome = ref("");
// Each go mounts the minigame afresh.
const round = ref(0);

const gameRef = ref(null);
const panelRef = ref(null);
const playRef = ref(null);
const { trapKeydown } = useFocusTrap(panelRef);

const { puffs, toot, unlock } = useToot();
const motion = usePreferredReducedMotion();

const kit = {
    CastMember,
    CastPuppet,
    createCastKit,
    toot,
    speak: speakGameIntro,
    playSound,
    reducedMotion: computed(() => motion.value === "reduce"),
    finish(result) {
        score.value = result.score;
        outcome.value =
            result.words ?? t(props.item.score, { score: result.score });
        phase.value = "done";
        speakGameIntro(outcome.value);
        focusButton();
    },
};

/** The first button (Play, or Play again) takes focus. */
function focusButton() {
    nextTick(() => playRef.value?.$el?.focus());
}

function play() {
    // The click is the gesture the toot needs to be allowed to sound.
    unlock();
    stopGameIntroSpeech();
    round.value++;
    phase.value = "playing";
}

onMounted(() => {
    focusButton();
    speakGameIntro(`${props.item.label}. ${props.item.line}`);
});

onUnmounted(stopGameIntroSpeech);

const cancel = () => emit("cancel");

/** Out of the game: to the score, to share it, if the minigame exposes one
 * so far (a long round is often left early), else back to the room. */
function leave() {
    const soFar = gameRef.value?.score;
    if (soFar) kit.finish({ score: soFar });
    else cancel();
}

/** A click on the dim backdrop closes it, but not mid-game, where a drag
 * that strays off the box is no reason to stop. */
function onBackdrop() {
    if (phase.value !== "playing") cancel();
}

const puffAt = (puff) => ({
    left: `${puff.x * 100}%`,
    top: `${puff.y * 100}%`,
});
</script>

<template>
    <div
        class="minigame-card absolute inset-0 z-30 flex items-center justify-center bg-black/75 p-3"
        role="dialog"
        aria-modal="true"
        :aria-labelledby="titleId"
        @click.self="onBackdrop"
        @keydown.esc.prevent="$event.repeat || leave()"
        @keydown="trapKeydown"
    >
        <div
            ref="panelRef"
            class="minigame-panel flex w-full max-w-lg flex-col rounded-2xl border-2 border-theme-primary bg-theme-content p-4 text-center shadow-xl"
        >
            <h2
                :id="titleId"
                class="font-heading text-[clamp(1.35rem,5vmin,1.9rem)] font-black leading-tight tracking-wide text-theme-book-title"
            >
                {{ item.label }}
            </h2>

            <div
                v-if="phase === 'playing'"
                class="minigame-box relative mt-3 flex-1 overflow-hidden rounded-xl"
            >
                <component :is="game" ref="gameRef" :key="round" :kit="kit" />
                <TootPuff
                    v-for="puff in puffs"
                    :key="puff.id"
                    :cast-id="puff.castId"
                    :style="puffAt(puff)"
                />
                <button
                    type="button"
                    class="minigame-close absolute right-2 top-10 h-12 w-12 rounded-full bg-black/40 text-2xl text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-theme-primary"
                    :aria-label="t('games.world.minigames.done')"
                    @click="leave"
                >
                    <span aria-hidden="true">✕</span>
                </button>
            </div>

            <div v-else class="score-panel">
                <div class="text-[clamp(3rem,14vmin,4.5rem)] leading-none">
                    <CastMember v-if="item.cast" :id="item.cast" :move="null" />
                    <span v-else aria-hidden="true">{{ item.emoji }}</span>
                </div>
                <p
                    v-if="phase === 'done'"
                    class="minigame-score mt-3 font-heading text-[clamp(1.2rem,4.5vmin,1.7rem)] font-black text-theme-book-title"
                >
                    {{ outcome }}
                </p>
                <p
                    v-else
                    class="mt-3 text-[clamp(0.9rem,2.6vmin,1.05rem)] font-semibold leading-relaxed text-gray-700"
                >
                    {{ item.line }}
                </p>
                <div class="score-actions">
                    <Button
                        ref="playRef"
                        type="button"
                        class="minigame-play"
                        @click="play"
                    >
                        {{
                            phase === "done"
                                ? t("games.world.minigames.play_again")
                                : t("games.world.play")
                        }}
                    </Button>
                    <ShareToChatButton
                        v-if="phase === 'done'"
                        :game-slug="item.minigame"
                        :score="score"
                        :label="t('games.world.minigames.share_score')"
                    />
                    <button
                        type="button"
                        class="minigame-cancel rounded-md px-3 py-1 text-sm font-bold text-theme-book-title underline-offset-2 transition-opacity hover:underline hover:opacity-80 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-theme-primary"
                        @click="cancel"
                    >
                        {{
                            phase === "done"
                                ? t("games.world.minigames.done")
                                : t("games.world.cancel")
                        }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
/* As tall as the stage allows, so the game has room to fall in. */
.minigame-panel {
    height: min(100%, 36rem);
}

/* A sky to catch things under. */
.minigame-box {
    background: linear-gradient(#7dd3fc, #bae6fd 70%, #86efac 70%);
}
</style>
