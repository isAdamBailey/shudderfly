import UserTagList from "@/Components/UserTagList.vue";
import Show from "@/Pages/Page/Show.vue";
import { mount } from "@vue/test-utils";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { nextTick } from "vue";

const mockUsePrefetchAiVoice = vi.fn();
vi.mock("@/composables/aiVoice", () => ({
    usePrefetchAiVoice: (...args) => mockUsePrefetchAiVoice(...args),
}));

// Mock route function
global.route = vi.fn((name, params) => {
    if (name === "pages.share" && params != null) {
        return `/pages/${params}/share`;
    }
    if (name === "games.share-score" && params != null) {
        return `/games/${params}/share-score`;
    }
    if (name === "pages.show" && params?.page != null) {
        return `/pages/${params.page}`;
    }
    if (name === "games.index" && params) {
        return `/games?${new URLSearchParams(params)}`;
    }
    return `/${name}`;
});

// Mock composables
vi.mock("@/composables/permissions", () => {
    const { ref } = require("vue");
    return {
        usePermissions: () => ({
            canEditPages: ref(true),
            canEditProfile: ref(false),
            canAdmin: ref(false),
            canSuperAdmin: ref(false),
        }),
    };
});

vi.mock("@/composables/useSpeechSynthesis", () => ({
    useSpeechSynthesis: () => ({
        speak: vi.fn((phrase, onComplete) => {
            onComplete?.();
        }),
        speaking: false,
    }),
}));

vi.mock("@/composables/useFlashMessage", () => ({
    useFlashMessage: () => ({
        flashMessage: { value: null },
        setFlashMessage: vi.fn(),
        clearFlashMessage: vi.fn(),
    }),
}));

vi.mock("@/composables/useConfirmDialog", () => {
    const { ref } = require("vue");
    return {
        useConfirmDialog: () => ({
            show: ref(false),
            message: ref(""),
            title: ref(""),
            confirmLabel: ref(""),
            cancelLabel: ref(""),
            confirmVariant: ref("primary"),
            ask: () => Promise.resolve(true),
            onConfirmed: () => {},
            onCancelled: () => {},
        }),
    };
});

vi.mock("@/dateHelpers", () => ({
    useDate: () => ({
        short: vi.fn(() => "Jan 1, 2023"),
    }),
}));

vi.mock("@/mediaHelpers", () => ({
    useMedia: () => ({
        isVideo: vi.fn(() => false),
    }),
}));

vi.mock("@/composables/useTranslations", () => ({
    useTranslations: () => ({
        t: (key) => {
            const translations = {
                share_to_timeline: "Share to Timeline",
                already_shared_today: "Already shared today",
                "page.speak_share_action": "Hear share action",
                "page.speak_share_action_aria": "Hear share aria",
                "page.share_icon_title": "Share",
                "page.share_aria": "Share to chat",
                "page.share_confirm_speak":
                    "Are you sure you want to share this page:",
                "page.share_confirm_speak_tagged":
                    "Are you sure you want to share this page with :username:",
                "page.share_confirm_dialog":
                    "Are you sure you want to share this page?",
                "page.share_confirm_dialog_tagged":
                    "Are you sure you want to share this page with :username?",
                "common.ok": "OK",
                "common.cancel": "Cancel",
            };
            return translations[key] || key;
        },
        translations: {
            value: {
                share_to_timeline: "Share to Timeline",
                already_shared_today: "Already shared today",
            },
        },
    }),
}));

// Mock child components
vi.mock("@/Components/Button.vue", () => ({
    default: { name: "Button", template: "<button><slot /></button>" },
}));

vi.mock("@/Components/LazyLoader.vue", () => ({
    default: {
        name: "LazyLoader",
        template: '<div class="lazy-loader" />',
        props: [
            "src",
            "poster",
            "alt",
            "book-id",
            "page-id",
            "object-fit",
            "bookId",
            "pageId",
            "objectFit",
        ],
    },
}));

vi.mock("@/Components/VideoWrapper.vue", () => ({
    default: {
        name: "VideoWrapper",
        template: '<div class="video-wrapper" />',
        props: ["url", "title"],
    },
}));

vi.mock("@/Components/AddToCollageButton.vue", () => ({
    default: {
        name: "AddToCollageButton",
        template: '<div class="add-to-collage-button" />',
        props: ["page-id", "collages"],
    },
}));

vi.mock("@/Pages/Page/EditPageForm.vue", () => ({
    default: {
        name: "EditPageForm",
        template: '<form class="edit-page-form" />',
        props: ["page", "book", "books"],
    },
}));

vi.mock("@/Layouts/AuthenticatedLayout.vue", () => ({
    default: {
        name: "BreezeAuthenticatedLayout",
        template: '<div class="authenticated-layout"><slot /></div>',
    },
}));

// Shared so a test can flip a setting that usePage() reads.
const mockSettings = vi.hoisted(() => ({
    messaging_enabled: "1",
    unblock_requests_enabled: "1",
}));

vi.mock("@inertiajs/vue3", () => {
    const mockRouter = {
        post: vi.fn(),
        get: vi.fn(),
        patch: vi.fn(),
    };
    return {
        router: mockRouter,
        usePage: () => ({
            props: {
                flash: {},
                auth: {
                    user: { permissions_list: [] },
                },
                search: null,
                users: [],
                settings: mockSettings,
            },
        }),
        Head: { name: "Head", template: "<div />" },
        Link: {
            name: "Link",
            template: "<a><slot /></a>",
            props: [
                "href",
                "as",
                "prefetch",
                "class",
                "disabled",
                "aria-label",
            ],
        },
    };
});

// In :menu-item mode ShareToChatButton renders a plain <button role="menuitem">
// rather than the (mocked) Button component.
const findShareTrigger = (share) => share.find('button[role="menuitem"]');

describe("Page/Show.vue", () => {
    let wrapper;
    const page = {
        id: 1,
        title: "Test Page",
        content: "Test content",
        media_path: "/path/to/media.mp4",
        media_kind: "video",
        youtube_link: "https://youtube.com/watch?v=test",
        created_at: "2023-01-01T00:00:00.000000Z",
        updated_at: "2023-01-01T00:00:00.000000Z",
        read_count: 10,
        book: {
            id: 1,
            title: "Test Book",
        },
    };
    const previousPage = { id: 0, title: "Previous Page" };
    const nextPage = { id: 2, title: "Next Page" };
    const books = [];
    const collages = [];
    const users = [];

    const mountShow = (pageOverrides = {}) =>
        mount(Show, {
            props: {
                page: { ...page, ...pageOverrides },
                previousPage,
                nextPage,
                books,
                collages,
                users,
            },
            global: {
                stubs: {
                    Teleport: { template: "<div><slot /></div>" },
                },
                mocks: {
                    $page: {
                        props: {
                            auth: { user: { permissions_list: [] } },
                            search: null,
                            settings: {
                                messaging_enabled: "1",
                            },
                        },
                    },
                },
            },
        });

    beforeEach(() => {
        localStorage.clear();
        if (wrapper) {
            wrapper.unmount();
        }
        wrapper = mountShow();
    });

    // The server warms a page's clip when the page is saved
    // (AiVoiceWarmingObserver), so the browser doesn't ask for it.
    it("doesn't prefetch the AI voice clip for the page", () => {
        mockUsePrefetchAiVoice.mockClear();

        mountShow({ content: "<p>Hello <b>there</b></p>" });

        expect(mockUsePrefetchAiVoice).not.toHaveBeenCalled();
    });

    it("renders the page content", () => {
        expect(wrapper.text()).toContain("Test content");
    });

    it("renders LazyLoader when media_path is present", () => {
        const lazyLoaders = wrapper.findAllComponents({ name: "LazyLoader" });
        // Find the LazyLoader with page-id prop (the page's media)
        // Vue converts kebab-case to camelCase, so check both
        const pageLazyLoader = lazyLoaders.find(
            (loader) =>
                loader.props("page-id") === page.id ||
                loader.props("pageId") === page.id
        );
        expect(pageLazyLoader).toBeDefined();
    });

    it("passes media_path to LazyLoader", () => {
        const lazyLoaders = wrapper.findAllComponents({ name: "LazyLoader" });
        // Find the LazyLoader with page-id prop (the page's media, not the book cover)
        // Vue converts kebab-case to camelCase, so check both
        const pageLazyLoader = lazyLoaders.find(
            (loader) =>
                loader.props("page-id") === page.id ||
                loader.props("pageId") === page.id
        );
        expect(pageLazyLoader).toBeDefined();
        expect(pageLazyLoader.props("src")).toBe("/path/to/media.mp4");
    });

    it("renders edit page form when showPageSettings is true", async () => {
        wrapper.vm.showPageSettings = true;
        await wrapper.vm.$nextTick();

        expect(wrapper.findComponent({ name: "EditPageForm" }).exists()).toBe(
            true
        );
    });

    it("toggles edit page form visibility", async () => {
        expect(wrapper.vm.showPageSettings).toBe(false);

        // Simulate clicking edit button
        wrapper.vm.showPageSettings = true;
        await wrapper.vm.$nextTick();
        expect(wrapper.vm.showPageSettings).toBe(true);

        // Simulate closing form
        wrapper.vm.showPageSettings = false;
        await wrapper.vm.$nextTick();
        expect(wrapper.vm.showPageSettings).toBe(false);
    });

    it("passes page prop to EditPageForm", async () => {
        wrapper.vm.showPageSettings = true;
        await wrapper.vm.$nextTick();

        const editForm = wrapper.findComponent({ name: "EditPageForm" });
        expect(editForm.props("page")).toEqual(page);
        expect(editForm.props("book")).toEqual(page.book);
        expect(editForm.props("books")).toEqual(books);
    });

    it("handles page without media", () => {
        const pageWithoutMedia = { ...page, media_path: null };
        wrapper.unmount();
        wrapper = mount(Show, {
            props: {
                page: pageWithoutMedia,
                previousPage,
                nextPage,
                books,
                collages,
            },
            global: {
                stubs: {
                    Teleport: { template: "<div><slot /></div>" },
                },
                mocks: {
                    $page: {
                        props: {
                            auth: { user: { permissions_list: [] } },
                            search: null,
                            settings: {
                                messaging_enabled: "1",
                            },
                        },
                    },
                },
            },
        });

        // Check that there's no LazyLoader with page-id prop (the page's media)
        const lazyLoaders = wrapper.findAllComponents({ name: "LazyLoader" });
        const pageLazyLoader = lazyLoaders.find(
            (loader) => loader.props("page-id") === pageWithoutMedia.id
        );
        expect(pageLazyLoader).toBeUndefined();
        expect(
            wrapper.findComponent({ name: "ShareToChatButton" }).exists()
        ).toBe(false);
    });

    describe("Floating action menu", () => {
        const findMenuItem = (text) =>
            wrapper
                .findAllComponents({ name: "ActionMenuItem" })
                .find((item) => item.text().includes(text));

        it("renders the block item and blocks the page when clicked", async () => {
            const blockItem = findMenuItem("page.block_menu_label");
            expect(blockItem).toBeDefined();

            await blockItem.trigger("click");
            await nextTick();
            await nextTick();

            const { router } = await import("@inertiajs/vue3");
            expect(router.patch).toHaveBeenCalledWith(
                "/pages.block",
                {},
                expect.any(Object)
            );
        });

        it("hides the block item when blocking is switched off", async () => {
            mockSettings.unblock_requests_enabled = "0";
            try {
                wrapper.unmount();
                wrapper = mountShow();
                await nextTick();
                expect(findMenuItem("page.block_menu_label")).toBeUndefined();
            } finally {
                mockSettings.unblock_requests_enabled = "1";
            }
        });

        it("renders the edit item when the user can edit pages", () => {
            expect(findMenuItem("page.edit_menu_label")).toBeDefined();
        });

        it("swaps the edit item for a close item while page settings are open", async () => {
            wrapper.vm.showPageSettings = true;
            await nextTick();

            expect(findMenuItem("page.edit_menu_label")).toBeUndefined();
            expect(
                findMenuItem("page.close_settings_menu_label")
            ).toBeDefined();
        });
    });

    describe("Share to chat", () => {
        // Opens the share flyout from the menu row and picks "share without tag".
        const shareWithoutTag = async () => {
            const share = wrapper.findComponent({ name: "ShareToChatButton" });
            const shareButton = findShareTrigger(share);
            expect(shareButton.exists()).toBe(true);
            await shareButton.trigger("click");
            await nextTick();

            const userTagList = share.findComponent(UserTagList);
            expect(userTagList.exists()).toBe(true);
            userTagList.vm.$emit("select-none");
            await nextTick();
        };

        it("renders ShareToChatButton for shareable page", () => {
            const share = wrapper.findComponent({ name: "ShareToChatButton" });
            expect(share.exists()).toBe(true);
            expect(share.props("kind")).toBe("page");
            expect(share.props("pageId")).toBe(page.id);
        });

        it("disables share button when page was already shared today", async () => {
            const today = new Date().toISOString().split("T")[0];
            const key = `page_share_${page.id}_${today}`;
            localStorage.setItem(key, Date.now().toString());

            wrapper.unmount();
            wrapper = mount(Show, {
                props: {
                    page,
                    previousPage,
                    nextPage,
                    books,
                    collages,
                    users,
                },
                global: {
                    stubs: {
                        Teleport: { template: "<div><slot /></div>" },
                    },
                    mocks: {
                        $page: {
                            props: {
                                auth: { user: { permissions_list: [] } },
                                search: null,
                                settings: { messaging_enabled: "1" },
                            },
                        },
                    },
                },
            });

            await nextTick();

            const share = wrapper.findComponent({ name: "ShareToChatButton" });
            const shareButton = findShareTrigger(share);
            expect(shareButton.exists()).toBe(true);
            expect(shareButton.attributes("disabled")).toBeDefined();
        });

        it("posts to pages.share when share without tag is selected", async () => {
            await shareWithoutTag();

            const { router } = await import("@inertiajs/vue3");
            expect(router.post).toHaveBeenCalledWith(
                expect.stringContaining("/pages/1/share"),
                {
                    tagged_user_ids: [],
                },
                expect.any(Object)
            );
        });

        it("updates localStorage after successful share", async () => {
            const { router } = await import("@inertiajs/vue3");
            router.post.mockImplementation((url, data, options) => {
                if (options.onSuccess) {
                    options.onSuccess();
                }
            });

            await shareWithoutTag();

            const today = new Date().toISOString().split("T")[0];
            const key = `page_share_${page.id}_${today}`;
            expect(localStorage.getItem(key)).not.toBeNull();
        });

        it("shows loading state while sharing", async () => {
            const { router } = await import("@inertiajs/vue3");
            let resolveShare;
            const sharePromise = new Promise((resolve) => {
                resolveShare = resolve;
            });
            router.post.mockReturnValue(sharePromise);

            await shareWithoutTag();

            expect(router.post).toHaveBeenCalled();

            resolveShare();
            await nextTick();
        });

        it("handles share error gracefully", async () => {
            const { router } = await import("@inertiajs/vue3");
            router.post.mockImplementation((url, data, options) => {
                if (options.onError) {
                    options.onError();
                }
            });

            await shareWithoutTag();

            expect(router.post).toHaveBeenCalled();
        });
    });

    it("shows movie cast link when category is movies", async () => {
        wrapper.unmount();
        wrapper = mount(Show, {
            props: {
                page: {
                    ...page,
                    book: {
                        id: 1,
                        title: "Toy Story",
                        slug: "toy-story",
                        category: { name: "movies" },
                    },
                },
                previousPage,
                nextPage,
                books,
                collages,
                users,
            },
            global: {
                stubs: {
                    Teleport: { template: "<div><slot /></div>" },
                },
                mocks: {
                    $page: {
                        props: {
                            auth: { user: { permissions_list: [] } },
                            search: null,
                            settings: {
                                messaging_enabled: "1",
                            },
                        },
                    },
                },
            },
        });

        const movieLink = wrapper
            .findAllComponents({ name: "Link" })
            .find((item) => item.props("href")?.includes("title="));

        expect(movieLink).toBeDefined();
        expect(movieLink.props("href")).toBe("/games?title=Toy+Story");
    });

    it("does not show movie cast link for non-movies categories", () => {
        const movieLinks = wrapper
            .findAllComponents({ name: "Link" })
            .filter((item) => item.props("href")?.includes("title="));

        expect(movieLinks).toHaveLength(0);
    });
});
