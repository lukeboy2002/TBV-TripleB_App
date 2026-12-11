{{--@props(['size' => 'h-14 w-14'])--}}

{{--<div {{ $attributes->class(["flex items-center justify-center rounded-2xl border-2 border-blue text-blue", $size]) }}>--}}
{{--    <svg viewBox="0 0 48 48" class="h-[72%] w-[72%]" fill="none" stroke="currentColor" stroke-width="2.8" aria-hidden="true">--}}
{{--        <path d="M24 4 44 40H4L24 4Z" stroke-linejoin="round"/>--}}
{{--        <circle cx="24" cy="27" r="10" fill="#f8fafc" stroke="#f8fafc"/>--}}
{{--        <text x="24" y="31" text-anchor="middle" font-size="12" font-weight="900" fill="#071321" stroke="none">8</text>--}}
{{--    </svg>--}}
{{--</div>--}}
<div class="focus:outline-none">
    <img class="lg:block max-h-14 w-auto" src="{{ Storage::disk('tripleb')->url('assets/TripleB_white.png') }}" alt="TripleB">
</div>
