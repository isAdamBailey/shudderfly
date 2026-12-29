<script setup>
import WaveCard from "@/Components/WaveCard.vue";
import { useOnline } from "@/composables/useOnline";

// Someone waving at you, small and in the corner under the header, over
// whatever page you're on and wherever it's scrolled to. useOnline decides
// when it shows and reads it aloud, so a page change neither ends it nor
// says it again. It never takes the focus: you may be typing. It sits low
// enough to leave a Games World room's back button (.world-back) in reach.
const { wave } = useOnline();
</script>

<template>
    <Teleport to="body">
        <div
            class="fixed left-3 top-[calc(var(--app-header-h)+4.5rem)] z-[9999]"
            role="status"
        >
            <Transition
                enter-active-class="transition duration-300 ease-out motion-reduce:transition-none"
                enter-from-class="-translate-x-8 opacity-0"
                leave-active-class="transition duration-200 ease-in motion-reduce:transition-none"
                leave-to-class="-translate-x-8 opacity-0"
            >
                <WaveCard v-if="wave" :key="wave.id" :wave="wave" />
            </Transition>
        </div>
    </Teleport>
</template>
