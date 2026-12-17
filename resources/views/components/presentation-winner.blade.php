@props(['result'])

@php($entry = $result->contestant)
<div class="winner">
    <div class="winner-name">{{ $entry->full_name }}</div>
    @if ($entry->station_name)
        <div class="winner-detail">{{ $entry->station_name }}</div>
    @endif
    @if ($entry->school_paper_name)
        <div class="winner-detail">{{ $entry->school_paper_name }}</div>
    @endif
    @if ($entry->school)
        <div class="winner-detail">School: {{ $entry->school }}</div>
    @endif
    @if ($entry->coach)
        <div class="winner-detail">Coach / School Paper Adviser: {{ $entry->coach }}</div>
    @endif
    @if ($entry->school_head)
        <div class="winner-detail">School Head: {{ $entry->school_head }}</div>
    @endif
    @if ($entry->teamMembers->isNotEmpty())
        <div class="members">
            @foreach ($entry->teamMembers as $member)
                <div>{{ $member->name }}@if ($member->school ?: $entry->school) <span>· {{ $member->school ?: $entry->school }}</span>@endif</div>
            @endforeach
        </div>
    @endif
    <div class="winner-division">{{ $entry->division->name }} ({{ $entry->division->code }})</div>
</div>
