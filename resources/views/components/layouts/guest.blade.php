@props([
    'title' => null,
    'maxWidth' => 'md',
])

@include('layouts.guest', [
    'title' => $title,
    'maxWidth' => $maxWidth,
    'slot' => $slot,
])
