<script setup>
import Avatar from "@/Components/Avatar.vue";
import InputError from "@/Components/InputError.vue";
import { useTranslations } from "@/composables/useTranslations";
import { AVATARS, isAvatar } from "@/constants/avatars";
import { CAST } from "@/constants/characters";
import { useForm, usePage } from "@inertiajs/vue3";

const { t } = useTranslations();
const user = usePage().props.auth.user;

const form = useForm({
    avatar: isAvatar(user.avatar) ? user.avatar : null,
});

/** Saves `avatar`, one of AVATARS or null for initials, as yours. */
const pick = (avatar) => {
    const before = form.avatar;
    form.avatar = avatar;
    // eslint-disable-next-line no-undef
    form.patch(route("profile.avatar.update"), {
        preserveScroll: true,
        onError: () => (form.avatar = before),
    });
};
</script>

<template>
    <section>
        <p class="text-sm text-gray-600 dark:text-gray-400">
            {{ t("avatar.intro") }}
        </p>

        <div class="mt-6 flex items-center gap-4">
            <Avatar :user="user" :avatar="form.avatar" size="lg" />
            <div>
                <p class="text-sm text-gray-600 dark:text-gray-400">
                    {{ t("avatar.current") }}
                </p>
                <button
                    v-if="form.avatar"
                    type="button"
                    data-test="clear-avatar"
                    class="inline-flex min-h-11 items-center text-sm text-red-600 dark:text-red-400 hover:text-red-800 dark:hover:text-red-300"
                    :disabled="form.processing"
                    @click="pick(null)"
                >
                    {{ t("avatar.clear") }}
                </button>
            </div>
        </div>

        <div
            role="group"
            :aria-label="t('avatar.choices')"
            class="mt-6 flex flex-wrap gap-4"
        >
            <button
                v-for="id in AVATARS"
                :key="id"
                type="button"
                :data-test="`avatar-${id}`"
                :aria-pressed="form.avatar === id ? 'true' : 'false'"
                :class="[
                    'relative flex w-32 flex-col items-center gap-2 rounded-lg border-2 p-4 transition-colors',
                    form.avatar === id
                        ? 'border-blue-500 dark:border-blue-400 bg-blue-50 dark:bg-blue-900/20'
                        : 'border-gray-200 dark:border-gray-700 hover:border-gray-300 dark:hover:border-gray-600',
                    form.processing
                        ? 'opacity-50 cursor-not-allowed'
                        : 'cursor-pointer',
                ]"
                :disabled="form.processing"
                @click="pick(id)"
            >
                <Avatar :avatar="id" size="xl" />
                <span
                    class="text-sm font-medium text-gray-900 dark:text-gray-100"
                >
                    {{ t(CAST[id].nameKey) }}
                </span>
                <i
                    v-if="form.avatar === id"
                    class="ri-checkbox-circle-fill absolute right-1.5 top-1 text-xl leading-none text-blue-500 dark:text-blue-400"
                    aria-hidden="true"
                ></i>
            </button>
        </div>

        <InputError class="mt-2" :message="form.errors.avatar" />
    </section>
</template>
