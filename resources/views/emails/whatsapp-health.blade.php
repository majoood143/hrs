<x-mail::message>
@if ($state->isFault())
# {{ __('admin_whatsapp.health.alert.down_title') }}

**{{ $state->label() }}**

{{ $state->advice() }}
@else
# {{ __('admin_whatsapp.health.alert.up_title') }}

{{ __('admin_whatsapp.health.alert.up_body') }}
@endif

<x-mail::button :url="$url">
{{ __('admin_whatsapp.health.alert.button') }}
</x-mail::button>
</x-mail::message>
