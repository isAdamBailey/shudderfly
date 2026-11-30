<script setup>
import { useVoiceClipPlayback } from "@/composables/useVoiceClipPlayback";
import { useTranslations } from "@/composables/useTranslations";
import { formatClock } from "@/utils/time";
import { computed, onUnmounted, watch } from "vue";

const props = defineProps({
    src: { type: String, required: true },
    // Seconds; shown beside the button.
    duration: { type: Number, default: null },
    // What it plays, shown beside the button; a voice message when omitted.
    label: { type: String, default: null },
});

const { t } = useTranslations();
const { playingSrc, playVoiceClip, stopVoiceClip } = useVoiceClipPlayback();

const playing = computed(() => playingSrc.value === props.src);
const buttonLabel = computed(() => {
    if (props.label) {
        return t(playing.value ? "voice.stop_clip" : "voice.play_clip", {
            name: props.label,
        });
    }
    return t(playing.value ? "voice.stop_playing" : "voice.play");
});

const toggle = () =>
    playing.value ? stopVoiceClip() : playVoiceClip(props.src);

// Given another clip: the old one would have no button to stop it.
watch(
    () => props.src,
    (src, old) => {
        if (playingSrc.value === old) stopVoiceClip();
    }
);

onUnmounted(() => {
    if (playing.value) stopVoiceClip();
});
</script>

<template>
    <button
        type="button"
        class="flex min-h-11 items-center gap-3 rounded-full bg-blue-600 px-4 py-2 text-white shadow-md transition-colors hover:bg-blue-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-400 dark:bg-blue-500 dark:hover:bg-blue-600"
        :aria-label="buttonLabel"
        :title="buttonLabel"
        @click.stop="toggle"
    >
        <i
            :class="[
                playing ? 'ri-stop-circle-fill' : 'ri-play-circle-fill',
                'text-2xl leading-none',
            ]"
            aria-hidden="true"
        ></i>
        <i
            :class="[
                'ri-mic-fill text-lg leading-none',
                playing ? 'animate-pulse' : '',
            ]"
            aria-hidden="true"
        ></i>
        <span v-if="label" class="text-sm font-semibold">{{ label }}</span>
        <span v-if="duration" class="text-sm font-semibold tabular-nums">
            {{ formatClock(Math.max(1, Math.round(duration))) }}
        </span>
    </button>
</template>
