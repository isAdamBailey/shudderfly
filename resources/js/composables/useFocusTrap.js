import { nextTick } from "vue";

const FOCUSABLE_SELECTOR =
    'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

export function useFocusTrap(panelRef) {
    let lastFocusedElement = null;

    function focusableElements() {
        if (!panelRef.value) return [];
        return Array.from(
            panelRef.value.querySelectorAll(FOCUSABLE_SELECTOR)
        ).filter((el) => el.offsetParent !== null);
    }

    function activate() {
        lastFocusedElement = document.activeElement;
        nextTick(() => {
            // Don't steal focus if content mounted inside the panel (e.g. an
            // autofocused input) already claimed it during this same tick.
            if (
                panelRef.value &&
                !panelRef.value.contains(document.activeElement)
            ) {
                panelRef.value.focus();
            }
        });
    }

    function deactivate() {
        if (
            lastFocusedElement &&
            document.contains(lastFocusedElement) &&
            typeof lastFocusedElement.focus === "function"
        ) {
            lastFocusedElement.focus();
        }
        lastFocusedElement = null;
    }

    function trapKeydown(e) {
        if (e.key !== "Tab") return;

        const elements = focusableElements();
        if (elements.length === 0) {
            e.preventDefault();
            return;
        }

        const first = elements[0];
        const last = elements[elements.length - 1];
        const active = document.activeElement;
        const isOutside = !panelRef.value.contains(active);
        // Focus can be on something Tab skips (tabindex="-1", such as the
        // panel itself), before the first stop or after the last: Tab would
        // leave the panel from there too.
        const FOLLOWS = Node.DOCUMENT_POSITION_FOLLOWING;
        const atStart =
            active === first || active.compareDocumentPosition(first) & FOLLOWS;
        const atEnd =
            active === last || last.compareDocumentPosition(active) & FOLLOWS;

        if (e.shiftKey) {
            if (atStart || isOutside) {
                e.preventDefault();
                last.focus();
            }
        } else if (atEnd || isOutside) {
            e.preventDefault();
            first.focus();
        }
    }

    return { activate, deactivate, trapKeydown };
}
