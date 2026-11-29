# Shudderfly

A family picture-book site: people make books of pages, read them aloud, and play in the Games World.

## Spoken words

**AI voice**:
The site's own read-aloud, spoken by one expressive model, in place of the device's voice.
_Avoid_: TTS, Kokoro, expressive voice (when meaning the feature)

**Voice**:
One speaker of the AI voice (the Woman, the Man, or Santa), who sounds like the same person in every language the site speaks.
_Avoid_: preset, clone, speaker id

**Santa**:
The Christmas voice: during the Christmas theme anyone may pick him, and he speaks for anyone who never picked a voice.
_Avoid_: seasonal voice

**Clip**:
One recording of a piece of text in one voice and language, made once and kept so the same words are never paid for twice.
_Avoid_: audio, rendition, cache entry

**Warming**:
Making clips ahead of time, before anyone presses play.
_Avoid_: prefetch, pre-generation

**Device voice**:
The browser's built-in speech, used whenever there is no clip to play.
_Avoid_: fallback voice, system voice
