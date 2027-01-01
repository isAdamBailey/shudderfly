import WaveOverlay from "@/Components/WaveOverlay.vue";
import OnlineList from "@/Layouts/Nav/OnlineList.vue";
import { speakPhrase } from "@/composables/speechPlayback";
import {
    COME_BACK_MS,
    LINGER_MS,
    PLACES_KEPT_MS,
    WAVE_EVERY_MS,
    WAVE_SHOWN_MS,
    WAVE_WAITS_MS,
    useOnline,
} from "@/composables/useOnline";
import { setDocumentVisibility } from "@/vitest.setup";
import { trackMicrophone } from "@/utils/microphone";
import { router } from "@inertiajs/vue3";
import { mount } from "@vue/test-utils";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { nextTick, reactive } from "vue";

const mockPage = { props: reactive({}) };

vi.mock("@inertiajs/vue3", () => ({
    usePage: () => mockPage,
    router: { visit: vi.fn() },
}));
vi.mock("@/composables/speechPlayback", () => ({ speakPhrase: vi.fn() }));

const ME = { id: 1, name: "Me", avatar: null };
const MOM = { id: 2, name: "Mom", avatar: null };
const DAD = { id: 3, name: "Dad", avatar: null };

let presence;
let hearWave;
let wrappers;

function use(component) {
    const state = {};
    const wrapper = mount(
        component ?? {
            template: "<div />",
            setup: () => void Object.assign(state, useOnline()),
        },
        { global: { stubs: { teleport: true, Avatar: true } } }
    );
    wrappers.push(wrapper);
    return { wrapper, state };
}

const names = (state) => state.others.value.map((p) => p.name);
let waveCount = 0;
const waveFrom = (from) => hearWave({ id: `wave-${++waveCount}`, from });

beforeEach(() => {
    vi.useFakeTimers();
    vi.clearAllMocks();
    wrappers = [];
    presence = {};
    mockPage.props.auth = { user: ME };
    mockPage.props.settings = { world_together_enabled: "1" };
    mockPage.props.translations = {
        "waves.waving": ":name is waving at you!",
        "waves.waved_back": ":name waved back!",
    };
    const channel = {};
    for (const event of ["here", "joining", "leaving", "error"]) {
        channel[event] = (fn) => {
            presence[event] = fn;
            return channel;
        };
    }
    channel.whisper = vi.fn();
    channel.listenForWhisper = (event, fn) => {
        presence[event] = fn;
        return channel;
    };
    presence.whisper = channel.whisper;
    window.Echo = {
        join: vi.fn(() => channel),
        private: vi.fn(() => ({
            listen(_, fn) {
                hearWave = fn;
                return this;
            },
            error: (fn) => (presence.wavesError = fn),
        })),
        leave: vi.fn(),
    };
    window.axios = { post: vi.fn(() => Promise.resolve()) };
    global.route = (name, params) =>
        `${name}/${
            typeof params === "object" ? JSON.stringify(params) : params
        }`;
});

afterEach(() => {
    setDocumentVisibility("visible");
    wrappers.forEach((w) => w.unmount());
    vi.runAllTimers();
    vi.useRealTimers();
    delete window.Echo;
});

describe("who's online", () => {
    it("lists everyone else by name as they come and go", () => {
        const { state } = use();
        presence.here([ME, MOM]);
        presence.joining(DAD);
        expect(names(state)).toEqual(["Dad", "Mom"]);
        presence.leaving(MOM);
        expect(names(state)).toEqual(["Dad"]);
    });

    it("stays joined while one page's layout gives way to the next", () => {
        use().wrapper.unmount();
        vi.advanceTimersByTime(LINGER_MS - 1);
        use();
        vi.advanceTimersByTime(LINGER_MS * 2);

        expect(window.Echo.join).toHaveBeenCalledTimes(1);
        expect(window.Echo.leave).not.toHaveBeenCalled();
    });

    it("leaves once no page wants it", () => {
        use().wrapper.unmount();
        vi.advanceTimersByTime(LINGER_MS);
        expect(window.Echo.leave).toHaveBeenCalledWith("online");
        expect(window.Echo.leave).toHaveBeenCalledWith("waves.1");
    });

    it("never joins with the setting off, and leaves when it goes off", async () => {
        mockPage.props.settings = { world_together_enabled: "0" };
        const { state } = use();
        expect(window.Echo.join).not.toHaveBeenCalled();

        mockPage.props.settings = { world_together_enabled: "1" };
        await nextTick();
        presence.here([ME, MOM]);
        expect(names(state)).toEqual(["Mom"]);

        mockPage.props.settings = { world_together_enabled: "0" };
        await nextTick();
        expect(names(state)).toEqual([]);
        expect(window.Echo.leave).toHaveBeenCalledWith("online");
    });

    it("leaves on logging out", async () => {
        use();
        mockPage.props.auth = { user: null };
        await nextTick();
        expect(window.Echo.leave).toHaveBeenCalledWith("waves.1");
    });
});

describe("a channel that refused us", () => {
    it.each(["error", "wavesError"])(
        "is tried again on the next page (%s)",
        (error) => {
            use();
            presence[error]();
            expect(window.Echo.join).toHaveBeenCalledTimes(1);
            use();
            expect(window.Echo.join).toHaveBeenCalledTimes(2);
            use();
            expect(window.Echo.join).toHaveBeenCalledTimes(2);
        }
    );

    it("is tried again on coming back to the tab, keeping a wave on screen", () => {
        const { state } = use();
        waveFrom(MOM);
        presence.error();
        setDocumentVisibility("hidden");
        expect(window.Echo.join).toHaveBeenCalledTimes(1);
        setDocumentVisibility("visible");
        expect(window.Echo.join).toHaveBeenCalledTimes(2);
        expect(state.wave.value.from.name).toBe("Mom");
    });

    it("is joined late when Echo came after we stopped waiting", () => {
        const echo = window.Echo;
        delete window.Echo;
        use();
        vi.advanceTimersByTime(60000);
        window.Echo = echo;
        use();
        expect(echo.join).toHaveBeenCalledTimes(1);
    });
});

describe("where people are in the Games World", () => {
    const tellings = () =>
        presence.whisper.mock.calls
            .filter(([event]) => event === "place")
            .map(([, data]) => data.scene);
    const sceneOf = (state, id = 2) =>
        state.others.value.find((p) => p.id === id).scene;
    const from = (id) => ({ user_id: id });

    it("tells everyone the scene you're in, each new one, and that you left", () => {
        const { state } = use();
        presence.here([ME, MOM]);
        state.setPlace("road");
        state.setPlace("road");
        state.setPlace("house.hall");
        state.setPlace(null);
        expect(tellings()).toEqual(["road", "house.hall", null]);
    });

    it("says nothing alone or outside the world, and answers whoever asks", () => {
        const { state } = use();
        presence.here([ME]);
        expect(presence.whisper).not.toHaveBeenCalled();
        presence.joining(DAD);
        presence.where();
        presence.leaving(DAD);
        state.setPlace("road");
        expect(tellings()).toEqual([]);
        presence.joining(MOM);
        presence.where();
        expect(tellings()).toEqual(["road"]);
    });

    it("answers from a hidden tab too", () => {
        const { state } = use();
        presence.here([ME, MOM]);
        setDocumentVisibility("hidden");
        state.setPlace("road");
        presence.where();
        expect(tellings()).toEqual(["road", "road"]);
    });

    it("asks where everyone is on joining", () => {
        use();
        presence.here([ME, MOM]);
        expect(presence.whisper.mock.calls).toEqual([["where", {}]]);
    });

    it("says again on joining again that you left the world, once", () => {
        const { state } = use();
        presence.here([ME, MOM]);
        state.setPlace("road");
        state.setPlace(null);
        presence.here([ME, MOM]);
        presence.here([ME, MOM]);
        expect(tellings()).toEqual(["road", null, null]);
    });

    it("says a closing tab has left the world, and is back if it is", () => {
        const { state } = use();
        presence.here([ME, MOM]);
        window.dispatchEvent(new Event("pagehide"));
        expect(tellings()).toEqual([]);
        state.setPlace("road");
        window.dispatchEvent(new Event("pagehide"));
        window.dispatchEvent(
            Object.assign(new Event("pageshow"), { persisted: true })
        );
        expect(tellings()).toEqual(["road", null, "road"]);
    });

    it("keeps each person's scene until they leave it, or go", () => {
        const { state } = use();
        presence.here([ME, MOM]);
        expect(sceneOf(state)).toBeNull();
        presence.place({ scene: "road" }, from("2"));
        presence.place({ scene: ["house.hall"] }, from(2));
        presence.place(null, from(2));
        presence.place({}, from(2));
        presence.place({ scene: "<b>" }, from(2));
        presence.place({ scene: "house.hall", tab: {} }, from(2));
        expect(sceneOf(state)).toBe("road");
        presence.place({ scene: null }, from(2));
        expect(sceneOf(state)).toBeNull();

        presence.place({ scene: "road" }, from(2));
        presence.leaving(MOM);
        presence.joining(MOM);
        expect(sceneOf(state)).toBeNull();
    });

    it("keeps someone in the world while any tab of theirs is", () => {
        const { state } = use();
        presence.here([ME, MOM]);
        presence.place({ scene: "road", tab: "a" }, from(2));
        presence.place({ scene: "house.hall", tab: "b" }, from(2));
        expect(sceneOf(state)).toBe("house.hall");
        presence.place({ scene: null, tab: "b" }, from(2));
        expect(sceneOf(state)).toBe("road");
        presence.place({ scene: null, tab: "a" }, from(2));
        expect(sceneOf(state)).toBeNull();
    });

    it("forgets, a moment after joining again, whoever left meanwhile", () => {
        const { state } = use();
        presence.here([ME, MOM, DAD]);
        presence.place({ scene: "road" }, from(2));
        presence.place({ scene: "road" }, from(3));

        presence.here([ME, MOM, DAD]);
        expect(sceneOf(state)).toBe("road");
        presence.place({ scene: "road" }, from(3));
        vi.advanceTimersByTime(PLACES_KEPT_MS);
        expect(sceneOf(state)).toBeNull();
        expect(sceneOf(state, 3)).toBe("road");
    });

    it("joins someone where they are, from any page", async () => {
        const { wrapper } = use(OnlineList);
        presence.here([ME, MOM, DAD]);
        presence.place({ scene: "house.hall" }, { user_id: 2 });
        await nextTick();

        const joins = wrapper.findAll('[data-test="join"]');
        expect(joins).toHaveLength(1);
        await joins[0].trigger("click");
        expect(router.visit).toHaveBeenCalledWith(
            'games.index/{"scene":"house.hall","with":2}'
        );
        expect(wrapper.emitted("close")).toHaveLength(1);
    });
});

describe("a new avatar", () => {
    const pick = async (avatar) => {
        mockPage.props.auth = { user: { ...ME, avatar } };
        await nextTick();
    };
    const avatarOf = (state, id = 2) =>
        state.others.value.find((p) => p.id === id)?.avatar;

    it("joins again with yours, saying so first, and keeps the rest", async () => {
        const { state } = use();
        presence.here([ME, MOM]);
        presence.place({ scene: "road" }, { user_id: 2 });
        state.setPlace("house.hall");
        waveFrom(MOM);
        presence.whisper.mockClear();

        await pick("guster");

        expect(presence.whisper.mock.calls).toEqual([
            ["avatar", { avatar: "guster" }],
        ]);
        expect(window.Echo.leave.mock.calls).toEqual([["online"]]);
        expect(window.Echo.join).toHaveBeenCalledTimes(2);
        expect(window.Echo.private).toHaveBeenCalledTimes(1);
        expect(presence.whisper.mock.invocationCallOrder[0]).toBeLessThan(
            window.Echo.leave.mock.invocationCallOrder[0]
        );
        expect(state.ready.value).toBe(true);
        expect(state.others.value[0].scene).toBe("road");
        expect(state.wave.value.from.name).toBe("Mom");

        // Back in: where you are is said again.
        presence.here([{ ...ME, avatar: "guster" }, MOM]);
        expect(presence.whisper).toHaveBeenCalledWith(
            "place",
            expect.objectContaining({ scene: "house.hall" })
        );
    });

    it("doesn't join again for anything else about you", async () => {
        use();
        presence.here([ME, MOM]);
        mockPage.props.auth = { user: { ...ME, name: "Myself" } };
        await nextTick();
        expect(window.Echo.join).toHaveBeenCalledTimes(1);
    });

    it("picked while still joining waits, then joins again once", async () => {
        use();
        await pick("butt");
        await pick("guster");
        expect(window.Echo.join).toHaveBeenCalledTimes(1);
        presence.here([ME, MOM]);
        expect(window.Echo.join).toHaveBeenCalledTimes(2);
        presence.here([ME, MOM]);
        expect(window.Echo.join).toHaveBeenCalledTimes(2);
    });

    it("is told to whoever comes while the channel has your old one", async () => {
        const told = () =>
            presence.whisper.mock.calls.filter(([e]) => e === "avatar").length;
        use();
        presence.here([ME, MOM]);
        await pick("butt");
        // Another tab of yours is still there, so you're known as you were:
        // said on joining, and to whoever asks later.
        presence.whisper.mockClear();
        presence.here([ME, MOM]);
        expect(told()).toBe(1);
        presence.whisper.mockClear();
        presence.where();
        expect(presence.whisper.mock.calls).toEqual([
            ["avatar", { avatar: "butt" }],
        ]);

        // That tab has gone, and you've joined again.
        presence.here([{ ...ME, avatar: "butt" }, MOM]);
        presence.whisper.mockClear();
        presence.where();
        expect(told()).toBe(0);
    });

    it("picked back in a tab that still shows it is told too", async () => {
        mockPage.props.auth = { user: { ...ME, avatar: "guster" } };
        use();
        presence.here([{ ...ME, avatar: "guster" }, MOM]);
        presence.avatar({ avatar: "butt" }, { user_id: 1 });
        presence.whisper.mockClear();
        await pick("guster");
        expect(presence.whisper).toHaveBeenCalledWith("avatar", {
            avatar: "guster",
        });
    });

    it("tries again if we were refused", async () => {
        use();
        presence.here([ME, MOM]);
        presence.wavesError();
        await pick("butt");
        expect(window.Echo.join).toHaveBeenCalledTimes(2);
    });

    it("picked in another tab is yours here too", () => {
        use();
        presence.here([ME, MOM]);
        presence.avatar({ avatar: "guster" }, { user_id: 1 });
        presence.here([{ ...ME, avatar: "guster" }, MOM]);
        presence.whisper.mockClear();
        presence.where();
        expect(presence.whisper).not.toHaveBeenCalled();
    });

    it("of someone else shows at once, and they never seem to leave", () => {
        const { state } = use();
        presence.here([ME, MOM]);
        presence.place({ scene: "road" }, { user_id: 2 });

        presence.avatar({ avatar: "butt" }, { user_id: "2" });
        expect(avatarOf(state)).toBe("butt");
        presence.leaving(MOM);
        expect(state.others.value[0].scene).toBe("road");
        presence.joining({ ...MOM, avatar: "butt" });
        vi.advanceTimersByTime(COME_BACK_MS);
        expect(state.others.value[0]).toMatchObject({
            avatar: "butt",
            scene: "road",
        });

        // Leaving for real is at once again.
        presence.leaving(MOM);
        expect(names(state)).toEqual([]);
    });

    it("lets someone go who never comes back", () => {
        const { state } = use();
        presence.here([ME, MOM]);
        presence.avatar({ avatar: null }, { user_id: 2 });
        presence.leaving(MOM);
        expect(names(state)).toEqual(["Mom"]);
        vi.advanceTimersByTime(COME_BACK_MS);
        expect(names(state)).toEqual([]);
    });

    it("has to be one there is", () => {
        const { state } = use();
        presence.here([ME, { ...MOM, avatar: "butt" }]);
        for (const data of [null, {}, { avatar: "x" }, { avatar: {} }]) {
            presence.avatar(data, { user_id: 2 });
        }
        expect(avatarOf(state)).toBe("butt");
    });
});

describe("waving at someone", () => {
    it("waves from the list, then waits before the next", async () => {
        const { wrapper } = use(OnlineList);
        presence.here([ME, MOM]);
        await nextTick();
        const button = wrapper.get("button");

        await button.trigger("click");
        await button.trigger("click");
        expect(window.axios.post).toHaveBeenCalledTimes(1);
        expect(window.axios.post).toHaveBeenCalledWith("waves.store/2");
        expect(button.text()).toBe("waves.waved");

        await vi.advanceTimersByTimeAsync(WAVE_EVERY_MS);
        await button.trigger("click");
        expect(window.axios.post).toHaveBeenCalledTimes(2);
    });

    it("can be tried again at once when it didn't go", async () => {
        window.axios.post.mockRejectedValueOnce(new Error("offline"));
        const { state } = use();
        await state.waveAt(2);
        expect(state.waved[2]).toBeUndefined();
    });
});

describe("being waved at", () => {
    it("shows and says who, once, across a page change, then goes", async () => {
        const first = use(WaveOverlay);
        waveFrom(MOM);
        await nextTick();
        expect(first.wrapper.text()).toContain("Mom is waving at you!");

        first.wrapper.unmount();
        const { wrapper } = use(WaveOverlay);
        expect(wrapper.text()).toContain("Mom is waving at you!");
        expect(speakPhrase).toHaveBeenCalledTimes(1);
        expect(speakPhrase).toHaveBeenCalledWith("Mom is waving at you!");

        await vi.advanceTimersByTimeAsync(WAVE_SHOWN_MS);
        expect(wrapper.find('[data-test="wave"]').exists()).toBe(false);
    });

    it("waves back", async () => {
        const { wrapper } = use(WaveOverlay);
        waveFrom(MOM);
        await nextTick();
        await wrapper.get('[data-test="wave-back"]').trigger("click");
        expect(window.axios.post).toHaveBeenCalledWith("waves.store/2");
        expect(wrapper.find('[data-test="wave"]').exists()).toBe(false);
    });

    it("says so when it answers yours, with nothing to answer", async () => {
        const { wrapper } = use(WaveOverlay);
        hearWave({ id: "answer", from: MOM, back: true });
        await nextTick();
        expect(wrapper.text()).toContain("Mom waved back!");
        expect(speakPhrase).toHaveBeenCalledWith("Mom waved back!");
        expect(wrapper.find('[data-test="wave-back"]').exists()).toBe(false);
    });

    it("shows several one after another", () => {
        const { state } = use();
        waveFrom(MOM);
        waveFrom(DAD);
        expect(state.wave.value.from.name).toBe("Mom");
        vi.advanceTimersByTime(WAVE_SHOWN_MS);
        expect(state.wave.value.from.name).toBe("Dad");
    });

    it("waits for a hidden tab to be looked at, but not for long", () => {
        const { state } = use();
        setDocumentVisibility("hidden");
        waveFrom(MOM);
        expect(state.wave.value).toBeNull();
        expect(speakPhrase).not.toHaveBeenCalled();
        vi.advanceTimersByTime(WAVE_WAITS_MS / 2);
        waveFrom(DAD);
        vi.advanceTimersByTime(WAVE_WAITS_MS / 2);

        setDocumentVisibility("visible");
        expect(state.wave.value.from.name).toBe("Dad");
        vi.advanceTimersByTime(WAVE_SHOWN_MS);
        expect(state.wave.value).toBeNull();
    });

    it("doesn't answer or close the next one on a second tap", async () => {
        const { wrapper } = use(WaveOverlay);
        const { state: online } = use();
        waveFrom(MOM);
        waveFrom(DAD);
        await nextTick();
        const waveBack = wrapper.get('[data-test="wave-back"]');
        await waveBack.trigger("click");
        waveBack.element.click();
        expect(window.axios.post).toHaveBeenCalledTimes(1);
        expect(online.wave.value.from.name).toBe("Dad");
    });

    it("isn't spoken into a recording", () => {
        const track = { readyState: "live" };
        trackMicrophone({ getTracks: () => [track] });
        const { state } = use();
        waveFrom(MOM);
        expect(state.wave.value.from.name).toBe("Mom");
        expect(speakPhrase).not.toHaveBeenCalled();
        track.readyState = "ended";
        waveFrom(DAD);
        vi.advanceTimersByTime(WAVE_SHOWN_MS);
        expect(speakPhrase).toHaveBeenCalledTimes(1);
    });

    it("drops one another tab showed before it got here", () => {
        const { state } = use();
        window.dispatchEvent(
            new StorageEvent("storage", {
                key: "waves.shown",
                newValue: `wave-${waveCount + 1}`,
            })
        );
        waveFrom(MOM);
        expect(state.wave.value).toBeNull();
    });

    it("drops one another tab has shown", () => {
        const { state } = use();
        setDocumentVisibility("hidden");
        waveFrom(MOM);
        window.dispatchEvent(
            new StorageEvent("storage", {
                key: "waves.shown",
                newValue: `wave-${waveCount}`,
            })
        );
        setDocumentVisibility("visible");
        expect(state.wave.value).toBeNull();
    });
});
