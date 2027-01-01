<script setup>
import VoiceClipPlayer from "@/Components/Messages/VoiceClipPlayer.vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";

defineProps({
    src: { type: String, required: true },
    // Null when this browser can't tell.
    seconds: { type: Number, default: null },
    label: { type: String, required: true },
    discardLabel: { type: String, required: true },
});

const emit = defineEmits(["discard"]);
</script>

<template>
    <div class="flex flex-wrap items-center gap-3">
        <VoiceClipPlayer :src="src" :duration="seconds" :label="label" />
        <SecondaryButton class="min-h-11" @click="emit('discard')">
            {{ discardLabel }}
        </SecondaryButton>
    </div>
</template>
