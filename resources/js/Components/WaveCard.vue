<script setup>
import Avatar from "@/Components/Avatar.vue";
import Button from "@/Components/Button.vue";
import { useOnline } from "@/composables/useOnline";
import { useTranslations } from "@/composables/useTranslations";

// One wave. Its own component so its buttons keep meaning this wave while it
// fades out: a second tap mustn't answer or close the next one.
const props = defineProps({
    /** { id, from: { id, name, avatar } } */
    wave: { type: Object, required: true },
});

const { dismissWave, waveAt, waved } = useOnline();
const { t } = useTranslations();

function waveBack() {
    waveAt(props.wave.from.id);
    dismissWave(props.wave.id);
}
</script>

<template>
    <div
        data-test="wave"
        class="pointer-events-auto relative flex w-full max-w-sm flex-col items-center gap-4 rounded-3xl border-4 border-amber-400 bg-white p-6 text-center text-gray-900 shadow-2xl dark:bg-gray-800 dark:text-gray-100"
    >
        <button
            type="button"
            class="absolute right-2 top-2 inline-flex h-11 w-11 items-center justify-center rounded-full text-2xl hover:bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 dark:hover:bg-gray-700"
            :aria-label="t('general.close')"
            @click="dismissWave(wave.id)"
        >
            <i class="ri-close-line" aria-hidden="true"></i>
        </button>
        <div class="flex items-center gap-4" aria-hidden="true">
            <Avatar :user="wave.from" size="xl" />
            <span class="waving-hand text-7xl leading-none">👋</span>
        </div>
        <p class="max-w-full break-words text-2xl font-bold">
            {{ t("waves.waving", { name: wave.from.name }) }}
        </p>
        <Button
            type="button"
            :class="{ 'opacity-75': waved[wave.from.id] }"
            :aria-disabled="!!waved[wave.from.id]"
            @click="waveBack"
        >
            {{ waved[wave.from.id] ? t("waves.waved") : t("waves.back") }}
        </Button>
    </div>
</template>

<style scoped>
.waving-hand {
    display: inline-block;
    transform-origin: 70% 80%;
    animation: waving-hand 0.8s ease-in-out infinite alternate;
}

@keyframes waving-hand {
    from {
        transform: rotate(-15deg);
    }

    to {
        transform: rotate(25deg);
    }
}

@media (prefers-reduced-motion: reduce) {
    .waving-hand {
        animation: none;
    }
}
</style>
