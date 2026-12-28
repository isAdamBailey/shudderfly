<script setup>
import Avatar from "@/Components/Avatar.vue";
import Button from "@/Components/Button.vue";
import { useOnline } from "@/composables/useOnline";
import { useTranslations } from "@/composables/useTranslations";

// Someone waving at you, over whatever page you're on. useOnline decides
// when it shows and reads it aloud, so a page change neither ends it nor
// says it again. It never takes the focus: you may be typing.
const { wave, dismissWave, waveAt, waved } = useOnline();
const { t } = useTranslations();

function waveBack() {
    waveAt(wave.value.from.id);
    dismissWave();
}
</script>

<template>
    <Teleport to="body">
        <div
            class="pointer-events-none fixed inset-x-4 top-24 z-[9999] flex justify-center"
            role="status"
        >
            <Transition
                enter-active-class="transition duration-300 ease-out motion-reduce:transition-none"
                enter-from-class="scale-75 opacity-0"
                leave-active-class="transition duration-200 ease-in motion-reduce:transition-none"
                leave-to-class="scale-75 opacity-0"
            >
                <div
                    v-if="wave"
                    :key="wave.id"
                    data-test="wave"
                    class="pointer-events-auto relative flex w-full max-w-sm flex-col items-center gap-4 rounded-3xl border-4 border-amber-400 bg-white p-6 text-center text-gray-900 shadow-2xl dark:bg-gray-800 dark:text-gray-100"
                >
                    <button
                        type="button"
                        class="absolute right-2 top-2 inline-flex h-11 w-11 items-center justify-center rounded-full text-2xl hover:bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 dark:hover:bg-gray-700"
                        :aria-label="t('general.close')"
                        @click="dismissWave"
                    >
                        <i class="ri-close-line" aria-hidden="true"></i>
                    </button>
                    <div class="flex items-center gap-4" aria-hidden="true">
                        <Avatar :user="wave.from" size="xl" />
                        <span class="waving-hand text-7xl leading-none"
                            >👋</span
                        >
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
                        {{
                            waved[wave.from.id]
                                ? t("waves.waved")
                                : t("waves.back")
                        }}
                    </Button>
                </div>
            </Transition>
        </div>
    </Teleport>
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
