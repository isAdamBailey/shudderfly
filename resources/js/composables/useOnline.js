/* global route */
import { speakPhrase } from "@/composables/speechPlayback";
import { useFlashMessage } from "@/composables/useFlashMessage";
import { useSiteSetting } from "@/composables/useSiteSetting";
import { useTranslations } from "@/composables/useTranslations";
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

const members = ref([]);
/** Ids waved at within WAVE_EVERY_MS. */
const waved = reactive({});
/** Waves still to show: [{ id, from: { id, name, avatar }, at }]. */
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
            echo.join(channelName("online"))
                .here((here) => (members.value = here))
                .joining((member) => {
                    members.value = [
                        ...members.value.filter(
                            (m) => !sameId(m.id, member.id)
                        ),
                        member,
                    ];
                })
                .leaving((member) => {
                    members.value = members.value.filter(
                        (m) => !sameId(m.id, member.id)
                    );
                })
                .error(() => {
                    members.value = [];
                    refused = true;
                });
            echo.private(channelName(`waves.${userId}`))
                .listen(".Waved", receive)
                .error(() => (refused = true));
        } catch (e) {
            console.error("Error joining who's online:", e);
        }
    });
    document.addEventListener("visibilitychange", lookedAt);
    window.addEventListener("storage", shownElsewhere);
}

function leaveChannels() {
    cancelWait?.();
    cancelWait = null;
    document.removeEventListener("visibilitychange", lookedAt);
    window.removeEventListener("storage", shownElsewhere);
    if (connectedAs !== null) {
        window.Echo?.leave(channelName("online"));
        window.Echo?.leave(channelName(`waves.${connectedAs}`));
        connectedAs = null;
    }
    members.value = [];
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

function receive({ id, from } = {}) {
    if (!id || !from?.name) return;
    // Several from one person while nobody was looking are one wave.
    waiting = waiting.filter((w) => !sameId(w.from.id, from.id));
    waiting.push({ id, from, at: Date.now() });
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
        speakPhrase(t("waves.waving", { name: next.from.name }));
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
            userIdNow,
            (userId) => {
                disconnect();
                if (userId) connect(userId);
            },
            { immediate: true }
        );
    });
}

function stop() {
    lingerTimer = null;
    scope?.stop();
    scope = null;
    disconnect();
}

/**
 * - `enabled`: whether the setting is on.
 * - `others`: everyone else online, by name: [{ id, name, avatar }].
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
        wave: readonly(wave),
        dismissWave,
        waveAt,
        waved: readonly(waved),
    };
}
