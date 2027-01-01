import { reactive, computed, markRaw, onUnmounted, unref } from "vue";
import { CAST_MOVE_DATA } from "@/Components/Games/Cast/castMoveData.js";
import { avatarCast, CAST } from "@/constants/characters.js";
import { approach } from "@/utils/math";

export const WALK_SPEED = 220; // px/s while an arrow key is held
// A drag steers the butt rather than teleporting it: it strolls toward the
// finger at its own pace, so a flick of the wrist can't rocket it down the road.
export const DRAG_SPEED = 320; // px/s while being dragged
export const END_PAD = 500; // road that keeps going past the last landmark
export const SNAP_RADIUS = 110; // drop this close to a landmark and its card opens
// Camera deadzone: the camera only moves once the butt leaves the middle band
// of the stage, expressed as fractions of stage width.
export const SOFT_LEFT = 0.35;
export const SOFT_RIGHT = 0.65;
// Crossing the street: how long the butt takes to get from one side to the
// other.
export const CROSS_TIME = 0.35; // s
// The two sides of the street, as the butt's `lane`: 0 is the far side
// (where landmarks stand unless they say otherwise), 1 the near side.
export const LANES = { far: 0, near: 1 };
// Following someone (issue #174) stops this far short of them, so the two
// butts stand side by side rather than one on top of the other.
export const FOLLOW_GAP = 90;

const BUTT_START_X = 260;
const ROAD_MARGIN = 40; // the butt never stands closer than this to either end

/** The walking bob as height above the ground, from its phase: 12 units
 * of travel, never below 0, so a body never sinks into its own shadow. */
export function bobLift(bob) {
    return (1 - Math.cos(bob * 6)) * 6;
}

/** How high cast member `cast` is carried by travelling, from the phase of
 * its bob: the walking bob, or 0 for one whose own move already leaves the
 * ground (Guster's bounce). */
export function travelLift(cast, bob) {
    return CAST_MOVE_DATA[CAST[cast].travel].shadow ? 0 : bobLift(bob);
}

export function clamp(value, min, max) {
    return Math.min(max, Math.max(min, value));
}

/** A thrown thing's spin, degrees, from the speed it was thrown across at:
 * a little, either way, for the road's foods and a room's fruit alike. */
export function tossTilt(vx) {
    return clamp(vx / 15, -35, 35);
}

/**
 * Other people in a scene (issue #174), each walking to where they last said
 * they were: { id, name, avatar, cast, x, z, lane, facing, walking, bob,
 * lift }, `cast` being who they are here (avatarCast()).
 * The road and a room both use it: the road has lanes and loops (`gap`,
 * `wrap`), a room has depth (`z`).
 *
 * - every: how often they say where they are, s. Each new spot sets a speed
 *   that gets them there in about that long, never slower than walking, so
 *   they arrive rather than ease in.
 * - gap(from, to): signed distance along x (default to - from).
 * - wrap(x): x as drawn (default x).
 */
export function useOthers({
    every = 2,
    isReducedMotion = () => false,
    gap: gapX = (from, to) => to - from,
    wrap = (x) => x,
} = {}) {
    const others = reactive([]);

    /** How fast to walk from `other` to `to` to get there in `every`. */
    const catchUp = (other, to) =>
        Math.max(
            WALK_SPEED,
            Math.hypot(gapX(other.x, to.x), to.z - other.z) / every
        );

    /** Where everyone last said they were: [{ id, name, x, z, lane, facing,
     * moving }]. Someone new appears there; someone known walks there;
     * someone missing is gone. */
    function set(list) {
        const kept = list.map((said) => {
            // Read, never watched: only what's drawn from it is.
            const to = markRaw(said);
            const who = {
                name: to.name,
                avatar: to.avatar,
                cast: avatarCast(to.avatar),
            };
            const known = others.find((o) => o.id === to.id);
            if (known) {
                Object.assign(known, who);
                // A new spot, not just a new list: someone else moving.
                if (known.to.x !== to.x || known.to.z !== to.z) {
                    known.speed = catchUp(known, to);
                }
                known.to = to;
                return known;
            }
            return {
                speed: WALK_SPEED,
                id: to.id,
                ...who,
                x: wrap(to.x),
                z: to.z,
                lane: to.lane,
                facing: to.facing,
                walking: Boolean(to.moving),
                bob: 0,
                lift: 0,
                to,
            };
        });
        others.splice(0, others.length, ...kept);
    }

    /** Walks everyone toward where they last said. */
    function step(dt) {
        for (const other of others) {
            const { to, speed } = other;
            const gx = gapX(other.x, to.x);
            const gz = to.z - other.z;
            const gap = Math.hypot(gx, gz);
            if (gap <= speed * dt) {
                other.x = wrap(to.x);
                other.z = to.z;
            } else {
                other.x = wrap(other.x + (gx / gap) * speed * dt);
                other.z += (gz / gap) * speed * dt;
            }
            other.facing = gx ? Math.sign(gx) : to.facing;
            other.lane = approach(other.lane, to.lane, dt / CROSS_TIME);
            other.walking =
                Boolean(to.moving) || gap !== 0 || other.lane !== to.lane;
            other.bob =
                other.walking && !isReducedMotion()
                    ? (other.bob + dt) % (Math.PI * 2)
                    : 0;
            other.lift = travelLift(other.cast, other.bob);
        }
    }

    return { others, set, step };
}

/**
 * All state and math for the Games World stage: where the butt is, where the
 * camera is looking, and which landmark it is standing near. Deliberately
 * DOM-free — the component feeds it world coordinates and reads back numbers.
 */
export function useGamesWorld(games, callbacks = {}) {
    // `isReducedMotion` suppresses the decorative bob only — the butt still
    // walks and the camera still follows, because this stage is how you reach
    // the games, not an animation to sit and watch.
    // `start` ({ x, side }) is where the butt starts, e.g. where it was
    // before a game, or the door it came out of; by default the road's start.
    const {
        onArrive,
        isReducedMotion = () => false,
        start: startAt,
        // How often other people say where they are, s: each walks to
        // where they said over about that long, never slower than walking.
        othersEvery = 2,
    } = callbacks;

    const bounds = reactive({ w: 0, h: 0 });

    // Spread rather than whitelist, so a new key on the registry entry reaches
    // the stage without another edit here. A landmark is on the far side of
    // the street unless it says otherwise.
    const landmarks = computed(() =>
        (unref(games) ?? []).map((game) => ({
            ...game,
            x: game.distance,
            side: game.side ?? "far",
        }))
    );

    const worldWidth = computed(() => {
        const furthest = landmarks.value.reduce(
            (max, lm) => Math.max(max, lm.x),
            0
        );
        return Math.max(bounds.w, furthest + END_PAD);
    });

    // `side` is the side of the street the butt is on, or crossing to;
    // `lane` eases toward it (LANES), for drawing.
    const startSide = Object.prototype.hasOwnProperty.call(LANES, startAt?.side)
        ? startAt.side
        : "far";
    const butt = reactive({
        x: Number.isFinite(startAt?.x) ? wrapX(startAt.x) : BUTT_START_X,
        vx: 0,
        facing: 1,
        bob: 0,
        side: startSide,
        lane: LANES[startSide],
    });
    // Where the butt is headed: the finger while dragging, and the spot it
    // was dropped on afterwards, so a release still completes the journey.
    // Anything that takes over from a journey (walking, a cancelled drag)
    // clears it, so "still heading somewhere" is also what says a landmark
    // there should open.
    let targetX = null;
    // Whether reaching targetX opens nothing: walking up to someone, not
    // to a landmark.
    let quietArrival = false;
    const camera = reactive({ x: 0 });

    // Other people on the street, walking to where they last said, the
    // short way round the looping road.
    const othersCtl = useOthers({
        every: othersEvery,
        isReducedMotion,
        gap: wrappedGap,
        wrap: wrapX,
    });
    const { others } = othersCtl;

    const state = reactive({
        mode: "idle", // idle | dragging | panning
        walkDir: 0, // -1 | 0 | 1
        confirmSlug: null,
    });

    const nearestLandmark = computed(() => {
        let best = null;
        let bestDistance = SNAP_RADIUS;
        for (const lm of landmarks.value) {
            if (lm.side !== butt.side) continue;
            const distance = Math.abs(lm.x - butt.x);
            if (distance <= bestDistance) {
                best = lm;
                bestDistance = distance;
            }
        }
        return best;
    });

    let rafId = null;
    let lastFrame = 0;
    let lastPanScreenX = 0;

    // `h` is stored for the stage's own layout maths; none of the world
    // simulation reads it.
    function setBounds(w, h) {
        bounds.w = w;
        bounds.h = h;
        updateCamera();
    }

    function findLandmark(slug) {
        return landmarks.value.find((lm) => lm.slug === slug) ?? null;
    }

    function clampCameraX(x) {
        return clamp(x, 0, Math.max(0, worldWidth.value - bounds.w));
    }

    /** Snap — not lerp. The butt is under a finger, and a lagging camera
     * reads as rubber-banding rather than as smoothing. */
    function updateCamera() {
        const screenX = butt.x - camera.x;
        if (screenX < bounds.w * SOFT_LEFT) {
            camera.x = butt.x - bounds.w * SOFT_LEFT;
        } else if (screenX > bounds.w * SOFT_RIGHT) {
            camera.x = butt.x - bounds.w * SOFT_RIGHT;
        }
        camera.x = clampCameraX(camera.x);
    }

    /** The road loops: walk off the end and you come back round to the start,
     * so there is no wall to get stuck against. */
    function wrapX(x) {
        const span = worldWidth.value - ROAD_MARGIN * 2;
        if (span <= 0) return ROAD_MARGIN;
        return ROAD_MARGIN + ((((x - ROAD_MARGIN) % span) + span) % span);
    }

    /** Shortest signed distance from `from` to `to` on the looping road. */
    function wrappedGap(from, to) {
        const span = worldWidth.value - ROAD_MARGIN * 2;
        if (span <= 0) return 0;
        let gap = wrapX(to) - wrapX(from);
        if (gap > span / 2) gap -= span;
        if (gap < -span / 2) gap += span;
        return gap;
    }

    /** The one way the butt moves: wrapped to the road, camera following. */
    function setButtX(x) {
        butt.x = wrapX(x);
        updateCamera();
    }

    /** Advances the world by dt seconds. Called every rAF tick; also exposed
     * directly so tests can drive it without faking rAF. */
    function step(dt) {
        // Other people carry on behind a card: it's only your world frozen.
        if (others.length) othersCtl.step(dt);
        if (state.confirmSlug) return; // the world freezes behind the card

        // A finger held still keeps pointing at the same spot on screen,
        // which is further along the road each frame the camera follows.
        if (state.mode === "dragging" && aimDrag) {
            const to = aimDrag();
            if (to) updateDrag(to.x, to.side);
        }

        const crossing = !settled();
        if (crossing) {
            butt.lane = approach(butt.lane, LANES[butt.side], dt / CROSS_TIME);
        }

        butt.vx = state.walkDir * WALK_SPEED;

        if (targetX !== null) {
            // Close the shortest wrap-aware gap at a fixed speed, never faster,
            // and snap onto the target so a wrap-boundary step can't overshoot
            // and leave the butt chasing forever.
            const gap = wrappedGap(butt.x, targetX);
            const maxStep = DRAG_SPEED * dt;
            if (Math.abs(gap) <= maxStep) {
                if (gap !== 0) {
                    butt.vx = gap / dt;
                    butt.facing = Math.sign(gap);
                }
                setButtX(targetX);
                // A crossing finishes before a card opens, so the butt
                // isn't left standing in the road behind it.
                if (state.mode !== "dragging" && settled()) arrive();
            } else {
                const stepX = Math.sign(gap) * maxStep;
                butt.vx = stepX / dt;
                butt.facing = Math.sign(stepX);
                setButtX(butt.x + stepX);
            }
        } else if (butt.vx !== 0) {
            butt.facing = Math.sign(butt.vx);
            setButtX(butt.x + butt.vx * dt);
        } else if (!crossing) {
            // Nothing is moving: back down on the road, not hanging
            // mid-bob, and nothing else to do.
            butt.bob = 0;
            return;
        }
        if (isReducedMotion()) {
            // Held at zero rather than frozen wherever it happened to be, so
            // the butt sits level instead of stuck mid-bounce.
            butt.bob = 0;
            return;
        }
        // Wrapped, so a long session can't drift the bob phase into float mush.
        butt.bob = (butt.bob + dt) % (Math.PI * 2);
    }

    function frame(now) {
        if (!lastFrame) lastFrame = now;
        const dt = Math.min(0.05, (now - lastFrame) / 1000);
        lastFrame = now;

        step(dt);

        rafId = requestAnimationFrame(frame);
    }

    function start() {
        stop();
        rafId = requestAnimationFrame(frame);
    }

    function stop() {
        cancelAnimationFrame(rafId);
        rafId = null;
        lastFrame = 0;
    }

    /** The butt has reached where it was sent; a drop next to a landmark is
     * what opens its card. */
    function arrive() {
        targetX = null;
        if (quietArrival) {
            quietArrival = false;
            return;
        }
        const landmark = nearestLandmark.value;
        if (landmark) openConfirm(landmark.slug);
    }

    /** Whether the butt is all the way over on its side of the street. */
    function settled() {
        return butt.lane === LANES[butt.side];
    }

    /** Crosses the street to `side` ("far" | "near"). */
    function crossTo(side) {
        if (state.confirmSlug) return;
        butt.side = side;
    }

    /** Sends the butt to road x `x` on `side`, as a tap does: it strolls
     * there like a released drag and opens a landmark it arrives at. */
    function walkTo(x, side) {
        if (state.confirmSlug || state.mode !== "idle") return;
        state.walkDir = 0;
        crossTo(side);
        targetX = wrapX(x);
        quietArrival = false;
    }

    /** Walks up to someone standing at road x `x` on `side`: over to their
     * side, stopping FOLLOW_GAP short of them on the side it comes from,
     * and opening nothing there. Already that close, it only crosses. */
    function walkUpTo(x, side) {
        if (state.confirmSlug || state.mode !== "idle") return;
        state.walkDir = 0;
        crossTo(side);
        const gap = wrappedGap(butt.x, x);
        if (Math.abs(gap) <= FOLLOW_GAP) {
            targetX = null;
            return;
        }
        targetX = wrapX(x - Math.sign(gap) * FOLLOW_GAP);
        quietArrival = true;
    }

    // Where the held finger points now ({ x, side? } or null), asked every
    // frame of a drag: see step.
    let aimDrag = null;

    /** `aim` (optional) says where the finger points from the camera as it
     * is now, so a finger held near the edge of the screen keeps the Butt
     * walking as the view scrolls, rather than it stopping where the finger
     * last moved (with no room left on a phone to get ahead of it). */
    function startDrag(aim = null) {
        state.mode = "dragging";
        state.walkDir = 0; // a held arrow must not fight the finger
        targetX = butt.x;
        quietArrival = false;
        aimDrag = aim;
    }

    /** Records where the finger is; `step` walks the butt there at DRAG_SPEED
     * rather than snapping, so the world scrolls at a readable pace. The
     * target is wrapped like butt.x so arrival comparisons stay valid when
     * the finger goes past either end of the looping road. */
    function updateDrag(worldX, side) {
        if (state.mode !== "dragging") return;
        targetX = wrapX(worldX);
        if (side) crossTo(side);
    }

    /** Releasing doesn't stop the butt: it keeps strolling to where it was
     * dropped, and the card opens when it actually gets there. */
    function endDrag() {
        if (state.mode !== "dragging") return;
        state.mode = "idle";
        aimDrag = null;
        if (targetX === null || (butt.x === targetX && settled())) arrive();
    }

    /** A pointercancel (system gesture, incoming call) never delivers a
     * pointerup, so the drag has to be abandoned without the drop landing on
     * a landmark and opening a card the player never asked for. */
    function cancelDrag() {
        if (state.mode !== "dragging") return;
        state.mode = "idle";
        aimDrag = null;
        targetX = null;
    }

    function startPan(screenX) {
        state.mode = "panning";
        state.walkDir = 0;
        lastPanScreenX = screenX;
    }

    function updatePan(screenX) {
        if (state.mode !== "panning") return;
        camera.x = clampCameraX(camera.x - (screenX - lastPanScreenX));
        lastPanScreenX = screenX;
    }

    function endPan() {
        if (state.mode !== "panning") return;
        state.mode = "idle";
    }

    function setWalk(dir) {
        // Walking takes over from an unfinished stroll to a dropped spot,
        // and from a finger held still, until it moves again.
        targetX = null;
        aimDrag = null;
        state.walkDir = dir;
    }

    function stopWalk(dir) {
        // Only the direction actually being walked can stop the walk, so
        // releasing the other arrow mid-walk doesn't halt the butt.
        if (state.walkDir === dir) state.walkDir = 0;
    }

    /** Teleports the butt to a landmark — used by keyboard focus, and by the
     * confirm card's Cancel so the butt ends up where it was considering. A
     * landmark across the street has the butt cross over to it. */
    function walkToLandmark(slug) {
        const landmark = findLandmark(slug);
        if (!landmark) return;
        targetX = null;
        crossTo(landmark.side);
        setButtX(landmark.x);
    }

    function openConfirm(slug) {
        const landmark = findLandmark(slug);
        if (!landmark) return;
        state.confirmSlug = slug;
        butt.vx = 0; // the world freezes; don't leave a stale velocity behind
        if (onArrive) onArrive(landmark);
    }

    function closeConfirm() {
        state.confirmSlug = null;
        // A key may still have been held when the card opened.
        state.walkDir = 0;
    }

    onUnmounted(stop);

    return {
        bounds,
        landmarks,
        worldWidth,
        butt,
        others,
        camera,
        state,
        nearestLandmark,
        setBounds,
        setOthers: othersCtl.set,
        start,
        stop,
        step,
        startDrag,
        updateDrag,
        endDrag,
        cancelDrag,
        startPan,
        updatePan,
        endPan,
        setWalk,
        stopWalk,
        walkToLandmark,
        walkTo,
        walkUpTo,
        crossTo,
        openConfirm,
        closeConfirm,
    };
}
