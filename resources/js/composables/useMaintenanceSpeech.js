import { usePermissions } from "@/composables/permissions";
import { useSpeechSynthesis } from "@/composables/useSpeechSynthesis";
import { computed } from "vue";

/** Editors and admins see a maintenance confirm. They do not hear it. */
export function useMaintenanceSpeech() {
    const { speak } = useSpeechSynthesis();
    const { canEditPages, canAdmin, canSuperAdmin } = usePermissions();

    const quiet = computed(
        () => canEditPages.value || canAdmin.value || canSuperAdmin.value
    );

    const speakMaintenance = (text) => {
        if (!quiet.value && text) {
            speak(text);
        }
    };

    return { quiet, speakMaintenance };
}
