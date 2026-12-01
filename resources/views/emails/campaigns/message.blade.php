<x-mail::message>
# {{ $campaign->localized('title') }}

@if(filled($campaign->localized('body')))
{{ $campaign->localized('body') }}
@endif

@if($url)
<x-mail::button :url="$url">
{{ __('account.campaign_mail.button') }}
</x-mail::button>
@endif

<small>{{ __('account.campaign_mail.footer') }}</small>
</x-mail::message>
