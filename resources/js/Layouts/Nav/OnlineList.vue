<script setup>
import Avatar from "@/Components/Avatar.vue";
import Button from "@/Components/Button.vue";
import { useOnline } from "@/composables/useOnline";
import { useTranslations } from "@/composables/useTranslations";

// Everyone else online, each with a button to wave at them. It sits in a
// Dropdown, which closes on a click inside it: waving doesn't, so you see it
// went and can wave at someone else. Until you can wave at them again a button
// is only aria-disabled (waveAt ignores it): disabled, it's too faint to read.
const { others, waveAt, waved } = useOnline();
const { t } = useTranslations();
</script>

<template>
    <div
        class="max-h-[60vh] overflow-y-auto p-4 text-gray-900 dark:text-gray-100"
        @click.stop
    >
        <p class="font-semibold">{{ t("online.title") }}</p>
        <p
            v-if="others.length === 0"
            class="mt-2 text-gray-600 dark:text-gray-300"
        >
            {{ t("online.empty") }}
        </p>
        <ul v-else class="mt-2 space-y-2">
            <li
                v-for="person in others"
                :key="person.id"
                class="flex items-center gap-3"
            >
                <Avatar :user="person" size="md" />
                <span class="min-w-0 flex-1 truncate font-semibold">{{
                    person.name
                }}</span>
                <Button
                    type="button"
                    class="shrink-0"
                    :class="{ 'opacity-75': waved[person.id] }"
                    :aria-disabled="!!waved[person.id]"
                    :aria-label="
                        waved[person.id]
                            ? undefined
                            : t('waves.wave_aria', { name: person.name })
                    "
                    @click="waveAt(person.id)"
                >
                    <span v-if="waved[person.id]">{{ t("waves.waved") }}</span>
                    <span v-else>👋 {{ t("waves.wave") }}</span>
                </Button>
            </li>
        </ul>
    </div>
</template>
