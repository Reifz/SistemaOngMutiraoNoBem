<?php

namespace Tests\Feature;

use App\Models\Anamnese;
use App\Models\AnoLetivo;
use App\Models\Crianca;
use App\Models\LogAuditoria;
use App\Models\Responsavel;
use App\Models\Turma;
use App\Models\User;
use App\Services\Importacao\LeitorFichaExcel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\FichaExcelFactory;
use Tests\TestCase;

class ImportacaoCriancaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => 'admin', 'ativo' => true]));
    }

    private function enviar(?UploadedFile $file = null, ?AnoLetivo $year = null)
    {
        $response = $this->from(route('importacao.criancas.index'))->post(route('importacao.criancas.store'), [
            'ano_letivo_id' => ($year ?? AnoLetivo::atual())->id, 'periodo' => 'Manha',
            'arquivo' => $file ?? FichaExcelFactory::arquivo(),
        ]);
        return $response;
    }

    public function test_complete_import_maps_data_and_preserves_private_original_and_audit(): void
    {
        $this->withoutExceptionHandling();
        $file = FichaExcelFactory::arquivo();
        $original = file_get_contents($file->getRealPath());
        $start = microtime(true);
        $this->enviar($file)->assertSessionHasNoErrors()->assertSessionHas('importacao');
        $elapsed = microtime(true) - $start;
        $feedback = $this->get(route('importacao.criancas.index'))->assertOk()
            ->assertSee('Cadastro importado com sucesso!')
            ->assertSee('Ver informações para conferir')
            ->assertSee('Certidão de nascimento');
        $document = new \DOMDocument;
        $document->loadHTML($feedback->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $this->assertSame(0, (new \DOMXPath($document))->query('//details[@open]')->length);
        $child = Crianca::firstOrFail();
        $this->assertSame('01234567890', $child->cpf);
        $this->assertSame('00123456789', $child->responsavel->cpf);
        $this->assertSame('ANAMNESE_CONCLUIDA', $child->status);
        $this->assertSame('IMPORTACAO_EXCEL', $child->matriculas()->first()->origem);
        $this->assertNull($child->turma_id);
        $this->assertSame('2024-10-09', $child->matriculas()->first()->data_matricula->format('Y-m-d'));
        $this->assertTrue($child->created_at->isToday());
        $this->assertCount(2, $child->responsaveis);
        $this->assertCount(2, $child->familiares);
        $this->assertSame('2020-05-10', $child->familiares[0]->data_nascimento->format('Y-m-d'));
        $this->assertSame('2023-08-31', $child->familiares[1]->data_nascimento->format('Y-m-d'));
        $this->assertSame('1500.25', $child->familiares[0]->renda);
        $this->assertNull($child->familiares[1]->renda);
        $this->assertSame('01234567', $child->moradia->cep);
        $this->assertSame('Alugada', $child->moradia->condicao_moradia);
        $this->assertNull($child->responsavel->email);
        $this->assertNull($child->responsavel->consentimento_lgpd);
        $this->assertCount(2, $child->responsavel->contatos);
        $answers = Anamnese::firstOrFail()->dados_json;
        $this->assertSame('Não', $answers['apelidos']);
        $this->assertSame('mae', $answers['responsavel_rotina']);
        $this->assertSame('nao', $answers['frequentou_educacao_infantil']);
        $this->assertSame('Não gosta de barulho, mas participa.', $answers['comportamento_escola']);
        $this->assertSame('Participa das atividades com os colegas.', $answers['queixas_problemas_escola']);
        $this->assertSame(['Coragem', 'Distração'], $answers['caracteristicas_crianca']);
        $this->assertSame(['Fala'], $answers['dificuldades_especificas']);
        $this->assertSame('Fonoaudiologia', $answers['tratamento_especializado']);
        $this->assertSame('2024-10-10', $answers['data_preenchimento']);
        $this->assertStringNotContainsString('Fonoaudiologia', DB::table('anamnese')->value('dados_json'));
        $this->assertSame($original, Storage::disk('local')->get($child->anexo_excel_matricula));
        $audit = LogAuditoria::firstOrFail();
        $this->assertSame(auth()->id(), $audit->usuario_id);
        $this->assertTrue($audit->data_hora->isToday());
        $this->assertGreaterThan(0, json_decode($audit->detalhes, true)['quantidade_avisos']);
        $this->get(route('matricula.historico', $child))->assertOk()->assertSee('Importação Excel')->assertSee('Anamnese 2026');
        $this->get(route('matricula.show', [$child, 'ano_letivo_id' => AnoLetivo::atual()->id]))->assertOk()->assertSee('Escola Fictícia');
        $this->get(route('anamnese.show', $child))->assertOk()->assertSee('Fonoaudiologia');
        $this->get(route('triagem.onlyRead', $child))->assertOk()->assertSee('Criança Fictícia Silva')
            ->assertSee('Cadastro importado de uma ficha Excel')
            ->assertSee('Ver detalhes da importação');
        $this->get(route('anexos.show', ['crianca', $child->id, 'anexo_excel_matricula']))->assertOk()->assertDownload('anexo_excel_matricula.xlsx');
        fwrite(STDERR, sprintf("\nImportação fictícia: %.3f s; pico do processo: %.1f MiB\n", $elapsed, memory_get_peak_usage(true) / 1048576));
    }

    public function test_historical_import_creates_only_selected_year_and_cannot_be_allocated(): void
    {
        $past = AnoLetivo::create(['ano' => 2024, 'status_ativo' => false]);
        $this->enviar(null, $past)->assertSessionHasNoErrors();
        $child = Crianca::firstOrFail();
        $this->assertDatabaseCount('matriculas', 1);
        $this->assertSame($past->id, Anamnese::first()->ano_letivo_id);
        $class = Turma::create(['nome' => 'Turma atual', 'capacidade' => 10, 'ativa' => true]);
        $this->get(route('turmas.show', $class))->assertOk()->assertViewHas('criancasDisponiveis', fn ($list) => $list->isEmpty());
        $this->post(route('turmas.alocar', $class), ['crianca_id' => $child->id])->assertSessionHas('error');
        $this->assertNull($child->fresh()->turma_id);
    }

    public function test_current_import_is_available_for_allocation(): void
    {
        $this->enviar()->assertSessionHasNoErrors();
        $child = Crianca::firstOrFail();
        $class = Turma::create(['nome' => 'Turma atual', 'capacidade' => 10, 'ativa' => true]);
        $this->get(route('turmas.show', $class))->assertViewHas('criancasDisponiveis', fn ($list) => $list->contains('id', $child->id));
        $this->post(route('turmas.alocar', $class), ['crianca_id' => $child->id])->assertSessionHas('success');
        $this->assertSame('EM_TURMA', $child->fresh()->status);
    }

    public function test_dates_in_separate_numeric_cells_and_numeric_documents_keep_their_meaning(): void
    {
        $this->enviar(FichaExcelFactory::arquivo([
            'F5' => 'Data de Nascimento:', 'G5' => Date::PHPToExcel(new \DateTimeImmutable('2018-08-21')),
            'B9' => 'CPF:', 'C9' => 1234567890, 'L42' => 'CPF:', 'M42' => 123456789,
        ]))->assertSessionHasNoErrors();
        $child = Crianca::firstOrFail();
        $this->assertSame('2018-08-21', $child->data_nascimento->format('Y-m-d'));
        $this->assertSame('01234567890', $child->cpf);
        $this->assertSame('00123456789', $child->responsavel->cpf);
    }

    public function test_multiple_routine_caregivers_are_imported_and_preserved_when_editing(): void
    {
        $this->withoutExceptionHandling();
        $this->enviar(FichaExcelFactory::arquivo([], ['AF30' => 'X', 'AP30' => 'X']))
            ->assertSessionHasNoErrors()->assertSessionHas('importacao');

        $child = Crianca::firstOrFail();
        $this->assertSame('mae, pai, outros', Anamnese::firstOrFail()->dados_json['responsavel_rotina']);
        $this->get(route('anamnese.show', $child))->assertOk()->assertSee('mae, pai, outros');

        $form = $this->get(route('anamnese.formulario', $child))->assertOk();
        $document = new \DOMDocument;
        $document->loadHTML($form->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $checked = (new \DOMXPath($document))->query('//input[@name="responsavel_rotina[]"][@checked]');
        $values = [];
        foreach ($checked as $input) {
            $values[] = $input->getAttribute('value');
        }
        $this->assertSame(['mae', 'pai', 'outros'], $values);
        $answers = Anamnese::firstOrFail()->dados_json;
        $answers['responsavel_rotina'] = $values;
        $this->post(route('anamnese.store', $child), $answers)->assertSessionHasNoErrors();
        $this->assertSame('mae, pai, outros', Anamnese::firstOrFail()->dados_json['responsavel_rotina']);

        $answers['responsavel_rotina'] = ['mae e pai', 'outros'];
        $this->post(route('anamnese.store', $child), $answers)->assertSessionHasNoErrors();
        $this->assertSame('mae e pai, outros', Anamnese::firstOrFail()->dados_json['responsavel_rotina']);
    }

    public function test_missing_optional_contacts_and_boolean_answers_remain_unknown(): void
    {
        $this->enviar(FichaExcelFactory::arquivo([
            'B18' => 'Celular:', 'O18' => 'Outro 1:', 'B7' => 'Está na Escola: ( ) Sim ( ) Não',
            'K9' => 'Pessoa com deficiência ( )Sim ( )Não', 'B42' => 'TEM CADASTRO ÚNICO ( ) SIM ( ) NÃO',
            'B43' => 'Recebe Programa de Transferência de Renda? ( ) Não ( ) Sim', 'B44' => 'Recebe Benefício de Prestação Continuada? ( ) Não ( ) Sim',
        ]))->assertSessionHasNoErrors()->assertSessionHas('importacao.avisos');
        $child = Crianca::firstOrFail();
        $this->assertNull($child->responsavel->telefone);
        $this->assertNull($child->responsavel->email);
        $this->assertNull($child->esta_na_escola);
        $this->assertNull($child->possui_deficiencia);
        $this->assertNull($child->responsavel->tem_cadastro_unico);
        $this->assertNull($child->responsavel->recebe_transferencia_renda);
        $this->assertNull($child->responsavel->recebe_bpc);
        $this->get(route('matricula.show', $child))->assertOk()->assertSee('Não informado');
    }

    public function test_unknown_answers_are_imported_as_missing_values(): void
    {
        $this->withoutExceptionHandling();
        $file = FichaExcelFactory::arquivo([
            'F6' => 'Data de Matrícula: NÃO SABE',
            'G9' => 'RG: não sabe', 'O9' => 'Naturalidade (Município/Estado): NAO SABE',
            'L15' => 'Nº de cômodos: NÃO SABE', 'O15' => 'Nº de moradores:', 'P15' => 'Não   sabe',
            'B18' => 'Celular: NÃO SABE', 'O18' => 'Outro 1: NÃO SABE',
            'O40' => 'Data de Nascimento: NÃO SABE',
            'J23' => 'NÃO SABE', 'M23' => 'não sabe', 'P23' => 'NAO SABE', 'S23' => 'NÃO SABE',
        ], [
            'Q47' => 'NÃO SABE', 'O59' => 'não sabe', 'Q49' => 'Não sabe',
            'K9' => 'NÃO SABE', 'AO9' => 'NAO SABE',
            'C33' => 'Não sabe ler e precisa de ajuda.',
        ]);
        $original = file_get_contents($file->getRealPath());
        $this->enviar($file)->assertSessionHasNoErrors()->assertSessionHas('importacao.avisos');

        $child = Crianca::firstOrFail();
        $this->assertNull($child->rg);
        $this->assertNull($child->naturalidade);
        $this->assertNull($child->matriculas()->firstOrFail()->data_matricula);
        $this->assertNull($child->moradia->numero_comodos);
        $this->assertNull($child->moradia->numero_moradores);
        $this->assertNull($child->responsavel->telefone);
        $this->assertNull($child->responsavel->data_nascimento);
        $family = $child->familiares()->where('nome', 'Familiar Fictício')->firstOrFail();
        foreach (['data_nascimento', 'grau_instrucao', 'profissao', 'renda'] as $field) {
            $this->assertNull($family->{$field});
        }
        $answers = Anamnese::firstOrFail()->dados_json;
        foreach (['idade_entrada_escola', 'comportamento_escola', 'frequentou_educacao_infantil', 'respondido_por', 'data_preenchimento'] as $field) {
            $this->assertNull($answers[$field] ?? null);
        }
        $this->assertSame('Não sabe ler e precisa de ajuda.', $answers['motivo_responsavel_rotina']);
        $this->assertSame($original, Storage::disk('local')->get($child->anexo_excel_matricula));
    }

    public function test_unknown_required_identity_is_still_rejected(): void
    {
        $this->enviar(FichaExcelFactory::arquivo(['F5' => 'Data de Nascimento: NÃO SABE']))
            ->assertSessionHasErrors();
        $this->assertDatabaseCount('criancas', 0);
    }

    public function test_integer_fields_accept_numbers_inside_text(): void
    {
        $this->withoutExceptionHandling();
        $this->enviar(FichaExcelFactory::arquivo([
            'L15' => 'Nº de cômodos: total de 4 cômodos',
            'O15' => 'Nº de moradores: moram 5 pessoas',
            'P4' => 'Idade: tem 8 anos', 'U40' => 'Idade: aproximadamente 44 anos',
            'B11' => 'Idade: tem 44 anos', 'K11' => 'Idade: completou 45 anos',
            'K23' => 'tem 6 anos',
        ]))->assertSessionHasNoErrors();
        $child = Crianca::firstOrFail();
        $this->assertSame(4, (int) $child->moradia->numero_comodos);
        $this->assertSame(5, (int) $child->moradia->numero_moradores);
        $this->assertSame(8, (int) $child->getRawOriginal('idade'));
        $this->assertSame(44, (int) $child->responsavel->idade);
        $this->assertSame(45, (int) $child->responsaveis()->wherePivot('parentesco', 'PAI')->firstOrFail()->idade);
        $this->assertSame(6, (int) $child->familiares()->where('nome', 'Familiar Fictício')->firstOrFail()->idade);
    }

    public function test_ambiguous_integer_fields_show_the_cell_and_leave_no_partial_import(): void
    {
        foreach ([
            ['O15' => 'Nº de moradores: 4 ou 5 pessoas'],
            ['L15' => 'Nº de cômodos: 3,5 cômodos'],
            ['U40' => 'Idade: -44 anos'],
        ] as $override) {
            $this->enviar(FichaExcelFactory::arquivo($override))->assertSessionHasErrors();
            $this->assertStringContainsString('1.Matrícula!', session('errors')->first());
        }
        $this->assertDatabaseCount('criancas', 0);
        $this->assertCount(0, Storage::disk('local')->files('importacoes/criancas'));
    }

    public function test_negative_words_in_explanations_are_not_removed_as_template_options(): void
    {
        $this->enviar(FichaExcelFactory::arquivo([], ['AW87' => 'Fonoaudiologia, não usa medicação.']))->assertSessionHasNoErrors();
        $this->assertSame('Fonoaudiologia, não usa medicação.', Anamnese::firstOrFail()->dados_json['tratamento_especializado']);
    }

    public function test_formulas_oversized_files_and_guest_access_are_rejected(): void
    {
        $this->enviar(FichaExcelFactory::arquivo(['G9' => '=1+1']))->assertSessionHasErrors('arquivo');
        $this->enviar(UploadedFile::fake()->create('grande.xlsx', 5121))->assertSessionHasErrors('arquivo');
        auth()->logout();
        $this->get(route('importacao.criancas.index'))->assertRedirect(route('login'));
        $this->enviar()->assertRedirect(route('login'));
        $this->assertDatabaseCount('criancas', 0);
    }

    public function test_duplicate_resubmission_is_blocked_even_for_another_year(): void
    {
        $this->enviar()->assertSessionHasNoErrors();
        $year = AnoLetivo::create(['ano' => 2025, 'status_ativo' => false]);
        $existing = Crianca::firstOrFail();
        $this->enviar(null, $year)->assertSessionHasErrors([
            'arquivo' => "1.Matrícula!B4/F5/B9: criança já cadastrada: #{$existing->id} — {$existing->nome}. Consulte o histórico desse cadastro.",
        ]);
        $this->enviar(FichaExcelFactory::arquivo(['B4' => 'Nome da Cça/Adol:  CRIANCA   FICTICIA SILVA ', 'B9' => 'CPF:']))->assertSessionHasErrors('arquivo');
        $this->assertDatabaseCount('criancas', 1);
        $this->assertDatabaseCount('matriculas', 1);
        $this->assertCount(1, Storage::disk('local')->files('importacoes/criancas'));
    }

    public function test_conflicting_child_documents_are_omitted_without_changing_existing_records(): void
    {
        $this->enviar()->assertSessionHasNoErrors();
        $existing = Crianca::firstOrFail();
        $existing->update(['cpf' => '012.345.678-90', 'rg' => '00.123-X']);
        $original = $existing->getAttributes();
        $guardian = $existing->responsavel->getAttributes();

        $this->enviar(FichaExcelFactory::arquivo([
            'B4' => 'Nome da Cça/Adol: Outra Criança',
            'F5' => 'Data de Nascimento: 25/06/2018',
            'G9' => 'RG: 00123x',
        ]))->assertSessionHasNoErrors()->assertSessionHas('importacao.conflitos_documentos.cpf');
        $child = Crianca::latest('id')->firstOrFail();
        $this->assertNull($child->cpf);
        $this->assertNull($child->rg);
        $this->assertSame($existing->responsavel_id, $child->responsavel_id);
        $this->assertSame($original, $existing->fresh()->getAttributes());
        $this->assertSame($guardian, $existing->responsavel->fresh()->getAttributes());
        $report = $child->dados_importacao;
        $this->assertSame('01234567890', $report['conflitos_documentos']['cpf']['original']);
        $this->assertSame($existing->id, $report['conflitos_documentos']['rg']['cadastros'][0]['id']);
        $this->assertNull($report['adotados']['child']['cpf']);
        $this->assertNull($report['adotados']['child']['rg']);
        $this->assertSame($report['avisos'], session('importacao.avisos'));
        $this->get(route('importacao.criancas.index'))->assertOk()
            ->assertSee('Documentos precisam de conferência')->assertSee(route('matricula.edit', $child->id));
        $this->view('importacao.relatorio', ['relatorio' => $report])
            ->assertSee('Documentos omitidos no momento da importação')->assertSee('01234567890');

        $child->update(['cpf' => '98765432100', 'rg' => 'CORRIGIDO']);
        $this->assertSame($report, $child->fresh()->dados_importacao);
    }

    public function test_document_conflict_does_not_hide_an_existing_identity_later_in_the_scan(): void
    {
        $this->enviar()->assertSessionHasNoErrors();
        $existing = Crianca::firstOrFail();
        Crianca::create([
            'nome' => 'Outra Criança', 'data_nascimento' => '2018-06-25',
            'responsavel_id' => $existing->responsavel_id,
        ]);
        $this->enviar(FichaExcelFactory::arquivo([
            'B4' => 'Nome da Cça/Adol: Outra Criança', 'F5' => 'Data de Nascimento: 25/06/2018',
        ]))->assertSessionHasErrors('arquivo');
        $this->assertDatabaseCount('criancas', 2);
        $this->assertDatabaseCount('matriculas', 1);
        $this->assertCount(1, Storage::disk('local')->files('importacoes/criancas'));
    }

    public function test_document_conflicts_are_independent_and_empty_documents_do_not_match(): void
    {
        $this->enviar()->assertSessionHasNoErrors();
        $existing = Crianca::firstOrFail();
        $existing->update(['rg' => '00.123-X']);
        $validator = app(\App\Services\Importacao\ValidadorFicha::class);
        $child = ['nome' => 'Outra Criança', 'data_nascimento' => '2018-06-25'];
        $this->assertSame(['cpf'], array_keys($validator->verificarDuplicidade($child + ['cpf' => '01234567890', 'rg' => '00124X'])));
        $this->assertSame(['rg'], array_keys($validator->verificarDuplicidade($child + ['cpf' => null, 'rg' => '00123x'])));
        $this->assertSame([], $validator->verificarDuplicidade($child + ['cpf' => null, 'rg' => null]));
        $this->assertSame([], $validator->verificarDuplicidade($child + ['cpf' => null, 'rg' => '0123X']));
    }

    public function test_failure_after_document_conflict_rolls_back_the_new_import(): void
    {
        $this->enviar()->assertSessionHasNoErrors();
        $existing = Crianca::firstOrFail();
        $original = $existing->getAttributes();
        Anamnese::creating(fn () => throw new \RuntimeException('Falha depois do conflito'));
        try {
            $this->enviar(FichaExcelFactory::arquivo([
                'B4' => 'Nome da Cça/Adol: Outra Criança', 'F5' => 'Data de Nascimento: 25/06/2018',
            ]))->assertSessionHasErrors('arquivo');
            $this->assertDatabaseCount('criancas', 1);
            $this->assertDatabaseCount('matriculas', 1);
            $this->assertDatabaseCount('anamnese', 1);
            $this->assertCount(1, Storage::disk('local')->files('importacoes/criancas'));
            $this->assertSame($original, $existing->fresh()->getAttributes());
        } finally {
            Anamnese::flushEventListeners();
        }
    }

    public function test_missing_minimum_data_and_invalid_layout_are_rejected(): void
    {
        foreach ([['B4' => 'Nome da Cça/Adol:'], ['F5' => 'Data de Nascimento:'], ['B39' => 'Nome do Responsável:'], ['F5' => 'Data de Nascimento: 31/02/2020'], ['B4' => 'Outro formulário']] as $override) {
            $this->enviar(FichaExcelFactory::arquivo($override))->assertSessionHasErrors();
        }
        $this->enviar(UploadedFile::fake()->createWithContent('invalido.xlsx', 'not an excel file'))->assertSessionHasErrors('arquivo');
        $this->assertDatabaseCount('criancas', 0);
        $this->assertCount(0, Storage::disk('local')->files('importacoes/criancas'));
    }

    public function test_empty_anamnesis_is_pending_and_conflicting_choices_are_rejected(): void
    {
        $file = FichaExcelFactory::arquivo();
        $book = app(LeitorFichaExcel::class)->ler($file->getRealPath());
        $sheet = $book->getSheetByName('2.Anamnese');
        foreach ($sheet->getCellCollection()->getCoordinates() as $address) {
            if (! in_array($address, ['B2', 'B85', 'C47', 'K9', 'AO9'])) {
                $sheet->setCellValue($address, null);
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'empty-anamnese');
        try {
            (new Xlsx($book))->save($path);
            $this->enviar(UploadedFile::fake()->createWithContent('vazio.xlsx', file_get_contents($path)))
                ->assertSessionHasNoErrors()->assertSessionHas('importacao.anamnese_pendente', true);
        } finally {
            unlink($path);
            $book->disconnectWorksheets();
        }
        $this->enviar(FichaExcelFactory::arquivo(['G8' => 'Período: (X) Manhã (X) Tarde']))->assertSessionHasErrors();
        $this->assertDatabaseCount('criancas', 1);
        $this->assertDatabaseCount('anamnese', 0);
        $this->assertSame('APROVADA', Crianca::first()->status);
    }

    public function test_existing_guardian_is_reused_without_overwriting_data_or_contacts(): void
    {
        $guardian = Responsavel::create(['nome' => 'Nome existente', 'cpf' => '001.234.567-89', 'telefone' => '11777777777', 'email' => 'existente@example.com']);
        $this->enviar()->assertSessionHasNoErrors();
        $this->assertSame($guardian->id, Crianca::first()->responsavel_id);
        $this->assertSame('Nome existente', $guardian->fresh()->nome);
        $this->assertSame('Nome existente', Crianca::first()->dados_importacao['adotados']['guardian']['nome']);
        $this->assertSame('11777777777', $guardian->fresh()->telefone);
        $this->assertCount(0, $guardian->contatos);
    }

    public function test_guardian_without_cpf_requires_matching_name_and_birth(): void
    {
        $guardian = Responsavel::create(['nome' => 'Responsável Fictícia Silva', 'data_nascimento' => '1990-07-04']);
        $this->enviar(FichaExcelFactory::arquivo(['L42' => 'CPF:']))->assertSessionHasNoErrors();
        $this->assertSame($guardian->id, Crianca::first()->responsavel_id);
    }

    public function test_guardians_are_not_merged_only_by_name(): void
    {
        $guardian = Responsavel::create(['nome' => 'Responsável Fictícia Silva', 'data_nascimento' => '1980-01-01']);
        $this->enviar(FichaExcelFactory::arquivo(['L42' => 'CPF:']))->assertSessionHasNoErrors();
        $this->assertNotSame($guardian->id, Crianca::first()->responsavel_id);
    }

    public function test_failure_rolls_back_every_record_and_deletes_original(): void
    {
        Anamnese::creating(fn () => throw new \RuntimeException('Falha de teste'));
        try {
            $this->enviar()->assertSessionHasErrors('arquivo');
            foreach (['criancas', 'responsaveis', 'familiares', 'moradias', 'contatos', 'matriculas', 'inscricoes', 'logs_auditoria'] as $table) {
                $this->assertDatabaseCount($table, 0);
            }
            $this->assertCount(0, Storage::disk('local')->files('importacoes/criancas'));
        } finally {
            Anamnese::flushEventListeners();
        }
    }

    public function test_only_active_admin_can_access_or_submit_imports(): void
    {
        $this->get(route('importacao.criancas.index'))->assertOk()->assertSee('Importar Crianças');
        foreach (['triagem', 'matricula', 'saude', 'educador', 'auditor'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'ativo' => true]));
            $this->get(route('importacao.criancas.index'))->assertRedirect();
            $this->enviar()->assertRedirect()->assertSessionHas('error');
        }
        $this->actingAs(User::factory()->create(['role' => 'admin', 'ativo' => false]));
        $this->enviar()->assertRedirect()->assertSessionHas('error');
        $this->assertDatabaseCount('criancas', 0);
    }

    public function test_imported_previous_registered_year_is_eligible_only_after_opening_and_is_idempotent(): void
    {
        $past = AnoLetivo::create(['ano' => 2024, 'status_ativo' => false]);
        $current = AnoLetivo::atual();
        $current->update(['data_virada' => '2026-01-10']);
        $this->enviar(null, $past)->assertSessionHasNoErrors();
        $child = Crianca::firstOrFail();
        $this->travelTo(now()->setDate(2026, 1, 9)->startOfDay());
        $this->get(route('rematricula.index'))->assertViewHas('criancas', fn ($list) => $list->contains('id', $child->id));
        $this->post(route('rematricula.iniciar', $child), ['ano_letivo_id' => $current->id])->assertSessionHas('error');
        $this->assertDatabaseCount('matriculas', 1);
        $this->travelTo(now()->setDate(2026, 1, 10)->startOfDay());
        $this->post(route('rematricula.iniciar', $child), ['ano_letivo_id' => $current->id])->assertSessionHas('success');
        $this->post(route('rematricula.iniciar', $child), ['ano_letivo_id' => $current->id])->assertSessionHas('error');
        $this->assertDatabaseCount('matriculas', 2);
        $this->assertDatabaseMissing('anos_letivos', ['ano' => 2025]);
    }

    public function test_automatic_turnover_never_reactivates_an_older_year_even_with_force(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 14)->startOfDay());
        $current = AnoLetivo::atual();
        $current->update(['data_virada' => '2026-01-01']);
        $this->enviar()->assertSessionHasNoErrors();
        $future = AnoLetivo::create(['ano' => 2027, 'data_virada' => '2027-01-01', 'status_ativo' => false]);
        $this->artisan('app:set-active-year', ['id' => $future->id])->assertSuccessful();
        $before = DB::table('criancas')->first();
        foreach ([[], ['--force' => true]] as $options) {
            $this->artisan('app:virada-ano-letivo', $options)->assertSuccessful();
            $this->assertSame($future->id, AnoLetivo::atual()->id);
            $this->assertEquals($before, DB::table('criancas')->first());
            $this->assertDatabaseCount('matriculas', 1);
        }
        // Explicit manual activation of historical years remains supported.
        $this->artisan('app:set-active-year', ['id' => $current->id])->assertSuccessful();
        $this->assertSame($current->id, AnoLetivo::atual()->id);
    }

    public function test_automatic_turnover_opens_on_the_configured_date(): void
    {
        $current = AnoLetivo::atual();
        $current->update(['data_virada' => '2026-01-10']);
        $past = AnoLetivo::create(['ano' => 2024, 'status_ativo' => false]);
        $this->enviar(null, $past)->assertSessionHasNoErrors();
        $this->travelTo(now()->setDate(2026, 1, 10)->startOfDay());
        $this->artisan('app:virada-ano-letivo')->assertSuccessful();
        $this->artisan('app:virada-ano-letivo')->assertSuccessful();
        $this->assertDatabaseCount('matriculas', 2);
        $this->assertDatabaseHas('matriculas', ['ano_letivo_id' => $current->id, 'serie' => '2º ano']);
    }

    public function test_automatic_turnover_accepts_imports_and_respects_date_without_intermediate_years(): void
    {
        $past = AnoLetivo::create(['ano' => 2024, 'status_ativo' => false]);
        $current = AnoLetivo::atual();
        $current->update(['data_virada' => '2026-01-10']);
        $this->enviar(null, $past)->assertSessionHasNoErrors();
        $this->travelTo(now()->setDate(2026, 1, 9)->startOfDay());
        $this->artisan('app:virada-ano-letivo')->assertSuccessful();
        $this->assertDatabaseCount('matriculas', 1);
        $this->travelTo(now()->setDate(2026, 1, 11)->startOfDay());
        $this->artisan('app:virada-ano-letivo')->assertSuccessful();
        $this->artisan('app:virada-ano-letivo')->assertSuccessful();
        $this->assertDatabaseCount('matriculas', 2);
        $this->assertDatabaseHas('matriculas', ['ano_letivo_id' => $current->id, 'status' => 'PENDENTE_REMATRICULA_MATRICULA', 'serie' => '2º ano']);
        $this->assertDatabaseMissing('anos_letivos', ['ano' => 2025]);
    }
}
