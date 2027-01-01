import { describe, it, expect, vi } from "vitest";
import {
    useGamesWorld,
    useOthers,
    WALK_SPEED,
    DRAG_SPEED,
    END_PAD,
    SNAP_RADIUS,
    SOFT_LEFT,
    SOFT_RIGHT,
    CROSS_TIME,
    LANES,
    FOLLOW_GAP,
} from "./useGamesWorld.js";

const DT = 1 / 60;
const STAGE_W = 800;
const STAGE_H = 600;

/** Advances the world by roughly `ms` milliseconds using fixed 60fps steps. */
function advance(world, ms) {
    for (let elapsed = 0; elapsed < ms; elapsed += DT * 1000) {
        world.step(DT);
    }
}

const GAMES = [
    {
        slug: "sprout-pox",
        name: "Sprout Pox",
        description: "Flick sprouts",
        emoji: "🥦",
        landmark: "🏥",
        distance: 600,
    },
    {
        slug: "toot-foods",
        name: "Toot Foods",
        description: "Feed the belly",
        emoji: "💨",
        landmark: "🍔",
        distance: 1500,
    },
    {
        slug: "boom",
        name: "Boom",
        description: "Blow it up",
        figure: "guster",
        landmark: "🚽",
        distance: 2400,
    },
];

/** Drags the butt to `x` and lets it stroll the whole way there — a drag
 * steers the butt at DRAG_SPEED rather than teleporting it. */
function dragTo(world, x) {
    world.startDrag();
    world.updateDrag(x);
    advance(world, (Math.abs(x - world.butt.x) / DRAG_SPEED) * 1000 + 100);
}

/** How long the butt needs to stroll `distance` px after a release. */
function travelMs(distance) {
    return (distance / DRAG_SPEED) * 1000 + 100;
}

function makeWorld(callbacks) {
    const world = useGamesWorld(GAMES, callbacks);
    world.setBounds(STAGE_W, STAGE_H);
    return world;
}

describe("useGamesWorld landmarks and world size", () => {
    it("maps each game to a landmark positioned at its distance", () => {
        const world = makeWorld();

        expect(world.landmarks.value).toHaveLength(3);
        expect(world.landmarks.value[0]).toMatchObject({
            slug: "sprout-pox",
            name: "Sprout Pox",
            emoji: "🥦",
            landmark: "🏥",
            x: 600,
        });
    });

    it("runs the road END_PAD past the furthest landmark", () => {
        expect(makeWorld().worldWidth.value).toBe(2400 + END_PAD);
    });

    it("never makes the world narrower than the stage", () => {
        const world = useGamesWorld([{ slug: "a", distance: 100 }]);
        world.setBounds(4000, STAGE_H);

        expect(world.worldWidth.value).toBe(4000);
    });
});

describe("useGamesWorld camera", () => {
    it("holds at zero while the butt is inside the deadzone", () => {
        const world = makeWorld();

        dragTo(world, STAGE_W * 0.5);

        expect(world.butt.x).toBe(STAGE_W * 0.5);
        expect(world.camera.x).toBe(0);
    });

    it("follows the butt past the right soft margin", () => {
        const world = makeWorld();

        dragTo(world, 1000);

        expect(world.camera.x).toBe(1000 - STAGE_W * SOFT_RIGHT);
    });

    it("pushes back when the butt crosses the left soft margin", () => {
        const world = makeWorld();

        dragTo(world, 1500);
        dragTo(world, 1000);

        expect(world.camera.x).toBe(1000 - STAGE_W * SOFT_LEFT);
    });

    it("clamps at the end of the road and never goes negative", () => {
        const world = makeWorld();

        dragTo(world, world.worldWidth.value - 60);
        expect(world.camera.x).toBe(world.worldWidth.value - STAGE_W);

        dragTo(world, 40);
        expect(world.camera.x).toBe(0);
    });
});

describe("useGamesWorld walking", () => {
    it("moves the butt about WALK_SPEED px in a second", () => {
        const world = makeWorld();
        const startX = world.butt.x;

        world.setWalk(1);
        advance(world, 1000);

        // `advance` steps in whole 60fps frames, so it overshoots one second
        // by at most a frame's worth of travel.
        expect(world.butt.x - startX).toBeGreaterThanOrEqual(WALK_SPEED);
        expect(world.butt.x - startX).toBeLessThan(
            WALK_SPEED + WALK_SPEED * DT * 2
        );
        expect(world.butt.facing).toBe(1);
    });

    it("halts when the walking direction is released", () => {
        const world = makeWorld();

        world.setWalk(1);
        advance(world, 200);
        world.stopWalk(1);
        const stoppedAt = world.butt.x;
        advance(world, 500);

        expect(world.butt.x).toBe(stoppedAt);
    });

    it("ignores the release of a direction that isn't being walked", () => {
        const world = makeWorld();

        world.setWalk(1);
        world.stopWalk(-1);
        advance(world, 200);

        expect(world.state.walkDir).toBe(1);
        expect(world.butt.x).toBeGreaterThan(260);
    });

    it("drops a held direction when a drag or pan takes over", () => {
        const world = makeWorld();

        world.setWalk(1);
        world.startDrag();
        expect(world.state.walkDir).toBe(0);

        world.setWalk(1);
        world.startPan(100);
        expect(world.state.walkDir).toBe(0);
    });

    it("loops back to the start when it walks off the end of the road", () => {
        const world = makeWorld();
        const end = world.worldWidth.value - 40;

        world.setWalk(1);
        advance(world, ((end - world.butt.x) / WALK_SPEED) * 1000 + 500);

        expect(world.butt.x).toBeLessThan(400);
        expect(world.butt.x).toBeGreaterThanOrEqual(40);
    });

    it("loops round to the end when it walks back past the start", () => {
        const world = makeWorld();

        world.setWalk(-1);
        advance(world, 3000);

        expect(world.butt.x).toBeGreaterThan(world.worldWidth.value - 800);
    });
});

describe("useGamesWorld dropping the butt", () => {
    it("opens the confirm card when dropped within SNAP_RADIUS of a landmark", () => {
        const world = makeWorld();

        dragTo(world, 1500 - (SNAP_RADIUS - 10));
        world.endDrag();

        expect(world.state.confirmSlug).toBe("toot-foods");
        expect(world.state.mode).toBe("idle");
    });

    it("opens nothing when dropped on open road", () => {
        const world = makeWorld();

        dragTo(world, 1500 - (SNAP_RADIUS + 10));
        world.endDrag();

        expect(world.nearestLandmark.value).toBeNull();
        expect(world.state.confirmSlug).toBeNull();
    });

    it("opens nothing when the drag is cancelled on a landmark", () => {
        const world = makeWorld();

        dragTo(world, 1500);
        world.cancelDrag();

        expect(world.state.mode).toBe("idle");
        expect(world.butt.x).toBe(1500);
        expect(world.state.confirmSlug).toBeNull();
    });

    it("finishes the journey after the release, then opens the card", () => {
        const world = makeWorld();

        world.startDrag();
        world.updateDrag(600);
        advance(world, 200); // let go long before the butt gets there
        world.endDrag();

        expect(world.state.confirmSlug).toBeNull();
        advance(world, travelMs(600));

        expect(world.butt.x).toBe(600);
        expect(world.state.confirmSlug).toBe("sprout-pox");
    });

    it("arrives when the drag target is past the wrap boundary", () => {
        const world = makeWorld();
        world.walkToLandmark("boom");

        // Finger past the end of the road — without wrapping the target, the
        // butt would chase an unreachable coordinate forever and never arrive.
        const pastEnd = world.worldWidth.value + 40;
        const startX = world.butt.x;
        world.startDrag();
        world.updateDrag(pastEnd);
        world.endDrag();

        // Shortest wrapped path from boom (2400) to wrapX(pastEnd) (120).
        advance(world, travelMs(800));

        expect(world.butt.x).toBe(120);
        expect(world.butt.x).not.toBe(startX);
        expect(world.state.confirmSlug).toBeNull();
    });

    it("keeps walking while a finger is held still ahead of it", () => {
        const world = makeWorld();
        // A finger held near the right edge of the screen: a road x that
        // moves on as the camera follows the butt.
        const finger = STAGE_W - 20;
        world.startDrag(() => ({ x: world.camera.x + finger }));
        world.updateDrag(world.camera.x + finger);
        advance(world, 3000);

        // Further than the finger first pointed, with the butt held back
        // from the edge by the camera.
        expect(world.butt.x).toBeGreaterThan(finger + 200);
        expect(world.butt.x - world.camera.x).toBeCloseTo(STAGE_W * SOFT_RIGHT);

        // Let go: it stops once it reaches where the finger last pointed.
        world.endDrag();
        advance(world, 2000);
        const { x } = world.butt;
        advance(world, 1000);
        expect(world.butt.x).toBe(x);
    });

    it("lets an arrow key take over from a finger held still", () => {
        const world = makeWorld();
        const finger = STAGE_W - 20;
        world.startDrag(() => ({ x: world.camera.x + finger }));
        world.updateDrag(world.camera.x + finger);
        advance(world, 500);

        world.setWalk(-1);
        const { x } = world.butt;
        advance(world, 500);

        expect(world.butt.x).toBeLessThan(x);
    });

    it("abandons an unfinished journey when the player walks instead", () => {
        const world = makeWorld();

        world.startDrag();
        world.updateDrag(600);
        world.endDrag();
        world.setWalk(-1);
        advance(world, travelMs(600));

        expect(world.state.confirmSlug).toBeNull();
    });

    it("reports the nearest landmark and notifies onArrive", () => {
        const arrivals = [];
        const world = makeWorld({ onArrive: (lm) => arrivals.push(lm.slug) });

        dragTo(world, 610);
        expect(world.nearestLandmark.value.slug).toBe("sprout-pox");
        world.endDrag();

        expect(arrivals).toEqual(["sprout-pox"]);
    });
});

describe("useGamesWorld panning", () => {
    it("moves the camera and leaves the butt alone", () => {
        const world = makeWorld();
        const buttX = world.butt.x;

        world.startPan(500);
        world.updatePan(300);
        world.endPan();

        expect(world.camera.x).toBe(200);
        expect(world.butt.x).toBe(buttX);
        expect(world.state.mode).toBe("idle");
    });

    it("clamps the pan at both ends of the road", () => {
        const world = makeWorld();

        world.startPan(5000);
        world.updatePan(0);
        expect(world.camera.x).toBe(world.worldWidth.value - STAGE_W);

        world.updatePan(9999);
        expect(world.camera.x).toBe(0);
    });
});

describe("useGamesWorld confirm card", () => {
    it("freezes the world while the card is open", () => {
        const world = makeWorld();

        world.setWalk(1);
        world.openConfirm("sprout-pox");
        const frozenAt = world.butt.x;
        advance(world, 1000);

        expect(world.butt.x).toBe(frozenAt);
    });

    it("clears any held direction when the card closes", () => {
        const world = makeWorld();

        world.setWalk(1);
        world.openConfirm("sprout-pox");
        world.closeConfirm();

        expect(world.state.confirmSlug).toBeNull();
        expect(world.state.walkDir).toBe(0);
    });

    it("walks the butt to a landmark and brings the camera along", () => {
        const world = makeWorld();

        world.walkToLandmark("boom");

        expect(world.butt.x).toBe(2400);
        expect(world.camera.x).toBe(2400 - STAGE_W * SOFT_RIGHT);
    });

    it("ignores an unknown slug", () => {
        const world = makeWorld();
        const buttX = world.butt.x;

        world.walkToLandmark("nope");
        world.openConfirm("nope");

        expect(world.butt.x).toBe(buttX);
        expect(world.state.confirmSlug).toBeNull();
    });
});

describe("useGamesWorld reduced motion", () => {
    it("advances the bob while walking by default", () => {
        const world = makeWorld();

        world.setWalk(1);
        advance(world, 200);

        expect(world.butt.bob).toBeGreaterThan(0);
    });

    it("holds the bob at rest but still walks the butt", () => {
        const world = makeWorld({ isReducedMotion: () => true });
        const startX = world.butt.x;

        world.setWalk(1);
        advance(world, 200);

        expect(world.butt.bob).toBe(0);
        expect(world.butt.x).toBeGreaterThan(startX);
    });

    it("still arrives at a landmark and opens its card", () => {
        const world = makeWorld({ isReducedMotion: () => true });

        dragTo(world, 1500);
        world.endDrag();

        expect(world.state.confirmSlug).toBe("toot-foods");
    });
});

describe("useGamesWorld lanes", () => {
    // Boom stands on the near side of the street.
    const SIDED = GAMES.map((game) =>
        game.slug === "boom" ? { ...game, side: "near" } : game
    );

    function makeSidedWorld(callbacks) {
        const world = useGamesWorld(SIDED, callbacks);
        world.setBounds(STAGE_W, STAGE_H);
        return world;
    }

    it("starts on the far side", () => {
        const world = makeSidedWorld();

        expect(world.butt.side).toBe("far");
        expect(world.butt.lane).toBe(0);
    });

    it("eases across the street over CROSS_TIME", () => {
        const world = makeSidedWorld();

        world.crossTo("near");
        expect(world.butt.side).toBe("near");
        advance(world, (CROSS_TIME * 1000) / 2);
        expect(world.butt.lane).toBeGreaterThan(0.3);
        expect(world.butt.lane).toBeLessThan(0.7);
        advance(world, CROSS_TIME * 1000);
        expect(world.butt.lane).toBe(1);

        world.crossTo("far");
        advance(world, CROSS_TIME * 1000 + 50);
        expect(world.butt.lane).toBe(0);
    });

    it("only reaches landmarks on its own side", () => {
        const world = makeSidedWorld();

        dragTo(world, 2400);
        world.endDrag();
        expect(world.state.confirmSlug).toBeNull();

        world.startDrag();
        world.updateDrag(2400, "near");
        advance(world, 100);
        world.endDrag();
        // Once it is across.
        advance(world, CROSS_TIME * 1000);
        expect(world.state.confirmSlug).toBe("boom");
    });

    it("crosses over to a focused landmark on the other side", () => {
        const world = makeSidedWorld();

        world.walkToLandmark("boom");

        expect(world.butt.x).toBe(2400);
        expect(world.butt.side).toBe("near");
        expect(world.nearestLandmark.value.slug).toBe("boom");
    });

    it("walks to a tapped spot and opens the landmark there", () => {
        const world = makeSidedWorld();

        world.walkTo(2400, "near");
        advance(world, travelMs(2400 - 260));

        expect(world.butt.side).toBe("near");
        expect(world.state.confirmSlug).toBe("boom");
    });

    it("finishes crossing before a card opens", () => {
        const world = makeSidedWorld();
        world.walkToLandmark("sprout-pox");
        world.setWalk(0);

        // Tapped straight across from where it stands: Boom is there.
        world.walkTo(world.butt.x, "near");
        world.walkTo(2400, "near");
        advance(world, travelMs(2400 - 600));

        expect(world.state.confirmSlug).toBe("boom");
        expect(world.butt.lane).toBe(1);
    });

    it("opens nothing until the crossing is over, when dropped across the street", () => {
        const world = makeSidedWorld();
        world.walkToLandmark("boom");
        advance(world, CROSS_TIME * 1000 + 50);
        world.crossTo("far");
        world.crossTo("near");

        world.startDrag();
        world.updateDrag(2400, "far");
        world.endDrag();
        expect(world.state.confirmSlug).toBeNull();

        advance(world, CROSS_TIME * 1000 + 50);
        expect(world.butt.lane).toBe(0);
        expect(world.state.confirmSlug).toBeNull();
    });

    it("doesn't cross while a card is open", () => {
        const world = makeSidedWorld();
        world.openConfirm("sprout-pox");

        world.crossTo("near");

        expect(world.butt.side).toBe("far");
    });
});

describe("useGamesWorld start", () => {
    it("starts the butt where it is told, on that side", () => {
        const world = makeWorld({ start: { x: 1500, side: "near" } });

        expect(world.butt.x).toBe(1500);
        expect(world.butt.side).toBe("near");
        expect(world.butt.lane).toBe(LANES.near);
        // The camera follows it there.
        expect(world.butt.x - world.camera.x).toBeLessThanOrEqual(
            STAGE_W * SOFT_RIGHT
        );
    });

    it("starts at the road's start for a missing or junk start", () => {
        for (const start of [undefined, { x: "far" }, { side: "middle" }]) {
            const world = makeWorld({ start });
            expect(world.butt.x).toBe(260);
            expect(world.butt.side).toBe("far");
        }
    });

    it("comes back down to the road when it stops", () => {
        const world = makeWorld();
        world.setWalk(1);
        advance(world, 150);
        expect(world.butt.bob).toBeGreaterThan(0);

        world.stopWalk(1);
        world.step(DT);

        expect(world.butt.bob).toBe(0);
    });
});

describe("useGamesWorld other people", () => {
    function makeWorld(options) {
        const world = useGamesWorld(GAMES, options);
        world.setBounds(STAGE_W, STAGE_H);
        return world;
    }

    const friend = (to) => ({
        id: 2,
        name: "Friend",
        x: 1000,
        z: 0,
        lane: 0,
        facing: 1,
        moving: 0,
        ...to,
    });

    it("puts someone new where they say, and walks them on from there", () => {
        const world = makeWorld();
        world.setOthers([friend()]);
        expect(world.others[0]).toMatchObject({ id: 2, x: 1000, lane: 0 });

        world.setOthers([friend({ x: 1440, moving: 1 })]);
        world.step(DT);
        expect(world.others[0].x).toBeGreaterThan(1000);
        expect(world.others[0].walking).toBe(true);
        expect(world.others[0].facing).toBe(1);

        // Walking pace for a walk's worth of road: there in two seconds.
        advance(world, 2050);
        expect(world.others[0].x).toBe(1440);
    });

    it("takes the short way round the end of the road", () => {
        const world = makeWorld();
        const end = world.worldWidth.value;
        world.setOthers([friend({ x: end - 100 })]);

        world.setOthers([friend({ x: 100, moving: 1 })]);
        for (let i = 0; i < 60; i++) {
            world.step(DT);
            const { x } = world.others[0];
            expect(x > end - 200 || x < 200).toBe(true);
        }
        expect(world.others[0].x).toBe(100);
        expect(world.others[0].facing).toBe(1);
    });

    it("crosses the street to their side, and stops when they do", () => {
        const world = makeWorld();
        world.setOthers([friend()]);

        world.setOthers([friend({ lane: 1 })]);
        world.step(DT);
        expect(world.others[0].walking).toBe(true);
        advance(world, CROSS_TIME * 1000 + 50);

        expect(world.others[0].lane).toBe(1);
        expect(world.others[0].walking).toBe(false);
        expect(world.others[0].bob).toBe(0);
    });

    it("doesn't bob anyone under reduced motion", () => {
        const world = makeWorld({ isReducedMotion: () => true });
        world.setOthers([friend()]);
        world.setOthers([friend({ x: 1400, moving: 1 })]);

        advance(world, 500);

        expect(world.others[0].walking).toBe(true);
        expect(world.others[0].bob).toBe(0);
    });

    it("drops someone who's gone", () => {
        const world = makeWorld();
        world.setOthers([friend(), friend({ id: 3, name: "C" })]);

        world.setOthers([friend({ id: 3, name: "C" })]);

        expect(world.others.map((o) => o.id)).toEqual([3]);
    });
});

describe("useGamesWorld keeping up with other people", () => {
    it("keeps up with someone dragging faster than walking", () => {
        const world = useGamesWorld(GAMES, { othersEvery: 2 });
        world.setBounds(STAGE_W, STAGE_H);
        const at = (x) => ({
            id: 2,
            name: "Friend",
            x,
            z: 0,
            lane: 0,
            facing: 1,
            moving: 1,
        });
        world.setOthers([at(100)]);

        // 640px every 2s, as a drag at DRAG_SPEED sends it.
        for (const x of [740, 1380, 2020]) {
            world.setOthers([at(x)]);
            advance(world, 2000);
            expect(Math.abs(world.others[0].x - x)).toBeLessThan(15);
        }
    });
});

describe("useOthers in a room", () => {
    it("walks someone across the floor and back toward the wall", () => {
        const room = useOthers({ every: 2 });
        const at = (x, z, moving = 1) => ({
            id: 2,
            name: "Friend",
            x,
            z,
            lane: 0,
            facing: 1,
            moving,
        });
        room.set([at(100, 400)]);
        room.set([at(500, 100, 0)]);
        room.step(0.1);
        const [other] = room.others;
        expect(other.x).toBeGreaterThan(100);
        expect(other.z).toBeLessThan(400);
        expect(other.walking).toBe(true);

        for (let i = 0; i < 40; i += 1) room.step(0.1);
        expect(other).toMatchObject({ x: 500, z: 100, walking: false });
    });

    it("keeps the avatar they have, and changes it when they do (issue #208)", () => {
        const room = useOthers({ every: 2 });
        const at = (avatar) => ({
            id: 2,
            name: "Friend",
            avatar,
            x: 100,
            z: 400,
            lane: 0,
            facing: 1,
            moving: 0,
        });

        room.set([at(null)]);
        expect(room.others[0].avatar).toBeNull();

        room.set([at("bigears-7")]);
        expect(room.others[0].avatar).toBe("bigears-7");
    });

    const person = (more) => ({
        id: 2,
        name: "Friend",
        x: 100,
        z: 400,
        lane: 0,
        facing: 1,
        moving: 0,
        ...more,
    });

    it("is who their avatar says, the Butt when it's none (issue #252)", () => {
        const room = useOthers({ every: 2 });

        room.set([person({ avatar: "guster" })]);
        expect(room.others[0].cast).toBe("guster");

        room.set([person({ avatar: null })]);
        expect(room.others[0].cast).toBe("butt");
    });

    it("bobs the Butt as it walks, but not Guster, who bounces", () => {
        const room = useOthers({ every: 2 });
        const both = (x) => [
            person({ avatar: "butt", x, moving: 1 }),
            person({ id: 3, avatar: "guster", x, moving: 1 }),
        ];
        room.set(both(100));
        room.set(both(600));
        room.step(0.3);

        const [butt, guster] = room.others;
        expect(butt.lift).toBeGreaterThan(0);
        expect(guster.walking).toBe(true);
        expect(guster.lift).toBe(0);
    });
});

describe("useGamesWorld walking up to someone", () => {
    it("stops beside them on their side, opening nothing there", () => {
        const onArrive = vi.fn();
        const world = useGamesWorld(GAMES, { onArrive });
        world.setBounds(STAGE_W, STAGE_H);

        // Someone standing right at Sprout Pox, across the street.
        world.walkUpTo(600, "near");
        advance(world, 3000);

        expect(world.butt.x).toBe(600 - FOLLOW_GAP);
        expect(world.butt.side).toBe("near");
        expect(onArrive).not.toHaveBeenCalled();
        expect(world.state.confirmSlug).toBeNull();
    });

    it("stays put when already that close", () => {
        const world = useGamesWorld(GAMES);
        world.setBounds(STAGE_W, STAGE_H);
        const { x } = world.butt;

        world.walkUpTo(x + FOLLOW_GAP / 2, "far");
        advance(world, 1000);

        expect(world.butt.x).toBe(x);
    });

    it("still opens a landmark it's sent to afterwards", () => {
        const onArrive = vi.fn();
        const world = useGamesWorld(GAMES, { onArrive });
        world.setBounds(STAGE_W, STAGE_H);

        world.walkUpTo(900, "far");
        world.walkTo(600, "far");
        advance(world, 3000);

        expect(onArrive).toHaveBeenCalledOnce();
    });
});
