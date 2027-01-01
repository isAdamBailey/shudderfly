import { clamp } from "../composables/useGamesWorld.js";
import { groundZAtRow } from "../composables/projection.js";
import { jitter } from "@/utils/math";
import { own } from "@/utils/object";

/**
 * Where everything on the WebGL road goes, as pure numbers (issue #130). The
 * street is seen side-on from above and in front: from the back, the ridge,
 * a mid-distance row of trees and houses, the far side's buildings and its
 * pavement (where the roadside foods stand), the road, the near pavement, and
 * the near side's buildings and props. The Butt walks the pavement on either
 * side (its lanes). Everything is placed by the stage row it stands on, so
 * the street fills any stage the same way.
 *
 * World units are road px: the Butt's far lane is the plane z = 0, drawn at
 * 1 px per unit, so a road x is the same number it always was and
 * useGamesWorld's camera, deadzone and snap work unchanged.
 */

// Rows as fractions of the stage height, from the top.
export const ROWS = {
    horizon: 0.42, // where the ground meets the ridge
    mid: 0.44, // the mid-distance trees and houses' feet
    buildings: 0.5, // the far side's building fronts
    idlers: [0.52, 0.55, 0.58], // the roadside foods' feet, back to front
    far: 0.6, // the Butt's feet on the far pavement
    roadFar: 0.625, // the road's far kerb
    roadToot: 0.67, // a toot cloud drifting along the road
    manhole: 0.75, // the manholes, in the road's near half
    roadNear: 0.8, // the road's near kerb
    near: 0.86, // the Butt's feet on the near pavement
    nearBuildings: 0.95, // the near side's buildings and props
};

// The screen row level with the camera's eye: where the ground would meet
// the sky if it went on for ever. Lower gives the street more depth.
const EYE_ROW = 0.1;
// Focal length, in stage heights. Longer flattens the depth (the sides of
// buildings show less); shorter exaggerates it.
const FOCAL = 2.2;
// The ridge sits this many focal lengths away, so it scrolls at 1/4 of the
// road's speed, as the flat road's ridge did.
export const RIDGE_DEPTH = 4;
// The drifters (clouds, snow) ride with the camera this far away.
export const DRIFTER_DEPTH = 3;
// World units the camera shifts at full tilt peek. The lens shifts back by
// the same amount, so the Butt's plane holds still and the distance moves.
const PEEK = { x: 12, y: 6 };

// On-screen sizes, as the flat road's CSS clamp()s: [min px, share, max px]
// of the viewport's vmin (characters) or of the stage height (buildings,
// which have to fit between the sky and the street).
const SIZES = {
    butt: [62, 0.156, 106],
    idler: [32, 0.07, 52],
    building: [100, 0.24, 200], // far side, front wall
    nearBuilding: [70, 0.17, 140],
    mid: [36, 0.09, 80],
};
// A roof's height, as a share of its building's height to the eaves.
export const ROOF = 0.38;
// The sky a shaped building leaves over its spire, as a share of the stage
// height: it's never so tall that its top goes off the screen.
const SKY_ROOM = 0.05;
// A shaped building (streetGeometry.js FACADES) is this many times the
// plain one's width and height, and its `roof` (towers and spires) this
// share of its height above the eaves.
export const FACADE_SIZES = {
    // The cheeks over the waistband are half its height again.
    butt: { width: 1.6, height: 1.2, roof: 0.5 },
    gothic: { width: 1.8, height: 1.25, roof: 0.86 },
    haunted: { width: 1.6, height: 1.3, roof: 1.12 },
    // A tin can, taller than it's wide (so not as wide as the rest), its
    // lid's seam all that's over it.
    beans: { width: 1.25, height: 1.7, roof: 0.05 },
    // The billboard of games: its `roof` is the sign on top of the board.
    billboard: { width: 1.7, height: 1.3, roof: 0.24 },
};
// The flat road's drifter spots: rows and columns as stage shares, px size.
export const DRIFTERS = { count: 4, size: 38, drift: 60, period: 18 };

/** A share of `px`, clamped: [min px, share, max px]. */
export const screenSize = ([min, share, max], px) =>
    clamp(px * share, min, max);

/** The road's geometry for a stage `w` × `h` px, sizing characters by the
 * viewport's `vmin` px as the flat road's CSS did. */
export function roadLayout({ w, h, vmin }) {
    const focal = FOCAL * h;
    const eyeRow = EYE_ROW * h;
    const cameraY = (ROWS.far - EYE_ROW) * h;
    const base = { x: 0, y: cameraY, z: focal, focal, eyeRow, w, h };
    const zAt = (row) => groundZAtRow(base, row * h);
    /** px per world unit at depth z. */
    const scaleAt = (z) => focal / (focal - z);
    /** World units that come out at `px` on screen at depth z. */
    const units = (px, depth) => px / scaleAt(depth);

    const z = {
        horizon: zAt(ROWS.horizon),
        mid: zAt(ROWS.mid),
        buildings: zAt(ROWS.buildings),
        idlers: ROWS.idlers.map(zAt),
        far: 0,
        roadFar: zAt(ROWS.roadFar),
        roadNear: zAt(ROWS.roadNear),
        near: zAt(ROWS.near),
        nearBuildings: zAt(ROWS.nearBuildings),
        roadToot: zAt(ROWS.roadToot),
        manhole: zAt(ROWS.manhole),
        ridge: focal * (1 - RIDGE_DEPTH),
    };

    const sizes = {
        butt: screenSize(SIZES.butt, vmin),
        idlers: z.idlers.map((depth) =>
            units(screenSize(SIZES.idler, vmin), depth)
        ),
        building: units(screenSize(SIZES.building, h), z.buildings),
        nearBuilding: units(screenSize(SIZES.nearBuilding, h), z.nearBuildings),
        mid: units(screenSize(SIZES.mid, h), z.mid),
        // The tallest a far-side building may stand, roof and all.
        buildingTop: units((ROWS.buildings - SKY_ROOM) * h, z.buildings),
    };

    /** World units per screen px for an idler in `row`: useRoad hands the
     * idlers' toss offsets over in screen px. */
    const idlerPerPx = (row) => 1 / scaleAt(z.idlers[row]);

    /** The depth the Butt walks at in `lane` (0 far … 1 near). */
    const laneZ = (lane) => lane * z.near;

    /** Which side of the street a point on the ground at depth `depth` is. */
    const sideAt = (depth) => (depth > z.near / 2 ? "near" : "far");

    return {
        w,
        h,
        focal,
        eyeRow,
        cameraY,
        z,
        sizes,
        scaleAt,
        idlerPerPx,
        laneZ,
        sideAt,
    };
}

/** A building on the street, in world units: its front's middle at (x, z),
 * `width` × `height` to the eaves, `depth` back from the front, and `roof`
 * above the eaves. The far side's stand back from the road; the near side's
 * are smaller and face the camera. Sizes vary a little by x, the same every
 * visit. */
export function buildingBox(L, { x, side = "far", facade = null }) {
    const near = side === "near";
    const shaped = own(FACADE_SIZES, facade ?? "");
    const base =
        (near ? L.sizes.nearBuilding : L.sizes.building) *
        (0.9 + jitter(x) * 0.2);
    const plainWidth = base * (0.95 + jitter(x + 3) * 0.25);
    const height = shaped
        ? Math.min(
              base * shaped.height,
              (L.sizes.buildingTop ?? Infinity) / (1 + shaped.roof)
          )
        : base;
    const width = plainWidth * (shaped?.width ?? 1);
    return {
        x,
        z: near ? L.z.nearBuildings : L.z.buildings,
        width,
        height,
        depth: plainWidth * (near ? 0.45 : 0.7),
        roof: height * (shaped?.roof ?? ROOF),
    };
}

// The Butt's Garage on the road (issue #230, streetGeometry.js
// garageWing()), as shares of a far building's size: its door `door` wide
// and `doorHigh` tall with `jamb` of wall either side, its flat roof
// `high` up, `deep` as deep as the house it's joined onto and `overlap`
// of that house's width into its side, so no gap shows at its hem, and
// `back` units behind its front, so the two fronts don't fight.
export const GARAGE_WING = {
    door: 0.7,
    doorHigh: 0.38,
    jamb: 0.08,
    high: 0.62,
    deep: 0.85,
    overlap: 0.04,
    back: 3,
};

/** The Garage's wing for building box `onto` (the house's buildingBox()),
 * joined onto its side toward +x: a building box, with no roof over its
 * eaves, and its `door` { w, h }, in the middle of its front. Its x is
 * where the Garage is on the road, which depends on how wide the house is
 * drawn, so on the stage. */
export function garageBox(L, onto) {
    const base = L.sizes.building;
    const door = { w: base * GARAGE_WING.door, h: base * GARAGE_WING.doorHigh };
    const width = door.w + 2 * base * GARAGE_WING.jamb;
    const left = onto.x + onto.width * (0.5 - GARAGE_WING.overlap);
    return {
        x: left + width / 2,
        z: onto.z - GARAGE_WING.back,
        width,
        height: base * GARAGE_WING.high,
        depth: onto.depth * GARAGE_WING.deep,
        roof: 0,
        door,
    };
}

/** Each of `landmarks`' building boxes, in order: buildingBox() for one
 * of its own, or garageBox() for one joined onto another (`attachedTo`,
 * the other's `slug` or `id`), whatever x it says. Takes landmarks or the
 * road's interactables alike ({ x, side, facade, attachedTo }). */
export function landmarkBoxes(L, landmarks) {
    const idOf = (lm) => lm.slug ?? lm.id;
    const own = landmarks.map((lm) =>
        lm.attachedTo ? null : buildingBox(L, lm)
    );
    return landmarks.map((lm, i) => {
        if (!lm.attachedTo) return own[i];
        const onto = own[landmarks.findIndex((o) => idOf(o) === lm.attachedTo)];
        return garageBox(L, onto ?? buildingBox(L, lm));
    });
}

/** The projection.js camera for the road: following useGamesWorld's
 * camera.x (the left edge of the view on the Butt's plane), shifted by the
 * tilt peek (each -1..1). `butt` ({ x, z }) is where the Butt is: off the far
 * lane its depth magnifies its distance from the middle of the screen, so
 * the camera slides to keep it at the screen x the flat road (and
 * useGamesWorld's deadzone) would, and the peek holds its depth still. */
export function roadCamera(layout, cameraX, peekX = 0, peekY = 0, butt = null) {
    const dx = peekX * PEEK.x;
    const dy = -peekY * PEEK.y;
    const half = layout.w / 2;
    const scale = butt ? layout.scaleAt(butt.z) : 1;
    const centre = butt
        ? butt.x - (butt.x - cameraX - half) / scale
        : cameraX + half;
    return {
        x: centre + dx,
        y: layout.cameraY + dy,
        z: layout.focal,
        focal: layout.focal,
        // Shifted back as far as the peek moved the Butt, at its depth.
        eyeRow: layout.eyeRow - dy * scale,
        lensX: dx * scale,
        w: layout.w,
        h: layout.h,
    };
}
