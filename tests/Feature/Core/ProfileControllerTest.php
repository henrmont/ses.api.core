<?php

use App\Models\Module;
use App\Models\User;
use App\Services\ProfileService;
use Illuminate\Support\Facades\Http;

function nextModelId(string $modelClass): int
{
    return ((int) $modelClass::max('id')) + 1;
}

function createTestModule(array $attributes = []): Module
{
    return Module::forceCreate(array_merge([
        'id' => nextModelId(Module::class),
        'name' => 'Módulo Teste',
        'url' => '/modulo-teste',
    ], $attributes));
}

function createTestUser(array $attributes = []): User
{
    return User::factory()->create(array_merge([
        'id' => nextModelId(User::class),
        'is_valid' => true,
    ], $attributes));
}

function actingAsViaAuthApi(User $user)
{
    Http::fake([
        '*/api/auth/me' => Http::response([
            'id' => $user->id,
        ], 200),
    ]);

    return test()->withToken('test-jwt-token');
}

describe('Rotas de perfil da api.core', function () {
    it('bloqueia acesso com 400 quando a validação em /api/auth/me falha', function () {
        Http::fake([
            '*/api/auth/me' => Http::response([
                'message' => 'Unauthenticated.',
            ], 401),
        ]);

        $module = createTestModule();

        $this->patchJson("/api/core/change/profile/module/{$module->id}")
            ->assertStatus(400)
            ->assertJson(['error' => 'API request failed']);

        $this->patchJson('/api/core/change/profile/image', ['image' => 'avatar.png'])
            ->assertStatus(400)
            ->assertJson(['error' => 'API request failed']);

        $this->patchJson('/api/core/change/profile/info', ['name' => 'Novo Nome'])
            ->assertStatus(400)
            ->assertJson(['error' => 'API request failed']);
    });

    it('altera o module_id do usuário autenticado em PATCH /api/core/change/profile/module/{module}', function () {
        $module = createTestModule();
        $user = createTestUser();

        actingAsViaAuthApi($user)
            ->patchJson(route('core.change-module', ['module' => $module->id]))
            ->assertOk();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'module_id' => $module->id,
        ]);
    });

    it('retorna 404 ao tentar alterar módulo com ID inexistente', function () {
        $user = createTestUser();

        actingAsViaAuthApi($user)
            ->patchJson('/api/core/change/profile/module/999999')
            ->assertNotFound();
    });

    it('altera a imagem do usuário autenticado em PATCH /api/core/change/profile/image', function () {
        $user = createTestUser([
            'image' => 'antiga.png',
        ]);

        actingAsViaAuthApi($user)
            ->patchJson(route('core.change-image'), [
                'image' => 'nova-imagem.png',
            ])
            ->assertOk()
            ->assertJson([
                'message' => 'Imagem alterada com sucesso.',
            ]);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'image' => 'nova-imagem.png',
        ]);
    });

    it('altera o nome do usuário autenticado em PATCH /api/core/change/profile/info', function () {
        $user = createTestUser([
            'name' => 'Nome Antigo',
        ]);

        actingAsViaAuthApi($user)
            ->patchJson(route('core.change-info'), [
                'name' => 'Nome Atualizado',
            ])
            ->assertOk()
            ->assertJson([
                'message' => 'Perfil alterado com sucesso.',
            ]);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Nome Atualizado',
        ]);
    });

    it('retorna 400 quando ocorre exceção no ProfileService', function () {
        $module = createTestModule();
        $user = createTestUser();

        actingAsViaAuthApi($user);

        $this->partialMock(ProfileService::class, function ($mock) {
            $mock->shouldReceive('changeProfileModule')
                ->once()
                ->andReturn(response()->json(['message' => 'Erro ao atualizar módulo'], 400));
        });

        $this->patchJson(route('core.change-module', ['module' => $module->id]))
            ->assertStatus(400)
            ->assertJson(['message' => 'Erro ao atualizar módulo']);
    });
});