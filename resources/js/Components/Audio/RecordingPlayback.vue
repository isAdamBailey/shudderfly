<script setup>
import VoiceClipPlayer from "@/Components/Messages/VoiceClipPlayer.vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";

defineProps({
    src: { type: String, required: true },
    // Null when this browser can't tell.
    seconds: { type: Number, default: null },
    // What it plays; a voice message when omitted.
    label: { type: String, default: null },
    discardLabel: { type: String, required: true },
    // Given, both buttons are icons at the end of the row.
    recordAgainLabel: { type: String, default: null },
});

const emit = defineEmits(["discard", "recordAgain"]);
</script>

<template>
    <div class="flex flex-wrap items-center gap-3">
        <slot />
        <VoiceClipPlayer :src="src" :duration="seconds" :label="label" />
        <div v-if="recordAgainLabel" class="ml-auto flex gap-2">
            <button
                type="button"
                class="flex h-11 w-11 items-center justify-center rounded-md bg-slate-700 text-white shadow-md hover:bg-slate-600 dark:bg-slate-600 dark:hover:bg-slate-500"
                :aria-label="recordAgainLabel"
                :title="recordAgainLabel"
                @click="emit('recordAgain')"
            >
                <i class="ri-restart-line text-xl" aria-hidden="true"></i>
            </button>
            <button
                type="button"
                class="flex h-11 w-11 items-center justify-center rounded-md bg-red-600 text-white shadow-md hover:bg-red-700 dark:bg-red-700 dark:hover:bg-red-600"
                :aria-label="discardLabel"
                :title="discardLabel"
                @click="emit('discard')"
            >
                <i class="ri-delete-bin-line text-xl" aria-hidden="true"></i>
            </button>
        </div>
        <SecondaryButton v-else class="min-h-11" @click="emit('discard')">
            {{ discardLabel }}
        </SecondaryButton>
    </div>
</template>
