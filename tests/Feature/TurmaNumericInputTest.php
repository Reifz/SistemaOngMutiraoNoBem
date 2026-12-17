<?php

namespace Tests\Feature;

use App\Models\Turma;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TurmaNumericInputTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutExceptionHandling([\Illuminate\Validation\ValidationException::class]);
    }

    public function test_leading_zeros_are_accepted_on_creation_and_editing(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'ativo' => true]));
        $data = ['nome' => 'Turma teste', 'turno' => 'TARDE', 'capacidade' => '020',
            'idade_minima' => '06', 'idade_maxima' => '06', 'ativa' => '1'];

        $this->post(route('turmas.store'), $data)->assertSessionHasNoErrors()->assertRedirect(route('turmas.index'));
        $turma = Turma::where('nome', 'Turma teste')->firstOrFail();
        $this->assertDatabaseHas('turmas', ['id' => $turma->id, 'idade_minima' => 6, 'idade_maxima' => 6, 'capacidade' => 20]);

        $data = array_replace($data, ['idade_minima' => '00', 'idade_maxima' => '08', 'capacidade' => '009']);
        $this->put(route('turmas.update', $turma), $data)->assertSessionHasNoErrors()->assertRedirect(route('turmas.index'));
        $this->assertDatabaseHas('turmas', ['id' => $turma->id, 'idade_minima' => 0, 'idade_maxima' => 8, 'capacidade' => 9]);
    }

    public function test_invalid_numbers_return_visible_errors_to_the_form(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'ativo' => true]));
        foreach (['-1', '1.5', 'abc'] as $invalid) {
            $this->from(route('turmas.create'))->post(route('turmas.store'), [
                'nome' => 'Turma invalida', 'turno' => 'TARDE', 'capacidade' => '00',
                'idade_minima' => $invalid, 'idade_maxima' => $invalid,
            ])->assertRedirect(route('turmas.create'))
                ->assertSessionHasErrors(['capacidade', 'idade_minima', 'idade_maxima']);
        }
        $this->assertDatabaseMissing('turmas', ['nome' => 'Turma invalida']);
        $errors = new \Illuminate\Support\ViewErrorBag;
        $errors->put('default', new \Illuminate\Support\MessageBag(['capacidade' => 'Capacidade invalida']));
        $this->view('turmas.create', ['errors' => $errors])
            ->assertSee('Confira os campos abaixo:')->assertSee('Capacidade invalida');
    }
}
