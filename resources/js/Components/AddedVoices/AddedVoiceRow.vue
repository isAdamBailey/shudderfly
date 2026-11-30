<script setup>
import Button from "@/Components/Button.vue";
import DangerButton from "@/Components/DangerButton.vue";
import InputError from "@/Components/InputError.vue";
import InputLabel from "@/Components/InputLabel.vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";
import TextInput from "@/Components/TextInput.vue";
import VoiceAudition from "@/Components/AddedVoices/VoiceAudition.vue";
import { useTranslations } from "@/composables/useTranslations";
import { computed, nextTick, ref } from "vue";

const props = defineProps({
    // What useAddedVoices() returned.
    added: { type: Object, required: true },
    voice: { type: Object, required: true },
    // What state it's in, in words.
    status: { type: String, required: true },
    // The walkthrough is open, and opening it here would lose what's in it.
    walking: { type: Boolean, default: false },
    // Asks to confirm removing it.
    confirmRemove: { type: Function, required: true },
});

const emit = defineEmits(["continue", "resample"]);

const { t } = useTranslations();
const { busy } = props.added;

const error = ref("");
const listening = ref(false);
const renaming = ref(false);
const newName = ref("");
const nameInput = ref(null);
const renameButton = ref(null);

const removing = computed(() => props.voice.status === "removing");
// Something the walkthrough has a step for, beyond listening and offering.
const canContinue = computed(
    () =>
        ["making", "failed"].includes(props.voice.status) ||
        !!props.voice.replacement
);

async function act(action) {
    error.value = "";
    try {
        await action();
        return true;
    } catch (messages) {
        error.value = messages.name ?? messages.general ?? "";
        return false;
    }
}

async function startRenaming() {
    newName.value = props.voice.name;
    renaming.value = true;
    await nextTick();
    nameInput.value?.focus();
}

async function stopRenaming() {
    error.value = "";
    renaming.value = false;
    await nextTick();
    renameButton.value?.$el.focus();
}

async function rename() {
    if (await act(() => props.added.rename(props.voice, newName.value))) {
        await stopRenaming();
    }
}

async function remove() {
    if (await props.confirmRemove(props.voice)) {
        await act(() => props.added.remove(props.voice));
    }
}
</script>

<template>
    <li class="space-y-3 border-b border-gray-200 py-5 dark:border-gray-700">
        <form
            v-if="renaming"
            class="flex flex-wrap items-end gap-3"
            novalidate
            @submit.prevent="rename"
        >
            <div>
                <InputLabel
                    :for="`rename-${voice.key}`"
                    :value="t('ai_voice.added.name_label')"
                />
                <TextInput
                    :id="`rename-${voice.key}`"
                    ref="nameInput"
                    v-model="newName"
                    class="mt-1 text-gray-900"
                    autocomplete="off"
                    @keydown.esc="stopRenaming"
                />
            </div>
            <Button type="submit" :disabled="busy">
                {{ t("ai_voice.added.save") }}
            </Button>
            <SecondaryButton @click="stopRenaming">
                {{ t("common.cancel") }}
            </SecondaryButton>
        </form>
        <div v-else>
            <h5
                class="break-words font-semibold text-gray-900 dark:text-gray-100"
            >
                {{ voice.name }}
            </h5>
            <p class="text-sm text-gray-700 dark:text-gray-300">
                {{ status }}
            </p>
            <p
                v-if="voice.addedBy"
                class="text-sm text-gray-600 dark:text-gray-400"
            >
                {{ t("ai_voice.added.added_by", { name: voice.addedBy }) }}
            </p>
        </div>

        <InputError
            v-if="voice.failure"
            :message="voice.failure"
            data-test="failure"
        />
        <InputError
            v-if="voice.notRemoved"
            :message="
                removing
                    ? t('ai_voice.added.not_removed')
                    : t('ai_voice.added.old_not_removed')
            "
            data-test="not-removed"
        />

        <VoiceAudition
            v-if="listening && voice.audio.live"
            :id="`audition-${voice.key}`"
            :audio="voice.audio.live"
        />

        <InputError :message="error" role="alert" />

        <!-- Grouped under its name, to tell it from the other voices'. -->
        <div role="group" :aria-label="voice.name" class="flex flex-wrap gap-3">
            <Button
                v-if="voice.canOffer && !voice.offered"
                type="button"
                :disabled="busy"
                @click="act(() => added.offer(voice))"
            >
                {{ t("ai_voice.added.offer") }}
            </Button>
            <SecondaryButton
                v-if="canContinue"
                :disabled="walking"
                @click="emit('continue', voice)"
            >
                {{ t("ai_voice.added.continue") }}
            </SecondaryButton>
            <SecondaryButton
                v-if="voice.canRetry"
                :disabled="busy"
                @click="act(() => added.retry(voice))"
            >
                {{ t("ai_voice.added.retry") }}
            </SecondaryButton>
            <SecondaryButton
                v-if="voice.audio.live"
                :aria-expanded="listening"
                @click="listening = !listening"
            >
                {{ t("ai_voice.added.listen") }}
            </SecondaryButton>
            <SecondaryButton
                v-if="voice.offered"
                :disabled="busy"
                @click="act(() => added.stopOffering(voice))"
            >
                {{ t("ai_voice.added.stop_offering") }}
            </SecondaryButton>
            <template v-if="!removing">
                <SecondaryButton
                    v-if="voice.canReplace"
                    :disabled="walking"
                    @click="emit('resample', voice)"
                >
                    {{ t("ai_voice.added.redo") }}
                </SecondaryButton>
                <SecondaryButton
                    v-if="!renaming"
                    ref="renameButton"
                    @click="startRenaming"
                >
                    {{ t("ai_voice.added.rename") }}
                </SecondaryButton>
                <DangerButton type="button" :disabled="busy" @click="remove">
                    {{ t("ai_voice.added.remove") }}
                </DangerButton>
            </template>
        </div>
    </li>
</template>
