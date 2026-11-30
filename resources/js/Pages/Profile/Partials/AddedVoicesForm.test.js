import AddedVoicesForm from "@/Pages/Profile/Partials/AddedVoicesForm.vue";
import { router } from "@inertiajs/vue3";
import { flushPromises, mount } from "@vue/test-utils";
import axios from "axios";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { ref } from "vue";

vi.mock("axios", () => ({
    default: {
        get: vi.fn(),
        post: vi.fn(),
        put: vi.fn(),
        patch: vi.fn(),
        delete: vi.fn(),
    },
}));

// Keys stand in for their translations.
vi.mock("@/composables/useTranslations", () => ({
    useTranslations: () => ({
        t: (key, replacements = {}) =>
            [key, ...Object.values(replacements)].join(" "),
    }),
}));

const { recorder, mockSeconds } = vi.hoisted(() => ({
    recorder: {},
    mockSeconds: vi.fn(),
}));

vi.mock("@/composables/useVoiceRecorder", () => ({
    useVoiceRecorder: (options) => Object.assign(recorder, { options }),
}));

vi.mock("@/utils/audio", () => ({ audioSeconds: mockSeconds }));

vi.mock("@/Components/ConfirmDialog.vue", () => ({
    default: {
        name: "ConfirmDialog",
        props: ["show", "title"],
        emits: ["confirm", "cancel", "update:show"],
        template:
            "<div v-if='show' class='confirm'>{{ title }}<button data-test='confirm' @click='$emit(`confirm`)' /><button data-test='cancel' @click='$emit(`cancel`)' /></div>",
    },
}));

const LIMITS = {
    maxVoices: 6,
    maxNameLength: 40,
    minSeconds: 6,
    maxSeconds: 30,
    recommendedSeconds: [10, 15],
    maxKilobytes: 10240,
};

const urls = (take) => ({
    sample: `/${take}/sample`,
    en: `/${take}/en`,
    es: `/${take}/es`,
    fr: `/${take}/fr`,
});

const voice = (overrides = {}) => ({
    key: "added-1",
    name: "Grandma",
    status: "ready",
    failure: null,
    offered: false,
    canOffer: true,
    canReplace: true,
    canRetry: false,
    inProgress: false,
    replacement: null,
    notRemoved: false,
    audio: { live: urls("one"), pending: null },
    addedBy: "Adam",
    addedAt: null,
    ...overrides,
});

const making = (overrides = {}) =>
    voice({
        status: "making",
        inProgress: true,
        canOffer: false,
        canReplace: false,
        audio: { live: null, pending: null },
        ...overrides,
    });

let wrapper;

const listed = (...voices) =>
    axios.get.mockResolvedValue({ data: { voices, limits: LIMITS } });
const answer = (value) => ({ data: { voice: value } });
const refusal = (status, data = {}) => ({ response: { status, data } });

async function open(...voices) {
    listed(...voices);
    wrapper = mount(AddedVoicesForm, { attachTo: document.body });
    await flushPromises();
}

const button = (label) =>
    wrapper
        .findAll("button")
        .find((each) => each.text().startsWith(`ai_voice.added.${label}`));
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

async function fillInName(name = "Grandma") {
    await press("add");
    await wrapper.find("#added-voice-name").setValue(name);
    await wrapper.find("input[type='checkbox']").setValue(true);
    await wrapper.find("form").trigger("submit");
    await flushPromises();
}

async function upload(file, seconds = 12) {
    mockSeconds.mockResolvedValue(seconds);
    const input = wrapper.find("[data-test='sample-file']");
    Object.defineProperty(input.element, "files", {
        configurable: true,
        value: [file],
    });
    await input.trigger("change");
    await flushPromises();
}

const audioFile = () =>
    new File(["voice"], "grandma.m4a", { type: "audio/mp4" });

describe("AddedVoicesForm", () => {
    beforeEach(() => {
        vi.useFakeTimers();
        vi.resetAllMocks();
        Object.assign(recorder, {
            state: ref("idle"),
            elapsed: ref(0),
            clip: ref(null),
            error: ref(null),
            start: vi.fn(),
            stop: vi.fn(),
            discard: vi.fn(() => (recorder.clip.value = null)),
        });
        global.route = (name, params) => (params ? `${name}:${params}` : name);
        URL.createObjectURL = vi.fn(() => "blob:sample");
        URL.revokeObjectURL = vi.fn();
    });

    afterEach(() => {
        wrapper.unmount();
        vi.useRealTimers();
    });

    it("goes through the steps from a name to an offered voice", async () => {
        await open();
        expect(wrapper.text()).toContain("ai_voice.added.none");

        await fillInName();
        expect(currentStep()).toContain("step_sample");
        expect(recorder.options).toEqual({ maxSeconds: 30 });

        const file = audioFile();
        await upload(file);
        axios.post.mockResolvedValueOnce(answer(making()));
        await press("make");
        const [url, sent] = axios.post.mock.calls[0];
        expect(url).toBe("admin.added-voices.store");
        expect(sent.get("name")).toBe("Grandma");
        expect(sent.get("consent")).toBe("1");
        expect(sent.get("sample").name).toBe("grandma.m4a");
        expect(currentStep()).toContain("step_making");

        // Made while it waits.
        listed(voice());
        await vi.advanceTimersByTimeAsync(4000);
        expect(currentStep()).toContain("step_listen");
        expect(document.activeElement.id).toBe("voice-walkthrough-step");
        const walkthrough = wrapper.find("section");
        ["english", "spanish", "french"].forEach((language) =>
            expect(walkthrough.text()).toContain(`locale.${language}`)
        );

        // Nothing is being made, so nothing is asked for.
        axios.get.mockClear();
        await vi.advanceTimersByTimeAsync(20000);
        expect(axios.get).not.toHaveBeenCalled();

        await press("next");
        expect(currentStep()).toContain("step_offer");
        axios.put.mockResolvedValueOnce(answer(voice({ offered: true })));
        await walkthrough
            .findAll("button")
            .find((each) => each.text() === "ai_voice.added.offer")
            .trigger("click");
        await flushPromises();
        expect(axios.put).toHaveBeenCalledWith(
            "admin.added-voices.offer:added-1"
        );
        expect(router.reload).toHaveBeenCalledWith(
            expect.objectContaining({ only: ["aiVoice"] })
        );
        expect(wrapper.find("section").exists()).toBe(false);
        expect(wrapper.text()).toContain("ai_voice.added.status.offered");
    });

    it("needs a name nobody has, and the speaker's consent", async () => {
        await open(voice());
        await press("add");
        const form = wrapper.find("form");

        await form.trigger("submit");
        expect(alerts()).toEqual([
            "ai_voice.added.name_required",
            "ai_voice.added.consent_required",
        ]);

        await wrapper.find("#added-voice-name").setValue(" grandma ");
        await form.trigger("submit");
        expect(alerts()).toContain("ai_voice.added.name_taken");

        await wrapper.find("#added-voice-name").setValue("a".repeat(41));
        await form.trigger("submit");
        expect(alerts()).toContain("ai_voice.added.name_long 40");
        expect(currentStep()).toContain("step_name");
    });

    it.each([
        ["too short", audioFile(), 3, "ai_voice.added.sample_short 6"],
        [
            "not audio",
            new File(["x"], "a.pdf", { type: "application/pdf" }),
            null,
            "ai_voice.added.sample_unreadable",
        ],
        [
            "too big",
            new File([new Uint8Array(10240 * 1024 + 1)], "a.wav", {
                type: "audio/wav",
            }),
            12,
            "ai_voice.added.sample_big 10",
        ],
    ])("refuses a sample that is %s", async (_, file, seconds, message) => {
        await open();
        await fillInName();
        await upload(file, seconds);
        expect(alerts()).toEqual([message]);

        await press("make");
        expect(axios.post).not.toHaveBeenCalled();
    });

    it("leaves a sample the browser can't measure to the server", async () => {
        await open();
        await fillInName();
        await upload(audioFile(), null);
        expect(alerts()).toEqual([]);

        axios.post.mockRejectedValueOnce(
            refusal(422, { errors: { sample: ["Too short, said the server"] } })
        );
        await press("make");
        expect(currentStep()).toContain("step_sample");
        expect(alerts()).toEqual(["Too short, said the server"]);
    });

    it("says that a long sample is trimmed", async () => {
        await open();
        await fillInName();
        await upload(audioFile(), 45);
        expect(alerts()).toEqual([]);
        expect(wrapper.text()).toContain("ai_voice.added.sample_trimmed 30");
    });

    it("sends a recording", async () => {
        await open();
        await fillInName();

        recorder.start.mockImplementation(async () => {
            recorder.state.value = "recording";
        });
        await wrapper.find("[data-test='sample-record']").trigger("click");
        expect(wrapper.find("[data-test='sample-record']").text()).toContain(
            "voice.stop"
        );

        recorder.clip.value = {
            blob: new Blob(["voice"], { type: "audio/webm" }),
            url: "blob:recording",
            duration: 12,
            extension: "webm",
        };
        recorder.state.value = "recorded";
        await flushPromises();

        axios.post.mockResolvedValueOnce(answer(making()));
        await press("make");
        expect(axios.post.mock.calls[0][1].get("sample").name).toBe(
            "sample.webm"
        );
    });

    it("says why it can't record, and still takes a file", async () => {
        await open();
        await fillInName();
        recorder.error.value = "denied";
        await flushPromises();
        expect(alerts()).toEqual(["voice.denied"]);

        await upload(audioFile());
        expect(alerts()).toEqual([]);
        axios.post.mockResolvedValueOnce(answer(making()));
        await press("make");
        expect(currentStep()).toContain("step_making");
    });

    it("goes back for a name the server turns down, and keeps the sample", async () => {
        await open();
        await fillInName();
        await upload(audioFile());
        axios.post.mockRejectedValueOnce(
            refusal(422, { errors: { name: ["Taken"] } })
        );
        await press("make");
        expect(currentStep()).toContain("step_name");
        expect(alerts()).toEqual(["Taken"]);

        await wrapper.find("#added-voice-name").setValue("Granny");
        await wrapper.find("form").trigger("submit");
        axios.post.mockResolvedValueOnce(answer(making({ name: "Granny" })));
        await press("make");
        expect(axios.post.mock.calls[1][1].get("sample").name).toBe(
            "grandma.m4a"
        );
    });

    it.each([
        [413, "ai_voice.added.sample_big 10"],
        [429, "ai_voice.added.too_many_tries"],
        [500, "ai_voice.added.failure.other"],
    ])("explains a %s", async (status, message) => {
        await open();
        await fillInName();
        await upload(audioFile());
        axios.post.mockRejectedValueOnce(refusal(status));
        await press("make");
        expect(alerts()).toEqual([message]);
    });

    it("goes on with a voice that failed, without another sample", async () => {
        await open(
            making({
                status: "failed",
                inProgress: false,
                failure: "No credit",
                canRetry: true,
                canReplace: true,
            })
        );
        await press("continue");
        expect(currentStep()).toContain("step_making");
        expect(alerts()).toContain("No credit");

        axios.post.mockResolvedValueOnce(answer(making()));
        await press("retry");
        expect(axios.post).toHaveBeenCalledWith(
            "admin.added-voices.retry:added-1"
        );
        expect(wrapper.text()).toContain("ai_voice.added.making_help");
    });

    it("replaces a sample, with consent, and accepts the one listened to", async () => {
        const offered = voice({ offered: true });
        await open(offered);
        await press("redo");
        expect(wrapper.find("#added-voice-name").exists()).toBe(false);
        await wrapper.find("form").trigger("submit");
        expect(alerts()).toEqual(["ai_voice.added.consent_required"]);

        await wrapper.find("input[type='checkbox']").setValue(true);
        await wrapper.find("form").trigger("submit");
        await upload(audioFile());
        axios.post.mockResolvedValueOnce(
            answer(
                voice({
                    offered: true,
                    replacement: "two",
                    audio: { live: urls("one"), pending: urls("two") },
                })
            )
        );
        await press("make");
        expect(axios.post.mock.calls[0][0]).toBe(
            "admin.added-voices.replace:added-1"
        );
        expect(currentStep()).toContain("step_listen");

        await press("next");
        axios.post.mockResolvedValueOnce(answer(offered));
        await press("accept");
        expect(axios.post).toHaveBeenLastCalledWith(
            "admin.added-voices.accept:added-1",
            { take: "two" }
        );
        expect(wrapper.find("section").exists()).toBe(false);
    });

    it("has a replacement listened to again when another has come since", async () => {
        const waiting = (take) =>
            voice({
                replacement: take,
                audio: { live: urls("one"), pending: urls(take) },
            });
        await open(waiting("two"));
        await press("continue");
        await press("next");
        expect(currentStep()).toContain("step_offer");

        axios.post.mockRejectedValueOnce(
            refusal(409, { message: "Not right now" })
        );
        listed(waiting("three"));
        await press("accept");
        expect(currentStep()).toContain("step_listen");
        expect(alerts()).toEqual(["Not right now"]);
    });

    it("finds a voice whose answer was lost", async () => {
        await open();
        await fillInName();
        await upload(audioFile());
        listed(making());
        axios.post.mockRejectedValueOnce(new Error("Network Error"));
        await press("make");
        expect(wrapper.find("h5").text()).toBe("Grandma");
        // Opening it would lose the sample that's here.
        expect(button("continue").attributes("disabled")).toBeDefined();
    });

    it("stops recording when gone back from", async () => {
        await open();
        await fillInName();
        await press("back");
        expect(recorder.stop).toHaveBeenCalled();
    });

    it("renames, and stops offering", async () => {
        await open(voice({ offered: true }));

        await press("rename");
        await wrapper.find("#rename-added-1").setValue("Granny");
        axios.patch.mockRejectedValueOnce(
            refusal(422, { errors: { name: ["Taken"] } })
        );
        await wrapper.find("form").trigger("submit");
        await flushPromises();
        expect(alerts()).toEqual(["Taken"]);

        axios.patch.mockResolvedValueOnce(
            answer(voice({ offered: true, name: "Granny" }))
        );
        await wrapper.find("form").trigger("submit");
        await flushPromises();
        expect(axios.patch).toHaveBeenLastCalledWith(
            "admin.added-voices.rename:added-1",
            { name: "Granny" }
        );
        expect(wrapper.find("h5").text()).toBe("Granny");

        axios.delete.mockResolvedValueOnce(answer(voice()));
        await press("stop_offering");
        expect(axios.delete).toHaveBeenCalledWith(
            "admin.added-voices.stop-offering:added-1"
        );
        expect(wrapper.text()).toContain("ai_voice.added.status.ready");
    });

    it("removes a voice only once that's confirmed", async () => {
        await open(voice());

        await press("remove");
        await wrapper.find("[data-test='cancel']").trigger("click");
        await flushPromises();
        expect(axios.delete).not.toHaveBeenCalled();

        await press("remove");
        axios.delete.mockResolvedValueOnce(
            answer(
                voice({
                    status: "removing",
                    inProgress: true,
                    canOffer: false,
                    audio: { live: null, pending: null },
                })
            )
        );
        await wrapper.find("[data-test='confirm']").trigger("click");
        await flushPromises();
        expect(axios.delete).toHaveBeenCalledWith(
            "admin.added-voices.destroy:added-1"
        );
        expect(wrapper.text()).toContain("ai_voice.added.status.removing");
        expect(button("remove")).toBeUndefined();

        listed();
        await vi.advanceTimersByTimeAsync(4000);
        expect(wrapper.text()).toContain("ai_voice.added.none");
    });

    it("says when a copy wasn't deleted, and tries again", async () => {
        await open(
            voice({
                status: "removing",
                notRemoved: true,
                canRetry: true,
                canOffer: false,
                audio: { live: null, pending: null },
            })
        );
        expect(wrapper.text()).toContain("ai_voice.added.not_removed");

        axios.post.mockResolvedValueOnce(answer(null));
        await press("retry");
        expect(wrapper.text()).toContain("ai_voice.added.none");
    });

    it("waits for an old sample's deletion, to say if it fails again", async () => {
        const left = voice({ notRemoved: true, canRetry: true });
        await open(left);
        axios.post.mockResolvedValueOnce(answer(voice({ inProgress: true })));
        await press("retry");
        expect(wrapper.text()).not.toContain("old_not_removed");

        listed(left);
        await vi.advanceTimersByTimeAsync(4000);
        expect(wrapper.text()).toContain("ai_voice.added.old_not_removed");
    });

    it("watches a voice being made that can also be retried", async () => {
        await open(making({ canRetry: true, notRemoved: true }));
        listed(voice());
        await vi.advanceTimersByTimeAsync(4000);
        expect(wrapper.text()).toContain("ai_voice.added.status.ready");
    });

    it("waits for a file to be measured", async () => {
        await open();
        await fillInName();
        let measured;
        mockSeconds.mockReturnValue(
            new Promise((resolve) => (measured = resolve))
        );
        const input = wrapper.find("[data-test='sample-file']");
        Object.defineProperty(input.element, "files", {
            configurable: true,
            value: [audioFile()],
        });
        await input.trigger("change");
        expect(button("make").attributes("disabled")).toBeDefined();

        measured(12);
        await flushPromises();
        expect(button("make").attributes("disabled")).toBeUndefined();
    });

    it("shows the server's reason over an older microphone error", async () => {
        await open();
        await fillInName();
        await upload(audioFile(), null);
        recorder.error.value = "denied";
        await flushPromises();
        axios.post.mockRejectedValueOnce(
            refusal(422, { errors: { sample: ["Too short"] } })
        );
        await press("make");
        expect(alerts()).toEqual(["Too short"]);
    });

    it("keeps focus where it is when the walkthrough closes by itself", async () => {
        const other = voice({ key: "added-2", name: "Uncle" });
        await open(making(), other);
        await press("continue");
        await wrapper
            .findAll("button")
            .filter((each) => each.text() === "ai_voice.added.rename")[1]
            .trigger("click");
        await flushPromises();
        expect(document.activeElement.id).toBe("rename-added-2");

        listed(other);
        await vi.advanceTimersByTimeAsync(4000);
        expect(wrapper.find("section").exists()).toBe(false);
        expect(document.activeElement.id).toBe("rename-added-2");
    });

    it("allows no more voices than the limit", async () => {
        await open(
            ...Array.from({ length: 6 }, (_, index) =>
                voice({ key: `added-${index}`, name: `Voice ${index}` })
            )
        );
        expect(button("add").attributes("disabled")).toBeDefined();
        expect(wrapper.text()).toContain("ai_voice.added.full 6");
    });

    it("announces a voice that gets ready", async () => {
        await open(making());
        listed(voice());
        await vi.advanceTimersByTimeAsync(4000);
        expect(wrapper.find(".sr-only[role='status']").text()).toBe(
            "Grandma: ai_voice.added.status.ready"
        );
    });

    it("drops a list that was asked for before something was done", async () => {
        await open(making());
        let late;
        axios.get.mockReturnValueOnce(
            new Promise((resolve) => (late = resolve))
        );
        await vi.advanceTimersByTimeAsync(4000);

        axios.delete.mockResolvedValueOnce(answer(null));
        await press("remove");
        await wrapper.find("[data-test='confirm']").trigger("click");
        await flushPromises();
        late({ data: { voices: [making()], limits: LIMITS } });
        await flushPromises();
        expect(wrapper.text()).toContain("ai_voice.added.none");
    });

    it("says when voices can't be added here", async () => {
        axios.get.mockRejectedValue(refusal(404));
        wrapper = mount(AddedVoicesForm);
        await flushPromises();
        expect(alerts()).toEqual(["ai_voice.added.not_configured"]);
        expect(button("add")).toBeUndefined();
    });
});
