<script setup>
import Avatar from "@/Components/Avatar.vue";
import Button from "@/Components/Button.vue";
import { useOnline } from "@/composables/useOnline";
import { useTranslations } from "@/composables/useTranslations";

// One wave. Its own component so its buttons keep meaning this wave while it
// fades out: a second tap mustn't answer or close the next one.
const props = defineProps({
    /** { id, from: { id, name, avatar }, back, text } */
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
        class="flex max-w-[16rem] items-start gap-3 rounded-2xl border-2 border-amber-400 bg-white p-3 text-gray-900 shadow-xl dark:bg-gray-800 dark:text-gray-100"
    >
        <div class="relative mr-1 shrink-0" aria-hidden="true">
            <Avatar :user="wave.from" size="md" />
            <span
                class="waving-hand absolute -bottom-2 -right-3 text-2xl leading-none"
                >👋</span
            >
        </div>
        <div class="min-w-0">
            <p class="break-words text-sm font-bold">
                {{ wave.text }}
            </p>
            <!-- A wave back ends it: nothing to answer. -->
            <Button
                v-if="!wave.back"
                type="button"
                data-test="wave-back"
                class="mt-2 min-h-11 !px-4"
                :class="{ 'opacity-75': waved[wave.from.id] }"
                :aria-disabled="!!waved[wave.from.id]"
                @click="waveBack"
            >
                {{ waved[wave.from.id] ? t("waves.waved") : t("waves.back") }}
            </Button>
        </div>
        <button
            type="button"
            class="-mr-2 -mt-2 inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-xl hover:bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 dark:hover:bg-gray-700"
            :aria-label="t('general.close')"
            @click="dismissWave(wave.id)"
        >
            <i class="ri-close-line" aria-hidden="true"></i>
        </button>
    </div>
</template>

<style scoped>
.waving-hand {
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
