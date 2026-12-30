import { getAudioContext } from "@/composables/useAudioContext";
import { squish } from "./foodSounds.js";

// Water's sounds, made on the shared AudioContext like the world's others
// (silent until a gesture has unlocked it): a gulp of a drink, water
// pouring, and the burp soda pop comes back up with. Drinks in the Stomach's, but any toy may name them.

/** A drink: two low glugs, the second a little deeper. */
export function playGulp() {
    const ctx = getAudioContext();
    if (!ctx) return;
    const now = ctx.currentTime;
    // A bubble: a sine whose pitch pops up as it dies away.
    squish(ctx, now, { f0: 220, f1: 520, dur: 0.11, gain: 0.35, type: "sine" });
    squish(ctx, now + 0.14, {
        f0: 180,
        f1: 430,
        dur: 0.13,
        gain: 0.3,
        type: "sine",
    });
}

/** A big burp: a low buzz that warbles, and drops away at the end. */
export function playBurp() {
    const ctx = getAudioContext();
    if (!ctx) return;
    const now = ctx.currentTime;
    const end = now + 0.9;
    const osc = ctx.createOscillator();
    osc.type = "sawtooth";
    osc.frequency.setValueAtTime(75, now);
    osc.frequency.linearRampToValueAtTime(125, now + 0.25);
    osc.frequency.linearRampToValueAtTime(60, end);
    // The warble: the pitch shaken fast.
    const warble = ctx.createOscillator();
    warble.type = "square";
    warble.frequency.value = 26;
    const depth = ctx.createGain();
    depth.gain.value = 22;
    warble.connect(depth);
    depth.connect(osc.frequency);
    // Muffled, as from inside a tummy.
    const filter = ctx.createBiquadFilter();
    filter.type = "lowpass";
    filter.frequency.value = 650;
    const gain = ctx.createGain();
    gain.gain.setValueAtTime(0.0001, now);
    gain.gain.exponentialRampToValueAtTime(0.4, now + 0.06);
    gain.gain.setValueAtTime(0.4, now + 0.6);
    gain.gain.exponentialRampToValueAtTime(0.0008, end);
    osc.connect(filter);
    filter.connect(gain);
    gain.connect(ctx.destination);
    for (const source of [osc, warble]) {
        source.start(now);
        source.stop(end + 0.02);
    }
}

// The pour's rush of water, made once per sample rate. Drinks in the
// Stomach repeats the pour just under this, so pours run together.
const CLIP_SECONDS = 1.2;
let rush = null;

function rushNoise(ctx) {
    if (rush?.sampleRate === ctx.sampleRate) return rush;
    const size = Math.floor(ctx.sampleRate * CLIP_SECONDS);
    const buffer = ctx.createBuffer(1, size, ctx.sampleRate);
    const data = buffer.getChannelData(0);
    let last = 0;
    let peak = 0;
    for (let i = 0; i < size; i++) {
        // Fade in and out, so pours one after another run together.
        const t = i / size;
        const envelope = Math.min(1, t * 8, (1 - t) * 8);
        // Brown-ish noise: smoother, more like water than hiss.
        last = (last + (Math.random() * 2 - 1) * 0.12) * 0.98;
        data[i] = last * envelope;
        peak = Math.max(peak, Math.abs(data[i]));
    }
    // Scaled to peak at 1, so overlapping pours don't clip.
    for (let i = 0; i < size; i++) data[i] /= peak || 1;
    rush = buffer;
    return buffer;
}

/** Water pouring for about a second: a soft rush with bubbles in it. Play
 * it again each second for a longer pour. */
export function playPour() {
    const ctx = getAudioContext();
    if (!ctx) return;

    const source = ctx.createBufferSource();
    source.buffer = rushNoise(ctx);
    const filter = ctx.createBiquadFilter();
    filter.type = "bandpass";
    filter.frequency.value = 900;
    filter.Q.value = 0.8;
    const gain = ctx.createGain();
    gain.gain.value = 0.45;
    source.connect(filter);
    filter.connect(gain);
    gain.connect(ctx.destination);
    source.start(ctx.currentTime);

    // Bubbles and splashes scattered through it.
    for (let i = 0; i < 9; i++) {
        const f0 = 500 + Math.random() * 700;
        squish(ctx, ctx.currentTime + Math.random() * (CLIP_SECONDS - 0.1), {
            f0,
            f1: f0 * (1.6 + Math.random()),
            dur: 0.04 + Math.random() * 0.05,
            gain: 0.06 + Math.random() * 0.06,
            type: "sine",
        });
    }
}
