import { reactive } from "vue";

/** How long a go lasts, in seconds. */
export const ROUND_SECONDS = 60;

/** What's on the bedside tray, in the order it's laid out. */
export const MEDICINE = "medicine";
export const DRINKS = ["water", "juice", "soup", "tea"];
export const TRAY = [MEDICINE, ...DRINKS];

/** He needs this many doses of medicine, each washed down with this many
 * drinks, to feel better. */
const DOSES = 2;
export const DRINKS_PER_DOSE = 3;
export const SIPS_TO_SMILE = DOSES * (1 + DRINKS_PER_DOSE);

/** Seconds he takes to swallow, and sits up smiling before the go ends. */
export const SWALLOW_SECONDS = 1.1;
export const SMILE_SECONDS = 3.5;

/**
 * Sick in Bed, headless: someone lies in bed feeling poorly, and is fed
 * medicine and drinks until he sits up and smiles. He takes a dose of
 * medicine, then DRINKS_PER_DOSE drinks (any of them), then the next dose:
 * `need` says which ("medicine" or "drink"). The wrong one he only turns
 * down; nothing ever makes him worse, so there's no losing. If the go runs
 * out first he's still feeling sick.
 *
 * `feed(item)` says at once what it did ("swallow", or "no" for the one he
 * doesn't need yet, or null while he swallows), so the drawer can sound it
 * in the tap. `step(dt)` runs the clock, and returns true once the go is
 * over, `state.phase` still "smiling" if he got better; tested without a DOM.
 */
export function useSickInBed() {
    const state = reactive({
        need: MEDICINE,
        // What he has swallowed so far, of SIPS_TO_SMILE.
        sips: 0,
        // "waiting" (feed him), "swallowing" or "smiling".
        phase: "waiting",
        // What he's swallowing.
        item: null,
        timeLeft: ROUND_SECONDS,
        finished: false,
    });
    let resting = 0;

    /** Whether `item` is what he'll take next. */
    const needs = (item) => (item === MEDICINE) === (state.need === MEDICINE);

    function feed(item) {
        if (state.finished || state.phase !== "waiting") return null;
        if (!needs(item)) return "no";
        state.item = item;
        state.phase = "swallowing";
        resting = SWALLOW_SECONDS;
        return "swallow";
    }

    function swallowed() {
        state.sips++;
        if (state.sips === SIPS_TO_SMILE) {
            state.phase = "smiling";
            resting = SMILE_SECONDS;
            return;
        }
        state.need =
            state.sips % (1 + DRINKS_PER_DOSE) === 0 ? MEDICINE : "drink";
        state.phase = "waiting";
    }

    function step(dt) {
        if (state.finished) return true;

        if (state.phase !== "waiting") {
            resting -= dt;
            if (resting <= 0) {
                if (state.phase === "smiling") state.finished = true;
                else swallowed();
            }
        }
        // The clock stops once he's better, and lets him finish a mouthful.
        if (state.phase !== "smiling") {
            state.timeLeft = Math.max(0, state.timeLeft - dt);
            if (state.timeLeft === 0 && state.phase === "waiting") {
                state.finished = true;
            }
        }
        return state.finished;
    }

    return { state, step, feed, needs };
}
