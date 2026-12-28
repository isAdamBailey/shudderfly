<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from "vue";

const emit = defineEmits(["open-change"]);

const props = defineProps({
    align: {
        type: String,
        default: "right",
    },
    width: {
        type: String,
        default: "48",
    },
    contentClasses: {
        type: Array,
        default: () => ["py-1", "bg-gray-100 dark:bg-gray-800"],
    },
    dropUp: {
        type: Boolean,
        default: false,
    },
    connected: {
        type: Boolean,
        default: false,
    },
    viewportBound: {
        type: Boolean,
        default: false,
    },
    offset: {
        type: Number,
        default: 0,
    },
});

const closeOnEscape = (e) => {
    if (open.value && e.key === "Escape") {
        open.value = false;
        e.stopImmediatePropagation();
    }
};

onMounted(() => document.addEventListener("keydown", closeOnEscape));
onUnmounted(() => document.removeEventListener("keydown", closeOnEscape));

const triggerRef = ref(null);
const dropdownWidth = ref(null);

const widthClass = computed(() => {
    if (props.width === "full") {
        return "";
    }
    return {
        48: "w-48",
        56: "w-56",
        80: "w-80",
        96: "w-96",
    }[props.width.toString()];
});

const widthStyle = computed(() => {
    if (props.width === "full" && dropdownWidth.value) {
        return { width: `${dropdownWidth.value}px` };
    }
    return {};
});

const offsetStyle = computed(() =>
    props.viewportBound && props.offset
        ? { "--dropdown-offset": `${props.offset}px` }
        : props.connected && !props.dropUp && props.offset
        ? { marginTop: `${props.offset}px` }
        : {}
);

const alignmentClasses = computed(() => {
    if (props.viewportBound) {
        return "notification-dropdown-viewport origin-top-right";
    }

    const vertical = props.dropUp ? "bottom" : "top";
    if (props.align === "left") {
        return `origin-${vertical}-left left-0`;
    } else if (props.align === "right") {
        return `origin-${vertical}-right right-0`;
    } else {
        return `origin-${vertical}`;
    }
});

const open = ref(false);

const updateDropdownWidth = () => {
    if (props.width === "full" && triggerRef.value) {
        const triggerElement =
            triggerRef.value.querySelector("button, a, span");
        if (triggerElement) {
            dropdownWidth.value = triggerElement.offsetWidth;
        }
    }
};

watch(open, async (newValue) => {
    emit("open-change", newValue);
    if (newValue && props.width === "full") {
        await nextTick();
        updateDropdownWidth();
    }
});
</script>

<template>
    <div
        :class="[
            'relative',
            connected && !dropUp ? 'h-full flex items-center' : '',
        ]"
    >
        <div ref="triggerRef" @click="open = !open">
            <slot name="trigger" />
        </div>

        <!-- Full Screen Dropdown Overlay -->
        <div
            v-show="open"
            class="fixed inset-0 z-40"
            @click="open = false"
        ></div>

        <transition
            enter-active-class="transition ease-out duration-200"
            enter-from-class="transform opacity-0 scale-95"
            enter-to-class="transform opacity-100 scale-100"
            leave-active-class="transition ease-in duration-75"
            leave-from-class="transform opacity-100 scale-100"
            leave-to-class="transform opacity-0 scale-95"
        >
            <div
                v-show="open"
                class="z-[9999] shadow-lg"
                :class="[
                    viewportBound ? '' : 'absolute',
                    viewportBound ? 'w-screen max-w-screen' : '',
                    widthClass,
                    alignmentClasses,
                    viewportBound
                        ? 'sm:rounded-b-md'
                        : dropUp
                        ? 'mb-2 bottom-full rounded-md'
                        : connected
                        ? 'top-full rounded-b-md'
                        : 'mt-2 rounded-md',
                ]"
                :style="[widthStyle, offsetStyle]"
                @click="open = false"
            >
                <div
                    class="ring-1 ring-black ring-opacity-5"
                    :class="[
                        connected && !dropUp ? 'rounded-b-md' : 'rounded-md',
                        ...contentClasses,
                    ]"
                >
                    <slot name="content" :close="() => (open = false)" />
                </div>
            </div>
        </transition>
    </div>
</template>
