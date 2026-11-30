# Voices can be added at runtime, with their recordings in private storage

ADR 0001 has three voices, each made from a recording committed to the repo with its DeepInfra id in `.env`. A super admin can now add a voice from the site by giving it a sample. Its recording can't be committed by a running site, and a family member's recording shouldn't be in the repo, so added voices are rows in `added_voices` and their samples are kept in S3 with private visibility.

This amends ADR 0001's "committed to the repo" for added voices only. The Woman, the Man and Santa are unchanged, and so is the rule that the AI voice uses exactly one model.

## Consequences

-   The sample in S3 is the only way to make an added voice again, so it is kept as long as the voice is and deleted with it. Losing the bucket or the database loses the added voices.
-   Samples and audition clips are played through an admin route that redirects to a signed URL good for five minutes. Clips stay public, as for every voice.
-   DeepInfra can't change a voice's audio, so replacing a sample makes a new voice id and so remakes its clips. The old voice keeps speaking until the new one is accepted, and is deleted after.
-   A voice at DeepInfra belongs to the account whose key made it, so each environment adds its own. It is named by a generated key rather than the speaker's name, which also lets an upload whose answer was lost be found again rather than made twice.
-   Nothing is dropped from our records until DeepInfra confirms the deletion (or says the voice is already gone). Until then the row says it was not removed.
-   A removed voice's clips are no longer spoken, and go with the 90-day prune.
