<form method="POST" action="{{ route('academy.learner-flags.update') }}" class="mt-2 flex flex-wrap items-center gap-4 text-sm" data-checkbox-save-form data-checkbox-save-label="{{ $learnerLabel }} · learner markers">
    @csrf
    <input type="hidden" name="participant_key" value="{{ $participantKey }}">
    <input type="hidden" name="is_nspc_placer" value="0">
    <label><input type="checkbox" name="is_nspc_placer" value="1" @checked($learnerFlag?->is_nspc_placer)> NSPC placer</label>
    <input type="hidden" name="is_multi_year_nspc_placer" value="0">
    <label><input type="checkbox" name="is_multi_year_nspc_placer" value="1" @checked($learnerFlag?->is_multi_year_nspc_placer)> Multi-year NSPC placer</label>
    <input type="hidden" name="is_academy_alumnus" value="0">
    <label><input type="checkbox" name="is_academy_alumnus" value="1" @checked($learnerFlag?->is_academy_alumnus)> Academy alumna/alumnus</label>
    <button class="rounded-md border border-indigo-700 px-3 py-1 text-indigo-700">Save participant history</button>
</form>
