<script setup>
import Button from "@/Components/Button.vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";
import { useTranslations } from "@/composables/useTranslations";
import { CAST } from "@/constants/characters.js";
import { computed, nextTick, onMounted, ref, watch } from "vue";

// What your character can do (the Butt, or whoever `cast` says you are), in
// the same panel as the invite picker. A wiggle or a toot is your own, or
// aimed at one other person here, who sees it too.
const props = defineProps({
    others: { type: Array, default: () => [] },
    cast: { type: String, required: true },
});

const emit = defineEmits(["wiggle", "toot", "close"]);

const { t } = useTranslations();

const picked = ref(null);
const panelRef = ref(null);

const target = computed(() =>
    props.others.find((person) => person.id === picked.value)
);

// Opening with one other person here picks them. Later, only someone
// picked leaving changes the pick, so a chosen "just me" stays.
watch(
    () => props.others.map((person) => person.id).join("\0"),
    (now, before) => {
        if (target.value) return;
        if (before !== undefined && picked.value === null) return;
        picked.value = props.others.length === 1 ? props.others[0].id : null;
    },
    { immediate: true }
);

onMounted(() => {
    nextTick(() => panelRef.value?.querySelector("input")?.focus());
});

function close() {
    emit("close");
}

function send(kind) {
    emit(kind, target.value?.id ?? null);
}
</script>

<template>
    <div
        id="butt-actions"
        ref="panelRef"
        class="butt-actions rounded-lg border border-gray-300 bg-white text-gray-900 shadow-lg dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100"
        role="dialog"
        aria-labelledby="butt-actions-title"
        @keydown.esc.stop.prevent="close"
    >
        <fieldset>
            <legend
                id="butt-actions-title"
                class="butt-actions-title font-semibold"
            >
                {{ t(CAST[cast].nameKey) }}
            </legend>
            <p
                v-if="others.length === 0"
                class="butt-actions-hint text-sm text-gray-600 dark:text-gray-300"
            >
                {{ t("games.world.roster_empty") }}
            </p>
            <label
                v-else
                class="butt-actions-pick cursor-pointer rounded-md hover:bg-gray-100 has-[:checked]:bg-gray-100 dark:hover:bg-gray-700 dark:has-[:checked]:bg-gray-700"
            >
                <input
                    v-model="picked"
                    type="radio"
                    name="butt-target"
                    :value="null"
                />
                <span class="butt-actions-name">{{
                    t("games.world.just_me")
                }}</span>
            </label>
            <label
                v-for="person in others"
                :key="person.id"
                class="butt-actions-pick cursor-pointer rounded-md hover:bg-gray-100 has-[:checked]:bg-gray-100 dark:hover:bg-gray-700 dark:has-[:checked]:bg-gray-700"
            >
                <input
                    v-model="picked"
                    type="radio"
                    name="butt-target"
                    :value="person.id"
                />
                <span class="butt-actions-name">{{ person.name }}</span>
            </label>
        </fieldset>
        <div class="butt-actions-buttons">
            <Button
                type="button"
                class="butt-actions-action w-full justify-center"
                @click="send('wiggle')"
            >
                {{
                    target
                        ? t("games.world.wiggle_at", { name: target.name })
                        : t("games.world.wiggle")
                }}
            </Button>
            <Button
                type="button"
                class="butt-actions-action w-full justify-center"
                @click="send('toot')"
            >
                {{
                    target
                        ? t("games.world.toot_at", { name: target.name })
                        : t("games.world.toot")
                }}
            </Button>
            <SecondaryButton
                type="button"
                class="butt-actions-action w-full justify-center"
                @click="close"
            >
                {{ t("common.cancel") }}
            </SecondaryButton>
        </div>
    </div>
</template>

<style scoped>
.butt-actions {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    width: 18rem;
    max-width: 100%;
    max-height: 50vh;
    overflow-y: auto;
    padding: 0.75rem;
}

.butt-actions fieldset {
    min-width: 0;
    margin: 0;
    padding: 0;
    border: 0;
}

.butt-actions-hint {
    font-size: 0.875rem;
}

.butt-actions :deep(button) {
    min-width: 0;
    white-space: normal;
    text-align: center;
}

.butt-actions-pick {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-width: 0;
    min-height: 2.75rem;
    padding: 0.5rem 0.75rem;
}

.butt-actions-pick + .butt-actions-pick {
    margin-top: 0.25rem;
}

.butt-actions-pick input {
    flex-shrink: 0;
    width: 1.25rem;
    height: 1.25rem;
    accent-color: #4f46e5;
}

.butt-actions-name {
    overflow: hidden;
    font-weight: 600;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.butt-actions-buttons {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.butt-actions-pick input:focus-visible {
    outline: 3px solid #4f46e5;
    outline-offset: 2px;
}
</style>
