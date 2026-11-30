import LanguageSelect from "@/Components/LanguageSelect.vue";
import VoiceSettingsForm from "@/Pages/Profile/Partials/VoiceSettingsForm.vue";
import { mount } from "@vue/test-utils";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { nextTick, reactive, ref } from "vue";

global.route = vi.fn((name) => `/${name.replace(/\./g, "/")}`);

const mockPatch = vi.fn();

// Reactive, so a locale change reaches the form's voice list.
const pageProps = reactive({
    locale: null,
    aiVoice: null,
    auth: { user: { id: 1, name: "Alice", locale: "" } },
});

vi.mock("@inertiajs/vue3", () => ({
    router: {
        patch: (...args) => mockPatch(...args),
    },
    usePage: () => ({ props: pageProps }),
}));

vi.mock("@/composables/aiVoice", async () =>
    (await import("@/composables/aiVoice.mock")).createAiVoiceMock(() =>
        Boolean(pageProps.aiVoice)
    )
);

vi.mock("@/composables/useTranslations", () => ({
    useTranslations: () => ({
        t: (key, { name } = {}) => (name ? `${key}(${name})` : key),
    }),
}));

vi.mock("@/composables/permissions", () => ({
    usePermissions: () => ({
        canEditPages: { value: false },
    }),
}));

let speech;

function createSpeechApi() {
    return {
        voices: ref([]),
        selectedVoice: ref(null),
        setVoice: vi.fn(),
        emotionLabel: (emotion) => `emotion:${emotion || "normal"}`,
        speechRate: ref(1),
        speechPitch: ref(1),
        speechVolume: ref(1),
        selectedEmotion: ref(""),
        speaking: ref(false),
        setSpeechRateSilent: vi.fn(),
        setSpeechPitchSilent: vi.fn(),
        setSpeechVolumeSilent: vi.fn(),
        setSelectedEmotion: vi.fn(),
        speak: vi.fn(),
    };
}

vi.mock("@/composables/useSpeechSynthesis", () => ({
    useSpeechSynthesis: () => speech,
}));

const AI_VOICES = { voices: ["woman", "man"], default: "woman" };
const CHRISTMAS_VOICES = {
    voices: ["woman", "man", "santa"],
    default: "santa",
};

const WITH_ADDED_VOICE = {
    voices: ["woman", "man", "added-1"],
    default: "woman",
    names: { "added-1": "Grandma" },
};

const DEVICE_VOICES = [
    { name: "Alex", lang: "en-US" },
    { name: "Daniel", lang: "en-GB" },
    { name: "Monica", lang: "es-ES" },
    { name: "Thomas", lang: "fr-FR" },
];

beforeEach(() => {
    speech = createSpeechApi();
    pageProps.locale = null;
    pageProps.aiVoice = null;
    pageProps.auth.user.locale = "";
});

describe("VoiceSettingsForm app language selector", () => {
    beforeEach(() => {
        vi.clearAllMocks();
        localStorage.clear();
    });

    const findLanguageSelect = (wrapper) =>
        wrapper.findComponent(LanguageSelect);

    const openAndChoose = async (wrapper, label) => {
        const select = findLanguageSelect(wrapper);
        await select.find("button").trigger("click");

        const option = select
            .findAll('[role="option"]')
            .find((o) => o.text().includes(label));
        await option.trigger("click");
    };

    it("offers Automatic, English, Español, and Français", () => {
        const wrapper = mount(VoiceSettingsForm);

        expect(findLanguageSelect(wrapper).props("options")).toEqual([
            { value: "", label: "locale.automatic", flag: "🌐" },
            { value: "en", label: "locale.english", flag: "🇺🇸" },
            { value: "es", label: "locale.spanish", flag: "🇪🇸" },
            { value: "fr", label: "locale.french", flag: "🇫🇷" },
        ]);
    });

    it("pre-selects the option based on the user's stored locale", () => {
        pageProps.auth.user.locale = "es";
        const wrapper = mount(VoiceSettingsForm);

        expect(findLanguageSelect(wrapper).props("modelValue")).toBe("es");
    });

    it("defaults to Automatic when the user has no stored locale", () => {
        pageProps.auth.user.locale = null;
        const wrapper = mount(VoiceSettingsForm);

        expect(findLanguageSelect(wrapper).props("modelValue")).toBe("");
    });

    it("sends the selected locale to the backend", async () => {
        const wrapper = mount(VoiceSettingsForm);

        await openAndChoose(wrapper, "locale.spanish");

        expect(mockPatch).toHaveBeenCalledWith(
            "/profile/locale/preference",
            { locale: "es" },
            expect.objectContaining({ preserveScroll: true })
        );
    });

    it("sends French when Français is selected", async () => {
        const wrapper = mount(VoiceSettingsForm);

        await openAndChoose(wrapper, "locale.french");

        expect(mockPatch).toHaveBeenCalledWith(
            "/profile/locale/preference",
            { locale: "fr" },
            expect.objectContaining({ preserveScroll: true })
        );
    });

    it("sends null when Automatic is selected", async () => {
        pageProps.auth.user.locale = "en";
        const wrapper = mount(VoiceSettingsForm);

        await openAndChoose(wrapper, "locale.automatic");

        expect(mockPatch).toHaveBeenCalledWith(
            "/profile/locale/preference",
            { locale: null },
            expect.objectContaining({ preserveScroll: true })
        );
    });
});

describe("VoiceSettingsForm voices", () => {
    beforeEach(() => {
        vi.clearAllMocks();
        localStorage.clear();
        pageProps.locale = "en";
    });

    const voiceIds = (wrapper) =>
        wrapper.findAll('input[name="voice"]').map((input) => input.element.id);

    const voiceLabels = (wrapper) =>
        wrapper
            .findAll('input[name="voice"]')
            .map((input) => input.element.parentElement.textContent.trim());

    describe("with the AI voice on", () => {
        beforeEach(() => {
            localStorage.clear();
            pageProps.aiVoice = { ...AI_VOICES };
            speech.voices.value = DEVICE_VOICES;
        });

        it("offers only the AI voices, the same in every language", async () => {
            const wrapper = mount(VoiceSettingsForm);

            expect(voiceIds(wrapper)).toEqual([
                "ai-voice-woman",
                "ai-voice-man",
            ]);
            expect(voiceLabels(wrapper)).toEqual([
                "speech.ai_voice.woman",
                "speech.ai_voice.man",
            ]);
            expect(wrapper.find("select").exists()).toBe(false);

            pageProps.locale = "es";
            await nextTick();

            expect(voiceIds(wrapper)).toEqual([
                "ai-voice-woman",
                "ai-voice-man",
            ]);
        });

        it("checks the saved voice and saves a new pick", async () => {
            localStorage.setItem("aiVoice.voice", "man");
            const wrapper = mount(VoiceSettingsForm);

            expect(wrapper.find("#ai-voice-man").element.checked).toBe(true);

            await wrapper.find("#ai-voice-woman").setValue(true);

            expect(localStorage.getItem("aiVoice.voice")).toBe("woman");
            expect(speech.speak).toHaveBeenCalledWith(
                "speech.voice_changed(speech.ai_voice.woman)"
            );
            expect(wrapper.find("#ai-voice-woman").element.checked).toBe(true);
        });

        it("checks the default once the voice list arrives", async () => {
            pageProps.aiVoice = null;
            const wrapper = mount(VoiceSettingsForm);

            pageProps.aiVoice = { ...AI_VOICES };
            await nextTick();

            expect(wrapper.find("#ai-voice-woman").element.checked).toBe(true);
        });

        it("checks the default when the saved voice isn't offered", () => {
            localStorage.setItem("aiVoice.voice", "santa");
            const wrapper = mount(VoiceSettingsForm);

            expect(wrapper.find("#ai-voice-woman").element.checked).toBe(true);
        });

        it("offers and checks Santa at Christmas until a voice is saved", async () => {
            pageProps.aiVoice = { ...CHRISTMAS_VOICES };
            const wrapper = mount(VoiceSettingsForm);

            expect(voiceIds(wrapper)).toContain("ai-voice-santa");
            expect(wrapper.find("#ai-voice-santa").element.checked).toBe(true);

            await wrapper.find("#ai-voice-man").setValue(true);

            expect(localStorage.getItem("aiVoice.voice")).toBe("man");
            expect(wrapper.find("#ai-voice-man").element.checked).toBe(true);
        });

        describe("an added voice", () => {
            beforeEach(() => {
                pageProps.aiVoice = { ...WITH_ADDED_VOICE };
            });

            it("is offered after the built-in ones by its name, in every language", async () => {
                const labels = [
                    "speech.ai_voice.woman",
                    "speech.ai_voice.man",
                    "Grandma",
                ];
                const wrapper = mount(VoiceSettingsForm);

                expect(voiceLabels(wrapper)).toEqual(labels);
                expect(wrapper.find("#ai-voice-woman").element.checked).toBe(
                    true
                );

                pageProps.locale = "fr";
                await nextTick();

                expect(voiceLabels(wrapper)).toEqual(labels);
            });

            it("is saved by its key and announced by its name", async () => {
                const wrapper = mount(VoiceSettingsForm);

                await wrapper.find("#ai-voice-added-1").setValue(true);

                expect(localStorage.getItem("aiVoice.voice")).toBe("added-1");
                expect(speech.speak).toHaveBeenCalledWith(
                    "speech.voice_changed(Grandma)"
                );
            });

            it("is previewed with the sample line", async () => {
                const wrapper = mount(VoiceSettingsForm);
                const preview = wrapper.find(
                    '[aria-label="speech.preview_voice(Grandma)"]'
                );

                await preview.trigger("click");

                expect(speech.speak).toHaveBeenCalledWith(
                    "speech.voice_sample",
                    null,
                    { aiVoice: "added-1" }
                );
            });

            it("shows a new name without losing the pick", async () => {
                localStorage.setItem("aiVoice.voice", "added-1");
                const wrapper = mount(VoiceSettingsForm);

                pageProps.aiVoice = {
                    ...WITH_ADDED_VOICE,
                    names: { "added-1": "Nana" },
                };
                await nextTick();

                expect(voiceLabels(wrapper)).toContain("Nana");
                expect(wrapper.find("#ai-voice-added-1").element.checked).toBe(
                    true
                );
            });

            it("gives way to the default when it is gone, until it is back", async () => {
                localStorage.setItem("aiVoice.voice", "added-1");
                const wrapper = mount(VoiceSettingsForm);

                pageProps.aiVoice = { ...AI_VOICES, names: {} };
                await nextTick();

                expect(voiceIds(wrapper)).not.toContain("ai-voice-added-1");
                expect(wrapper.find("#ai-voice-woman").element.checked).toBe(
                    true
                );

                pageProps.aiVoice = { ...WITH_ADDED_VOICE };
                await nextTick();

                expect(wrapper.find("#ai-voice-added-1").element.checked).toBe(
                    true
                );
            });
        });

        it("doesn't switch or announce a device voice on Normal", async () => {
            speech.selectedEmotion.value = "excited";
            mount(VoiceSettingsForm);

            speech.selectedEmotion.value = "";
            await nextTick();

            expect(speech.setVoice).not.toHaveBeenCalled();
        });

        it("disables the voices while speaking", () => {
            speech.speaking.value = true;
            const wrapper = mount(VoiceSettingsForm);

            expect(
                wrapper
                    .findAll('input[name="voice"]')
                    .every((input) => input.element.disabled)
            ).toBe(true);
        });

        it("previews a voice with the sample line", async () => {
            const wrapper = mount(VoiceSettingsForm);

            await wrapper
                .findAll('[data-test="preview-voice"]')[1]
                .trigger("click");

            expect(speech.speak).toHaveBeenCalledWith(
                "speech.voice_sample",
                null,
                { aiVoice: "man" }
            );
        });
    });

    describe("with the AI voice off", () => {
        beforeEach(() => {
            speech.voices.value = DEVICE_VOICES;
        });

        it("offers the device voices for the app locale, with no language dropdown", async () => {
            const wrapper = mount(VoiceSettingsForm);

            expect(voiceLabels(wrapper)).toEqual(["Alex", "Daniel"]);
            expect(wrapper.find("select").exists()).toBe(false);

            pageProps.locale = "fr";
            await nextTick();

            expect(voiceLabels(wrapper)).toEqual(["Thomas"]);
        });

        it("offers every voice when the device has none for the locale", () => {
            speech.voices.value = DEVICE_VOICES.filter((v) =>
                v.lang.startsWith("en")
            );
            pageProps.locale = "fr";
            const wrapper = mount(VoiceSettingsForm);

            expect(voiceLabels(wrapper)).toEqual(["Alex", "Daniel"]);
        });

        it("checks the voice in use and picks another", async () => {
            speech.selectedVoice.value = DEVICE_VOICES[1];
            const wrapper = mount(VoiceSettingsForm);

            expect(wrapper.find("#device-voice-1").element.checked).toBe(true);

            await wrapper.find("#device-voice-0").setValue(true);

            expect(speech.setVoice).toHaveBeenCalledWith(DEVICE_VOICES[0]);
        });

        it("previews a device voice with the sample line", async () => {
            const wrapper = mount(VoiceSettingsForm);

            await wrapper.find('[data-test="preview-voice"]').trigger("click");

            expect(speech.speak).toHaveBeenCalledWith(
                "speech.voice_sample",
                null,
                { deviceVoice: DEVICE_VOICES[0] }
            );
        });
    });

    it("labels the emotion presets in the app language", () => {
        const wrapper = mount(VoiceSettingsForm);

        expect(wrapper.find('[data-emotion="hyper"]').text()).toBe(
            "emotion:hyper"
        );
    });
});
