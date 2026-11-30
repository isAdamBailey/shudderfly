<?php

namespace App\Http\Controllers;

use App\Models\AddedVoice;
use App\Support\AddedVoices;
use App\Support\AiVoice;
use App\Support\ClonedVoices;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Super admins adding, listening to, offering and removing voices (issue #237).
 * Works while ai_voice_enabled is off, so a voice can be prepared first, but
 * not without a provider key.
 */
class AddedVoiceController extends Controller
{
    private const AUDIO_URL_MINUTES = 5;

    public function __construct()
    {
        $this->middleware(function (Request $request, Closure $next) {
            abort_unless(AiVoice::configured(), 404);

            return $next($request);
        });
    }

    public function index(): JsonResponse
    {
        return response()->json([
            'voices' => AddedVoice::with('addedBy:id,name')->orderBy('id')->get()->map($this->payload(...)),
            'limits' => AddedVoices::limits(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->refuseIfFull();
        $validated = $request->validate(AddedVoices::nameRules() + AddedVoices::sampleRules(), AddedVoices::messages());

        $key = AddedVoice::newKey();
        $voice = $this->withUpload($request->file('sample'), $key, fn (string $take) => $this->oneAtATime(function () use ($request, $validated, $key, $take) {
            $this->refuseIfFull();

            $voice = new AddedVoice([
                'key' => $key,
                'name' => $validated['name'],
                'added_by' => $request->user()->id,
            ]);
            $voice->startTake($take);

            $this->refusingTakenName(fn () => $voice->save());

            return $voice;
        }));

        return $this->answer($voice, 201);
    }

    /**
     * A new sample for a voice. The live one, if there is one, keeps
     * speaking until the new one is accepted.
     */
    public function replace(Request $request, AddedVoice $voice): JsonResponse
    {
        $this->refuseUnless($voice->canReplace());
        $request->validate(AddedVoices::sampleRules(), AddedVoices::messages());

        $voice = $this->withUpload($request->file('sample'), $voice->key, fn (string $take) => $this->change($voice, function (AddedVoice $voice) use ($take) {
            $this->refuseUnless($voice->canReplace());
            $voice->startTake($take);
        }));

        return $this->answer($voice);
    }

    /** Goes on with whatever failed: making the voice, or deleting from DeepInfra. */
    public function retry(AddedVoice $voice): JsonResponse
    {
        $make = $discard = false;

        $voice = $this->change($voice, function (AddedVoice $voice) use (&$make, &$discard) {
            $make = $voice->status === AddedVoice::FAILED || $voice->isStuck();
            $discard = $voice->discarded || $voice->status === AddedVoice::REMOVING;
            $this->refuseUnless($make || $discard);

            $voice->discard_failed = false;
            // Or two presses would both find it stuck.
            $voice->updated_at = now();

            if ($make) {
                $voice->status = AddedVoice::MAKING;
                $voice->failure = null;
            }
        });

        if ($make) {
            $voice->dispatchMake();
        }

        if ($discard) {
            $voice->dispatchDiscard();
        }

        return $this->answer($voice);
    }

    /** `take` is the replacement that was listened to, in case another has come since. */
    public function accept(Request $request, AddedVoice $voice): JsonResponse
    {
        $take = $request->validate(['take' => ['required', 'string']])['take'];

        $voice = $this->change($voice, function (AddedVoice $voice) use ($take) {
            $this->refuseUnless($voice->hasReplacement() && $voice->pending_take === $take);
            $voice->acceptPending();
        });

        return $this->answer($voice);
    }

    public function rename(Request $request, AddedVoice $voice): JsonResponse
    {
        $name = $request->validate(AddedVoices::nameRules($voice), AddedVoices::messages())['name'];

        return $this->answer($this->refusingTakenName(fn () => $this->change($voice, fn (AddedVoice $voice) => $voice->name = $name)));
    }

    public function offer(AddedVoice $voice): JsonResponse
    {
        return $this->answer($this->change($voice, function (AddedVoice $voice) {
            // Only a take that was finished has a live voice id.
            $this->refuseUnless($voice->voice_id !== null);
            $voice->offered = true;
        }));
    }

    public function stopOffering(AddedVoice $voice): JsonResponse
    {
        return $this->answer($this->change($voice, fn (AddedVoice $voice) => $voice->offered = false));
    }

    public function destroy(AddedVoice $voice): JsonResponse
    {
        return $this->answer($this->change($voice, fn (AddedVoice $voice) => $voice->startRemoving()));
    }

    /**
     * A sample or an audition clip, by way of a signed URL that soon stops
     * working: they are private, and an <audio> element needs byte ranges.
     */
    public function audio(AddedVoice $voice, string $take, string $clip): RedirectResponse
    {
        abort_unless(in_array($take, [$voice->take, $voice->pending_take], true), 404);

        $path = $clip === 'sample'
            ? AddedVoice::samplePath($voice->key, $take)
            : AddedVoice::auditionPath($voice->key, $take, $clip);
        $disk = Storage::disk('s3');
        abort_unless($disk->exists($path), 404);

        return redirect()
            ->away($disk->temporaryUrl($path, now()->addMinutes(self::AUDIO_URL_MINUTES)))
            ->header('Cache-Control', 'no-store, private');
    }

    /** @return array<string, mixed> */
    private function payload(AddedVoice $voice): array
    {
        return [
            'key' => $voice->key,
            'name' => $voice->name,
            'status' => $voice->status,
            'failure' => $voice->failure ? __("messages.ai_voice.added.failure.{$voice->failure}") : null,
            'offered' => $voice->offered,
            'canOffer' => $voice->voice_id !== null,
            'canReplace' => $voice->canReplace(),
            'canRetry' => $voice->canRetry(),
            // The take to accept, once there is one to listen to.
            'replacement' => $voice->hasReplacement() ? $voice->pending_take : null,
            'inProgress' => $voice->inProgress(),
            'notRemoved' => $voice->notRemoved(),
            'audio' => [
                'live' => $voice->take ? $this->audioUrls($voice, $voice->take) : null,
                'pending' => $voice->hasReplacement() ? $this->audioUrls($voice, $voice->pending_take) : null,
            ],
            'addedBy' => $voice->addedBy?->name,
            'addedAt' => $voice->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function audioUrls(AddedVoice $voice, string $take): array
    {
        $urls = [];

        foreach (['sample', ...array_keys(ClonedVoices::AUDITION_LINES)] as $clip) {
            $urls[$clip] = route('admin.added-voices.audio', [$voice, $take, $clip]);
        }

        return $urls;
    }

    private function answer(AddedVoice $voice, int $status = 200): JsonResponse
    {
        // With the queue run inline the job has already changed the row, or removed it.
        $voice = AddedVoice::with('addedBy:id,name')->find($voice->id);

        return response()->json(['voice' => $voice ? $this->payload($voice) : null], $status);
    }

    /**
     * @param  Closure(AddedVoice): mixed  $change
     */
    private function change(AddedVoice $voice, Closure $change): AddedVoice
    {
        return AddedVoice::change($voice->id, $change) ?? abort(404);
    }

    private function refuseUnless(bool $allowed): void
    {
        abort_unless($allowed, 409, __('messages.ai_voice.added.not_now'));
    }

    private function refuseIfFull(): void
    {
        if (AddedVoices::full()) {
            throw ValidationException::withMessages([
                'name' => __('messages.ai_voice.added.full', ['max' => config('added_voices.max_voices')]),
            ]);
        }
    }

    /**
     * For a name taken since it was checked, or that only the database's
     * collation holds equal to another.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function refusingTakenName(Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('messages.ai_voice.added.name_taken')]);
        }
    }

    /**
     * So two admins at once can't go past the cap.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function oneAtATime(Closure $callback): mixed
    {
        try {
            return Cache::lock('added-voices', 10)->block(5, $callback);
        } catch (LockTimeoutException) {
            abort(409, __('messages.ai_voice.added.not_now'));
        }
    }

    /**
     * Stores $file as a new take's upload, saves that take with $save, and
     * starts making it. The upload goes if the take isn't saved.
     *
     * @param  Closure(string): AddedVoice  $save
     */
    private function withUpload(UploadedFile $file, string $key, Closure $save): AddedVoice
    {
        $take = AddedVoice::newTake();
        $path = AddedVoice::uploadPath($key, $take);

        if (! Storage::disk('s3')->putFileAs(dirname($path), $file, basename($path), 'private')) {
            throw new RuntimeException("Could not store {$path}");
        }

        try {
            $voice = $save($take);
        } catch (Throwable $exception) {
            Storage::disk('s3')->delete($path);

            throw $exception;
        }

        $voice->dispatchMake();

        return $voice;
    }
}
