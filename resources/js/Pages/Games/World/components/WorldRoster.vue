<script setup>
import Button from "@/Components/Button.vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";
import UserTagList from "@/Components/UserTagList.vue";
import { useTranslations } from "@/composables/useTranslations";
import { computed, nextTick, ref } from "vue";

// Who else is in the Games World right now, and where (issue #174): a
// button with how many, opening a list of names, each with the place
// they're in and a button to follow them there. While following, a chip
// says who and stops it. Below the list, where messaging is on, inviting
// people into the place you're in: tap one name, the way a share does,
// and they get a chat message linking here. Names are other people's,
// so only ever text.
const props = defineProps({
    /** useWorldPresence's roster: [{ id, name, scene }] (you left out). */
    roster: { type: Array, required: true },
    /** The scene registry, for each place's name. */
    scenes: { type: Object, required: true },
    /** Who is being followed (useFollow's leader: one of `roster`), or
     * null. */
    leader: { type: Object, default: null },
    /** Who can be invited ({ id, name }, you left out); none while
     * messaging is off. */
    invitees: { type: Array, default: () => [] },
    /** The name of the place you're in, which an invite brings them to. */
    place: { type: String, default: "" },
});

const emit = defineEmits(["follow", "stop", "invite"]);

const { t } = useTranslations();

const open = ref(false);
// Picking one person to invite, in place of the list.
const inviting = ref(false);
const toggleEl = ref(null);
const invitePanel = ref(null);

const people = computed(() =>
    props.roster.map((person) => ({
        ...person,
        place:
            props.scenes[person.scene]?.label ??
            t("games.world.roster_arriving"),
        followed: person.id === props.leader?.id,
    }))
);

function follow(person) {
    emit("follow", person.id);
    open.value = false;
}

function toggle() {
    open.value = !open.value;
    inviting.value = false;
}

// The button pressed goes away, so focus moves on with it: to the first
// name, and back to the toggle after.
async function startInviting() {
    inviting.value = true;
    await nextTick();
    invitePanel.value?.querySelector("button")?.focus();
}

function stopInviting() {
    open.value = false;
    inviting.value = false;
    toggleEl.value?.focus();
}

// A tap invites that one person and closes. The list also emits on
// mousedown, so a second event in the same tap finds the picker gone.
function invite(person) {
    if (!inviting.value || !person) return;
    emit("invite", [person.id]);
    open.value = false;
    stopInviting();
}
</script>

<template>
    <div class="world-roster">
        <button
            ref="toggleEl"
            type="button"
            class="roster-toggle bg-theme-primary text-theme-button hover:bg-theme-button"
            :aria-expanded="open"
            aria-controls="world-roster-list"
            :aria-label="t('games.world.roster_aria', { count: people.length })"
            @click="toggle"
        >
            <span aria-hidden="true">👥 {{ people.length }}</span>
        </button>

        <div
            v-if="leader && !open"
            class="roster-chip rounded-lg border border-gray-300 bg-white text-gray-900 shadow-lg dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100"
            role="status"
        >
            <span class="roster-name">{{
                t("games.world.following", { name: leader.name })
            }}</span>
            <button
                type="button"
                class="roster-stop btn-bulge bg-theme-primary text-theme-button hover:bg-theme-button"
                :aria-label="t('games.world.stop_following')"
                @click="emit('stop')"
            >
                <span aria-hidden="true">✕</span>
            </button>
        </div>

        <!-- Escape closes the picker, not the room behind it. -->
        <div
            v-if="open && inviting"
            ref="invitePanel"
            class="roster-panel roster-panel-invite rounded-lg border border-gray-300 bg-white text-gray-900 shadow-lg dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100"
            @keydown.escape.stop="stopInviting"
        >
            <p class="roster-title px-4 pt-3 font-semibold">
                {{ t("games.world.invite_title", { place }) }}
            </p>
            <UserTagList
                :users="invitees"
                :show-at-symbol="false"
                @select="invite"
            />
            <div class="p-3">
                <SecondaryButton
                    type="button"
                    class="w-full justify-center"
                    @click="stopInviting"
                >
                    {{ t("common.cancel") }}
                </SecondaryButton>
            </div>
        </div>

        <div
            v-show="open && !inviting"
            id="world-roster-list"
            class="roster-panel rounded-lg border border-gray-300 bg-white text-gray-900 shadow-lg dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100"
        >
            <p class="roster-title font-semibold">
                {{ t("games.world.roster_title") }}
            </p>
            <p
                v-if="people.length === 0"
                class="roster-empty text-sm text-gray-600 dark:text-gray-300"
            >
                {{ t("games.world.roster_empty") }}
            </p>
            <ul v-else>
                <li v-for="person in people" :key="person.id">
                    <span class="roster-who">
                        <span class="roster-name">{{ person.name }}</span>
                        <span
                            class="roster-place text-sm text-gray-600 dark:text-gray-300"
                            >{{ person.place }}</span
                        >
                    </span>
                    <Button
                        v-if="person.followed"
                        type="button"
                        class="roster-action w-full justify-center"
                        @click="emit('stop')"
                    >
                        {{ t("games.world.stop_following") }}
                    </Button>
                    <Button
                        v-else
                        type="button"
                        class="roster-action w-full justify-center"
                        :aria-label="
                            t('games.world.follow_aria', { name: person.name })
                        "
                        @click="follow(person)"
                    >
                        {{ t("games.world.follow") }}
                    </Button>
                </li>
            </ul>
            <Button
                v-if="invitees.length"
                type="button"
                class="roster-invite w-full justify-center"
                @click="startInviting"
            >
                {{ t("games.world.invite") }}
            </Button>
        </div>
    </div>
</template>

<style scoped>
/* Top right of the stage, across from the back button; under the veil. */
.world-roster {
    position: absolute;
    top: 0.75rem;
    right: 0.75rem;
    z-index: 10;
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.5rem;
    max-width: calc(100% - 5.5rem);
    /* As wide as its chip or panel, so it reaches over the butt actions'
       peach beside the toggle; only what it draws takes taps. */
    pointer-events: none;
}

.world-roster > * {
    pointer-events: auto;
}

.roster-toggle {
    min-width: 3rem;
    height: 3rem;
    padding: 0 0.875rem;
    border-radius: 9999px;
    font-size: 1.125rem;
    font-weight: 700;
    line-height: 1;
    box-shadow: 0 2px 6px rgb(0 0 0 / 0.3);
}

.roster-chip {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    max-width: 100%;
    padding: 0.25rem 0.25rem 0.25rem 0.75rem;
    font-size: 0.875rem;
    font-weight: 600;
}

.roster-panel {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    width: 18rem;
    max-width: 100%;
    max-height: 50vh;
    overflow-y: auto;
    padding: 0.75rem;
}

.roster-panel-invite {
    gap: 0.5rem;
    padding: 0;
}

.roster-empty {
    font-size: 0.875rem;
}

.roster-panel li {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    min-width: 0;
    padding: 0.5rem;
    border-radius: 0.375rem;
}

.roster-panel li + li {
    margin-top: 0.25rem;
}

.roster-who {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.roster-name,
.roster-place {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.roster-name {
    font-weight: 600;
}

.roster-place {
    font-size: 0.875rem;
}

.roster-panel :deep(.roster-action),
.roster-panel :deep(.roster-invite) {
    min-width: 0;
    white-space: normal;
    text-align: center;
}

.roster-stop {
    flex-shrink: 0;
    width: 2.75rem;
    height: 2.75rem;
    border-radius: 0.375rem;
    font-size: 1rem;
    font-weight: 700;
    line-height: 1;
}

.roster-toggle:focus-visible,
.roster-stop:focus-visible {
    outline: 3px solid #4f46e5;
    outline-offset: 2px;
}
</style>
