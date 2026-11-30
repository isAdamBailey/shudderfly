<script setup>
import Button from "@/Components/Button.vue";
import Checkbox from "@/Components/Checkbox.vue";
import InputError from "@/Components/InputError.vue";
import InputLabel from "@/Components/InputLabel.vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";
import TextInput from "@/Components/TextInput.vue";
import VoiceAudition from "@/Components/AddedVoices/VoiceAudition.vue";
import VoiceSampleInput from "@/Components/AddedVoices/VoiceSampleInput.vue";
import { useTranslations } from "@/composables/useTranslations";
import { computed, nextTick, onMounted, ref, watch } from "vue";

/**
 * Adding a voice, or replacing a voice's sample, in five steps. The first two
 * are filled in here; after that the step follows how the voice is doing, so
 * it can be left and come back to.
 */
const props = defineProps({
    // What useAddedVoices() returned.
    added: { type: Object, required: true },
    // The voice to go on with; none to add one.
    voiceKey: { type: String, default: null },
    // Whether to start with a new sample for it.
    resample: { type: Boolean, default: false },
});

const emit = defineEmits(["close", "done"]);

const STEPS = ["name", "sample", "making", "listen", "offer"];

const { t } = useTranslations();
const { voices, limits, busy } = props.added;

const key = ref(props.voiceKey);
const voice = computed(() =>
    voices.value.find((each) => each.key === key.value)
);

// Filled in before anything is sent.
const draftStep = ref(props.voiceKey && !props.resample ? null : 1);
const name = ref("");
const consent = ref(false);
const sample = ref(null);
const errors = ref({});
const measuring = ref(false);
const sending = ref(false);
const sampleInput = ref(null);

const listened = ref(false);

const step = computed(() => {
    if (draftStep.value) return draftStep.value;
    if (voice.value?.status !== "ready") return 3;
    return listened.value ? 5 : 4;
});
const failed = computed(() => voice.value?.status === "failed");

function nameError() {
    const wanted = name.value.trim();
    if (!wanted) return t("ai_voice.added.name_required");
    if ([...wanted].length > limits.value.maxNameLength) {
        return t("ai_voice.added.name_long", {
            max: limits.value.maxNameLength,
        });
    }
    const taken = voices.value.some(
        (each) => each.name.toLowerCase() === wanted.toLowerCase()
    );
    return taken ? t("ai_voice.added.name_taken") : "";
}

function toSample() {
    errors.value = {
        name: key.value ? "" : nameError(),
        consent: consent.value ? "" : t("ai_voice.added.consent_required"),
    };
    if (!errors.value.name && !errors.value.consent) draftStep.value = 2;
}

function backToName() {
    sampleInput.value?.stop();
    draftStep.value = 1;
}

function onSample(file) {
    sample.value = file;
    errors.value = {};
}

async function attempt(action) {
    errors.value = {};
    try {
        return await action();
    } catch (messages) {
        errors.value = messages;
        return null;
    }
}

async function send() {
    const file = sample.value;
    if (!file) {
        errors.value = { sample: t("ai_voice.added.sample_required") };
        return;
    }

    sending.value = true;
    const made = await attempt(() =>
        key.value
            ? props.added.replace(voice.value, file)
            : props.added.add({ name: name.value.trim(), sample: file })
    );

    sending.value = false;

    if (made) {
        key.value = made.key;
        listened.value = false;
        draftStep.value = null;
    } else if (errors.value.name || errors.value.consent) {
        draftStep.value = 1;
    }
}

const retry = () => attempt(() => props.added.retry(voice.value));

// Another sample, which needs consent of its own: it may be of somebody else.
function redo() {
    errors.value = {};
    consent.value = false;
    sample.value = null;
    draftStep.value = 1;
}

async function accept() {
    const accepted = await attempt(() => props.added.accept(voice.value));
    if (accepted?.offered) {
        emit("done", t("ai_voice.added.replaced", { name: accepted.name }));
    }
}

async function offer() {
    const offered = await attempt(() => props.added.offer(voice.value));
    if (offered) {
        emit("done", t("ai_voice.added.now_offered", { name: offered.name }));
    }
}

// A new take to listen to, or none yet.
watch(
    () => [voice.value?.status, voice.value?.replacement],
    ([status, replacement], [, before]) => {
        if (status !== "ready" || (replacement && replacement !== before)) {
            listened.value = false;
        }
    }
);

// Removed, here or by another admin.
watch(
    () => key.value && (!voice.value || voice.value.status === "removing"),
    (gone) => gone && emit("close"),
    { immediate: true }
);

const root = ref(null);
const heading = ref(null);

onMounted(() => heading.value.focus());

// Follows the steps, unless the admin has gone to do something else.
watch(step, async () => {
    const active = document.activeElement;
    if (active !== document.body && !root.value.contains(active)) return;
    await nextTick();
    heading.value?.focus();
});
</script>

<template>
    <section
        ref="root"
        class="rounded-md border border-gray-300 p-4 dark:border-gray-600 sm:p-6"
        aria-labelledby="voice-walkthrough-step"
    >
        <ol
            class="flex flex-wrap gap-x-4 gap-y-2 text-sm"
            :aria-label="t('ai_voice.added.steps')"
        >
            <li
                v-for="(id, index) in STEPS"
                :key="id"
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
                {{ t(`ai_voice.added.step_${id}`) }}
            </li>
        </ol>

        <h4
            id="voice-walkthrough-step"
            ref="heading"
            tabindex="-1"
            class="mt-6 text-lg font-semibold text-gray-900 focus:outline-none dark:text-gray-100"
        >
            <span class="sr-only">
                {{
                    t("ai_voice.added.step_of", {
                        step,
                        total: STEPS.length,
                    })
                }}
            </span>
            {{ t(`ai_voice.added.heading_${STEPS[step - 1]}`) }}
        </h4>
        <p v-if="voice" class="break-words text-gray-700 dark:text-gray-300">
            {{ voice.name }}
        </p>

        <!-- Both kept while going between them, so nothing is lost. -->
        <template v-if="draftStep">
            <form
                v-show="step === 1"
                class="mt-4 space-y-4"
                novalidate
                @submit.prevent="toSample"
            >
                <div v-if="!key">
                    <InputLabel
                        for="added-voice-name"
                        :value="t('ai_voice.added.name_label')"
                    />
                    <TextInput
                        id="added-voice-name"
                        v-model="name"
                        class="mt-1 w-full max-w-md text-gray-900"
                        autocomplete="off"
                        :aria-invalid="!!errors.name"
                        aria-describedby="added-voice-name-help added-voice-name-error"
                    />
                    <p
                        id="added-voice-name-help"
                        class="mt-1 text-sm text-gray-600 dark:text-gray-400"
                    >
                        {{
                            t("ai_voice.added.name_help", {
                                max: limits.maxNameLength,
                            })
                        }}
                    </p>
                    <InputError
                        id="added-voice-name-error"
                        :message="errors.name"
                        role="alert"
                    />
                </div>
                <div>
                    <label
                        class="flex items-start gap-3 text-sm text-gray-800 dark:text-gray-200"
                    >
                        <Checkbox
                            v-model:checked="consent"
                            class="mt-0.5 h-5 w-5"
                            :aria-invalid="!!errors.consent"
                            aria-describedby="added-voice-consent-error"
                        />
                        <span>{{ t("ai_voice.added.consent") }}</span>
                    </label>
                    <InputError
                        id="added-voice-consent-error"
                        :message="errors.consent"
                        role="alert"
                    />
                </div>
                <div class="flex flex-wrap gap-3">
                    <Button type="submit">
                        {{ t("ai_voice.added.next") }}
                    </Button>
                    <SecondaryButton @click="emit('close')">
                        {{ t("common.cancel") }}
                    </SecondaryButton>
                </div>
            </form>

            <div v-show="step === 2" class="mt-4 space-y-4">
                <VoiceSampleInput
                    ref="sampleInput"
                    :limits="limits"
                    :sample-big-message="added.sampleBigMessage()"
                    :error="errors.sample"
                    @change="onSample"
                    @measuring="measuring = $event"
                />
                <div class="flex flex-wrap gap-3">
                    <Button
                        type="button"
                        :disabled="busy || measuring"
                        @click="send"
                    >
                        {{
                            sending
                                ? t("ai_voice.added.sending")
                                : t("ai_voice.added.make")
                        }}
                    </Button>
                    <SecondaryButton :disabled="busy" @click="backToName">
                        {{ t("ai_voice.added.back") }}
                    </SecondaryButton>
                </div>
            </div>
        </template>

        <div v-else-if="step === 3" class="mt-4 space-y-4">
            <template v-if="failed">
                <InputError :message="voice.failure" role="alert" />
                <div class="flex flex-wrap gap-3">
                    <Button type="button" :disabled="busy" @click="retry">
                        {{ t("ai_voice.added.retry") }}
                    </Button>
                    <SecondaryButton :disabled="busy" @click="redo">
                        {{ t("ai_voice.added.redo") }}
                    </SecondaryButton>
                    <SecondaryButton @click="emit('close')">
                        {{ t("common.close") }}
                    </SecondaryButton>
                </div>
            </template>
            <template v-else>
                <p
                    role="status"
                    class="flex items-center gap-2 text-gray-800 dark:text-gray-200"
                >
                    <i
                        class="ri-loader-4-line animate-spin text-lg motion-reduce:animate-none"
                        aria-hidden="true"
                    ></i>
                    {{ t("ai_voice.added.making_help") }}
                </p>
                <div class="flex flex-wrap gap-3">
                    <Button
                        v-if="voice?.canRetry"
                        type="button"
                        :disabled="busy"
                        @click="retry"
                    >
                        {{ t("ai_voice.added.retry") }}
                    </Button>
                    <SecondaryButton @click="emit('close')">
                        {{ t("common.close") }}
                    </SecondaryButton>
                </div>
            </template>
        </div>

        <div v-else-if="step === 4" class="mt-4 space-y-4">
            <p class="text-sm text-gray-700 dark:text-gray-300">
                {{ t("ai_voice.added.listen_help") }}
            </p>
            <VoiceAudition :audio="voice.audio.pending ?? voice.audio.live" />
            <div class="flex flex-wrap gap-3">
                <Button type="button" @click="listened = true">
                    {{ t("ai_voice.added.next") }}
                </Button>
                <SecondaryButton :disabled="busy" @click="redo">
                    {{ t("ai_voice.added.redo") }}
                </SecondaryButton>
            </div>
        </div>

        <div v-else class="mt-4 space-y-4">
            <p class="text-sm text-gray-700 dark:text-gray-300">
                {{
                    voice.replacement
                        ? t("ai_voice.added.accept_help")
                        : t("ai_voice.added.offer_help")
                }}
            </p>
            <div class="flex flex-wrap gap-3">
                <Button
                    v-if="voice.replacement"
                    type="button"
                    :disabled="busy"
                    @click="accept"
                >
                    {{ t("ai_voice.added.accept") }}
                </Button>
                <Button
                    v-else-if="!voice.offered"
                    type="button"
                    :disabled="busy"
                    @click="offer"
                >
                    {{ t("ai_voice.added.offer") }}
                </Button>
                <SecondaryButton @click="listened = false">
                    {{ t("ai_voice.added.listen_again") }}
                </SecondaryButton>
                <SecondaryButton :disabled="busy" @click="redo">
                    {{ t("ai_voice.added.redo") }}
                </SecondaryButton>
                <SecondaryButton @click="emit('close')">
                    {{ t("ai_voice.added.not_yet") }}
                </SecondaryButton>
            </div>
        </div>

        <InputError class="mt-4" :message="errors.general" role="alert" />
    </section>
</template>
