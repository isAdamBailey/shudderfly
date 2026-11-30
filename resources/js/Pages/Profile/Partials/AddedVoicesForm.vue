<script setup>
import AddedVoiceRow from "@/Components/AddedVoices/AddedVoiceRow.vue";
import VoiceWalkthrough from "@/Components/AddedVoices/VoiceWalkthrough.vue";
import Button from "@/Components/Button.vue";
import ConfirmDialog from "@/Components/ConfirmDialog.vue";
import InputError from "@/Components/InputError.vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";
import { useAddedVoices } from "@/composables/useAddedVoices";
import { useConfirmDialog } from "@/composables/useConfirmDialog";
import { useFlashMessage } from "@/composables/useFlashMessage";
import { useTranslations } from "@/composables/useTranslations";
import { nextTick, onMounted, ref, watch } from "vue";

const { t } = useTranslations();
const { setFlashMessage } = useFlashMessage();
const added = useAddedVoices();
const { voices, limits, loadError, full, load } = added;
const {
    show: confirmShow,
    message: confirmMessage,
    title: confirmTitle,
    confirmLabel,
    cancelLabel,
    confirmVariant,
    ask,
    onConfirmed,
    onCancelled,
} = useConfirmDialog();

// The open walkthrough, as VoiceWalkthrough's props, or null.
const walkthrough = ref(null);
const walkthroughPanel = ref(null);
const root = ref(null);
const addButton = ref(null);
// A fresh walkthrough each time it's opened.
let opened = 0;

function open(voice = null, resample = false) {
    walkthrough.value = {
        id: ++opened,
        voiceKey: voice?.key ?? null,
        resample,
    };
}

async function close() {
    // It also closes by itself, which mustn't take focus from elsewhere.
    const active = document.activeElement;
    const focused =
        active === document.body ||
        walkthroughPanel.value?.$el.contains(active);

    walkthrough.value = null;
    await nextTick();
    if (focused) (full.value ? root.value : addButton.value?.$el)?.focus();
}

function finish(message) {
    setFlashMessage("success", message);
    close();
}

const statusOf = (voice) => {
    if (voice.status === "removing") {
        return t("ai_voice.added.status.removing");
    }
    const states = [];
    if (voice.offered) states.push("offered");
    if (voice.status === "making") states.push("making");
    else if (voice.status === "failed") states.push("failed");
    else if (voice.replacement) states.push("replacement");
    else if (!voice.offered) states.push("ready");

    return states
        .map((state) => t(`ai_voice.added.status.${state}`))
        .join(" · ");
};

const confirmRemove = (voice) =>
    ask({
        title: t("ai_voice.added.remove_title", { name: voice.name }),
        message: t("ai_voice.added.remove_message"),
        confirmLabel: t("ai_voice.added.remove"),
        cancelLabel: t("common.cancel"),
        confirmVariant: "danger",
    });

// Said when it changes: the list may be out of sight of whoever is waiting.
const announcement = ref("");
let known = {};

watch(
    voices,
    (list) => {
        const now = Object.fromEntries(
            list.map((voice) => [voice.key, statusOf(voice)])
        );
        const changed = list.filter(
            ({ key }) => known[key] && known[key] !== now[key]
        );
        if (changed.length) {
            announcement.value = changed
                .map(({ key, name }) => `${name}: ${now[key]}`)
                .join(". ");
        }
        known = now;
    },
    { deep: true }
);

onMounted(load);
</script>

<template>
    <div ref="root" tabindex="-1" class="space-y-6 focus:outline-none">
        <p class="max-w-3xl text-sm leading-6 text-gray-600 dark:text-gray-300">
            {{ t("ai_voice.added.intro") }}
        </p>
        <p class="sr-only" role="status">{{ announcement }}</p>

        <div v-if="loadError" class="space-y-3">
            <InputError :message="loadError" role="alert" />
            <SecondaryButton @click="load">
                {{ t("ai_voice.added.retry") }}
            </SecondaryButton>
        </div>
        <p
            v-else-if="!limits"
            role="status"
            class="text-sm text-gray-600 dark:text-gray-300"
        >
            {{ t("ai_voice.added.loading") }}
        </p>

        <template v-if="limits">
            <VoiceWalkthrough
                v-if="walkthrough"
                ref="walkthroughPanel"
                :key="walkthrough.id"
                :added="added"
                :voice-key="walkthrough.voiceKey"
                :resample="walkthrough.resample"
                @close="close"
                @done="finish"
            />
            <div v-else>
                <Button
                    ref="addButton"
                    type="button"
                    :disabled="full"
                    @click="open()"
                >
                    {{ t("ai_voice.added.add") }}
                </Button>
                <p
                    v-if="full"
                    class="mt-2 text-sm text-gray-600 dark:text-gray-300"
                >
                    {{ t("ai_voice.added.full", { max: limits.maxVoices }) }}
                </p>
            </div>

            <p
                v-if="!voices.length"
                class="text-sm text-gray-600 dark:text-gray-300"
            >
                {{ t("ai_voice.added.none") }}
            </p>
            <ul v-else>
                <AddedVoiceRow
                    v-for="voice in voices"
                    :key="voice.key"
                    :added="added"
                    :voice="voice"
                    :status="statusOf(voice)"
                    :walking="!!walkthrough"
                    :confirm-remove="confirmRemove"
                    @continue="open"
                    @resample="(each) => open(each, true)"
                />
            </ul>
        </template>

        <ConfirmDialog
            v-model:show="confirmShow"
            :title="confirmTitle"
            :message="confirmMessage"
            :confirm-label="confirmLabel"
            :cancel-label="cancelLabel"
            :confirm-variant="confirmVariant"
            @confirm="onConfirmed"
            @cancel="onCancelled"
        />
    </div>
</template>
