<x-mail::message>
# Stale Page Cleanup

Pages created before **{{ $report['cutoffDate'] }}** with a read score below
{{ $report['readScoreThreshold'] }} were removed. Read score is weighted by page
age rather than a plain view count, so this is roughly "viewed at most once".

<x-mail::table>
| Deleted | Count |
| :------ | ----: |
| Pages | {{ number_format($report['deletedPages']) }} |
| Page assets (s3) | {{ number_format($report['deletedAssets']) }} |
| Empty books | {{ number_format($report['deletedBooks']) }} |
| {{ __('messages.media_report.pruned_voice_clips') }} | {{ number_format($report['media']['ai_voice_clip']['deleted']) }} |
</x-mail::table>

The cleanup finished in {{ $report['duration'] }} seconds.

## {{ __('messages.media_report.heading') }}

<x-mail::table>
| {{ __('messages.media_report.kind') }} | {{ __('messages.media_report.added') }} | {{ __('messages.media_report.deleted') }} |
| :------ | ----: | ----: |
@foreach ($report['media'] as $kind => $change)
| {{ __('messages.media_report.'.$kind) }} | {{ number_format($change['added']) }} | {{ number_format($change['deleted']) }} |
@endforeach
</x-mail::table>

@if (! empty($report['aiVoice']))
## {{ __('messages.ai_voice.usage_heading') }}

<x-mail::table>
| {{ __('messages.ai_voice.usage_metric') }} | {{ __('messages.ai_voice.usage_value') }} |
| :------ | ----: |
| {{ __('messages.ai_voice.usage_characters') }} | {{ number_format($report['aiVoice']['characters']) }} |
| {{ __('messages.ai_voice.usage_cost') }} | ${{ number_format($report['aiVoice']['cost'], 2) }} |
| {{ __('messages.ai_voice.usage_hit_rate') }} | {{ $report['aiVoice']['hitRate'] === null ? '—' : number_format($report['aiVoice']['hitRate'] * 100, 1).'%' }} |
</x-mail::table>
@endif

<x-mail::button url="{{ config('app.url') }}">
    Go To {{ config("app.name") }}
</x-mail::button>
</x-mail::message>
