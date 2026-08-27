<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PreInscricaoAgeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Notification::fake();
    }

    public function test_public_form_displays_the_extended_age_range(): void
    {
        $this->get(route('pre-inscricao.index'))
            ->assertOk()
            ->assertSee('Crianças de 6 a 12 anos.')
            ->assertSee('value="12"', false);
    }

    public function test_pre_registration_accepts_six_and_twelve_year_old_children(): void
    {
        foreach ([6, 12] as $idade) {
            $response = $this->post(route('pre-inscricao.store'), $this->validPayload($idade));

            $response->assertSessionHasNoErrors();
            $this->assertDatabaseHas('criancas', [
                'nome' => 'Criança '.$idade,
                'idade' => $idade,
                'status' => 'PREENCHER',
            ]);
        }
    }

    public function test_pre_registration_rejects_ages_outside_the_supported_range(): void
    {
        foreach ([5, 13] as $idade) {
            $response = $this->from(route('pre-inscricao.index'))
                ->post(route('pre-inscricao.store'), $this->validPayload($idade));

            $response->assertRedirect(route('pre-inscricao.index'));
            $response->assertSessionHasErrors('crianca_idade');
            $this->assertDatabaseMissing('criancas', ['nome' => 'Criança '.$idade]);
        }
    }

    private function validPayload(int $idade): array
    {
        return [
            'crianca_nome' => 'Criança '.$idade,
            'crianca_idade' => $idade,
            'crianca_escola' => 'Escola Municipal',
            'crianca_serie' => 'Ano escolar',
            'crianca_periodo' => 'Manhã',
            'crianca_periodo_ong' => 'Tarde',
            'responsavel_nome' => 'Responsável '.$idade,
            'responsavel_email' => 'responsavel'.$idade.'@example.com',
            'responsavel_telefone' => '(11) 99999-9999',
            'responsavel_telefone_secundario' => null,
            'acesso_local' => 'Fácil',
            'consentimento_lgpd' => '1',
        ];
    }
}
