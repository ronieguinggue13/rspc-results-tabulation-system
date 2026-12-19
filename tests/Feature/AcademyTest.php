<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AcademyTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_upload_and_view_academy_logo(): void
    {
        Storage::fake('local');
        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('registrar', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $registrar = User::factory()->create();
        $registrar->assignRole('registrar');

        $this->get(route('academy.index'))->assertRedirect(route('login'));
        $this->actingAs($registrar)->get(route('academy.index'))->assertForbidden();
        $this->post(route('academy.logo.upload'), ['logo' => UploadedFile::fake()->image('logo.png')])->assertForbidden();
        $this->actingAs($admin)->get(route('academy.index'))
            ->assertOk()->assertSee('Caraga Regional Journalism Academy')->assertSee('No academy logo');
        $this->post(route('academy.logo.upload'), ['logo' => UploadedFile::fake()->createWithContent('logo.txt', 'not an image')])
            ->assertSessionHasErrors('logo');
        $this->post(route('academy.logo.upload'), ['logo' => UploadedFile::fake()->image('logo.png')])
            ->assertSessionHasNoErrors();

        $path = AppSetting::query()->findOrFail('academy_logo')->value['path'];
        Storage::disk('local')->assertExists($path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'updated_academy_logo', 'model_id' => 'academy_logo']);
        $this->get(route('academy.index'))->assertSee(route('academy.logo'));
        $this->get(route('academy.logo'))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($registrar)->get(route('academy.logo'))->assertForbidden();
    }
}
