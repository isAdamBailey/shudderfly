<script setup>
import InputError from "@/Components/InputError.vue";
import VoiceClipPlayer from "@/Components/Messages/VoiceClipPlayer.vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";
import { useTranslations } from "@/composables/useTranslations";
import { useVoiceRecorder } from "@/composables/useVoiceRecorder";
import { audioSeconds } from "@/utils/audio";
import { formatClock } from "@/utils/time";
import { computed, onUnmounted, ref, watch } from "vue";

/**
 * A sample to make a voice from, recorded here or uploaded, to play and redo
 * before it's sent. Emits the File once it fits the limits, else null.
 */
const props = defineProps({
    limits: { type: Object, required: true },
    sampleBigMessage: { type: String, required: true },
    // What the server said of the one it was sent.
    error: { type: String, default: "" },
});

const emit = defineEmits(["change", "measuring"]);

const { t } = useTranslations();
const {
    state,
    elapsed,
    clip,
    error: recorderError,
    start,
    stop,
    discard,
} = useVoiceRecorder({ maxSeconds: props.limits.maxSeconds });

const recording = computed(() => state.value === "recording");
const fileInput = ref(null);
const upload = ref(null); // { url, seconds, measuring }
// Why the file or recording can't be used.
const problem = ref("");

const shown = computed(() =>
    clip.value
        ? { url: clip.value.url, seconds: clip.value.duration }
        : upload.value
);
const errorText = computed(() => {
    if (recorderError.value) return t(`voice.${recorderError.value}`);
    if (problem.value) return problem.value;
    return props.error;
});
// The newest is the one to show.
watch(
    () => props.error,
    (error) => {
        if (error) recorderError.value = null;
    }
);
watch(
    () => !!upload.value?.measuring,
    (measuring) => emit("measuring", measuring)
);

const isTrimmed = computed(
    () => upload.value?.seconds > props.limits.maxSeconds
);

const problemWith = (file, seconds) => {
    if (file.type && !/^(audio|video)\/|\/ogg$/.test(file.type)) {
        return t("ai_voice.added.sample_unreadable");
    }
    if (file.size > props.limits.maxKilobytes * 1024) {
        return props.sampleBigMessage;
    }
    // When the browser can't tell, the server measures it.
    if (seconds !== null && seconds < props.limits.minSeconds) {
        return t("ai_voice.added.sample_short", {
            seconds: props.limits.minSeconds,
        });
    }
    return "";
};

function use(file, seconds) {
    problem.value = problemWith(file, seconds);
    emit("change", problem.value ? null : file);
}

function dropUpload() {
    if (upload.value) URL.revokeObjectURL(upload.value.url);
    upload.value = null;
}

function clear() {
    dropUpload();
    discard();
    problem.value = "";
    emit("change", null);
}

// The sample there is goes only once the microphone is on.
async function record() {
    await start();
    if (recording.value) {
        problem.value = "";
        dropUpload();
    }
    if (!shown.value) emit("change", null);
}

watch(clip, (recorded) => {
    if (!recorded) return;
    const type = recorded.blob.type;
    use(
        new File([recorded.blob], `sample.${recorded.extension}`, { type }),
        recorded.duration
    );
});

async function onFile(event) {
    const file = event.target.files?.[0];
    // So that picking the same file again is noticed.
    event.target.value = "";
    if (!file) return;

    clear();
    recorderError.value = null;
    const picked = {
        url: URL.createObjectURL(file),
        seconds: null,
        measuring: true,
    };
    upload.value = picked;
    const seconds = await audioSeconds(picked.url);

    // Another was picked, or a recording started, meanwhile.
    if (upload.value?.url !== picked.url) return;
    upload.value.seconds = seconds;
    upload.value.measuring = false;
    use(file, seconds);
}

onUnmounted(dropUpload);

// Also gives up on a recording still waiting for the microphone.
defineExpose({ stop });
</script>

<template>
    <div class="space-y-4">
        <ul
            class="list-disc space-y-1 pl-5 text-sm text-gray-700 dark:text-gray-300"
        >
            <li>{{ t("ai_voice.added.tip_speaker") }}</li>
            <li>{{ t("ai_voice.added.tip_quiet") }}</li>
            <li>
                {{
                    t("ai_voice.added.tip_length", {
                        from: limits.recommendedSeconds[0],
                        to: limits.recommendedSeconds[1],
                        min: limits.minSeconds,
                        longest: limits.maxSeconds,
                    })
                }}
            </li>
        </ul>

        <figure class="rounded-md bg-gray-100 p-4 dark:bg-gray-700">
            <figcaption
                class="text-sm font-semibold text-gray-700 dark:text-gray-200"
            >
                {{ t("ai_voice.added.passage_label") }}
            </figcaption>
            <blockquote
                class="mt-2 text-lg leading-relaxed text-gray-900 dark:text-gray-100"
            >
                {{ t("ai_voice.added.passage") }}
            </blockquote>
        </figure>

        <div
            v-if="recording"
            class="flex items-center gap-3 rounded-md bg-red-50 px-3 py-2 text-red-800 dark:bg-red-950/40 dark:text-red-200"
        >
            <span
                class="h-3 w-3 shrink-0 animate-pulse rounded-full bg-red-600"
                aria-hidden="true"
            ></span>
            <span class="font-semibold" role="status">
                {{ t("voice.recording") }}
            </span>
            <span class="ml-auto font-semibold tabular-nums">
                {{ formatClock(elapsed) }} /
                {{ formatClock(limits.maxSeconds) }}
            </span>
        </div>
        <div v-else-if="shown" class="flex flex-wrap items-center gap-3">
            <VoiceClipPlayer
                :src="shown.url"
                :duration="shown.seconds"
                :label="t('ai_voice.added.sample')"
            />
            <SecondaryButton class="min-h-11" @click="clear">
                {{ t("voice.discard") }}
            </SecondaryButton>
        </div>
        <p
            v-if="isTrimmed"
            class="text-sm text-amber-700 dark:text-amber-300"
            role="status"
        >
            {{
                t("ai_voice.added.sample_trimmed", {
                    seconds: limits.maxSeconds,
                })
            }}
        </p>

        <InputError :message="errorText" role="alert" />

        <div class="flex flex-wrap gap-3">
            <button
                type="button"
                data-test="sample-record"
                class="btn-bulge inline-flex min-h-11 items-center gap-2 rounded-md bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-gray-800"
                @click="recording ? stop() : record()"
            >
                <i
                    :class="[
                        recording ? 'ri-stop-fill' : 'ri-mic-fill',
                        'text-xl leading-none',
                    ]"
                    aria-hidden="true"
                ></i>
                {{
                    recording
                        ? t("voice.stop")
                        : clip
                        ? t("voice.re_record")
                        : t("ai_voice.added.record")
                }}
            </button>
            <SecondaryButton
                v-if="!recording"
                class="min-h-11"
                @click="fileInput.click()"
            >
                {{ t("ai_voice.added.upload") }}
            </SecondaryButton>
            <input
                ref="fileInput"
                type="file"
                class="hidden"
                data-test="sample-file"
                accept="audio/*,video/mp4,video/webm,.wav,.mp3,.m4a,.webm,.ogg"
                @change="onFile"
            />
        </div>
    </div>
</template>
