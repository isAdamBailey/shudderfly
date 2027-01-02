import { playVoiceClip } from "@/composables/useVoiceClipPlayback";
import { flushPromises, mount } from "@vue/test-utils";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { ref } from "vue";
import SoundboardCard from "./SoundboardCard.vue";

const { recorder, mockSeconds, forms, pageProps } = vi.hoisted(() => ({
    recorder: {},
    mockSeconds: vi.fn(),
    // Every form posted to, newest last.
    forms: [],
    pageProps: {},
}));

vi.mock("@inertiajs/vue3", async () => {
    const { reactive } = await import("vue");
    return {
        useForm: (data) => {
            const form = reactive({
                ...data,
                errors: {},
                processing: false,
                post: vi.fn((url, options) => {
                    form.processing = true;
                    form.options = options;
                    forms.push(form);
                }),
                put: vi.fn(),
                reset: vi.fn(),
                clearErrors: (...fields) => {
                    (fields.length ? fields : Object.keys(form.errors)).forEach(
                        (field) => delete form.errors[field]
                    );
                },
                setError: (field, message) =>
                    Object.assign(
                        form.errors,
                        typeof field === "string" ? { [field]: message } : field
                    ),
            });
            return form;
        },
        usePage: () => ({ props: pageProps }),
        router: { get: vi.fn(), patch: vi.fn(), delete: vi.fn() },
    };
});

// Keys stand in for their translations.
vi.mock("@/composables/useTranslations", () => ({
    useTranslations: () => ({
        t: (key, replacements = {}) =>
            [key, ...Object.values(replacements)].join(" "),
    }),
}));
vi.mock("@/composables/useMaintenanceSpeech", () => ({
    useMaintenanceSpeech: () => ({ speakMaintenance: vi.fn() }),
}));
vi.mock("@/composables/useVoiceRecorder", () => ({
    useVoiceRecorder: (options) => Object.assign(recorder, { options }),
}));
vi.mock("@/utils/audio", () => ({ audioSeconds: mockSeconds }));

let players;
class FakeAudio {
    constructor(src) {
        this.src = src;
        this.pause = vi.fn();
        this.play = vi.fn(() => Promise.resolve());
        players.push(this);
    }
    addEventListener() {}
    removeEventListener() {}
}

let wrapper;

function open(props = {}) {
    wrapper = mount(SoundboardCard, {
        props: { canManage: true, ...props },
        attachTo: document.body,
        global: {
            stubs: {
                Modal: {
                    props: ["show"],
                    template: "<div v-if='show'><slot /></div>",
                },
                ConfirmDialog: true,
                Dropdown: {
                    template: "<div><slot name='content' /></div>",
                },
                ShareToChatButton: true,
            },
        },
    });
}

const button = (label) =>
    wrapper.findAll("button").find((each) => each.text() === label);
const press = async (label) => {
    await button(label).trigger("click");
    await flushPromises();
};
const currentStep = () => wrapper.find("[aria-current='step']").text();
const alerts = () =>
    wrapper
        .findAll("[role='alert']")
        .map((each) => each.text())
        .filter(Boolean);
const fields = () => wrapper.findAll("form input");
const tile = () => wrapper.find(".soundboard-play");

async function fillInName(title = "Toot", emoji = "") {
    await press("soundboard.add");
    await fields()[0].setValue(title);
    await fields()[1].setValue(emoji);
    await wrapper.find("form").trigger("submit");
    await flushPromises();
}

async function upload(file, seconds = 3) {
    mockSeconds.mockResolvedValue(seconds);
    const input = wrapper.find("[data-test='audio-file']");
    Object.defineProperty(input.element, "files", {
        configurable: true,
        value: [file],
    });
    await input.trigger("change");
    await flushPromises();
}

const pressRecord = async () => {
    await wrapper.find("[data-test='audio-record']").trigger("click");
    await flushPromises();
};
async function finishRecording() {
    recorder.clip.value = {
        blob: new Blob(["toot"], { type: "audio/webm" }),
        url: "blob:recording",
        duration: 0.4,
        extension: "webm",
    };
    recorder.state.value = "recorded";
    await flushPromises();
}
const audioFile = () => new File(["toot"], "toot.mp3", { type: "audio/mpeg" });

/** Ends the post on its way with `outcome`, one of its callbacks. */
async function answer(outcome, ...args) {
    const form = forms.at(-1);
    form.processing = false;
    if (outcome === "onError") form.setError(args[0]);
    const result = form.options[outcome](...args);
    await flushPromises();
    return result;
}

describe("SoundboardCard", () => {
    beforeEach(() => {
        vi.clearAllMocks();
        forms.length = 0;
        players = [];
        vi.stubGlobal("Audio", FakeAudio);
        Object.assign(pageProps, {
            settings: { sounds_enabled: "1" },
            soundboardSounds: [
                { id: 1, title: "Boing", emoji: null, audio_path: "/boing" },
            ],
            soundboardLimits: {
                maxTitleLength: 100,
                maxEmojiLength: 10,
                maxSeconds: 60,
                maxKilobytes: 20480,
            },
        });
        Object.assign(recorder, {
            state: ref("idle"),
            elapsed: ref(0),
            clip: ref(null),
            error: ref(null),
            start: vi.fn(async () => {
                recorder.clip.value = null;
                recorder.state.value = "recording";
            }),
            stop: vi.fn(),
            discard: vi.fn(() => {
                recorder.clip.value = null;
                recorder.state.value = "idle";
            }),
        });
        URL.createObjectURL = vi.fn(() => "blob:sound");
        URL.revokeObjectURL = vi.fn();
    });

    afterEach(() => {
        wrapper.unmount();
        vi.unstubAllGlobals();
    });

    it("adds a recording in two steps, then starts empty", async () => {
        open();
        await press("soundboard.add");
        expect(currentStep()).toContain("step_name");
        expect(document.activeElement.tagName).toBe("H4");
        await fields()[0].setValue("Toot");
        await fields()[1].setValue("💨");
        await wrapper.find("form").trigger("submit");
        await flushPromises();
        expect(currentStep()).toContain("step_sound");
        expect(document.activeElement.tagName).toBe("H4");
        expect(recorder.options).toEqual({ maxSeconds: 60 });

        await pressRecord();
        expect(wrapper.text()).toContain("0:00 / 1:00");
        expect(button("soundboard.send").attributes("disabled")).toBeDefined();
        await finishRecording();
        await press("soundboard.send");

        const [form] = forms;
        expect(form.post).toHaveBeenCalledWith(
            "sounds.store",
            expect.objectContaining({
                forceFormData: true,
                preserveState: true,
                preserveScroll: true,
            })
        );
        expect(form.title).toBe("Toot");
        expect(form.emoji).toBe("💨");
        expect(form.audio.name).toBe("sound.webm");

        await answer("onSuccess");
        expect(wrapper.find("section section").exists()).toBe(false);
        expect(wrapper.text()).toContain("soundboard.sent");
        expect(document.activeElement).toBe(button("soundboard.add").element);

        recorder.discard();
        await press("soundboard.add");
        expect(wrapper.text()).not.toContain("soundboard.sent");
        expect(fields()[0].element.value).toBe("");
        expect(wrapper.text()).not.toContain("voice.preview");
    });

    it.each([
        ["missing", " ", "", "soundboard.name_required"],
        ["too long", "a".repeat(101), "", "soundboard.name_long 100"],
        ["fine with an emoji too long", "A", "a".repeat(11), "emoji_long"],
    ])("doesn't go on with a name that's %s", async (_, title, emoji, why) => {
        open();
        await fillInName(title, emoji);
        expect(currentStep()).toContain("step_name");
        expect(alerts()).toEqual([expect.stringContaining(why)]);
    });

    it("counts an emoji as the server does", async () => {
        open();
        // One family, of 7 characters to the server and 11 to JavaScript.
        await fillInName("a".repeat(100), "👨‍👩‍👧‍👦");
        expect(currentStep()).toContain("step_sound");
    });

    it.each([
        ["short", 0.2],
        ["long", 300],
        ["that the browser can't measure", null],
    ])("takes an uploaded sound %s", async (_, seconds) => {
        open();
        await fillInName();
        await upload(audioFile(), seconds);
        expect(alerts()).toEqual([]);
        await press("soundboard.send");
        expect(forms[0].audio.name).toBe("toot.mp3");
    });

    it.each([
        [
            "isn't audio",
            new File(["x"], "a.pdf", { type: "application/pdf" }),
            "soundboard.audio_unreadable",
        ],
        [
            "is too big",
            Object.defineProperty(audioFile(), "size", {
                value: 20480 * 1024 + 1,
            }),
            "soundboard.audio_big 20",
        ],
    ])("doesn't send a file that %s", async (_, file, why) => {
        open();
        await fillInName();
        await upload(file);
        expect(alerts()).toEqual([why]);
        await press("soundboard.send");
        expect(forms).toHaveLength(0);
    });

    it("says what's missing when there's no sound", async () => {
        open();
        await fillInName();
        await press("soundboard.send");
        expect(alerts()).toEqual(["soundboard.audio_required"]);
        expect(forms).toHaveLength(0);
    });

    it("says why it can't record, and still takes a file", async () => {
        open();
        await fillInName();
        recorder.start.mockImplementation(async () => {
            recorder.error.value = "denied";
        });
        await pressRecord();
        expect(alerts()).toEqual(["voice.denied"]);

        await upload(audioFile());
        expect(alerts()).toEqual([]);
        await press("soundboard.send");
        expect(forms).toHaveLength(1);
    });

    it("throws a recording away, and records again", async () => {
        open();
        await fillInName();
        await pressRecord();
        await finishRecording();
        await press("voice.discard");
        expect(wrapper.text()).not.toContain("voice.preview");
        await press("soundboard.send");
        expect(alerts()).toEqual(["soundboard.audio_required"]);

        await pressRecord();
        await finishRecording();
        await press("soundboard.send");
        expect(forms).toHaveLength(1);
    });

    it("keeps the recording when gone back from, and stops one being made", async () => {
        open();
        await fillInName();
        await upload(audioFile());
        playVoiceClip("blob:sound");
        await press("soundboard.back");
        expect(players[0].pause).toHaveBeenCalled();
        expect(recorder.stop).toHaveBeenCalled();
        expect(currentStep()).toContain("step_name");

        await wrapper.find("form").trigger("submit");
        await flushPromises();
        await press("soundboard.send");
        expect(forms[0].audio.name).toBe("toot.mp3");
    });

    it("shows the server's reason at its step, with the recording kept", async () => {
        open();
        await fillInName();
        await upload(audioFile());
        await press("soundboard.send");
        await answer("onError", { audio: "Can't read it" });
        expect(currentStep()).toContain("step_sound");
        expect(alerts()).toEqual(["Can't read it"]);

        await press("soundboard.send");
        await answer("onError", { title: "Not that name" });
        expect(currentStep()).toContain("step_name");
        expect(alerts()).toEqual(["Not that name"]);

        await wrapper.find("form").trigger("submit");
        await flushPromises();
        await press("soundboard.send");
        expect(forms).toHaveLength(3);
        expect(forms[2].audio.name).toBe("toot.mp3");
    });

    it("explains a 413, and a lost connection", async () => {
        open();
        await fillInName();
        await upload(audioFile());
        await press("soundboard.send");
        // false keeps Inertia from showing the web server's error page.
        expect(await answer("onHttpException", { status: 413 })).toBe(false);
        expect(alerts()).toEqual(["soundboard.audio_big 20"]);

        await press("soundboard.send");
        expect(await answer("onNetworkError", new Error())).toBe(false);
        expect(alerts()).toEqual(["soundboard.send_error"]);

        await press("soundboard.send");
        expect(await answer("onHttpException", { status: 500 })).not.toBe(
            false
        );
    });

    it("doesn't send a sound twice", async () => {
        open();
        await fillInName();
        await upload(audioFile());
        await press("soundboard.send");
        expect(button("soundboard.sending").attributes("disabled")).toBe("");
        expect(wrapper.find("fieldset").element.disabled).toBe(true);
        await press("soundboard.sending");
        expect(forms).toHaveLength(1);
    });

    it("quiets the board to record, and to play the recording", async () => {
        open();
        await fillInName();
        await tile().trigger("click");
        await flushPromises();
        expect(tile().attributes("aria-pressed")).toBe("true");

        await pressRecord();
        expect(players[0].pause).toHaveBeenCalled();
        expect(tile().attributes("disabled")).toBeDefined();

        await finishRecording();
        expect(tile().attributes("disabled")).toBeUndefined();
        await tile().trigger("click");
        await flushPromises();
        playVoiceClip("blob:recording");
        await flushPromises();
        expect(players[1].pause).toHaveBeenCalled();
        expect(tile().attributes("aria-pressed")).toBe("false");

        // And the other way round.
        await tile().trigger("click");
        await flushPromises();
        expect(players[2].pause).toHaveBeenCalled();
        expect(tile().attributes("aria-pressed")).toBe("true");
    });

    it("checks an edited sound against the same limits", async () => {
        open();
        await press("soundboard.edit");
        await fields()[0].setValue("a".repeat(101));
        await wrapper.find("form").trigger("submit");
        expect(wrapper.find("form").text()).toContain(
            "soundboard.name_long 100"
        );

        await press("common.cancel");
        await press("soundboard.edit");
        expect(wrapper.find("form").text()).not.toContain("name_long");
    });

    it("has no way to add a sound without permission", () => {
        open({ canManage: false });
        expect(button("soundboard.add")).toBeUndefined();
        expect(tile().exists()).toBe(true);
    });
});
