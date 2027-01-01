import { isAvatar } from "@/constants/avatars.js";
import { own } from "@/utils/object";

export const BUTT = "🍑";
export const COCKROACH = "🪳";
export const TOILET = "🚽";
export const PIZZA = "🍕";
export const SPROUT = "🥬";

// The Butt's skin: his figure (buttDraw.js) and his house's cheeks
// (streetGeometry.js buttHouse()).
export const BUTT_COLORS = {
    highlight: "#ffe7d2",
    shade: "#a85a38",
    near: "#f2b184",
    far: "#d98458",
    leg: "#e09668",
    foot: "#c46b4e",
    cleft: "#7a3a2c",
};

// Guster's palette (issue #164), sampled from his photo and brightened: a
// yellow-green, chartreuse-olive, not a grass green. Anything of his
// coloured green takes it from here: his house and door, his figure's body,
// eyes and teeth (gusterDraw.js), and his games.
export const GUSTER_COLORS = {
    body: "#b3ad2a",
    mid: "#958c22",
    shade: "#6e6614",
    base: "#555019",
    highlight: "#e3eb9c",
    eyeWhite: "#f4f6f1",
    pupil: "#1e2230",
    teeth: "#eef0eb",
};

/** GUSTER_COLORS as CSS custom properties, for a component to bind on its
 * root and its stylesheet to read, so his games take their greens from the
 * one palette: `--guster-eye-white` is the colour, and `--guster-eye-white-rgb`
 * its channels, for a see-through one (`rgb(var(--guster-base-rgb) / 0.8)`;
 * older iOS Safari has no color-mix()). */
export const GUSTER_CSS_VARS = Object.freeze(
    Object.fromEntries(
        Object.entries(GUSTER_COLORS).flatMap(([name, color]) => {
            const prop = `--guster-${name.replace(
                /[A-Z]/g,
                (c) => `-${c.toLowerCase()}`
            )}`;
            const rgb = [1, 3, 5]
                .map((at) => parseInt(color.slice(at, at + 2), 16))
                .join(" ");
            return [
                [prop, color],
                [`${prop}-rgb`, rgb],
            ];
        })
    )
);

// The six fart-makers, shared by Toot Foods and the Games World roadside.
// pitch = playbackRate for the toot (bigger food = lower).
export const TOOT_FOODS = [
    { type: "blueberries", emoji: "🫐", pitch: 1.4 },
    { type: "grapes", emoji: "🍇", pitch: 1.22 },
    { type: "strawberry", emoji: "🍓", pitch: 1.1 },
    { type: "taco", emoji: "🌮", pitch: 1.0 },
    { type: "apple", emoji: "🍎", pitch: 0.92 },
    { type: "sprout", emoji: SPROUT, pitch: 0.78 },
];

// Every move a cast member can make. Components/Games/Cast/castMoveData.js
// defines each one, one-to-one (a test holds the two together), and both
// drawers play that data: CastMember as CSS, castMesh in WebGL. So a move is
// drawn the same on every character that has it, in the DOM and in 3D.
export const CAST_MOVES = [
    "idle",
    "excited",
    "hop",
    "walk",
    "wiggle",
    "toot",
    "thrown",
    "eat",
    "bounce",
    "flush",
    "gulp",
    "scuttle",
    "hiss",
    "wobble",
    "chomp",
];

// A Toot Food's tootPitch is the pitch the Butt toots at after eating it.
const FOOD_MOVES = ["idle", "hop", "excited"];

/**
 * The cast registry, keyed by id: who the world can show and how. Scene data
 * refers to cast members by these ids (mirrored in App\Support\GamesWorld::CAST),
 * and the cast kit draws them: CastMember.vue in the DOM, castMesh.js in
 * WebGL (issue #130).
 *
 * - emoji: the glyph, the same one the games use. Absent for `face`, which is
 *   drawn by PersonFace instead, and for a `figure`.
 * - figure: drawn as a solid figure by the cast kit, with no emoji to fall
 *   back to: "guster" (Components/Games/Cast/gusterDraw.js). The same name
 *   CastIcon draws for a game's or a particle's `figure`.
 * - nameKey: translation key for the character's name.
 * - moves: the CAST_MOVES this character does.
 * - travel: the one of them it gets about by. Only the characters someone can
 *   be in the Games World (avatars.js) have one.
 * - tootPitch: playbackRate for its toot (bigger = lower); absent if it
 *   doesn't toot.
 * - greet: a one-shot from its moves, played when the Butt comes up to it.
 *
 * The Toot Foods are generated from TOOT_FOODS, so the sprout the Butt eats
 * and the sprout Sprout Pox flings are one character.
 */
export const CAST = {
    butt: {
        emoji: BUTT,
        nameKey: "games.cast.butt",
        moves: ["idle", "walk", "wiggle", "toot", "thrown", "eat"],
        travel: "walk",
        tootPitch: 1,
    },
    guster: {
        figure: "guster",
        nameKey: "games.cast.guster",
        moves: ["idle", "bounce", "wiggle", "toot"],
        // No legs: he bounces along.
        travel: "bounce",
        tootPitch: 0.85,
    },
    toilet: {
        emoji: TOILET,
        nameKey: "games.cast.toilet",
        moves: ["idle", "flush", "gulp"],
        greet: "flush",
    },
    cockroach: {
        emoji: COCKROACH,
        nameKey: "games.cast.cockroach",
        moves: ["idle", "scuttle", "hiss", "toot"],
        tootPitch: 1.5,
        // Moves that make a sound wherever this character plays them.
        sounds: { hiss: "hiss" },
    },
    pizza: {
        emoji: PIZZA,
        nameKey: "games.cast.pizza",
        moves: ["idle", "wobble"],
    },
    face: {
        nameKey: "games.cast.face",
        moves: ["idle", "chomp"],
    },
    ...Object.fromEntries(
        TOOT_FOODS.map((food) => [
            food.type,
            {
                emoji: food.emoji,
                nameKey: `games.cast.${food.type}`,
                moves: FOOD_MOVES,
                tootPitch: food.pitch,
            },
        ])
    ),
};

/** Who someone is in the Games World, as a CAST id, by the avatar they picked
 * (issue #252): the Butt with none, or one nobody can pick any more.
 * For you and for everyone else there. */
export function avatarCast(avatar) {
    return isAvatar(avatar) ? avatar : "butt";
}

/** The move someone who is `cast` (avatarCast()) makes while `moving`: their
 * way about, or null standing still. */
export function travelMove(cast, moving) {
    return moving ? CAST[cast].travel : null;
}

/** Whether cast member `id` is drawn in the DOM even in the WebGL world: one
 * with neither an emoji nor a figure (the Face, drawn by PersonFace).
 * castMesh gives it only an anchor, and a scene lays CastMember over that. */
export function castInDom(id) {
    const member = own(CAST, id);
    return !!member && !member.emoji && !member.figure;
}
