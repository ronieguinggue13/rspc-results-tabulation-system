@props(['type', 'lens', 'publication', 'phase' => false])

<div class="mt-2 text-xs text-gray-600">
    {{ $publication ? ($publication->public_access ? 'Published · Public access open' : 'Published · Presenter only') : 'Not published' }}
    @if ($publication)
        <span class="block">Published standings are a snapshot. Unpublish and publish again to refresh.</span>
    @endif
</div>
@role('super_admin|RTWG_admin')
    <div class="mt-2 flex flex-wrap gap-2">
        @foreach ($publication ? [$publication->public_access ? 'close' : 'open', 'unpublish'] : ['publish'] as $action)
            <form method="POST" action="{{ route('admin.standings.publication') }}">
                @csrf
                <input type="hidden" name="dashboard_type" value="{{ $type }}">
                <input type="hidden" name="lens" value="{{ $lens }}">
                <input type="hidden" name="action" value="{{ $action }}">
                <input type="hidden" name="confirmed" value="1">
                <button type="submit"
                        onclick="return confirm('{{ match ($action) { 'publish' => $phase ? 'Publish verified phase standings to presenters? Public access remains closed.' : 'Publish locked-contest standings to presenters? Public access remains closed.', 'open' => 'Open these standings to the public?', 'close' => 'Close public access to these standings?', default => 'Unpublish these standings?' } }}')"
                        class="rounded-md border border-indigo-700 px-3 py-1 text-xs font-medium text-indigo-700">
                    {{ match ($action) { 'publish' => 'Publish to presenters', 'open' => 'Open public access', 'close' => 'Close public access', default => 'Unpublish' } }}
                </button>
            </form>
        @endforeach
    </div>
@endrole
