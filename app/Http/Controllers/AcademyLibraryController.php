<?php

namespace App\Http\Controllers;

use App\Models\AcademyLibraryItem;
use App\Models\AuditLog;
use App\Models\Contestant;
use App\Services\AcademyLocalAiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AcademyLibraryController extends Controller
{
    public function index(): Response
    {
        $winners = Contestant::query()->where('full_name', '!=', 'NO ENTRY')
            ->whereHas('finalResult', fn ($query) => $query->where('final_rank', 1)->where('is_disqualified', false))
            ->with(['contest.category', 'division'])->orderBy('full_name')->get();

        return response()->view('academy.library.index', [
            'items' => AcademyLibraryItem::query()->with('contestant.contest.category')->latest()->get(),
            'winners' => $winners,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['resource', 'winner', 'score_sheet'])],
            'title' => ['required', 'string', 'max:200'],
            'contestant_id' => ['nullable', 'required_if:kind,winner', 'prohibited_unless:kind,winner', 'integer', 'exists:contestants,id'],
            'file' => ['required', 'file', 'mimes:pdf,png,jpg,jpeg', 'max:10240'],
        ]);
        if ($data['kind'] === 'winner' && ! Contestant::query()->whereKey($data['contestant_id'])
            ->where('full_name', '!=', 'NO ENTRY')
            ->whereHas('finalResult', fn ($query) => $query->where('final_rank', 1)->where('is_disqualified', false))
            ->exists()) {
            throw ValidationException::withMessages(['contestant_id' => 'Select an eligible rank 1 winner.']);
        }
        $path = $request->file('file')->store('academy-library', 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['file' => 'The file could not be stored.']);
        }
        try {
            DB::transaction(function () use ($data, $path, $request): void {
                $item = AcademyLibraryItem::create([
                    'kind' => $data['kind'], 'title' => $data['title'], 'path' => $path,
                    'contestant_id' => $data['contestant_id'] ?? null, 'uploaded_by' => $request->user()->id,
                ]);
                AuditLog::create([
                    'user_id' => $request->user()->id, 'action' => 'uploaded_academy_library_item',
                    'model' => AcademyLibraryItem::class, 'model_id' => (string) $item->id,
                    'old' => null, 'new' => ['kind' => $item->kind, 'contestant_id' => $item->contestant_id],
                    'ip' => (string) $request->ip(),
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return back()->with('status', 'Library file uploaded.');
    }

    public function download(AcademyLibraryItem $item): BinaryFileResponse
    {
        abort_unless(Storage::disk('local')->exists($item->path), 404);
        $response = response()->download(Storage::disk('local')->path($item->path), 'library-item-'.$item->id.'.'.pathinfo($item->path, PATHINFO_EXTENSION), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    public function inspect(Request $request, AcademyLibraryItem $item, AcademyLocalAiService $ai): RedirectResponse
    {
        abort_unless(in_array($item->kind, ['winner', 'score_sheet'], true), 422);
        if ($item->kind === 'winner' && (! $item->contestant_id || ! Contestant::query()->whereKey($item->contestant_id)
            ->where('full_name', '!=', 'NO ENTRY')
            ->whereHas('finalResult', fn ($query) => $query->where('final_rank', 1)->where('is_disqualified', false))
            ->exists())) {
            return back()->withErrors(['analysis' => 'This output no longer belongs to a current eligible rank 1 winner.']);
        }
        $oldFolder = null;
        $newFolder = null;
        try {
            $analysis = $ai->inspect($item);
            $newFolder = $analysis['folder'];
            DB::transaction(function () use ($item, $analysis, $request, &$oldFolder): void {
                $item = AcademyLibraryItem::query()->lockForUpdate()->findOrFail($item->id);
                $oldFolder = $item->analysis['folder'] ?? null;
                $item->update(['analysis' => $analysis]);
                AuditLog::create([
                    'user_id' => $request->user()->id, 'action' => 'analyzed_academy_library_item',
                    'model' => AcademyLibraryItem::class, 'model_id' => (string) $item->id,
                    'old' => null, 'new' => ['pages' => count($analysis['pages']), 'review_required' => true],
                    'ip' => (string) $request->ip(),
                ]);
            });
        } catch (\Throwable $exception) {
            if ($newFolder && ! Storage::disk('local')->deleteDirectory($newFolder)) {
                Log::warning('Could not remove failed Academy AI pages.', ['item_id' => $item->id]);
            }
            Log::warning('Local Academy AI processing failed.', ['item_id' => $item->id, 'error_type' => $exception::class]);

            $reason = $exception::class === \RuntimeException::class
                ? $exception->getMessage()
                : 'Check that Ollama, both models and Poppler are available and the file is readable.';

            return back()->withErrors(['analysis' => 'Local processing failed. '.$reason.' No official scores were changed.']);
        }
        if ($oldFolder && ! Storage::disk('local')->deleteDirectory($oldFolder)) {
            Log::warning('Could not remove previous Academy AI pages.', ['item_id' => $item->id]);
        }

        return back()->with('status', 'AI analysis generated for manual review. Official results were not changed.');
    }

    public function page(AcademyLibraryItem $item, int $page): BinaryFileResponse
    {
        $data = collect($item->analysis['pages'] ?? [])->firstWhere('page', $page);
        abort_unless($data && Storage::disk('local')->exists($data['path']), 404);
        $response = response()->file(Storage::disk('local')->path($data['path']), [
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
