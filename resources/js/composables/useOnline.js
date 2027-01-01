/* global route */
import { speakPhrase } from "@/composables/speechPlayback";
import { useFlashMessage } from "@/composables/useFlashMessage";
import { useSiteSetting } from "@/composables/useSiteSetting";
import { useTranslations } from "@/composables/useTranslations";
import { isAvatar } from "@/constants/avatars";
import { channelName } from "@/utils/broadcastChannel";
import { microphoneInUse } from "@/utils/microphone";
import { sameId } from "@/utils/object";
import { whenEcho } from "@/utils/whenEcho";
import { usePage } from "@inertiajs/vue3";
import {
    computed,
    effectScope,
    onScopeDispose,
    reactive,
    readonly,
    ref,
    shallowRef,
    watch,
} from "vue";

// Who has the site open right now, and waves between them. One piece of state
// for the whole page load: every Inertia visit unmounts one layout and mounts
// another, and leaving the channel each time would make everyone flicker off
// and on for everyone else (and bill Pusher for it). So the channels outlive
// the layouts, and are only left once nothing has wanted them for LINGER_MS.
//
// Two channels, both refused by the server while `world_together_enabled` is
// off: `online` (presence, everyone) and `waves.{id}` (private, waves at you).

export const LINGER_MS = 3000;
// The wait before waving at the same person again. The server holds to it
// (WaveController::EVERY_SECONDS); this only greys out the button.
export const WAVE_EVERY_MS = 10000;
export const WAVE_SHOWN_MS = 8000;
// A wave at a tab nobody is looking at waits this long for them, then goes.
export const WAVE_WAITS_MS = 60000;
// Says which wave a tab has shown, so the person's other tabs don't show it
// again later (a `storage` event only reaches the others).
const SHOWN_KEY = "waves.shown";
// After joining again, how long people have to say they're still in the scene
// they were in before.
export const PLACES_KEPT_MS = 3000;
// Someone with a new avatar leaves and comes straight back. If they aren't
// back within this, they've gone.
export const COME_BACK_MS = 5000;
// This tab, among a person's others: each may be in a scene of its own.
const TAB = Math.random().toString(36).slice(2, 10);

const members = ref([]);
/** Whether `online` has said who's here. */
const ready = ref(false);
/** Which Games World scenes each person said they're in: user id →
 * [{ tab, scene }], the last said last. Someone not in the world has none. */
const places = ref({});
/** The Games World this page shows, or null: see useOnline()'s `world`. */
const world = shallowRef(null);
let placesTimer = null;
// The scene you're in, or null, and whether the others may think you're in one.
let myScene = null;
let saidScene = false;
let online = null;
// Whether `online` has let us in: nothing can be whispered on it before.
let subscribed = false;
// Whether to join again once it has, for an avatar picked meanwhile.
let rejoinNext = false;
// Your avatar, and the one the channel has for you. They differ while another
// tab or device of yours stays joined as you were: Pusher keeps what the
// first of them said.
let myAvatar = null;
let joinedAs = null;
/** People joining again with a new avatar: user id → { timer, left }. */
const comingBack = new Map();
/** Ids waved at within WAVE_EVERY_MS. */
const waved = reactive({});
/** Waves still to show: [{ id, from: { id, name, avatar }, back, text, at }]. */
let waiting = [];
/** Ids of waves other tabs have shown, the latest last. */
let shownIds = [];
/** The wave on screen, or null. */
const wave = ref(null);
let hideTimer = null;

let consumers = 0;
let scope = null;
let lingerTimer = null;
let cancelWait = null;
// Whose channels are open, or null.
let connectedAs = null;
// A channel refused us: the setting went off, or the server had a moment.
// Pages changing no longer rejoin by themselves, so retry() does.
let refused = false;
let t = (key) => key;
// retry() for whoever is signed in, while the setting is on.
let retryHere = null;

function connect(userId) {
    refused = false;
    cancelWait = whenEcho((echo) => {
        cancelWait = null;
        connectedAs = userId;
        try {
            joinOnline(echo);
            echo.private(channelName(`waves.${userId}`))
                .listen(".Waved", receive)
                .error(() => (refused = true));
        } catch (e) {
            console.error("Error joining who's online:", e);
        }
    });
    document.addEventListener("visibilitychange", lookedAt);
    window.addEventListener("storage", shownElsewhere);
    window.addEventListener("pagehide", tabGoing);
    window.addEventListener("pageshow", tabBack);
}

function joinOnline(echo) {
    subscribed = false;
    rejoinNext = false;
    online = echo
        .join(channelName("online"))
        .here((here) => {
            subscribed = true;
            joinedAs =
                here.find((m) => sameId(m.id, connectedAs))?.avatar ?? null;
            forgetComingBack();
            members.value = here;
            ready.value = true;
            forgetOldPlaces();
            // Out of the world is said again too: the first time may
            // have been lost with the connection.
            if (myScene !== null || saidScene) tellPlace();
            whisper("where", {});
            if (rejoinNext) rejoin();
            else if (joinedAs !== myAvatar) tellAvatar();
        })
        .joining((member) => {
            forgetComingBack(member.id);
            members.value = [
                ...members.value.filter((m) => !sameId(m.id, member.id)),
                member,
            ];
        })
        .leaving((member) => {
            const back = comingBack.get(String(member.id));
            if (back) back.left = true;
            else gone(member.id);
        })
        .error(() => {
            subscribed = false;
            members.value = [];
            ready.value = false;
            refused = true;
        })
        .listenForWhisper("place", hearPlace)
        .listenForWhisper("avatar", hearAvatar)
        // Someone's tab has just come. Asked rather than told on
        // `joining`, which says nothing of a person's second tab.
        .listenForWhisper("where", () => {
            if (myScene !== null) tellPlace();
            if (joinedAs !== myAvatar) tellAvatar();
        });
}

function tellAvatar() {
    whisper("avatar", { avatar: myAvatar });
}

/** Joins `online` again with a new avatar: what the others know of you is
 * fixed when you join. They're told first, so they don't take it for leaving,
 * and because nobody hears you join while another tab of yours is there.
 * Your own list, place and waves stay as they are. */
function rejoin() {
    if (connectedAs === null) return;
    // Not let in before: trying again joins with it.
    if (refused) return retryHere();
    // Still being let in, maybe as you were: again once that's done.
    if (!subscribed) {
        rejoinNext = true;
        return;
    }
    tellAvatar();
    try {
        window.Echo.leave(channelName("online"));
        joinOnline(window.Echo);
    } catch (e) {
        console.error("Error joining who's online again:", e);
        refused = true;
    }
}

/** Someone has a new avatar, and may be about to join again with it. It may
 * be you, in another tab. */
function hearAvatar(data, meta) {
    const id = meta?.user_id;
    const avatar = data?.avatar;
    if (avatar !== null && !isAvatar(avatar)) return;
    if (!members.value.some((m) => sameId(m.id, id))) return;
    if (sameId(id, connectedAs)) myAvatar = avatar;
    members.value = members.value.map((m) =>
        sameId(m.id, id) ? { ...m, avatar } : m
    );
    forgetComingBack(id);
    const timer = setTimeout(() => {
        const back = comingBack.get(String(id));
        comingBack.delete(String(id));
        if (back.left) gone(id);
    }, COME_BACK_MS);
    comingBack.set(String(id), { timer, left: false });
}

/** Stops waiting for `id` to come back, or for everyone. */
function forgetComingBack(id = null) {
    const ids = id === null ? [...comingBack.keys()] : [String(id)];
    for (const key of ids) {
        clearTimeout(comingBack.get(key)?.timer);
        comingBack.delete(key);
    }
}

function gone(id) {
    members.value = members.value.filter((m) => !sameId(m.id, id));
    places.value = { ...places.value, [id]: [] };
}

function leaveChannels() {
    cancelWait?.();
    cancelWait = null;
    document.removeEventListener("visibilitychange", lookedAt);
    window.removeEventListener("storage", shownElsewhere);
    window.removeEventListener("pagehide", tabGoing);
    window.removeEventListener("pageshow", tabBack);
    clearTimeout(placesTimer);
    forgetComingBack();
    subscribed = false;
    if (connectedAs !== null) {
        window.Echo?.leave(channelName("online"));
        window.Echo?.leave(channelName(`waves.${connectedAs}`));
        connectedAs = null;
    }
    online = null;
    members.value = [];
    places.value = {};
    ready.value = false;
}

/** Whispers to everyone online. Pusher bills a whisper nobody hears, so alone
 * nothing goes: whoever comes asks. */
function whisper(event, data) {
    if (!subscribed || members.value.length < 2) return false;
    try {
        online.whisper(event, data);
        return true;
    } catch (e) {
        console.warn("Couldn't whisper to who's online:", e);
        return false;
    }
}

/** Tells them which scene of the Games World this tab is in, or that it has
 * left it. Said from a hidden tab too: it's rare, and they'd think you gone. */
function tellPlace(scene = myScene) {
    if (whisper("place", { scene, tab: TAB })) saidScene = scene !== null;
}

function setPlace(scene) {
    if (scene === myScene) return;
    myScene = scene;
    tellPlace();
    // Kept, as there's no knowing it went: joining again says so once more.
    if (scene === null) saidScene = true;
}

// Closing this tab doesn't leave the channel while the person has another
// open, so it says so itself; coming back from history undoes it.
function tabGoing() {
    if (myScene !== null) tellPlace(null);
}

function tabBack({ persisted }) {
    if (persisted && myScene !== null) tellPlace();
}

/** Someone says which scene a tab of theirs is in, or null for out of the
 * world. Pusher says who sent it, so nobody can speak for someone else. */
function hearPlace(data, meta) {
    const id = meta?.user_id;
    const { scene, tab = "" } = data ?? {};
    if (typeof tab !== "string" || !/^\w{0,20}$/.test(tab)) return;
    if (
        scene !== null &&
        !(typeof scene === "string" && /^[\w.-]{1,100}$/.test(scene))
    ) {
        return;
    }
    const others = (places.value[id] ?? []).filter((p) => p.tab !== tab);
    places.value = {
        ...places.value,
        [id]: scene === null ? others : [...others, { tab, scene }],
    };
}

/** On joining (again), what was heard before may be out of date. Whoever is
 * still in the world answers `where`; the rest goes shortly, not at once, so
 * a follow isn't dropped over a moment's lost connection. */
function forgetOldPlaces() {
    const old = new Set(Object.values(places.value).flat());
    clearTimeout(placesTimer);
    if (!old.size) return;
    placesTimer = setTimeout(() => {
        places.value = Object.fromEntries(
            Object.entries(places.value).map(([id, tabs]) => [
                id,
                tabs.filter((place) => !old.has(place)),
            ])
        );
    }, PLACES_KEPT_MS);
}

/** Joins again if a channel refused us, or if Echo came after we'd stopped
 * waiting for it. Tried on each new page and on coming back to the tab. */
function retry(userId) {
    if (!refused && (connectedAs !== null || !window.Echo)) return;
    leaveChannels();
    connect(userId);
}

function disconnect() {
    leaveChannels();
    refused = false;
    waiting = [];
    clearTimeout(hideTimer);
    wave.value = null;
}

function lookedAt() {
    if (document.visibilityState !== "visible") return;
    retryHere();
    showNext();
}

function receive({ id, from, back } = {}) {
    if (!id || !from?.name) return;
    // Several from one person while nobody was looking are one wave.
    waiting = waiting.filter((w) => !sameId(w.from.id, from.id));
    // One that answers yours says so, or it reads as if they'd waved first.
    const text = t(back ? "waves.waved_back" : "waves.waving", {
        name: from.name,
    });
    waiting.push({ id, from, back: !!back, text, at: Date.now() });
    showNext();
}

/** Shows the next wave, once the last has gone and someone is looking. */
function showNext() {
    if (wave.value || document.visibilityState !== "visible") return;
    waiting = waiting.filter(
        (w) => Date.now() - w.at < WAVE_WAITS_MS && !wasShownElsewhere(w.id)
    );
    const next = waiting.shift();
    if (!next) return;

    wave.value = next;
    try {
        localStorage.setItem(SHOWN_KEY, next.id);
    } catch {
        // No storage: another tab may show it too.
    }
    // Queued behind anything being read, so a story isn't cut off. Not said
    // at all into a recording.
    if (!microphoneInUse()) {
        speakPhrase(next.text);
    }
    hideTimer = setTimeout(() => dismissWave(next.id), WAVE_SHOWN_MS);
}

/** Ends the wave `id`, unless another has already taken its place. */
function dismissWave(id) {
    if (wave.value?.id !== id) return;
    clearTimeout(hideTimer);
    wave.value = null;
    showNext();
}

// Each tab has its own socket, so another may show a wave before it gets here:
// the last few shown are remembered. Storage is read too, since its event can
// be later still.
function shownElsewhere({ key, newValue }) {
    if (key === SHOWN_KEY && newValue) {
        shownIds = [...shownIds.slice(-19), newValue];
    }
}

function wasShownElsewhere(id) {
    if (shownIds.includes(id)) return true;
    try {
        return localStorage.getItem(SHOWN_KEY) === id;
    } catch {
        return false;
    }
}

function start() {
    const page = usePage();
    const enabled = useSiteSetting("world_together_enabled");
    ({ t } = useTranslations());
    // Detached: it belongs to the page load, not to whichever layout was first.
    scope = effectScope(true);
    const userIdNow = () =>
        (enabled.value && page.props.auth?.user?.id) || null;
    retryHere = () => {
        const userId = userIdNow();
        if (userId) retry(userId);
    };
    scope.run(() => {
        watch(
            [userIdNow, () => page.props.auth?.user],
            ([userId, user], [lastUserId]) => {
                const told = myAvatar;
                myAvatar = user?.avatar ?? null;
                if (userId && userId === lastUserId) {
                    // Saved by now, so joining again gives the others the
                    // new one. Not compared with this page's last, which is
                    // out of date once you've picked in another tab.
                    if (myAvatar !== told) rejoin();
                    return;
                }
                disconnect();
                if (userId) connect(userId);
            },
            { immediate: true }
        );
    });
}

/** Out of everything, at once (also how a test starts afresh). */
export function stop() {
    clearTimeout(lingerTimer);
    lingerTimer = null;
    scope?.stop();
    scope = null;
    myScene = null;
    saidScene = false;
    disconnect();
}

/**
 * - `enabled`: whether the setting is on.
 * - `others`: everyone else online, by name: [{ id, name, avatar, scene }],
 *   `scene` the one they're in while in the Games World, else null; `ready`
 *   once the channel has said who's there.
 * - `setPlace(scene)`: tells them the scene you're in, or null.
 * - `world`: while this page is the Games World, what the list can do there
 *   (GamesWorld.vue sets it): `placeName(scene)`, `place` (yours), `leader`
 *   (who you follow), `follow(id)`, `stop()`, `invitees`, `invite(ids)`.
 * - `wave`: the wave at you to show now, or null; `dismissWave(id)` ends it.
 * - `waveAt(id)`: wave at someone; `waved[id]` is true until you can again.
 */
export function useOnline() {
    const page = usePage();
    const enabled = useSiteSetting("world_together_enabled");
    const { setFlashMessage } = useFlashMessage();

    clearTimeout(lingerTimer);
    lingerTimer = null;
    consumers++;
    if (scope) retryHere();
    else start();

    onScopeDispose(() => {
        consumers--;
        if (consumers === 0) lingerTimer = setTimeout(stop, LINGER_MS);
    });

    const others = computed(() =>
        members.value
            .filter((m) => !sameId(m.id, page.props.auth?.user?.id))
            .map((m) => ({
                ...m,
                scene: places.value[m.id]?.slice(-1)[0]?.scene ?? null,
            }))
            .sort((a, b) => a.name.localeCompare(b.name))
    );

    async function waveAt(id) {
        if (waved[id]) return;
        waved[id] = true;
        try {
            await window.axios.post(route("waves.store", id));
        } catch (e) {
            // Too soon (waved from another tab) is as good as waved.
            if (e?.response?.status !== 429) {
                delete waved[id];
                setFlashMessage("error", t("waves.failed"));
                return;
            }
        }
        setTimeout(() => delete waved[id], WAVE_EVERY_MS);
    }

    return {
        enabled,
        others,
        ready: readonly(ready),
        setPlace,
        world,
        wave: readonly(wave),
        dismissWave,
        waveAt,
        waved: readonly(waved),
    };
}
