<?php

namespace Tests\Feature;

use App\Models\AnoLetivo;
use App\Models\Crianca;
use App\Models\Mensagem;
use App\Models\Responsavel;
use App\Models\User;
use App\Services\CriancaDeletionService;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class CriancaDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutExceptionHandling();
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_admin_can_permanently_delete_child_and_all_linked_data_and_files(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'ativo' => true]);
        $child = $this->child();
        $guardian = $child->responsavel;
        $guardian->update(['anexo_rg' => 'anexos/responsaveis/documento.pdf']);
        $guardian->contatos()->create(['tipo' => 'Celular', 'numero' => '11999999999']);
        $child->responsaveis()->attach($guardian, ['principal' => true]);
        $child->update(['anexo_excel_matricula' => 'anexos/criancas/excel/ficha.xlsx']);
        $child->moradia()->create(['endereco' => 'Rua Fictícia']);
        $child->familiares()->create(['nome' => 'Familiar Fictício']);
        $child->inscricao()->create(['status' => 'APROVADA']);
        foreach ([AnoLetivo::atual(), AnoLetivo::create(['ano' => 2030, 'status_ativo' => false])] as $year) {
            $child->matriculas()->create(['ano_letivo_id' => $year->id, 'status' => 'EM_TURMA']);
            $child->anamneses()->create(['ano_letivo_id' => $year->id, 'dados_json' => ['apelidos' => 'Teste']]);
        }
        Mensagem::create(['remetente_id' => $admin->id, 'destinatario_id' => $admin->id, 'crianca_id' => $child->id, 'mensagem' => 'Dados da criança']);
        $other = $this->child();
        $unrelated = Mensagem::create(['remetente_id' => $admin->id, 'destinatario_id' => $admin->id, 'crianca_id' => $other->id, 'mensagem' => 'Outra criança']);
        foreach (['local', 'public'] as $disk) {
            Storage::disk($disk)->put($child->anexo_excel_matricula, 'ficha fictícia');
            Storage::disk($disk)->put($guardian->anexo_rg, 'documento fictício');
        }

        $this->actingAs($admin)->delete(route('criancas.destroy', $child), ['confirmacao' => '1'])
            ->assertRedirect(route('pesquisa.index'))->assertSessionHas('success');

        $this->assertDatabaseMissing('criancas', ['id' => $child->id]);
        foreach (['matriculas', 'anamnese', 'familiares', 'moradias', 'inscricoes', 'crianca_responsavel', 'mensagens'] as $table) {
            $this->assertDatabaseMissing($table, ['crianca_id' => $child->id]);
        }
        $this->assertDatabaseMissing('responsaveis', ['id' => $guardian->id]);
        $this->assertDatabaseMissing('contatos', ['responsavel_id' => $guardian->id]);
        $this->assertDatabaseHas('criancas', ['id' => $other->id]);
        $this->assertDatabaseHas('mensagens', ['id' => $unrelated->id]);
        $this->assertDatabaseHas('logs_auditoria', ['usuario_id' => $admin->id, 'registro_id' => $child->id, 'acao' => 'Cadastro: Excluiu criança definitivamente']);
        foreach (['local', 'public'] as $disk) {
            Storage::disk($disk)->assertMissing($child->anexo_excel_matricula);
            Storage::disk($disk)->assertMissing($guardian->anexo_rg);
        }
        $this->get(route('pesquisa.index'))->assertOk()->assertDontSee($child->nome);
        $this->withExceptionHandling()->get(route('matricula.historico', $child))->assertNotFound();
    }

    public function test_shared_guardians_contacts_and_attachments_are_preserved(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'ativo' => true]);
        $child = $this->child();
        $guardian = $child->responsavel;
        $guardian->update(['anexo_rg' => 'anexos/responsaveis/compartilhado.pdf']);
        $contact = $guardian->contatos()->create(['tipo' => 'Celular', 'numero' => '11999999999']);
        $other = $this->child($guardian);
        $child->responsaveis()->attach($guardian);
        // This guardian is shared only through the pivot, not the primary guardian field.
        $pivotGuardian = Responsavel::create(['nome' => 'Outro responsável', 'email' => fake()->unique()->safeEmail(), 'telefone' => '11999999999']);
        $child->responsaveis()->attach($pivotGuardian);
        $other->responsaveis()->attach($pivotGuardian);
        $child->update(['anexo_rg' => $guardian->anexo_rg]);
        Storage::disk('local')->put($guardian->anexo_rg, 'documento compartilhado');

        $this->actingAs($admin)->delete(route('criancas.destroy', $child), ['confirmacao' => '1'])->assertSessionHas('success');

        $this->assertDatabaseHas('responsaveis', ['id' => $guardian->id]);
        $this->assertDatabaseHas('responsaveis', ['id' => $pivotGuardian->id]);
        $this->assertDatabaseHas('contatos', ['id' => $contact->id]);
        $this->assertSame($guardian->id, $other->fresh()->responsavel_id);
        $this->assertDatabaseHas('crianca_responsavel', ['crianca_id' => $other->id, 'responsavel_id' => $pivotGuardian->id]);
        Storage::disk('local')->assertExists($guardian->anexo_rg);
    }

    public function test_deletion_requires_confirmation_and_active_admin(): void
    {
        $this->withExceptionHandling();
        $child = $this->child();
        $admin = User::factory()->create(['role' => 'admin', 'ativo' => true]);
        $this->actingAs($admin)->from(route('pesquisa.index'))->delete(route('criancas.destroy', $child))
            ->assertSessionHasErrors('confirmacao');
        foreach (['triagem', 'matricula', 'saude', 'educador', 'auditor'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'ativo' => true]))
                ->delete(route('criancas.destroy', $child), ['confirmacao' => '1'])->assertRedirect(route('home'));
        }
        $admin->update(['ativo' => false]);
        $this->actingAs($admin)->delete(route('criancas.destroy', $child), ['confirmacao' => '1'])->assertRedirect(route('home'));
        Auth::logout();
        $this->delete(route('criancas.destroy', $child), ['confirmacao' => '1'])->assertRedirect(route('login'));
        $this->assertDatabaseHas('criancas', ['id' => $child->id]);
    }

    public function test_search_only_shows_deletion_controls_to_admin(): void
    {
        $child = $this->child();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'ativo' => true]))
            ->get(route('pesquisa.index'))->assertOk()->assertSee('Excluir criança')
            ->assertSee('Esta ação não pode ser desfeita.')->assertSee('name="confirmacao"', false);
        $this->actingAs(User::factory()->create(['role' => 'matricula', 'ativo' => true]))
            ->get(route('pesquisa.index'))->assertOk()->assertSee($child->nome)->assertDontSee('Excluir criança');
    }

    public function test_database_failure_rolls_back_child_and_links_and_preserves_files(): void
    {
        $child = $this->child();
        $child->update(['anexo_rg' => 'anexos/criancas/preservar.pdf']);
        $child->anamneses()->create(['ano_letivo_id' => AnoLetivo::atual()->id, 'dados_json' => ['apelidos' => 'Teste']]);
        Storage::disk('local')->put($child->anexo_rg, 'documento fictício');
        $admin = User::factory()->create(['role' => 'admin', 'ativo' => true]);
        DB::unprepared("CREATE TRIGGER fail_deletion_audit BEFORE INSERT ON logs_auditoria BEGIN SELECT RAISE(ABORT, 'Falha simulada'); END");
        try {
            app(CriancaDeletionService::class)->delete($child, $admin);
            $this->fail('A falha de auditoria deve impedir a exclusão.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('Falha simulada', $exception->getMessage());
        } finally {
            DB::unprepared('DROP TRIGGER fail_deletion_audit');
        }
        $this->assertDatabaseHas('criancas', ['id' => $child->id]);
        $this->assertDatabaseHas('responsaveis', ['id' => $child->responsavel_id]);
        $this->assertDatabaseHas('anamnese', ['crianca_id' => $child->id]);
        Storage::disk('local')->assertExists($child->anexo_rg);
    }

    public function test_attachment_failure_is_reported_after_database_deletion(): void
    {
        $child = $this->child();
        $child->update(['anexo_rg' => 'anexos/criancas/falha.pdf']);
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('exists')->with($child->anexo_rg)->once()->andReturn(true);
        $disk->shouldReceive('delete')->with($child->anexo_rg)->once()->andReturn(false);
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);

        $this->actingAs(User::factory()->create(['role' => 'admin', 'ativo' => true]))
            ->delete(route('criancas.destroy', $child), ['confirmacao' => '1'])
            ->assertRedirect(route('pesquisa.index'))->assertSessionHas('error');
        $this->assertDatabaseMissing('criancas', ['id' => $child->id]);
    }

    private function child(?Responsavel $guardian = null): Crianca
    {
        $guardian ??= Responsavel::create(['nome' => 'Responsável fictício', 'email' => fake()->unique()->safeEmail(), 'telefone' => '11999999999']);

        return Crianca::create([
            'responsavel_id' => $guardian->id, 'nome' => 'Criança '.fake()->unique()->numerify('#####'),
            'data_nascimento' => '2018-01-01', 'status' => 'PREENCHER',
        ]);
    }
}
