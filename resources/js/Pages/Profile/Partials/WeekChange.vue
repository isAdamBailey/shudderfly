<script setup>
defineProps({
    text: { type: String, default: "" },
});
</script>

<template>
    <div v-if="text" class="text-xs text-gray-600 dark:text-gray-400">
        {{ text }}
    </div>
</template>
