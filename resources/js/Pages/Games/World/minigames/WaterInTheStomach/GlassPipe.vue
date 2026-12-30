<script setup>
import { computed } from "vue";

// One tile's run of glass pipe in Drinks in the Stomach, drawn into its
// tile's 100 × 100 box (a <g>, for the tile's own <svg>): a glass tube
// with metal couplings where it meets the next tile, bent round in a curve
// at a corner. The tube turns with the pipe (`turns`); the water inside
// doesn't, as it only runs once every pipe fits, so it's drawn along
// `joins` (the way in first, as ROUTE gives them), filling `fill` (0..1)
// of the way and, while `flowing`, with ripples running along it.
const props = defineProps({
    joins: { type: Array, required: true },
    turns: { type: Number, default: 0 },
    fill: { type: Number, default: 0 },
    color: { type: String, default: "#38bdf8" },
    flowing: { type: Boolean, default: false },
    fits: { type: Boolean, default: false },
});

/** Each side's middle, and its coupling. */
const ENDS = { n: [50, 0], e: [100, 50], s: [50, 100], w: [0, 50] };
const COUPLINGS = {
    n: { x: 28, y: 0, width: 44, height: 8 },
    s: { x: 28, y: 92, width: 44, height: 8 },
    e: { x: 92, y: 28, width: 8, height: 44 },
    w: { x: 0, y: 28, width: 8, height: 44 },
};
const OPPOSITE = { n: "s", s: "n", e: "w", w: "e" };

/** The pipe's line from side `a` to side `b` (to the middle with no `b`):
 * straight across, or a curve round a corner. */
function run(a, b) {
    const [ax, ay] = ENDS[a];
    if (!b) return `M${ax} ${ay} L50 50`;
    const [bx, by] = ENDS[b];
    return OPPOSITE[a] === b
        ? `M${ax} ${ay} L${bx} ${by}`
        : `M${ax} ${ay} Q50 50 ${bx} ${by}`;
}

// The tube, and the water's way through it: in by joins[0].
const tube = computed(() => run(props.joins[0], props.joins[1]));
</script>

<template>
    <g class="glass-pipe" :class="{ 'glass-pipe-fits': fits }">
        <g
            class="glass-pipe-turn"
            :style="{ transform: `rotate(${turns * 90}deg)` }"
        >
            <path :d="tube" class="glass-pipe-rim" />
            <path :d="tube" class="glass-pipe-glass" />
            <path :d="tube" class="glass-pipe-shine" />
            <rect
                v-for="side in joins"
                :key="side"
                v-bind="COUPLINGS[side]"
                rx="2"
                class="glass-pipe-coupling"
            />
        </g>
        <template v-if="fill > 0">
            <path
                :d="tube"
                pathLength="100"
                class="glass-pipe-water"
                :style="{
                    stroke: color,
                    strokeDasharray: `${fill * 100} 200`,
                }"
            />
            <path
                v-if="flowing"
                :d="tube"
                pathLength="100"
                class="glass-pipe-ripples"
                :style="{ strokeDasharray: `5 9`, opacity: fill }"
            />
        </template>
    </g>
</template>

<style scoped>
.glass-pipe-turn {
    transform-origin: 50px 50px;
    transition: transform 0.2s ease-out;
}

.glass-pipe path {
    fill: none;
}

.glass-pipe-rim {
    stroke: #64748b;
    stroke-width: 34;
    opacity: 0.6;
}

.glass-pipe-glass {
    stroke: #e0f2fe;
    stroke-width: 28;
    opacity: 0.9;
}

/* A streak of light down the glass, under the water. */
.glass-pipe-shine {
    stroke: #fff;
    stroke-width: 4;
    opacity: 0.9;
}

.glass-pipe-coupling {
    fill: #94a3b8;
    stroke: #475569;
    stroke-width: 1.5;
}

.glass-pipe-fits .glass-pipe-coupling {
    fill: #4ade80;
    stroke: #15803d;
}

.glass-pipe-water {
    stroke-width: 20;
    stroke-linecap: butt;
    transition: stroke 0.4s;
}

/* Ripples riding along the water the way it runs. */
.glass-pipe-ripples {
    stroke: #fff;
    stroke-width: 6;
    stroke-linecap: round;
    mix-blend-mode: soft-light;
    animation: glass-pipe-run 0.5s linear infinite;
}

@keyframes glass-pipe-run {
    to {
        stroke-dashoffset: -14;
    }
}

@media (prefers-reduced-motion: reduce) {
    .glass-pipe-ripples {
        animation: none;
    }
}
</style>
