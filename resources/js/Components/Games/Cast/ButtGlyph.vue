<script>
import { BUTT_FRAME, BUTT_SHAPES } from "./buttDraw.js";

const VIEW_BOX = `${BUTT_FRAME.minX} ${BUTT_FRAME.minY} ${BUTT_FRAME.width} ${BUTT_FRAME.height}`;
const FLIP = `translate(0 ${BUTT_FRAME.minY + BUTT_FRAME.maxY}) scale(1 -1)`;
const ASPECT = BUTT_FRAME.width / BUTT_FRAME.height;

let glyphs = 0;
</script>

<script setup>
import { computed } from "vue";
import { nestedBox } from "./figureView.js";

// The Butt drawn inline, one em tall, as GusterGlyph draws Guster.
// Decorative. CastMember draws him with this too, passing each pose.
const props = defineProps({
    /** buttShapes() of the pose to draw: standing still by default. */
    shapes: { type: Array, default: () => BUTT_SHAPES },
    /** Inside another SVG: his height in its units, centred on (x, y). */
    size: { type: Number, default: null },
    x: { type: Number, default: 0 },
    y: { type: Number, default: 0 },
});

// Inline he is sized in em by his stylesheet; nested, by attributes.
const box = computed(() =>
    props.size === null
        ? { class: "butt-inline", style: { width: `${ASPECT}em` } }
        : nestedBox(props, ASPECT)
);

// His shading gradients need ids of their own on the page.
const id = `butt-${++glyphs}`;
</script>

<template>
    <svg class="butt-glyph" v-bind="box" :viewBox="VIEW_BOX" aria-hidden="true">
        <defs>
            <template v-for="(shape, index) in shapes" :key="`${id}-${index}`">
                <radialGradient
                    v-if="shape.r || shape.rx"
                    :id="`${id}-${index}`"
                    gradientUnits="userSpaceOnUse"
                    :cx="shape.lightX"
                    :cy="shape.lightY"
                    :r="shape.r || shape.rx"
                >
                    <stop offset="0%" :stop-color="shape.highlight" />
                    <stop offset="42%" :stop-color="shape.color" />
                    <stop offset="100%" :stop-color="shape.shade" />
                </radialGradient>
            </template>
        </defs>
        <g :transform="FLIP">
            <template v-for="(shape, index) in shapes" :key="index">
                <ellipse
                    v-if="shape.type === 'foot'"
                    class="butt-foot"
                    :cx="shape.x"
                    :cy="shape.y"
                    :rx="shape.rx"
                    :ry="shape.ry"
                    :fill="`url(#${id}-${index})`"
                />
                <ellipse
                    v-else-if="shape.type === 'cheek'"
                    class="butt-cheek"
                    :cx="shape.x"
                    :cy="shape.y"
                    :rx="shape.rx"
                    :ry="shape.ry"
                    :fill="`url(#${id}-${index})`"
                />
                <line
                    v-else
                    :class="shape.type === 'leg' ? 'butt-leg' : 'butt-cleft'"
                    :x1="shape.x1"
                    :y1="shape.y1"
                    :x2="shape.x2"
                    :y2="shape.y2"
                    :stroke="shape.color"
                    :stroke-width="shape.width"
                    stroke-linecap="round"
                />
            </template>
        </g>
    </svg>
</template>

<style scoped>
.butt-glyph {
    overflow: visible;
}

.butt-inline {
    display: inline-block;
    height: 1em;
    vertical-align: -0.1em;
}
</style>
