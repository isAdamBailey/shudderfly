import { canvasTexture } from "../three/useWorldRenderer.js";
import { leadsOut, placeSign } from "./exitSign.js";

/**
 * A name board over every door that shows nothing else of where it goes
 * (signed()): the Library's category doorways, whose rooms are only names.
 * Hung on its wall as the EXIT sign is (exitSign.js), so it lies flat on
 * the wall from any side rather than floating over the room as a title
 * would. Wood with the name painted on it in gold, lit like the room.
 * `THREE` is passed in, as in the other scene modules.
 */

// In world units: the board's size, and how far over the door's top it hangs.
export const DOOR_SIGN = { width: 190, height: 44, depth: 6, gap: 22 };

const WOOD = "#5b3418";
const FACE = "#3b2010";
const PAINT = "#fcd34d";
// The canvas each board's name is painted on, as wide as the board is.
const PX = {
    w: 512,
    h: Math.round((512 * DOOR_SIGN.height) / DOOR_SIGN.width),
};

/** Whether door `item` in `room` needs its name on a board: it leads in
 * somewhere and doesn't look like it (no `look` or `model` of its own).
 * The way out and stairs plainly lead away. */
export function signed(room, item) {
    return (
        item.type === "door" &&
        !item.stairs &&
        !item.look &&
        !item.model &&
        !leadsOut(room, item)
    );
}

/** Paints `name` on a board's face in `ctx`, as big as fits. */
export function paintName(ctx, name) {
    ctx.fillStyle = FACE;
    ctx.fillRect(0, 0, PX.w, PX.h);
    const most = PX.h * 0.62;
    ctx.font = `800 ${most}px sans-serif`;
    const size = Math.min(
        most,
        (most * (PX.w - 40)) / ctx.measureText(name).width
    );
    ctx.font = `800 ${size}px sans-serif`;
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.fillStyle = PAINT;
    ctx.fillText(name, PX.w / 2, PX.h / 2 + size * 0.05);
}

/** The boards over `room`'s signed doors, as a group to add to the scene,
 * with each door's board in `signs` (door → board); `dispose()` frees
 * them. */
export function doorSigns(THREE, room) {
    const group = new THREE.Group();
    const signs = new Map();
    const doors = room.interactables.filter((item) => signed(room, item));
    if (doors.length === 0) return { group, signs, dispose() {} };

    const { width, height, depth } = DOOR_SIGN;
    const board = new THREE.BoxGeometry(width + 8, height + 8, depth);
    const boardMaterial = new THREE.MeshStandardMaterial({
        color: WOOD,
        roughness: 0.7,
    });
    const face = new THREE.PlaneGeometry(width, height);
    const own = [];

    for (const door of doors) {
        const texture = canvasTexture(THREE, PX.w, PX.h, (ctx) =>
            paintName(ctx, door.label ?? "")
        );
        const material = new THREE.MeshStandardMaterial({
            map: texture,
            roughness: 0.6,
        });
        own.push(texture, material);
        const sign = new THREE.Group();
        const named = new THREE.Mesh(face, material);
        named.position.z = depth / 2 + 0.5;
        const wood = new THREE.Mesh(board, boardMaterial);
        wood.castShadow = true;
        sign.add(wood, named);
        placeSign(sign, door, DOOR_SIGN);
        group.add(sign);
        signs.set(door, sign);
    }

    return {
        group,
        signs,
        dispose() {
            for (const thing of [board, face, boardMaterial, ...own]) {
                thing.dispose();
            }
        },
    };
}
