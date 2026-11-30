const TIMEOUT_MS = 5000;

/**
 * Seconds of audio at `url`, or null when this browser can't tell: it may not
 * play the format, or (a WebM recording) the file may not say.
 */
export function audioSeconds(url) {
    return new Promise((resolve) => {
        const audio = new Audio();
        const done = (seconds) => {
            clearTimeout(timer);
            resolve(Number.isFinite(seconds) && seconds > 0 ? seconds : null);
        };
        const timer = setTimeout(() => done(null), TIMEOUT_MS);

        audio.preload = "metadata";
        audio.addEventListener("loadedmetadata", () => done(audio.duration));
        audio.addEventListener("error", () => done(null));
        audio.src = url;
    });
}
