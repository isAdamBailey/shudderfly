import { useTranslations } from "@/composables/useTranslations";
import { useVoiceRecorder } from "@/composables/useVoiceRecorder";
import { audioSeconds } from "@/utils/audio";
import { computed, onUnmounted, ref, toValue, watch } from "vue";

/**
 * Giving the site a recording: made here or picked as a file, checked against
 * the caller's limits, to play and redo before anything is sent.
 *
 * `limits`, `words` and `serverError` may be getters. Limits left out aren't
 * checked:
 * - `maxSeconds`: when recording stops by itself
 * - `maxKilobytes`: the largest file
 * - `minSeconds`: the shortest that will do
 * - `usedSeconds`: how much of a longer file will be used
 *
 * `words` are the caller's, translated: `unreadable`, `tooBig`, `tooShort`.
 * `onChange(file, seconds)` gets the File once it passes, with its length
 * when known, else null.
 */
export function useAudioInput({
    limits,
    words = {},
    fileName = "recording",
    serverError = "",
    onChange = () => {},
}) {
    const { t } = useTranslations();
    const {
        state,
        elapsed,
        clip,
        error: recorderError,
        start,
        stop,
        discard,
    } = useVoiceRecorder({ maxSeconds: toValue(limits).maxSeconds });

    const recording = computed(() => state.value === "recording");
    const upload = ref(null); // { url, seconds, measuring }
    // Why the file or recording can't be used.
    const problem = ref("");

    // What there is to play: { url, seconds }, or null.
    const current = computed(() =>
        clip.value
            ? { url: clip.value.url, seconds: clip.value.duration }
            : upload.value
    );
    const recorded = computed(() => !!clip.value);
    const measuring = computed(() => !!upload.value?.measuring);
    const trimmed = computed(
        () => upload.value?.seconds > toValue(limits).usedSeconds
    );
    // Why it couldn't record, for a caller that says it aloud.
    const recorderErrorText = computed(() =>
        recorderError.value ? t(`voice.${recorderError.value}`) : ""
    );
    const errorText = computed(
        () => recorderErrorText.value || problem.value || toValue(serverError)
    );
    // The newest is the one to show.
    watch(
        () => toValue(serverError),
        (error) => {
            if (error) recorderError.value = null;
        }
    );

    const problemWith = (file, seconds) => {
        const { maxKilobytes, minSeconds } = toValue(limits);
        const { unreadable, tooBig, tooShort } = toValue(words);

        if (file.type && !/^(audio|video)\/|\/ogg$/.test(file.type)) {
            return unreadable;
        }
        if (file.size > maxKilobytes * 1024) return tooBig;
        // When the browser can't tell, the server measures it.
        if (seconds !== null && seconds < minSeconds) return tooShort;
        return "";
    };

    function use(file, seconds) {
        problem.value = problemWith(file, seconds);
        if (problem.value) onChange(null, null);
        else onChange(file, seconds);
    }

    function dropUpload() {
        if (upload.value) URL.revokeObjectURL(upload.value.url);
        upload.value = null;
    }

    function clear() {
        dropUpload();
        discard();
        problem.value = "";
        onChange(null, null);
    }

    // What's there goes only once the microphone is on.
    async function record() {
        await start();
        if (recording.value) {
            problem.value = "";
            dropUpload();
        }
        if (!current.value) onChange(null, null);
    }

    watch(clip, (made) => {
        if (!made) return;
        const { type } = made.blob;
        use(
            new File([made.blob], `${fileName}.${made.extension}`, { type }),
            made.duration
        );
    });

    async function pick(file) {
        clear();
        recorderError.value = null;
        const url = URL.createObjectURL(file);
        upload.value = { url, seconds: null, measuring: true };
        const seconds = await audioSeconds(url);

        // Another was picked, or a recording started, meanwhile.
        if (upload.value?.url !== url) return;
        upload.value.seconds = seconds;
        upload.value.measuring = false;
        use(file, seconds);
    }

    onUnmounted(dropUpload);

    return {
        recording,
        elapsed,
        current,
        recorded,
        measuring,
        trimmed,
        errorText,
        recorderErrorText,
        record,
        // Also gives up on a recording still waiting for the microphone.
        stop,
        pick,
        clear,
    };
}
