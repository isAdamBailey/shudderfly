import {
    toView,
    viewSize,
    viewYaw,
    WALLS,
    wallBehind,
} from "../composables/views.js";
import { FOOTPRINTS } from "../three/footprints.js";

/**
 * Where a room goes on the stage, as pure numbers (issue #130). A room is a
 * dollhouse box with the wall nearest the camera taken away: the floor runs
 * `size.w` across and `size.d` from the back wall (z = 0) to the front wall
 * (z = d), seen straight on by the same level, lens-shifted camera as the road
 * (composables/projection.js). The walls fill the stage's height, so a
 * phone doesn't shrink a wide room down to a strip. `frame`, the width the
 * camera shows, sets how tall those walls are: every room the server sends
 * has the same one (GamesWorld::ROOM_FRAME), so the world is drawn at one
 * size; with none, as in tests, it's the room's width. A room wider than
 * the view scrolls as the Butt walks.
 *
 * The camera can face any of the room's walls (issue #183, `view` in
 * composables/views.js). Each is framed as the back wall is: the camera
 * stands in front of it, seeing it at the same size, over a band of floor
 * as deep as the room is from back to front (or the whole room, if that's
 * less), and pans along it if it's longer than the view.
 */

// How a door faces, inward off its wall: `back` is the far wall, `front`
// the one across from it (hidden while you face the back), `left` and
// `right` the ends. `x`/`z` is the step into the room, `turn` swings a
// card that faces +z around to face that way, as a camera facing that
// wall is turned (views.js).
const WALL_INSET = 3;
const FACING = {
    back: { x: 0, z: 1, turn: viewYaw({ wall: "back" }) },
    left: { x: 1, z: 0, turn: viewYaw({ wall: "left" }) },
    right: { x: -1, z: 0, turn: viewYaw({ wall: "right" }) },
    front: { x: 0, z: -1, turn: viewYaw({ wall: "front" }) },
};

/** Which way `wall` faces into the room (`back` when it doesn't say). */
export function wallFacing(wall) {
    return FACING[wall] ?? FACING.back;
}

/** How far `thing` stands out from the wall it names in a room `size`
 * ({ w, d }) across, or from the back wall if it names none. */
export function offWall(thing, size) {
    const wall = WALLS.includes(thing.wall) ? thing.wall : "back";
    return toView({ wall, size }, { x: thing.x, z: thing.z ?? 0 }).z;
}

/** Whether `thing` hangs up a wall in a room `size` across: off the
 * floor, against the wall it names (the back if it names none). */
export function hungUp(thing, size) {
    return (thing.y ?? 0) > 0 && !offWall(thing, size);
}

// How far out from a wall a thing up off the floor still belongs to it,
// units: hung on it, or standing on what's built against it (a counter, a
// mantel, a sconce's bracket).
export const WALL_REACH = 60;

/** The wall `thing` is on in a room `size` ({ w, d }) across: its own
 * `wall`, the one it goes `against` (out in the room but part of what's
 * built on that wall: the auditorium's curtain and spotlights, over its
 * stage), or for a thing up off the floor, the wall it's within WALL_REACH
 * of; null for a thing standing in the room. */
export function wallOf(thing, size) {
    if (thing.wall) return thing.wall;
    if (thing.against) return thing.against;
    if (!((thing.y ?? 0) > 0)) return null;
    const [wall, gap] = nearestWall(thing, size);
    return gap <= WALL_REACH ? wall : null;
}

/** The wall nearest `thing` in a room `size` across, and how far it is:
 * [wall, gap]. */
function nearestWall(thing, { w, d }) {
    const z = thing.z ?? 0;
    const gaps = [
        ["back", z],
        ["front", d - z],
        ["left", thing.x],
        ["right", w - thing.x],
    ];
    return gaps.reduce((near, next) => (next[1] < near[1] ? next : near));
}

/** The wall to face to see `thing` in a room `size` across: the one it's
 * on, or for a thing standing in the room, the nearest,
 * whose floor in view (viewBand()) it's always on. */
export function wallToFace(thing, size) {
    const wall = wallOf(thing, size);
    return WALLS.includes(wall) ? wall : nearestWall(thing, size)[0];
}

/** How deep the floor in view runs from `wall` in a room `size` ({ w, d })
 * across: as deep as the room is from back to front, or the whole room if
 * that's less (facing an end wall of a long hall, the rest is behind the
 * camera, cut away). */
export function viewBand(size, wall) {
    return Math.min(size.d, viewSize({ wall, size }).d);
}

/** Whether `thing` is seen by a camera facing `view`'s wall over a floor
 * `band` deep: not on the wall behind the camera, nor standing nearer than
 * the floor in view (cut away). */
export function inView(thing, view, band) {
    if (wallOf(thing, view.size) === wallBehind(view.wall)) return false;
    return toView(view, { x: thing.x, z: thing.z ?? 0 }).z <= band;
}

/** Whether `thing` is flat on its wall with a picture laid over it in
 * the overlay: a picture, a photo, a TV. */
const flat = (thing) => Boolean(thing.image || thing.screen);

/** Whether flat `thing` is seen face on by a camera facing `view`'s wall:
 * it's on that wall, or (standing in the room) faces out as the back
 * wall's things do (itemPose()) and the camera faces the back. */
export function faceOn(thing, view) {
    return (wallOf(thing, view.size) ?? "back") === view.wall;
}

/** Whether `thing` has its overlay (a button, a picture) facing `view`'s
 * wall over a floor `band` deep: it's in view (inView()), and a flat one
 * faces the camera. Seen edge on from a wall beside it, a flat thing's
 * picture would float flat over the room, so it's left out there. */
export function overlaid(thing, view, band) {
    if (flat(thing) && !faceOn(thing, view)) return false;
    return inView(thing, view, band);
}

/** Whether `thing`'s gold name (itemBox() `titled`) shows facing
 * `view`'s wall: the name is drawn flat over the canvas, so one on a wall
 * beside the camera, seen side on, would float flat across the room
 * instead of lying on it. It shows over a thing standing in the room, and
 * over one on the faced wall. */
export function titleShown(thing, view) {
    const wall = wallOf(thing, view.size);
    return wall === null || wall === view.wall;
}

/** Where `item` is drawn: on its wall, a hair into the room, turned to
 * face inward. Floor things take the back wall's facing, which only nudges
 * them forward. */
export function itemPose(item) {
    const face = wallFacing(item.wall);
    return {
        x: item.x + face.x * WALL_INSET,
        y: item.y ?? 0,
        z: (item.z ?? 0) + face.z * WALL_INSET,
        turn: face.turn,
    };
}

/** Point [x, y, z] in `item`'s own space (built facing +z, its middle on
 * x = 0, as a card on the back wall would be) in the room, posed on its
 * wall as itemPose() poses it. */
export function itemPoint(item, [x, y, z]) {
    const pose = itemPose(item);
    const cos = Math.cos(pose.turn);
    const sin = Math.sin(pose.turn);
    return {
        x: pose.x + x * cos + z * sin,
        y: pose.y + y,
        z: pose.z - x * sin + z * cos,
    };
}

/** Room point `at` ({ x, z }) in `item`'s own space: itemPoint() undone. */
export function itemLocal(item, at) {
    const pose = itemPose(item);
    const cos = Math.cos(pose.turn);
    const sin = Math.sin(pose.turn);
    const dx = at.x - pose.x;
    const dz = at.z - pose.z;
    return { x: dx * cos - dz * sin, z: dx * sin + dz * cos };
}

// Focal length in stage heights: a little shorter than the road's, so the
// room's side walls and floor show their depth.
const FOCAL = 1.6;
// The walls' height, as a share of the width the camera frames.
const WALL_HEIGHT = 0.5;
// The camera's eye, as a share of the walls' height.
const EYE = 0.75;
// How much of the stage the room may fill: the row of the floor's front
// edge, and the space left above the back wall.
const FIT = { floorRow: 0.95, top: 0.06 };

// Things in a room, in world units.
export const ROOM_SIZES = {
    butt: 135,
    door: { width: 120, height: 210 },
    // An open doorway (doorway.js): wider than a door, and framed.
    doorway: { width: 180, height: 230 },
    toy: 80,
};

// A spiral staircase (staircase.js), in world units: its treads' reach
// round the pole, how much further its rail or collar reaches (`over`),
// how far its treads stand off its wall, and its treads, one turn.
export const STAIRS = { radius: 75, over: 10, gap: 10, treads: 12 };

/** How far a spiral staircase reaches into the room off its wall, rail and
 * collar and all (and, as it's round, how far it runs along it: its
 * width). */
export const STAIRS_REACH = STAIRS.gap + 2 * STAIRS.radius + STAIRS.over;

/** How far from a wall with stairs the Butt keeps: clear of the spiral. */
export const STAIRS_CLEARANCE = STAIRS_REACH + ROOM_SIZES.butt / 2;

/** How tall a room's walls are, in world units: set by the width the camera
 * frames, so a long hall is no taller than the part of it on screen. */
export function wallHeightOf(room) {
    return (room.frame ?? room.size.w) * WALL_HEIGHT;
}

/** The room scene `room` ({ size: { w, d }, frame? }) on a stage `w` × `h`
 * px, facing `wall` (back unless it says): { camera, wallHeight, band,
 * pan }. `band` is how deep the floor in view runs from that wall.
 * `pan` is how far the camera may look along that wall ({ min, max } x in
 * the view's frame) and `slack`, how far the Butt walks from the middle
 * before the view scrolls. A wall narrower than the view stays put. */
export function roomLayout(room, { w, h }, wall = "back") {
    const view = { wall, size: room.size };
    const width = viewSize(view).w;
    const depth = viewBand(room.size, wall);
    const wallHeight = wallHeightOf(room);
    const eyeY = wallHeight * EYE;
    const focal = FOCAL * h;

    // px per unit at the front edge, from the wall height. Fitting the
    // width instead would shrink every door on a phone. The back wall is
    // further, so smaller, and still on screen.
    const front = ((FIT.floorRow - FIT.top) * h) / wallHeight;

    const camera = {
        x: width / 2,
        y: eyeY,
        z: depth + focal / front,
        focal,
        eyeRow: FIT.floorRow * h - eyeY * front,
        w,
        h,
        view,
    };

    // Half the width on screen at the front edge, the narrowest the view
    // gets. A room narrower than that has nowhere to scroll to.
    const half = ((w / 2) * (camera.z - depth)) / focal;
    const scrolls = half * 2 < width - 1;

    return {
        wallHeight,
        camera,
        band: depth,
        // The Butt stays in the middle 30% of the screen as the view
        // scrolls, as on the road (SOFT_LEFT / SOFT_RIGHT), so a phone has
        // room for a finger ahead of it.
        pan: scrolls
            ? { min: half, max: width - half, slack: half * 0.3 }
            : { min: width / 2, max: width / 2, slack: 0 },
    };
}

/** `layout`'s camera aimed at `lookX` along the wall it faces, kept inside
 * the room. */
export function roomCamera(layout, lookX) {
    const x = Math.min(layout.pan.max, Math.max(layout.pan.min, lookX));
    if (x === layout.camera.x) return layout.camera;
    return { ...layout.camera, x };
}

/** Where the camera looks after the Butt moves to `buttX`: it stays put
 * while the Butt is within `slack` of the middle, then follows, and never
 * looks past either end of the room. */
export function roomLook(pan, lookX, buttX) {
    let next = lookX;
    if (buttX < lookX - pan.slack) next = buttX + pan.slack;
    else if (buttX > lookX + pan.slack) next = buttX - pan.slack;
    return Math.min(pan.max, Math.max(pan.min, next));
}

/** How an interactable is drawn and covered, in world units: { width,
 * height } (its glyph is `height` tall) and whether its button carries an
 * arched gold title, as the road's landmarks do. A door is a doorway
 * (wider and open with `open`), never titled (three/roomDoor.js or
 * doorSign.js shows where it goes); the Garage's way out is its door's
 * `opening` { w, h }; anything else is `size` tall (ROOM_SIZES.toy if it
 * says nothing) and as wide, or as wide as its model's footprint
 * (three/footprints.js: a tall fridge), a TV's `screen` { w, h }, or a
 * picture's `image` { w, h }, titled if it leads somewhere (a game) or
 * says `titled`. A staircase's button covers the spiral, or is its arrow
 * pinned to the stage's edge (staircase.js stairsButton()). */
export function itemBox(item) {
    const titled = item.titled ?? item.type === "game";
    if (item.open) return { ...ROOM_SIZES.doorway, titled };
    // The way through the Garage's door covers its opening.
    if (item.opening)
        return { width: item.opening.w, height: item.opening.h, titled };
    if (item.type === "door") return { ...ROOM_SIZES.door, titled };
    if (item.screen)
        return { width: item.screen.w, height: item.screen.h, titled };
    if (item.image)
        return { width: item.image.w, height: item.image.h, titled };
    const size = item.size ?? ROOM_SIZES.toy;
    const across = FOOTPRINTS[item.model]?.w ?? 1;
    return { width: size * across, height: size, titled };
}
