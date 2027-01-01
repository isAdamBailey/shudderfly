import { FOOTPRINTS } from "./footprints.js";

// The bed in the Butt's bedroom (Sick in Bed): its headboard to the wall,
// the patient tucked up in it with his head on the pillow, built to its footprint
// (footprints.js).
export function bedModel(THREE) {
    const { w, d, top } = FOOTPRINTS.bed;
    const group = new THREE.Group();
    // One material a colour.
    const materials = {};
    const material = (color) => {
        materials[color] =
            materials[color] ||
            new THREE.MeshStandardMaterial({ color, roughness: 0.75 });
        return materials[color];
    };
    const add = (geometry, color, x, y, z, parent = group) => {
        const mesh = new THREE.Mesh(geometry, material(color));
        mesh.position.set(x, y, z);
        mesh.castShadow = true;
        mesh.receiveShadow = true;
        parent.add(mesh);
        return mesh;
    };
    const wood = "#b45309";
    const board = 0.08;

    add(new THREE.BoxGeometry(w, 1, board), wood, 0, 0.5, board / 2);
    add(
        new THREE.BoxGeometry(w, 0.42, board),
        wood,
        0,
        0.21,
        d - board / 2 + 0.001
    );
    add(new THREE.BoxGeometry(w - 0.06, 0.16, d - 0.1), wood, 0, 0.2, d / 2);
    add(
        new THREE.BoxGeometry(w - 0.1, top - 0.28, d - 2 * board),
        "#f8fafc",
        0,
        (top + 0.28) / 2,
        d / 2
    );

    const pillow = add(
        new THREE.SphereGeometry(0.3, 24, 16),
        "#ffffff",
        0,
        top + 0.03,
        0.3
    );
    pillow.scale.set(1.1, 0.32, 0.65);

    // The blanket over him, its edge folded back under his chin.
    add(
        new THREE.BoxGeometry(w - 0.04, 0.14, d - 0.68),
        "#6366f1",
        0,
        top,
        0.6 + (d - 0.68) / 2
    );
    add(new THREE.BoxGeometry(w - 0.03, 0.15, 0.12), "#c7d2fe", 0, top, 0.62);
    const body = add(
        new THREE.SphereGeometry(0.25, 24, 16),
        "#6366f1",
        0,
        top + 0.05,
        0.95
    );
    body.scale.set(0.95, 0.45, 1.6);

    // His head, propped up to look out into the room, a little green.
    const head = new THREE.Group();
    add(new THREE.SphereGeometry(0.17, 20, 16), "#e6cba0", 0, 0, 0, head);
    // Flush with his face, so they cast no shadow of their own.
    const feature = (geometry, color, x, y, z) => {
        const mesh = add(geometry, color, x, y, z, head);
        mesh.castShadow = false;
        return mesh;
    };
    const white = new THREE.SphereGeometry(0.036, 10, 8);
    const pupil = new THREE.SphereGeometry(0.018, 10, 8);
    for (const x of [-0.06, 0.06]) {
        feature(white, "#ffffff", x, 0.03, 0.145).scale.y = 0.6;
        feature(pupil, "#1c0d08", x, 0.025, 0.175);
    }
    // Tipped forward, so its top stays clear of his round face.
    feature(
        new THREE.TorusGeometry(0.045, 0.01, 8, 16, Math.PI),
        "#340f0f",
        0,
        -0.09,
        0.15
    ).rotation.x = 0.45;
    head.position.set(0, top + 0.27, 0.36);
    head.rotation.x = -0.25;
    group.add(head);
    return group;
}
