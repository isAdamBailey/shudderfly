<script setup>
import PersonFace from "@/Components/Games/PersonFace.vue";
import { useTranslations } from "@/composables/useTranslations";
import { usePage } from "@inertiajs/vue3";
import { computed, onMounted, ref, watch } from "vue";
import { useMinigameLoop } from "../useMinigameLoop.js";
import { MEDICINE, SIPS_TO_SMILE, TRAY, useSickInBed } from "./useSickInBed.js";

// Sick in Bed, from the bed in the Butt's bedroom: the games' shared face,
// named by CHILD_NAME, lies in bed feeling poorly, and you feed him medicine and
// drinks until he sits up and smiles. Like every minigame it reaches the
// world only through `kit` (minigames/index.js).
const props = defineProps({
    kit: { type: Object, required: true },
});

const page = usePage();
const { t } = useTranslations();
const words = (key) =>
    t(`games.world.minigames.sick_in_bed_${key}`, {
        name: page.props.childName,
    });

const LOOKS = {
    medicine: "💊",
    water: "💧",
    juice: "🧃",
    soup: "🥣",
    tea: "🍵",
};

const still = computed(() => props.kit.reducedMotion.value);
const game = useSickInBed();
const { state } = game;

// The first thing on the tray, which takes focus (a function ref: a string
// one in a v-for never reaches the setup binding in a production build).
let firstItem = null;

const secondsLeft = computed(() => Math.ceil(state.timeLeft));
const better = computed(() => state.sips / SIPS_TO_SMILE);
const swallowing = computed(() => state.phase === "swallowing");
const smiling = computed(() => state.phase === "smiling");
const mood = computed(() => {
    if (smiling.value) return "happy";
    return better.value < 0.5 ? "sick" : "tired";
});
const wanted = (item) => state.phase === "waiting" && game.needs(item);

// What's said aloud, and what a screen reader hears.
const said = ref("");

function say(line) {
    said.value = line;
    props.kit.speak(line);
}

const ask = () =>
    say(words(state.need === MEDICINE ? "needs_medicine" : "needs_drink"));

watch(() => state.need, ask, { immediate: true });

watch(smiling, () => {
    props.kit.playSound("fanfare");
    said.value = words("smiling");
});

function feed(item) {
    const result = game.feed(item);
    if (result === "swallow") props.kit.playSound("gulp");
    else if (result === "no") {
        props.kit.playSound("bonk");
        ask();
    }
}

useMinigameLoop((dt) => {
    if (!game.step(dt)) return true;
    // The score only says whether he smiled: it picks the words a share to
    // the chat uses (`sick_in_bed_shared`).
    props.kit.finish({
        score: smiling.value ? 1 : 0,
        words: words(smiling.value ? "won" : "still_sick"),
    });
    return false;
});

onMounted(() => firstItem?.focus({ preventScroll: true }));
</script>

<template>
    <div class="sick-field" :class="{ 'sick-still': still }">
        <div class="sick-hud" aria-hidden="true">⏱️ {{ secondsLeft }}</div>

        <p class="sick-says" aria-live="polite">{{ said }}</p>

        <div class="sick-stage" aria-hidden="true">
            <div class="sick-bed">
                <span class="sick-headboard" />
                <span class="sick-pillow" />
                <span class="sick-mattress" />
                <div class="sick-patient" :class="{ 'sick-up': smiling }">
                    <span class="sick-body" />
                    <div class="sick-face">
                        <PersonFace
                            :mood="mood"
                            :queasy="0.65 * (1 - better)"
                            :mouth-open="swallowing ? true : null"
                            :mouth-scale="0.7"
                            label=""
                        />
                    </div>
                </div>
                <span class="sick-blanket" />
                <span class="sick-footboard" />
                <span
                    v-if="swallowing"
                    :key="state.sips"
                    class="sick-spoonful"
                    >{{ LOOKS[state.item] }}</span
                >
                <template v-if="smiling">
                    <span
                        v-for="n in 5"
                        :key="n"
                        class="sick-heart"
                        :style="{ '--n': n }"
                        >💛</span
                    >
                </template>
            </div>
        </div>

        <div
            class="sick-progress"
            role="progressbar"
            :aria-label="words('progress')"
            aria-valuemin="0"
            :aria-valuemax="SIPS_TO_SMILE"
            :aria-valuenow="state.sips"
        >
            <span aria-hidden="true">🤒</span>
            <span class="sick-progress-track" aria-hidden="true">
                <span
                    class="sick-progress-fill"
                    :style="{ width: `${better * 100}%` }"
                />
            </span>
            <span aria-hidden="true">😊</span>
        </div>

        <div class="sick-tray" role="group" :aria-label="words('tray')">
            <button
                v-for="(item, i) in TRAY"
                :key="item"
                :ref="
                    (el) => {
                        if (i === 0) firstItem = el;
                    }
                "
                type="button"
                class="sick-item"
                :class="{ 'sick-wanted': wanted(item) }"
                :aria-disabled="state.phase !== 'waiting'"
                @click="feed(item)"
            >
                <span class="sick-item-emoji" aria-hidden="true">{{
                    LOOKS[item]
                }}</span>
                <span class="sick-item-name">{{ words(item) }}</span>
            </button>
        </div>
    </div>
</template>

<style scoped>
.sick-field {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    /* The bedroom's dotted wallpaper. */
    background: radial-gradient(#c7d2fe 12%, transparent 13%) 0 0 / 1.8rem
            1.8rem,
        #eef2ff;
}

.sick-hud {
    position: absolute;
    top: 0.5rem;
    left: 0.75rem;
    font-family: "Spicy Rice", cursive;
    font-size: clamp(1.1rem, 4vmin, 1.5rem);
    color: #312e81;
}

/* Clear of the clock, and of the host's close button on the right. */
.sick-says {
    margin: 2.6rem 4rem 0 1rem;
    min-height: 3em;
    font-size: clamp(0.95rem, 3.4vmin, 1.2rem);
    font-weight: 800;
    line-height: 1.3;
    color: #312e81;
}

.sick-stage {
    flex: 1;
    display: flex;
    align-items: flex-end;
    justify-content: center;
    min-height: 0;
    container-type: size;
}

/* The bed from the side, its head on the left, drawn in ems so it scales
   whole to the room there is. */
.sick-bed {
    position: relative;
    width: 22em;
    height: 15em;
    font-size: min(4.3cqw, 6.4cqh);
}

.sick-bed > span {
    position: absolute;
}

.sick-headboard,
.sick-footboard {
    bottom: 0;
    width: 1em;
    border-radius: 0.5em 0.5em 0 0;
    background: linear-gradient(90deg, #b45309, #92400e);
}

.sick-headboard {
    left: 0;
    height: 9em;
}

.sick-footboard {
    right: 0;
    height: 5.4em;
}

.sick-mattress {
    left: 0.8em;
    right: 0.8em;
    bottom: 1em;
    height: 2.4em;
    border-radius: 0.4em;
    background: linear-gradient(#fff, #cbd5e1);
}

.sick-pillow {
    left: 1em;
    bottom: 3em;
    width: 5.6em;
    height: 2em;
    border-radius: 1em;
    background: linear-gradient(#fff, #e0e7ff);
    box-shadow: inset 0 -0.2em 0.3em rgb(67 56 202 / 0.15);
}

/* He turns about his hips: lying back on the pillow, or sat up. */
.sick-patient {
    position: absolute;
    left: 8em;
    bottom: 3.6em;
    width: 4em;
    height: 10em;
    transform: rotate(-82deg);
    transform-origin: 50% 90%;
    transition: transform 0.9s cubic-bezier(0.3, 1.4, 0.5, 1);
}

.sick-up {
    transform: none;
}

/* His pyjamas. */
.sick-body {
    position: absolute;
    inset: 4.6em 0.2em 0;
    border-radius: 1.6em 1.6em 0.8em 0.8em;
    background: repeating-linear-gradient(
        90deg,
        #93c5fd 0 0.5em,
        #dbeafe 0.5em 1em
    );
}

.sick-face {
    position: absolute;
    left: 50%;
    bottom: 4em;
    display: flex;
    justify-content: center;
    width: 7em;
    height: 7em;
    transform: translateX(-50%);
}

.sick-blanket {
    left: 7em;
    right: 0.9em;
    bottom: 1.8em;
    height: 4em;
    border-radius: 2em 1em 0.4em 0.4em;
    background: radial-gradient(#fde68a 14%, transparent 15%) 0 0 / 1.6em 1.6em,
        linear-gradient(#818cf8, #6366f1);
    box-shadow: inset 0.5em 0 0 #c7d2fe;
}

/* What he's swallowing, tipped up to his mouth. */
.sick-spoonful {
    left: 3.9em;
    bottom: 2.9em;
    font-size: 1.6em;
    line-height: 1;
    animation: sick-feed 1.1s ease-in forwards;
}

@keyframes sick-feed {
    from {
        transform: translate(4em, -2.5em);
    }
    55% {
        transform: rotate(-25deg);
        opacity: 1;
    }
    to {
        transform: rotate(-35deg) scale(0.3);
        opacity: 0;
    }
}

.sick-heart {
    left: calc(var(--n) * 2.6em);
    bottom: 8em;
    font-size: 1.3em;
    line-height: 1;
    animation: sick-float 1.8s calc(var(--n) * 0.18s) ease-out infinite;
}

@keyframes sick-float {
    from {
        transform: scale(0.4);
        opacity: 0;
    }
    35% {
        opacity: 1;
    }
    to {
        transform: translateY(-4em);
        opacity: 0;
    }
}

.sick-progress {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.5rem 1.25rem;
    border-top: 0.3rem solid #a5b4fc;
    background: #c7d2fe;
    font-size: 1.5rem;
    line-height: 1;
}

.sick-progress-track {
    flex: 1;
    height: 1rem;
    overflow: hidden;
    border: 0.15rem solid #312e81;
    border-radius: 999px;
    background: #fff;
}

.sick-progress-fill {
    display: block;
    height: 100%;
    background: linear-gradient(#4ade80, #16a34a);
    transition: width 0.3s ease-out;
}

/* The tray by his bed. */
.sick-tray {
    display: flex;
    justify-content: center;
    gap: 0.4rem;
    padding: 0.5rem 0.5rem 0.8rem;
    background: #c7d2fe;
}

.sick-item {
    display: flex;
    flex: 1;
    min-width: 0;
    max-width: 5.5rem;
    flex-direction: column;
    align-items: center;
    padding: 0.35rem 0.1rem;
    border: 0.15rem solid #a5b4fc;
    border-radius: 0.6rem;
    background: #fff;
    box-shadow: 0 0.2rem 0 #818cf8;
    outline: none;
}

.sick-item:active {
    transform: translateY(0.15rem);
    box-shadow: none;
}

.sick-wanted {
    border-color: #16a34a;
    background: #f0fdf4;
}

.sick-item:focus-visible {
    box-shadow: 0 0 0 3px #312e81;
}

.sick-item[aria-disabled="true"] {
    opacity: 0.6;
}

.sick-item-emoji {
    font-size: clamp(1.6rem, 7vmin, 2.4rem);
    line-height: 1.1;
}

.sick-item-name {
    font-size: clamp(0.65rem, 2.6vmin, 0.85rem);
    font-weight: 700;
    color: #312e81;
}

.sick-still * {
    animation: none !important;
    transition: none !important;
}
</style>
