@foreach ($columns as $key => $label)
    <td>@switch($key)
        @case('index') {{ $index }} @break
        @case('number') {{ $row['number'] ?? '—' }} @break
        @case('name') {{ $row['name'] }} @break
        @case('role') {{ $row['role'] }}@if ($row['category_code']) · {{ $row['category_code'] }}@endif @break
        @case('division') {{ $row['division'] }} @break
        @case('school') {{ $row['school'] }} @break
        @case('school_paper') {{ $row['school_paper'] ?: '—' }} @break
    @endswitch</td>
@endforeach
