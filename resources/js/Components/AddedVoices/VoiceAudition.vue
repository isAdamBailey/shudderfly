<script setup>
import VoiceClipPlayer from "@/Components/Messages/VoiceClipPlayer.vue";
import { useTranslations } from "@/composables/useTranslations";

/** One take's sample, and its audition clip in each language. */
defineProps({
    // { sample, en, es, fr }, the URL of each.
    audio: { type: Object, required: true },
});

const { t } = useTranslations();

const LABELS = {
    sample: "ai_voice.added.sample",
    en: "locale.english",
    es: "locale.spanish",
    fr: "locale.french",
};
</script>

<template>
    <div class="flex flex-wrap gap-3">
        <VoiceClipPlayer
            v-for="(src, clip) in audio"
            :key="clip"
            :src="src"
            :label="t(LABELS[clip])"
        />
    </div>
</template>
