<?php

namespace App\Services;

class WhatsAppService
{
    private const INITIAL_MESSAGE = <<<'TEXT'
Saudações do Mutirão no Bem!

Recebemos sua intenção de vaga.

Somos uma associação sem fins lucrativos dedicada há mais de 10 anos à educação para o bem-viver. Nosso atendimento é gratuito e acontece de segunda a sexta-feira, no contraturno escolar: manhã, das 8h15 às 11h45, e tarde, das 13h15 às 16h45.

Servimos duas refeições por período e acolhemos cada criança com amor, apoiando seu desenvolvimento integral e a prática de valores humanos.

Vamos agendar um horário para completar a inscrição?
TEXT;

    private const APPROVED_MESSAGE = <<<'TEXT'
Olá! Sua inscrição foi APROVADA! 🎉

Para prosseguir com a matrícula, traga cópias do RG da criança, RG do responsável, comprovante de residência, comprovante de renda e declaração de matrícula escolar.

Também será necessário assinar os termos de autorização.

Gostaria de agendar um horário?
TEXT;

    private const NEUTRAL_MESSAGE = <<<'TEXT'
Olá! Somos do Mutirão no Bem e estamos entrando em contato sobre o atendimento da criança. Podemos conversar?
TEXT;

    public static function url(?string $telefone, ?string $status = null): ?string
    {
        $numero = preg_replace('/\D/', '', $telefone ?? '');

        if ($numero === '') {
            return null;
        }

        if (strlen($numero) <= 11 || ! str_starts_with($numero, '55')) {
            $numero = '55'.$numero;
        }

        return 'https://wa.me/'.$numero.'?text='.rawurlencode(self::messageForStatus($status));
    }

    public static function messageForStatus(?string $status): string
    {
        return match ($status) {
            'PREENCHER' => self::INITIAL_MESSAGE,
            'PENDENTE_MATRICULA' => self::APPROVED_MESSAGE,
            default => self::NEUTRAL_MESSAGE,
        };
    }
}
