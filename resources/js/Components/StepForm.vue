<script setup>
import InputError from "@/Components/InputError.vue";
import { nextTick, onMounted, ref, useId, watch } from "vue";

/**
 * Something done in numbered steps. The caller says which step it's on and
 * fills in each one's slot, named by its id.
 */
const props = defineProps({
    // { id, label, heading, keep }, translated. One to `keep` stays when it
    // isn't showing, so that going back to it loses nothing.
    steps: { type: Array, required: true },
    // The current one, from 1.
    step: { type: Number, required: true },
    // What the list of steps is called.
    label: { type: String, required: true },
    // "Step 1 of 2:", for screen readers.
    position: { type: String, required: true },
    // One that belongs to no field.
    error: { type: String, default: "" },
});

const headingId = useId();
const root = ref(null);
const heading = ref(null);

onMounted(() => heading.value.focus());

// Follows the steps, unless focus has gone elsewhere on the page.
watch(
    () => props.step,
    async () => {
        const active = document.activeElement;
        if (active !== document.body && !root.value.contains(active)) return;
        await nextTick();
        heading.value?.focus();
    }
);
</script>

<template>
    <section
        ref="root"
        class="rounded-md border border-gray-300 p-4 dark:border-gray-600 sm:p-6"
        :aria-labelledby="headingId"
    >
        <ol class="flex flex-wrap gap-x-4 gap-y-2 text-sm" :aria-label="label">
            <li
                v-for="(each, index) in steps"
                :key="each.id"
                :aria-current="index + 1 === step ? 'step' : undefined"
                :class="[
                    'flex items-center gap-2',
                    index + 1 === step
                        ? 'font-semibold text-gray-900 dark:text-gray-100'
                        : 'text-gray-600 dark:text-gray-400',
                ]"
            >
                <span
                    :class="[
                        'flex h-6 w-6 items-center justify-center rounded-full text-xs font-semibold',
                        index + 1 <= step
                            ? 'bg-indigo-600 text-white'
                            : 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-200',
                    ]"
                    aria-hidden="true"
                >
                    {{ index + 1 }}
                </span>
                {{ each.label }}
            </li>
        </ol>

        <h4
            :id="headingId"
            ref="heading"
            tabindex="-1"
            class="mt-6 text-lg font-semibold text-gray-900 focus:outline-none dark:text-gray-100"
        >
            <span class="sr-only">{{ position }}</span>
            {{ steps[step - 1].heading }}
        </h4>
        <slot name="subheading" />

        <template v-for="(each, index) in steps" :key="each.id">
            <div
                v-if="each.keep || index + 1 === step"
                v-show="index + 1 === step"
                class="mt-4"
            >
                <slot :name="each.id" />
            </div>
        </template>

        <InputError class="mt-4" :message="error" role="alert" />
    </section>
</template>
