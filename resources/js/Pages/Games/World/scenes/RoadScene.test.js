import * as THREE from "three";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createCastKit } from "@/Components/Games/Cast/three/castMesh.js";
import { worldNight, worldTheme } from "../three/themes.js";
import { createRoadScene } from "./RoadScene.js";
import { buildingBox, roadCamera, roadLayout } from "./roadLayout.js";

const createCanvas = () => ({ width: 1, height: 1, getContext: () => null });

const landmarks = [
    { slug: "sprout-pox", x: 600, side: "far", landmark: "🏥" },
    { slug: "boom", x: 1500, side: "far", cast: "toilet" },
];
const idlers = [
    { slug: "sprout-pox", cast: "blueberries", x: 340, row: 0, phase: 0 },
    { slug: "boom", cast: "grapes", x: 1240, row: 1, phase: 0.37 },
];

function view(L, overrides = {}) {
    return {
        camera: roadCamera(L, 0),
        butt: { x: 260, facing: 1, lane: 0 },
        buttLift: 0,
        idlers: idlers.map((i) => ({ ...i, dx: 0, lift: 0, tilt: 0 })),
        near: null,
        hovered: null,
        reduced: false,
        ...overrides,
    };
}

let spy;
beforeEach(() => {
    // jsdom has no 2D canvas for the sky, ridge and road textures.
    spy = vi
        .spyOn(HTMLCanvasElement.prototype, "getContext")
        .mockReturnValue(null);
});
afterEach(() => spy.mockRestore());

function build(theme = "", { onSound, cast } = {}) {
    const kit = createCastKit(THREE, { createCanvas, onSound });
    const road = createRoadScene(THREE, kit, {
        cast,
        theme: worldTheme(theme),
        landmarks,
        idlers,
    });
    const L = roadLayout({ w: 1000, h: 700, vmin: 700 });
    road.layout(L, 2200);
    return { road, L, kit };
}

describe("the road's scene graph", () => {
    it("lights the street with one shadow-casting light", () => {
        const { road } = build();
        const lights = [];
        road.scene.traverse((o) => {
            if (o.isLight && o.castShadow) lights.push(o);
        });

        expect(lights).toHaveLength(1);
        expect(road.landmarkPuppet("boom")).toBeDefined();
        expect(
            road.butt.group.getObjectByProperty("castShadow", true)
        ).toBeDefined();
    });

    it("stays inside the draw-call budget", () => {
        // The full road: six landmarks over 5800 road px.
        const kit = createCastKit(THREE, { createCanvas });
        const six = Array.from({ length: 6 }, (_, i) => ({
            slug: `game-${i}`,
            x: 600 + i * 900,
            side: "far",
            landmark: "🏥",
        }));
        const road = createRoadScene(THREE, kit, {
            theme: worldTheme("fireworks"),
            landmarks: six,
            idlers: six.map((lm, i) => ({
                slug: lm.slug,
                cast: "apple",
                x: lm.x - 260,
                row: i % 3,
                phase: 0,
            })),
        });
        road.layout(roadLayout({ w: 1000, h: 700, vmin: 700 }), 5800);
        let meshes = 0;
        road.scene.traverse((o) => {
            if (o.isMesh && o.visible) meshes += 1;
        });

        // Issue #130: ≤ ~100 draw calls a scene. Each mesh is at most one.
        expect(meshes).toBeLessThanOrEqual(100);
    });

    it("stands landmarks and idlers at their road x and row depth", () => {
        const { road, L } = build();
        road.sync(view(L), 0);

        // A cast landmark stands at its building's door.
        const toilet = road.landmarkPuppet("boom").group.position;
        const front = buildingBox(L, { x: 1500 }).z;
        expect(toilet.x).toBe(1500);
        expect(toilet.z).toBeGreaterThan(front);
        expect(toilet.z).toBeLessThan(L.z.idlers[0]);
        // Any other landmark is its building's sign, up on its front.
        const sign = road.landmarkPuppet("sprout-pox").group.position;
        expect(sign.y).toBeGreaterThan(0);
        expect(sign.z).toBeCloseTo(buildingBox(L, { x: 600 }).z + 2);
        expect(road.butt.group.position.toArray()).toEqual([260, 0, 0]);
    });

    it("hangs a cast member over its building's door, as the sign", () => {
        const kit = createCastKit(THREE, { createCanvas });
        const road = createRoadScene(THREE, kit, {
            theme: worldTheme(""),
            landmarks: [
                {
                    slug: "guster-house",
                    x: 600,
                    side: "far",
                    cast: "guster",
                    item: { type: "door", door: "guster" },
                },
            ],
            idlers: [],
        });
        const L = roadLayout({ w: 1000, h: 700, vmin: 700 });
        road.layout(L, 2200);
        road.sync(view(L, { idlers: [] }), 0);

        const box = buildingBox(L, { x: 600 });
        const sign = road.landmarkPuppet("guster-house");
        const guster = sign.group.position;
        // Above the door, which is 0.4 of the building tall.
        expect(guster.y).toBeGreaterThan(box.height * 0.4);
        // Out from the wall by as far as he reaches behind, so his solid
        // body doesn't sink into it.
        const size = Math.min(box.width, box.height) * 0.42;
        expect(sign.back).toBeGreaterThan(0);
        expect(guster.z).toBeCloseTo(box.z + 2 + size * sign.back);
        // Up on the wall, he casts no shadow.
        const casting = [];
        road.landmarkPuppet("guster-house").group.traverse((o) => {
            if (o.isMesh && o.visible && o.castShadow) casting.push(o);
        });
        expect(casting).toEqual([]);
    });

    it("walks the Butt across the street by its lane", () => {
        const { road, L } = build();
        road.sync(view(L, { butt: { x: 260, facing: 1, lane: 1 } }), 0);

        expect(road.butt.group.position.z).toBeCloseTo(L.z.near);
        expect(L.z.near).toBeGreaterThan(L.z.roadNear);
    });

    it("carries an idler as far as the finger did on screen", () => {
        const { road, L } = build();
        road.sync(
            view(L, {
                idlers: idlers.map((i) => ({
                    ...i,
                    dx: 50,
                    lift: 30,
                    tilt: 10,
                })),
            }),
            0
        );

        let blueberries;
        road.scene.traverse((o) => {
            if (
                !blueberries &&
                o.isGroup &&
                o.position.x > 340 &&
                o.position.x < 500
            ) {
                blueberries = o;
            }
        });
        const scale = L.scaleAt(L.z.idlers[0]);
        expect(blueberries.position.x).toBeCloseTo(340 + 50 / scale);
    });

    it("follows the camera, and redraws only when something changed", () => {
        const { road, L } = build();
        const reduced = view(L, { reduced: true });

        expect(road.sync(reduced, 0)).toBe(true);
        expect(road.sync(reduced, 0.016)).toBe(false);

        const moved = { ...reduced, camera: roadCamera(L, 100) };
        expect(road.sync(moved, 0.016)).toBe(true);
        expect(road.camera.position.x).toBe(100 + 500);
    });

    it("cycles the butt's legs while it walks the street", () => {
        const { road, L } = build();
        road.sync(view(L), 0);
        const leg =
            road.butt.group.getObjectByName("butt").userData.meshes.legs[0];
        const planted = leg.position.x;

        road.sync(
            view(L, { butt: { x: 300, facing: 1, lane: 0, vx: 220 } }),
            0.1
        );
        expect(leg.position.x).not.toBeCloseTo(planted);

        road.sync(
            view(L, {
                reduced: true,
                butt: { x: 320, facing: 1, lane: 0, vx: 220 },
            }),
            0.1
        );
        expect(leg.position.x).toBeCloseTo(planted);
    });

    it("bounces Guster along, and only slides him under reduced motion", () => {
        const { road, L } = build("", { cast: "guster" });
        road.sync(view(L), 0);
        expect(road.butt.group.getObjectByName("guster")).toBeDefined();
        expect(road.butt.group.getObjectByName("butt")).toBeUndefined();
        const standing = road.butt.body.position.y;

        const walking = { butt: { x: 300, facing: 1, lane: 0, vx: 220 } };
        road.sync(view(L, walking), 0.4);
        expect(road.butt.body.position.y).toBeGreaterThan(standing + 15);

        road.sync(view(L, { ...walking, reduced: true }), 0.1);
        expect(road.butt.body.position.y).toBe(standing);
        expect(road.butt.group.position.x).toBe(300);
    });

    it("redraws a walk under reduced motion, when only positions change", () => {
        const { road, L } = build();
        const still = view(L, { reduced: true });
        road.sync(still, 0);
        expect(road.sync(still, 0.016)).toBe(false);

        const walked = { ...still, butt: { x: 280, facing: 1, lane: 0 } };
        expect(road.sync(walked, 0.016)).toBe(true);
        expect(road.butt.group.position.x).toBe(280);
    });

    it("grows the landmark the Butt is at", () => {
        const { road, L } = build();
        road.sync(view(L, { near: "boom" }), 1);

        expect(road.landmarkPuppet("boom").group.scale.x).toBeCloseTo(1.12);
        expect(road.landmarkPuppet("sprout-pox").group.scale.x).toBe(1);
    });

    it("takes its drifters from the seasonal theme", () => {
        const glyphs = (root) => {
            const found = new Set();
            root.traverse((o) => {
                if (o.isMesh && o.material.alphaTest) found.add(o.material);
            });
            return found;
        };
        const everyday = build("");
        // One material per glyph, so the drifters share the cloud's.
        const [cloud] = glyphs(everyday.kit.emojiMesh("☁️").group);

        expect(glyphs(everyday.road.camera).has(cloud)).toBe(true);
        expect(everyday.road.camera.getObjectByName("snowfall")).toBe(
            undefined
        );
        // Christmas has real snow instead.
        expect(glyphs(build("christmas").road.camera).size).toBe(0);
    });

    describe("Guster's can of magic beans", () => {
        function can({ reduced = false } = {}) {
            const kit = createCastKit(THREE, { createCanvas });
            const road = createRoadScene(THREE, kit, {
                theme: worldTheme(""),
                landmarks: [
                    {
                        slug: "guster-house",
                        x: 600,
                        side: "far",
                        cast: "guster",
                        item: { type: "door", door: "guster", facade: "beans" },
                    },
                ],
                idlers: [],
                words: { beans: "Magic Beans" },
            });
            const L = roadLayout({ w: 1000, h: 700, vmin: 700 });
            road.layout(L, 2200);
            road.sync(view(L, { idlers: [], reduced }), 0);
            return { road, L };
        }
        const dust = (road) => road.scene.getObjectByName("pixie-dust");
        const specks = (road) =>
            dust(road).children.flatMap((o) =>
                o.isPoints ? [...o.geometry.attributes.position.array] : []
            );
        const turn = (road) =>
            road.scene.getObjectByName("pixie-dust-burst").rotation.z;

        it("wraps a painted label round it", () => {
            const { road } = can();
            const labels = road.scene.getObjectsByProperty(
                "name",
                "facade-label"
            );

            expect(labels).toHaveLength(1);
            expect(labels[0].material.map).toBeTruthy();
            expect(labels[0].geometry.attributes.uv).toBeDefined();
            // Painted for the can alone: no other front has a label.
            expect(
                build().road.scene.getObjectByName("facade-label")
            ).toBeUndefined();
        });

        it("swirls its pixie dust round it, still under reduced motion", () => {
            const { road, L } = can();
            const box = buildingBox(L, { x: 600, facade: "beans" });
            expect(dust(road).position.x).toBe(600);
            expect(dust(road).position.z).toBe(box.z);

            const [before, turned] = [specks(road), turn(road)];
            road.sync(view(L, { idlers: [] }), 0.5);
            expect(specks(road)).not.toEqual(before);
            expect(turn(road)).not.toBe(turned);

            const [still, held] = [specks(road), turn(road)];
            road.sync(view(L, { idlers: [], reduced: true }), 0.5);
            expect(specks(road)).toEqual(still);
            expect(turn(road)).toBe(held);
        });

        it("hangs Guster in the gingham, over his door", () => {
            const { road, L } = can();
            const box = buildingBox(L, { x: 600, facade: "beans" });
            const guster = road.landmarkPuppet("guster-house").group.position;

            expect(guster.y).toBeCloseTo(box.height * 0.45);
        });

        it("gives no other building any dust", () => {
            const { road } = build();
            expect(dust(road)).toBeUndefined();
        });
    });

    it("lets the snow fall at Christmas, and holds it still under reduced motion", () => {
        const { road, L } = build("christmas");
        const layers = road.camera.children.filter((o) => o.isPoints);
        expect(layers).toHaveLength(2);
        const heights = () =>
            layers.flatMap((p) => [...p.geometry.attributes.position.array]);

        road.sync(view(L), 0);
        const before = heights();
        road.sync(view(L), 0.5);
        expect(heights()).not.toEqual(before);

        const still = heights();
        road.sync(view(L, { reduced: true }), 0.5);
        expect(heights()).toEqual(still);
    });

    it("strings lights along the eaves at Christmas, brighter at night", () => {
        const bulbs = (road) => {
            let found = null;
            road.scene.traverse((o) => {
                if (
                    o.isMesh &&
                    o.material.isMeshBasicMaterial &&
                    o.material.vertexColors
                ) {
                    found = o.material;
                }
            });
            return found;
        };
        expect(bulbs(build("").road)).toBe(null);

        const { road, L } = build("christmas");
        const material = bulbs(road);
        const day = material.color.r;
        road.setNight(true);
        road.sync(view(L, { reduced: true }), 0);
        expect(material.color.r).toBeGreaterThan(day);
    });

    it("frees what it made, and leaves the kit's shared materials", () => {
        const { road, kit } = build();
        const shared = road.butt.group.getObjectByProperty(
            "castShadow",
            true
        ).material;
        const sharedDispose = vi.spyOn(shared, "dispose");
        let ground;
        road.scene.traverse((o) => {
            if (!ground && o.isMesh && o.receiveShadow) ground = o;
        });
        const groundDispose = vi.spyOn(ground.material, "dispose");

        road.dispose();

        expect(groundDispose).toHaveBeenCalled();
        expect(sharedDispose).not.toHaveBeenCalled();
        kit.dispose();
        expect(sharedDispose).toHaveBeenCalled();
    });

    it("fades a near-side building while the Butt is behind it", () => {
        const kit = createCastKit(THREE, { createCanvas });
        const road = createRoadScene(THREE, kit, {
            theme: worldTheme(""),
            landmarks: [{ slug: "shop", x: 600, landmark: "🏪", side: "near" }],
            idlers: [],
        });
        const L = roadLayout({ w: 1000, h: 700, vmin: 700 });
        road.layout(L, 2200);
        const sign = road.landmarkPuppet("shop");
        // Opaque on the shared material; a see-through copy while faded.
        const material = () =>
            road.scene.getObjectByName("near-side").children[0].material;
        const at = (x, lane) =>
            view(L, {
                butt: { x, facing: 1, lane },
                idlers: [],
                reduced: true,
            });

        road.sync(at(600, 0), 0);
        const opaque = material();
        expect(opaque.transparent).toBe(false);

        road.sync(at(600, 1), 0);
        expect(material().transparent).toBe(true);
        expect(material().opacity).toBeLessThan(0.5);
        expect(sign.group.visible).toBe(false);

        // However far it goes at once (a focus jump, the road wrapping).
        road.sync(at(5000, 1), 0);
        expect(material()).toBe(opaque);
        expect(sign.group.visible).toBe(true);
    });

    it("puts a faded house's lights back on their shared material", () => {
        const kit = createCastKit(THREE, { createCanvas });
        const road = createRoadScene(THREE, kit, {
            theme: worldTheme("christmas"),
            landmarks: [{ slug: "shop", x: 600, landmark: "🏪", side: "near" }],
            idlers: [],
        });
        const L = roadLayout({ w: 1000, h: 700, vmin: 700 });
        road.layout(L, 2200);
        const meshes = road.scene.getObjectByName("near-side").children;
        const shared = meshes.map((m) => m.material);
        const at = (lane) =>
            view(L, {
                butt: { x: 600, facing: 1, lane },
                idlers: [],
                reduced: true,
            });

        expect(shared.some((m) => m.isMeshBasicMaterial)).toBe(true);
        road.sync(at(1), 0);
        expect(meshes.every((m) => m.material.transparent)).toBe(true);
        road.sync(at(0), 0);
        expect(meshes.map((m) => m.material)).toEqual(shared);
    });

    it("ducks the manhole's cockroach while the Butt is near", () => {
        const { road, L } = build();
        const roach = road.scene.getObjectByName("manhole-cockroach");
        const manholeX = roach.position.x;
        // The puppet's lift group, under its contact shadow.
        const lift = () => roach.children[1].position.y;

        road.sync(view(L, { reduced: true }), 0);
        expect(lift()).toBe(0);
        road.sync(
            view(L, {
                reduced: true,
                butt: { x: manholeX, facing: 1, lane: 0 },
            }),
            0
        );
        expect(lift()).toBeLessThan(0);
    });

    it("brings the cockroach back up while it's still on a phone's screen", () => {
        const { road } = build();
        const L = roadLayout({ w: 375, h: 600, vmin: 375 });
        road.layout(L, 2200);
        const roach = road.scene.getObjectByName("manhole-cockroach");
        const lift = () => roach.children[1].position.y;
        const butt = (dx) =>
            road.sync(
                view(L, {
                    reduced: true,
                    butt: { x: roach.position.x + dx, facing: 1, lane: 0 },
                }),
                0
            );

        butt(30);
        expect(lift()).toBeLessThan(0);
        // A third of a phone's width away: both on screen, and it's up.
        butt(120);
        expect(lift()).toBeCloseTo(0);
    });

    it("hisses once as the cockroach pops back up behind the Butt", () => {
        const onSound = vi.fn();
        const { road, L } = build("", { onSound });
        const hisses = () => onSound.mock.calls.length;
        const roach = road.scene.getObjectByName("manhole-cockroach");
        const butt = (dx) =>
            road.sync(
                view(L, {
                    reduced: true,
                    butt: { x: roach.position.x + dx, facing: 1, lane: 0 },
                }),
                0
            );

        butt(-400);
        expect(hisses()).toBe(0);
        butt(0); // ducks
        butt(400); // walked past: back up
        butt(500);
        expect(hisses()).toBe(1);
    });

    it("falls to night with dark mode: lit windows under a dimmer light", () => {
        const kit = createCastKit(THREE, { createCanvas });
        const road = createRoadScene(THREE, kit, {
            theme: worldTheme(""),
            nightTheme: worldNight(""),
            landmarks,
            idlers,
        });
        const L = roadLayout({ w: 1000, h: 700, vmin: 700 });
        road.layout(L, 2200);
        const key = road.scene.getObjectsByProperty(
            "isDirectionalLight",
            true
        )[0];
        let glass;
        road.scene.traverse((o) => {
            if (
                o.isMesh &&
                o.material.emissive &&
                o.material.roughness === 0.3
            ) {
                glass = o.material;
            }
        });
        const daylight = key.intensity;
        road.sync(view(L), 0);
        expect(glass.emissiveIntensity).toBe(0);

        road.setNight(true);
        // Eases over about 300 ms.
        expect(road.sync(view(L), 0.1)).toBe(true);
        expect(key.intensity).toBeLessThan(daylight);
        expect(key.intensity).toBeGreaterThan(worldNight("").key.intensity);
        road.sync(view(L), 0.5);
        expect(key.intensity).toBeCloseTo(worldNight("").key.intensity);
        expect(glass.emissiveIntensity).toBeGreaterThan(0);

        road.setNight(false);
        road.sync(view(L, { reduced: true }), 0.01);
        expect(key.intensity).toBeCloseTo(daylight);
        expect(glass.emissiveIntensity).toBe(0);
    });

    it("can start at night", () => {
        const kit = createCastKit(THREE, { createCanvas });
        const road = createRoadScene(THREE, kit, {
            theme: worldTheme("christmas"),
            nightTheme: worldNight("christmas"),
            night: true,
            landmarks,
            idlers,
        });
        const key = road.scene.getObjectsByProperty(
            "isDirectionalLight",
            true
        )[0];

        expect(key.intensity).toBe(worldNight("christmas").key.intensity);
    });

    it("lets off no fireworks under reduced motion", () => {
        const { road, L } = build("fireworks");
        const flash = road.scene.children.filter((o) => o.isHemisphereLight)[1];

        road.sync(view(L), 5);
        expect(flash.intensity).toBeGreaterThan(0);
        road.sync(view(L, { reduced: true }), 0.016);
        expect(flash.intensity).toBe(0);
    });
});
