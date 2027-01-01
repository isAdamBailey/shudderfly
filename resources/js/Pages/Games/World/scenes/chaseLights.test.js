import * as THREE from "three";
import { describe, expect, it } from "vitest";
import { chaseLevel, chaseLights } from "./chaseLights.js";
import { box } from "./streetGeometry.js";

describe("chase lights", () => {
    /** The bulb most lit among the first line's, at `time`. */
    const head = (time, count = 11) =>
        Array.from({ length: count }, (_, i) => chaseLevel(i, count, time))
            .map((level, i) => [level, i])
            .sort((a, b) => b[0] - a[0])[0][1];

    it("runs the light along from one bulb to the next", () => {
        const heads = [0.11, 0.22, 0.33, 0.44].map((time) => head(time));

        expect(heads).toEqual([...heads].sort((a, b) => a - b));
        expect(new Set(heads).size).toBe(4);
    });

    it("joins up where the bulbs meet, and never goes fully dark", () => {
        for (const time of [0, 0.3, 1.7]) {
            expect(chaseLevel(46, 46, time)).toBeCloseTo(
                chaseLevel(0, 46, time)
            );
            for (let i = 0; i < 46; i += 1) {
                expect(chaseLevel(i, 46, time)).toBeGreaterThan(0.2);
                expect(chaseLevel(i, 46, time)).toBeLessThanOrEqual(1);
            }
        }
    });

    it("lights its bulbs by turn, or all at once when still", () => {
        const bulbs = Array.from({ length: 11 }, (_, i) =>
            box(THREE, "#ffffff", [1, 1, 1], [i * 2, 0, 0])
        );
        const lights = chaseLights(THREE, bulbs);
        const colors = lights.mesh.geometry.attributes.color.array;

        lights.set(0.5);
        expect(Math.min(...colors)).toBeLessThan(0.5);
        lights.set(null);
        expect(Math.min(...colors)).toBe(1);
    });
});
