<script setup>
import { useTranslations } from "@/composables/useTranslations";

// Who you're following round the Games World (useFollow), and a button to
// stop. You start from the header's list of who's online (OnlineList), or
// by tapping someone.
defineProps({
    /** Their name: someone else's words, so only ever text. */
    name: { type: String, required: true },
});

const emit = defineEmits(["stop"]);

const { t } = useTranslations();
</script>

<template>
    <div
        class="follow-chip rounded-lg border border-gray-300 bg-white text-gray-900 shadow-lg dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100"
        role="status"
    >
        <span class="follow-name">{{
            t("games.world.following", { name })
        }}</span>
        <button
            type="button"
            class="follow-stop btn-bulge bg-theme-primary text-theme-button hover:bg-theme-button"
            :aria-label="t('games.world.stop_following')"
            @click="emit('stop')"
        >
            <span aria-hidden="true">✕</span>
        </button>
    </div>
</template>

<style scoped>
/* Top right of the stage, between the back button and the butt actions'
   peach; under the veil. */
.follow-chip {
    position: absolute;
    top: 0.75rem;
    right: 4.5rem;
    z-index: 10;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    max-width: calc(100% - 9rem);
    padding: 0.25rem 0.25rem 0.25rem 0.75rem;
    font-size: 0.875rem;
    font-weight: 600;
}

.follow-name {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.follow-stop {
    flex-shrink: 0;
    width: 2.75rem;
    height: 2.75rem;
    border-radius: 0.375rem;
    font-size: 1rem;
    font-weight: 700;
    line-height: 1;
}

.follow-stop:focus-visible {
    outline: 3px solid #4f46e5;
    outline-offset: 2px;
}
</style>
