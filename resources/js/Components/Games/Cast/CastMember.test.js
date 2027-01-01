import { mount } from "@vue/test-utils";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { nextTick } from "vue";
import { CAST } from "@/constants/characters.js";
import { buttShapes } from "./buttDraw.js";
import { GUSTER_SHAPES } from "./gusterDraw.js";
import { sampleButtPose } from "./buttRig.js";
import CastMember from "./CastMember.vue";

describe("CastMember", () => {
    beforeEach(() => {
        vi.stubGlobal("requestAnimationFrame", () => 1);
        vi.stubGlobal("cancelAnimationFrame", () => {});
    });
    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it("draws every character, decorative by default", () => {
        for (const [id, member] of Object.entries(CAST)) {
            const wrapper = mount(CastMember, { props: { id } });
            const root = wrapper.get(".cast-member");

            expect(root.attributes("aria-hidden")).toBe("true");
            expect(root.classes()).toContain(`cast-${id}`);
            if (id === "butt") {
                const cheeks = buttShapes().filter(
                    (shape) => shape.type === "cheek"
                );
                const legs = buttShapes().filter(
                    (shape) => shape.type === "leg"
                );
                expect(wrapper.find(".cast-glyph").exists()).toBe(false);
                const feet = buttShapes().filter(
                    (shape) => shape.type === "foot"
                );
                const drawnCheeks = wrapper.findAll(".butt-cheek");
                const drawnLegs = wrapper.findAll(".butt-leg");
                const drawnFeet = wrapper.findAll(".butt-foot");
                expect(drawnCheeks).toHaveLength(cheeks.length);
                expect(drawnLegs).toHaveLength(legs.length);
                expect(drawnFeet).toHaveLength(feet.length);
                drawnFeet.forEach((foot, index) => {
                    expect(Number(foot.attributes("rx"))).toBeGreaterThan(
                        Number(foot.attributes("ry"))
                    );
                    expect(Number(foot.attributes("cx"))).toBeCloseTo(
                        feet[index].x
                    );
                });
                drawnCheeks.forEach((cheek, index) => {
                    expect(Number(cheek.attributes("cx"))).toBeCloseTo(
                        cheeks[index].x
                    );
                    expect(Number(cheek.attributes("rx"))).toBeCloseTo(
                        cheeks[index].rx
                    );
                    expect(Number(cheek.attributes("ry"))).toBeCloseTo(
                        cheeks[index].ry
                    );
                });
                drawnLegs.forEach((leg, index) => {
                    expect(Number(leg.attributes("y2"))).toBeCloseTo(
                        legs[index].y2
                    );
                });
            } else if (id === "guster") {
                expect(wrapper.find(".cast-glyph").exists()).toBe(false);
                expect(wrapper.findAll(".cast-figure ellipse")).toHaveLength(
                    GUSTER_SHAPES.length
                );
                expect(wrapper.text()).not.toContain("💩");
            } else if (member.emoji) {
                expect(wrapper.get(".cast-glyph").text()).toBe(member.emoji);
            } else {
                expect(wrapper.find(".person").exists()).toBe(true);
            }
        }
    });

    it("can do every move it lists", () => {
        for (const [id, member] of Object.entries(CAST)) {
            for (const move of member.moves) {
                const wrapper = mount(CastMember, { props: { id, move } });
                expect(wrapper.classes()).toContain(`cast-move-${move}`);
            }
        }
    });

    it("ignores a move the character doesn't have", () => {
        const wrapper = mount(CastMember, {
            props: { id: "toilet", move: "hop" },
        });

        expect(wrapper.classes().some((c) => c.startsWith("cast-move-"))).toBe(
            false
        );
    });

    it("is an image when labelled", () => {
        const wrapper = mount(CastMember, {
            props: { id: "butt", label: "The Butt" },
        });

        expect(wrapper.attributes("role")).toBe("img");
        expect(wrapper.attributes("aria-label")).toBe("The Butt");
        expect(wrapper.attributes("aria-hidden")).toBeUndefined();
    });

    it("can be named after the character", () => {
        const wrapper = mount(CastMember, {
            props: { id: "toilet", label: true },
        });

        expect(wrapper.attributes("aria-label")).toBe("games.cast.toilet");
    });

    it("mirrors when facing left", () => {
        const wrapper = mount(CastMember, {
            props: { id: "butt", facing: "left" },
        });

        expect(wrapper.classes()).toContain("cast-facing-left");
    });

    it("lifts the body and shrinks its shadow, which stays on the ground", () => {
        const wrapper = mount(CastMember, { props: { id: "butt", lift: 120 } });

        expect(wrapper.get(".cast-lift").attributes("style")).toContain(
            "translateY(-120px)"
        );
        expect(wrapper.get(".cast-ground").attributes("style")).toContain(
            "scale(0.5)"
        );
    });

    it("squashes on landing from a throw, but not from a walking bob", async () => {
        const wrapper = mount(CastMember, { props: { id: "apple", lift: 6 } });
        await wrapper.setProps({ lift: 0 });
        expect(wrapper.classes()).not.toContain("cast-landing");

        await wrapper.setProps({ lift: 80 });
        await wrapper.setProps({ lift: 0 });
        await nextTick();
        expect(wrapper.classes()).toContain("cast-landing");
    });

    it("draws a walking butt from the rig", async () => {
        let frame = null;
        vi.stubGlobal("requestAnimationFrame", (callback) => {
            frame = callback;
            return 1;
        });
        vi.stubGlobal("cancelAnimationFrame", () => {});
        const wrapper = mount(CastMember, {
            props: { id: "butt", move: "walk" },
        });
        frame(0);
        frame(50);
        await nextTick();

        const legs = buttShapes(sampleButtPose("walk", 0.05)).filter(
            (shape) => shape.type === "leg"
        );
        wrapper.findAll(".butt-leg").forEach((leg, index) => {
            expect(Number(leg.attributes("x2"))).toBeCloseTo(legs[index].x2);
            expect(Number(leg.attributes("y2"))).toBeCloseTo(legs[index].y2);
        });
        wrapper.unmount();
    });

    it("holds the butt still under reduced motion", async () => {
        vi.stubGlobal("matchMedia", (query) => ({
            matches: query.includes("reduce"),
            addEventListener: () => {},
            removeEventListener: () => {},
        }));
        vi.stubGlobal("requestAnimationFrame", () => 1);
        vi.stubGlobal("cancelAnimationFrame", () => {});
        const wrapper = mount(CastMember, {
            props: { id: "butt", move: "walk" },
        });
        const standing = buttShapes().filter((shape) => shape.type === "leg");
        wrapper.findAll(".butt-leg").forEach((leg, index) => {
            expect(Number(leg.attributes("x2"))).toBeCloseTo(
                standing[index].x2
            );
        });
        wrapper.unmount();
    });

    it("plays a one-shot over the ongoing move until it ends", async () => {
        const wrapper = mount(CastMember, { props: { id: "butt" } });

        wrapper.vm.play("toot");
        await nextTick();
        expect(wrapper.classes()).toContain("cast-move-toot");

        await wrapper.get(".cast-body").trigger("animationend");
        expect(wrapper.classes()).toContain("cast-move-idle");
    });

    it("ignores a one-shot the character doesn't have", async () => {
        const wrapper = mount(CastMember, { props: { id: "toilet" } });

        wrapper.vm.play("toot");
        await nextTick();

        expect(wrapper.classes()).toContain("cast-move-idle");
    });

    it("chomps with the face's own gulp", () => {
        const wrapper = mount(CastMember, {
            props: { id: "face", move: "chomp" },
        });

        expect(wrapper.get(".person").classes()).toContain("gulping");
    });

    it("ends a looping move played once (Guster's wiggle)", async () => {
        const wrapper = mount(CastMember, {
            props: { id: "guster", move: null },
        });

        wrapper.vm.play("wiggle");
        await nextTick();
        // Its CSS would loop for ever, and never say it ended.
        expect(wrapper.classes()).toEqual(
            expect.arrayContaining(["cast-move-wiggle", "cast-once"])
        );

        await wrapper.get(".cast-body").trigger("animationend");
        expect(wrapper.classes()).not.toContain("cast-move-wiggle");
        expect(wrapper.classes()).not.toContain("cast-once");
    });
});
