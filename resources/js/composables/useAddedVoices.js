/* global route */
import { useTranslations } from "@/composables/useTranslations";
import { router } from "@inertiajs/vue3";
import axios from "axios";
import { computed, onUnmounted, ref } from "vue";

const POLL_MS = 4000;

/**
 * The voices admins have added (issue #237) and what can be done to them.
 *
 * Every action resolves to the voice as it now is, or null when it's gone,
 * and rejects with an object of messages by field, where `general` is for
 * anything that isn't a field's. While something is being made or deleted the
 * list is polled.
 */
export function useAddedVoices() {
    const { t } = useTranslations();

    const voices = ref([]);
    const limits = ref(null);
    const loadError = ref(null);
    const busy = ref(false);
    const full = computed(
        () => !!limits.value && voices.value.length >= limits.value.maxVoices
    );

    let timer = null;
    let unmounted = false;
    // A list asked for before an action, or a later list, is out of date.
    let changes = 0;

    const pollSoon = () => {
        clearTimeout(timer);
        if (!unmounted && voices.value.some((voice) => voice.inProgress)) {
            timer = setTimeout(load, POLL_MS);
        }
    };

    async function load() {
        clearTimeout(timer);
        const asOf = ++changes;
        let refused = false;

        try {
            const { data } = await axios.get(route("admin.added-voices.index"));
            if (asOf === changes && !busy.value) {
                voices.value = data.voices;
                limits.value = data.limits;
            }
            loadError.value = null;
        } catch (error) {
            const status = error?.response?.status;
            // Signed out, or no longer an admin: asking again won't help.
            refused = status >= 400 && status < 500 && status !== 429;
            if (refused || !limits.value) {
                // Without a provider key the server has none of this.
                loadError.value =
                    status === 404
                        ? t("ai_voice.added.not_configured")
                        : messagesFrom(error).general;
            }
        }

        if (!refused) pollSoon();
    }

    // A field's first message by its name; `general` for anything else.
    function messagesFrom(error) {
        const { status, data } = error?.response ?? {};

        if (status === 422 && data?.errors) {
            return Object.fromEntries(
                Object.entries(data.errors).map(([field, [message]]) => [
                    field,
                    message,
                ])
            );
        }
        // Too big for the web server, so it never reached our own check.
        if (status === 413) {
            return { sample: sampleBigMessage() };
        }
        if (status === 409 && data?.message) {
            return { general: data.message };
        }
        if (status === 429) {
            return { general: t("ai_voice.added.too_many_tries") };
        }
        return { general: t("ai_voice.added.failure.other") };
    }

    const sampleBigMessage = () =>
        t("ai_voice.added.sample_big", {
            max: Math.floor(limits.value.maxKilobytes / 1024),
        });

    function put(key, voice) {
        const index = voices.value.findIndex((each) => each.key === key);
        if (!voice) {
            voices.value = voices.value.filter((each) => each.key !== key);
        } else if (index === -1) {
            voices.value = [...voices.value, voice];
        } else {
            voices.value[index] = voice;
        }
    }

    async function run(request, key = null) {
        if (busy.value) return Promise.reject({});

        busy.value = true;
        changes++;
        let stale = false;

        try {
            const { data } = await request();
            put(key, data.voice);
            return data.voice;
        } catch (error) {
            // It may not be as it was shown, or it may have been done and the
            // answer lost.
            stale = ![413, 422, 429].includes(error?.response?.status);
            throw messagesFrom(error);
        } finally {
            busy.value = false;
            changes++;
            stale ? load() : pollSoon();
        }
    }

    // Who can be picked, or what they're called, has changed.
    async function runAndShare(request, key) {
        const voice = await run(request, key);
        router.reload({
            only: ["aiVoice"],
            preserveScroll: true,
            async: true,
        });
        return voice;
    }

    const url = (action, voice) =>
        route(`admin.added-voices.${action}`, voice?.key);

    const form = (fields) => {
        const data = new FormData();
        Object.entries(fields).forEach(([name, value]) =>
            data.append(name, value)
        );
        return data;
    };

    onUnmounted(() => {
        unmounted = true;
        clearTimeout(timer);
    });

    return {
        voices,
        limits,
        loadError,
        busy,
        full,
        load,
        sampleBigMessage,
        add: ({ name, sample }) =>
            run(() =>
                axios.post(url("store"), form({ name, consent: 1, sample }))
            ),
        replace: (voice, sample) =>
            run(
                () =>
                    axios.post(
                        url("replace", voice),
                        form({ consent: 1, sample })
                    ),
                voice.key
            ),
        retry: (voice) => run(() => axios.post(url("retry", voice)), voice.key),
        accept: (voice) =>
            run(
                () =>
                    axios.post(url("accept", voice), {
                        take: voice.replacement,
                    }),
                voice.key
            ),
        rename: (voice, name) =>
            runAndShare(
                () => axios.patch(url("rename", voice), { name }),
                voice.key
            ),
        offer: (voice) =>
            runAndShare(() => axios.put(url("offer", voice)), voice.key),
        stopOffering: (voice) =>
            runAndShare(
                () => axios.delete(url("stop-offering", voice)),
                voice.key
            ),
        remove: (voice) =>
            runAndShare(() => axios.delete(url("destroy", voice)), voice.key),
    };
}
