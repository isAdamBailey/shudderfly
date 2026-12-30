import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { ref } from "vue";
import { useFocusTrap } from "./useFocusTrap";

let panel;

/** Presses Tab where focus is, and says whether the trap took it. */
function tab(shiftKey = false) {
    const event = { key: "Tab", shiftKey, preventDefault: vi.fn() };
    useFocusTrap(ref(panel)).trapKeydown(event);
    return event.preventDefault.mock.calls.length > 0;
}

const focus = (id) => document.getElementById(id).focus();

beforeEach(() => {
    // jsdom lays nothing out, so everything would look hidden.
    vi.spyOn(HTMLElement.prototype, "offsetParent", "get").mockReturnValue(
        document.body
    );
    document.body.innerHTML = `
        <button id="outside"></button>
        <div id="panel" tabindex="-1">
            <div id="before" tabindex="-1">
                <button id="first"></button>
                <span id="between" tabindex="-1"></span>
                <button id="last"></button>
            </div>
            <span id="after" tabindex="-1"></span>
        </div>`;
    panel = document.getElementById("panel");
});

afterEach(() => {
    vi.restoreAllMocks();
    document.body.innerHTML = "";
});

describe("useFocusTrap", () => {
    it.each(["first", "before", "panel", "outside"])(
        "wraps to the end on Shift+Tab from %s",
        (id) => {
            focus(id);
            expect(tab(true)).toBe(true);
            expect(document.activeElement.id).toBe("last");
        }
    );

    it.each(["last", "after", "outside"])(
        "wraps to the start on Tab from %s",
        (id) => {
            focus(id);
            expect(tab()).toBe(true);
            expect(document.activeElement.id).toBe("first");
        }
    );

    it("leaves Tab alone inside", () => {
        focus("between");
        expect(tab()).toBe(false);
        expect(tab(true)).toBe(false);
        focus("panel");
        expect(tab()).toBe(false);
    });
});
