<script setup>
import AudioInput from "@/Components/Audio/AudioInput.vue";
import { useTranslations } from "@/composables/useTranslations";
import { computed, ref } from "vue";

/**
 * A sample to make a voice from, with the tips and something to read aloud.
 * AudioInput's events pass straight through it.
 */
const props = defineProps({
    limits: { type: Object, required: true },
    sampleBigMessage: { type: String, required: true },
    // What the server said of the one it was sent.
    error: { type: String, default: "" },
});

const { t } = useTranslations();

const audioLimits = computed(() => ({
    ...props.limits,
    usedSeconds: props.limits.maxSeconds,
}));
const words = computed(() => ({
    label: t("ai_voice.added.sample"),
    record: t("ai_voice.added.record"),
    recordAgain: t("voice.re_record"),
    upload: t("ai_voice.added.upload"),
    discard: t("voice.discard"),
    unreadable: t("ai_voice.added.sample_unreadable"),
    tooBig: props.sampleBigMessage,
    tooShort: t("ai_voice.added.sample_short", {
        seconds: props.limits.minSeconds,
    }),
    trimmed: t("ai_voice.added.sample_trimmed", {
        seconds: props.limits.maxSeconds,
    }),
}));

const input = ref(null);

defineExpose({ stop: () => input.value?.stop() });
</script>

<template>
    <AudioInput
        ref="input"
        :limits="audioLimits"
        :words="words"
        file-name="sample"
        :error="error"
    >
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
    </AudioInput>
</template>
