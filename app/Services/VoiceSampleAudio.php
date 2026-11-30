<?php

namespace App\Services;

use App\Exceptions\VoiceSampleUnreadable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * The ffmpeg work on an added voice's sample: how long it really is, and
 * turning it into the recording that is uploaded.
 */
class VoiceSampleAudio
{
    private const TIMEOUT_SECONDS = 60;

    private const MEASURE_RATE = 8000;

    /**
     * Seconds of audio in the file at $path, or null when there are none to
     * read. Decoded and counted, as a browser's WebM recording doesn't say
     * how long it is. Stops counting just past the longest sample kept.
     */
    public function seconds(string $path): ?float
    {
        $process = $this->ffmpeg($path, [
            '-t', (string) ($this->maxSeconds() + 1),
            '-ac', '1', '-ar', (string) self::MEASURE_RATE, '-f', 's16le', 'pipe:1',
        ]);

        $bytes = strlen($process->getOutput());

        // Two bytes to a sample.
        return $process->isSuccessful() && $bytes > 0 ? $bytes / (self::MEASURE_RATE * 2) : null;
    }

    /**
     * Writes the recording at $from to $to as 24 kHz mono WAV, as the
     * committed references are, trimmed to the longest sample kept.
     *
     * @throws VoiceSampleUnreadable
     */
    public function toWav(string $from, string $to): void
    {
        $process = $this->ffmpeg($from, [
            '-t', (string) $this->maxSeconds(),
            '-ac', '1', '-ar', '24000', '-c:a', 'pcm_s16le', '-map_metadata', '-1', '-f', 'wav', $to,
        ]);

        if (! $process->isSuccessful() || ! is_file($to)) {
            throw new VoiceSampleUnreadable('Could not convert the voice sample to WAV.');
        }
    }

    /**
     * @param  list<string>  $output
     */
    private function ffmpeg(string $input, array $output): Process
    {
        $process = new Process([
            config('laravel-ffmpeg.ffmpeg.binaries', 'ffmpeg'),
            '-nostdin', '-hide_banner', '-loglevel', 'error', '-y',
            // An upload must not be able to name other files or URLs to read.
            '-protocol_whitelist', 'file,pipe',
            '-i', $input, '-vn', ...$output,
        ]);
        $process->setTimeout(self::TIMEOUT_SECONDS);

        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            // Nothing this short takes that long to decode: unsuccessful.
        }

        // Not found, or not executable: ours, not the recording's.
        if (in_array($process->getExitCode(), [126, 127], true)) {
            throw new RuntimeException('ffmpeg could not be run');
        }

        if (! $process->isSuccessful()) {
            Log::warning('Voice sample: ffmpeg failed', [
                'exit' => $process->getExitCode(),
                'error' => mb_substr($process->getErrorOutput(), 0, 500),
            ]);
        }

        return $process;
    }

    private function maxSeconds(): int
    {
        return (int) config('added_voices.max_seconds');
    }
}
