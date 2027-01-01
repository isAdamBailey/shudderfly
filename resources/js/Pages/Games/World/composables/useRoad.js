import { CAST, TOOT_FOODS } from "@/constants/characters.js";
import { useToot } from "@/composables/useToot";
import { deadband } from "@/utils/math";
import {
    useParallax,
    usePreferredReducedMotion,
    useTransition,
} from "@vueuse/core";
import { computed, nextTick, onMounted, shallowRef, watch } from "vue";
import { pastTap } from "../components/overlay.js";
import {
    clamp,
    LANES,
    tossTilt,
    travelLift,
    useGamesWorld,
} from "./useGamesWorld.js";
import { garageDoorOpen } from "./garageDoorState.js";
import { useIdlerPhysics } from "./useIdlerPhysics.js";
import { MOVE_EVERY_MS } from "./useWorldPresence.js";

const IDLER_SETBACK = 260; // px before its neighbouring landmark
const IDLER_EXCITE_RADIUS = 180;
// How many rows of roadside idlers there are, nearest the horizon first
// (each drawer has a depth per row: RoadScene.vue's IDLER_DEPTHS,
// roadLayout's ROWS.idlers).
const IDLER_ROWS = 3;
// How close to the Butt a food has to land to make it toot.
const FEED_RADIUS = 70; // px

const PEEK_DEADBAND = 0.005;

/**
 * Everything the road does, for whichever drawer shows it (issue #130): the
 * DOM road (scenes/RoadScene.vue, the no-WebGL fallback) and the WebGL road
 * (scenes/Road3D.vue) draw the same state, take the same gestures and expose
 * the same API to the stage.
 *
 * `props` are the scene's ({ scene, stage, arrival }); `emit` its emit.
 * `stage.together`, when the world is shared (useWorldPresence), hears where
 * the Butt is and says where everyone else is, as `world.others`; whatever
 * the player does to steer the Butt tells `stage.steered()`, which stops a
 * follow (useFollow), and the follow walks it with `api.walkUpTo` and
 * `api.walkThrough`. `stage.cast` is who you are here (avatarCast()): "the
 * Butt" throughout is whoever that is, drawn and heard as them. The drawer
 * supplies what only it knows:
 * - dragTo(event, stageRect): called as a drag of the Butt starts; returns
 *   a function from each pointer event of the drag to where it sends the
 *   Butt, { x, side? } (side: "far" | "near", or left out to stay).
 * - tapTo(event, stageRect): optional; where a tap on the background sends
 *   the Butt ({ x, side }), or null for nowhere. Without it a tap does
 *   nothing.
 * - lanes: whether it draws both sides of the street (the WebGL road). The
 *   DOM road draws one, so the Butt stays on it and reaches everything.
 * - buttPuffAt(): where a toot from the Butt shows its puff, in the
 *   drawer's coordinates for `puffs`.
 * - idlerDxToWorld(idler, dx): road px for an idler's screen offset, if the
 *   drawer draws idlers at a different scale (default: the same).
 * - ownLoop: run useGamesWorld's own rAF loop (the DOM road). The WebGL road
 *   steps the world from the renderer's frame instead.
 * - peekTarget: the element the tilt peek follows the pointer over.
 * - placeAt(item): where on the road `item` stands, if the drawer puts it
 *   somewhere other than its `x` (the WebGL road's Garage, joined onto
 *   its house however wide that's drawn), or undefined.
 */
export function useRoad(props, emit, options) {
    const {
        dragTo,
        tapTo,
        lanes = false,
        buttPuffAt,
        idlerDxToWorld = (idler, dx) => dx,
        ownLoop = true,
        peekTarget,
        placeAt = () => undefined,
    } = options;

    const prefersReducedMotion = usePreferredReducedMotion();
    const reduced = computed(() => prefersReducedMotion.value === "reduce");

    // useGamesWorld speaks in landmarks (slug, distance, name, landmark
    // emoji); the scene registry speaks in interactables. The original item
    // rides along so arrival can hand it to the stage untouched.
    // Something joined onto another building (the Butt's Garage) is only
    // drawn on the WebGL road: the DOM road has nowhere to put it.
    const roadLandmarks = computed(() =>
        props.scene.interactables
            .filter((item) => lanes || !item.attachedTo)
            .map((item) => ({
                slug: item.id,
                distance: placeAt(item) ?? item.x,
                name: item.label,
                landmark: item.emoji,
                cast: item.cast,
                // A drawer with one side of the street puts everything on it.
                side: lanes ? item.side : "far",
                item,
            }))
    );

    // Where the Butt starts: at the door it came out of, or where it was
    // (useSceneRouter's arrival), on a side this drawer has.
    const arrival = props.arrival ?? {};
    const spotItem =
        arrival.spot &&
        props.scene.interactables.find((item) => item.id === arrival.spot);
    const at = spotItem
        ? { x: spotItem.x, side: spotItem.side }
        : arrival.position;

    // "confirmSlug" is the road's freeze: set when a landmark is activated,
    // it stops the butt until the stage calls release().
    const world = useGamesWorld(roadLandmarks, {
        isReducedMotion: () => reduced.value,
        onArrive: (landmark) => emit("activate", landmark.item),
        start: at && { x: at.x, side: lanes ? at.side : "far" },
        othersEvery: MOVE_EVERY_MS / 1000,
    });
    const { landmarks, butt, camera, state, nearestLandmark } = world;

    // Each building of its own has a roadside food before it; what's
    // joined onto one (the Garage) has none of its own.
    const ownBuildings = computed(() =>
        landmarks.value.filter((landmark) => !landmark.item?.attachedTo)
    );

    /** Walking, or crossing the street. */
    const buttMoving = computed(
        () => butt.vx !== 0 || butt.lane !== LANES[butt.side]
    );

    // --- Other people ------------------------------------------------------

    const together = props.stage.together;
    if (together) {
        // Whole road px, and the side it's on or crossing to. Each its own
        // source, so a frame that changes none of them sends nothing.
        watch(
            [
                () => Math.round(butt.x),
                () => LANES[butt.side],
                () => butt.facing,
                () => (buttMoving.value ? 1 : 0),
            ],
            ([x, lane, facing, moving]) =>
                together.move({ x, z: 0, lane, facing, moving }),
            { immediate: true }
        );
        // A drawer with one side of the street has everyone on it.
        watch(
            together.others,
            (list) =>
                world.setOthers(
                    list.map((o) => ({ ...o, lane: lanes ? o.lane : 0 }))
                ),
            { immediate: true }
        );
    }

    // --- Roadside cast -----------------------------------------------------

    const { puffs, toot, unlock: unlockToot } = useToot();

    const idlerPhysicsCtl = useIdlerPhysics({
        isBlocked: () => Boolean(state.confirmSlug),
        isReducedMotion: () => reduced.value,
        onDrop: feedIfOnButt,
    });
    const { idlerPhysics } = idlerPhysicsCtl;

    const idlers = computed(() =>
        ownBuildings.value.map((landmark, i) => {
            const x = landmark.x - IDLER_SETBACK;
            const p = idlerPhysics[landmark.slug];
            return {
                slug: landmark.slug,
                cast: TOOT_FOODS[i % TOOT_FOODS.length].type,
                x,
                // Which row back from the road it stands in, varied for a
                // layered feel.
                row: i % IDLER_ROWS,
                phase: i * 0.37,
                // Only for a Butt on their side of the street, which they
                // can be fed to.
                excited:
                    butt.side === "far" &&
                    Math.abs(butt.x - x) < IDLER_EXCITE_RADIUS,
                // Screen px: the sideways offset moves the idler, the height
                // goes to the drawer as lift so its shadow stays put.
                dx: p?.dx ?? 0,
                lift: -(p?.dy ?? 0),
                // A little spin while airborne, driven by whatever
                // horizontal speed the toss carried.
                tilt: p?.airborne ? tossTilt(p.vx) : 0,
            };
        })
    );

    // --- The Butt ------------------------------------------------------------

    const { cast } = props.stage;

    // CastMember in the DOM, a castMesh puppet in WebGL: both play().
    const buttCast = shallowRef(null);

    /** Toots as `castId` (you, when left out), the puff at `at` (your own
     * spot when left out). */
    function greetingToot(at = null, castId = cast) {
        unlockToot();
        toot(castId, at ?? buttPuffAt());
    }

    /** Plays a one-shot on the Butt. */
    function playButt(move) {
        buttCast.value?.play(move);
    }

    /** A wiggle or a toot from this Butt, aimed at person `atId`. */
    function wiggle(atId) {
        playButt("wiggle");
        props.stage.gesture?.("wiggle", atId);
    }

    function tootAt(atId) {
        greetingToot();
        playButt("toot");
        props.stage.gesture?.("toot", atId);
    }

    /** A Toot Food dropped or thrown onto the Butt makes it toot at that
     * food's pitch, the way feeding it does in Toot Foods. */
    function feedIfOnButt(slug, dx) {
        const idler = idlers.value.find((i) => i.slug === slug);
        // The roadside foods are on the far side of the street.
        if (
            !idler ||
            butt.lane !== LANES.far ||
            Math.abs(idler.x + idlerDxToWorld(idler, dx) - butt.x) > FEED_RADIUS
        ) {
            return;
        }
        toot(idler.cast, buttPuffAt());
        buttCast.value?.play("toot");
    }

    // The walking bob, as height above the road so the shadow stays put.
    // 12px of travel, never below 0, so the body never sinks into its own
    // shadow.
    const buttLift = computed(() => travelLift(cast, butt.bob));

    // --- Lifecycle ---------------------------------------------------------

    onMounted(() => {
        if (ownLoop) world.start();
    });

    /** Tab hidden: stop the loop. Restarting resets the frame clock, so
     * returning can't land a single giant dt and teleport the butt. */
    function pause() {
        interrupt();
        if (ownLoop) world.stop();
    }

    function resume() {
        if (ownLoop) world.start();
    }

    /** Window blur: the keyup for a held arrow goes to whatever took focus,
     * so without this the butt keeps walking to the end of the road while
     * we're away. A toss's listeners and rAF loop shouldn't run unattended
     * either. */
    function interrupt() {
        world.setWalk(0);
        idlerPhysicsCtl.cancelActiveDrag();
    }

    // --- Pointer ---------------------------------------------------------

    // The stage can't move while a finger is down, so its box is measured
    // once per gesture (by the stage) instead of on every move.
    let gestureRect = null;
    let dragMove = null;
    // The drag's last pointer event, aimed again every frame (startDrag).
    let held = null;

    const dragGesture = {
        move(event) {
            event.preventDefault();
            held = event;
            const to = dragMove(event);
            world.updateDrag(to.x, to.side);
        },
        end: () => world.endDrag(),
        // Abandoned, not dropped: the butt stays put and no card opens.
        cancel: () => world.cancelDrag(),
    };

    // The press that started a pan, while it could still be a tap.
    let tapStart = null;

    const panGesture = {
        move(event) {
            event.preventDefault();
            if (tapStart && pastTap(tapStart, event)) tapStart = null;
            world.updatePan(event.clientX);
        },
        end() {
            world.endPan();
            const to = tapStart && tapTo?.(tapStart, gestureRect);
            tapStart = null;
            if (!to) return;
            steered();
            world.walkTo(to.x, to.side);
        },
        cancel() {
            tapStart = null;
            world.endPan();
        },
    };

    /** The player is steering the Butt: any follow stops. */
    const steered = () => props.stage.steered?.();

    function onButtPointerDown(event) {
        if (state.confirmSlug || event.button > 0) return;
        steered();
        gestureRect = props.stage.beginGesture(dragGesture);
        dragMove = dragTo(event, gestureRect);
        held = null;
        world.startDrag(() => held && dragMove(held));
    }

    /** Only the bare background pans (or, tapped, sends the Butt there); the
     * butt drags and landmarks click. */
    function onBackgroundPointerDown(event) {
        if (state.confirmSlug || event.button > 0) return;
        gestureRect = props.stage.beginGesture(panGesture);
        tapStart = { clientX: event.clientX, clientY: event.clientY };
        world.startPan(event.clientX);
    }

    function onIdlerPointerDown(slug, event) {
        idlerPhysicsCtl.onPointerDown(slug, event);
    }

    // --- Keyboard ----------------------------------------------------------

    const landmarkEls = {};

    function setLandmarkEl(slug, el) {
        if (el) landmarkEls[slug] = el;
        else delete landmarkEls[slug];
    }

    function onLandmarkFocus(slug) {
        // Focus walks the butt there, so the keyboard route is a real
        // equivalent of dragging rather than a hidden list of links.
        if (state.confirmSlug) return;
        if (!placedFocus) steered();
        world.walkToLandmark(slug);
        // Focusing an off-screen button makes the browser scroll the (hidden)
        // overflow of the stage; the camera is the only thing allowed to
        // move the view, and a stray scrollLeft would offset every pointer
        // coordinate.
        props.stage.resetScroll();
    }

    const WALK_KEYS = { ArrowLeft: -1, ArrowRight: 1 };
    const CROSS_KEYS = { ArrowUp: "far", ArrowDown: "near" };

    function onKeydown(event) {
        const side = lanes && CROSS_KEYS[event.key];
        if (side) {
            event.preventDefault();
            steered();
            world.crossTo(side);
            return;
        }
        const dir = WALK_KEYS[event.key];
        if (!dir) return;
        event.preventDefault();
        steered();
        world.setWalk(dir);
    }

    function onKeyup(event) {
        const dir = WALK_KEYS[event.key];
        if (dir) world.stopWalk(dir);
    }

    /** Enter on the stage itself visits whichever landmark the butt is
     * already standing at. */
    function activateNearest() {
        if (state.confirmSlug) return;
        const landmark = nearestLandmark.value;
        if (landmark) world.openConfirm(landmark.slug);
    }

    /** The stage is done with an activation that showed nothing: just
     * unfreeze, leaving the butt and focus where they are. */
    function unfreeze() {
        world.closeConfirm();
    }

    /** The activation's card was cancelled: unfreeze and put focus back on
     * the landmark the butt was considering. */
    function release() {
        const id = state.confirmSlug;
        world.closeConfirm();
        nextTick(() => focusItem(id));
    }

    // A landmark that is a cast member greets the Butt when it walks up (the
    // toilet flushes), with whatever `greet` move the registry gives it.
    const landmarkCasts = {};

    function setLandmarkCast(slug, cast) {
        if (cast) landmarkCasts[slug] = cast;
        else delete landmarkCasts[slug];
    }

    watch(
        () => nearestLandmark.value?.slug,
        (slug) => {
            const cast = nearestLandmark.value?.cast;
            const greet = cast && CAST[cast].greet;
            if (greet) landmarkCasts[slug]?.play(greet);
        }
    );

    // --- Peek ----------------------------------------------------------------

    // The same useParallax the book cover uses. Both drawers turn it into a
    // small shift of the view; see each for what it moves.
    const { tilt, roll } = useParallax(peekTarget, {
        // Doubled so tilt/roll span [-1, 1] and the drawers' maxima are the
        // actual px rather than half of them.
        mouseTiltAdjust: (i) => i * 2,
        mouseRollAdjust: (i) => i * 2,
        deviceOrientationTiltAdjust: (i) => i * 2,
        deviceOrientationRollAdjust: (i) => i * 2,
    });

    // Deadband first: raw deviceorientation jitters by fractions of a degree
    // even on a stationary table, and without this the view never fully
    // settles. It also screens out the NaN useParallax emits before the stage
    // has been measured, which would otherwise latch inside useTransition —
    // see deadband().
    // Clamped because the device-orientation path is unbounded in a way the
    // mouse path is not: gamma runs to 90deg, which the doubling above turns
    // into 2, and a phone held sideways would otherwise swing twice as far as
    // the maxima promise.
    // useParallax names its outputs for a device's axes, not the screen's:
    // `tilt` is the horizontal source ((x - w/2)/w) and `roll` the vertical
    // one. Mapping them the other way round peeks 90deg off-axis. `roll` is
    // negated so both axes carry the view the same way the pointer moves.
    //
    // Kept as two scalar tweens rather than one array source: a computed
    // returning a fresh array is never Object.is-equal to the last, so
    // useTransition's watch would refire on every jittering
    // deviceorientation event and restart a 150ms rAF chain forever —
    // exactly the settling the deadband exists to produce.
    const rawPeekX = computed(() =>
        reduced.value ? 0 : clamp(deadband(tilt.value, PEEK_DEADBAND), -1, 1)
    );
    const rawPeekY = computed(() =>
        reduced.value ? 0 : clamp(deadband(-roll.value, PEEK_DEADBAND), -1, 1)
    );
    const peekX = useTransition(rawPeekX, { duration: 150 });
    const peekY = useTransition(rawPeekY, { duration: 150 });

    /** Focus on a landmark's button, e.g. the door the Butt just came out
     * of. */
    // Set while focus is put somewhere by the world (the door you came out
    // of), not moved by the player: that isn't steering.
    let placedFocus = false;

    function focusItem(id) {
        placedFocus = true;
        landmarkEls[id]?.focus({ preventScroll: true });
        placedFocus = false;
        props.stage.resetScroll();
    }

    /** Walks up beside someone else on the street (useFollow). */
    function walkUpTo(other) {
        world.walkUpTo(other.x, lanes && other.lane ? "near" : "far");
    }

    /** Walks to door `door` (an interactable here) and goes through it,
     * as dropping the Butt at it does (useFollow). */
    function walkThrough(door) {
        const landmark = landmarks.value.find((lm) => lm.slug === door.id);
        if (landmark) world.walkTo(landmark.x, landmark.side);
    }

    /** What the stage saves to come back to. */
    function position() {
        return { x: butt.x, side: butt.side };
    }

    const api = {
        setBounds: world.setBounds,
        focusItem,
        position,
        pause,
        resume,
        interrupt,
        onKeydown,
        onKeyup,
        activateNearest,
        unfreeze,
        release,
        walkUpTo,
        walkThrough,
        wiggle,
        tootAt,
        // The Garage's door, as it was left inside (only opened there).
        garageOpen: garageDoorOpen,
        bump: () => playButt("wobble"),
    };

    return {
        world,
        landmarks,
        butt,
        camera,
        nearestLandmark,
        reduced,
        idlers,
        puffs,
        unlockToot,
        greetingToot,
        buttCast,
        cast,
        buttLift,
        buttMoving,
        peekX,
        peekY,
        onButtPointerDown,
        onBackgroundPointerDown,
        onIdlerPointerDown,
        onLandmarkFocus,
        setLandmarkEl,
        setLandmarkCast,
        api,
    };
}
