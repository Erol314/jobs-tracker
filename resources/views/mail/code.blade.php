<x-mail::message>
# Your code

<x-mail::panel>
<span style="font-size: 28px; font-weight: bold; letter-spacing: 6px;">{{ $code }}</span>
</x-mail::panel>

Type it into the page that asked for it. It works once, for {{ $minutes }} minutes.

Nobody from {{ config('app.name') }} will ever ask you for this code. If you did not ask for it, ignore this email:
without the code, nobody gets in.
</x-mail::message>
