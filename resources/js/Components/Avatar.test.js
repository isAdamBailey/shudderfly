import Avatar from "@/Components/Avatar.vue";
import ButtGlyph from "@/Components/Games/Cast/ButtGlyph.vue";
import GusterGlyph from "@/Components/Games/Cast/GusterGlyph.vue";
import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";

const MOM = { id: 2, name: "Mom Bailey", avatar: null };
const show = (props) => mount(Avatar, { props });

describe("Avatar", () => {
    it.each([
        ["butt", ButtGlyph],
        ["guster", GusterGlyph],
    ])("draws %s on a circle of its own", (avatar, glyph) => {
        const wrapper = show({ user: { ...MOM, avatar } });
        expect(wrapper.findComponent(glyph).exists()).toBe(true);
        expect(wrapper.classes()).toContain(`bg-theme-avatar-${avatar}`);
        expect(wrapper.find("img").exists()).toBe(false);
    });

    it.each([null, "bigears-7", "toilet", "constructor"])(
        "shows initials for %s",
        (avatar) => {
            const wrapper = show({ user: { ...MOM, avatar } });
            expect(wrapper.find("svg").exists()).toBe(false);
            expect(wrapper.get("img").attributes("alt")).toBe("MB");
            expect(wrapper.attributes("class")).not.toContain("bg-theme");
        }
    );

    it("goes by the avatar it's given over the user's, even none", () => {
        const user = { ...MOM, avatar: "butt" };
        expect(
            show({ user, avatar: "guster" }).findComponent(GusterGlyph).exists()
        ).toBe(true);
        expect(show({ user, avatar: null }).find("img").exists()).toBe(true);
    });
});
