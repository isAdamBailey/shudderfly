import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import ButtGlyph from "./ButtGlyph.vue";
import { BUTT_FRAME } from "./buttDraw.js";

describe("ButtGlyph", () => {
    it("draws him standing, one em tall, decorative", () => {
        const svg = mount(ButtGlyph).get("svg");
        expect(svg.findAll(".butt-cheek")).toHaveLength(2);
        expect(svg.findAll(".butt-leg")).toHaveLength(2);
        expect(svg.findAll(".butt-foot")).toHaveLength(2);
        expect(svg.classes()).toContain("butt-inline");
        expect(svg.attributes("aria-hidden")).toBe("true");
    });

    it("gives each copy its own shading", () => {
        const ids = [mount(ButtGlyph), mount(ButtGlyph)].flatMap((wrapper) =>
            wrapper.findAll("radialGradient").map((g) => g.attributes("id"))
        );
        expect(new Set(ids).size).toBe(ids.length);
    });

    it("sits centred on a point inside another SVG at a size", () => {
        const svg = mount(ButtGlyph, {
            props: { x: 50, y: 50, size: 84 },
        }).get("svg");
        const width = (84 * BUTT_FRAME.width) / BUTT_FRAME.height;
        expect(Number(svg.attributes("height"))).toBe(84);
        expect(Number(svg.attributes("width"))).toBeCloseTo(width);
        expect(Number(svg.attributes("x"))).toBeCloseTo(50 - width / 2);
        expect(Number(svg.attributes("y"))).toBe(8);
        expect(svg.classes()).not.toContain("butt-inline");
    });
});
