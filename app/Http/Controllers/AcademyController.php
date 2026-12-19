<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\AuditLog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AcademyController extends Controller
{
    private const LOGO_KEY = 'academy_logo';

    public function index(): View
    {
        return view('academy.index', [
            'hasLogo' => AppSetting::query()->find(self::LOGO_KEY) !== null,
        ]);
    }

    public function uploadLogo(Request $request): RedirectResponse
    {
        $request->validate([
            'logo' => ['required', 'image', 'mimes:png,jpg,jpeg', 'max:2048', 'dimensions:max_width=4096,max_height=4096'],
        ]);

        $path = $request->file('logo')->store('academy/logos', 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['logo' => 'The logo could not be stored. Please try again.']);
        }

        try {
            DB::transaction(function () use ($path, $request): void {
                AppSetting::query()->updateOrCreate(['key' => self::LOGO_KEY], ['value' => ['path' => $path]]);
                AuditLog::create([
                    'user_id' => $request->user()->id,
                    'action' => 'updated_academy_logo',
                    'model' => AppSetting::class,
                    'model_id' => self::LOGO_KEY,
                    'old' => null,
                    'new' => ['uploaded' => true],
                    'ip' => (string) $request->ip(),
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return back()->with('status', 'Academy logo uploaded.');
    }

    public function logo(): BinaryFileResponse
    {
        $path = AppSetting::query()->findOrFail(self::LOGO_KEY)->value['path'];
        abort_unless(Storage::disk('local')->exists($path), 404);

        $response = response()->file(Storage::disk('local')->path($path), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
