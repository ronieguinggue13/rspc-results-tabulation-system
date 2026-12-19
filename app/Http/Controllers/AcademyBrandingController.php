<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Services\AcademyBrandingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AcademyBrandingController extends Controller
{
    public function upload(Request $request, string $asset): RedirectResponse
    {
        $config = AcademyBrandingService::ASSETS[$asset] ?? abort(404);
        $request->validate([
            'image' => ['required', 'image', 'mimes:png,jpg,jpeg', 'max:2048', 'dimensions:max_width=4096,max_height=4096'],
        ]);
        $path = $request->file('image')->store('academy/branding', 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['image' => 'The image could not be stored. Please try again.']);
        }

        try {
            DB::transaction(function () use ($path, $request, $config): void {
                AppSetting::query()->updateOrCreate(['key' => $config['key']], ['value' => ['path' => $path]]);
                AuditLog::create([
                    'user_id' => $request->user()->id,
                    'action' => 'updated_academy_branding',
                    'model' => AppSetting::class,
                    'model_id' => $config['key'],
                    'old' => null,
                    'new' => ['uploaded' => true],
                    'ip' => (string) $request->ip(),
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return back()->with('status', $config['label'].' uploaded.');
    }

    public function show(string $asset): BinaryFileResponse
    {
        $config = AcademyBrandingService::ASSETS[$asset] ?? abort(404);
        $path = AppSetting::query()->findOrFail($config['key'])->value['path'];
        abort_unless(Storage::disk('local')->exists($path), 404);
        $response = response()->file(Storage::disk('local')->path($path), ['X-Content-Type-Options' => 'nosniff']);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
