import { describe, expect, it } from "vitest";
import {
    DRINKS,
    DRINKS_PER_DOSE,
    MEDICINE,
    ROUND_SECONDS,
    SIPS_TO_SMILE,
    SMILE_SECONDS,
    SWALLOW_SECONDS,
    useSickInBed,
} from "./useSickInBed.js";

const swallow = (game, item) => {
    expect(game.feed(item)).toBe("swallow");
    game.step(SWALLOW_SECONDS + 0.01);
};
const needed = (game) => (game.state.need === MEDICINE ? MEDICINE : DRINKS[0]);

describe("useSickInBed", () => {
    it("wants medicine first, then drinks, then medicine again", () => {
        const game = useSickInBed();
        expect(game.state.need).toBe(MEDICINE);
        swallow(game, MEDICINE);
        for (let i = 0; i < DRINKS_PER_DOSE; i++) {
            expect(game.state.need).toBe("drink");
            swallow(game, DRINKS[i]);
        }
        expect(game.state.need).toBe(MEDICINE);
    });

    it("turns down what he doesn't need, and is no worse for it", () => {
        const game = useSickInBed();
        expect(game.feed("water")).toBe("no");
        swallow(game, MEDICINE);
        expect(game.feed(MEDICINE)).toBe("no");
        expect(game.state.sips).toBe(1);
        expect(game.state.phase).toBe("waiting");
    });

    it("takes nothing more while he swallows", () => {
        const game = useSickInBed();
        game.feed(MEDICINE);
        expect(game.feed("water")).toBeNull();
    });

    it("smiles once he's had enough, then the go ends", () => {
        const game = useSickInBed();
        for (let i = 0; i < SIPS_TO_SMILE; i++) swallow(game, needed(game));
        expect(game.state.phase).toBe("smiling");
        // The clock no longer matters.
        const { timeLeft } = game.state;
        expect(game.step(SMILE_SECONDS / 2)).toBe(false);
        expect(game.state.timeLeft).toBe(timeLeft);
        expect(game.step(SMILE_SECONDS)).toBe(true);
        expect(game.state.phase).toBe("smiling");
    });

    it("is still sick if the go runs out, but finishes his mouthful", () => {
        const game = useSickInBed();
        game.step(ROUND_SECONDS - 0.5);
        game.feed(MEDICINE);
        expect(game.step(0.6)).toBe(false);
        expect(game.step(SWALLOW_SECONDS)).toBe(true);
        expect(game.state.sips).toBe(1);
        expect(game.state.phase).toBe("waiting");
        expect(game.feed("water")).toBeNull();
    });
});
