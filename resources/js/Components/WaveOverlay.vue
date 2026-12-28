<script setup>
import WaveCard from "@/Components/WaveCard.vue";
import { useOnline } from "@/composables/useOnline";

// Someone waving at you, over whatever page you're on. useOnline decides
// when it shows and reads it aloud, so a page change neither ends it nor
// says it again. It never takes the focus: you may be typing.
const { wave } = useOnline();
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
                <WaveCard v-if="wave" :key="wave.id" :wave="wave" />
            </Transition>
        </div>
    </Teleport>
</template>
