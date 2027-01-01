<script setup>
import { Head, usePage } from "@inertiajs/vue3";
import { computed } from "vue";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue";
import SpeakButton from "@/Components/SpeakButton.vue";
import { useSpeechSynthesis } from "@/composables/useSpeechSynthesis";
import { useTranslations } from "@/composables/useTranslations";

defineProps({
    appName: { type: String, default: "" },
    whatsNew: { type: Array, default: () => [] },
});

const { t } = useTranslations();
const { speak, speaking } = useSpeechSynthesis();
const page = usePage();
const name = computed(() => page.props.childName);

function formatDate(date) {
    return new Date(`${date}T12:00:00`).toLocaleDateString(
        page.props.locale || undefined,
        { year: "numeric", month: "long", day: "numeric" }
    );
}
</script>

<template>
    <Head title="Rules" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="font-heading text-2xl text-gray-100 leading-tight">
                Rules of {{ appName }}
            </h2>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <div
                    class="p-6 text-gray-900 dark:text-gray-100 bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg"
                >
                    <h3 class="pb-2 text-xl">You're Special!</h3>
                    <ul class="pl-8 list-disc">
                        <li>
                            This is a place for {{ name }} to remember all the
                            things he has done!
                        </li>
                        <li>
                            Have fun, you are the only one on the internet who
                            can see your books, don't worry about personal
                            information.
                        </li>
                    </ul>
                    <h3 class="pt-5 pb-2 text-xl">Only Appropriate!</h3>
                    <ul class="pl-8 list-disc">
                        <li>
                            {{ appName }} is a place only for {{ name }}, but we
                            can't put any inappropriate pictures here.
                        </li>
                    </ul>
                </div>

                <section
                    class="mt-6 p-6 text-gray-900 dark:text-gray-100 bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg"
                    aria-labelledby="whats-new-title"
                >
                    <h3 id="whats-new-title" class="pb-4 text-xl">
                        {{ t("rules.whats_new.title") }}
                    </h3>
                    <ul v-if="whatsNew.length" class="space-y-4">
                        <li
                            v-for="(entry, index) in whatsNew"
                            :key="`${entry.date}-${index}`"
                            class="flex items-start gap-3"
                        >
                            <SpeakButton
                                :aria-label="t('rules.whats_new.speak')"
                                :disabled="speaking"
                                icon-class="ri-speak-fill text-lg"
                                @click="speak(entry.text)"
                            />
                            <div>
                                <p
                                    class="text-sm text-gray-500 dark:text-gray-400"
                                >
                                    <time :datetime="entry.date">
                                        {{ formatDate(entry.date) }}
                                    </time>
                                </p>
                                <p>{{ entry.text }}</p>
                            </div>
                        </li>
                    </ul>
                    <p v-else>{{ t("rules.whats_new.empty") }}</p>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped></style>
