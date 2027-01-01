import { describe, expect, it, vi } from "vitest";
import { createOtherPuppets } from "./otherPuppets.js";

// A kit whose butts only record what they're told.
function fakeKit() {
    const made = [];
    return {
        made,
        castMesh: vi.fn((id, options) => {
            const position = {
                x: 0,
                z: 0,
                set(x, y, z) {
                    Object.assign(this, { x, z });
                },
            };
            const puppet = {
                id,
                options,
                group: { position, rotation: { y: 0 } },
                set: vi.fn(),
                setMove: vi.fn(),
                play: vi.fn(),
                setReducedMotion: vi.fn(),
                tick: vi.fn(() => false),
                dispose: vi.fn(),
            };
            made.push(puppet);
            return puppet;
        }),
    };
}

const someone = (id, more) => ({
    id,
    cast: "butt",
    x: 100,
    z: 200,
    facing: 1,
    walking: false,
    lift: 0,
    ...more,
});

describe("createOtherPuppets", () => {
    it("makes a butt for someone new, at the size given, where they stand", () => {
        const kit = fakeKit();
        const scene = { add: vi.fn() };
        const others = createOtherPuppets(kit, scene);
        others.setSize(120);
        others.setReducedMotion(true);

        expect(others.sync([someone(2)], (o) => o, 0.016)).toBe(true);

        const [butt] = kit.made;
        expect(kit.castMesh).toHaveBeenCalledWith("butt", { size: 120 });
        expect(butt.setReducedMotion).toHaveBeenCalledWith(true);
        expect(scene.add).toHaveBeenCalledWith(butt.group);
        expect(butt.group.position).toMatchObject({ x: 100, z: 200 });
        expect(butt.setMove).toHaveBeenLastCalledWith(null);
    });

    it("walks them, and reports nothing when nothing changed", () => {
        const kit = fakeKit();
        const others = createOtherPuppets(kit, { add() {} });
        others.sync([someone(2)], (o) => o, 0.016);

        expect(others.sync([someone(2)], (o) => o, 0.016)).toBe(false);

        const walking = someone(2, { x: 140, facing: -1, walking: true });
        expect(others.sync([walking], (o) => o, 0.016)).toBe(true);
        const [butt] = kit.made;
        expect(butt.setMove).toHaveBeenLastCalledWith("walk");
        expect(butt.set).toHaveBeenLastCalledWith({ lift: 0, facing: "left" });
    });

    it("drops someone who's gone, and everyone on dispose", () => {
        const kit = fakeKit();
        const others = createOtherPuppets(kit, { add() {} });
        others.sync([someone(2), someone(3)], (o) => o, 0.016);
        const [two, three] = kit.made;

        expect(others.sync([someone(3)], (o) => o, 0.016)).toBe(true);
        expect(two.dispose).toHaveBeenCalled();

        others.dispose();
        expect(three.dispose).toHaveBeenCalled();
    });

    it("plays a one-shot on that person, whichever way their id is written", () => {
        const kit = fakeKit();
        const others = createOtherPuppets(kit, { add() {} });
        others.sync([someone(2)], (o) => o, 0.016);

        others.play("2", "wiggle");

        expect(kit.made[0].play).toHaveBeenCalledWith("wiggle");
    });

    it("draws who they picked to be, and gets them about their own way", () => {
        const kit = fakeKit();
        const others = createOtherPuppets(kit, { add() {} });

        others.sync(
            [someone(2, { cast: "guster", walking: true })],
            (o) => o,
            0.016
        );

        expect(kit.made[0].id).toBe("guster");
        expect(kit.made[0].setMove).toHaveBeenLastCalledWith("bounce");
    });

    it("swaps the puppet of someone who picks someone else to be", () => {
        const kit = fakeKit();
        const others = createOtherPuppets(kit, { add() {} });
        others.setSize(120);
        others.setTurn(1);
        others.sync([someone(2)], (o) => o, 0.016);

        const guster = someone(2, { cast: "guster" });
        expect(others.sync([guster], (o) => o, 0.016)).toBe(true);

        const [before, after] = kit.made;
        expect(before.dispose).toHaveBeenCalled();
        expect(after).toMatchObject({ id: "guster", options: { size: 120 } });
        expect(after.group.rotation.y).toBe(1);
        expect(after.group.position).toMatchObject({ x: 100, z: 200 });

        others.play(2, "wiggle");
        expect(after.play).toHaveBeenCalledWith("wiggle");
        expect(before.play).not.toHaveBeenCalled();
    });
});
