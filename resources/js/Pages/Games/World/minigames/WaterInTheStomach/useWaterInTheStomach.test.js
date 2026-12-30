import { describe, expect, it } from "vitest";
import {
    CUPS,
    DONE_SECONDS,
    FAST_BONUS,
    FAST_SECONDS,
    FILTER_AT,
    FIZZ_SECONDS,
    FLOW_SECONDS,
    POUR_SECONDS,
    REACH,
    REFLUX_SECONDS,
    REFLUX_SWAY,
    ROUND_SECONDS,
    ROUTE,
    SWAY,
    TARGET,
    fits,
    turned,
    useWaterInTheStomach,
} from "./useWaterInTheStomach.js";

const run = (game, seconds, dt = 1 / 60) => {
    for (let t = 0; t < seconds; t += dt) game.step(dt);
};

// Drinks up and turns every pipe till it fits.
function fixUp(game) {
    for (let cup = 0; cup < CUPS; cup++) game.drink();
    ROUTE.forEach((tile, i) => {
        for (let turn = 0; turn < 4; turn++) {
            if (tile.part || fits(tile, game.state.turns[i])) break;
            game.turn(i);
        }
    });
}

describe("the route", () => {
    it("joins up from the mouth to the bladder, through the filter", () => {
        const opposite = { n: "s", s: "n", e: "w", w: "e" };
        const step = { n: [-1, 0], s: [1, 0], e: [0, 1], w: [0, -1] };
        expect(ROUTE[0].joins).toContain("n");
        expect(ROUTE.at(-1).part).toBe("bladder");
        expect(ROUTE[FILTER_AT].part).toBe("filter");
        for (let i = 0; i < ROUTE.length - 1; i++) {
            const here = ROUTE[i];
            const next = ROUTE[i + 1];
            const side = here.joins.find(
                (s) =>
                    here.row + step[s][0] === next.row &&
                    here.col + step[s][1] === next.col
            );
            expect(side).toBeDefined();
            // Each tile names the way the water comes in first.
            expect(next.joins[0]).toBe(opposite[side]);
        }
    });

    it("turns pipes a quarter clockwise, a straight fitting either way up", () => {
        expect(turned(["n", "e"], 1)).toEqual(["e", "s"]);
        expect(fits({ joins: ["n", "s"] }, 2)).toBe(true);
        expect(fits({ joins: ["n", "e"] }, 2)).toBe(false);
    });
});

describe("useWaterInTheStomach", () => {
    it("starts thirsty, with every pipe turned wrong", () => {
        const { state } = useWaterInTheStomach({ random: () => 0.99 });
        expect(state.phase).toBe("drink");
        ROUTE.forEach((tile, i) => {
            if (!tile.part) expect(fits(tile, state.turns[i])).toBe(false);
        });
    });

    it("drinks CUPS cups before the pipes, which only turn then", () => {
        const game = useWaterInTheStomach();
        expect(game.turn(0)).toBeNull();
        for (let cup = 1; cup < CUPS; cup++) expect(game.drink()).toBe("gulp");
        expect(game.drink()).toBe("full");
        expect(game.state.phase).toBe("pipes");
        expect(game.drink()).toBeNull();
        // A part doesn't turn.
        expect(game.turn(FILTER_AT)).toBeNull();
    });

    it("lets the water run once every pipe joins, and fills the bladder", () => {
        const game = useWaterInTheStomach();
        fixUp(game);
        expect(game.state.phase).toBe("flow");
        expect(game.open()).toBeNull();
        run(game, FLOW_SECONDS + 0.1);
        expect(game.state.flow).toBe(ROUTE.length);
        expect(game.state.phase).toBe("full");
    });

    it("scores the drops that land in the urinal, and a quick fix's bonus", () => {
        const game = useWaterInTheStomach();
        fixUp(game);
        run(game, FLOW_SECONDS + 0.1);
        expect(game.open()).toBe("pour");
        // Aimed dead on, the sway never takes it out of the bowl.
        expect(SWAY).toBeLessThan(REACH);
        run(game, POUR_SECONDS + 0.05);

        const { state } = game;
        expect(state.phase).toBe("done");
        // The bladder emptied as it poured.
        expect(state.pourLeft).toBe(0);
        expect(state.misses).toBe(0);
        expect(state.poured).toBeGreaterThanOrEqual(POUR_SECONDS / 0.1 - 1);
        expect(state.score).toBe(state.poured + FAST_BONUS);
    });

    it("misses aimed at the floor, and gives no bonus for slow pipes", () => {
        const game = useWaterInTheStomach();
        for (let cup = 0; cup < CUPS; cup++) game.drink();
        run(game, FAST_SECONDS + 1);
        fixUp(game);
        run(game, FLOW_SECONDS + 0.1);
        game.aimAt(0);
        game.open();
        run(game, POUR_SECONDS + 0.05);
        expect(game.state.poured).toBe(0);
        expect(game.state.misses).toBeGreaterThan(0);
        expect(game.state.score).toBe(0);
    });

    it("brings soda pop back up from the tummy, with no pipes to fix", () => {
        const game = useWaterInTheStomach();
        const { state } = game;
        for (let cup = 1; cup < CUPS; cup++)
            expect(game.drink("soda")).toBe("gulp");
        // No mixing drinks.
        expect(game.drink("water")).toBeNull();
        expect(game.drink("soda")).toBe("full");
        expect(state.phase).toBe("fizz");
        expect(game.turn(0)).toBeNull();
        // The way to the tummy is open.
        expect(fits(ROUTE[0], state.turns[0])).toBe(true);

        run(game, FIZZ_SECONDS + 0.1);
        expect(state.phase).toBe("reflux");
        // It got as far as the tummy, and no pee is made of it.
        expect(state.flow).toBeLessThanOrEqual(2);
        expect(game.open()).toBeNull();

        // Left alone, it sways out of the bowl and back.
        expect(REFLUX_SWAY).toBeGreaterThan(REACH);
        run(game, REFLUX_SECONDS);
        expect(state.phase).toBe("done");
        expect(state.flow).toBe(0);
        expect(state.poured).toBeGreaterThan(0);
        expect(state.misses).toBeGreaterThan(0);
        expect(state.spilled).toBe("soda");
        expect(state.score).toBe(state.poured);
    });

    it("gives no fast pipes bonus to soda pop after a fast water", () => {
        const game = useWaterInTheStomach();
        fixUp(game);
        run(game, FLOW_SECONDS + 0.1);
        game.open();
        run(game, POUR_SECONDS + DONE_SECONDS + 0.1);
        const before = game.state.score;
        expect(game.state.kind).toBeNull();
        for (let cup = 0; cup < CUPS; cup++) game.drink("soda");
        run(game, FIZZ_SECONDS + REFLUX_SECONDS + 0.1);
        expect(game.state.fast).toBe(false);
        expect(game.state.score).toBe(before + game.state.poured);
    });

    it("steers the aim, and is thirsty again after a pour", () => {
        const game = useWaterInTheStomach();
        fixUp(game);
        run(game, FLOW_SECONDS + 0.1);
        game.steer(1);
        run(game, 0.5);
        game.steer(0);
        expect(game.state.aim).toBeGreaterThan(TARGET);
        game.open();
        run(game, POUR_SECONDS + DONE_SECONDS + 0.1);
        expect(game.state.phase).toBe("drink");
        expect(game.state.cups).toBe(0);
    });

    it("lets go of a steer held as the pour ends", () => {
        const game = useWaterInTheStomach();
        fixUp(game);
        run(game, FLOW_SECONDS + 0.1);
        game.open();
        game.steer(1);
        run(game, POUR_SECONDS + DONE_SECONDS + 0.1);
        // Thirsty again, the hold never let go; next time it's full, the
        // aim stays put.
        fixUp(game);
        run(game, FLOW_SECONDS + 0.1);
        const aim = game.state.aim;
        run(game, 0.5);
        expect(game.state.aim).toBe(aim);
    });

    it("finishes after ROUND_SECONDS", () => {
        const game = useWaterInTheStomach();
        run(game, ROUND_SECONDS - 1);
        expect(game.state.finished).toBe(false);
        run(game, 1.1);
        expect(game.state.finished).toBe(true);
        expect(game.step(0.1)).toBe(true);
        expect(game.drink()).toBeNull();
    });
});
