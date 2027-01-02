<script setup>
import AudioInput from "@/Components/Audio/AudioInput.vue";
import Button from "@/Components/Button.vue";
import InputError from "@/Components/InputError.vue";
import InputLabel from "@/Components/InputLabel.vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";
import StepForm from "@/Components/StepForm.vue";
import TextInput from "@/Components/TextInput.vue";
import { useTranslations } from "@/composables/useTranslations";
import { useForm } from "@inertiajs/vue3";
import { computed, ref, useId } from "vue";
import { useSoundFields } from "../composables/useSoundFields.js";

/* global route */

/** Adding a sound to the Sound Altar: what it's called, then the recording. */
const emit = defineEmits(["close", "sent", "recording"]);

const { t } = useTranslations();
const { limits, checkFields } = useSoundFields();

const id = useId();
const step = ref(1);
const form = useForm({ title: "", emoji: "", audio: null });
const audioInput = ref(null);
const recording = ref(false);
const measuring = ref(false);
// One that belongs to no field.
const sendError = ref("");

// Both kept while going between them, so nothing is lost.
const steps = computed(() =>
    ["name", "sound"].map((each) => ({
        id: each,
        label: t(`soundboard.step_${each}`),
        heading: t(`soundboard.heading_${each}`),
        keep: true,
    }))
);
const words = computed(() => ({
    label: t("voice.preview"),
    record: t("soundboard.record"),
    recordAgain: t("voice.re_record"),
    upload: t("soundboard.upload_file"),
    discard: t("voice.discard"),
    unreadable: t("soundboard.audio_unreadable"),
    tooBig: t("soundboard.audio_big", {
        max: Math.floor(limits.value.maxKilobytes / 1024),
    }),
}));

function toSound() {
    if (checkFields(form)) step.value = 2;
}

function backToName() {
    audioInput.value?.stop();
    step.value = 1;
}

function onAudio(file) {
    form.audio = file;
    form.clearErrors("audio");
    sendError.value = "";
}

function onRecording(now) {
    recording.value = now;
    emit("recording", now);
}

function send() {
    if (form.processing) return;
    form.clearErrors();
    sendError.value = "";
    if (!form.audio) {
        form.setError("audio", t("soundboard.audio_required"));
        return;
    }

    form.post(route("sounds.store"), {
        forceFormData: true,
        preserveState: true,
        preserveScroll: true,
        only: ["soundboardSounds", "flash"],
        onSuccess: () => emit("sent"),
        onError: (errors) => {
            if (errors.title || errors.emoji) step.value = 1;
        },
        // Too big for the web server, so it never reached our own check.
        onHttpException: ({ status }) => {
            if (status !== 413) return true;
            form.setError("audio", words.value.tooBig);
            return false;
        },
        onNetworkError: () => {
            sendError.value = t("soundboard.send_error");
            return false;
        },
    });
}
</script>

<template>
    <StepForm
        :steps="steps"
        :step="step"
        :label="t('soundboard.steps')"
        :position="t('soundboard.step_of', { step, total: steps.length })"
        :error="sendError"
    >
        <template #name>
            <form class="space-y-4" novalidate @submit.prevent="toSound">
                <div>
                    <InputLabel
                        :for="`${id}-title`"
                        :value="t('soundboard.name_label')"
                    />
                    <TextInput
                        :id="`${id}-title`"
                        v-model="form.title"
                        class="mt-1 min-h-11 w-full max-w-md text-gray-900"
                        autocomplete="off"
                        :aria-invalid="!!form.errors.title"
                        :aria-describedby="`${id}-title-error`"
                    />
                    <InputError
                        :id="`${id}-title-error`"
                        :message="form.errors.title"
                        role="alert"
                    />
                </div>
                <div>
                    <InputLabel
                        :for="`${id}-emoji`"
                        :value="t('soundboard.emoji_label')"
                    />
                    <TextInput
                        :id="`${id}-emoji`"
                        v-model="form.emoji"
                        class="mt-1 min-h-11 w-28 text-gray-900"
                        autocomplete="off"
                        :aria-invalid="!!form.errors.emoji"
                        :aria-describedby="`${id}-emoji-error`"
                    />
                    <InputError
                        :id="`${id}-emoji-error`"
                        :message="form.errors.emoji"
                        role="alert"
                    />
                </div>
                <div class="flex flex-wrap gap-3">
                    <Button type="submit" class="min-h-11">
                        {{ t("soundboard.next") }}
                    </Button>
                    <SecondaryButton class="min-h-11" @click="emit('close')">
                        {{ t("common.cancel") }}
                    </SecondaryButton>
                </div>
            </form>
        </template>

        <template #sound>
            <!-- Nothing can change under a sound on its way. -->
            <fieldset class="min-w-0 space-y-4" :disabled="form.processing">
                <AudioInput
                    ref="audioInput"
                    :limits="limits"
                    :words="words"
                    file-name="sound"
                    :error="form.errors.audio"
                    @change="onAudio"
                    @measuring="measuring = $event"
                    @recording="onRecording"
                />
                <div class="flex flex-wrap gap-3">
                    <Button
                        type="button"
                        class="min-h-11"
                        :disabled="form.processing || measuring || recording"
                        @click="send"
                    >
                        {{
                            form.processing
                                ? t("soundboard.sending")
                                : t("soundboard.send")
                        }}
                    </Button>
                    <SecondaryButton class="min-h-11" @click="backToName">
                        {{ t("soundboard.back") }}
                    </SecondaryButton>
                </div>
            </fieldset>
        </template>
    </StepForm>
</template>
