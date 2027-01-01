<script setup>
import { useTranslations } from "@/composables/useTranslations";
import { formatClock } from "@/utils/time";

defineProps({
    elapsed: { type: Number, required: true },
    maxSeconds: { type: Number, required: true },
});

const { t } = useTranslations();
</script>

<template>
    <div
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
            {{ formatClock(elapsed) }} / {{ formatClock(maxSeconds) }}
        </span>
    </div>
</template>
