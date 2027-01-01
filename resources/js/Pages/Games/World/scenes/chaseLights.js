import { mergeParts } from "./streetGeometry.js";

/**
 * Show bulbs that light up in a line, running round a sign (the street's
 * billboard). Kept slow: each bulb comes on about once a second, well under
 * what could trouble anyone sensitive to flashing.
 */
const RUN = 11; // about how many bulbs from one line's head to the next
const SPEED = 0.9; // lines passing a bulb each second
const TAIL = 0.6; // of the way to the next head, where a line has faded out
const OFF = 0.22; // how bright an unlit bulb is

/** How bright bulb `i` of `count`, in order round the sign, is at `time`
 * (s), 0..1: full as a line's head reaches it, fading along its tail. The
 * lines always meet where the bulbs do. */
export function chaseLevel(i, count, time) {
    const lines = Math.max(1, Math.round(count / RUN));
    const phase = time * SPEED - (i * lines) / count;
    const behind = phase - Math.floor(phase);
    return OFF + (1 - OFF) * Math.max(0, 1 - behind / TAIL);
}

/** The bulbs `parts` (painted geometries, in order round the sign) as one
 * mesh, which it frees them into: { mesh, set(time) }, `time` null for every
 * bulb on. */
export function chaseLights(THREE, parts) {
    const count = parts.length;
    const each = parts[0].attributes.position.count;
    const mesh = new THREE.Mesh(
        mergeParts(THREE, parts),
        new THREE.MeshBasicMaterial({ vertexColors: true })
    );
    mesh.name = "chase-lights";
    const color = mesh.geometry.attributes.color;
    const lit = Float32Array.from(color.array);
    return {
        mesh,
        set(time) {
            for (let i = 0; i < count; i += 1) {
                const level = time === null ? 1 : chaseLevel(i, count, time);
                for (let k = i * each * 3; k < (i + 1) * each * 3; k += 1) {
                    color.array[k] = lit[k] * level;
                }
            }
            color.needsUpdate = true;
        },
    };
}
