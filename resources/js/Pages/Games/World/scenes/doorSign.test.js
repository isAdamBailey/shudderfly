import * as THREE from "three";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { DOOR_SIGN, doorSigns, paintName, signed } from "./doorSign.js";
import { placeSign, signPose } from "./exitSign.js";
import { itemBox } from "./roomLayout.js";

let spy;
beforeEach(() => {
    spy = vi
        .spyOn(HTMLCanvasElement.prototype, "getContext")
        .mockReturnValue(null);
});
afterEach(() => spy.mockRestore());

const trucks = {
    id: "category-1",
    type: "door",
    x: 300,
    z: 0,
    to: "library.category-1",
    open: true,
    label: "Trucks",
};
const kitchen = {
    id: "kitchen-door",
    type: "door",
    x: 600,
    z: 0,
    to: "house.kitchen",
    look: "kitchen",
    label: "Kitchen",
};
const exhibit = {
    ...kitchen,
    id: "exhibit-door",
    look: undefined,
    model: "exhibit-entry",
};
const out = {
    id: "front-door",
    type: "door",
    x: 120,
    z: 0,
    to: "road",
    exit: true,
};
const back = { ...trucks, id: "far-door", to: "road" };
const stairs = {
    ...trucks,
    id: "upstairs",
    to: "library.floor-3",
    stairs: "up",
};
const room = { interactables: [trucks, kitchen, exhibit, out, back, stairs] };

describe("door name boards", () => {
    it("go over a door that shows nothing else of where it goes", () => {
        expect(signed(room, trucks)).toBe(true);
        // It looks like where it goes, or is modelled as it.
        expect(signed(room, kitchen)).toBe(false);
        expect(signed(room, exhibit)).toBe(false);
        // The way out, a door going the same way, and stairs lead away.
        expect(signed(room, out)).toBe(false);
        expect(signed(room, back)).toBe(false);
        expect(signed(room, stairs)).toBe(false);
    });

    it("hang one over each such door, and none over the others", () => {
        const { signs, dispose } = doorSigns(THREE, room);
        expect([...signs.keys()]).toEqual([trucks]);
        dispose();
    });

    it("hang over the door's top, on its wall", () => {
        const pose = signPose(
            { ...trucks, wall: "left", x: 0, z: 200 },
            DOOR_SIGN
        );
        expect(pose.y).toBe(
            itemBox(trucks).height + DOOR_SIGN.gap + DOOR_SIGN.height / 2
        );
        expect(pose.turn).not.toBe(0);
    });

    it("stand out from the wall they hang on, whichever it is", () => {
        const onLeft = { ...trucks, wall: "left", x: 0, z: 200 };
        const group = new THREE.Group();
        placeSign(group, onLeft, DOOR_SIGN);
        const pose = signPose(onLeft, DOOR_SIGN);
        // Out into the room (+x off the left wall), not along it.
        expect(group.position.x).toBe(pose.x + DOOR_SIGN.depth / 2);
        expect(group.position.z).toBe(pose.z);
    });

    it("paint the door's name, shrunk to fit a long one", () => {
        const ctx = {
            fillRect: vi.fn(),
            fillText: vi.fn(),
            measureText: vi.fn(() => ({ width: 2000 })),
        };
        paintName(ctx, "Very Long Category Name Indeed");
        expect(ctx.fillText.mock.calls[0][0]).toBe(
            "Very Long Category Name Indeed"
        );
        expect(parseFloat(ctx.font.split(" ")[1])).toBeLessThan(20);
    });
});
