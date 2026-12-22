<x-mail::message>
# {{ config("app.name") }} AI Generated Summary

## <x-email-hyperlink href="{{ url('/users/' . urlencode($user->email)) }}">{{ $user->name }}</x-email-hyperlink>

## Here is your summary of last week's activity on {{ config('app.name') }}.

{{ $recipientSummary }}

## {{ __('messages.weekly_email.contributions') }}

@if(array_sum($contributions) > 0)
@foreach(array_filter($contributions) as $contribution => $count)
- **{{ __('messages.weekly_email.'.$contribution) }}:** {{ number_format($count) }}
@endforeach
@else
{{ __('messages.weekly_email.no_contributions') }}
@endif

{{ __('messages.weekly_email.all_stats', ['url' => route('dashboard')]) }}

@if(count($otherUserSummaryLinks) > 0)
## Other user summaries
@foreach($otherUserSummaryLinks as $summaryLink)
- <x-email-hyperlink href="{{ $summaryLink['url'] }}">{{ $summaryLink['name'] }}</x-email-hyperlink>
@endforeach
@endif

<x-mail::button url="{{ config('app.url') }}">
    Go To {{ config("app.name") }}
</x-mail::button>

<x-email-opt-out-footer />

Thanks and love you,<br>
{{ config('app.name') }}
</x-mail::message>
