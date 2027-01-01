import { mount } from "@vue/test-utils";
import { beforeEach, describe, expect, it, vi } from "vitest";
import {
    speakGameIntro,
    stopGameIntroSpeech,
} from "@/composables/useGameIntroSpeech";
import billboard from "../interactions/billboard.js";
import BillboardCard from "./BillboardCard.vue";

vi.mock("@/composables/useGameIntroSpeech", () => ({
    speakGameIntro: vi.fn(),
    stopGameIntroSpeech: vi.fn(),
}));

const item = {
    id: "billboard",
    label: "Play a game!",
    games: [
        {
            scene: "house.kitchen",
            spot: "toot-foods",
            name: "Toot Foods",
            line: "Feed the Butt.",
            place: "the Kitchen",
            emoji: "🍑",
        },
        {
            scene: "house.bathroom",
            spot: "boom",
            name: "Poop Boom",
            line: "Boom!",
            place: "the Bathroom",
            figure: "guster",
        },
    ],
};

const mountCard = (go = vi.fn()) =>
    mount(BillboardCard, { props: { item, go }, attachTo: document.body });

beforeEach(() => vi.clearAllMocks());

describe("BillboardCard", () => {
    it("lists every game with where it is", () => {
        const wrapper = mountCard();
        const rows = wrapper.findAll(".billboard-go");

        expect(rows.map((row) => row.get(".billboard-name").text())).toEqual([
            "Toot Foods",
            "Poop Boom",
        ]);
        expect(rows[1].text()).toContain("the Bathroom");
        wrapper.unmount();
        expect(stopGameIntroSpeech).toHaveBeenCalled();
    });

    it("reads a game out from its own speak button, going nowhere", async () => {
        const go = vi.fn();
        const wrapper = mountCard(go);
        const buttons = wrapper.findAll(".speak-btn");
        expect(buttons).toHaveLength(2);

        await buttons[1].trigger("click");

        expect(speakGameIntro).toHaveBeenLastCalledWith("Poop Boom. Boom!");
        expect(go).not.toHaveBeenCalled();
        wrapper.unmount();
    });

    it("goes to the game tapped, by way of the world", async () => {
        const ctx = { openCard: vi.fn(), visit: vi.fn() };
        billboard.activate(item, ctx);
        const [component, props] = ctx.openCard.mock.calls[0];
        expect(component).toBe(BillboardCard);

        const wrapper = mountCard(props.go);
        await wrapper.findAll(".billboard-go")[1].trigger("click");

        expect(ctx.visit).toHaveBeenCalledWith("house.bathroom", "boom");
        wrapper.unmount();
    });

    it("closes on its button and on Escape", async () => {
        const wrapper = mountCard();

        await wrapper.get(".billboard-close").trigger("click");
        await wrapper.get('[role="dialog"]').trigger("keydown", {
            key: "Escape",
        });

        expect(wrapper.emitted("cancel")).toHaveLength(2);
        wrapper.unmount();
    });
});
