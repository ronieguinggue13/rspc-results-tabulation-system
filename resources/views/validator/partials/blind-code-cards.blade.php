@if ($codes->isEmpty())
    <p>No blind codes are available for this phase.</p>
@else
    <table class="blind-code-cards" aria-label="Cut-out blind codes in division order">
        <tbody>
            @foreach ($codes->chunk(3) as $row)
                <tr>
                    @foreach ($row as $code)
                        <td>
                            <span class="sequence">{{ $loop->parent->index * 3 + $loop->iteration }}</span>
                            <strong>{{ $code->code }}</strong>
                        </td>
                    @endforeach
                    @for ($empty = $row->count(); $empty < 3; $empty++)
                        <td class="empty-cell" aria-hidden="true"></td>
                    @endfor
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
