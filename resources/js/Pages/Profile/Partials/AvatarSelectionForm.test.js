import { useForm, usePage } from "@inertiajs/vue3";
import { mount } from "@vue/test-utils";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { nextTick, reactive } from "vue";
import AvatarSelectionForm from "./AvatarSelectionForm.vue";

let form;

function open(avatar) {
    usePage.mockReturnValue({
        props: {
            auth: { user: { id: 1, name: "Mom", avatar } },
            translations: {
                "games.cast.butt": "The Butt",
                "games.cast.guster": "Guster",
            },
        },
    });
    return mount(AvatarSelectionForm);
}

const choices = (wrapper) =>
    wrapper
        .findAll("button[aria-pressed]")
        .map((b) => [b.text(), b.attributes("aria-pressed")]);

beforeEach(() => {
    global.route = (name) => name;
    useForm.mockImplementation((data) => {
        form = reactive({
            ...data,
            errors: {},
            processing: false,
            patch: vi.fn(),
        });
        return form;
    });
});

describe("AvatarSelectionForm", () => {
    it("offers the two characters by name, the one you are pressed", () => {
        expect(choices(open("guster"))).toEqual([
            ["The Butt", "false"],
            ["Guster", "true"],
        ]);
    });

    it("saves a pick, and puts it back if it can't", async () => {
        const wrapper = open(null);
        expect(wrapper.find('[data-test="clear-avatar"]').exists()).toBe(false);

        await wrapper.get('[data-test="avatar-butt"]').trigger("click");
        expect(form.avatar).toBe("butt");
        expect(form.patch).toHaveBeenCalledWith(
            "profile.avatar.update",
            expect.objectContaining({ preserveScroll: true })
        );
        expect(choices(wrapper)[0]).toEqual(["The Butt", "true"]);

        form.patch.mock.calls[0][1].onError();
        await nextTick();
        expect(choices(wrapper)[0]).toEqual(["The Butt", "false"]);
    });

    it("clears back to initials", async () => {
        const wrapper = open("butt");
        await wrapper.get('[data-test="clear-avatar"]').trigger("click");
        expect(form.avatar).toBeNull();
        expect(form.patch).toHaveBeenCalledTimes(1);
    });

    it("has neither pressed for an old face", () => {
        expect(choices(open("bigears-7")).map(([, on]) => on)).toEqual([
            "false",
            "false",
        ]);
    });
});
