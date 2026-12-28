<script setup>
import ApplicationLogo from "@/Components/ApplicationLogo.vue";
import Avatar from "@/Components/Avatar.vue";
import CockroachCrawl from "@/Components/CockroachCrawl.vue";
import Dropdown from "@/Components/Dropdown.vue";
import EmojiRiseOverlay from "@/Components/EmojiRiseOverlay.vue";
import FireworksAnimation from "@/Components/FireworksAnimation.vue";
import NotificationList from "@/Components/NotificationList.vue";
import HeaderSearchButton from "@/Layouts/Nav/HeaderSearchButton.vue";
import HeaderSearchPanel from "@/Layouts/Nav/HeaderSearchPanel.vue";
import NavMenuItem from "@/Layouts/Nav/NavMenuItem.vue";
import NavPill from "@/Layouts/Nav/NavPill.vue";
import NavTab from "@/Layouts/Nav/NavTab.vue";
import { usePermissions } from "@/composables/permissions";
import { useOnline } from "@/composables/useOnline";
import { useSiteSetting } from "@/composables/useSiteSetting";
import { useTranslations } from "@/composables/useTranslations";
import { useUnreadNotifications } from "@/composables/useUnreadNotifications";
import OnlineList from "@/Layouts/Nav/OnlineList.vue";
import ThemeToggle from "@/Layouts/Nav/ThemeToggle.vue";
import { Link } from "@inertiajs/vue3";
import { computed, nextTick, ref } from "vue";

const { canEditPages, canEditProfile } = usePermissions();
const { t } = useTranslations();
const isDesktopProfileOpen = ref(false);
const isNotificationsOpen = ref(false);
const { unreadCount, isNewNotification } = useUnreadNotifications();
const primaryNavRef = ref(null);
const { enabled: onlineEnabled, others: othersOnline } = useOnline();
const isOnlineOpen = ref(false);
// Below the nav under the header, for the bell's list and who's online.
const dropdownOffset = ref(8);

const measureDropdownOffset = async () => {
    await nextTick();
    dropdownOffset.value =
        Math.ceil(primaryNavRef.value?.getBoundingClientRect().height ?? 0) + 8;
};

const onNotificationsOpenChange = (open) => {
    isNotificationsOpen.value = open;
    if (open) measureDropdownOffset();
};

const onOnlineOpenChange = (open) => {
    isOnlineOpen.value = open;
    if (open) measureDropdownOffset();
};

const isLogoSpinning = ref(false);
const spinLogo = () => {
    isLogoSpinning.value = false;
    requestAnimationFrame(() => {
        isLogoSpinning.value = true;
    });
};

// The logo is the way back to Books (there is no Books pill), so it shows
// where you are the way the pills do.
const isHome = computed(() => route().current("books.*"));

const messagingEnabled = useSiteSetting("messaging_enabled");

const topNavItems = computed(() => {
    const items = [
        {
            label: "ALL",
            href: route("pictures.index"),
            active: route().current("pictures.*"),
            icon: "ri-image-2-line",
        },
        {
            label: "Collages",
            href: route("collages.index"),
            active: route().current("collages.*"),
            icon: "ri-layout-masonry-line",
        },
        {
            label: "Games",
            href: route("games.index"),
            active: route().current("games.*"),
            icon: "ri-gamepad-line",
        },
    ];

    if (messagingEnabled.value) {
        items.push({
            label: "Chat",
            href: route("messages.index"),
            active: route().current("messages.*"),
            icon: "ri-chat-3-line",
        });
    }

    return items;
});
</script>

<template>
    <nav
        class="sticky top-0 z-50 bg-rainbow border-b border-gray-100 dark:border-gray-700"
        :class="{ fireworks: $page.props.theme === 'fireworks' }"
    >
        <CockroachCrawl area="header" />
        <EmojiRiseOverlay />

        <FireworksAnimation>
            <div class="px-2 sm:px-6 lg:px-8">
                <div
                    class="grid h-16 grid-cols-[1fr_auto_1fr] items-center gap-1 sm:grid-cols-3"
                >
                    <div class="flex min-w-0 items-center justify-start gap-1">
                        <Link
                            :href="route('books.index')"
                            class="shrink-0 flex items-center max-w-11 rounded-full p-0.5 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 sm:max-w-[3.75rem]"
                            :class="
                                isHome ? 'bg-white/25' : 'hover:bg-white/10'
                            "
                            :aria-label="t('common.home')"
                            :aria-current="
                                route().current('books.index')
                                    ? 'page'
                                    : undefined
                            "
                            @click="spinLogo"
                        >
                            <ApplicationLogo
                                class="h-10 sm:h-14"
                                :class="{
                                    'animate-playful-spin': isLogoSpinning,
                                }"
                                @animationend="isLogoSpinning = false"
                            />
                        </Link>
                        <HeaderSearchButton variant="icon" class="sm:hidden" />
                    </div>

                    <div class="flex items-center justify-center">
                        <ThemeToggle />
                    </div>

                    <div class="flex items-center justify-end gap-0.5 sm:gap-2">
                        <div v-if="onlineEnabled" class="relative">
                            <Dropdown
                                align="right"
                                width="notifications"
                                :offset="dropdownOffset"
                                connected
                                viewport-bound
                                :content-classes="[
                                    'bg-white dark:bg-gray-900 border border-indigo-300 dark:border-amber-400/60 shadow-2xl',
                                ]"
                                @open-change="onOnlineOpenChange"
                            >
                                <template #trigger>
                                    <button
                                        type="button"
                                        class="relative inline-flex min-h-14 min-w-11 items-center justify-center rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 transition-opacity hover:opacity-80 sm:min-h-12 sm:min-w-12"
                                        :aria-expanded="isOnlineOpen"
                                        :aria-label="
                                            t('online.aria', {
                                                count: othersOnline.length,
                                            })
                                        "
                                    >
                                        <i
                                            class="ri-group-fill text-2xl text-white"
                                            aria-hidden="true"
                                        ></i>
                                        <span
                                            v-if="othersOnline.length"
                                            class="absolute right-0 top-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-green-700 px-1 text-xs font-bold text-white"
                                            aria-hidden="true"
                                            >{{ othersOnline.length }}</span
                                        >
                                    </button>
                                </template>

                                <template #content="{ close }">
                                    <OnlineList
                                        :open="isOnlineOpen"
                                        @close="close"
                                    />
                                </template>
                            </Dropdown>
                        </div>

                        <div v-if="messagingEnabled" class="relative">
                            <Dropdown
                                align="right"
                                width="notifications"
                                :offset="dropdownOffset"
                                connected
                                viewport-bound
                                :content-classes="[
                                    'bg-white dark:bg-gray-900 border border-indigo-300 dark:border-amber-400/60 shadow-2xl',
                                ]"
                                @open-change="onNotificationsOpenChange"
                            >
                                <template #trigger>
                                    <button
                                        type="button"
                                        class="relative inline-flex min-h-14 min-w-11 items-center justify-center rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 transition-opacity hover:opacity-80 sm:min-h-12 sm:min-w-12"
                                    >
                                        <i
                                            class="ri-notification-fill text-2xl text-white"
                                        ></i>
                                        <span
                                            v-if="unreadCount > 0"
                                            class="absolute top-0 right-0 flex h-3 w-3"
                                            title="You have unread notifications"
                                        >
                                            <span
                                                v-if="isNewNotification"
                                                class="absolute inline-flex h-full w-full animate-ping rounded-full bg-red-400 opacity-75"
                                            ></span>
                                            <span
                                                class="relative inline-flex h-3 w-3 rounded-full bg-red-600 border-2 border-white dark:border-gray-800"
                                            ></span>
                                        </span>
                                    </button>
                                </template>

                                <template #content>
                                    <NotificationList
                                        :open="isNotificationsOpen"
                                    />
                                </template>
                            </Dropdown>
                        </div>

                        <div class="relative">
                            <Dropdown
                                align="right"
                                width="56"
                                :content-classes="[
                                    'p-2 bg-white dark:bg-gray-900',
                                ]"
                                connected
                                @open-change="isDesktopProfileOpen = $event"
                            >
                                <template #trigger>
                                    <button
                                        type="button"
                                        class="relative inline-flex min-h-14 min-w-11 items-center justify-center gap-1 rounded-xl border border-transparent bg-transparent px-2 py-2 text-white transition focus:outline-none focus-visible:ring-2 focus-visible:ring-theme-primary sm:min-h-12 sm:min-w-0 sm:justify-start sm:px-2 sm:py-1"
                                        :class="
                                            isDesktopProfileOpen
                                                ? 'border-theme-primary text-theme-primary'
                                                : 'text-white hover:text-white'
                                        "
                                        aria-label="Account menu"
                                    >
                                        <Avatar
                                            :user="$page.props.auth.user"
                                            size="sm"
                                        />
                                        <i
                                            class="hidden sm:inline ri-arrow-down-s-line text-lg"
                                            aria-hidden="true"
                                        ></i>
                                    </button>
                                </template>

                                <template #content>
                                    <div class="space-y-2">
                                        <NavMenuItem
                                            :href="route('dashboard')"
                                            :label="t('dashboard.my_dashboard')"
                                            icon="ri-dashboard-line"
                                            :active="
                                                route().current('dashboard')
                                            "
                                        />
                                        <NavMenuItem
                                            :href="route('profile.edit')"
                                            label="Account"
                                            icon="ri-user-settings-line"
                                            :active="
                                                route().current('profile.*')
                                            "
                                        />
                                    </div>
                                    <div v-if="canEditProfile" class="mt-2">
                                        <NavMenuItem
                                            :href="route('logout')"
                                            label="Log Out"
                                            icon="ri-logout-box-line"
                                            method="post"
                                            as="button"
                                            :use-active-style="false"
                                        />
                                    </div>
                                </template>
                            </Dropdown>
                        </div>
                    </div>
                </div>
            </div>
        </FireworksAnimation>
    </nav>

    <nav
        aria-label="Primary"
        class="sticky top-16 z-40 hidden border-b border-white/10 bg-black/10 backdrop-blur-sm dark:bg-black/20 sm:flex"
        ref="primaryNavRef"
    >
        <div
            class="flex w-full min-w-0 items-center gap-2 pr-2 sm:pr-6 lg:pr-8"
        >
            <div
                class="horizontal-scroll-strip flex min-w-0 flex-1 flex-nowrap items-center gap-1 overflow-x-auto overscroll-x-contain py-1.5 pl-2 sm:pl-6 lg:pl-8"
            >
                <NavPill
                    v-for="item in topNavItems"
                    :key="`pill-${item.label}`"
                    v-bind="item"
                />
            </div>
            <HeaderSearchButton class="border-l border-white/10 pl-2" />
        </div>
    </nav>

    <HeaderSearchPanel />

    <nav
        aria-label="Primary"
        class="fixed inset-x-0 bottom-0 z-40 flex justify-center border-t border-white/10 bg-gray-900/80 backdrop-blur-md pb-[env(safe-area-inset-bottom)] sm:hidden"
    >
        <div
            class="flex w-full snap-x snap-mandatory gap-1 overflow-x-auto px-1 py-1"
        >
            <NavTab
                v-for="item in topNavItems"
                :key="`tab-${item.label}`"
                v-bind="item"
            />
        </div>
    </nav>
</template>
