import { FOOTPRINTS } from "./footprints.js";

// The Butt's bathroom urinal (Drinks in the Stomach): a wall-hung porcelain
// urinal, a deep oval bowl open to the room with a rolled rim and a blue
// cake in its bottom, a chrome flush valve and lever over it, and a chrome
// waste pipe down the wall to the floor. One unit tall, its back at z = 0.
const { w: W, d: D } = FOOTPRINTS.urinal;
const PORCELAIN = "#f8fafc";
const INSIDE = "#dbe4ee";
const CHROME = "#d1d9e2";
const CAKE = "#38bdf8";

// The bowl: a cup lathed round its own axis, which then points out of the
// wall. Its mouth's half-width and half-height (taller than wide), how deep
// it is, and how high its middle hangs.
const MOUTH_X = W / 2;
const MOUTH_Y = 0.27;
const DEPTH = D - 0.059;
const MIDDLE = 0.56;

/** A cup's outline, from the middle of its bottom out to its mouth's rim
 * (radius 1 at height 1), for LatheGeometry. */
function cupProfile(THREE, inset = 0) {
    const points = [];
    for (let i = 0; i <= 16; i++) {
        const t = i / 16;
        // Round at the bottom, nearly straight up to the rim.
        const radius = Math.sin((t * Math.PI) / 2) ** 0.7 * (1 - inset);
        points.push(new THREE.Vector2(Math.max(0.001, radius), t));
    }
    return points;
}

export function urinalModel(THREE) {
    const model = new THREE.Group();
    const add = (geometry, material, x, y, z) => {
        const mesh = new THREE.Mesh(geometry, material);
        mesh.position.set(x, y, z);
        mesh.castShadow = true;
        mesh.receiveShadow = true;
        model.add(mesh);
        return mesh;
    };
    const material = (color, more = {}) =>
        new THREE.MeshStandardMaterial({ color, roughness: 0.2, ...more });
    const porcelain = material(PORCELAIN);
    const chrome = material(CHROME, { metalness: 0.9, roughness: 0.15 });

    // The bowl, its mouth turned to face the room: lathed up +y, laid on
    // its back so its mouth faces +z, then squashed to an upright oval.
    const shape = (geometry) =>
        geometry.rotateX(Math.PI / 2).scale(MOUTH_X, MOUTH_Y, DEPTH);
    add(
        shape(new THREE.LatheGeometry(cupProfile(THREE), 40)),
        porcelain,
        0,
        MIDDLE,
        0
    );
    // Its inside, a shade darker so the hollow reads.
    add(
        shape(new THREE.LatheGeometry(cupProfile(THREE, 0.06), 40)),
        material(INSIDE, { side: THREE.BackSide }),
        0,
        MIDDLE,
        0.004
    );
    // The rolled rim round the mouth.
    add(
        new THREE.TorusGeometry(1, 0.06, 12, 48).scale(
            MOUTH_X - 0.02,
            MOUTH_Y - 0.02,
            1
        ),
        porcelain,
        0,
        MIDDLE,
        DEPTH
    );
    // The blue cake, low in the bowl.
    add(
        new THREE.SphereGeometry(0.06, 16, 10).scale(1, 0.55, 0.5),
        material(CAKE, { roughness: 0.6 }),
        0,
        MIDDLE - MOUTH_Y * 0.62,
        DEPTH * 0.55
    );

    // The flush valve: a pipe up the wall from the bowl's top to a chrome
    // body, its lever sticking out to the side.
    const valveY = 0.93;
    add(
        new THREE.CylinderGeometry(
            0.025,
            0.025,
            valveY - (MIDDLE + MOUTH_Y) + 0.04,
            16
        ),
        chrome,
        0,
        (valveY + MIDDLE + MOUTH_Y) / 2,
        0.06
    );
    add(
        new THREE.CylinderGeometry(0.05, 0.05, 0.1, 18),
        chrome,
        0,
        valveY,
        0.06
    );
    add(new THREE.SphereGeometry(0.05, 18, 12), chrome, 0, valveY + 0.05, 0.06);
    // From the wall into the valve.
    add(
        new THREE.CylinderGeometry(0.022, 0.022, 0.06, 14).rotateX(Math.PI / 2),
        chrome,
        0,
        valveY,
        0.03
    );
    // The lever.
    add(
        new THREE.CylinderGeometry(0.014, 0.014, 0.13, 12).rotateZ(
            Math.PI / 2.6
        ),
        chrome,
        0.08,
        valveY - 0.01,
        0.1
    );

    // The waste pipe from under the bowl down the wall, and its flange.
    const bottom = MIDDLE - MOUTH_Y;
    add(
        new THREE.CylinderGeometry(0.03, 0.03, bottom + 0.04, 16),
        chrome,
        0,
        (bottom + 0.04) / 2,
        0.06
    );
    add(
        new THREE.CylinderGeometry(0.06, 0.06, 0.02, 18),
        chrome,
        0,
        0.01,
        0.06
    );
    return model;
}
