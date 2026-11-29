# One expressive model, with cloned voices, for the AI voice

We replaced Kokoro with a single expressive model, DeepInfra's `ResembleAI/chatterbox-multilingual`. It speaks through three voices we cloned ourselves: the Woman, the Man and Santa. Each voice is one speaker across English, Spanish and French. Before that we tried an expressive model with Kokoro as the stand-in, and the same voice couldn't be made to sound alike across the two models. So the AI voice uses exactly one model, and a voice is never served by another one.

## Considered options

-   **Qwen3-TTS (DeepInfra).** It has built-in voices that work across languages, and its tone can be steered by an instruction. It costs $20 per 1M characters, against $1 for Chatterbox, which only fits our roughly $5 a month at under about 250k characters. Its English-native built-in voices are men. This is the fallback if the listening test finds Chatterbox's Spanish or French accented.
-   **Gemini Flash TTS.** It's the most expressive option. On the free tier, Google trains on the text, and that text is family pages. Paid, it costs several times more than Chatterbox. It's also a new vendor, returns no MP3 and has no seed.
-   **Hugging Face.** Free accounts no longer get inference credits. Its TTS providers serve the same models as DeepInfra, and self-hosting with scale-to-zero costs more and starts slowly.

## Consequences

-   The reference recordings are generated once from Kokoro and committed to the repo. DeepInfra keeps each voice as a `voice_id`, and the recording is the only way to make that voice again.
-   Each clip carries Resemble's watermark, and the upstream Chatterbox project stopped being maintained in August 2026. If DeepInfra drops the model, switching follows this same path again: one model, new voice ids, the cache rebuilt by warming.
-   A clip's identity includes everything that changes how it sounds: the model, the voice id, the language, the text and the rendition settings. So retuning or re-uploading a voice remakes its clips instead of mixing old and new sound.
-   Switching cleared everyone's saved Kokoro voice picks; nobody's pick was mapped across.
