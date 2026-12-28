<script setup>
/* global route */
import Avatar from "@/Components/Avatar.vue";
import Button from "@/Components/Button.vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";
import UserTagList from "@/Components/UserTagList.vue";
import { useOnline } from "@/composables/useOnline";
import { useTranslations } from "@/composables/useTranslations";
import { sameId } from "@/utils/object";
import { router } from "@inertiajs/vue3";
import { computed, nextTick, ref, watch } from "vue";

// Everyone else online, each with a button to wave at them. Someone in the
// Games World can be joined there; while you're in it too (useOnline's
// `world`), they show their room and can be followed, and anyone else can be
// invited into yours, online or not. Names are other people's, so only text.
const props = defineProps({
    /** Whether the Dropdown this is in is open. */
    open: { type: Boolean, default: false },
});
const emit = defineEmits(["close"]);

const { others, world, waveAt, waved } = useOnline();
const { t } = useTranslations();

const people = computed(() =>
    others.value.map((person) => ({
        ...person,
        place:
            person.scene &&
            (world.value?.placeName(person.scene) ?? t("online.in_world")),
        followed: sameId(person.id, world.value?.leader?.id),
        invitable:
            !person.scene &&
            world.value?.invitees.some((user) => sameId(user.id, person.id)),
    }))
);

// Picking anyone to invite, in place of the list.
const inviting = ref(false);
const invitePanel = ref(null);

watch(
    () => props.open,
    () => (inviting.value = false)
);

async function startInviting() {
    inviting.value = true;
    await nextTick();
    invitePanel.value?.querySelector("button")?.focus();
}

function join(person) {
    router.visit(
        route("games.index", { scene: person.scene, with: person.id })
    );
    emit("close");
}

function follow(person) {
    world.value.follow(person.id);
    emit("close");
}

function invite(person) {
    // The picker also emits on mousedown: a second event in the same tap
    // finds it closed.
    if (!props.open || !person) return;
    world.value?.invite([person.id]);
    emit("close");
}
</script>

<template>
    <!-- A click inside would close the Dropdown. Waving doesn't, so you see
         it went and can wave at someone else. Until you can wave at them
         again a button is only aria-disabled (waveAt ignores it): disabled,
         it's too faint to read. -->
    <div
        class="max-h-[60vh] overflow-y-auto p-4 text-gray-900 dark:text-gray-100"
        @click.stop
    >
        <div v-if="inviting && world" ref="invitePanel" data-test="invite">
            <p class="font-semibold">
                {{ t("games.world.invite_title", { place: world.place }) }}
            </p>
            <UserTagList
                class="mt-2"
                :users="world.invitees"
                :show-at-symbol="false"
                @select="invite"
            />
            <SecondaryButton
                type="button"
                class="mt-2 w-full justify-center"
                @click="inviting = false"
            >
                {{ t("common.cancel") }}
            </SecondaryButton>
        </div>

        <template v-else>
            <p class="font-semibold">{{ t("online.title") }}</p>
            <p
                v-if="people.length === 0"
                class="mt-2 text-gray-600 dark:text-gray-300"
            >
                {{ t("online.empty") }}
            </p>
            <ul v-else class="mt-2 space-y-3">
                <li
                    v-for="person in people"
                    :key="person.id"
                    class="flex flex-wrap items-center gap-x-3 gap-y-2"
                >
                    <Avatar :user="person" size="md" />
                    <span class="min-w-[7rem] flex-1">
                        <span class="block truncate font-semibold">{{
                            person.name
                        }}</span>
                        <span
                            v-if="person.place"
                            data-test="place"
                            class="block truncate text-sm text-gray-600 dark:text-gray-300"
                            >{{ person.place }}</span
                        >
                    </span>
                    <span class="ml-auto flex shrink-0 gap-2">
                        <Button
                            v-if="person.followed"
                            type="button"
                            data-test="stop"
                            @click="world.stop()"
                        >
                            {{ t("games.world.stop_following") }}
                        </Button>
                        <Button
                            v-else-if="person.scene && world"
                            type="button"
                            data-test="follow"
                            :aria-label="
                                t('games.world.follow_aria', {
                                    name: person.name,
                                })
                            "
                            @click="follow(person)"
                        >
                            {{ t("games.world.follow") }}
                        </Button>
                        <Button
                            v-else-if="person.scene"
                            type="button"
                            data-test="join"
                            :aria-label="
                                t('online.join_aria', { name: person.name })
                            "
                            @click="join(person)"
                        >
                            {{ t("online.join") }}
                        </Button>
                        <Button
                            v-else-if="person.invitable"
                            type="button"
                            data-test="invite-one"
                            :aria-label="
                                t('online.invite_aria', {
                                    name: person.name,
                                    place: world.place,
                                })
                            "
                            @click="invite(person)"
                        >
                            {{ t("online.invite") }}
                        </Button>
                        <Button
                            type="button"
                            data-test="wave-at"
                            :class="{ 'opacity-75': waved[person.id] }"
                            :aria-disabled="!!waved[person.id]"
                            :aria-label="
                                waved[person.id]
                                    ? undefined
                                    : t('waves.wave_aria', {
                                          name: person.name,
                                      })
                            "
                            @click="waveAt(person.id)"
                        >
                            <span v-if="waved[person.id]">{{
                                t("waves.waved")
                            }}</span>
                            <span v-else>👋 {{ t("waves.wave") }}</span>
                        </Button>
                    </span>
                </li>
            </ul>
            <Button
                v-if="world?.invitees.length"
                type="button"
                data-test="invite-anyone"
                class="mt-4 w-full justify-center"
                @click="startInviting"
            >
                {{ t("games.world.invite") }}
            </Button>
        </template>
    </div>
</template>
