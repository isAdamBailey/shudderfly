import { mount } from "@vue/test-utils";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { nextTick } from "vue";
import {
    frame,
    installFrames,
    makeKit,
    restoreFrames,
    run,
} from "../../testing/minigameHarness.js";
import SickInBed from "./SickInBed.vue";
import {
    DRINKS_PER_DOSE,
    ROUND_SECONDS,
    SIPS_TO_SMILE,
    SMILE_SECONDS,
    SWALLOW_SECONDS,
    TRAY,
} from "./useSickInBed.js";

const KEY = "games.world.minigames.sick_in_bed_";
let wrapper;
let kit;

const item = (name) => wrapper.findAll(".sick-item")[TRAY.indexOf(name)];
const face = () => wrapper.get(".person").classes();

beforeEach(() => {
    installFrames();
    kit = makeKit();
    wrapper = mount(SickInBed, { props: { kit }, attachTo: document.body });
    frame();
});

afterEach(() => {
    wrapper.unmount();
    restoreFrames();
});

describe("SickInBed", () => {
    it("lays him in bed feeling sick, and says what he needs", () => {
        expect(wrapper.findAll(".sick-item")).toHaveLength(TRAY.length);
        expect(document.activeElement).toBe(item("medicine").element);
        expect(face()).toContain("mood-sick");
        expect(wrapper.find(".sick-up").exists()).toBe(false);
        expect(kit.speak).toHaveBeenCalledWith(`${KEY}needs_medicine`);
    });

    it("says again what he needs when it's the other", async () => {
        kit.speak.mockClear();
        await item("water").trigger("click");
        expect(kit.playSound).toHaveBeenCalledWith("bonk");
        expect(kit.speak).toHaveBeenCalledWith(`${KEY}needs_medicine`);
    });

    it("sits him up smiling once he's had enough, and ends on that", async () => {
        for (let i = 0; i < SIPS_TO_SMILE; i++) {
            const dose = i % (1 + DRINKS_PER_DOSE) === 0;
            await item(dose ? "medicine" : "juice").trigger("click");
            expect(kit.playSound).toHaveBeenLastCalledWith("gulp");
            run(SWALLOW_SECONDS + 0.05);
        }
        await nextTick();
        expect(wrapper.find(".sick-up").exists()).toBe(true);
        expect(face()).toContain("mood-happy");
        expect(kit.playSound).toHaveBeenLastCalledWith("fanfare");

        run(SMILE_SECONDS + 0.1);
        expect(kit.finish).toHaveBeenCalledWith({
            score: 1,
            words: `${KEY}won`,
        });
    });

    it("says he's still too sick if he never smiled", () => {
        run(ROUND_SECONDS + 0.5);
        expect(kit.finish).toHaveBeenCalledWith({
            score: 0,
            words: `${KEY}still_sick`,
        });
    });
});
