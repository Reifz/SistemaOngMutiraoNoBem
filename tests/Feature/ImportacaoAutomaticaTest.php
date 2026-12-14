<?php

namespace Tests\Feature;

use App\Models\Anamnese;
use App\Models\AnoLetivo;
use App\Models\Crianca;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FichaExcelFactory;
use Tests\TestCase;

class ImportacaoAutomaticaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => 'admin', 'ativo' => true]));
    }

    private function enviar(array $matricula = [], array $anamnese = [])
    {
        return $this->from(route('importacao.criancas.index'))->post(route('importacao.criancas.store'), [
            'ano_letivo_id' => AnoLetivo::atual()->id, 'periodo' => 'Manha',
            'arquivo' => FichaExcelFactory::arquivo($matricula, $anamnese),
        ]);
    }

    public function test_single_upload_imports_automatically_without_review_and_keeps_the_original(): void
    {
        $this->get(route('importacao.criancas.index'))->assertOk()->assertSee('Importar ficha')->assertDontSee('Ler e revisar');
        $this->enviar(['S23' => '1.000.00', 'S24' => '2.500.00', 'J24' => '02/09²2009'], ['AO9' => 'o9/o2/2o24'])
            ->assertSessionHasNoErrors()->assertRedirect(route('importacao.criancas.index'))->assertSessionHas('importacao');
        $child = Crianca::firstOrFail();
        $this->assertSame('1000.00', $child->familiares[0]->renda);
        $this->assertSame('2500.00', $child->familiares[1]->renda);
        $this->assertSame('2009-09-02', $child->familiares[1]->data_nascimento->format('Y-m-d'));
        $this->assertSame('2024-02-09', Anamnese::first()->dados_json['data_preenchimento']);
        $this->assertSame('1.000.00', $child->dados_importacao['originais']['family.0.renda']['original']);
        $this->assertSame('2.500.00', $child->dados_importacao['originais']['family.1.renda']['original']);
        Storage::disk('local')->assertExists($child->anexo_excel_matricula);
        $this->assertSame([], Storage::disk('local')->allFiles('importacoes/revisoes'));
        $this->assertDatabaseCount('criancas', 1);
        $this->assertDatabaseCount('matriculas', 1);
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('importacao.criancas.revisao'));
    }

    public function test_known_interpretations_are_automatic_and_preserved_in_encrypted_history(): void
    {
        $this->enviar(['M10' => 'Pai: NÃO DECLARADO', 'N24' => 'CRECHE'], ['AR30' => 'AVÓ', 'AJ36' => 'MADRASTA'])
            ->assertSessionHasNoErrors();
        $child = Crianca::firstOrFail();
        $this->assertTrue($child->familiares[1]->estuda);
        $this->assertCount(1, $child->responsaveis);
        $answers = Anamnese::first()->dados_json;
        $this->assertStringContainsString('outros', $answers['responsavel_rotina']);
        $this->assertSame('AVÓ', $answers['responsavel_rotina_outros']);
        $this->assertStringContainsString('outro', $answers['situacao_pais']);
        $this->assertSame('MADRASTA', $answers['situacao_pais_outros']);
        $report = $child->dados_importacao;
        $this->assertNotEmpty($report['decisoes']);
        foreach ($report['decisoes'] as $decision) $this->assertSame('automatico', $decision['acao']);
        $this->assertStringNotContainsString('NÃO DECLARADO', DB::table('criancas')->value('dados_importacao'));
        $child->update(['escola' => 'Escola atualizada']);
        $this->assertSame($report, $child->fresh()->dados_importacao);
        $this->get(route('matricula.historico', $child))->assertOk()->assertSee('Relatório da importação');
    }

    public function test_invalid_required_date_still_rolls_back_without_creating_a_review(): void
    {
        $this->enviar(['F5' => 'Data de Nascimento: 31/o2/2020'])->assertSessionHasErrors('arquivo');
        foreach (['criancas', 'responsaveis', 'familiares', 'matriculas', 'anamnese', 'inscricoes', 'logs_auditoria'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_repeated_upload_does_not_duplicate_an_automatically_imported_child(): void
    {
        $this->enviar(['S23' => '2.000.00'])->assertSessionHasNoErrors();
        $this->enviar(['S23' => '2.000.00'])->assertSessionHasErrors('arquivo');
        $this->assertDatabaseCount('criancas', 1);
        $this->assertDatabaseCount('matriculas', 1);
        $this->assertCount(1, Storage::disk('local')->files('importacoes/criancas'));
    }

    public function test_bpc_follows_explicit_yes_and_keeps_other_benefit_as_a_private_observation(): void
    {
        $original = 'Recebe Benefício de Prestação Continuada? ( ) Não. ( X ) Sim, qual? ( ) Idoso ( ) Pessoa com deficiência ( X ) Outro: AUXÍLIO DOENÇA';
        $this->enviar(['B44' => $original])->assertSessionHasNoErrors()->assertRedirect(route('importacao.criancas.index'));
        $child = Crianca::firstOrFail();
        $this->assertTrue($child->responsavel->recebe_bpc);
        $source = $child->dados_importacao['originais']['guardian.recebe_bpc'];
        $this->assertSame($original, $source['original']);
        $this->assertSame('AUXÍLIO DOENÇA', $source['observacao']);
        $this->assertTrue($child->dados_importacao['adotados']['guardian']['recebe_bpc']);
        $this->assertStringNotContainsString('AUXÍLIO DOENÇA', DB::table('criancas')->value('dados_importacao'));
        $this->get(route('matricula.historico', $child))->assertOk()->assertSee('AUXÍLIO DOENÇA');
    }

    public function test_bpc_other_does_not_invent_yes_and_conflicting_yes_no_still_blocks(): void
    {
        foreach ([
            'Recebe Benefício de Prestação Continuada? ( ) Não ( ) Sim (X) Outro: AUXÍLIO DOENÇA',
            'Recebe Benefício de Prestação Continuada? (X) Não (X) Sim (X) Outro: AUXÍLIO DOENÇA',
        ] as $original) {
            $this->enviar(['B44' => $original])->assertSessionHasErrors('arquivo');
        }
        $this->assertDatabaseCount('criancas', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}
