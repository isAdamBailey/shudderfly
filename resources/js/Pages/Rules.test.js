import Rules from "@/Pages/Rules.vue";
import { mount } from "@vue/test-utils";
import { describe, expect, it, vi } from "vitest";
import { ref } from "vue";

const speak = vi.fn();
const speaking = ref(false);

vi.mock("@/composables/useSpeechSynthesis", () => ({
    useSpeechSynthesis: () => ({ speak, speaking }),
}));

vi.mock("@/composables/useTranslations", () => ({
    useTranslations: () => ({ t: (key) => key }),
}));

const whatsNew = [
    { date: "2026-12-13", text: "A new list of what changed!" },
    { date: "2026-12-06", text: "Menus look like the share list." },
];

describe("Rules.vue", () => {
    it("lists what's new and reads an entry aloud with its speak button", async () => {
        const wrapper = mount(Rules, {
            props: { appName: "Shudderfly", whatsNew },
        });

        const items = wrapper.findAll("section li");
        expect(items).toHaveLength(2);
        expect(items[0].text()).toContain("A new list of what changed!");
        expect(items[0].find("time").attributes("datetime")).toBe(
            "2026-12-13"
        );

        await items[1].find("button").trigger("click");
        expect(speak).toHaveBeenCalledWith("Menus look like the share list.");
    });

    it("says there is no news when the list is empty", () => {
        const wrapper = mount(Rules, { props: { whatsNew: [] } });

        expect(wrapper.find("section").text()).toContain(
            "rules.whats_new.empty"
        );
    });
});
