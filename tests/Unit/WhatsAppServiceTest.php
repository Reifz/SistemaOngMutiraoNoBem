<?php

namespace Tests\Unit;

use App\Services\WhatsAppService;
use PHPUnit\Framework\TestCase;

class WhatsAppServiceTest extends TestCase
{
    public function test_it_selects_the_message_by_process_status(): void
    {
        $this->assertStringContainsString(
            'Recebemos sua intenção de vaga',
            WhatsAppService::messageForStatus('PREENCHER')
        );
        $this->assertStringContainsString(
            'inscrição foi APROVADA',
            WhatsAppService::messageForStatus('PENDENTE_MATRICULA')
        );
        $this->assertStringContainsString(
            'entrando em contato sobre o atendimento',
            WhatsAppService::messageForStatus('EM_TURMA')
        );
        $this->assertSame(
            WhatsAppService::messageForStatus('EM_TURMA'),
            WhatsAppService::messageForStatus(null)
        );
    }

    public function test_it_normalizes_brazilian_phone_numbers_and_encodes_the_message(): void
    {
        $localUrl = WhatsAppService::url('(11) 99999-9999', 'PREENCHER');
        $internationalUrl = WhatsAppService::url('+55 (11) 99999-9999', 'PENDENTE_MATRICULA');
        $ddd55Url = WhatsAppService::url('(55) 99999-9999', 'EM_TURMA');

        $this->assertStringStartsWith('https://wa.me/5511999999999?text=', $localUrl);
        $this->assertStringStartsWith('https://wa.me/5511999999999?text=', $internationalUrl);
        $this->assertStringStartsWith('https://wa.me/5555999999999?text=', $ddd55Url);
        $this->assertStringContainsString(
            'Saudações do Mutirão no Bem!',
            rawurldecode(parse_url($localUrl, PHP_URL_QUERY))
        );
    }

    public function test_it_does_not_generate_a_link_for_an_empty_phone(): void
    {
        $this->assertNull(WhatsAppService::url(null, 'PREENCHER'));
        $this->assertNull(WhatsAppService::url('  -  ', 'PREENCHER'));
    }
}
