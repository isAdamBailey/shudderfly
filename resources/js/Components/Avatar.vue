<script>
import ButtGlyph from "@/Components/Games/Cast/ButtGlyph.vue";
import GusterGlyph from "@/Components/Games/Cast/GusterGlyph.vue";

// Each avatar's drawing and the circle behind it (app.css, which follows the
// season). The class names are written out so Tailwind finds them.
const DRAWINGS = {
    butt: { glyph: ButtGlyph, circle: "bg-theme-avatar-butt" },
    guster: { glyph: GusterGlyph, circle: "bg-theme-avatar-guster" },
};
</script>

<script setup>
import { isAvatar } from "@/constants/avatars";
import { computed } from "vue";

// Someone's picture: the character they picked to be, or their initials with
// none (or an old face's id, from a saved notification). Decorative beside
// their name.
const props = defineProps({
    user: {
        type: Object,
        default: null,
    },
    avatar: {
        type: String,
        default: undefined,
    },
    size: {
        type: String,
        default: "md",
        validator: (value) => ["xs", "sm", "md", "lg", "xl"].includes(value),
    },
});

const sizeClasses = {
    xs: "w-6 h-6 text-xs",
    sm: "w-8 h-8 text-sm",
    md: "w-10 h-10 text-base",
    lg: "w-12 h-12 text-lg",
    xl: "w-16 h-16 text-xl",
};

const avatarId = computed(() => {
    // If avatar prop is explicitly provided (even if null), use it
    if (props.avatar !== undefined) {
        return props.avatar;
    }
    // Otherwise, fall back to user.avatar
    if (props.user?.avatar) {
        return props.user.avatar;
    }
    return null;
});

const drawing = computed(() =>
    isAvatar(avatarId.value) ? DRAWINGS[avatarId.value] : null
);

const initials = computed(() => {
    if (!props.user?.name) {
        return "?";
    }
    const name = props.user.name.trim();
    if (!name) {
        return "?";
    }
    const parts = name.split(" ");
    if (parts.length >= 2) {
        return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
    }
    return name.substring(0, Math.min(2, name.length)).toUpperCase();
});

const initialsUrl = computed(() => {
    if (!props.user) {
        return null;
    }
    if (props.user.avatar_url && props.user.avatar_url.startsWith("http")) {
        return props.user.avatar_url;
    }
    const colors = [
        "6366f1",
        "8b5cf6",
        "ec4899",
        "f59e0b",
        "10b981",
        "06b6d4",
        "f97316",
        "84cc16",
    ];
    const colorIndex = props.user.id ? props.user.id % colors.length : 0;
    const backgroundColor = colors[colorIndex];
    return `https://ui-avatars.com/api/?name=${encodeURIComponent(
        initials.value
    )}&background=${backgroundColor}&color=ffffff&size=100&bold=true`;
});
</script>

<template>
    <div
        :class="[
            sizeClasses[size],
            'rounded-full flex items-center justify-center overflow-hidden flex-shrink-0',
            drawing?.circle,
        ]"
    >
        <!-- The whole figure, 84% of the circle high. -->
        <svg
            v-if="drawing"
            viewBox="0 0 100 100"
            class="w-full h-full"
            aria-hidden="true"
        >
            <component :is="drawing.glyph" :x="50" :y="50" :size="84" />
        </svg>

        <img
            v-else-if="initialsUrl"
            :src="initialsUrl"
            :alt="initials"
            class="w-full h-full object-cover rounded-full"
            loading="eager"
            decoding="async"
        />

        <span
            v-else
            class="w-full h-full flex items-center justify-center bg-gray-300 dark:bg-gray-600 text-gray-700 dark:text-gray-200 font-semibold rounded-full"
        >
            {{ initials }}
        </span>
    </div>
</template>
