// The microphone streams opened for a recording. Something that would speak
// by itself (a wave) stays quiet while one is live, or it'd be recorded too.
let streams = [];

const isLive = (stream) =>
    stream.getTracks().some((track) => track.readyState === "live");

/** Call with the stream getUserMedia gave. Stopping its tracks ends it. */
export function trackMicrophone(stream) {
    streams = [...streams.filter(isLive), stream];
}

export function microphoneInUse() {
    return streams.some(isLive);
}
