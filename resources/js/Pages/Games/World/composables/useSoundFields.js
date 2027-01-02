import { useTranslations } from "@/composables/useTranslations";
import { usePage } from "@inertiajs/vue3";
import { computed } from "vue";

// As the server counts: an emoji can be several UTF-16 units.
const lengthOf = (text) => [...text.trim()].length;

/** A sound's limits, as the server has them, and its name and emoji's check. */
export function useSoundFields() {
    const { t } = useTranslations();
    const page = usePage();
    const limits = computed(() => page.props.soundboardLimits);

    /** Whether the form's name and emoji are fine; says on it what isn't. */
    function checkFields(form) {
        const { title, emoji } = form;
        const { maxTitleLength, maxEmojiLength } = limits.value;
        const errors = {};

        if (!lengthOf(title)) {
            errors.title = t("soundboard.name_required");
        } else if (lengthOf(title) > maxTitleLength) {
            errors.title = t("soundboard.name_long", { max: maxTitleLength });
        }
        if (lengthOf(emoji) > maxEmojiLength) {
            errors.emoji = t("soundboard.emoji_long");
        }

        form.clearErrors("title", "emoji");
        form.setError(errors);
        return !Object.keys(errors).length;
    }

    return { limits, checkFields };
}
