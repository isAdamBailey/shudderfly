import { travelMove } from "@/constants/characters.js";
import { sameId } from "@/utils/object";

/**
 * Other people in a scene (issue #174), for the road and the rooms alike: a
 * puppet each of who they are (their `cast`, issue #252), made as they turn up
 * or pick someone else to be, and dropped as they go. Returns
 * { sync(others, place, dt), play(id, move), setSize(size), setTurn(yaw),
 * setReducedMotion(on), dispose() }.
 */
export function createOtherPuppets(kit, scene) {
    // User id → { cast, puppet }.
    const puppets = new Map();
    let size = null;
    let turn = 0;
    let reduced = false;

    /** Stands everyone in `others` (useOthers' { id, cast, x, z, lane,
     * facing, walking, lift }) at `place(other)`, { x, z } in the scene; true if
     * that changed anything. */
    function sync(others, place, dt) {
        let changed = false;
        for (const [id, { cast, puppet }] of puppets) {
            if (others.some((o) => o.id === id && o.cast === cast)) continue;
            puppet.dispose();
            puppets.delete(id);
            changed = true;
        }
        for (const other of others) {
            let puppet = puppets.get(other.id)?.puppet;
            if (!puppet) {
                puppet = kit.castMesh(other.cast, size ? { size } : {});
                puppet.setReducedMotion(reduced);
                puppet.group.rotation.y = turn;
                scene.add(puppet.group);
                puppets.set(other.id, { cast: other.cast, puppet });
                changed = true;
            }
            const { x, z } = place(other);
            const at = puppet.group.position;
            if (at.x !== x || at.z !== z) {
                at.set(x, 0, z);
                changed = true;
            }
            puppet.set({
                lift: other.lift,
                facing: other.facing < 0 ? "left" : "right",
            });
            puppet.setMove(travelMove(other.cast, other.walking));
            changed = puppet.tick(dt) || changed;
        }
        return changed;
    }

    return {
        sync,
        /** Plays one-shot `move` on person `id` (a toot, a wiggle).
         * Ids arrive as numbers from the roster and strings from a whisper. */
        play(id, move) {
            for (const [key, { puppet }] of puppets) {
                if (sameId(key, id)) {
                    puppet.play(move);
                    return;
                }
            }
        },
        setSize(next) {
            size = next;
            for (const { puppet } of puppets.values()) puppet.set({ size });
        },
        /** Turns everyone `yaw` about y, to face a camera turned as much. */
        setTurn(yaw) {
            turn = yaw;
            for (const { puppet } of puppets.values()) {
                puppet.group.rotation.y = yaw;
            }
        },
        setReducedMotion(on) {
            reduced = on;
            for (const { puppet } of puppets.values()) {
                puppet.setReducedMotion(on);
            }
        },
        dispose() {
            for (const { puppet } of puppets.values()) puppet.dispose();
            puppets.clear();
        },
    };
}
