import { readFileSync } from "node:fs";
import { describe, expect, it } from "vitest";
import { AVATARS, isAvatar } from "./avatars.js";
import { CAST } from "./characters.js";

describe("avatars", () => {
    it("are the ones the server allows, each in the cast", () => {
        const php = readFileSync(
            `${process.cwd()}/app/Support/Avatars.php`,
            "utf8"
        );
        const ids = php
            .match(/const IDS = \[([^\]]*)\]/)[1]
            .match(/'([a-z]+)'/g)
            .map((id) => id.slice(1, -1));

        expect(AVATARS).toEqual(ids);
        for (const id of AVATARS) expect(CAST).toHaveProperty(id);
    });

    it("are nothing else", () => {
        for (const id of [null, undefined, "bigears-7", "toilet"]) {
            expect(isAvatar(id)).toBe(false);
        }
    });
});
