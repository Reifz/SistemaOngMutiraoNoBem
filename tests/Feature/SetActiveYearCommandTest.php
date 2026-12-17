<?php

namespace Tests\Feature;

use App\Models\AnoLetivo;
use App\Models\Crianca;
use App\Models\Matricula;
use App\Models\Responsavel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SetActiveYearCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_switching_and_repeated_activation_keep_only_the_selected_year_active(): void
    {
        $year = AnoLetivo::create(['ano' => 2030, 'status_ativo' => false]);
        $child = $this->child();
        Matricula::create([
            'crianca_id' => $child->id,
            'ano_letivo_id' => $year->id,
            'status' => 'REMATRICULADA',
            'escola' => 'Escola do novo ano',
        ]);

        for ($i = 0; $i < 3; $i++) {
            $this->artisan('app:set-active-year', ['id' => $year->id])->assertExitCode(0);
            $this->assertOnlyActiveYear($year);
            $this->assertDatabaseHas('criancas', [
                'id' => $child->id,
                'status' => 'REMATRICULADA',
                'escola' => 'Escola do novo ano',
            ]);
        }
    }

    public function test_repeated_daily_rollover_keeps_one_active_year(): void
    {
        $this->travelTo(now()->setDate(2030, 1, 2)->startOfDay());
        $year = AnoLetivo::create([
            'ano' => 2030,
            'data_virada' => '2030-01-01',
            'status_ativo' => false,
        ]);

        for ($i = 0; $i < 3; $i++) {
            $this->artisan('app:virada-ano-letivo')->assertExitCode(0);
            $this->assertOnlyActiveYear($year);
            $this->travel(1)->days();
        }
        $this->travelBack();
    }

    public function test_unknown_id_preserves_the_previous_state(): void
    {
        $years = DB::table('anos_letivos')->orderBy('id')->get()->toArray();
        $child = $this->child();
        $children = DB::table('criancas')->get()->toArray();

        $this->artisan('app:set-active-year', ['id' => 999999])->assertExitCode(1);

        $this->assertEquals($years, DB::table('anos_letivos')->orderBy('id')->get()->toArray());
        $this->assertEquals($children, DB::table('criancas')->get()->toArray());
    }

    public function test_sync_failure_rolls_back_year_activation_and_child_changes(): void
    {
        $year = AnoLetivo::create(['ano' => 2030, 'status_ativo' => false]);
        $child = $this->child();
        $withoutEnrollment = $this->child();
        Matricula::create([
            'crianca_id' => $child->id,
            'ano_letivo_id' => $year->id,
            'status' => 'REMATRICULADA',
            'escola' => 'Nova escola',
        ]);
        $years = DB::table('anos_letivos')->orderBy('id')->get()->toArray();
        $children = DB::table('criancas')->orderBy('id')->get()->toArray();
        // Fail the final reset, after the enrolled child has already been synchronized.
        DB::unprepared("CREATE TRIGGER fail_child_sync BEFORE UPDATE ON criancas
            WHEN NEW.id = {$withoutEnrollment->id}
            BEGIN SELECT RAISE(ABORT, 'Forced synchronization failure'); END");

        try {
            $this->artisan('app:set-active-year', ['id' => $year->id])->assertExitCode(1);
            $this->assertEquals($years, DB::table('anos_letivos')->orderBy('id')->get()->toArray());
            $this->assertEquals($children, DB::table('criancas')->orderBy('id')->get()->toArray());
        } finally {
            DB::unprepared('DROP TRIGGER fail_child_sync');
        }
    }

    private function assertOnlyActiveYear(AnoLetivo $year): void
    {
        $this->assertSame([$year->id], AnoLetivo::where('status_ativo', true)->pluck('id')->all());
    }

    private function child(): Crianca
    {
        $responsavel = Responsavel::create(['nome' => 'Responsavel', 'telefone' => '11999999999']);

        return Crianca::create([
            'responsavel_id' => $responsavel->id,
            'nome' => 'Crianca',
            'data_nascimento' => '2018-05-10',
            'status' => 'EM_TURMA',
            'escola' => 'Escola anterior',
        ]);
    }
}
