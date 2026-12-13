import { EMOJI_FONT } from "@/Components/Games/Cast/three/castMesh.js";
import { own } from "@/utils/object";
import { ROOM_SIZES } from "../scenes/roomLayout.js";
import { canvasTexture } from "./useWorldRenderer.js";

// A room's door drawn as a hint at what's through it (a door's `look`,
// GamesWorld::ROOM_DOORS, which a test keeps in step), in place of the 🚪
// card: the bedroom's is night blue with stars, the
// bathroom's has a frosted porthole, the kitchen's is checked, the garage's
// is ribbed metal, and the way out has a window onto the sky. Each has a
// plaque with a picture of the room on it, no words. One unit tall and as
// wide as ROOM_SIZES.door, standing on y = 0 and facing +z, for the cast
// kit's modelMesh() to size and pose like a prop. Lit like the room.

// Finishes for a door's metal bits: polished (a knob, a towel bar) and
// gold (the auditorium's notes).
const METAL = { metalness: 0.7, roughness: 0.3 };
const GOLD = { metalness: 0.6, roughness: 0.35 };

// How high the plaque hangs, its middle.
const PLAQUE_Y = 0.66;

export const ROOM_DOORS = {
    outside: {
        slab: "#15803d",
        trim: "#f5f0e6",
        knob: "#facc15",
        detail: "window",
        sign: "🌳",
    },
    bedroom: {
        slab: "#1e3a8a",
        trim: "#e0e7ff",
        knob: "#fde68a",
        detail: "stars",
        sign: "🛏️",
    },
    bathroom: {
        slab: "#e0f2fe",
        trim: "#0e7490",
        knob: "#cbd5e1",
        detail: "porthole",
        sign: "🛁",
    },
    kitchen: {
        slab: "#b91c1c",
        trim: "#fef3c7",
        knob: "#fbbf24",
        detail: "checks",
        sign: "🍳",
    },
    garage: {
        slab: "#9ca3af",
        trim: "#374151",
        knob: "#1f2937",
        detail: "ribs",
        sign: "🚗",
    },
    // The Cockroach's auditorium: a stage's red velvet, gold notes on it.
    music: {
        slab: "#9f1239",
        trim: "#d4a017",
        knob: "#fcd34d",
        detail: "notes",
        sign: "🎵",
    },
};

/** Door `look`'s model, or null for a name it doesn't know (drawn as the
 * plain 🚪 card). */
export function roomDoorModel(THREE, look) {
    const style = own(ROOM_DOORS, look);
    if (!style) return null;
    const W = ROOM_SIZES.door.width / ROOM_SIZES.door.height;
    const group = new THREE.Group();
    const materials = new Map();
    const material = (color, more = {}) => {
        const key = color + JSON.stringify(more);
        if (!materials.has(key)) {
            materials.set(
                key,
                new THREE.MeshStandardMaterial({
                    color,
                    roughness: 0.6,
                    ...more,
                })
            );
        }
        return materials.get(key);
    };
    // The frame and the door cast shadows; what's on its face is too thin
    // to, and would only add draws to the shadow pass.
    let shadows = true;
    const add = (geometry, mat, x, y, z) => {
        const mesh = new THREE.Mesh(geometry, mat);
        mesh.position.set(x, y, z);
        mesh.castShadow = shadows;
        mesh.receiveShadow = true;
        group.add(mesh);
        return mesh;
    };
    const box = (sx, sy, sz, color, x, y, z, more) =>
        add(new THREE.BoxGeometry(sx, sy, sz), material(color, more), x, y, z);
    const disc = (r, depth, color, x, y, z, more) =>
        add(
            new THREE.CylinderGeometry(r, r, depth, 32).rotateX(Math.PI / 2),
            material(color, more),
            x,
            y,
            z
        );

    // The frame round it, and the door in it.
    const f = 0.045;
    const inner = W - 2 * f;
    const top = 1 - f;
    box(f, 1, 0.05, style.trim, -W / 2 + f / 2, 0.5, 0.025);
    box(f, 1, 0.05, style.trim, W / 2 - f / 2, 0.5, 0.025);
    box(W, f, 0.05, style.trim, 0, 1 - f / 2, 0.025);
    box(inner, top, 0.03, style.slab, 0, top / 2, 0.015);
    const face = 0.03;
    // Its knob, on the right as you face it.
    disc(0.026, 0.04, style.knob, inner / 2 - 0.06, 0.47, face + 0.02, METAL);

    shadows = false;
    DETAILS[style.detail]({ box, disc, style, inner, top, face });

    // The plaque: a round sign with the room's picture on it.
    const plaque = 0.12;
    disc(plaque + 0.012, 0.012, style.trim, 0, PLAQUE_Y, face + 0.006);
    const picture = new THREE.MeshStandardMaterial({
        map: canvasTexture(THREE, 128, 128, (ctx) => {
            ctx.fillStyle = "#fffbeb";
            ctx.beginPath();
            ctx.arc(64, 64, 64, 0, Math.PI * 2);
            ctx.fill();
            ctx.font = `92px ${EMOJI_FONT}`;
            ctx.textAlign = "center";
            ctx.textBaseline = "middle";
            ctx.fillText(style.sign, 64, 70);
        }),
        transparent: true,
        alphaTest: 0.2,
        roughness: 0.7,
    });
    const sign = new THREE.Mesh(new THREE.CircleGeometry(plaque, 32), picture);
    sign.position.set(0, PLAQUE_Y, face + 0.014);
    group.add(sign);
    return group;
}

/** What's on each style's door, between its knob and its plaque. */
const DETAILS = {
    // A window onto a blue sky, a sun in its corner, crossed by its bars.
    window({ box, disc, style, inner, face }) {
        const w = inner * 0.62;
        box(w + 0.03, 0.19, 0.01, style.trim, 0, 0.885, face + 0.005);
        box(w, 0.16, 0.012, "#7dd3fc", 0, 0.885, face + 0.008, {
            emissive: "#38bdf8",
            emissiveIntensity: 0.25,
        });
        disc(0.025, 0.01, "#fde047", w / 2 - 0.05, 0.92, face + 0.016);
        box(0.012, 0.16, 0.008, style.trim, 0, 0.885, face + 0.018);
        // Panels under it.
        for (const y of [0.14, 0.36]) {
            box(inner * 0.7, 0.18, 0.01, "#166534", 0, y, face + 0.005);
        }
    },
    // A night sky: a crescent moon and stars scattered over it.
    stars({ box, disc, style, inner, face }) {
        disc(0.05, 0.01, "#fde68a", -inner / 4, 0.88, face + 0.005);
        disc(0.044, 0.012, style.slab, -inner / 4 + 0.025, 0.895, face + 0.007);
        const stars = [
            [0.12, 0.9],
            [-0.15, 0.55],
            [0.14, 0.62],
            [-0.08, 0.3],
            [0.1, 0.18],
            [-0.17, 0.12],
            [0.02, 0.42],
        ];
        for (const [x, y] of stars) {
            box(0.022, 0.022, 0.01, "#fef9c3", x, y, face + 0.005, {
                emissive: "#fde68a",
                emissiveIntensity: 0.4,
            });
        }
    },
    // A round frosted porthole, and a towel bar under it.
    porthole({ box, disc, style, inner, face }) {
        disc(0.085, 0.012, style.trim, 0, 0.4, face + 0.006);
        disc(0.068, 0.014, "#f0f9ff", 0, 0.4, face + 0.008, {
            emissive: "#bae6fd",
            emissiveIntensity: 0.3,
            roughness: 0.2,
        });
        box(inner * 0.55, 0.015, 0.02, "#94a3b8", 0, 0.2, face + 0.02, METAL);
        box(inner * 0.4, 0.12, 0.01, "#f472b6", 0, 0.14, face + 0.025);
    },
    // A checked tablecloth pattern, white on red, under the plaque.
    checks({ box, inner, top, face }) {
        const n = 4;
        const size = inner / n;
        const rows = Math.floor((top * 0.5) / size);
        for (let row = 0; row < rows; row++) {
            for (let col = 0; col < n; col++) {
                if ((row + col) % 2) continue;
                box(
                    size,
                    size,
                    0.008,
                    "#fff7ed",
                    -inner / 2 + size * (col + 0.5),
                    size * (row + 0.5),
                    face + 0.004
                );
            }
        }
    },
    // Velvet's folds, and gold notes over them.
    notes({ box, disc, style, inner, top, face }) {
        for (let x = -inner / 2 + 0.06; x < inner / 2 - 0.03; x += 0.09) {
            box(0.02, top * 0.94, 0.008, "#7f1d1d", x, top / 2, face + 0.004);
        }
        for (const [x, y] of [
            [-0.11, 0.42],
            [0.08, 0.3],
            [-0.06, 0.16],
        ]) {
            disc(0.028, 0.012, style.trim, x, y, face + 0.012, GOLD);
            box(
                0.01,
                0.1,
                0.01,
                style.trim,
                x + 0.024,
                y + 0.05,
                face + 0.012,
                GOLD
            );
        }
    },
    // Ribbed metal, a garage door's sections, a handle across the bottom.
    ribs({ box, style, inner, top, face }) {
        for (let y = 0.08; y < top - 0.05; y += 0.1) {
            box(inner, 0.014, 0.012, "#6b7280", 0, y, face + 0.006, {
                metalness: 0.5,
                roughness: 0.4,
            });
        }
        box(inner * 0.5, 0.03, 0.03, style.trim, 0, 0.12, face + 0.02, {
            metalness: 0.6,
            roughness: 0.4,
        });
    },
};
