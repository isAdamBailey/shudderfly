import * as THREE from "three";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { serverList } from "../testing/serverList.js";
import { ROOM_SIZES } from "../scenes/roomLayout.js";
import { ROOM_DOORS, roomDoorModel } from "./roomDoor.js";

let spy;
beforeEach(() => {
    spy = vi
        .spyOn(HTMLCanvasElement.prototype, "getContext")
        .mockReturnValue(null);
});
afterEach(() => spy.mockRestore());

describe("room door looks", () => {
    it("are the ones GamesWorld::ROOM_DOORS names", () => {
        expect(Object.keys(ROOM_DOORS).sort()).toEqual(
            serverList("ROOM_DOORS").sort()
        );
    });

    it("build each one a unit tall and a door's width, standing on the floor", () => {
        const wide = ROOM_SIZES.door.width / ROOM_SIZES.door.height;
        for (const look of Object.keys(ROOM_DOORS)) {
            const bounds = new THREE.Box3().setFromObject(
                roomDoorModel(THREE, look)
            );
            expect(bounds.min.y, look).toBeCloseTo(0, 3);
            expect(bounds.max.y, look).toBeCloseTo(1, 3);
            expect(bounds.max.x - bounds.min.x, look).toBeCloseTo(wide, 3);
        }
    });

    it("leaves a look it doesn't know to the plain door", () => {
        expect(roomDoorModel(THREE, "dungeon")).toBeNull();
        expect(roomDoorModel(THREE, "constructor")).toBeNull();
    });
});
