<script setup>
import RecordingPlayback from "@/Components/Audio/RecordingPlayback.vue";
import RecordingStatus from "@/Components/Audio/RecordingStatus.vue";
import InputError from "@/Components/InputError.vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";
import { useAudioInput } from "@/composables/useAudioInput";
import { useTranslations } from "@/composables/useTranslations";
import { useVoiceClipPlayback } from "@/composables/useVoiceClipPlayback";
import { ref, watch } from "vue";

/**
 * Record or upload, play, redo or throw away. Emits `change` with the File
 * and its length once it fits the limits, else null. Guidance goes in the slot.
 */
const props = defineProps({
    // As useAudioInput() takes them.
    limits: { type: Object, required: true },
    // Translated: `label`, `record`, `recordAgain`, `upload`, `discard`,
    // `unreadable` and `tooBig`, with `tooShort` and `trimmed` where there's
    // a limit for them.
    words: { type: Object, required: true },
    // What a recording's file is called, without its extension.
    fileName: { type: String, default: undefined },
    // What the server said of the one it was sent.
    error: { type: String, default: "" },
});

const emit = defineEmits(["change", "measuring", "recording"]);

const { t } = useTranslations();
const {
    recording,
    elapsed,
    current,
    recorded,
    measuring,
    trimmed,
    errorText,
    record,
    stop,
    pick,
    clear,
} = useAudioInput({
    limits: () => props.limits,
    words: () => props.words,
    fileName: props.fileName,
    serverError: () => props.error,
    onChange: (file, seconds) => emit("change", file, seconds),
});

watch(measuring, (now) => emit("measuring", now));
watch(recording, (now) => emit("recording", now));

const fileInput = ref(null);

function onFile(event) {
    const file = event.target.files?.[0];
    // So that picking the same file again is noticed.
    event.target.value = "";
    if (file) pick(file);
}

const { playingSrc, stopVoiceClip } = useVoiceClipPlayback();

/** Ends a recording in progress, or the one here playing, and keeps it. */
function stopAll() {
    stop();
    if (playingSrc.value === current.value?.url) stopVoiceClip();
}

defineExpose({ stop: stopAll });
</script>

<template>
    <div class="space-y-4">
        <slot />

        <RecordingStatus
            v-if="recording"
            :elapsed="elapsed"
            :max-seconds="limits.maxSeconds"
        />
        <RecordingPlayback
            v-else-if="current"
            :src="current.url"
            :seconds="current.seconds"
            :label="words.label"
            :discard-label="words.discard"
            @discard="clear"
        />
        <p
            v-if="trimmed"
            class="text-sm text-amber-700 dark:text-amber-300"
            role="status"
        >
            {{ words.trimmed }}
        </p>

        <InputError :message="errorText" role="alert" />

        <div class="flex flex-wrap gap-3">
            <button
                type="button"
                data-test="audio-record"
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
                        : recorded
                        ? words.recordAgain
                        : words.record
                }}
            </button>
            <SecondaryButton
                v-if="!recording"
                class="min-h-11"
                @click="fileInput.click()"
            >
                {{ words.upload }}
            </SecondaryButton>
            <input
                ref="fileInput"
                type="file"
                class="hidden"
                data-test="audio-file"
                accept="audio/*,video/mp4,video/webm,.wav,.mp3,.m4a,.webm,.ogg"
                @change="onFile"
            />
        </div>
    </div>
</template>
