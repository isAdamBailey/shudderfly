import { mount } from "@vue/test-utils";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { nextTick } from "vue";
import {
    frame,
    installFrames,
    makeKit,
    restoreFrames,
    run,
} from "../../testing/minigameHarness.js";
import WaterInTheStomach from "./WaterInTheStomach.vue";
import {
    CUPS,
    FIZZ_SECONDS,
    FLOW_SECONDS,
    POUR_SECONDS,
    REFLUX_SECONDS,
    ROUND_SECONDS,
    ROUTE,
    fits,
} from "./useWaterInTheStomach.js";

const KEY = "games.world.minigames.water_in_the_stomach";
let wrapper;

function mountGame(kit = makeKit()) {
    wrapper = mount(WaterInTheStomach, {
        props: { kit },
        attachTo: document.body,
    });
    return { kit, wrapper };
}

const state = () => wrapper.vm.$.setupState.state;

async function drinkUp() {
    for (let cup = 0; cup < CUPS; cup++) {
        await wrapper.get(".wis-cup").trigger("click");
    }
    await nextTick();
}

async function fixPipes() {
    for (const [i, tile] of ROUTE.entries()) {
        if (tile.part) continue;
        // Never more than three turns to fit.
        for (let turn = 0; turn < 4 && !fits(tile, state().turns[i]); turn++) {
            await wrapper.get(`.wis-pipe[data-route="${i}"]`).trigger("click");
        }
    }
    await nextTick();
}

beforeEach(() => {
    installFrames();
    // The harness's restoreFrames() undoes the setup file's mock, so each
    // test gets its own.
    vi.stubGlobal(
        "ResizeObserver",
        class {
            observe() {}
            disconnect() {}
        }
    );
    vi.spyOn(Math, "random").mockReturnValue(0);
});

afterEach(() => {
    wrapper?.unmount();
    restoreFrames();
});

describe("WaterInTheStomach", () => {
    it("focuses the cup and says the buddy is thirsty", () => {
        const { kit } = mountGame();
        expect(document.activeElement).toBe(wrapper.get(".wis-cup").element);
        expect(kit.speak).toHaveBeenCalledWith(`${KEY}_thirsty`);
        expect(wrapper.findAll(".wis-pipe")).toHaveLength(
            ROUTE.filter((tile) => !tile.part).length
        );
    });

    it("drinks, turns the pipes, and pours from the tap into the urinal", async () => {
        const { kit } = mountGame();
        await drinkUp();
        expect(kit.playSound).toHaveBeenCalledWith("gulp");
        expect(kit.speak).toHaveBeenCalledWith(`${KEY}_pipes`);

        await fixPipes();
        expect(kit.playSound).toHaveBeenCalledWith("tick");
        expect(kit.playSound).toHaveBeenCalledWith("whoosh");
        expect(wrapper.findAll(".wis-pipe-fits")).toHaveLength(
            wrapper.findAll(".wis-pipe").length
        );

        run(FLOW_SECONDS + 0.1);
        await nextTick();
        expect(kit.speak).toHaveBeenCalledWith(`${KEY}_full`);
        // The water that reached the bladder is yellow.
        expect(
            wrapper.get(".wis-part-bladder .wis-contents").attributes("fill")
        ).toBe("#facc15");

        await wrapper.get(".wis-tap").trigger("click");
        expect(kit.playSound).toHaveBeenCalledWith("pour");
        await nextTick();
        expect(wrapper.find(".wis-stream").exists()).toBe(true);

        run(POUR_SECONDS + 0.1);
        await nextTick();
        expect(kit.playSound).toHaveBeenCalledWith("fanfare");
        expect(kit.speak).toHaveBeenCalledWith(`${KEY}_great ${KEY}_fast`);
        expect(state().score).toBeGreaterThan(0);
    });

    it("runs the water down the pipes in order, rippling as it goes", async () => {
        mountGame();
        await drinkUp();
        await fixPipes();
        // Halfway: the first pipe is full and flowing, the last still empty.
        run(FLOW_SECONDS / 2);
        await nextTick();
        const first = wrapper.get('.wis-pipe[data-route="0"]');
        const last = wrapper.get(`.wis-pipe[data-route="${ROUTE.length - 2}"]`);
        expect(first.find(".glass-pipe-water").exists()).toBe(true);
        expect(wrapper.find(".glass-pipe-ripples").exists()).toBe(true);
        expect(last.find(".glass-pipe-water").exists()).toBe(false);
        // Blue before the filter.
        expect(first.get(".glass-pipe-water").attributes("style")).toContain(
            "#38bdf8"
        );
    });

    it("offers soda pop too, which burps back up out of the mouth", async () => {
        const { kit } = mountGame();
        expect(wrapper.findAll(".wis-cup")).toHaveLength(2);
        await wrapper.get(".wis-cup-soda").trigger("click");
        // The first sip puts the water away.
        expect(wrapper.vm.$.setupState.offered("water")).toBe(false);
        for (let cup = 1; cup < CUPS; cup++) {
            await wrapper.get(".wis-cup-soda").trigger("click");
        }
        await nextTick();
        expect(kit.speak).toHaveBeenCalledWith(`${KEY}_fizz`);
        expect(wrapper.find(".wis-preview").exists()).toBe(true);
        // The arrow keys aim it at once.
        expect(document.activeElement).toBe(wrapper.get(".wis-field").element);

        run(FIZZ_SECONDS + 0.1);
        await nextTick();
        expect(kit.playSound).toHaveBeenCalledWith("burp");
        expect(kit.speak).toHaveBeenCalledWith(`${KEY}_reflux`);
        expect(wrapper.find(".wis-stream").exists()).toBe(true);
        expect(wrapper.find(".wis-fizz").exists()).toBe(true);
        // Nothing gets to the bladder.
        expect(
            wrapper.find(".wis-part-bladder .glass-pipe-water").exists()
        ).toBe(false);

        run(REFLUX_SECONDS);
        await nextTick();
        expect(wrapper.find(".wis-done").exists()).toBe(true);
    });

    it("steers with the arrow keys", async () => {
        mountGame();
        await drinkUp();
        await fixPipes();
        run(FLOW_SECONDS + 0.1);
        const before = state().aim;
        await wrapper.get(".wis-field").trigger("keydown", { key: "ArrowUp" });
        run(0.3);
        await wrapper.get(".wis-field").trigger("keyup", { key: "ArrowUp" });
        expect(state().aim).toBeGreaterThan(before);
    });

    it("finishes with the score", () => {
        const { kit } = mountGame();
        frame();
        run(ROUND_SECONDS + 1);
        expect(kit.finish).toHaveBeenCalledWith({ score: 0 });
    });
});
