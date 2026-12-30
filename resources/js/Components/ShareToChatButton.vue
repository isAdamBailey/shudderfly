<script setup>
/* global route */
import { ACTION_MENU_ITEM_CLASS } from "@/Components/actionMenuItem";
import Button from "@/Components/Button.vue";
import ConfirmDialog from "@/Components/ConfirmDialog.vue";
import UserTagList from "@/Components/UserTagList.vue";
import { useConfirmDialog } from "@/composables/useConfirmDialog";
import { useMusicPlayer } from "@/composables/useMusicPlayer";
import { useSiteSetting } from "@/composables/useSiteSetting";
import { useSpeechSynthesis } from "@/composables/useSpeechSynthesis";
import { useTranslations } from "@/composables/useTranslations";
import { router, usePage } from "@inertiajs/vue3";
import { computed, nextTick, onMounted, onUnmounted, ref } from "vue";

const props = defineProps({
    kind: {
        type: String,
        default: "game",
        validator: (v) =>
            v === "game" ||
            v === "page" ||
            v === "song" ||
            v === "movie" ||
            v === "book" ||
            v === "sound" ||
            v === "collage",
    },
    gameSlug: { type: String, default: undefined },
    score: { type: Number, default: undefined },
    // Words beside the button's icon (icon only without them).
    label: { type: String, default: undefined },
    pageId: { type: [Number, String], default: undefined },
    songId: { type: [Number, String], default: undefined },
    movieTmdbId: { type: [Number, String], default: undefined },
    movieTitle: { type: String, default: undefined },
    movieImagePath: { type: String, default: undefined },
    bookId: { type: [Number, String], default: undefined },
    soundId: { type: [Number, String], default: undefined },
    collageId: { type: [Number, String], default: undefined },
    wrapperClass: {
        type: String,
        default: "inline-flex items-center justify-center gap-2",
    },
    menuItem: {
        type: Boolean,
        default: false,
    },
    preserveWorld: {
        type: Boolean,
        default: false,
    },
    // Defaults to the shared action-menu row styling so menu callers don't have to
    // restate it; pass a value only to opt out (e.g. the compact Collages listing).
    menuItemClass: {
        type: [String, Array],
        default: ACTION_MENU_ITEM_CLASS,
    },
});

const page = usePage();

const users = computed(() => page.props.users ?? []);
const { closeFlyout } = useMusicPlayer();
const { speak } = useSpeechSynthesis();
const { t } = useTranslations();
const {
    show: confirmShow,
    message: confirmMessage,
    title: confirmTitle,
    confirmLabel: confirmOkLabel,
    cancelLabel: confirmCancelLabel,
    confirmVariant,
    ask: askConfirm,
    onConfirmed: confirmOnOk,
    onCancelled: confirmOnCancel,
} = useConfirmDialog();

const sharing = ref(false);
const confirmPending = ref(false);
const hasSharedToday = ref(false);
const shareMenuOpen = ref(false);
const shareMenuContainerRef = ref(null);
const selectedShareUserId = ref(null);
const shareButtonRef = ref(null);
const shareMenuRef = ref(null);
const shareMenuStyles = ref({});

const messagingEnabled = useSiteSetting("messaging_enabled");

const canShare = computed(() => {
    return messagingEnabled.value && Boolean(page.props.auth?.user);
});

const hasDailyShareLimit = computed(() => {
    return (
        props.kind === "page" || props.kind === "song" || props.kind === "sound"
    );
});

const isShareDisabled = computed(() => {
    if (hasDailyShareLimit.value) {
        return hasSharedToday.value || sharing.value;
    }
    return sharing.value;
});

const storageKey = () => {
    const today = new Date().toISOString().split("T")[0];
    if (props.kind === "song") {
        return `song_share_${props.songId}_${today}`;
    }
    if (props.kind === "sound") {
        return `sound_share_${props.soundId}_${today}`;
    }
    return `page_share_${props.pageId}_${today}`;
};

const checkIfSharedToday = () => {
    if (!hasDailyShareLimit.value) {
        hasSharedToday.value = false;
        return;
    }
    hasSharedToday.value = localStorage.getItem(storageKey()) !== null;
};

const shareToChat = (taggedUserId = null) => {
    if (isShareDisabled.value) return;

    sharing.value = true;
    shareMenuOpen.value = false;
    selectedShareUserId.value = null;

    const tagged = taggedUserId ? [taggedUserId] : [];
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            if (hasDailyShareLimit.value) {
                localStorage.setItem(storageKey(), Date.now().toString());
                hasSharedToday.value = true;
            }
            if (props.kind === "song") {
                closeFlyout();
            }
            sharing.value = false;
        },
        onError: () => {
            sharing.value = false;
        },
    };

    if (props.kind === "game" || props.preserveWorld) {
        // The world owns the current scene and player's position. Return only
        // the flash prop so sharing doesn't reload the world or move the user.
        options.preserveState = true;
        options.only = ["flash"];
    }

    if (props.kind === "page") {
        router.post(
            route("pages.share", props.pageId),
            { tagged_user_ids: tagged },
            options
        );
    } else if (props.kind === "song") {
        router.post(
            route("music.share", props.songId),
            { tagged_user_ids: tagged },
            options
        );
    } else if (props.kind === "movie") {
        router.post(
            route("movie-cast.share"),
            {
                tmdb_id: props.movieTmdbId,
                title: props.movieTitle,
                image_path: props.movieImagePath,
                tagged_user_ids: tagged,
            },
            options
        );
    } else if (props.kind === "book") {
        router.post(
            route("books.share", props.bookId),
            { tagged_user_ids: tagged },
            options
        );
    } else if (props.kind === "sound") {
        router.post(
            route("sounds.share", props.soundId),
            { tagged_user_ids: tagged },
            options
        );
    } else if (props.kind === "collage") {
        router.post(
            route("collages.share", props.collageId),
            { tagged_user_ids: tagged },
            options
        );
    } else {
        router.post(
            route("games.share-score", props.gameSlug),
            {
                score: props.score,
                tagged_user_ids: tagged,
            },
            options
        );
    }
};

const toggleShareMenu = () => {
    if (isShareDisabled.value) return;
    shareMenuOpen.value = !shareMenuOpen.value;
    if (shareMenuOpen.value) {
        nextTick(() => {
            updateShareMenuPosition();
        });
    }
};

const handleTriggerClick = (event) => {
    if (!props.menuItem) {
        event.stopPropagation();
    }
    toggleShareMenu();
};

const confirmPrefix = computed(() => {
    if (props.kind === "song") {
        return "song";
    }
    if (props.kind === "movie") {
        return "movie";
    }
    if (props.kind === "game") {
        return "game";
    }
    if (props.kind === "book") {
        return "book";
    }
    if (props.kind === "sound") {
        return "sound";
    }
    if (props.kind === "collage") {
        return "collage";
    }
    return "page";
});

const shareIconTitle = computed(() => {
    if (hasDailyShareLimit.value && hasSharedToday.value) {
        return t("already_shared_today");
    }
    if (props.kind === "song") {
        return t("song.share_icon_title");
    }
    if (props.kind === "movie") {
        return t("movie.share_icon_title");
    }
    if (props.kind === "game") {
        return t("game.share_icon_title");
    }
    if (props.kind === "book") {
        return t("book.share_icon_title");
    }
    if (props.kind === "sound") {
        return t("sound.share_icon_title");
    }
    if (props.kind === "collage") {
        return t("collage.share_icon_title");
    }
    return t("page.share_icon_title");
});

const shareAriaLabel = computed(() => {
    if (hasDailyShareLimit.value && hasSharedToday.value) {
        return t("already_shared_today");
    }
    if (props.label) {
        return props.label;
    }
    if (props.kind === "song") {
        return t("song.share_aria");
    }
    if (props.kind === "movie") {
        return t("movie.share_aria");
    }
    if (props.kind === "game") {
        return t("game.share_aria");
    }
    if (props.kind === "book") {
        return t("book.share_aria");
    }
    if (props.kind === "sound") {
        return t("sound.share_aria");
    }
    if (props.kind === "collage") {
        return t("collage.share_aria");
    }
    return t("page.share_aria");
});

const shareMenuItemLabel = computed(() => t("share_to_timeline"));

const confirmThenShare = async (taggedUser, postAction) => {
    if (confirmPending.value) return;
    confirmPending.value = true;
    // The tag menu is teleported to the body at a higher z-index than the
    // confirm dialog's modal, so it would sit on top of the confirm/cancel
    // buttons. Close it as soon as a selection is made.
    shareMenuOpen.value = false;
    try {
        const prefix = confirmPrefix.value;
        const speakPhrase = taggedUser
            ? t(`${prefix}.share_confirm_speak_tagged`, {
                  username: taggedUser.name,
              })
            : t(`${prefix}.share_confirm_speak`);
        const dialogMessage = taggedUser
            ? t(`${prefix}.share_confirm_dialog_tagged`, {
                  username: taggedUser.name,
              })
            : t(`${prefix}.share_confirm_dialog`);
        const okPromise = askConfirm(dialogMessage);
        speak(speakPhrase);
        const ok = await okPromise;
        if (!ok) {
            selectedShareUserId.value = null;
            return;
        }
        postAction();
    } finally {
        confirmPending.value = false;
    }
};

const handleShareSelect = (user) => {
    if (!user) return;
    selectedShareUserId.value = user.id;
    confirmThenShare(user, () => shareToChat(user.id));
};

const handleShareSelectNone = () => {
    selectedShareUserId.value = null;
    confirmThenShare(null, () => shareToChat(null));
};

const handleShareMenuClickOutside = (event) => {
    if (!shareMenuOpen.value) return;
    const container = shareMenuContainerRef.value;
    const menu = shareMenuRef.value;
    if (container?.contains(event.target) || menu?.contains(event.target)) {
        return;
    }
    shareMenuOpen.value = false;
};

const updateShareMenuPosition = () => {
    if (!shareMenuOpen.value) return;
    const buttonEl = shareButtonRef.value?.$el || shareButtonRef.value;
    const menuEl = shareMenuRef.value;
    if (!buttonEl || !menuEl) return;

    const rect = buttonEl.getBoundingClientRect();
    const padding = 12;
    const viewportWidth = window.innerWidth;
    const viewportHeight = window.innerHeight;
    const menuWidth = Math.min(
        menuEl.offsetWidth || 256,
        viewportWidth - padding * 2
    );
    const menuHeight = menuEl.offsetHeight || 0;
    const left = Math.min(
        Math.max(rect.left, padding),
        viewportWidth - menuWidth - padding
    );
    const top = Math.min(
        rect.bottom + 8,
        Math.max(padding, viewportHeight - menuHeight - padding)
    );

    shareMenuStyles.value = {
        position: "fixed",
        left: `${left}px`,
        top: `${top}px`,
        width: `${menuWidth}px`,
    };
};

onMounted(() => {
    checkIfSharedToday();
    document.addEventListener("click", handleShareMenuClickOutside);
    window.addEventListener("resize", updateShareMenuPosition, {
        passive: true,
    });
    window.addEventListener("scroll", updateShareMenuPosition, {
        passive: true,
    });
});

onUnmounted(() => {
    document.removeEventListener("click", handleShareMenuClickOutside);
    window.removeEventListener("resize", updateShareMenuPosition);
    window.removeEventListener("scroll", updateShareMenuPosition);
});
</script>

<template>
    <div v-if="canShare" :class="wrapperClass">
        <div ref="shareMenuContainerRef" class="relative flex items-center">
            <button
                v-if="menuItem"
                ref="shareButtonRef"
                type="button"
                role="menuitem"
                :class="menuItemClass"
                :disabled="isShareDisabled || sharing || confirmPending"
                :title="shareIconTitle"
                :aria-label="shareAriaLabel"
                @click="handleTriggerClick"
            >
                <i
                    v-if="sharing"
                    class="ri-loader-line text-lg animate-spin"
                    aria-hidden="true"
                ></i>
                <i v-else class="ri-share-line text-lg" aria-hidden="true"></i>
                {{ shareMenuItemLabel }}
            </button>
            <Button
                v-else
                ref="shareButtonRef"
                type="button"
                :disabled="isShareDisabled || sharing || confirmPending"
                class="h-10 flex items-center justify-center"
                :class="label ? 'gap-2' : 'w-10'"
                :title="shareIconTitle"
                :aria-label="shareAriaLabel"
                @click="handleTriggerClick"
            >
                <i
                    v-if="sharing"
                    class="ri-loader-line text-xl animate-spin"
                ></i>
                <i v-else class="ri-share-line text-xl"></i>
                <span v-if="label">{{ label }}</span>
            </Button>
            <Teleport to="body">
                <div
                    v-if="shareMenuOpen"
                    ref="shareMenuRef"
                    class="fixed w-64 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 rounded-lg shadow-lg z-[200] max-h-72 overflow-y-auto"
                    :style="shareMenuStyles"
                    @click.stop
                >
                    <UserTagList
                        :users="users"
                        :selected-user-id="selectedShareUserId"
                        :show-none="true"
                        none-label="Share without tag"
                        :none-selected="selectedShareUserId === null"
                        @select="handleShareSelect"
                        @select-none="handleShareSelectNone"
                    />
                </div>
            </Teleport>
        </div>
        <ConfirmDialog
            v-model:show="confirmShow"
            :title="confirmTitle"
            :message="confirmMessage"
            :confirm-label="confirmOkLabel || t('common.ok')"
            :cancel-label="confirmCancelLabel || t('common.cancel')"
            :confirm-variant="confirmVariant"
            @confirm="confirmOnOk"
            @cancel="confirmOnCancel"
        />
    </div>
</template>
