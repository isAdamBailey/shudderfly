import { reactive } from "vue";
import { clamp } from "../../composables/useGamesWorld.js";

/** How long a round lasts, in seconds. */
export const ROUND_SECONDS = 90;

/** Cups of a drink it takes to fill the mouth. */
export const CUPS = 3;

/** The buddy's insides: a grid of tiles COLS across and ROWS down, and the
 * way the water goes through them, in order, from the mouth (in at the
 * top) to the bladder. Each names the sides it joins (n, e, s, w), the
 * way the water comes in first; a `part` is fixed, and the rest are pipes
 * you turn. The water turns yellow in the filter. */
export const COLS = 3;
export const ROWS = 5;
export const ROUTE = [
    { row: 0, col: 1, joins: ["n", "s"] },
    { row: 1, col: 1, joins: ["n", "e"], part: "tummy" },
    { row: 1, col: 2, joins: ["w", "s"] },
    { row: 2, col: 2, joins: ["n", "s"] },
    { row: 3, col: 2, joins: ["n", "w"], part: "filter" },
    { row: 3, col: 1, joins: ["e", "w"] },
    { row: 3, col: 0, joins: ["e", "s"] },
    { row: 4, col: 0, joins: ["n", "e"] },
    { row: 4, col: 1, joins: ["w"], part: "bladder" },
];

/** How many tiles of ROUTE soda pop runs down before it comes back up: as
 * far as the tummy. */
export const SODA_TILES = ROUTE.findIndex((tile) => tile.part === "tummy") + 1;

/** Where along ROUTE the water turns yellow. */
export const FILTER_AT = ROUTE.findIndex((tile) => tile.part === "filter");

/** Seconds the water takes to run the whole route. */
export const FLOW_SECONDS = 3;

/** Seconds the tap pours for, and how often a drop lands. */
export const POUR_SECONDS = 6;
export const DROP_SECONDS = 0.1;

/** Seconds soda pop fizzes in the tummy (time to aim), and then shoots back
 * up out of the mouth for. Reflux is quicker than fixing the pipes, but
 * shorter, and it sways too far to stay in the urinal by itself. */
export const FIZZ_SECONDS = 2.5;
export const REFLUX_SECONDS = 3;
export const REFLUX_SWAY = 0.28;

/** The aim, 0 (low) to 1 (high): the urinal's bowl is TARGET ± REACH, and
 * the buddy sways the stream by up to SWAY every SWAY_SECONDS. Steering
 * moves it AIM_SPEED a second. */
export const TARGET = 0.5;
export const REACH = 0.17;
export const SWAY = 0.15;
export const SWAY_SECONDS = 2.2;
export const AIM_SPEED = 0.9;

/** What the buddy can drink, and the stream it makes: water pee, and soda
 * pop reflux. The phase it runs in, for how long, and how far it sways. */
const STREAMS = {
    water: { phase: "pour", seconds: POUR_SECONDS, sway: SWAY },
    soda: { phase: "reflux", seconds: REFLUX_SECONDS, sway: REFLUX_SWAY },
};
export const DRINKS = Object.keys(STREAMS);

/** Whether a stream landing at `landing` goes in the urinal. */
export const inBowl = (landing) => Math.abs(landing - TARGET) <= REACH;

/** Whether `phase` has a stream landing: pee, or reflux. */
export const isPouring = (phase) =>
    Object.values(STREAMS).some((stream) => stream.phase === phase);

/** Whether `phase` has something to aim: a stream, or one about to be. */
export const isAiming = (phase) =>
    phase === "full" || phase === "fizz" || isPouring(phase);

/** A pour is great once at least this share of its drops went in. */
export const GREAT_SHARE = 0.5;

/** Fix the pipes within this many seconds for FAST_BONUS points. */
export const FAST_SECONDS = 10;
export const FAST_BONUS = 5;

/** Seconds of rest after a pour, before the buddy is thirsty again. */
export const DONE_SECONDS = 2.5;

const SIDES = ["n", "e", "s", "w"];

/** `joins` turned a quarter clockwise `turns` times. */
export function turned(joins, turns) {
    return joins.map((side) => SIDES[(SIDES.indexOf(side) + turns) % 4]);
}

/** Whether a pipe turned `turns` joins the sides its route needs. */
export function fits(tile, turns) {
    const now = turned(tile.joins, turns);
    return (
        now.length === tile.joins.length &&
        tile.joins.every((side) => now.includes(side))
    );
}

/**
 * Drinks in the Stomach, headless: Tummy Buddy by the Butt's urinal
 * drinks (`drink(kind)`, CUPS times, all of the first one's kind). Water
 * has to get through its pipes: turn each pipe (`turn(index)`, an index into ROUTE) until every
 * one joins up. The water runs down, turning yellow in the filter, and
 * fills the bladder. Open the tap (`open()`) and it pours for
 * POUR_SECONDS: steer it (`steer(-1 | 0 | 1)`, or `aimAt(0..1)`) to keep
 * it in the urinal while the buddy sways. Every drop in is a point, and a
 * quick fix of the pipes FAST_BONUS more. Soda pop needs no pipes fixed: it
 * fizzes in the tummy for FIZZ_SECONDS, then comes back up out of the mouth
 * for REFLUX_SECONDS, aimed and scored the same way. Then it's thirsty
 * again, with its pipes jumbled anew, until ROUND_SECONDS are up.
 *
 * `phase` is "drink", "pipes", "flow", "full" (waiting on the tap),
 * "pour" or "done"; with soda pop it goes "drink", "fizz", "reflux",
 * "done". Each action says what it did, or null when it did
 * nothing, so the drawer can sound it in the tap. `step(dt)` runs the
 * clock and returns true once the round is over; tested without a DOM.
 *
 * Options: `random` (0..1, Math.random by default) jumbles the pipes.
 */
export function useWaterInTheStomach({ random = Math.random } = {}) {
    const state = reactive({
        phase: "drink",
        // What it's drinking, one of DRINKS; null until the first cup.
        kind: null,
        cups: 0,
        // Each ROUTE tile's quarter turns (a part's stay 0).
        turns: ROUTE.map(() => 0),
        // How far the water has got along ROUTE, 0..ROUTE.length.
        flow: 0,
        aim: TARGET,
        // Where the stream lands: the aim, swayed.
        landing: TARGET,
        // How much is left (in the bladder, or the tummy) as it pours, 1..0.
        pourLeft: 1,
        // Drops that missed, all round (the puddle).
        misses: 0,
        // What the last miss was of (the puddle's colour).
        spilled: null,
        // This pour's drops in, whether the pipes were fixed fast, and
        // whether it was a great pour (set once it's done).
        poured: 0,
        fast: false,
        great: false,
        score: 0,
        timeLeft: ROUND_SECONDS,
        finished: false,
    });
    let clock = 0;
    let steering = 0;
    let pipesFor = 0;
    let pouring = 0;
    let dropIn = 0;
    let resting = 0;

    /** Turns every pipe wrong, and leaves the parts be. */
    function jumble() {
        state.turns = ROUTE.map((tile) => {
            if (tile.part) return 0;
            const wrong = [1, 2, 3].filter((turns) => !fits(tile, turns));
            return wrong[Math.floor(random() * wrong.length)];
        });
    }
    jumble();

    const solved = () =>
        ROUTE.every((tile, i) => tile.part || fits(tile, state.turns[i]));

    /** A cup of `kind` drunk: "gulp", "full" (the last one) or null. */
    function drink(kind = "water") {
        if (state.finished || state.phase !== "drink") return null;
        // One drink at a time: no mixing.
        if (state.kind && state.kind !== kind) return null;
        state.kind = kind;
        state.cups++;
        if (state.cups < CUPS) return "gulp";
        if (kind === "soda") {
            // The fizz pushes the way down to the tummy open.
            for (let i = 0; i < SODA_TILES; i++) state.turns[i] = 0;
            state.fast = false;
            state.phase = "fizz";
            return "full";
        }
        state.phase = "pipes";
        pipesFor = 0;
        return "full";
    }

    /** Turns ROUTE pipe `index`: "turn", "fixed" (all joined) or null. */
    function turn(index) {
        const tile = ROUTE[index];
        if (state.finished || state.phase !== "pipes" || !tile || tile.part)
            return null;
        state.turns[index] = (state.turns[index] + 1) % 4;
        if (!solved()) return "turn";
        state.fast = pipesFor <= FAST_SECONDS;
        state.phase = "flow";
        return "fixed";
    }

    /** Opens the tap: "pour" or null. */
    function open() {
        if (state.finished || state.phase !== "full") return null;
        startPouring("pour");
        return "pour";
    }

    function startPouring(phase) {
        state.phase = phase;
        state.poured = 0;
        state.pourLeft = 1;
        pouring = 0;
        dropIn = 0;
    }

    function steer(direction) {
        steering = Math.sign(direction);
    }

    function aimAt(aim) {
        state.aim = clamp(aim, 0, 1);
    }

    function swayed() {
        const sway =
            STREAMS[state.kind].sway *
            Math.sin((2 * Math.PI * clock) / SWAY_SECONDS);
        return clamp(state.aim + sway, 0, 1);
    }

    function refill() {
        // A steer held as the last pour ended never let go: don't drift.
        steering = 0;
        state.phase = "drink";
        state.kind = null;
        state.cups = 0;
        state.flow = 0;
        jumble();
    }

    /** Runs the clock; true once the round is over. Says nothing of drops:
     * read `poured` and `misses`. */
    function step(dt) {
        if (state.finished) return true;
        clock += dt;
        state.timeLeft = Math.max(0, state.timeLeft - dt);

        if (state.phase === "pipes") pipesFor += dt;
        if (state.phase === "flow") {
            state.flow = Math.min(
                ROUTE.length,
                state.flow + (ROUTE.length * dt) / FLOW_SECONDS
            );
            if (state.flow === ROUTE.length) state.phase = "full";
        }
        if (state.phase === "fizz") {
            state.flow = Math.min(
                SODA_TILES,
                state.flow + (SODA_TILES * dt) / FIZZ_SECONDS
            );
            if (state.flow === SODA_TILES) startPouring("reflux");
        }
        if (isAiming(state.phase)) {
            state.aim = clamp(state.aim + steering * AIM_SPEED * dt, 0, 1);
            state.landing = swayed();
        }
        if (isPouring(state.phase)) {
            const { seconds } = STREAMS[state.kind];
            pouring += dt;
            state.pourLeft = Math.max(0, 1 - pouring / seconds);
            if (state.phase === "reflux") {
                state.flow = SODA_TILES * state.pourLeft;
            }
            dropIn += dt;
            while (dropIn >= DROP_SECONDS) {
                dropIn -= DROP_SECONDS;
                if (inBowl(state.landing)) {
                    state.poured++;
                    state.score++;
                } else {
                    state.misses++;
                    state.spilled = state.kind;
                }
            }
            if (pouring >= seconds) {
                if (state.fast) state.score += FAST_BONUS;
                state.great =
                    state.poured >= (seconds / DROP_SECONDS) * GREAT_SHARE;
                state.phase = "done";
                resting = DONE_SECONDS;
            }
        } else if (state.phase === "done") {
            resting -= dt;
            if (resting <= 0) refill();
        }

        if (state.timeLeft === 0) {
            state.finished = true;
            return true;
        }
        return false;
    }

    return { state, step, drink, turn, open, steer, aimAt };
}
