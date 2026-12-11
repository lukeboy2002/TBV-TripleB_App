@props(['user', 'size' => 'h-10 w-10'])

@if ($url = $user->avatarUrl())
    <img src="{{ $url }}" alt="{{ $user->displayName() }}" {{ $attributes->class(["shrink-0 rounded-full object-cover", $size]) }}>
@else
    <span {{ $attributes->class(["flex shrink-0 items-center justify-center rounded-full bg-panel2 text-sm font-bold text-muted", $size]) }}>
        {{ $user->initials() }}
    </span>
@endif
